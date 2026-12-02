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
    return $raw === '' ? ['Merseyside', 'West Lancashire'] : array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $raw))));
}
function gb_application_area_allowed($area) {
    return in_array($area, gb_application_areas(), true);
}
