<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$appRoot=getenv('FLEET_APP_ROOT')?:'/var/www/fleet-management';
if(!is_file($appRoot.'/includes/bootstrap.php')){fwrite(STDERR,"FleetDesk app not found at {$appRoot}. Set FLEET_APP_ROOT to the VPS application directory.\n");exit(2);}
require_once $appRoot.'/includes/bootstrap.php';
$files=[
 'api/certificate-import-review.php',
 'api/review-case-status.php',
 'api/reports.php',
 'api/ai-assistant.php',
 'includes/certificate-auth.php',
 'index.php',
 'api/certificate-legacy-smart-fix.php',
 'api/certificate-settings.php',
 'certificate-import-review.php',
 'certificates.php',
 'google/certificate-sheet-sync.php',
 'assets/css/certificate-import-review.css',
 'assets/css/driver-fitness.css',
 'assets/css/review-queue.css',
 'assets/js/certificate-import-review.js',
 'assets/js/review-queue.js',
 'assets/js/app.js',
 'assets/js/fleet-ai.js',
];
$stamp=date('Ymd-His');$backup=$appRoot.'/deployment/backups/certificate-exception-review-'.$stamp;
if(!mkdir($backup,0750,true)&&!is_dir($backup))throw new RuntimeException('Could not create an application backup directory.');
foreach($files as $relative){$source=__DIR__.'/files/'.$relative;$target=$appRoot.'/'.$relative;if(!is_file($source))throw new RuntimeException('Package file is missing: '.$relative);if(is_file($target)){if(!is_dir(dirname($backup.'/'.$relative)))mkdir(dirname($backup.'/'.$relative),0750,true);if(!copy($target,$backup.'/'.$relative))throw new RuntimeException('Could not back up: '.$relative);}}
$db=fleet_db();
$driver=strtolower((string)$db->getAttribute(PDO::ATTR_DRIVER_NAME));
if(!in_array($driver,['mysql','pgsql'],true))throw new RuntimeException('Unsupported database driver: '.$driver);
$migration=$driver==='pgsql'?__DIR__.'/files/database/migrations/postgres/002_certificate_import_exception_actions.sql':__DIR__.'/files/database/migrations/20261204_certificate_import_exception_actions.sql';
if(!is_file($migration))throw new RuntimeException('Database migration file is missing.');
$sql=(string)file_get_contents($migration);
$sql=preg_replace('/^\s*--.*$/m','',$sql)??$sql;
$sql=preg_replace('/^BEGIN;\s*|\s*COMMIT;\s*$/','',$sql)??$sql;
foreach(array_filter(array_map('trim',explode(';',$sql))) as $statement)$db->exec($statement);
foreach($files as $relative){$source=__DIR__.'/files/'.$relative;$target=$appRoot.'/'.$relative;if(!is_dir(dirname($target))&&!mkdir(dirname($target),0755,true)&&!is_dir(dirname($target)))throw new RuntimeException('Could not create destination directory for: '.$relative);if(!copy($source,$target))throw new RuntimeException('Could not install: '.$relative);@chmod($target,0644);}
$page=$appRoot.'/certificate-import-review.php';$contents=(string)file_get_contents($page);$contents=str_replace('certificate-import-review.css?v=1','certificate-import-review.css?v=2',$contents);$contents=str_replace('certificate-import-review.js?v=1','certificate-import-review.js?v=2',$contents);file_put_contents($page,$contents,LOCK_EX);
echo "Certificate exception review deployed.\nBackup: {$backup}\nDatabase: ".$driver."\nInstalled: ".implode(', ',$files)."\n";
