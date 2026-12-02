<?php
if (!defined('ABSPATH')) { exit; }
/** Seed once; never overwrite edits or recreate an item removed by a manager. */
function gb_seed_equipment_and_carpet() {
    $items = [
        'gb_equipment_guide_20261202' => ['type'=>'gb_eco_product', 'slug'=>'eco-friendly-cleaning-equipment', 'title'=>'The Best Eco-Friendly Cleaning Equipment: A Guide to Greener Cleaning', 'excerpt'=>'The best eco-friendly cleaning equipment for your home, from energy-efficient vacuum cleaners and reusable mops to sustainable cloths and brushes.'],
        'gb_carpet_service_20261202' => ['type'=>'gb_service', 'slug'=>'carpet-cleaning', 'title'=>'Carpet Cleaning', 'excerpt'=>'Specialist carpet cleaning. Discuss your carpet type, cleaning method and requirements with the professional before arranging a booking.'],
    ];
    foreach ($items as $flag=>$item) {
        if (get_option($flag)) { continue; }
        $existing = get_posts(['post_type'=>$item['type'], 'post_status'=>['publish','draft','pending','private','trash'], 'name'=>$item['slug'], 'posts_per_page'=>1]);
        if (!$existing) {
            $body = $item['type']==='gb_eco_product' ? require __DIR__.'/eco-equipment-content.php' : $item['excerpt'];
            $id = wp_insert_post(wp_slash(['post_type'=>$item['type'], 'post_status'=>'publish', 'post_name'=>$item['slug'], 'post_title'=>$item['title'], 'post_excerpt'=>$item['excerpt'], 'post_content'=>$body]), true);
            if (is_wp_error($id) || !$id) { continue; }
        }
        update_option($flag, 1, false);
    }
}
add_action('init', 'gb_seed_equipment_and_carpet', 20);
