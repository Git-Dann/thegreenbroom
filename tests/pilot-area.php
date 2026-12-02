<?php
define('ABSPATH', __DIR__);
function add_action(...$a){}
function get_post_meta($id,$key,$single){return $GLOBALS['meta'][$key]??'';}
function gb_application_areas(){return ['Merseyside','West Lancashire','Wirral','Ellesmere Port'];}
function gb_application_area_allowed($v){return in_array($v,gb_application_areas(),true);}
function get_post_status($id){return $GLOBALS['status']??'draft';}
function gb_get_cleaner_location($id){return $GLOBALS['location']??'';}
require __DIR__.'/../remote-sync/thegreenbroom/inc/pilot-area.php';
$meta=[];$location='Birmingham';if(!gb_cleaner_pilot_paused(1))throw new Exception('Outside not paused');
$location='Liverpool';if(gb_cleaner_pilot_paused(1))throw new Exception('Local paused');
$location='';if(!gb_cleaner_pilot_paused(1))throw new Exception('Unknown bypassed confirmation');
$meta['_gb_application_service_area']='Ellesmere Port';if(gb_cleaner_pilot_paused(1))throw new Exception('Supported declaration paused');
$meta['_gb_pilot_area_status']='outside';if(!gb_cleaner_pilot_paused(1))throw new Exception('Manager pause bypassed');
$meta['_gb_pilot_area_status']='allowed';if(gb_cleaner_pilot_paused(1))throw new Exception('Manager approval ignored');
echo "Pilot-area classification and overrides passed.\n";
