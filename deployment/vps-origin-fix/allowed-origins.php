<?php
declare(strict_types=1);

// Exact browser origins allowed to submit authenticated FleetDesk actions.
// The environment value supports deployment-specific hostnames; keep the
// current public domain explicit so a stale old VPS value cannot block POSTs.
$publicOrigin = trim((string)(getenv('FLEET_PUBLIC_ORIGIN') ?: 'https://fleet.opendevtech.com.ng'));

return array_values(array_unique(array_filter([
    $publicOrigin,
    'https://fleet.opendevtech.com.ng',
    'https://princeserver.tail51bb0d.ts.net:10000',
    'http://localhost',
    'http://127.0.0.1',
])));
