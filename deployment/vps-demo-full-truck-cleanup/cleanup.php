<?php
declare(strict_types=1);

// VPS-only maintenance helper. Preview first; unlink only one explicitly
// selected active Horse + Trailer attachment. Asset records are never deleted.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$appRoot = (string)(getenv('FLEETDESK_APP_ROOT') ?: '/var/www/fleet-management');
$bootstrap = rtrim($appRoot, '/\\') . '/includes/bootstrap.php';
if (!is_file($bootstrap)) $bootstrap = dirname(__DIR__, 2) . '/includes/bootstrap.php';
if (!is_file($bootstrap)) {
    fwrite(STDERR, "FleetDesk bootstrap not found. Set FLEETDESK_APP_ROOT to the application directory.\n");
    exit(1);
}
require_once $bootstrap;

function option_value(array $args, string $name): ?string
{
    $prefix = $name . '=';
    foreach ($args as $arg) if (str_starts_with($arg, $prefix)) return substr($arg, strlen($prefix));
    return null;
}

$db = fleet_db();
$args = array_slice($argv, 1);
$apply = in_array('--apply', $args, true);
$idValue = option_value($args, '--attachment-id');
$confirm = option_value($args, '--confirm');

if (!$apply) {
    $rows = $db->query("SELECT aa.id AS attachment_id,aa.head_asset_id,aa.trailer_asset_id,h.primary_identifier AS horse,t.primary_identifier AS trailer,aa.attached_from,aa.notes,
        (SELECT d.full_name FROM asset_driver_assignments da JOIN drivers d ON d.id=da.driver_id WHERE da.asset_id=h.id AND da.assigned_to IS NULL AND d.is_active=1 ORDER BY da.assigned_from DESC,da.id DESC LIMIT 1) AS driver_name,
        (SELECT COUNT(*) FROM fleet_trips ft WHERE ft.horse_asset_id=aa.head_asset_id AND ft.trailer_asset_id=aa.trailer_asset_id AND ft.status IN ('APPROVED','IN_PROGRESS')) AS active_trip_count
        FROM asset_attachments aa JOIN assets h ON h.id=aa.head_asset_id JOIN assets t ON t.id=aa.trailer_asset_id
        WHERE aa.attached_to IS NULL AND h.is_active=1 AND t.is_active=1 ORDER BY aa.id")->fetchAll();
    if (!$rows) {
        echo "No active Horse + Trailer links were found. Nothing changed.\n";
        exit(0);
    }
    echo "ACTIVE HORSE + TRAILER LINKS (preview only; no changes made)\n";
    foreach ($rows as $row) {
        printf("Attachment ID: %d | Horse: %s | Trailer: %s | Driver: %s | Active trips: %d | Created: %s | Notes: %s\n",
            (int)$row['attachment_id'], (string)$row['horse'], (string)$row['trailer'], (string)($row['driver_name'] ?: 'none'),
            (int)$row['active_trip_count'], (string)$row['attached_from'], (string)($row['notes'] ?: '—'));
    }
    echo "\nTo unlink only the confirmed demo pair, run with --apply --attachment-id=ID --confirm=REMOVE-DEMO-LINK.\n";
    exit(0);
}

$id = filter_var($idValue, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if ($id === false || $confirm !== 'REMOVE-DEMO-LINK') {
    fwrite(STDERR, "Refusing to change data. Supply --attachment-id=ID and --confirm=REMOVE-DEMO-LINK.\n");
    exit(2);
}

try {
    $db->beginTransaction();
    $q = $db->prepare("SELECT aa.id,aa.head_asset_id,aa.trailer_asset_id,h.primary_identifier AS horse,t.primary_identifier AS trailer
        FROM asset_attachments aa JOIN assets h ON h.id=aa.head_asset_id JOIN assets t ON t.id=aa.trailer_asset_id
        WHERE aa.id=? AND aa.attached_to IS NULL FOR UPDATE");
    $q->execute([$id]);
    $link = $q->fetch();
    if (!$link) throw new RuntimeException('That attachment ID is not an active link. No change was made.');

    $q = $db->prepare("SELECT COUNT(*) FROM fleet_trips WHERE horse_asset_id=? AND trailer_asset_id=? AND status IN ('APPROVED','IN_PROGRESS')");
    $q->execute([(int)$link['head_asset_id'], (int)$link['trailer_asset_id']]);
    if ((int)$q->fetchColumn() > 0) throw new RuntimeException('This link is assigned to an approved or in-progress trip. Resolve that trip before unlinking.');

    $q = $db->prepare('UPDATE asset_attachments SET attached_to=GREATEST(NOW(),attached_from) WHERE id=? AND attached_to IS NULL');
    $q->execute([$id]);
    if ($q->rowCount() !== 1) throw new RuntimeException('The link changed before it could be unlinked. No change was made.');
    if (function_exists('fleet_cert_log')) fleet_cert_log($db, null, 'UNLINK', 'ASSET_ATTACHMENT', (int)$id, 'Removed demo Full Truck link via guarded VPS cleanup script: '.$link['horse'].' + '.$link['trailer'].'.');
    $db->commit();
    echo "Unlinked demo attachment {$id}: {$link['horse']} + {$link['trailer']}. Asset records and link history were preserved.\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    fwrite(STDERR, $e->getMessage()."\n");
    exit(1);
}
