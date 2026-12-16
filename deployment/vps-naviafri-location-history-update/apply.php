<?php
declare(strict_types=1);
$root=getenv('FLEET_APP_ROOT')?:'/var/www/fleet-management';$pkg=__DIR__.'/files';
if(!is_file($root.'/index.php')||!is_file($root.'/includes/certificate-auth.php')){fwrite(STDERR,"FleetDesk application files were not found.\n");exit(1);}
$targets=['api/naviafri-live.php','assets/js/naviafri-history.js','assets/css/naviafri-history.css'];foreach($targets as $f)if(!is_file($pkg.'/'.$f)){fwrite(STDERR,"Package file missing: $f\n");exit(1);}if(!is_file($pkg.'/vehicle-location-history-page.html')){fwrite(STDERR,"History page fragment is missing.\n");exit(1);}
$stamp=date('Ymd-His');$backup=$root.'/deployment/backups/naviafri-location-history-'.$stamp;mkdir($backup,0750,true);
foreach(array_merge($targets,['index.php','includes/certificate-auth.php']) as $f){$src=$root.'/'.$f;if(is_file($src)){$dest=$backup.'/'.$f;if(!is_dir(dirname($dest)))mkdir(dirname($dest),0750,true);copy($src,$dest);}}
$authPath=$root.'/includes/certificate-auth.php';$auth=file_get_contents($authPath);$nav="['tracking','Tracking & yards','⌖','page.tracking','index.php?page=tracking'],['reviews'";$newNav="['tracking','Tracking & yards','⌖','page.tracking','index.php?page=tracking'],['vehicle-location-history','Vehicle location history','◷','page.tracking','index.php?page=vehicle-location-history'],['reviews'";
if(!str_contains($auth,"['vehicle-location-history','Vehicle location history'")){if(substr_count($auth,$nav)!==1){fwrite(STDERR,"Navigation insertion point not found exactly once.\n");exit(1);}$auth=str_replace($nav,$newNav,$auth);$group="'tracking','reviews','reports'";if(substr_count($auth,$group)!==1){fwrite(STDERR,"Navigation group insertion point not found exactly once.\n");exit(1);}$auth=str_replace($group,"'tracking','vehicle-location-history','reviews','reports'",$auth);$authChanged=true;}else{$authChanged=false;}
$indexPath=$root.'/index.php';$index=file_get_contents($indexPath);
$replacements=[
 "'tracking'=>'Tracking & Yards','reviews'"=>"'tracking'=>'Tracking & Yards','vehicle-location-history'=>'Vehicle Location History','reviews'",
 "'tracking'=>'page.tracking','reviews'"=>"'tracking'=>'page.tracking','vehicle-location-history'=>'page.tracking','reviews'",
 "<?php elseif(\$page==='tracking'):?>"=>"<?php elseif(\$page==='vehicle-location-history'):?>".file_get_contents($pkg.'/vehicle-location-history-page.html')."<?php elseif(\$page==='tracking'):?>",
 "<?php if(\$page==='tracking'):?><link rel=\"stylesheet\" href=\"assets/css/naviafri-live.css?v=8\"><?php endif?>"=>"<?php if(\$page==='tracking'):?><link rel=\"stylesheet\" href=\"assets/css/naviafri-live.css?v=8\"><?php endif?><?php if(\$page==='vehicle-location-history'):?><link rel=\"stylesheet\" href=\"assets/css/naviafri-history.css?v=1\"><?php endif?>",
 "<?php if(\$page==='tracking'):?><script src=\"assets/js/naviafri-live.js?v=9\"></script><?php endif?>"=>"<?php if(\$page==='tracking'):?><script src=\"assets/js/naviafri-live.js?v=9\"></script><?php endif?><?php if(\$page==='vehicle-location-history'):?><script src=\"assets/js/naviafri-history.js?v=1\"></script><?php endif?>"
];
foreach($replacements as $old=>$new){$oldCount=substr_count($index,$old);if($oldCount===1){$index=str_replace($old,$new,$index);}elseif($oldCount===0&&substr_count($index,$new)===1){continue;}else{fwrite(STDERR,"Index insertion point mismatch for: ".substr($old,0,80)."\nNo application files were installed.\n");exit(1);}}
if($authChanged&&file_put_contents($authPath,$auth)===false)throw new RuntimeException('Could not update the sidebar menu.');
foreach($targets as $f){$dest=$root.'/'.$f;if(!is_dir(dirname($dest)))mkdir(dirname($dest),0755,true);if(!copy($pkg.'/'.$f,$dest))throw new RuntimeException("Could not install $f");}
if(file_put_contents($indexPath,$index)===false)throw new RuntimeException('Could not update page routing.');
passthru(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($indexPath),$status);if($status!==0)throw new RuntimeException('Updated index.php failed PHP syntax validation.');
echo "Vehicle Location History deployed.\nBackup: $backup\nInstalled: index.php, includes/certificate-auth.php, api/naviafri-live.php, assets/js/naviafri-history.js, assets/css/naviafri-history.css\n";
