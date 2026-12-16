<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../includes/bootstrap.php';
require_once __DIR__.'/../includes/naviafri-live.php';
if(!in_array('--apply',$argv,true)){fwrite(STDERR,"This worker requires --apply.\n");exit(2);}
$db=fleet_db();
try{$db->beginTransaction();$summary=naviafri_sync($db);$db->commit();echo json_encode(['ok'=>true]+$summary,JSON_UNESCAPED_SLASHES).PHP_EOL;}catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,'Naviafri sync failed: '.$e->getMessage().PHP_EOL);error_log('Naviafri sync worker: '.$e->getMessage());exit(1);}
