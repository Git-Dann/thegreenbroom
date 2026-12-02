<?php
define('ABSPATH', __DIR__);
function current_user_can($cap) { return $GLOBALS['admin']; }
function wp_die($message, $title='', $args=[]) { throw new Exception((string)$args['response']); }
function absint($v) { return abs((int)$v); }
function get_post($id) { return $id===12 ? (object)['ID'=>12,'post_type'=>'gb_cleaner','post_status'=>'draft','post_author'=>23] : null; }
function get_user_by($type,$id) { return (object)['ID'=>$id]; }
function nocache_headers() {}
function add_query_arg($key,$value,$url) { return $url.'?'.$key.'='.$value; }
require __DIR__.'/../remote-sync/thegreenbroom/inc/cleaner-preview.php';
function check($ok,$message) { if (!$ok) throw new Exception($message); }
$_GET=[]; $GLOBALS['admin']=false;
check(gb_cleaner_preview_context()===null,'Normal cleaner context changed');
$_GET=['gb_preview_cleaner'=>12]; $_SERVER['REQUEST_METHOD']='GET';
try { gb_cleaner_preview_context(); throw new Exception('Unauthorized preview accepted'); } catch(Exception $e) { check($e->getMessage()==='403','Non-admin must be denied'); }
$GLOBALS['admin']=true;
$c=gb_cleaner_preview_context(); check($c['id']===12 && $c['user']->ID===23,'Wrong preview owner');
$_SERVER['REQUEST_METHOD']='POST';
try { gb_cleaner_preview_context(); throw new Exception('Preview write accepted'); } catch(Exception $e) { check($e->getMessage()==='405','Preview POST must be denied'); }
$_SERVER['REQUEST_METHOD']='GET'; $_GET['gb_preview_cleaner']=99;
try { gb_cleaner_preview_context(); throw new Exception('Missing profile accepted'); } catch(Exception $e) { check($e->getMessage()==='404','Missing profile must be denied'); }
check(strpos(gb_cleaner_preview_link('https://example.test/edit-profile/',$c),'gb_preview_cleaner=12')!==false,'Lost preview navigation');
foreach (['settings','schedule','inbox','contact-support'] as $page) {
    check(strpos(gb_cleaner_preview_link("https://example.test/$page/",$c),'gb_preview_cleaner=12')!==false,"Cleaner page $page not previewable");
}
check(gb_cleaner_preview_link('https://example.test/verify-profile/#gb-terms',$c)==='https://example.test/verify-profile/?gb_preview_cleaner=12#gb-terms','Section anchor lost in preview');
check(gb_cleaner_preview_link('https://example.test/join/',$c)==='#gb-preview-notice','Unsafe preview action');
check(gb_cleaner_preview_link('https://example.test/settings/',null)==='https://example.test/settings/','Normal navigation changed');
echo "Admin preview access, write protection and navigation checks passed.\n";
