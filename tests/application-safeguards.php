<?php
define('ABSPATH', __DIR__);
$meta=[]; $sent=0; $retry=0; $mail_ok=true;
function get_post_meta($id,$key,$single=true){return $GLOBALS['meta'][$id][$key]??'';}
function update_post_meta($id,$key,$v){$GLOBALS['meta'][$id][$key]=$v;}
function add_action(...$a){}
function get_post_type($id){return 'gb_cleaner';}
function get_post_field($key,$id){return 8;}
function get_user_by(...$a){return (object)['display_name'=>'Test Applicant','user_email'=>'applicant@example.test'];}
function get_option($k){return 1;}
function sanitize_email($v){return $v;}
function is_email($v){return filter_var($v,FILTER_VALIDATE_EMAIL);}
function gb_get_support_email(){return 'support@example.test';}
function home_url($p){return 'https://example.test'.$p;}
function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}
function wp_mail($to,$subject,$body){$GLOBALS['sent']++;$GLOBALS['recipient']=$to;return $GLOBALS['mail_ok'];}
function current_time($x){return '2026-12-02 16:00:00';}
function wp_schedule_single_event(...$args){$GLOBALS['retry']++;}
function ok($v,$m){if(!$v)throw new Exception($m);}
require __DIR__.'/../remote-sync/thegreenbroom/inc/application-alerts.php';
$source=file_get_contents(__DIR__.'/../remote-sync/thegreenbroom/inc/cleaner-profiles.php');
$start=strpos($source,'function gb_get_cleaner_checks(');$end=strpos($source,'/**',$start);
eval(substr($source,$start,$end-$start));
$meta[12]=['_gb_ref1_name'=>'One','_gb_ref2_name'=>'Two'];
ok(!gb_get_cleaner_checks(12)['refs'],'Reference names must not verify themselves');
$meta[12]['_gb_check_refs']='1';ok(gb_get_cleaner_checks(12)['refs'],'Explicit manager decision lost');
$meta[12]['_gb_check_refs']='0';ok(!gb_get_cleaner_checks(12)['refs'],'Cleared decision lost');
ok(gb_application_area_allowed('Merseyside'),'Supported area refused');
ok(!gb_application_area_allowed('Birmingham'),'Outside area accepted');
$meta[1]['_gb_application_areas']="Wirral\nNorth Wales";ok(gb_application_area_allowed('Wirral'),'Manager areas ignored');
gb_notify_application_started(12);gb_notify_application_started(12);ok($sent===1,'Duplicate new application alert');
ok($recipient==='support@example.test','Wrong default recipient');
$mail_ok=false;gb_notify_application_started(13);ok($retry===1,'Failed alert not retried');
echo "Reference decisions, service areas and application alerts passed.\n";
