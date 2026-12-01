<?php
const ABSPATH='/';
function add_action(...$args){}
function get_user_by($type,$id){return (object)['ID'=>$id,'roles'=>$id===99?['administrator']:['gb_cleaner']];}
function get_user_meta($id,$key,$single=true){return $GLOBALS['meta'][$id][$key]??'';}
function update_user_meta($id,$key,$v){$GLOBALS['meta'][$id][$key]=$v;}
function sanitize_text_field($v){return strip_tags($v);}
function get_post_field($key,$id){return $id;}
function get_post_status($id){return $GLOBALS['statuses'][$id]??'draft';}
function gb_get_cleaner_vetting_gaps($id){return ['Photo ID','DBS'];}
function gb_cleaner_is_fully_verified($id){return $id===4;}
function gb_is_email_verification_enabled(){return true;}
function wp_date($format,$at){return date($format,$at);}
function gb_cleaner_verification_missing($id,$context){return $GLOBALS['missing']??[];}
require __DIR__ . '/../remote-sync/thegreenbroom/inc/onboarding-progress.php';
function expect($condition,$message){if(!$condition)throw new RuntimeException($message);}
$GLOBALS['meta'][1]['gb_email_verified']='0';
$GLOBALS['meta'][1]['gb_email_verification_expires']=time()-1;
expect(gb_onboarding_stage(1)['label']==='1 · Verify email','Unverified user is at email step');
expect(strpos(gb_onboarding_stage(1)['detail'],'expired')!==false,'Expired link explained');
$GLOBALS['meta'][2]['gb_email_verified']='1';
expect(gb_onboarding_stage(2)['label']==='2 · Complete checks','Verified draft is at vetting step');
expect(strpos(gb_onboarding_stage(2)['detail'],'unknown')!==false,'No telemetry must not imply abandonment');
$GLOBALS['statuses'][3]='pending';
expect(gb_onboarding_stage(3)['label']==='3 · In review','Pending review stage');
expect(gb_onboarding_stage(4)['label']==='4 · Approved','Approved stage');
$GLOBALS['statuses'][5]='publish';
expect(gb_onboarding_stage(5)['label']==='Live · checks due','Legacy live record must remain explicit');
gb_onboarding_record(2,'vetting');
expect(isset($GLOBALS['meta'][2]['gb_onboarding_events']['vetting']['at']),'Milestone is recorded');
gb_onboarding_record(2,'untrusted-event','arbitrary');
expect(!isset($GLOBALS['meta'][2]['gb_onboarding_events']['untrusted-event']),'Unknown event rejected');
gb_onboarding_record(99,'vetting');
expect(empty($GLOBALS['meta'][99]),'Staff visits must not become cleaner activity');
expect(!isset(gb_onboarding_validation_fields()['password']),'Sensitive values are not allowed');
echo "Onboarding stage checks passed.\n";

$GLOBALS['missing']=['Reference 1 (how you know them, and confirmation they are not a relative)','DBS Certificate'];
$items=gb_cleaner_saved_checklist(2);
expect(count($items)===6,'Checklist has six requirements');
expect(count(array_filter($items,function($i){return $i['saved'];}))===4,'Partial references count as incomplete');
expect(!$items[2]['saved'] && !$items[3]['saved'],'DBS and reference gaps map to the right sections');
$GLOBALS['missing']=[];
expect(count(array_filter(gb_cleaner_saved_checklist(2),function($i){return $i['saved'];}))===6,'Complete data counts as saved, not approved');
echo "Saved checklist checks passed.\n";
