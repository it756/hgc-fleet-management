<?php
require 'includes/bootstrap.php'; $d=fleet_db();
foreach(['certificate_amendments','certificate_sheet_sync_queue'] as $t){$q=$d->query("SELECT COUNT(*) FROM $t a JOIN certificate_submissions s ON s.id=a.certificate_submission_id WHERE s.record_source='LEGACY_SHEET'"); echo "$t legacy refs ".$q->fetchColumn()."\n";}
$q=$d->query("SELECT COUNT(*) FROM certificate_submissions child JOIN certificate_submissions p ON p.id=child.replaces_submission_id WHERE p.record_source='LEGACY_SHEET' AND child.record_source='WORKFLOW'"); echo 'workflow replacements pointing at old imports '.$q->fetchColumn()."\n";
