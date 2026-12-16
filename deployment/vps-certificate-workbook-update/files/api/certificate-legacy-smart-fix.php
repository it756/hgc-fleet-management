<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/certificate-auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_response(['ok'=>false,'message'=>'Method not allowed.'],405);
fleet_cert_require_same_origin_post();
$user=fleet_cert_require_user();
fleet_cert_require_permission($user,'certificates.smart_fix');

// Certificate workbooks are import-only now. Never call a Sheets writer here.
json_response([
    'ok'=>false,
    'message'=>'Certificate workbook updates are disabled. Correct or review certificate data in FleetDesk; the source workbook is import-only.',
],409);
