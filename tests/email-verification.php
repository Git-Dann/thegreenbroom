<?php
const ABSPATH='/';
function add_action(...$args){} function add_filter(...$args){}
class WP_Error { function __construct(public $code,public $message){} function get_error_code(){return $this->code;}}
function get_user_meta($id,$key,$single=true){return $GLOBALS['meta'][$id][$key]??'';}
function update_user_meta($id,$key,$value){$GLOBALS['meta'][$id][$key]=$value;}
function delete_user_meta($id,$key){unset($GLOBALS['meta'][$id][$key]);}
function current_time($format){return '2026-11-30 17:00:00';}
function sanitize_text_field($v){return trim($v);}
function wp_hash($v){return hash('sha256',$v);}
require __DIR__ . '/../remote-sync/thegreenbroom/inc/cleaner-profiles.php';
function expect($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$GLOBALS['meta'][1]=['gb_email_verified'=>'0','gb_email_verification_token_hash'=>wp_hash('fixture-token'),'gb_email_verification_expires'=>time()+3600];
expect(gb_verify_user_email_token(1,'wrong') instanceof WP_Error, 'Wrong token must fail');
expect(get_user_meta(1,'gb_email_verified')==='0', 'Wrong token must not verify');
expect(gb_verify_user_email_token(1,'fixture-token')===true, 'First click verifies');
$at=get_user_meta(1,'gb_email_verified_at');
expect(gb_verify_user_email_token(1,'fixture-token')===true, 'Repeated valid click stays successful');
expect(get_user_meta(1,'gb_email_verified_at')===$at, 'Repeated click preserves original timestamp');
expect(gb_verify_user_email_token(1,'wrong') instanceof WP_Error, 'Verified user does not bypass token check');
expect(gb_verify_user_email_token(2,'fixture-token') instanceof WP_Error, 'Token cannot verify another user');
update_user_meta(1,'gb_email_verification_completed_expires',time()-1);
expect(gb_verify_user_email_token(1,'fixture-token') instanceof WP_Error, 'Completed token still expires');
update_user_meta(1,'gb_email_verification_completed_expires',time()+3600);
gb_mark_user_email_unverified(1);
expect(gb_verify_user_email_token(1,'fixture-token') instanceof WP_Error, 'Restarting verification invalidates completed tokens');
$GLOBALS['meta'][3]=['gb_email_verified'=>'0','gb_email_verification_token_hash'=>wp_hash('expired'),'gb_email_verification_expires'=>time()-1];
expect(gb_verify_user_email_token(3,'expired') instanceof WP_Error, 'Unused expired link fails');
echo "Email verification checks passed.\n";
