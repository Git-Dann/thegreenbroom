<?php
if (!defined('ABSPATH')) { exit; }
/** Existing approved listings remain available unless a manager explicitly pauses them. */
function gb_cleaner_pilot_paused($id) {
    $decision = get_post_meta($id, '_gb_pilot_area_status', true);
    if ($decision === 'allowed') { return false; }
    if ($decision === 'outside') { return true; }
    $area = get_post_meta($id, '_gb_application_service_area', true);
    if ($area === 'outside') { return true; }
    if (gb_application_area_allowed($area)) { return false; }
    if (get_post_status($id) === 'publish') { return false; }
    $location = gb_get_cleaner_location($id);
    $areas = array_merge(gb_application_areas(), ['Liverpool', 'Sefton', 'Knowsley', 'St Helens', 'St. Helens', 'Southport', 'Bootle', 'Birkenhead', 'Wallasey', 'Wirral', 'Ellesmere Port', 'Ormskirk', 'Skelmersdale', 'Formby', 'Crosby']);
    foreach ($areas as $local) {
        if (preg_match('/\b'.preg_quote($local, '/').'\b/iu', $location)) { return false; }
    }
    return true; // Unconfirmed areas need clarification, not an automatic rejection.
}
function gb_pilot_notice() {
    ?><section id="gb-pilot-notice" style="padding:22px; margin:20px 0; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:12px; color:#14532d;">
        <h2 style="margin:0 0 8px; font-size:22px;">Thanks for joining — stay tuned</h2>
        <p style="margin:0 0 12px; line-height:1.7;">We’re currently running a pilot in selected areas of the North West and plan to roll out gradually across the country. Your account is here to stay. Verification, scheduling and new payment setup are paused until we can confirm you serve a supported area.</p>
        <p style="margin:0 0 14px;">Current areas: <?php echo esc_html(implode(', ', gb_application_areas())); ?>. If you serve one of these areas, update your profile or contact the team.</p>
        <a href="<?php echo esc_url(home_url('/edit-profile/')); ?>">Update my service area</a> · <a href="<?php echo esc_url(home_url('/contact-support/')); ?>">Contact support</a>
    </section><?php
}
function gb_pilot_user_profile($uid) {
    $posts = get_posts(['post_type'=>'gb_cleaner','post_status'=>['draft','pending','publish'],'author'=>(int)$uid,'posts_per_page'=>1]);
    return $posts ? (int)$posts[0]->ID : 0;
}
// Direct navigation cannot bypass the disabled dashboard cards.
add_action('template_redirect', function() {
    if (!is_user_logged_in() || current_user_can('manage_options') || !is_page(['verify-profile','schedule'])) { return; }
    $id = gb_pilot_user_profile(get_current_user_id());
    if ($id && gb_cleaner_pilot_paused($id)) { wp_safe_redirect(home_url('/cleaner-dashboard/#gb-pilot-notice')); exit; }
}, 1);
