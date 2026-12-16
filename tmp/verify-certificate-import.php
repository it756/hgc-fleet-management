<?php
require 'includes/bootstrap.php'; $d=fleet_db();
foreach([
 'new workbook mirrors'=>"SELECT COUNT(*) FROM certificate_sheet_register_values WHERE origin='SHEET_IMPORT'",
 'new workbook exact matched certificate values'=>"SELECT COUNT(*) FROM certificate_sheet_register_values WHERE origin='SHEET_IMPORT' AND asset_match_status='MATCHED'",
 'new approved workbook certificate submissions'=>"SELECT COUNT(*) FROM certificate_submissions WHERE record_source='LEGACY_SHEET' AND status='APPROVED' AND source_legacy_value_id IS NOT NULL",
 'superseded old workbook submissions'=>"SELECT COUNT(*) FROM certificate_submissions WHERE record_source='LEGACY_SHEET' AND status='SUPERSEDED' AND source_legacy_value_id IS NULL",
 'driver rows'=>"SELECT COUNT(*) FROM drivers",
 'flatbed scope mirror values'=>"SELECT COUNT(*) FROM certificate_sheet_register_values WHERE origin='SHEET_IMPORT' AND asset_scope='FLATBED'",
 'certificate sync setting'=>"SELECT setting_value FROM system_settings WHERE setting_key='certificate_sheet_sync_enabled'"
] as $k=>$sql){echo $k.': '.$d->query($sql)->fetchColumn()."\n";}
