<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$appRoot=getenv('FLEET_APP_ROOT')?:'/var/www/fleet-management';
if(!is_file($appRoot.'/includes/bootstrap.php')){fwrite(STDERR,"FleetDesk app not found at {$appRoot}. Set FLEET_APP_ROOT to the VPS app directory.\n");exit(2);}
$files=['index.php','includes/certificate-auth.php','assets/js/operations.js','assets/js/asset-links.js','assets/js/sidebar-menu-search.js','assets/css/app.css'];
foreach($files as $relative){if(!is_file(__DIR__.'/files/'.$relative))throw new RuntimeException('Package file missing: '.$relative);}
$backup=$appRoot.'/deployment/backups/fleet-ops-pages-'.date('Ymd-His');
if(!mkdir($backup,0750,true)&&!is_dir($backup))throw new RuntimeException('Could not create backup directory.');
foreach($files as $relative){$target=$appRoot.'/'.$relative;if(is_file($target)){if(!is_dir(dirname($backup.'/'.$relative)))mkdir(dirname($backup.'/'.$relative),0750,true);if(!copy($target,$backup.'/'.$relative))throw new RuntimeException('Could not back up '.$relative);}}
foreach($files as $relative){$source=__DIR__.'/files/'.$relative;$target=$appRoot.'/'.$relative;if(!is_dir(dirname($target))&&!mkdir(dirname($target),0755,true)&&!is_dir(dirname($target)))throw new RuntimeException('Could not create destination directory for '.$relative);if(!copy($source,$target))throw new RuntimeException('Could not install '.$relative);@chmod($target,0644);}
passthru(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($appRoot.'/index.php'),$code);if($code!==0)throw new RuntimeException('Installed index.php failed PHP syntax validation.');
echo "Fleet operations pages and asset-link pagination deployed.\nBackup: {$backup}\nInstalled: ".implode(', ',$files)."\n";
