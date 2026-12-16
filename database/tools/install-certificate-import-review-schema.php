<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once dirname(__DIR__,2).'/includes/bootstrap.php';
$file=DB_DRIVER==='pgsql'?dirname(__DIR__).'/migrations/postgres/002_certificate_import_exception_actions.sql':dirname(__DIR__).'/migrations/20261204_certificate_import_exception_actions.sql';
if(!is_file($file))throw new RuntimeException('Certificate import review migration is missing.');
$sql=file_get_contents($file);if(!is_string($sql))throw new RuntimeException('Could not read certificate import review migration.');
if(DB_DRIVER==='pgsql')$sql=preg_replace('/^BEGIN;\s*|\s*COMMIT;\s*$/','',$sql)??$sql;
fleet_db()->exec($sql);
echo "Certificate import exception review schema installed for ".DB_DRIVER.".\n";
