<?php
define('ABSPATH', __DIR__); define('DAY_IN_SECONDS',86400);
$waiting = [['name'=>'Cleaner','email'=>'cleaner@example.test','area'=>'York','at'=>'2026-12-07','invited'=>'']];
$options=[]; $umeta=[]; $meta=[]; $pending=[]; $live=[]; $messages=[]; $reviews=[]; $uid=1; $allowed=true; $declined=[]; $admin=false;
function get_posts($args){global $pending,$live,$messages; if($args['post_type']==='gb_cleaner')return $args['post_status']==='pending'?$pending:$live; return $messages;}
function get_user_meta($id,$key,$single=true){global $umeta;return $umeta[$id][$key]??'';}
function update_user_meta($id,$key,$v){global $umeta;$umeta[$id][$key]=$v;}
function delete_user_meta($id,$key){global $umeta;unset($umeta[$id][$key]);}
function get_post_meta($id,$key,$single=true){global $meta;return $meta[$id][$key]??'';}
function delete_post_meta($id,$key,$v=''){global $meta;if(!isset($meta[$id][$key])||($v!==''&&$meta[$id][$key]!==$v))return false;unset($meta[$id][$key]);return true;}
function get_current_user_id(){global $uid;return $uid;}
function wp_get_current_user(){global $allowed;return (object)['roles'=>$allowed?['gb_manager']:[]];}
function current_user_can($cap){global $admin;return $admin;}
function current_time($format){return time();}
function gb_waitlist_get(){global $waiting;return $waiting;}
function home_url($p){return 'https://example.test'.$p;}
function get_option($k,$default=false){global $options;return $options[$k]??$default;}
function update_option($k,$v,...$rest){global $options;$options[$k]=$v;}
function add_option($k,$v,...$rest){global $options;if(array_key_exists($k,$options))return false;$options[$k]=$v;return true;}
function wp_cache_delete(...$args){}
class NeedsDB { public $options='options'; function delete($table,$where){global $options;$key=$where['option_name'];if(($options[$key]??null)===$where['option_value']){unset($options[$key]);return 1;}return 0;} }
$wpdb=new NeedsDB;
function get_the_title($id){return 'Cleaner '.$id;}
function gb_cleaner_is_declined($id){global $declined;return in_array($id,$declined);}
function gb_vetting_manager_url($id,$section){return home_url('/manager-dashboard/?tab=cleaners&id='.$id.'#'.$section);}
function gb_cleaner_approval_blockers($id){return ['unverified'];}
function sanitize_key($v){return strtolower($v);}
function gb_get_pending_review_count(){global $reviews;return count($reviews);}
function get_comments($args){global $reviews;return $reviews;}
require __DIR__.'/../remote-sync/thegreenbroom/inc/manager-ui.php';
function expect($ok,$message){if(!$ok)throw new Exception($message);echo "PASS $message\n";}
function task($group,$raw=true){foreach(gb_manager_todo_items($raw) as $item)if($item['group']===$group)return $item;return null;}
$item=task('waiting');$key=$item['key'];
expect(gb_needs_act('view',$key)['status']==='saved','View clears current waiting list');
expect(!task('waiting',false),'Acknowledged alert hidden');
$events=count(get_option('gb_needs_history'));
gb_needs_act('view',$key);
expect(count(get_option('gb_needs_history'))===$events,'Repeat submission is idempotent');
$uid=2;expect((bool)task('waiting',false),'Acknowledgement is personal');
gb_needs_act('claim',$key);$uid=1;
expect(gb_needs_act('claim',$key)['status']==='owned','Second manager cannot overwrite owner');
expect(gb_needs_act('release',$key)['status']==='owned','Second manager cannot release owner');
$uid=2;gb_needs_act('release',$key);$uid=1;
expect(gb_needs_act('claim',$key)['status']==='saved','Released task can be claimed');
$waiting[0]['email']='new-person@example.test';
expect((bool)task('waiting',false),'New person resurfaces with unchanged total');
expect(gb_needs_act('dismiss',$key)['status']==='stale','Stale tab cannot dismiss replacement');
$new=task('waiting');expect($new['owner']===1,'Ownership survives item revision');
gb_needs_act('snooze',$new['key']);expect(!task('waiting',false),'Snooze hides current revision');
$umeta[1]['_gb_needs_snoozed'][$new['key']]=time()-1;
expect((bool)task('waiting',false),'Expired snooze returns');
gb_needs_act('dismiss',$new['key']);gb_needs_act('restore');expect((bool)task('waiting',false),'Restore shows hidden outstanding work');
$waiting[0]['invited']='2026-12-07';expect(!task('waiting'),'Completed waiting list clears');
expect(gb_needs_act('view',$new['key'])['status']==='stale','Completed work rejects stale action');
$pending=[10];$meta[10]=['_gb_ref1_requested'=>'yes','_gb_ref2_requested'=>'yes'];
$app=task('applications');gb_needs_act('dismiss',$app['key']);
$meta[10]['_gb_ref1_response']='first reply';expect((bool)task('applications',false),'First reference reply resurfaces');
gb_needs_act('dismiss',task('applications')['key']);
$meta[10]['_gb_ref2_response']='second reply';expect((bool)task('applications',false),'Second reference reply resurfaces even with same copy');
$meta[10]['_gb_photo_new']='old';$photo=task('photos');$meta[10]['_gb_photo_new']='new';
expect(gb_needs_act('photo',$photo['key'])['status']==='stale','Old photo approval cannot clear replacement');
expect($meta[10]['_gb_photo_new']==='new','Replacement photo remains flagged');
expect(gb_needs_act('photo',task('photos')['key'])['status']==='saved','Current photo can be checked');
$meta[10]['_gb_photo_new']='next';$declined=[10];expect(!task('photos'),'Declined cleaner photos are not actionable');
$messages=[20];$meta[20]=['_gb_is_helpdesk'=>'1'];$ticket=task('messages');gb_needs_act('dismiss',$ticket['key']);
$messages[] = 21;$meta[21]=[];expect(task('messages')['key']===$ticket['key'],'Inbox arrival does not change Helpdesk alert');
$meta[20]['_gb_spam']='1';expect(!array_filter(gb_manager_todo_items(),fn($i)=>$i['who']==='Helpdesk'),'Spam excluded');
$reviews=[30];$review=task('reviews');gb_needs_act('dismiss',$review['key']);$reviews=[31];expect((bool)task('reviews',false),'New review resurfaces at same count');
$allowed=false;expect(gb_needs_act('restore')['status']==='forbidden','Unauthorised action rejected');$allowed=true;
$options['gb_needs_action_lock']=time().':other';expect(gb_needs_act('restore')['status']==='busy','Concurrent action gets retry notice');
$options['gb_needs_action_lock']=(time()-121).':abandoned';expect(gb_needs_act('restore')['status']==='restored','Expired lock safely recovered');
$options['gb_needs_action_lock']=time().':replacement';gb_needs_unlock('old');expect(isset($options['gb_needs_action_lock']),'Old request cannot release newer lock');
echo "All task-centre edge checks passed.\n";

$admin=true;$uid=3;
$wpdb->delete($wpdb->options,['option_name'=>'gb_needs_action_lock','option_value'=>$options['gb_needs_action_lock']]);
$reviews=[31];$review=task('reviews');$options['gb_needs_claims'][$review['identity']]=99;
expect(gb_needs_act('release',$review['key'])['status']==='saved','Administrator can release abandoned ownership');
