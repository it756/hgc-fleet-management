<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$appRoot = getenv('FLEET_APP_ROOT') ?: dirname(__DIR__, 2);
if (!is_file($appRoot.'/includes/bootstrap.php')) {
    foreach (['/var/www/fleet-management','/var/www/html/fleet-management'] as $candidate) {
        if (is_file($candidate.'/includes/bootstrap.php')) { $appRoot=$candidate; break; }
    }
}
if (!is_file($appRoot.'/includes/bootstrap.php')) { fwrite(STDERR, "Cannot find the FleetDesk app root. Set FLEET_APP_ROOT to the application directory.\n"); exit(2); }
require_once $appRoot . '/includes/bootstrap.php';
$payloadPath = __DIR__ . '/data/certificate-import.json';
$apply = in_array('--apply', $argv ?? [], true);
if (!is_file($payloadPath)) { fwrite(STDERR, "Missing data/certificate-import.json. Copy the complete package before running.\n"); exit(2); }
$payload = json_decode((string)file_get_contents($payloadPath), true, 512, JSON_THROW_ON_ERROR);
if (empty($payload['source_sha256']) || empty($payload['rows']) || !is_array($payload['rows'])) { fwrite(STDERR, "Import payload is empty or invalid.\n"); exit(2); }
$db = fleet_db();
$driver = (string)$db->getAttribute(PDO::ATTR_DRIVER_NAME);
if (!in_array($driver, ['mysql','pgsql'], true)) { throw new RuntimeException('Only MySQL and PostgreSQL are supported.'); }
foreach (['assets','asset_types','asset_identifiers','certificate_catalog','certificate_types','certificate_sheet_register_values','certificate_submissions','certificate_events','drivers','system_settings'] as $table) {
    if (!table_exists($db, $table)) throw new RuntimeException("Required table is missing: {$table}");
}

function norm_value(?string $s): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper((string)$s)) ?? ''; }
function driver_key(string $s): string { return preg_replace('/[^\pL\pN]/u', '', mb_strtolower(trim($s), 'UTF-8')) ?? ''; }
function sql_marks(int $n): string { return implode(',', array_fill(0, $n, '?')); }

$catalogRows = $db->query('SELECT id,catalog_code,display_name,sheet_column FROM certificate_catalog')->fetchAll();
$catalogByCode = [];
foreach ($catalogRows as $c) $catalogByCode[$c['catalog_code']] = $c;
$assets = $db->query('SELECT a.id,a.primary_identifier,t.type_code FROM assets a JOIN asset_types t ON t.id=a.asset_type_id')->fetchAll();
$ids = $db->query('SELECT asset_id,normalized_value FROM asset_identifiers')->fetchAll();
$assetsByReg = [];
foreach ($assets as $a) if (trim((string)$a['primary_identifier']) !== '') $assetsByReg[norm_value($a['primary_identifier'])][(int)$a['id']] = $a;
foreach ($ids as $i) if (trim((string)$i['normalized_value']) !== '') {
    $aid=(int)$i['asset_id']; if (!isset($assetsByReg[norm_value($i['normalized_value'])][$aid])) {
        foreach ($assets as $a) if ((int)$a['id']===$aid) { $assetsByReg[norm_value($i['normalized_value'])][$aid]=$a; break; }
    }
}

$mappedRows=[]; $exceptions=[]; $certGroups=[]; $driverNames=[]; $summary=['source_rows'=>count($payload['rows']),'exact_type_matches'=>0,'unmatched_or_wrong_type_rows'=>0,'ambiguous_rows'=>0,'source_certificate_cells'=>0,'clean_certificate_submissions'=>0,'conflicting_certificate_groups'=>0,'invalid_or_nil_values'=>0,'drivers_to_add'=>0];
foreach ($payload['rows'] as $row) {
    $key=norm_value((string)$row['registration']);
    $candidates=array_values($assetsByReg[$key] ?? []);
    if (count($candidates)>1) {
        $summary['ambiguous_rows']++; $exceptions[]=['sheet'=>$row['sheet_name'],'row'=>$row['source_row_number'],'section'=>$row['source_group'],'registration'=>$row['registration'],'reason'=>'multiple exact identifier matches'];
        $row['_asset']=null; $row['_match']='AMBIGUOUS';
    } elseif (count($candidates)===1 && $candidates[0]['type_code']===$row['expected_asset_type']) {
        $row['_asset']=$candidates[0]; $row['_match']='MATCHED'; $summary['exact_type_matches']++;
        $name=trim((string)($row['driver_name'] ?? ''));
        if ($name!=='' && !in_array(mb_strtoupper($name,'UTF-8'),['N/A','NA','NIL','NONE','-','ABC','TEST'],true)) $driverNames[driver_key($name)]=$name;
    } else {
        $row['_asset']=null; $row['_match']='UNMATCHED'; $summary['unmatched_or_wrong_type_rows']++;
        $reason=count($candidates)===1 ? 'exact registration belongs to '.$candidates[0]['type_code'].', expected '.$row['expected_asset_type'] : 'no exact registration match';
        $exceptions[]=['sheet'=>$row['sheet_name'],'row'=>$row['source_row_number'],'section'=>$row['source_group'],'registration'=>$row['registration'],'reason'=>$reason];
    }
    foreach ($row['certificates'] as $cert) {
        $summary['source_certificate_cells']++;
        $label=(string)$cert['label']; $canonical=str_starts_with($label,'C-29')?'C-29':$label;
        $code=strtoupper(trim(preg_replace('/[^A-Z0-9]+/','_', $canonical), '_'));
        if ($code==='C_29') $code='C29';
        if (!isset($catalogByCode[$code])) $catalogByCode[$code]=['id'=>null,'catalog_code'=>$code,'display_name'=>$canonical,'sheet_column'=>$canonical];
        if (($cert['value_status']??'')!=='DATE') { $summary['invalid_or_nil_values']++; continue; }
        if ($row['_match']!=='MATCHED') continue;
        $assetId=(int)$row['_asset']['id']; $groupKey=$assetId.'|'.$code;
        $certGroups[$groupKey][]=['asset_id'=>$assetId,'asset_type'=>$row['_asset']['type_code'],'scope'=>$row['asset_scope'],'registration'=>$row['registration'],'sheet'=>$row['sheet_name'],'row'=>(int)$row['source_row_number'],'section'=>(int)$row['source_group'],'label'=>$label,'canonical'=>$canonical,'code'=>$code,'expiry'=>$cert['expiry_date'],'raw'=>(string)$cert['value'],'driver'=>$row['driver_name'] ?: null];
    }
    $mappedRows[]=$row;
}

$approvedGroups=[]; $conflicts=[];
foreach ($certGroups as $k=>$items) {
    $dates=array_values(array_unique(array_column($items,'expiry')));
    if (count($dates)!==1) { $summary['conflicting_certificate_groups']++; $conflicts[]=['asset_id'=>$items[0]['asset_id'],'registration'=>$items[0]['registration'],'certificate'=>$items[0]['canonical'],'observations'=>$items]; }
    else { $approvedGroups[$k]=$items; }
}
$summary['clean_certificate_submissions']=count($approvedGroups);
$driverExisting=[];
foreach ($db->query('SELECT full_name FROM drivers')->fetchAll(PDO::FETCH_COLUMN) as $name) $driverExisting[driver_key((string)$name)]=true;
$summary['drivers_to_add']=count(array_diff_key($driverNames,$driverExisting));
$summary['workbook_sha256']=$payload['source_sha256']; $summary['database_driver']=$driver;
$secureDir = getenv('FLEET_SECURE_DIR') ?: (is_file(GOOGLE_CREDENTIALS_FILE) ? dirname(GOOGLE_CREDENTIALS_FILE) : $appRoot.'/secure');
$reviewDir = rtrim($secureDir,'/\\').DIRECTORY_SEPARATOR.'certificate-import-review';
if (!is_dir($reviewDir) && !mkdir($reviewDir,0700,true) && !is_dir($reviewDir)) throw new RuntimeException('Cannot create private review directory.');
$reviewStamp=date('Ymd-His');
$writeCsv=static function(string $path,array $header,array $rows): void { $f=fopen($path,'wb'); if (!$f) throw new RuntimeException('Cannot write private review CSV.'); fputcsv($f,$header); foreach($rows as $row) fputcsv($f,$row); fclose($f); @chmod($path,0600); };
$writeCsv($reviewDir.'/unmatched-certificate-rows-'.$reviewStamp.'.csv',['Worksheet','Source row','Section','Registration','Reason'],array_map(static fn($r)=>[$r['sheet'],$r['row'],$r['section'],$r['registration'],$r['reason']],$exceptions));
$conflictCsv=[]; foreach($conflicts as $g) foreach($g['observations'] as $o) $conflictCsv[]=[$g['registration'],$g['certificate'],$o['expiry'],$o['sheet'],$o['row'],$o['section'],$o['label']];
$writeCsv($reviewDir.'/expiry-date-conflicts-'.$reviewStamp.'.csv',['Registration','Certificate','Expiry date','Worksheet','Source row','Section','Source column'],$conflictCsv);
echo "Certificate data refresh preflight\n";
foreach ($summary as $k=>$v) echo str_pad($k,37).$v."\n";
echo "Exact-only matching is enabled; type mismatches and ambiguous matches will not create certificates or drivers.\n";
if (!$apply) { echo "DRY RUN ONLY. Private exception reports: {$reviewDir}\nReview the counts, then rerun with --apply to back up and replace imported workbook data.\n"; exit(0); }

// Keep private backups outside the web root before any schema or data mutation.
$backupDir = rtrim($secureDir,'/\\').DIRECTORY_SEPARATOR.'certificate-import-backups';
if (!is_dir($backupDir) && !mkdir($backupDir,0700,true) && !is_dir($backupDir)) throw new RuntimeException('Cannot create private certificate backup directory.');
$oldMirror=$db->query("SELECT * FROM certificate_sheet_register_values WHERE origin='SHEET_IMPORT'")->fetchAll();
$oldSubs=[]; $oldEvents=[]; $oldAmendments=[]; $oldSync=[];
if ($oldMirror) {
    $oldIds=array_map(static fn($r)=>(int)$r['id'],$oldMirror); $marks=sql_marks(count($oldIds));
    $q=$db->prepare("SELECT * FROM certificate_submissions WHERE record_source='LEGACY_SHEET' AND source_legacy_value_id IN ({$marks})"); $q->execute($oldIds); $oldSubs=$q->fetchAll();
    if ($oldSubs) {
        $subIds=array_map(static fn($r)=>(int)$r['id'],$oldSubs);
        $q=$db->prepare('SELECT * FROM certificate_events WHERE certificate_submission_id IN ('.sql_marks(count($subIds)).')'); $q->execute($subIds); $oldEvents=$q->fetchAll();
        if (table_exists($db,'certificate_amendments')) { $q=$db->prepare('SELECT * FROM certificate_amendments WHERE certificate_submission_id IN ('.sql_marks(count($subIds)).')'); $q->execute($subIds); $oldAmendments=$q->fetchAll(); }
        if (table_exists($db,'certificate_sheet_sync_queue')) { $q=$db->prepare('SELECT * FROM certificate_sheet_sync_queue WHERE certificate_submission_id IN ('.sql_marks(count($subIds)).')'); $q->execute($subIds); $oldSync=$q->fetchAll(); }
    }
}
$stamp=date('Ymd-His'); $backupFile=$backupDir.'/certificate-import-before-'.$stamp.'.json';
$backup=['created_at'=>date(DATE_ATOM),'database_driver'=>$driver,'source_workbook'=>$payload['source_workbook'],'old_sheet_import_mirror'=>$oldMirror,'old_legacy_submissions'=>$oldSubs,'old_certificate_events'=>$oldEvents,'old_certificate_amendments'=>$oldAmendments,'old_sync_queue_rows'=>$oldSync];
if (file_put_contents($backupFile,json_encode($backup,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT),LOCK_EX)===false) throw new RuntimeException('Could not write certificate backup; no data was changed.');
@chmod($backupFile,0600);

// Expand legacy mirror scope and preserve distinct groups from this multi-register workbook.
if ($driver==='mysql') {
    $db->exec("ALTER TABLE certificate_sheet_register_values MODIFY asset_scope ENUM('HORSE','TANKER','FLATBED') NOT NULL");
    $cols=$db->query("SHOW COLUMNS FROM certificate_sheet_register_values LIKE 'source_group_number'")->fetchAll();
    if (!$cols) $db->exec('ALTER TABLE certificate_sheet_register_values ADD source_group_number INT UNSIGNED NOT NULL DEFAULT 1 AFTER source_row_number');
    $idx=$db->query("SHOW INDEX FROM certificate_sheet_register_values WHERE Key_name='uq_certificate_register_cell'")->fetchAll();
    $hasGroup=(bool)array_filter($idx,static fn($r)=>$r['Column_name']==='source_group_number');
    if (!$hasGroup) { if ($idx) $db->exec('ALTER TABLE certificate_sheet_register_values DROP INDEX uq_certificate_register_cell'); $db->exec('ALTER TABLE certificate_sheet_register_values ADD UNIQUE KEY uq_certificate_register_cell (spreadsheet_id,sheet_name,source_row_number,source_group_number,certificate_column)'); }
} else {
    $db->exec('ALTER TABLE certificate_sheet_register_values DROP CONSTRAINT IF EXISTS certificate_sheet_register_values_asset_scope_check');
    $db->exec("ALTER TABLE certificate_sheet_register_values ADD CONSTRAINT certificate_sheet_register_values_asset_scope_check CHECK (asset_scope IN ('HORSE','TANKER','FLATBED'))");
    $db->exec('ALTER TABLE certificate_sheet_register_values ADD COLUMN IF NOT EXISTS source_group_number INTEGER NOT NULL DEFAULT 1');
    $db->exec('DROP INDEX IF EXISTS uq_certificate_register_cell');
    $db->exec('CREATE UNIQUE INDEX uq_certificate_register_cell ON certificate_sheet_register_values (spreadsheet_id,sheet_name,source_row_number,source_group_number,certificate_column)');
}

$now=date('Y-m-d H:i:s');
try {
    $db->beginTransaction();
    // Remove prior workbook mirror values while preserving linked audit/history records.
    if ($oldSubs) {
        $db->prepare("UPDATE certificate_submissions SET source_legacy_value_id=NULL,status='SUPERSEDED',updated_at=CURRENT_TIMESTAMP WHERE record_source='LEGACY_SHEET' AND source_legacy_value_id IN (".sql_marks(count($oldIds)).')')->execute($oldIds);
    }
    $db->prepare("DELETE FROM certificate_sheet_register_values WHERE origin='SHEET_IMPORT'")->execute();

    // Add missing catalog entries without changing user-authored labels already present.
    foreach ($catalogByCode as $c) {
        if ($c['id']!==null) continue;
        if ($driver==='mysql') $q=$db->prepare('INSERT INTO certificate_catalog(catalog_code,display_name,sheet_column,is_active,sort_order) VALUES(?,?,?,1,150) ON DUPLICATE KEY UPDATE display_name=VALUES(display_name)');
        else $q=$db->prepare('INSERT INTO certificate_catalog(catalog_code,display_name,sheet_column,is_active,sort_order) VALUES(?,?,?,1,150) ON CONFLICT(catalog_code) DO UPDATE SET display_name=EXCLUDED.display_name');
        $q->execute([$c['catalog_code'],$c['display_name'],$c['sheet_column']]);
    }
    $catalogRows=$db->query('SELECT id,catalog_code,display_name FROM certificate_catalog')->fetchAll(); $catalogByCode=[];
    foreach ($catalogRows as $c) $catalogByCode[$c['catalog_code']]=$c;
    $typeRows=$db->query('SELECT id,type_code,asset_scope FROM certificate_types')->fetchAll(); $typeByScope=[];
    foreach ($typeRows as $t) $typeByScope[$t['asset_scope']]=$t;
    $driverExisting=[];
    foreach ($db->query('SELECT full_name FROM drivers')->fetchAll(PDO::FETCH_COLUMN) as $name) $driverExisting[driver_key((string)$name)]=true;
    $insertDriver=$db->prepare('INSERT INTO drivers(full_name,is_active) VALUES(?,1)');
    foreach ($driverNames as $k=>$name) if (!isset($driverExisting[$k])) { $insertDriver->execute([$name]); $driverExisting[$k]=true; }

    $hash='workbook:'.$payload['source_sha256']; $insertValue=$db->prepare('INSERT INTO certificate_sheet_register_values(spreadsheet_id,sheet_name,source_row_number,source_group_number,asset_scope,asset_id,asset_match_status,registration_snapshot,certificate_column,certificate_catalog_id,source_value,expiry_date,value_status,review_status,review_source,reviewed_at,review_note,origin,source_submission_id,imported_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $valueIdByGroup=[]; $assetTypeById=[];
    foreach ($assets as $a) $assetTypeById[(int)$a['id']]=$a['type_code'];
    foreach ($mappedRows as $row) foreach ($row['certificates'] as $cert) {
        $label=(string)$cert['label']; $canonical=str_starts_with($label,'C-29')?'C-29':$label; $code=strtoupper(trim(preg_replace('/[^A-Z0-9]+/','_', $canonical), '_')); if ($code==='C_29') $code='C29';
        $scope=(string)$row['asset_scope']; $asset=$row['_asset']; $match=(string)$row['_match']; $valid=($cert['value_status']??'')==='DATE';
        $groupKey=$asset ? ((int)$asset['id'].'|'.$code) : '';
        $review=$valid && $match==='MATCHED' && isset($approvedGroups[$groupKey]) ? 'APPROVED' : 'UNVERIFIED';
        $note=$review==='APPROVED'?'Exact registration and asset type matched. Expiry date verified in supplied workbook.':(($match!=='MATCHED')?'Asset registration requires review before a certificate can be assigned.':($valid?'Conflicting expiry values across workbook rows; review required.':'Source cell is not a valid Excel date.'));
        $sheetName=(string)$row['sheet_name']; $val=(string)$cert['value']; if (mb_strlen($val,'UTF-8')>255) $val=mb_substr($val,0,255,'UTF-8');
        $insertValue->execute([$hash,$sheetName,(int)$row['source_row_number'],(int)$row['source_group'],$scope,$asset?(int)$asset['id']:null,$match,$row['registration'],$canonical,$catalogByCode[$code]['id']??null,$val,$cert['expiry_date'],$cert['value_status'],$review,$review==='APPROVED'?'USER_REQUEST':null,$review==='APPROVED'?$now:null,$note,'SHEET_IMPORT',null,$now,$now]);
        $select=$db->prepare('SELECT id FROM certificate_sheet_register_values WHERE spreadsheet_id=? AND sheet_name=? AND source_row_number=? AND source_group_number=? AND certificate_column=?');
        $select->execute([$hash,$sheetName,(int)$row['source_row_number'],(int)$row['source_group'],$canonical]); $valueIdByGroup[($asset?(int)$asset['id']:'x').'|'.$code.'|'.($cert['expiry_date']??''). '|'.$sheetName.'|'.$row['source_row_number'].'|'.$row['source_group'].'|'.$canonical]=(int)$select->fetchColumn();
        if ($review==='APPROVED' && $asset) $certGroups[$groupKey][0]['_unused']=true;
    }
    $insertSubmissionSql="INSERT INTO certificate_submissions(certificate_type_id,certificate_catalog_id,record_source,source_legacy_value_id,certificate_name,sheet_certificate_column,asset_id,asset_scope,registration_snapshot,driver_name_snapshot,issue_date,expiry_date,document_storage_name,original_filename,mime_type,file_sha256,status,submitted_by,reviewed_by,reviewed_at,submitted_at) VALUES(?,?,'LEGACY_SHEET',?,?,?,?,?,?,?,NULL,?,NULL,NULL,NULL,NULL,'APPROVED',NULL,NULL,?,?)";
    if ($driver==='pgsql') $insertSubmissionSql.=' RETURNING id';
    $insertSubmission=$db->prepare($insertSubmissionSql);
    $insertEvent=$db->prepare("INSERT INTO certificate_events(certificate_submission_id,actor_user_id,event_type,previous_status,new_status,reason,details_json,created_at) VALUES(?,NULL,'LEGACY_IMPORTED',NULL,'APPROVED',?,?,?)");
    $linkValue=$db->prepare('UPDATE certificate_sheet_register_values SET source_submission_id=? WHERE spreadsheet_id=? AND asset_id=? AND certificate_catalog_id=? AND expiry_date=? AND value_status=\'DATE\' AND review_status=\'APPROVED\'');
    foreach ($approvedGroups as $items) {
        $first=$items[0]; $code=$first['code']; $scope=$first['scope']; $type=$typeByScope[$scope]??null; if (!$type) throw new RuntimeException("Missing certificate type for scope {$scope}");
        $catalogId=(int)$catalogByCode[$code]['id']; $valueKey=$first['asset_id'].'|'.$code.'|'.$first['expiry'].'|'.$first['sheet'].'|'.$first['row'].'|'.$first['section'].'|'.$first['canonical'];
        $legacyId=$valueIdByGroup[$valueKey]??null; if (!$legacyId) throw new RuntimeException('Could not resolve the source mirror row for an approved certificate.');
        $insertSubmission->execute([(int)$type['id'],$catalogId,$legacyId,$first['canonical'],$first['canonical'],(int)$first['asset_id'],$scope,$first['registration'],$first['driver'],$first['expiry'],$now,$now]);
        $submissionId=$driver==='pgsql'?(int)$insertSubmission->fetchColumn():(int)$db->lastInsertId();
        $details=json_encode(['source_workbook'=>$payload['source_workbook'],'source_sha256'=>$payload['source_sha256'],'source_observations'=>array_map(static fn($i)=>['sheet'=>$i['sheet'],'row'=>$i['row'],'section'=>$i['section'],'column'=>$i['label'],'value'=>$i['raw']],$items)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        $insertEvent->execute([$submissionId,'Certificate expiry imported from the user-provided workbook; no Google Sheet write-back.',$details,$now]);
        $linkValue->execute([$submissionId,$hash,(int)$first['asset_id'],$catalogId,$first['expiry']]);
    }
    $settingExists=$db->prepare('SELECT COUNT(*) FROM system_settings WHERE setting_key=?'); $settingExists->execute(['certificate_sheet_sync_enabled']);
    if ((int)$settingExists->fetchColumn()>0) { $db->prepare("UPDATE system_settings SET setting_value='0',description=? WHERE setting_key='certificate_sheet_sync_enabled'")->execute(['Certificate write-back is disabled. Workbook is import-only.']); }
    else { $db->prepare('INSERT INTO system_settings(setting_key,setting_value,description) VALUES(?,?,?)')->execute(['certificate_sheet_sync_enabled','0','Certificate write-back is disabled. Workbook is import-only.']); }
    $db->commit();
} catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }

echo "Workbook certificate refresh applied successfully.\n";
echo "Private backup: {$backupFile}\n";
echo "Old SHEET_IMPORT mirror rows removed. Linked old submissions were marked SUPERSEDED so existing amendment and replacement history stays intact.\n";
echo "Workflow certificates and FleetDesk-authored rows were preserved.\n";
echo "The supplied workbook was not modified and outbound certificate sync remains disabled.\n";
