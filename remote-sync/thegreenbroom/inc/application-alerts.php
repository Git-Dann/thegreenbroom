<?php
if (!defined('ABSPATH')) { exit; }
/** Alert on a newly created self-service application, never on historical page views. */
function gb_notify_application_started($cleaner_id, $attempt = 0) {
    $cleaner_id = (int)$cleaner_id;
    if (get_post_type($cleaner_id) !== 'gb_cleaner' || get_post_meta($cleaner_id, '_gb_application_alert_sent', true)) { return; }
    $user = get_user_by('id', (int)get_post_field('post_author', $cleaner_id));
    if (!$user) { return; }
    $to = sanitize_email(get_post_meta((int)get_option('page_on_front'), '_gb_application_alert_email', true));
    if (!is_email($to)) { $to = gb_get_support_email(); }
    $url = add_query_arg(['tab'=>'cleaners','action'=>'edit','id'=>$cleaner_id], home_url('/manager-dashboard/'));
    $message = "A cleaner has started an application. This is not a completed or approved application.\n\nName: " . $user->display_name . "\nEmail: " . $user->user_email . "\n\nReview progress: " . $url;
    if (wp_mail($to, 'New cleaner application started — The Green Broom', $message)) {
        update_post_meta($cleaner_id, '_gb_application_alert_sent', current_time('mysql'));
    } elseif ($attempt < 3) {
        wp_schedule_single_event(time()+300, 'gb_retry_application_alert', [$cleaner_id, $attempt+1]);
    }
}
add_action('gb_retry_application_alert', 'gb_notify_application_started', 10, 2);

/** Recruitment areas can be maintained alongside the notification settings. */
function gb_application_areas() {
    $raw = trim((string)get_post_meta((int)get_option('page_on_front'), '_gb_application_areas', true));
    return $raw === '' ? ['Merseyside', 'West Lancashire', 'Wirral', 'Ellesmere Port'] : array_values(array_filter(array_map(function($area) { return preg_replace_callback('/(^|[\s-])(\p{Ll})/u', function($m) { return $m[1] . (function_exists('mb_strtoupper') ? mb_strtoupper($m[2], 'UTF-8') : strtoupper($m[2])); }, trim($area)); }, preg_split('/\r?\n/', $raw))));
}
function gb_application_area_allowed($area) {
    return in_array($area, gb_application_areas(), true);
}

/** Explicit area expansion, applied once so later manager removals are respected. */
function gb_expand_recruitment_areas_20261202() {
    if (get_option('gb_recruitment_wirral_ellesmere_added')) { return; }
    $id = (int)get_option('page_on_front');
    $raw = trim((string)get_post_meta($id, '_gb_application_areas', true));
    if ($id && $raw !== '') {
        $areas = gb_application_areas();
        foreach (['Wirral', 'Ellesmere Port'] as $area) {
            if (!in_array(strtolower($area), array_map('strtolower', $areas), true)) { $areas[] = $area; }
        }
        update_post_meta($id, '_gb_application_areas', implode("\n", $areas));
    }
    update_option('gb_recruitment_wirral_ellesmere_added', 1, false);
}
add_action('init', 'gb_expand_recruitment_areas_20261202', 20);
