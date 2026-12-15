<?php
const HOUR_IN_SECONDS=3600;
function is_user_logged_in(){return true;}
function wp_get_current_user(){return (object)['ID'=>7];}
function get_posts($args){return [(object)['ID'=>8,'post_status'=>'draft']];}
function get_post_meta(...$args){return '';}
function wp_verify_nonce($v,$action){return $v==='valid';}
function gb_onboarding_record($uid,$event,$detail=''){$GLOBALS['events'][]=$event;}
function gb_rate_limit_check(...$args){return ['blocked'=>false];}
function gb_record_rate_limit_hit(...$args){}
function update_post_meta($id,$key,$v){$GLOBALS['saved'][$key]=$v;}
function delete_post_meta($id,$key){unset($GLOBALS['saved'][$key]);}
function get_post_status($id){return 'draft';}
function current_time($t){return $t==='timestamp'?time():date('Y-m-d H:i:s');}
function sanitize_text_field($v){return $v;}
function sanitize_key($v){return $v;}
function wp_unslash($v){return $v;}
function esc_html($v){return $v;}
function esc_attr($v){return $v;}
function gb_cleaner_verification_missing(...$args){return $GLOBALS['missing'];}
function gb_dbs_on_its_way($id){return false;}
function gb_application_step_defs(){return ['about'=>['label'=>'About you'],'documents'=>['label'=>'Photo ID and DBS'],'references'=>['label'=>'References'],'terms'=>['label'=>'Sign and send']];}
function gb_application_gap_step($gap){return stripos($gap,'Reference')===0?'references':(stripos($gap,'Phone')!==false?'about':'documents');}
// Not a preview: the page is opened by the cleaner themselves.
function gb_cleaner_preview_context(){return null;}
function wp_update_post($post){$GLOBALS['published']=$post;}
function gb_sync_cleaner_verification_state(...$args){}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error {function get_error_code(){return 'upload_failed';} function get_error_message(){return 'Upload failed';}}
class GB_Uploads {static function get_cleaner_verification_document(...$args){return null;} static function store_cleaner_verification_document(...$args){return new WP_Error();}}
$source=file_get_contents(__DIR__.'/../remote-sync/thegreenbroom/page-verify-profile.php');
$handler=substr($source,5,strpos($source,'// Prefill values')-5);
function run_form($save,$missing,$nonce='valid',$upload=false,$extra=[]){
    global $handler;
    $GLOBALS['saved']=[]; $GLOBALS['events']=[]; $GLOBALS['published']=null; $GLOBALS['missing']=$missing;
    $_SERVER['REQUEST_METHOD']='POST'; $_POST=['gb_upload_docs'=>1,'verify_nonce'=>$nonce,'cleaner_phone'=>'07123456789'];
    if($save)$_POST['gb_save_progress']=1;
    $_POST=array_merge($_POST,$extra);
    $_FILES=$upload?['doc_id'=>['name'=>'fixture.pdf']]:[];
    $gb_go=null;
    eval($handler);
    $GLOBALS['go']=$gb_go;
}
function expect($ok,$why){if(!$ok)throw new RuntimeException($why);}
run_form(true,['Photo ID','DBS']);
expect(($GLOBALS['saved']['_gb_cleaner_phone']??'')==='07123456789','Partial fields must save');
expect($GLOBALS['published']===null,'Save progress must not submit');
expect(in_array('progress_saved',$GLOBALS['events'],true),'Saved milestone');
run_form(true,[]);
expect($GLOBALS['published']===null,'Even complete save stays a draft until submitted');
run_form(false,['Photo ID']);
expect($GLOBALS['published']===null,'Incomplete submission cannot pass');
run_form(false,[]);
expect($GLOBALS['published']['post_status']==='pending','Complete submission enters review');
run_form(true,['Photo ID'],'bad');
expect($GLOBALS['saved']===[],'Invalid nonce cannot save fields');
expect(in_array('security_error',$GLOBALS['events'],true),'Security failure is recorded');
run_form(false,[],'valid',true);
expect($GLOBALS['published']===null,'Failed replacement upload cannot enter review');
expect(in_array('upload_error',$GLOBALS['events'],true),'Upload failure is recorded');
// One step per screen: only the posted step's fields are saved.
run_form(false,[],'valid',false,['gb_step'=>'references','gb_nav'=>'next','ref1_name'=>'Ann Lee']);
expect(!array_key_exists('_gb_cleaner_phone',$GLOBALS['saved']),'Saving References leaves the phone number alone');
expect(($GLOBALS['saved']['_gb_ref1_name']??'')==='Ann Lee','The posted step saves');
expect($GLOBALS['published']===null,'Continue never sends the application');
expect(($GLOBALS['go']['step']??null)==='terms','A complete step moves on to the next one');
run_form(false,['Reference 2'],'valid',false,['gb_step'=>'references','gb_nav'=>'next']);
expect($GLOBALS['go']===null,'A step with something missing stays on screen');
run_form(false,['Reference 2'],'valid',false,['gb_step'=>'about','gb_nav'=>'next']);
expect(($GLOBALS['go']['step']??null)==='documents','Gaps in other steps do not hold up Continue');
run_form(false,['Phone number'],'valid',false,['gb_step'=>'about','gb_nav'=>'go_documents','cleaner_phone'=>'']);
expect(($GLOBALS['go']['step']??null)==='documents','Back and the step bar go where asked without checks');
expect(!array_key_exists('_gb_ref1_name',$GLOBALS['saved']),'Saving About you leaves the references alone');
run_form(false,[],'valid',false,['gb_step'=>'terms','gb_nav'=>'send']);
expect($GLOBALS['published']['post_status']==='pending' && ($GLOBALS['go']['done']??'')==='sent','Send from the last step submits and redirects');
echo "Verification progress save checks passed.\n";
