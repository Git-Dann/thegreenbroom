<?php
define('ABSPATH', __DIR__);
$GLOBALS['options']=[]; $GLOBALS['posts']=[];
function add_action(...$a){}
function get_option($k){return $GLOBALS['options'][$k]??false;}
function update_option($k,$v,...$a){$GLOBALS['options'][$k]=$v;}
function get_posts($q){return array_values(array_filter($GLOBALS['posts'],fn($p)=>$p['post_name']===$q['name']));}
function wp_slash($v){return $v;}
function wp_insert_post($v,$error){$GLOBALS['posts'][]=$v;return count($GLOBALS['posts']);}
function is_wp_error($v){return false;}
require __DIR__.'/../remote-sync/thegreenbroom/inc/catalogue-update.php';
gb_seed_equipment_and_carpet();
if(count($GLOBALS['posts'])!==2)throw new Exception('Missing seeded content');
if(substr_count($GLOBALS['posts'][0]['post_content'],'<h2>')!==7)throw new Exception('Missing article sections');
$GLOBALS['posts'][0]['post_content']='Manager edit';
gb_seed_equipment_and_carpet();
if(count($GLOBALS['posts'])!==2||$GLOBALS['posts'][0]['post_content']!=='Manager edit')throw new Exception('Overwrote manager content');
$GLOBALS['posts']=[];gb_seed_equipment_and_carpet();
if($GLOBALS['posts'])throw new Exception('Recreated removed content');
echo "Catalogue seed, manager edit and removal checks passed.\n";

function update_post_meta(...$args) {}
$GLOBALS['options']=[]; $GLOBALS['posts']=[];
gb_seed_moving_services();
if(count($GLOBALS['posts'])!==2)throw new Exception('Moving services missing');
$GLOBALS['posts'][0]['post_content']='Edited service';
gb_seed_moving_services();
if(count($GLOBALS['posts'])!==2 || $GLOBALS['posts'][0]['post_content']!=='Edited service')throw new Exception('Moving service edit overwritten');
$GLOBALS['posts']=[];gb_seed_moving_services();
if($GLOBALS['posts'])throw new Exception('Deleted moving service recreated');
echo "Moving service seed checks passed.\n";
