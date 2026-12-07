<?php
define('ABSPATH', __DIR__); define('DAY_IN_SECONDS',86400);
$waiting = [['name'=>'Cleaner','email'=>'cleaner@example.test','area'=>'York','at'=>'2026-12-07','invited'=>'']];
$dismissed=[];
function get_posts($args){return [];}
function get_user_meta(...$args){global $dismissed;return $dismissed;}
function get_current_user_id(){return 1;}
function current_time($format){return time();}
function gb_waitlist_get(){global $waiting;return $waiting;}
function home_url($p){return 'https://example.test'.$p;}
require __DIR__.'/../remote-sync/thegreenbroom/inc/manager-ui.php';
$items=gb_manager_todo_items();
if(count($items)!==1)throw new Exception('Missing waiting-list notification');
$dismissed[$items[0]['key']]=time();
if(gb_manager_todo_items())throw new Exception('Dismissed alert still visible');
if(count(gb_manager_todo_items(true))!==1)throw new Exception('Cannot restore dismissed alert');
$waiting[0]['email']='new-person@example.test';
if(count(gb_manager_todo_items())!==1)throw new Exception('Same-size new waiting list must resurface');
$waiting[0]['invited']='2026-12-07';
if(gb_manager_todo_items())throw new Exception('Invited cleaner must clear');
echo "Needs you dismissal and changed waiting-list checks passed.\n";
