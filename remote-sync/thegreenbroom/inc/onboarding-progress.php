<?php
/** Operational onboarding milestones. No form values, documents or tokens. */
if (!defined('ABSPATH')) { exit; }
function gb_onboarding_event_labels() {
    return [
        'login' => 'Signed in', 'dashboard' => 'Opened dashboard',
        'profile' => 'Opened profile editor', 'profile_saved' => 'Saved profile',
        'vetting' => 'Opened verification form', 'progress_saved' => 'Saved verification progress',
        'submission' => 'Submitted for review', 'incomplete' => 'Submission incomplete',
        'upload_error' => 'Document upload failed', 'rate_limited' => 'Upload rate limit reached',
        'security_error' => 'Form security check failed', 'validation' => 'Required fields incomplete',
    ];
}
function gb_onboarding_record($uid, $event, $detail = '') {
    $user = get_user_by('id', (int)$uid);
    if (!$user || !in_array('gb_cleaner', (array)$user->roles, true) || !isset(gb_onboarding_event_labels()[$event])) { return; }
    $events = get_user_meta($uid, 'gb_onboarding_events', true);
    $events = is_array($events) ? $events : [];
    $now = time();
    // Repeated refreshes must not write on every request.
    if (isset($events[$event]['at']) && $now - (int)$events[$event]['at'] < 60 && ($events[$event]['detail'] ?? '') === $detail) { return; }
    $events[$event] = ['at' => $now, 'first' => $events[$event]['first'] ?? $now, 'detail' => substr(sanitize_text_field($detail), 0, 500)];
    update_user_meta($uid, 'gb_onboarding_events', $events);
}
add_action('wp_login', function($login, $user) { gb_onboarding_record($user->ID, 'login'); }, 10, 2);
add_action('template_redirect', function() {
    if (!is_user_logged_in()) { return; }
    foreach (['page-verify-profile.php'=>'vetting', 'page-edit-profile.php'=>'profile', 'page-cleaner-dashboard.php'=>'dashboard'] as $template=>$event) {
        if (is_page_template($template)) { gb_onboarding_record(get_current_user_id(), $event); break; }
    }
}, 20);
function gb_onboarding_stage($cleaner_id) {
    $uid = (int)get_post_field('post_author', $cleaner_id);
    $status = get_post_status($cleaner_id);
    $verified = get_user_meta($uid, 'gb_email_verified', true);
    $gaps = function_exists('gb_get_cleaner_vetting_gaps') ? gb_get_cleaner_vetting_gaps($cleaner_id) : [];
    $events = get_user_meta($uid, 'gb_onboarding_events', true);
    $events = is_array($events) ? $events : [];
    if (function_exists('gb_cleaner_is_fully_verified') && gb_cleaner_is_fully_verified($cleaner_id)) {
        $stage = ['label'=>'4 · Approved', 'tone'=>'active', 'detail'=>'Professional checks approved. Listing subscription is shown separately.'];
    } elseif ($status === 'publish') {
        $stage = ['label'=>'Live · checks due', 'tone'=>'trial', 'detail'=>'Existing live profile; outstanding checks: ' . implode(', ', $gaps)];
    } elseif (function_exists('gb_cleaner_is_declined') && gb_cleaner_is_declined($cleaner_id)) {
        $gb_reason = (string) get_post_meta($cleaner_id, '_gb_decline_reason', true);
        $stage = ['label'=>'Declined', 'tone'=>'trial', 'detail'=>'Application declined' . ($gb_reason !== '' ? ': ' . $gb_reason : '.') . ' Their ID and DBS have been deleted.'];
    } elseif ($status === 'pending' && function_exists('gb_cleaner_approval_blockers')) {
        $gb_blockers = gb_cleaner_approval_blockers($cleaner_id);
        $stage = ['label'=>$gb_blockers ? '3 · In review' : '3 · Ready to go live', 'tone'=>$gb_blockers ? 'trial' : 'active', 'detail'=>'Submitted for review.' . ($gb_blockers ? ' Before going live: ' . implode(', ', $gb_blockers) : ' Everything is done: set them live.')];
    } elseif (function_exists('gb_cleaner_pilot_paused') && gb_cleaner_pilot_paused($cleaner_id)) {
        // Outside the areas we cover: setup is paused, so nothing is in review.
        $stage = ['label'=>'Paused · outside our areas', 'tone'=>'trial', 'detail'=>'Outside the areas we cover, so their setup is paused and they see the "rolling out gradually" message. Allow them from Area on their profile if you want to take them on.'];
    } elseif ($verified === '0' && gb_is_email_verification_enabled()) {
        $expires = (int)get_user_meta($uid, 'gb_email_verification_expires', true);
        $stage = ['label'=>'1 · Verify email', 'tone'=>'trial', 'detail'=>$expires && $expires < time() ? 'Email not verified. The link has expired; the cleaner can log in and request a fresh one.' : 'Waiting for email verification.'];
    } elseif ($status === 'pending') {
        $stage = ['label'=>'3 · In review', 'tone'=>'trial', 'detail'=>'Submitted for manager review.' . ($gaps ? ' Outstanding: ' . implode(', ', $gaps) : '')];
    } else {
        $stage = ['label'=>'2 · Complete checks', 'tone'=>'trial', 'detail'=>($verified === '1' ? 'Email verified. ' : 'No historical email-verification result recorded. ') . ($gaps ? 'Still required: ' . implode(', ', $gaps) : 'Awaiting submission for manager review.')];
    }
    if ($events) {
        uasort($events, function($a,$b) { return ($b['at'] ?? 0) <=> ($a['at'] ?? 0); });
        $key = key($events); $last = current($events);
        $stage['detail'] .= ' Last recorded activity: ' . (gb_onboarding_event_labels()[$key] ?? $key) . ', ' . wp_date('j M Y, H:i', $last['at']) . '.';
    } else {
        $stage['detail'] .= ' Page activity before this update was not tracked; the reason for stopping is unknown.';
    }
    return $stage;
}
// Browser validation prevents a POST. Record only allowlisted field categories.
function gb_onboarding_validation_fields() {
    return ['cleaner_phone'=>'Phone', 'doc_id'=>'Photo ID', 'doc_dbs'=>'DBS certificate',
        'ref1_name'=>'Reference 1', 'ref1_address'=>'Reference 1', 'ref1_email'=>'Reference 1', 'ref1_relationship'=>'Reference 1', 'ref1_not_relative'=>'Reference 1',
        'ref2_name'=>'Reference 2', 'ref2_address'=>'Reference 2', 'ref2_email'=>'Reference 2', 'ref2_relationship'=>'Reference 2', 'ref2_not_relative'=>'Reference 2',
        'toa_name'=>'Signed terms', 'toa_title'=>'Signed terms', 'toa_agree'=>'Signed terms'];
}
add_action('wp_ajax_gb_onboarding_validation', function() {
    check_ajax_referer('gb_verify_action', 'nonce');
    $fields = isset($_POST['fields']) && is_array($_POST['fields']) ? array_filter(wp_unslash($_POST['fields']), 'is_string') : [];
    $labels = array_values(array_unique(array_intersect_key(gb_onboarding_validation_fields(), array_flip($fields))));
    if ($labels) { gb_onboarding_record(get_current_user_id(), 'validation', implode(', ', $labels)); }
    wp_send_json_success();
});

/** Saved requirements, not manager approval. Shared labels match validation. */
function gb_cleaner_saved_checklist($cleaner_id) {
    $missing = gb_cleaner_verification_missing($cleaner_id, 'submission');
    $items = [
        ['anchor'=>'gb-contact', 'label'=>'Phone number', 'prefix'=>'Phone number'],
        ['anchor'=>'gb-document-id', 'label'=>'Photo ID', 'prefix'=>'Government ID'],
        ['anchor'=>'gb-document-dbs', 'label'=>'DBS certificate', 'prefix'=>'DBS Certificate'],
        ['anchor'=>'gb-reference-1', 'label'=>'Reference 1', 'prefix'=>'Reference 1'],
        ['anchor'=>'gb-reference-2', 'label'=>'Reference 2', 'prefix'=>'Reference 2'],
        ['anchor'=>'gb-terms', 'label'=>'Signed terms', 'prefix'=>'Signed Terms'],
    ];
    foreach ($items as &$item) {
        $item['saved'] = true;
        foreach ($missing as $gap) {
            if (strpos($gap, $item['prefix']) === 0) { $item['saved'] = false; break; }
        }
    }
    unset($item);
    return $items;
}
