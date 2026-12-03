<?php
// One "Booking cancelled" email to the customer, whoever cancels, saying what
// happens to the money; nobody told about a checkout that was never paid.
const ABSPATH='/'; const HOUR_IN_SECONDS=3600;
function add_action(...$a){}
class WP_Error { function __construct(public $code='',public $message=''){} function get_error_message(){return $this->message;} function get_error_data(){return null;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function absint($v){return abs((int)$v);}
function sanitize_text_field($v){return trim((string)$v);} function sanitize_key($v){return strtolower(preg_replace('/[^a-z0-9_\-]/i','',(string)$v));} function sanitize_email($v){return trim((string)$v);}
function is_email($v){return (bool)filter_var($v,FILTER_VALIDATE_EMAIL);}
function get_option($k,$d=false){return $d;}
function get_post_type($id){return isset($GLOBALS['posts'][$id])?'gb_booking':false;}
function get_post_status($id){return $GLOBALS['posts'][$id]??false;}
function get_post_meta($id,$k,$s=true){return $GLOBALS['meta'][$id][$k]??'';}
function update_post_meta($id,$k,$v){$GLOBALS['meta'][$id][$k]=$v;}
function delete_post_meta($id,$k){unset($GLOBALS['meta'][$id][$k]);}
function current_time($f){return $f==='mysql'?date('Y-m-d H:i:s'):time();}
function date_i18n($f,$ts){return date($f,$ts);}
function home_url($p=''){return 'https://example.test'.$p;}
function wp_mail($to,$subject,$message){$GLOBALS['mail'][]=compact('to','subject','message');return true;}
function gb_get_support_email(){return 'team@example.test';}
function gb_auto_refunds_enabled(){return $GLOBALS['auto_refunds'];}
function gb_stripe_api_request($path,$params=[],$method='GET'){
    if($method==='GET'){return new WP_Error('offline','Stripe not reachable in tests');}
    return ['id'=>'re_1','status'=>'succeeded','amount'=>$params['amount']];
}
require __DIR__ . '/../remote-sync/thegreenbroom/inc/cleaner-availability.php';
require __DIR__ . '/../remote-sync/thegreenbroom/inc/refunds.php';
function expect($c,$m){if(!$c)throw new RuntimeException($m);}
function booking($id,$post_status,$paid,$days_ahead){
    $GLOBALS['posts'][$id]=$post_status;
    $GLOBALS['meta'][$id]=['_gb_customer_email'=>'kim@example.test','_gb_customer_name'=>'Kim','_gb_booking_service'=>'Regular clean',
        '_gb_booking_date'=>date('Y-m-d',time()+$days_ahead*86400),'_gb_booking_time'=>'16:00','_gb_booking_total_gbp'=>'48.00',
        '_gb_payment_status'=>$paid?'paid':'pending','_gb_stripe_payment_intent'=>$paid?'pi_'.$id:'','_gb_booking_status'=>$paid?'confirmed':'pending_payment'];
}
function mail_to($email){return array_values(array_filter($GLOBALS['mail'],fn($m)=>$m['to']===$email));}

expect(gb_refund_policy_sentence()==='Cancel more than 48 hours before the clean for a full refund. Within 48 hours you get 50% back, and once the clean has started there is no refund.', 'Policy sentence matches the default settings');

// The team cancels a paid booking: refunded in full, and ONE email says so.
$GLOBALS['mail']=[]; $GLOBALS['auto_refunds']=true;
booking(1,'trash',true,10);
gb_refund_on_team_cancellation(1,'publish');
$kim=mail_to('kim@example.test');
expect(count($kim)===1, 'Customer gets exactly one email when the team cancels, got '.count($kim));
expect(str_starts_with($kim[0]['subject'],'Booking cancelled: Regular clean on '), 'Subject says the booking is cancelled');
expect(str_contains($kim[0]['message'],'We have had to cancel your booking') && str_contains($kim[0]['message'],'We have refunded £48.00') && str_contains($kim[0]['message'],'As we cancelled it, you get a full refund.'), 'Email says who cancelled and what came back');
expect(str_contains($kim[0]['message'],' at 4pm'), 'Times are written 4pm');
expect(!str_contains($kim[0]['message'],'—'), 'No em dashes');
expect(gb_booking_cancelled_email_customer(1,'team','refunded',4800)===false && count(mail_to('kim@example.test'))===1, 'Never sent twice for one booking');

// Automatic refunds off: the email says the team will send it.
$GLOBALS['mail']=[]; $GLOBALS['auto_refunds']=false;
booking(2,'trash',true,10);
gb_refund_on_team_cancellation(2,'publish');
$kim=mail_to('kim@example.test');
expect(count($kim)===1 && str_contains($kim[0]['message'],'A refund of £48.00 is due') && str_contains($kim[0]['message'],'Our team will send it'), 'Manual refund still gets the cancellation email');
expect(str_contains(get_post_meta(2,'_gb_refund_note'),'Automatic refunds are switched off'), 'Manual refund note kept for the team');

// An abandoned checkout binned by the team: nobody hears about it.
$GLOBALS['mail']=[];
booking(3,'trash',false,10); update_post_meta(3,'_gb_booking_status','abandoned');
gb_refund_on_team_cancellation(3,'pending');
expect(count($GLOBALS['mail'])===0, 'No email for a booking that was never paid or confirmed');
expect(gb_booking_was_live(3,'pending')===false && gb_booking_was_live(1,'publish')===true, 'Live means paid or confirmed');

// Housekeeping: binning a clean that has already happened does not email the customer.
$GLOBALS['mail']=[]; $GLOBALS['auto_refunds']=true;
booking(4,'trash',true,-3);
gb_refund_on_team_cancellation(4,'publish');
expect(count(mail_to('kim@example.test'))===0, 'No cancellation email for a past clean');

// The customer's own cancellation with nothing due, and with a partial refund.
$GLOBALS['mail']=[];
booking(5,'publish',true,1);
$q=['reason'=>'none','started'=>false,'window_hours'=>48,'percent'=>0];
gb_booking_cancelled_email_customer(5,'customer','none',0,$q);
$kim=mail_to('kim@example.test');
expect(count($kim)===1 && str_contains($kim[0]['message'],'You have cancelled your booking') && str_contains($kim[0]['message'],'No refund is due, as it was cancelled within 48 hours of the clean.'), 'Customer told no refund is due, and why');
booking(6,'publish',true,1);
$q=gb_booking_refund_quote(6,null,false);
expect($q['reason']==='partial' && $q['amount_pence']===2400, '50% back within 48 hours');
gb_booking_cancelled_email_customer(6,'customer','refunded',2400,$q);
$kim=mail_to('kim@example.test');
expect(str_contains($kim[1]['message'],'We have refunded £24.00') && str_contains($kim[1]['message'],'you get 50% of what you paid back'), 'Partial refund explained');

echo "Booking cancellation checks passed.\n";
