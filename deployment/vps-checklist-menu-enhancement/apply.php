<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$appRoot=getenv('FLEET_APP_ROOT')?:'/var/www/fleet-management';
$files=['index.php','includes/certificate-auth.php','assets/js/sidebar-menu-search.js','assets/js/checklist-management.js','assets/css/sidebar-menu-search.css','assets/css/app.css'];
foreach($files as $relative){if(!is_file(__DIR__.'/files/'.$relative))throw new RuntimeException('Package file missing: '.$relative);}
$stamp=date('Ymd-His');$backup=$appRoot.'/deployment/backups/checklist-menu-enhancement-'.$stamp;
if(!mkdir($backup,0750,true)&&!is_dir($backup))throw new RuntimeException('Could not create backup directory.');
foreach($files as $relative){$target=$appRoot.'/'.$relative;if(is_file($target)){if(!is_dir(dirname($backup.'/'.$relative)))mkdir(dirname($backup.'/'.$relative),0750,true);if(!copy($target,$backup.'/'.$relative))throw new RuntimeException('Could not back up '.$relative);}}
foreach($files as $relative){$source=__DIR__.'/files/'.$relative;$target=$appRoot.'/'.$relative;if(!is_dir(dirname($target))&&!mkdir(dirname($target),0755,true)&&!is_dir(dirname($target)))throw new RuntimeException('Could not create destination for '.$relative);if(!copy($source,$target))throw new RuntimeException('Could not install '.$relative);@chmod($target,0644);}
if(PHP_BINARY!=='' && is_file($appRoot.'/index.php')){passthru(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($appRoot.'/index.php'),$code);if($code!==0)throw new RuntimeException('Installed index.php failed PHP syntax validation.');}
echo "Checklist and sidebar search update deployed.\nBackup: {$backup}\nInstalled: ".implode(', ',$files)."\n";
