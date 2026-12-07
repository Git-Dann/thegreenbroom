<?php
$mode='live';$meta=[];$calls=[];$fail_get=false;$serial=0;
class WP_Error {function __construct(public $code,public $message,public $data=[]){} function get_error_message(){return $this->message;} function get_error_data(){return $this->data;}}
function is_wp_error($x){return $x instanceof WP_Error;}
function gb_get_stripe_config(){global $mode;return ['mode'=>$mode];}
function gb_require_stripe_config($fields){return gb_get_stripe_config();}
function get_post_meta($id,$key,$single=true){global $meta;return $meta[$id][$key]??'';}
function update_post_meta($id,$key,$value){global $meta;$meta[$id][$key]=$value;}
function delete_post_meta($id,$key){global $meta;unset($meta[$id][$key]);}
function absint($v){return abs((int)$v);}
function get_post_type($id){return 'gb_service';}
function get_post($id){return (object)['post_title'=>'Cleaning','post_content'=>'Description','post_name'=>'cleaning'];}
function get_post_status($id){return 'publish';}
function sanitize_text_field($v){return $v;}
function sanitize_textarea_field($v){return $v;}
function sanitize_title($v){return $v;}
function sanitize_key($v){return $v;}
function current_time($v){return '2026-12-07';}
function gb_set_stripe_storefront_mapping(...$args){}
function gb_stripe_api_request($endpoint,$params=[],$method='POST'){
 global $calls,$mode,$fail_get,$serial;$calls[]=[$mode,$endpoint,$method];
 if($method==='GET'){
  if($fail_get)return new WP_Error('network','Temporarily unavailable',['status'=>503]);
  if($mode==='test')return new WP_Error('missing','No such product',['status'=>404]);
  return ['id'=>'prod_legacy','livemode'=>true];
 }
 if($endpoint==='products')return ['id'=>'prod_'.$mode.'_'.(++$serial),'default_price'=>'price_'.$mode.'_'.$serial];
 if($endpoint==='prices')return ['id'=>'price_new_'.(++$serial)];
 return ['id'=>basename($endpoint)];
}
$source=file_get_contents(__DIR__.'/../remote-sync/thegreenbroom/inc/stripe.php');
$start=strpos($source,'function gb_get_service_storefront_currency(');
$end=strpos($source,'function gb_get_stripe_storefront_mappings(',$start);
eval(substr($source,$start,$end-$start));
function check($ok,$msg){if(!$ok)throw new Exception($msg);echo "PASS $msg\n";}
function price_calls(){global $calls;return count(array_filter($calls,fn($x)=>$x[1]==='prices'));}
$a=gb_sync_service_to_stripe_product(1,true);
check(!is_wp_error($a)&&price_calls()===0,'Initial sync reuses default price even when force requested');
$live=$a['product_id'];$mode='test';$a=gb_sync_service_to_stripe_product(1);
check($a['product_id']!==$live && price_calls()===0,'Test mode creates independent product without duplicate price');
$mode='live';$a=gb_sync_service_to_stripe_product(1);
check($a['product_id']===$live&&price_calls()===0,'Returning to live reuses live product and price');
$meta[1]['service_price']='12';gb_sync_service_to_stripe_product(1);
check(price_calls()===1,'Changed amount creates exactly one replacement price');
gb_sync_service_to_stripe_product(1);check(price_calls()===1,'Repeated sync does not recreate price');
$meta[2]=['_gb_stripe_product_id'=>'prod_legacy','_gb_stripe_price_id'=>'price_legacy','_gb_stripe_product_amount_minor'=>50,'_gb_stripe_product_currency'=>'gbp'];
$a=gb_sync_service_to_stripe_product(2);check($a['product_id']==='prod_legacy'&&price_calls()===1,'Legacy live product is adopted after validation');
$mode='test';$a=gb_sync_service_to_stripe_product(2);check($a['product_id']!=='prod_legacy','Legacy live product never reused in test');
update_post_meta(2,gb_service_stripe_meta_key('_gb_stripe_product_last_error'),'test error');$mode='live';
check(get_post_meta(2,gb_service_stripe_meta_key('_gb_stripe_product_last_error'),true)==='','Error states isolated by mode');
$meta[3]=['_gb_stripe_product_id'=>'prod_legacy'];$fail_get=true;$before=count($calls);$a=gb_sync_service_to_stripe_product(3);
check(is_wp_error($a)&&count($calls)===$before+1,'Transient legacy lookup failure cannot create duplicate product');
echo "Service Stripe mode tests passed.\n";
