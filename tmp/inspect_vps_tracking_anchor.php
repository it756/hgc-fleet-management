<?php
$s=file_get_contents('/var/www/fleet-management/index.php');
$start="elseif(\$page==='tracking'):?>";
echo 'tracking_count='.substr_count($s,$start).PHP_EOL;
$a=strpos($s,$start);echo 'tracking_pos='.($a===false?'missing':$a).PHP_EOL;
if($a!==false){$from=$a+strlen($start);foreach(['<?php elseif','<?php else:','<?php endif?>'] as $marker){$p=strpos($s,$marker,$from);echo str_replace(['<','>','?',' '],'',$marker).'='.($p===false?'missing':$p).PHP_EOL;if($p!==false)echo substr($s,$p,100).PHP_EOL;}}
