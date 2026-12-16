<?php
declare(strict_types=1);

function naviafri_settings(): array
{
    $dir=realpath(dirname(GOOGLE_CREDENTIALS_FILE));
    if(!$dir||!is_dir($dir)||str_starts_with(strtolower($dir),strtolower(realpath(dirname(__DIR__)).DIRECTORY_SEPARATOR))) throw new RuntimeException('Naviafri secure settings directory is unavailable.');
    $key=file_get_contents($dir.'/fleet-pilot-master.key');$box=json_decode((string)file_get_contents($dir.'/fleet-pilot-settings.enc'),true);
    if(!is_string($key)||strlen($key)!==32||!is_array($box))throw new RuntimeException('Naviafri API credentials are not configured. Save them in FleetDesk Settings first.');
    $iv=base64_decode((string)($box['iv']??''),true);$tag=base64_decode((string)($box['tag']??''),true);$cipher=base64_decode((string)($box['ciphertext']??''),true);
    if($iv===false||$tag===false||$cipher===false)throw new RuntimeException('Naviafri API settings are unreadable.');
    $plain=openssl_decrypt($cipher,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,'fleet-pilot-settings-v1');$settings=is_string($plain)?json_decode($plain,true):null;
    if(!is_array($settings)||empty($settings['username'])||empty($settings['password']))throw new RuntimeException('Naviafri API credentials are not configured.');
    return array_merge(['endpoint'=>'https://gps.naviafri.com/api/api.php','command_parameter'=>'cmd','list_command'=>'list'],$settings);
}

function naviafri_fetch_vehicles(): array
{
    $s=naviafri_settings();if(!function_exists('curl_init'))throw new RuntimeException('PHP cURL is not enabled.');
    $parts=parse_url($s['endpoint']);$query=[];parse_str((string)($parts['query']??''),$query);$query[$s['command_parameter']]=$s['list_command'];
    $url=preg_replace('/\?.*$/','',$s['endpoint']).'?'.http_build_query($query,'','&',PHP_QUERY_RFC3986);
    $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>12,CURLOPT_TIMEOUT=>45,CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_USERPWD=>$s['username'].':'.$s['password'],CURLOPT_HTTPHEADER=>['Accept: application/json'],CURLOPT_FOLLOWLOCATION=>false,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
    $raw=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
    if(!is_string($raw)||$status<200||$status>=300)throw new RuntimeException('Naviafri API request failed (HTTP '.$status.').'.($err!==''?' '.$err:''));
    $data=json_decode($raw,true);if(!is_array($data))throw new RuntimeException('Naviafri returned invalid JSON.');
    $rows=$data['list']??$data['vehicles']??$data['data']??null;if(!is_array($rows))throw new RuntimeException('Naviafri did not return a vehicle list.');
    $rows=array_values($rows);if(!$rows)throw new RuntimeException('Naviafri returned an empty vehicle list; refusing to mark current trackers inactive.');return $rows;
}

function naviafri_norm(string $value): string { return strtoupper((string)preg_replace('/[^A-Z0-9]/','',strtoupper(trim($value)))); }
function naviafri_driver(PDO $db): string { return defined('DB_DRIVER')?(string)constant('DB_DRIVER'):(string)$db->getAttribute(PDO::ATTR_DRIVER_NAME); }
function naviafri_expected_type(string $type): ?string
{
    return match(strtolower(trim($type))){'truck','horse','truck head'=>'TRUCK_HEAD','tanker'=>'TANKER_TRAILER','flatbed'=>'FLATBED_TRAILER',default=>null};
}
function naviafri_source_id(PDO $db): int
{
    $q=$db->prepare('SELECT id FROM spreadsheet_sources WHERE source_code=?');$q->execute(['NAVIAFRI_LIVE']);$id=(int)$q->fetchColumn();if($id)return $id;
    $sql=naviafri_driver($db)==='pgsql'?"INSERT INTO spreadsheet_sources(source_code,source_name,spreadsheet_id,spreadsheet_url,access_mode,is_active) VALUES(?,?,?,?,?,1) ON CONFLICT(source_code) DO NOTHING":"INSERT INTO spreadsheet_sources(source_code,source_name,spreadsheet_id,spreadsheet_url,access_mode,is_active) VALUES(?,?,?,?,?,1) ON DUPLICATE KEY UPDATE source_code=VALUES(source_code)";
    $db->prepare($sql)->execute(['NAVIAFRI_LIVE','Naviafri live tracking','naviafri-api',null,'READ_ONLY']);$q->execute(['NAVIAFRI_LIVE']);$id=(int)$q->fetchColumn();if(!$id)throw new RuntimeException('Could not create the Naviafri source register.');return $id;
}
function naviafri_upsert_object(PDO $db,int $sourceId,string $code,?int $assetId): int
{
    $driver=naviafri_driver($db);
    if($driver==='pgsql')$sql='INSERT INTO tracking_objects(tracking_object_code,source_id,asset_id,first_seen_at,last_seen_at,is_active) VALUES(?,?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,1) ON CONFLICT(source_id,tracking_object_code) DO UPDATE SET asset_id=EXCLUDED.asset_id,last_seen_at=CURRENT_TIMESTAMP,is_active=1';
    else $sql='INSERT INTO tracking_objects(tracking_object_code,source_id,asset_id,first_seen_at,last_seen_at,is_active) VALUES(?,?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP,1) ON DUPLICATE KEY UPDATE asset_id=VALUES(asset_id),last_seen_at=CURRENT_TIMESTAMP,is_active=1';
    $db->prepare($sql)->execute([$code,$sourceId,$assetId]);$q=$db->prepare('SELECT id FROM tracking_objects WHERE source_id=? AND tracking_object_code=?');$q->execute([$sourceId,$code]);return (int)$q->fetchColumn();
}
function naviafri_review(PDO $db,string $vehicleId,string $registration,string $providerType,string $issue,string $detail,?int $candidateId): void
{
    $now=date('Y-m-d H:i:s');$q=$db->prepare('SELECT id,review_status FROM naviafri_match_reviews WHERE provider_vehicle_id=? AND issue_type=?');$q->execute([$vehicleId,$issue]);$old=$q->fetch();
    if($old){$status=$old['review_status']==='PENDING'?'PENDING':$old['review_status'];$db->prepare('UPDATE naviafri_match_reviews SET registration=?,provider_type=?,issue_detail=?,candidate_asset_id=?,last_seen_at=?,review_status=? WHERE id=?')->execute([$registration,$providerType,$detail,$candidateId,$now,$status,(int)$old['id']]);}
    else $db->prepare('INSERT INTO naviafri_match_reviews(provider_vehicle_id,registration,provider_type,issue_type,issue_detail,candidate_asset_id,review_status,first_seen_at,last_seen_at) VALUES(?,?,?,?,?,?,\'PENDING\',?,?)')->execute([$vehicleId,$registration,$providerType,$issue,$detail,$candidateId,$now,$now]);
}
function naviafri_insert_snapshot(PDO $db,int $objectId,array $row): bool
{
    $status=is_array($row['status']??null)?$row['status']:[];$epoch=(int)($status['unixtimestamp']??0);$observed=$epoch>0?gmdate('Y-m-d H:i:s',$epoch):date('Y-m-d H:i:s');
    $q=$db->prepare('SELECT id,latitude,longitude FROM tracking_snapshots WHERE tracking_object_id=? AND observed_at=? ORDER BY id DESC LIMIT 1');$q->execute([$objectId,$observed]);$existing=$q->fetch();
    $lat=is_numeric($status['lat']??null)?(float)$status['lat']:null;$lon=is_numeric($status['lon']??null)?(float)$status['lon']:null;$speed=is_numeric($status['speed']??null)?(float)$status['speed']:null;
    $raw=['vehiclenumber'=>$row['vehiclenumber']??null,'type'=>$row['type']??null,'model'=>$row['model']??null,'current_mileage'=>$row['current_mileage']??null,'driver_name'=>$row['driver_name']??null,'vin'=>$row['vin']??null,'sensors'=>$row['sensors']??null,'sensors_status'=>$row['sensors_status']??null,'status'=>$status];
    $values=[(string)($row['type']??'Unknown'),(string)($status['firing']??''),$lat,$lon,date('Y-m-d H:i:s'),json_encode($raw,JSON_UNESCAPED_SLASHES)];
    $sameLocation=$existing && (($existing['latitude']===null&&$lat===null&&$existing['longitude']===null&&$lon===null)||($existing['latitude']!==null&&$existing['longitude']!==null&&$lat!==null&&$lon!==null&&(float)$existing['latitude']===(float)$lat&&(float)$existing['longitude']===(float)$lon));
    if($sameLocation){$db->prepare('UPDATE tracking_snapshots SET status_text=?,status_code=?,imported_at=?,raw_data=? WHERE id=?')->execute([$values[0],$values[1],$values[4],$values[5],$existing['id']]);return false;}
    $db->prepare('INSERT INTO tracking_snapshots(tracking_object_id,status_text,status_code,latitude,longitude,observed_at,imported_at,raw_data) VALUES(?,?,?,?,?,?,?,?)')->execute([$objectId,$values[0],$values[1],$values[2],$values[3],$observed,$values[4],$values[5]]);return true;
}
function naviafri_sync(PDO $db): array
{
    $rows=naviafri_fetch_vehicles();$sourceId=naviafri_source_id($db);$db->prepare('UPDATE tracking_objects SET is_active=0 WHERE source_id=?')->execute([$sourceId]);$assets=[];$seen=[];
    $q=$db->query("SELECT a.id,a.primary_identifier,t.type_code FROM assets a JOIN asset_types t ON t.id=a.asset_type_id WHERE a.is_active=1");
    foreach($q as $a){$key=naviafri_norm((string)$a['primary_identifier']);if($key!=='')$assets[$key][]=$a;}
    foreach($db->query("SELECT ai.normalized_value,a.id,t.type_code FROM asset_identifiers ai JOIN assets a ON a.id=ai.asset_id JOIN asset_types t ON t.id=a.asset_type_id WHERE a.is_active=1") as $a){$key=naviafri_norm((string)$a['normalized_value']);if($key!=='')$assets[$key][]=$a;}
    $matched=0;$snapshots=0;
    foreach($rows as $r){if(!is_array($r))continue;$vehicleId=trim((string)($r['agentid']??$r['veh_id']??$r['imei']??''));if($vehicleId==='')continue;$vehicleId=substr($vehicleId,0,120);$registration=trim((string)($r['vehiclenumber']??''));$key=naviafri_norm($registration);$type=trim((string)($r['type']??''));$expected=naviafri_expected_type($type);$candidates=$key!==''?($assets[$key]??[]):[];
        $unique=[];foreach($candidates as $candidate)$unique[(int)$candidate['id']]=$candidate;$candidates=array_values($unique);$issue='';$detail='';$candidateId=count($candidates)===1?(int)$candidates[0]['id']:null;$assetId=null;
        $existingQ=$db->prepare('SELECT id,asset_id FROM tracking_objects WHERE source_id=? AND tracking_object_code=?');$existingQ->execute([$sourceId,$vehicleId]);$existingObject=$existingQ->fetch();$existingAssetId=$existingObject&&$existingObject['asset_id']!==null?(int)$existingObject['asset_id']:null;
        if($key===''||count($candidates)===0){$issue='UNMATCHED';$detail=$key===''?'Naviafri did not provide a vehicle registration to match.':'No active FleetDesk asset has this exact normalized identifier.';}
        elseif(count($candidates)>1){$issue='AMBIGUOUS';$detail='The identifier matches more than one active FleetDesk asset; review the correct record.';$candidateId=null;}
        elseif($expected===null||$candidates[0]['type_code']!==$expected){$issue='TYPE_CONFLICT';$detail='Naviafri type “'.$type.'” does not match FleetDesk type “'.$candidates[0]['type_code'].'”.';}
        else{$assetId=(int)$candidates[0]['id'];$test=$db->prepare('SELECT asset_id FROM tracking_objects WHERE source_id=? AND tracking_object_code=?');$test->execute([$sourceId,$vehicleId]);$existing=$test->fetchColumn();if($existing!==false&&$existing!==null&&(int)$existing!==$assetId){$issue='LINK_CONFLICT';$detail='This Naviafri tracker is already linked to a different FleetDesk asset.';$assetId=null;}}
        if($issue!==''){$db->prepare("UPDATE naviafri_match_reviews SET review_status='RESOLVED',reviewed_at=CURRENT_TIMESTAMP WHERE provider_vehicle_id=? AND review_status='PENDING' AND issue_type<>?")->execute([$vehicleId,$issue]);naviafri_review($db,$vehicleId,$registration,$type,$issue,$detail,$candidateId);}
        else $db->prepare("UPDATE naviafri_match_reviews SET review_status='RESOLVED',reviewed_at=CURRENT_TIMESTAMP,candidate_asset_id=? WHERE provider_vehicle_id=? AND review_status='PENDING'")->execute([$assetId,$vehicleId]);
        $storedAssetId=$assetId??$existingAssetId;$objectId=naviafri_upsert_object($db,$sourceId,$vehicleId,$storedAssetId);if(naviafri_insert_snapshot($db,$objectId,$r))$snapshots++;if($storedAssetId!==null)$matched++;$seen[$vehicleId]=true;
    }
    if($seen){$marks=implode(',',array_fill(0,count($seen),'?'));$db->prepare("UPDATE naviafri_match_reviews SET review_status='RESOLVED',reviewed_at=CURRENT_TIMESTAMP WHERE review_status='PENDING' AND provider_vehicle_id NOT IN ($marks)")->execute(array_keys($seen));}
    $driver=naviafri_driver($db);$db->exec("DELETE FROM tracking_snapshots WHERE observed_at IS NOT NULL AND observed_at < ".($driver==='pgsql'?"CURRENT_TIMESTAMP - INTERVAL '30 days'":"DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 30 DAY)"));
    $sql=$driver==='pgsql'?'INSERT INTO system_settings(setting_key,setting_value,description) VALUES(?,?,?) ON CONFLICT(setting_key) DO UPDATE SET setting_value=EXCLUDED.setting_value':'INSERT INTO system_settings(setting_key,setting_value,description) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)';
    $db->prepare($sql)->execute(['naviafri_last_sync_at',date('Y-m-d H:i:s'),'Last successful Naviafri list sync']);
    $pending=(int)$db->query("SELECT COUNT(*) FROM naviafri_match_reviews WHERE review_status='PENDING'")->fetchColumn();
    return ['vehicles'=>count($rows),'matched'=>$matched,'review_cases_pending'=>$pending,'new_snapshots'=>$snapshots,'synced_at'=>date('Y-m-d H:i:s')];
}
