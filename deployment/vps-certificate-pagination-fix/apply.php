<?php
declare(strict_types=1);
$root=getenv('FLEET_APP_ROOT')?:'/var/www/fleet-management';
$changes=json_decode((string)file_get_contents(__DIR__.'/changes.json'),true,512,JSON_THROW_ON_ERROR);
$updated=[];
foreach($changes as [$file,$old,$new]){
    if(!isset($updated[$file])){$path=$root.'/'.$file;if(!is_file($path))throw new RuntimeException("Missing $file");$updated[$file]=file_get_contents($path);}
    $text=$updated[$file];
    if(str_contains($text,$new))continue;
    if(substr_count($text,$old)!==1)throw new RuntimeException("Update anchor mismatch in $file. No files changed.");
    $updated[$file]=str_replace($old,$new,$text);
}
$index=&$updated['certificates.php'];
foreach(['assets/css/certificates.css','assets/js/certificates.js','assets/js/report-export.js'] as $asset){
    $pattern='~'.preg_quote($asset,'~').'\\?v=(\\d+)~';
    $index=preg_replace_callback($pattern,static fn($m)=>$asset.'?v='.((int)$m[1]+1),$index,1,$count);
    if($count!==1)throw new RuntimeException("Cache version not found for $asset. No files changed.");
}
unset($index);
$cssFile='assets/css/certificates.css';$css=(string)file_get_contents($root.'/'.$cssFile);
if(!str_contains($css,'.cert-record-size{'))$css.="\n.cert-record-size{display:flex;align-items:center;gap:8px;color:#52647a;font-weight:600;white-space:nowrap}.cert-record-size select{min-height:36px;padding:6px 10px;border:1px solid #d6dee8;border-radius:8px;background:#fff;color:#243b55;font:inherit}.cert-record-pagination{flex-wrap:wrap;gap:12px}.cert-record-pagination>div{align-items:center;flex-wrap:wrap}\n";
$updated[$cssFile]=$css;
$control='assets/js/certificate-report-controls.js';$updated[$control]=file_get_contents(__DIR__.'/files/'.$control);
if(!is_string($updated[$control])||$updated[$control]==='')throw new RuntimeException('Report controls are missing. No files changed.');
foreach($updated as $file=>$text)if(str_ends_with($file,'.php'))token_get_all($text,TOKEN_PARSE);
$backup=$root.'/deployment/backups/certificate-pagination-'.date('Ymd-His');
if(!mkdir($backup,0750,true)&&!is_dir($backup))throw new RuntimeException('Could not create backup.');
foreach($updated as $file=>$text){$src=$root.'/'.$file;if(is_file($src)){$dest=$backup.'/'.$file;if(!is_dir(dirname($dest)))mkdir(dirname($dest),0750,true);if(!copy($src,$dest))throw new RuntimeException("Backup failed for $file.");}}
foreach($updated as $file=>$text){$dest=$root.'/'.$file;if(!is_dir(dirname($dest)))mkdir(dirname($dest),0755,true);if(file_put_contents($dest,$text)===false)throw new RuntimeException("Could not write $file. Backup: $backup");}
echo "Certificate report pagination updated.\nBackup: $backup\n";
