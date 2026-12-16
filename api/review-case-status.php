<?php
declare(strict_types=1);
require_once __DIR__.'/../includes/certificate-auth.php';
$user=fleet_cert_require_user();
fleet_cert_require_permission($user,'reviews.dismiss');
if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')json_response(['ok'=>false,'message'=>'Method not allowed.'],405);
fleet_cert_require_same_origin_post();
$input=json_decode((string)file_get_contents('php://input'),true);
if(!is_array($input))json_response(['ok'=>false,'message'=>'Invalid review decision.'],400);
$id=(int)($input['case_id']??0);$action=(string)($input['action']??'');
if($id<1||!in_array($action,['ignore','restore'],true))json_response(['ok'=>false,'message'=>'Choose a valid review case action.'],400);
$db=fleet_db();
try{
 $db->beginTransaction();$q=$db->prepare('SELECT id,case_status,case_type FROM reconciliation_cases WHERE id=? FOR UPDATE');$q->execute([$id]);$case=$q->fetch();
 if(!$case)throw new InvalidArgumentException('Review case not found.');
 if($action==='ignore'&&!in_array($case['case_status'],['OPEN','IN_REVIEW'],true))throw new InvalidArgumentException('Only open review cases can be ignored.');
 if($action==='restore'&&$case['case_status']!=='DISMISSED')throw new InvalidArgumentException('Only ignored review cases can be restored.');
 $next=$action==='ignore'?'DISMISSED':'OPEN';$db->prepare('UPDATE reconciliation_cases SET case_status=? WHERE id=?')->execute([$next,$id]);
 fleet_cert_log($db,(int)$user['id'],$action==='ignore'?'IGNORE':'RESTORE','RECONCILIATION_CASE',$id,($action==='ignore'?'Ignored':'Restored').' review case '.$id.' ('.$case['case_type'].').');
 $db->commit();json_response(['ok'=>true,'case_id'=>$id,'case_status'=>$next,'message'=>$action==='ignore'?'Review case ignored. You can find it again by filtering status to Ignored.':'Review case restored to the open queue.']);
}catch(InvalidArgumentException $e){if($db->inTransaction())$db->rollBack();json_response(['ok'=>false,'message'=>$e->getMessage()],400);}catch(Throwable $e){if($db->inTransaction())$db->rollBack();error_log('Review case status: '.$e->getMessage());json_response(['ok'=>false,'message'=>'Could not update the review case.'],500);}
