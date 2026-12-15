<?php
/**
 * Manager OS > Manage Cleaners > a cleaner.
 *
 * One form, four tabs, so a manager sees what matters first and opens the
 * rest only when needed:
 *
 *   Overview      what to do next, area, onboarding progress, terms
 *   Verification  the three checks, documents, references, audit trail
 *   Profile       what customers see: name, about, rate, location, availability
 *   Billing       listing subscription, trial history, Stripe payouts
 *
 * The summary chips at the top answer "where is this person up to?" without
 * opening anything. Every field keeps its original name, so saving is handled
 * exactly as before by page-manager-dashboard.php (save_cleaner).
 *
 * Included from tab-cleaners.php with $pid set.
 */

$post = $pid ? get_post($pid) : (object) ['ID' => 0, 'post_title' => '', 'post_content' => '', 'post_status' => 'draft'];

$gb_applicant = $pid ? get_user_by('id', (int) get_post_field('post_author', $pid)) : null;
$rate      = get_post_meta($pid, 'hourly_rate', true);
$loc       = function_exists('gb_get_cleaner_location') ? gb_get_cleaner_location($pid) : '';
$exp       = get_post_meta($pid, '_gb_experience', true);
$avail     = get_post_meta($pid, '_gb_availability', true);
$sub_st    = get_post_meta($pid, '_gb_subscription_status', true) ?: 'trial';
$image_url = $pid ? (get_the_post_thumbnail_url($pid, 'medium') ?: '') : '';

$stripe_account_id             = sanitize_text_field((string) get_post_meta($pid, '_gb_stripe_account_id', true));
$stripe_charges_enabled        = get_post_meta($pid, '_gb_stripe_charges_enabled', true) === '1';
$stripe_payouts_enabled        = get_post_meta($pid, '_gb_stripe_payouts_enabled', true) === '1';
$stripe_details_submitted      = get_post_meta($pid, '_gb_stripe_details_submitted', true) === '1';
$stripe_requirements_due_count = (int) get_post_meta($pid, '_gb_stripe_requirements_due_count', true);
$stripe_connect_status         = get_post_meta($pid, '_gb_stripe_connect_status', true) ?: 'not_connected';
$stripe_last_sync              = get_post_meta($pid, '_gb_stripe_last_sync', true);
$stripe_last_error             = get_post_meta($pid, '_gb_stripe_last_error', true);
$payout_interval               = gb_normalize_payout_interval(get_post_meta($pid, '_gb_stripe_payout_interval', true));
$stripe_mode                   = function_exists('gb_get_stripe_config') ? (gb_get_stripe_config()['mode'] ?? 'test') : 'test';

$connect_redirect    = home_url('/manager-dashboard?tab=cleaners&action=edit&id=' . $pid);
$connect_onboard_url = wp_nonce_url(gb_connect_action_url('gb_connect_onboarding', $pid, $connect_redirect), 'gb_connect_onboarding_' . $pid);
$connect_login_url   = wp_nonce_url(gb_connect_action_url('gb_connect_login_link', $pid, $connect_redirect), 'gb_connect_login_' . $pid);
$connect_sync_url    = wp_nonce_url(gb_connect_action_url('gb_connect_sync', $pid, $connect_redirect), 'gb_connect_sync_' . $pid);
$connect_notice      = isset($_GET['connect']) ? sanitize_key(wp_unslash($_GET['connect'])) : '';
$connect_notice_msg  = isset($_GET['connect_msg']) ? sanitize_text_field(wp_unslash($_GET['connect_msg'])) : '';
$connect_status_labels = [
    'active'           => 'Active',
    'pending_review'   => 'Pending review',
    'restricted'       => 'Restricted',
    'needs_onboarding' => 'Needs setting up',
    'not_connected'    => 'Not set up',
];
$connect_status_label = isset($connect_status_labels[$stripe_connect_status]) ? $connect_status_labels[$stripe_connect_status] : ucwords(str_replace('_', ' ', $stripe_connect_status));
$verification_docs    = function_exists('gb_get_cleaner_verification_documents') ? gb_get_cleaner_verification_documents($pid) : [];

// The three checks behind the public badge.
$gb_checks     = function_exists('gb_get_cleaner_checks') ? gb_get_cleaner_checks($pid) : ['id' => false, 'dbs' => false, 'refs' => false];
$gb_all_checks = $gb_checks['id'] && $gb_checks['dbs'] && $gb_checks['refs'];
$gb_outstanding = (int) !$gb_checks['id'] + (int) !$gb_checks['dbs'] + (int) !$gb_checks['refs'];
$gb_refs_confirm = $pid && function_exists('gb_refs_to_confirm') && isset(gb_refs_to_confirm()[$pid]);

$gb_doc_on_file = static function ($key) use ($verification_docs) {
    return !empty($verification_docs[$key]['status']) && $verification_docs[$key]['status'] === 'available';
};

$toa_signed = get_post_meta($pid, '_gb_toa_signed', true) === '1';
$toa_name   = get_post_meta($pid, '_gb_toa_signed_name', true);
$toa_title  = get_post_meta($pid, '_gb_toa_signed_title', true);
$toa_date   = get_post_meta($pid, '_gb_toa_signed_date', true);

$v_phone = get_post_meta($pid, '_gb_cleaner_phone', true);

// Area: what they chose at sign-up, and whether the regional pilot covers it.
$gb_area        = (string) get_post_meta($pid, '_gb_application_service_area', true);
$gb_area_list   = function_exists('gb_application_areas') ? gb_application_areas() : [];
$gb_area_paused = $pid && function_exists('gb_cleaner_pilot_paused') ? gb_cleaner_pilot_paused($pid) : false;
$gb_pilot_state = (string) get_post_meta($pid, '_gb_pilot_area_status', true);
$gb_area_label  = $gb_area === 'outside' ? 'Outside our areas' : ($gb_area !== '' ? $gb_area : ($loc ?: 'Not given'));

$gb_stage  = $pid && function_exists('gb_onboarding_stage') ? gb_onboarding_stage($pid) : ['label' => 'New profile', 'detail' => ''];
$gb_status = ($post && in_array($post->post_status, ['publish', 'pending', 'draft'], true)) ? $post->post_status : 'pending';
$gb_status_labels = ['publish' => 'Live', 'pending' => 'Pending approval', 'draft' => 'Not applied yet'];
$gb_badge_shown = $pid && function_exists('gb_cleaner_is_fully_verified') && gb_cleaner_is_fully_verified($pid);

/*
 * The one thing a manager should do next, in plain English. Worked out in the
 * same order a real application goes through.
 */
$gb_missing_docs = [];
if (!$gb_doc_on_file('doc_id') && !$gb_checks['id']) { $gb_missing_docs[] = 'photo ID'; }
if (!$gb_doc_on_file('doc_dbs') && !$gb_checks['dbs']) { $gb_missing_docs[] = 'Basic DBS certificate'; }
$gb_has_refs = get_post_meta($pid, '_gb_ref1_name', true) && get_post_meta($pid, '_gb_ref2_name', true);

if (!$pid) {
    $gb_next = ['info', 'New profile', 'Fill in the Profile tab and save. The cleaner can then add their own documents.'];
} elseif ($gb_area_paused) {
    $gb_next = ['paused', 'Outside the areas we cover', 'Their setup is paused and they see a friendly "we are rolling out gradually" message. Nothing to do. If you do want to take them on, choose "Area confirmed, allow setup" below and save.'];
} elseif ($gb_status === 'publish' && $gb_all_checks) {
    $gb_next = ['done', 'Live and fully verified', 'Nothing to do. Customers can find and book this cleaner.'];
} elseif ($gb_status === 'publish') {
    $gb_next = ['warn', 'Live, but a check is not ticked', 'The Verified badge is hidden until all three checks are ticked. See the Verification tab.'];
} elseif ($gb_missing_docs || !$gb_has_refs || !$toa_signed) {
    $gb_waiting = $gb_missing_docs;
    if (!$gb_has_refs) { $gb_waiting[] = 'two references'; }
    if (!$toa_signed) { $gb_waiting[] = 'signing the Terms of Association'; }
    $gb_next = ['wait', 'Waiting for the cleaner', 'They still need to provide: ' . implode(', ', $gb_waiting) . '. They are reminded on their dashboard.'];
} elseif (!$gb_all_checks) {
    $gb_next = ['todo', 'Ready for you to check', 'Everything is on file. Open the Verification tab: view the documents, contact both referees, then tick each check.'];
} else {
    $gb_next = ['todo', 'Ready to go live', 'All three checks are ticked. Change the status at the top to "Live" and press Save.'];
}


// Locations are typed by applicants, sometimes all in lower case.
$gb_nice = static function ($text) {
    $text = trim((string) $text);
    return $text !== '' && $text === strtolower($text) ? ucwords($text) : $text;
};
$gb_area_label = $gb_area === 'outside' ? 'Outside our areas' : ($gb_area !== '' ? $gb_area : ($loc ? $gb_nice($loc) : 'Not given'));

/*
 * One status row: label on the left, the same pills the cleaners list uses on
 * the right. ok = green, todo = amber, off = grey.
 */
$gb_status_row = static function ($label, $value, $tone, $tab = '') {
    $class = $tone === 'ok' ? 'pill-active' : 'pill-trial';
    $style = $tone === 'off' ? ' style="background:#f1f5f9; color:#64748b;"' : '';
    ?>
    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; padding:10px 0; border-bottom:1px solid #f1f5f9;">
        <?php if ($tab !== ''): ?>
            <a href="#<?php echo esc_attr($tab); ?>" data-gb-tab="<?php echo esc_attr($tab); ?>" style="font-size:13px; color:#475569; text-decoration:none;"><?php echo esc_html($label); ?></a>
        <?php else: ?>
            <span style="font-size:13px; color:#475569;"><?php echo esc_html($label); ?></span>
        <?php endif; ?>
        <span class="<?php echo esc_attr($class); ?>"<?php echo $style; ?>><?php echo esc_html($value); ?></span>
    </div>
    <?php
};
?>
<form method="post" class="gb-profile-editor" id="gb-cleaner-form" data-cleaner="<?php echo (int) $pid; ?>">
    <input type="hidden" name="post_id" value="<?php echo (int) $pid; ?>">
    <input type="hidden" name="gb_save_action" value="save_cleaner">
    <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>

    <?php if (isset($_GET['msg']) && $_GET['msg'] === 'incomplete'): ?>
        <?php $gb_still_missing = function_exists('gb_cleaner_approval_blockers') ? gb_cleaner_approval_blockers($pid) : []; ?>
        <div class="gb-card" style="margin-bottom:16px; background:#fffbeb; border-color:#fde68a; color:#92400e; padding:12px 14px;">
            Saved, but <strong>not made live</strong>. Before this cleaner can go live:
            <?php if (!empty($gb_still_missing)): ?><ul style="margin:8px 0 0 18px; list-style:disc;"><?php foreach ($gb_still_missing as $gb_m): ?><li><?php echo esc_html($gb_m); ?></li><?php endforeach; ?></ul><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php
    $gb_vet_notices = [
        'declined'    => ['#fef2f2', '#fecaca', '#991b1b', 'Application declined. The cleaner has been emailed and their ID and DBS deleted.'],
        'reopened'    => ['#f0fdf4', '#dcfce7', '#166534', 'Application reopened. The cleaner can carry on with it.'],
        'refs_sent'   => ['#f0fdf4', '#dcfce7', '#166534', 'Reference requests sent. Replies will appear under Character references and you will get an email.'],
        'refs_failed' => ['#fffbeb', '#fde68a', '#92400e', 'No reference request could be sent. Check both referees have a valid email address.'],
    ];
    $gb_vet_msg = isset($_GET['msg']) ? sanitize_key(wp_unslash($_GET['msg'])) : '';
    if (isset($gb_vet_notices[$gb_vet_msg])): list($gb_bg, $gb_bd, $gb_fg, $gb_tx) = $gb_vet_notices[$gb_vet_msg]; ?>
        <div class="gb-card" style="margin-bottom:16px; background:<?php echo esc_attr($gb_bg); ?>; border-color:<?php echo esc_attr($gb_bd); ?>; color:<?php echo esc_attr($gb_fg); ?>; padding:12px 14px;"><?php echo esc_html($gb_tx); ?></div>
    <?php endif; ?>
    <?php $gb_is_declined = function_exists('gb_cleaner_is_declined') && gb_cleaner_is_declined($pid); ?>
    <?php if ($gb_is_declined): ?>
        <div class="gb-card" style="margin-bottom:16px; background:#fef2f2; border-color:#fecaca; color:#991b1b; padding:12px 14px; display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
            <span><strong>Declined</strong> on <?php echo esc_html(date_i18n('j M Y', strtotime((string) get_post_meta($pid, '_gb_declined_at', true)))); ?><?php $gb_dr = (string) get_post_meta($pid, '_gb_decline_reason', true); echo $gb_dr !== '' ? ': ' . esc_html($gb_dr) : '.'; ?></span>
            <button type="submit" form="gb-reopen-form" class="gb-btn-small-os">Reopen application</button>
        </div>
    <?php endif; ?>
    <?php if ($connect_notice === 'error' && $connect_notice_msg !== ''): ?>
        <div class="gb-card" style="margin-bottom:16px; background:#fef2f2; border-color:#fee2e2; color:#991b1b; padding:12px 14px;">Stripe: <?php echo esc_html($connect_notice_msg); ?></div>
    <?php elseif (in_array($connect_notice, ['returned', 'synced'], true)): ?>
        <div class="gb-card" style="margin-bottom:16px; background:#f0fdf4; border-color:#dcfce7; color:#166534; padding:12px 14px;">Stripe <?php echo $connect_notice === 'synced' ? 'status updated.' : 'setup returned successfully.'; ?></div>
    <?php endif; ?>
    <?php if ($gb_refs_confirm): ?>
        <div class="gb-card" style="margin-bottom:16px; background:#fffbeb; border-color:#fde68a; color:#92400e; padding:12px 14px;">
            <strong>Please confirm this cleaner's references.</strong> Before 2 December the references box ticked itself when referee names were filled in. If you have spoken to both referees, leave it ticked and press Save. If not, untick it and save.
            <a href="#verification" data-gb-tab="verification" style="color:inherit; font-weight:700;">Go to references</a>
        </div>
    <?php endif; ?>

    <?php ob_start(); ?><?php if ($gb_applicant): ?><a href="<?php echo esc_url('mailto:' . $gb_applicant->user_email); ?>"><?php echo esc_html($gb_applicant->user_email); ?></a><?php endif; ?><?php if ($v_phone): ?> &middot; <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $v_phone)); ?>"><?php echo esc_html($v_phone); ?></a><?php endif; ?><?php if (!$gb_applicant && !$v_phone): ?>Add the cleaner's details below.<?php endif; ?><?php $gb_contact_line = ob_get_clean(); ?>
    <?php gb_os_header_open($post->post_title ?: 'New cleaner', ['back' => '?tab=cleaners', 'back_label' => 'Back to cleaners', 'sub_html' => $gb_contact_line]); ?>
        <div style="display:flex; gap:12px;">
            <?php // A new or draft profile starts on Pending, never on Live. ?>
            <select name="post_status" class="gb-os-input" style="width:auto; min-width:190px;" aria-label="Status">
                <option value="pending" <?php selected($gb_status, 'pending'); ?>>Pending Approval</option>
                <option value="draft" <?php selected($gb_status, 'draft'); ?>>Draft (not applied)</option>
                <option value="publish" <?php selected($gb_status, 'publish'); ?>>Verified (Live)</option>
            </select>
            <button type="submit" class="gb-header-btn" style="background:#2e7d32; color:#fff; border:none; padding:0 24px; height:42px; border-radius:8px; font-weight:700; cursor:pointer;">Save Changes</button>
        </div>
    </div>

    <div class="gb-filter-bar" role="tablist" aria-label="Cleaner sections">
        <button type="button" class="btn-os" role="tab" data-gb-tab="overview">Overview</button>
        <button type="button" class="btn-os" role="tab" data-gb-tab="verification">Verification<?php echo ($pid && $gb_outstanding) ? ' (' . (int) $gb_outstanding . ' to do)' : ''; ?></button>
        <button type="button" class="btn-os" role="tab" data-gb-tab="profile">Profile</button>
        <button type="button" class="btn-os" role="tab" data-gb-tab="billing">Billing &amp; Payouts</button>
    </div>

    <!-- OVERVIEW -->
    <div class="gb-os-grid" data-gb-panel="overview" role="tabpanel">
        <div class="gb-os-main">
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title"><span class="dashicons dashicons-flag"></span> What to do next</div></div></div>
                <div class="gb-os-body">
                    <div style="font-size:15px; font-weight:700; color:#0f172a;"><?php echo esc_html($gb_next[1]); ?></div>
                    <p style="margin:6px 0 0; font-size:13px; color:#475569; line-height:1.6;"><?php echo esc_html($gb_next[2]); ?></p>
                </div>
            </div>

            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title"><span class="dashicons dashicons-location"></span> Area</div></div></div>
                <div class="gb-os-body">
                    <dl style="display:grid; grid-template-columns:150px minmax(0,1fr); gap:8px; margin:0; font-size:13px;">
                        <dt style="color:#64748b;">Chose at sign-up</dt><dd style="margin:0;"><?php echo esc_html($gb_area === 'outside' ? 'Outside our areas' : ($gb_area ?: 'Not asked (signed up before 2 December)')); ?></dd>
                        <dt style="color:#64748b;">Location on profile</dt><dd style="margin:0;"><?php echo esc_html($loc ? $gb_nice($loc) : 'Not given'); ?></dd>
                        <dt style="color:#64748b;">Areas we cover</dt><dd style="margin:0;"><?php echo esc_html(implode(', ', $gb_area_list)); ?></dd>
                    </dl>
                    <?php if ($pid && function_exists('gb_cleaner_pilot_paused')): ?>
                        <div style="margin-top:15px;">
                            <label class="gb-os-label" for="gb-pilot-status">Area decision</label>
                            <select id="gb-pilot-status" name="_gb_pilot_area_status" class="gb-os-input">
                                <?php foreach (['' => 'Decide from their area (automatic)', 'allowed' => 'Area confirmed, allow setup', 'outside' => 'Outside the pilot, pause setup'] as $gb_v => $gb_l): ?>
                                    <option value="<?php echo esc_attr($gb_v); ?>" <?php selected($gb_pilot_state, $gb_v); ?>><?php echo esc_html($gb_l); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <p style="margin:8px 0 0; font-size:11.5px; color:#64748b;">Live cleaners are never paused automatically. The areas we cover are set in Settings.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php $gb_app = ($pid && function_exists('gb_applicant_progress')) ? gb_applicant_progress($pid) : null; ?>
            <?php if ($gb_app && !$gb_app['declined']): ?>
                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title"><span class="dashicons dashicons-list-view"></span> Their application</div><span style="font-size:12px; font-weight:700; color:#64748b;"><?php echo (int) $gb_app['done']; ?> of 4 steps</span></div></div>
                    <div class="gb-os-body">
                        <dl style="display:grid; grid-template-columns:150px minmax(0,1fr); gap:8px; margin:0 0 14px; font-size:13px;">
                            <dt style="color:#64748b;">Where they are</dt><dd style="margin:0; font-weight:700;"><?php echo esc_html($gb_app['stage_label']); ?><?php echo $gb_app['stuck'] ? ' <span style="color:#92400e;">(stuck)</span>' : ''; ?></dd>
                            <dt style="color:#64748b;">Last active</dt><dd style="margin:0;"><?php echo esc_html($gb_app['idle_days'] < 1 ? 'Today' : ($gb_app['idle_days'] === 1 ? 'Yesterday' : $gb_app['idle_days'] . ' days ago')); ?></dd>
                            <dt style="color:#64748b;">Signed up</dt><dd style="margin:0;"><?php echo esc_html(gb_os_date($gb_app['joined'])); ?></dd>
                            <?php if ($gb_app['referred_by'] !== ''): ?><dt style="color:#64748b;">Recommended by</dt><dd style="margin:0;"><?php echo esc_html($gb_app['referred_by']); ?></dd><?php endif; ?>
                        </dl>
                        <?php $gb_si = 0; foreach ($gb_app['steps'] as $gb_st): $gb_si++; ?>
                            <div style="display:flex; justify-content:space-between; gap:12px; padding:9px 0; border-top:1px solid #f1f5f9; font-size:13px;">
                                <span><strong>Step <?php echo (int) $gb_si; ?>:</strong> <?php echo esc_html($gb_st['label']); ?>
                                    <?php if (!$gb_st['done'] && $gb_st['gaps']): ?><span style="display:block; color:#64748b; font-size:12px; margin-top:2px;"><?php echo esc_html(implode(', ', $gb_st['gaps'])); ?></span><?php endif; ?>
                                </span>
                                <span class="<?php echo $gb_st['state'] === 'done' ? 'pill-active' : 'pill-trial'; ?>"><?php echo esc_html($gb_st['state'] === 'done' ? 'Done' : ($gb_st['state'] === 'waiting' ? 'DBS on its way' : 'To do')); ?></span>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$gb_app['email_ok']): ?><p style="margin:10px 0 0; font-size:12.5px; color:#92400e;">They have not confirmed their email address yet.</p><?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($pid) { include get_template_directory() . '/template-parts/dashboard/cleaner-onboarding.php'; } ?>
        </div>

        <div class="gb-os-sidebar">
            <?php if ($pid): ?>
                <div class="gb-os-card" style="border-top: 3px solid #10b981;">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Status</div></div></div>
                    <div class="gb-os-body" style="padding-top:8px; padding-bottom:8px;">
                        <?php
                        $gb_status_row('Stage', $gb_stage['label'], (isset($gb_stage['tone']) && $gb_stage['tone'] === 'active') ? 'ok' : 'todo');
                        $gb_status_row('Area', $gb_area_paused ? 'Paused' : $gb_area_label, $gb_area_paused ? 'todo' : 'ok', 'overview');
                        $gb_status_row('Photo ID', $gb_checks['id'] ? 'Verified' : ($gb_doc_on_file('doc_id') ? 'To check' : 'Not uploaded'), $gb_checks['id'] ? 'ok' : ($gb_doc_on_file('doc_id') ? 'todo' : 'off'), 'verification');
                        $gb_dbs_coming = function_exists('gb_dbs_on_its_way') && gb_dbs_on_its_way($pid);
                        $gb_status_row('Basic DBS', $gb_checks['dbs'] ? 'Verified' : ($gb_doc_on_file('doc_dbs') ? 'To check' : ($gb_dbs_coming ? 'On its way' : 'Not uploaded')), $gb_checks['dbs'] ? 'ok' : ($gb_doc_on_file('doc_dbs') || $gb_dbs_coming ? 'todo' : 'off'), 'verification');
                        $gb_status_row('References', $gb_checks['refs'] ? ($gb_refs_confirm ? 'Confirm' : 'Verified') : ($gb_has_refs ? 'To contact' : 'Not given'), $gb_checks['refs'] && !$gb_refs_confirm ? 'ok' : ($gb_has_refs ? 'todo' : 'off'), 'verification');
                        $gb_status_row('Terms', $toa_signed ? 'Signed' : 'Not signed', $toa_signed ? 'ok' : 'off');
                        $gb_status_row('Verified badge', $gb_badge_shown ? 'Shown' : 'Hidden', $gb_badge_shown ? 'ok' : 'off');
                        $gb_status_row('Payouts', $connect_status_label, $stripe_connect_status === 'active' ? 'ok' : 'off', 'billing');
                        $gb_status_row('Listing', ['trial' => 'Free trial', 'active' => 'Active', 'cancelled' => 'Cancelled'][$sub_st] ?? ucfirst($sub_st), $sub_st === 'cancelled' ? 'todo' : 'ok', 'billing');
                        ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Terms of Association</div></div></div>
                <div class="gb-os-body">
                    <?php if ($toa_signed): ?>
                        <div style="font-weight:700; color:#166534;">&#10003; Signed</div>
                        <div style="font-size:13px; color:#475569; margin-top:4px;">
                            <?php echo esc_html($toa_name); ?><?php echo $toa_title ? ' (' . esc_html($toa_title) . ')' : ''; ?><?php echo $toa_date ? ' &middot; ' . esc_html(gb_os_date($toa_date)) : ''; ?>
                        </div>
                        <a href="<?php echo esc_url(add_query_arg('agreement_id', $pid, home_url('/manager-dashboard'))); ?>" target="_blank" rel="noopener" class="gb-btn-small-os" style="margin-top:12px; justify-content:center;">Print / Download Agreement</a>
                    <?php else: ?>
                        <div style="color:#ef4444; font-weight:600; font-size:13px;">Not signed yet</div>
                        <div style="font-size:12px; color:#64748b; margin-top:4px;">The cleaner must sign before they can be verified.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- VERIFICATION -->
    <div class="gb-os-grid" data-gb-panel="verification" role="tabpanel" hidden>
        <div class="gb-os-main">
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Green Broom Verified checks</div></div></div>
                <div class="gb-os-body">
                    <p style="margin:0 0 14px; font-size:12.5px; color:#64748b;">
                        The badge shown to customers means all three of these are complete. Tick each one as you confirm it.
                        <?php if (!$gb_all_checks): ?><strong style="color:#b45309;">The badge is currently hidden on this cleaner&rsquo;s profile and listing because at least one check is outstanding.</strong><?php endif; ?>
                    </p>
                    <?php foreach ([
                        'id'   => ['_gb_check_id', 'Identity verified', 'Government issued photo ID uploaded, checked and verified'],
                        'dbs'  => ['_gb_check_dbs', 'Basic DBS certificate verified', 'Basic DBS certificate checked and verified; status periodically reviewed'],
                        'refs' => ['_gb_check_refs', '2 references verified', 'Two character references supplied, referees contacted and replies on file'],
                    ] as $gb_ck => $gb_cfg): list($gb_meta, $gb_lbl, $gb_note) = $gb_cfg; ?>
                        <label style="display:flex; gap:11px; align-items:flex-start; padding:11px 0; border-bottom:1px solid #f1f5f9;">
                            <input type="hidden" name="<?php echo esc_attr($gb_meta); ?>" value="0">
                            <input type="checkbox" name="<?php echo esc_attr($gb_meta); ?>" value="1" <?php checked($gb_checks[$gb_ck]); ?> style="margin-top:3px;">
                            <span>
                                <span style="display:block; font-size:13px; font-weight:700; color:#0f172a;"><?php echo esc_html($gb_lbl); ?></span>
                                <span style="display:block; font-size:11.5px; color:#64748b; margin-top:2px;"><?php echo esc_html($gb_note); ?></span>
                                <?php if ($gb_ck === 'refs' && $gb_refs_confirm): ?>
                                    <span style="display:block; font-size:11.5px; font-weight:700; color:#b45309; margin-top:4px;">Ticked automatically before 2 December. Please confirm.</span>
                                <?php endif; ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <p style="margin:14px 0 0; font-size:11.5px; color:#64748b;">Reference details being supplied does not mean they have been verified. Only tick references after contacting both referees and recording their replies.</p>
                </div>
            </div>

            <?php
            $gb_dbs_num   = (string) get_post_meta($pid, '_gb_dbs_cert_number', true);
            $gb_dbs_date  = (string) get_post_meta($pid, '_gb_dbs_issue_date', true);
            $gb_dbs_issue = function_exists('gb_dbs_date_problem') ? gb_dbs_date_problem($gb_dbs_date) : '';
            $gb_dbs_due   = function_exists('gb_dbs_renewal_due') ? gb_dbs_renewal_due($pid) : 0;
            $gb_renewal   = (string) get_post_meta($pid, '_gb_dbs_renewal_pending', true);
            $gb_age_at    = (string) get_post_meta($pid, '_gb_confirm_age', true);
            $gb_rtw_at    = (string) get_post_meta($pid, '_gb_confirm_rtw', true);
            ?>
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">DBS certificate and the cleaner's declarations</div></div></div>
                <div class="gb-os-body">
                    <?php if ($gb_renewal !== ''): ?>
                        <div style="margin:0 0 14px; padding:10px 12px; background:#fffbeb; border:1px solid #fde68a; border-radius:8px; color:#92400e; font-size:12.5px;">A renewed DBS certificate (issued <?php echo esc_html(gb_os_date($gb_renewal)); ?>) is waiting in Verification Documents. Check it, update the number and date below, and save.</div>
                    <?php endif; ?>
                    <p style="margin:0 0 14px; font-size:12.5px; color:#64748b;">Type these in from the certificate. They are kept after the file itself is deleted, as the record of what you checked.</p>
                    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px;">
                        <div>
                            <label class="gb-os-label" for="gb-dbs-number" style="display:block; font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.04em; margin-bottom:6px;">Certificate number</label>
                            <input id="gb-dbs-number" type="text" name="_gb_dbs_cert_number" class="gb-os-input" value="<?php echo esc_attr($gb_dbs_num); ?>" maxlength="20" placeholder="12-digit number" autocomplete="off">
                        </div>
                        <div>
                            <label class="gb-os-label" for="gb-dbs-issued" style="display:block; font-size:11px; font-weight:700; color:#64748b; text-transform:uppercase; letter-spacing:.04em; margin-bottom:6px;">Date of issue</label>
                            <input id="gb-dbs-issued" type="date" name="_gb_dbs_issue_date" class="gb-os-input" value="<?php echo esc_attr($gb_dbs_date); ?>" max="<?php echo esc_attr(current_time('Y-m-d')); ?>">
                        </div>
                    </div>
                    <div style="font-size:12.5px; margin-top:10px; color:<?php echo $gb_dbs_issue === '' ? '#166534' : '#b45309'; ?>;">
                        <?php if ($gb_dbs_date === ''): ?>
                            No issue date yet.
                        <?php elseif ($gb_dbs_issue !== ''): ?>
                            This certificate is older than <?php echo (int) gb_dbs_max_age_months(); ?> months. Ask the cleaner for a new Basic DBS.
                        <?php else: ?>
                            Within <?php echo (int) gb_dbs_max_age_months(); ?> months.<?php echo $gb_dbs_due ? ' Renewal due ' . esc_html(gb_os_date($gb_dbs_due)) . '.' : ''; ?>
                        <?php endif; ?>
                    </div>
                    <div style="margin-top:14px; padding-top:12px; border-top:1px solid #f1f5f9; font-size:13px; color:#334155; display:grid; gap:6px;">
                        <div><?php echo $gb_age_at !== '' ? '<span style="color:#166534; font-weight:700;">&#10003;</span> Confirmed they are 18 or over' : '<span style="color:#b45309; font-weight:700;">Not confirmed</span> that they are 18 or over'; ?> <span style="color:#64748b;">(check against their photo ID)</span></div>
                        <div><?php echo $gb_rtw_at !== '' ? '<span style="color:#166534; font-weight:700;">&#10003;</span> Confirmed they have the right to work in the UK' : '<span style="color:#b45309; font-weight:700;">Not confirmed</span> that they have the right to work in the UK'; ?></div>
                    </div>
                </div>
            </div>

            <?php
            $gb_refs = [];
            foreach (['1', '2'] as $rn) {
                $gb_refs[$rn] = [
                    'name'   => get_post_meta($pid, "_gb_ref{$rn}_name", true),
                    'addr'   => get_post_meta($pid, "_gb_ref{$rn}_address", true),
                    'email'  => get_post_meta($pid, "_gb_ref{$rn}_email", true),
                    'rel'    => get_post_meta($pid, "_gb_ref{$rn}_relationship", true),
                    // '1' confirmed, '0' not confirmed, '' asked before this question existed.
                    'notrel' => (string) get_post_meta($pid, "_gb_ref{$rn}_not_relative", true),
                    'phone'  => (string) get_post_meta($pid, "_gb_ref{$rn}_phone", true),
                    'asked'  => (string) get_post_meta($pid, "_gb_ref{$rn}_requested", true),
                    'reply'  => get_post_meta($pid, "_gb_ref{$rn}_response", true),
                ];
            }
            ?>
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Character References</div></div></div>
                <div class="gb-os-body">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
                        <p style="margin:0; font-size:11.5px; color:#64748b; flex:1 1 260px;">Referees must be verifiable and must not be relatives. Send each a short form, read their replies, then tick &ldquo;2 references verified&rdquo;.</p>
                        <?php if (($gb_refs['1']['email'] || $gb_refs['2']['email']) && !$gb_is_declined): ?>
                            <button type="submit" form="gb-refs-form" class="gb-btn-small-os"><?php echo ($gb_refs['1']['asked'] || $gb_refs['2']['asked']) ? 'Email both referees again' : 'Email both referees'; ?></button>
                        <?php endif; ?>
                    </div>
                    <?php foreach ($gb_refs as $rn => $r): ?>
                        <div style="padding:12px 0; border-bottom:1px solid #f1f5f9;">
                            <div style="font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; margin-bottom:6px;">Reference <?php echo esc_html($rn); ?></div>
                            <?php if ($r['name'] || $r['addr'] || $r['email']): ?>
                                <div style="font-weight:700; color:#0f172a;"><?php echo esc_html($r['name'] ?: 'Name not given'); ?></div>
                                <?php if ($r['email']): ?><div style="font-size:13px;"><a href="<?php echo esc_url('mailto:' . $r['email']); ?>" style="color:#2e7d32;"><?php echo esc_html($r['email']); ?></a></div><?php endif; ?>
                                <?php if ($r['phone']): ?><div style="font-size:13px;"><a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $r['phone'])); ?>" style="color:#2e7d32;"><?php echo esc_html($r['phone']); ?></a></div><?php endif; ?>
                                <?php if ($r['addr']): ?><div style="font-size:13px; color:#475569;"><?php echo esc_html($r['addr']); ?></div><?php endif; ?>
                                <div style="font-size:13px; color:#475569; margin-top:4px;">How they know them: <?php echo $r['rel'] !== '' ? '<strong style="color:#0f172a;">' . esc_html($r['rel']) . '</strong>' : '<span style="color:#64748b;">Not given</span>'; ?></div>
                                <div style="font-size:12px; margin-top:4px;">
                                    <?php if ($r['notrel'] === '1'): ?>
                                        <span style="color:#166534; font-weight:700;">&#10003; Cleaner confirmed this person is not a relative</span>
                                    <?php elseif ($r['notrel'] === '0'): ?>
                                        <span style="color:#b91c1c; font-weight:700;">Not confirmed as a non-relative</span>
                                    <?php else: ?>
                                        <span style="color:#b45309;">Submitted before we asked about relatives. Check this when you contact them.</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (is_array($r['reply']) && $r['reply']): $gb_rep = $r['reply']; $gb_ok = ($gb_rep['reliable'] ?? '') === 'yes' && ($gb_rep['trust'] ?? '') === 'yes' && ($gb_rep['related'] ?? '') === 'no'; ?>
                                    <div style="margin-top:10px; padding:10px 12px; border-radius:8px; background:<?php echo $gb_ok ? '#f0fdf4' : '#fffbeb'; ?>; border:1px solid <?php echo $gb_ok ? '#dcfce7' : '#fde68a'; ?>; font-size:12.5px; color:#334155; line-height:1.6;">
                                        <strong style="color:<?php echo $gb_ok ? '#166534' : '#92400e'; ?>;">Replied <?php echo esc_html(gb_os_date((string) ($gb_rep['at'] ?? ''))); ?></strong><br>
                                        Known for: <?php echo esc_html($gb_rep['known_for'] ?? ''); ?> &middot; How: <?php echo esc_html($gb_rep['capacity'] ?? ''); ?><br>
                                        Honest and reliable: <strong><?php echo esc_html(ucfirst($gb_rep['reliable'] ?? '')); ?></strong> &middot; Would trust in their home: <strong><?php echo esc_html(ucfirst($gb_rep['trust'] ?? '')); ?></strong> &middot; Related: <strong><?php echo esc_html(ucfirst($gb_rep['related'] ?? '')); ?></strong>
                                        <?php if (!empty($gb_rep['concerns'])): ?><br>Anything to know: <?php echo esc_html($gb_rep['concerns']); ?><?php endif; ?>
                                    </div>
                                <?php elseif ($r['asked'] !== ''): ?>
                                    <div style="font-size:12px; color:#64748b; margin-top:6px;">Form sent <?php echo esc_html(gb_os_date($r['asked'])); ?>, waiting for a reply. <button type="submit" form="gb-refs-form" name="gb_ref_which" value="<?php echo esc_attr($rn); ?>" class="gb-btn-small-os" style="margin-left:6px; padding:4px 10px !important;">Send again</button></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div style="color:#ef4444; font-size:13px; font-weight:600;">Not provided</div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php $gb_audit = ($pid && class_exists('GB_Verification_Log')) ? GB_Verification_Log::get($pid) : []; ?>
            <div class="gb-os-card">
                <div class="gb-os-head">
                    <div class="gb-os-head-content">
                        <div class="gb-os-title">Verification Audit Trail</div>
                        <?php if ($gb_audit): ?>
                            <a class="gb-btn-small-os" href="<?php echo esc_url(wp_nonce_url(add_query_arg(['gb_action' => 'export_verification_log', 'cleaner' => $pid], home_url('/')), 'gb_export_verification_log_' . $pid)); ?>">Download CSV</a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="gb-os-body">
                    <p style="margin:0 0 14px; font-size:12.5px; color:#64748b;">Evidence of the checks carried out, kept after the documents themselves are deleted. No identity data is stored here. Kept for <?php echo esc_html(function_exists('gb_get_audit_retention_years') ? gb_get_audit_retention_years() : 6); ?> years after a profile is taken down.</p>
                    <?php if (!$gb_audit): ?>
                        <p style="margin:0; font-size:12.5px; color:#64748b;">Nothing recorded yet. Entries appear as documents are received and checks are ticked.</p>
                    <?php else: ?>
                        <details>
                            <summary style="cursor:pointer; font-size:13px; font-weight:700; color:#0f172a;">Show <?php echo count($gb_audit); ?> <?php echo count($gb_audit) === 1 ? 'entry' : 'entries'; ?></summary>
                            <div class="gb-table-scroll" style="margin-top:12px;">
                                <table class="gb-booking-table">
                                    <thead><tr><th>When</th><th>Event</th><th>Details</th><th>By</th></tr></thead>
                                    <tbody>
                                    <?php foreach (array_reverse($gb_audit) as $gb_row): ?>
                                        <tr>
                                            <td style="white-space:nowrap; font-size:12px;"><?php echo esc_html(gb_os_date($gb_row['at'], true)); ?></td>
                                            <td style="font-size:12px; font-weight:700; color:#0f172a;"><?php echo esc_html(GB_Verification_Log::describe($gb_row['event'])); ?></td>
                                            <td style="font-size:11.5px; color:#64748b;">
                                                <?php foreach ((array) $gb_row['detail'] as $gb_dk => $gb_dv): if ($gb_dv === '') { continue; } ?>
                                                    <div><?php echo esc_html(ucfirst(str_replace('_', ' ', $gb_dk))); ?>:
                                                        <?php if ($gb_dk === 'sha256'): ?><code style="font-size:10.5px; word-break:break-all;"><?php echo esc_html($gb_dv); ?></code><?php else: echo esc_html($gb_dv); endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </td>
                                            <td style="font-size:11.5px; color:#64748b;"><?php echo esc_html($gb_row['actor']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="gb-os-sidebar">
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Verification Documents</div></div></div>
                <div class="gb-os-body">
                    <?php $gb_any_doc = false; foreach ((array) $verification_docs as $gb_d) { if (is_array($gb_d) && ($gb_d['status'] ?? '') === 'available') { $gb_any_doc = true; } } ?>
                    <?php if ($post->post_status === 'publish' && !$gb_any_doc): ?>
                        <div style="font-size:12px; color:#166534; background:#f0fdf4; border:1px solid #dcfce7; border-radius:8px; padding:12px;">
                            This cleaner is verified. The ID and DBS documents they uploaded are deleted automatically once approval is granted. The audit trail records what was checked and when.
                        </div>
                    <?php else: ?>
                        <?php
                        // Proof of address is no longer asked for; it is only listed
                        // when an earlier applicant already uploaded one.
                        $gb_doc_rows = ['doc_id' => 'Government ID', 'doc_dbs' => 'DBS Certificate'];
                        if (!empty($verification_docs['doc_address'])) {
                            $gb_doc_rows['doc_address'] = 'Proof of Address (no longer required)';
                        }
                        foreach ($gb_doc_rows as $doc_key => $doc_label):
                            $doc      = isset($verification_docs[$doc_key]) && is_array($verification_docs[$doc_key]) ? $verification_docs[$doc_key] : [];
                            $doc_url  = function_exists('gb_get_cleaner_verification_document_url') ? gb_get_cleaner_verification_document_url($pid, $doc_key) : '';
                            $uploaded = !empty($doc['uploaded_at']) ? gb_os_date((string) $doc['uploaded_at'], true) : '';
                            $on_file  = !empty($doc['status']) && $doc['status'] === 'available';
                            ?>
                            <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 0; border-bottom:1px solid #f1f5f9;">
                                <div>
                                    <div style="font-weight:700; color:#0f172a;"><?php echo esc_html($doc_label); ?></div>
                                    <div style="font-size:11px; color:<?php echo $on_file ? '#64748b' : '#64748b'; ?>;"><?php echo $on_file ? 'Uploaded ' . esc_html($uploaded) : 'No document on file yet.'; ?></div>
                                </div>
                                <?php if ($doc_url !== '' && $on_file): ?>
                                    <a href="<?php echo esc_url($doc_url); ?>" target="_blank" rel="noopener" class="gb-btn-small-os" style="justify-content:center; white-space:nowrap;">View</a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <div style="font-size:11px; color:#64748b; margin-top:12px;">Kept in private storage, never the public media library, and deleted once you have ticked the checks and the cleaner is live. Also deleted if the application is declined or left untouched for <?php echo (int) (function_exists('gb_document_purge_months') ? gb_document_purge_months() : 6); ?> months.</div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($pid && $post->post_status !== 'publish' && !$gb_is_declined): ?>
                <?php
                /*
                 * One button to approve, instead of ticking the checks, changing
                 * the status box and pressing Save. It saves the whole form
                 * (including any ticks just made) with the status set to live,
                 * and the same server-side check still refuses it if anything
                 * is missing, saying what.
                 */
                $gb_approve_blockers = function_exists('gb_cleaner_approval_blockers') ? (array) gb_cleaner_approval_blockers($pid) : array();
                ?>
                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Approve</div></div></div>
                    <div class="gb-os-body" style="font-size:13px;">
                        <?php if ($gb_approve_blockers): ?>
                            <div style="color:#64748b; margin-bottom:10px;">Still needed: <?php echo esc_html(implode(', ', $gb_approve_blockers)); ?>. Tick the checks above as you complete them.</div>
                        <?php else: ?>
                            <div style="color:#166534; font-weight:700; margin-bottom:10px;">&#10003; Everything is checked.</div>
                        <?php endif; ?>
                        <button type="submit" form="gb-cleaner-form" name="gb_approve_live" value="1" class="gb-header-btn" style="background:#2e7d32; color:#fff; border:none; padding:0 20px; height:42px; border-radius:8px; font-weight:700; cursor:pointer;" onclick="return confirm('Approve this cleaner and make their profile live? They will be emailed.');">Approve and make live</button>
                    </div>
                </div>
                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Decline application</div></div></div>
                    <div class="gb-os-body">
                        <p style="margin:0 0 10px; font-size:12.5px; color:#64748b;">If this applicant is not right for The Green Broom. They get a polite email with your reason, and their ID and DBS are deleted. You can reopen it later.</p>
                        <textarea name="gb_decline_reason" form="gb-decline-form" class="gb-os-input" rows="3" maxlength="600" placeholder="Reason, shown to the cleaner (optional)" style="resize:vertical;"></textarea>
                        <button type="submit" form="gb-decline-form" class="gb-btn-small-os" style="margin-top:10px; color:#991b1b !important; border-color:#fecaca !important;" onclick="return confirm('Decline this application and email the cleaner?');">Decline application</button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- PROFILE -->
    <div class="gb-os-grid" data-gb-panel="profile" role="tabpanel" hidden>
        <div class="gb-os-main">
            <div class="gb-identity-block">
                <?php if ($image_url): ?><img src="<?php echo esc_url($image_url); ?>" class="gb-avatar-large" alt=""><?php else: ?><div class="gb-avatar-large" style="display:flex; align-items:center; justify-content:center;"><span class="dashicons dashicons-camera" style="font-size:28px; color:#cbd5e1;"></span></div><?php endif; ?>
                <div style="flex-grow:1;">
                    <label class="gb-os-label" for="gb-cp-name">Display Name</label>
                    <input type="text" id="gb-cp-name" name="post_title" class="gb-os-input" style="font-size:18px; font-weight:700;" value="<?php echo esc_attr($post->post_title); ?>">
                    <?php if (!$image_url && $pid): ?>
                        <div style="margin-top:8px; font-size:12px; color:#92400e; background:#fffbeb; border:1px solid #fde68a; border-radius:6px; padding:6px 10px; display:inline-block;">No profile photo yet. Their listing shows a grey placeholder until they add one from Edit Profile.</div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title"><span class="dashicons dashicons-editor-alignleft"></span> Experience &amp; About</div></div></div>
                <div class="gb-os-body">
                    <textarea name="post_content" class="gb-os-input" rows="9" style="min-height:180px; resize:vertical; line-height:1.55;" aria-label="Experience and about"><?php echo esc_textarea($post->post_content); ?></textarea>
                </div>
            </div>

            <?php
            $gb_all_services = get_posts(['post_type' => 'gb_service', 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC']);
            $gb_has_services = get_post_meta($pid, 'gb_services', true);
            $gb_has_services = is_array($gb_has_services) ? $gb_has_services : [];
            ?>
            <?php if ($gb_all_services): ?>
                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Services offered</div></div></div>
                    <div class="gb-os-body">
                        <input type="hidden" name="gb_services_present" value="1">
                        <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(160px, 1fr)); gap:8px;">
                            <?php foreach ($gb_all_services as $gb_sv): ?>
                                <label style="display:flex; gap:8px; align-items:center; padding:9px 12px; border:1px solid #e2e8f0; border-radius:8px; font-size:13px; cursor:pointer;">
                                    <input type="checkbox" name="gb_services_mgr[]" value="<?php echo esc_attr($gb_sv->post_title); ?>" <?php checked(in_array($gb_sv->post_title, $gb_has_services, true)); ?>>
                                    <?php echo esc_html($gb_sv->post_title); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <p style="margin:10px 0 0; font-size:12px; color:#64748b;">Customers filter by these. A cleaner needs at least one to go live.</p>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (function_exists('gb_render_schedule_editor')): ?>
                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Working week</div></div></div>
                    <div class="gb-os-body">
                        <p style="margin:0 0 14px; color:#64748b; font-size:13px;">The same schedule the cleaner sets on their own Schedule page. It sets the hours and availability on their profile.</p>
                        <input type="hidden" name="gb_schedule_present" value="1">
                        <?php gb_render_schedule_editor($pid, 'gb_schedule'); ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="gb-os-sidebar">
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Service Details</div></div></div>
                <div class="gb-os-body">
                    <?php if ($pid && function_exists('gb_cleaner_name_display')): $gb_full_title = get_post_field('post_title', $pid, 'raw'); ?>
                        <div style="margin-bottom:15px;">
                            <label class="gb-os-label" for="gb-cp-namedisplay">Name shown to customers</label>
                            <select id="gb-cp-namedisplay" name="gb_name_display" class="gb-os-input">
                                <option value="initial" <?php selected(gb_cleaner_name_display($pid), 'initial'); ?>><?php echo esc_html(gb_public_name_from($gb_full_title, 'initial')); ?> (first name and initial)</option>
                                <option value="full" <?php selected(gb_cleaner_name_display($pid), 'full'); ?>><?php echo esc_html(gb_public_name_from($gb_full_title, 'full')); ?> (full name)</option>
                            </select>
                            <p style="margin:6px 0 0; font-size:11.5px; color:#64748b;">The cleaner chooses this in Edit profile. Manager OS always shows their full name.</p>
                        </div>
                    <?php endif; ?>
                    <div style="margin-bottom:15px;">
                        <label class="gb-os-label" for="gb-cp-rate">Hourly Rate (&pound;)</label>
                        <input type="number" id="gb-cp-rate" name="hourly_rate" class="gb-os-input" value="<?php echo esc_attr($rate); ?>">
                    </div>
                    <div style="margin-bottom:15px;">
                        <label class="gb-os-label" for="gb-cp-loc">Location</label>
                        <input type="text" id="gb-cp-loc" name="_gb_location" class="gb-os-input" value="<?php echo esc_attr($loc); ?>">
                    </div>
                    <div style="margin-bottom:15px;">
                        <label class="gb-os-label" for="gb-cp-postcodes">Postcodes covered</label>
                        <input type="text" id="gb-cp-postcodes" name="_gb_postcodes" class="gb-os-input" value="<?php echo esc_attr((string) get_post_meta($pid, '_gb_postcodes', true)); ?>" placeholder="e.g. L21, L22, L23">
                    </div>
                    <div style="margin-bottom:15px;">
                        <label class="gb-os-label" for="gb-cp-exp">Experience</label>
                        <input type="text" id="gb-cp-exp" name="_gb_experience" class="gb-os-input" value="<?php echo esc_attr($exp); ?>">
                    </div>
                    <label class="gb-os-label" for="gb-cp-avail">Availability Status</label>
                    <select id="gb-cp-avail" name="_gb_availability" class="gb-os-input">
                        <option value="Available" <?php selected($avail, 'Available'); ?>>Available</option>
                        <option value="Booked" <?php selected($avail, 'Booked'); ?>>Fully Booked</option>
                    </select>
                </div>
            </div>

            <?php
            // Counted from approved reviews and past bookings, so not editable.
            $gb_real_rating   = function_exists('gb_get_cleaner_rating') ? gb_get_cleaner_rating($pid) : ['average' => 0.0, 'rated' => 0];
            $gb_cleaner_stats = function_exists('gb_get_cleaner_stats') ? gb_get_cleaner_stats($pid) : ['completed' => 0, 'repeat' => 0];
            ?>
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Performance Stats</div></div></div>
                <div class="gb-os-body">
                    <label class="gb-os-label">Rating</label>
                    <p style="margin:4px 0 15px; color:#64748b; font-size:12px; line-height:1.5;">
                        <?php echo (int) $gb_real_rating['rated'] > 0 ? esc_html(number_format((float) $gb_real_rating['average'], 1)) . ' from ' . (int) $gb_real_rating['rated'] . ' rated reviews.' : 'No rated reviews yet.'; ?> Counted from approved reviews, not editable.
                    </p>
                    <label class="gb-os-label">Track Record</label>
                    <p style="margin:4px 0 0; color:#64748b; font-size:12px; line-height:1.5;">
                        <?php echo (int) $gb_cleaner_stats['completed']; ?> completed, <?php echo (int) $gb_cleaner_stats['repeat']; ?> repeat customers. Counted from past confirmed bookings, not editable.
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- BILLING -->
    <div class="gb-os-grid" data-gb-panel="billing" role="tabpanel" hidden>
        <div class="gb-os-main">
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Stripe Connect</div></div></div>
                <div class="gb-os-body">
                    <div style="margin-bottom:12px;">
                        <label class="gb-os-label">Connect Status</label>
                        <div style="font-weight:700; color:#0f172a;"><?php echo esc_html($connect_status_label); ?></div>
                        <div style="font-size:11px; color:#64748b; margin-top:4px;">Environment: <?php echo $stripe_mode === 'live' ? 'Live' : 'Test (Sandbox)'; ?></div>
                    </div>
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:12px; font-size:12px;">
                        <div>Charges: <strong><?php echo $stripe_charges_enabled ? 'Enabled' : 'Disabled'; ?></strong></div>
                        <div>Payouts: <strong><?php echo $stripe_payouts_enabled ? 'Enabled' : 'Disabled'; ?></strong></div>
                        <div>Details: <strong><?php echo $stripe_details_submitted ? 'Submitted' : 'Missing'; ?></strong></div>
                        <div>Requirements: <strong><?php echo (int) $stripe_requirements_due_count; ?> due</strong></div>
                    </div>
                    <div style="margin-bottom:12px;">
                        <label class="gb-os-label">Connected Account ID</label>
                        <input type="text" class="gb-os-input" value="<?php echo esc_attr($stripe_account_id ?: 'Not connected yet'); ?>" readonly>
                    </div>
                    <div style="margin-bottom:12px;">
                        <label class="gb-os-label" for="gb-cp-payout">Payout Schedule</label>
                        <select id="gb-cp-payout" name="_gb_stripe_payout_interval" class="gb-os-input">
                            <option value="daily" <?php selected($payout_interval, 'daily'); ?>>Daily</option>
                            <option value="manual" <?php selected($payout_interval, 'manual'); ?>>Manual</option>
                            <option value="weekly" <?php selected($payout_interval, 'weekly'); ?>>Weekly</option>
                            <option value="monthly" <?php selected($payout_interval, 'monthly'); ?>>Monthly</option>
                        </select>
                    </div>
                    <?php if ($stripe_last_sync): ?><div style="font-size:11px; color:#64748b; margin-bottom:10px;">Last synced: <?php echo esc_html(gb_os_date($stripe_last_sync, true)); ?></div><?php endif; ?>
                    <?php if (!empty($stripe_last_error)): ?><div style="font-size:11px; color:#b91c1c; margin-bottom:10px;"><?php echo esc_html($stripe_last_error); ?></div><?php endif; ?>
                    <div style="display:flex; flex-wrap:wrap; gap:8px;">
                        <a href="<?php echo esc_url($connect_onboard_url); ?>" class="gb-btn-small-os" style="justify-content:center;"><?php echo $stripe_account_id ? 'Continue Onboarding' : 'Start Onboarding'; ?></a>
                        <?php if ($stripe_account_id): ?>
                            <a href="<?php echo esc_url($connect_login_url); ?>" class="gb-btn-small-os" style="justify-content:center;">Open Express Dashboard</a>
                            <a href="<?php echo esc_url($connect_sync_url); ?>" class="gb-btn-small-os" style="justify-content:center;">Sync Stripe Status</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="gb-os-sidebar">
            <div class="gb-os-card" style="border-top: 3px solid #10b981;">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Subscription</div></div></div>
                <div class="gb-os-body">
                    <div style="margin-bottom:15px;">
                        <label class="gb-os-label" for="gb-cp-sub">Account Type</label>
                        <select id="gb-cp-sub" name="_gb_subscription_status" class="gb-os-input">
                            <option value="trial" <?php selected($sub_st, 'trial'); ?>>Free Trial</option>
                            <option value="active" <?php selected($sub_st, 'active'); ?>>Active Member</option>
                            <?php // Stripe can set this; without the option a cancelled cleaner would revert to Free Trial on save. ?>
                            <option value="cancelled" <?php selected($sub_st, 'cancelled'); ?>>Cancelled</option>
                        </select>
                    </div>
                    <label class="gb-os-label" for="gb-cp-renew">Next Renewal</label>
                    <input type="date" id="gb-cp-renew" name="_gb_sub_renewal" class="gb-os-input" value="<?php echo esc_attr(get_post_meta($pid, '_gb_sub_renewal', true)); ?>">
                </div>
            </div>
            <?php if ($pid && function_exists('gb_dbs_refund_state')): ?>
                <?php
                /*
                 * Two sides of a recommendation (inc/referrals.php): who
                 * recommended this cleaner, and this cleaner's own DBS refund,
                 * which they earn when someone they recommended is verified
                 * and has done a first job.
                 */
                $gb_refund     = gb_dbs_refund_state($pid);
                $gb_ref_by     = gb_referral_source_label($pid);
                $gb_ref_made   = count(gb_referrals_made_by($pid));
                $gb_ref_live   = count(gb_referrals_made_by($pid, true));
                $gb_own_state  = function_exists('gb_referrer_refund_state') ? gb_referrer_refund_state($pid) : '';
                $gb_own_for    = 0;
                if ($gb_own_state === 'due') {
                    foreach (gb_referrals_made_by($pid, true) as $gb_rid) { if (gb_dbs_refund_state($gb_rid) === 'due') { $gb_own_for = (int) $gb_rid; break; } }
                } elseif ($gb_own_state === 'refunded') {
                    $gb_own_for = (int) get_post_meta($pid, '_gb_own_dbs_refund_for', true);
                }
                ?>
                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title"><span class="dashicons dashicons-groups"></span> Recommendations</div></div></div>
                    <div class="gb-os-body" style="font-size:13px;">
                        <?php if ($gb_ref_by !== ''): ?>
                            <div style="margin-bottom:8px;">Recommended by <strong><?php echo esc_html($gb_ref_by); ?></strong>.<?php if (gb_referral_is_typed($pid)): ?> <span style="color:#64748b;">They typed this name rather than using a link, so check who it is.</span><?php endif; ?></div>
                            <?php if ($gb_refund === 'refunded'): ?>
                                <div style="font-weight:700; color:#166534;">&#10003; <?php echo esc_html($gb_ref_by); ?>'s DBS refund paid <?php echo esc_html(gb_os_date((string) get_post_meta($pid, '_gb_dbs_refunded', true))); ?>.</div>
                            <?php elseif ($gb_refund === 'due'): ?>
                                <div style="font-weight:700; color:#92400e; margin-bottom:10px;">Refund <?php echo esc_html($gb_ref_by); ?>'s DBS fee: this cleaner is verified and has done their first job.</div>
                                <button type="submit" form="gb-refund-form" class="gb-btn-small-os" onclick="return confirm(<?php echo esc_attr(wp_json_encode('Mark ' . $gb_ref_by . "'s DBS refund as paid?")); ?>);">Mark refunded</button>
                            <?php elseif ($gb_refund === 'already'): ?>
                                <div style="color:#64748b;"><?php echo esc_html($gb_ref_by); ?> has already had their DBS refunded for an earlier recommendation.</div>
                            <?php else: ?>
                                <div style="color:#64748b;">When this cleaner is verified and has done their first job, <?php echo esc_html($gb_ref_by); ?> gets their DBS fee refunded. It will appear in Needs you.</div>
                            <?php endif; ?>
                        <?php else: ?>
                            <div style="color:#64748b;">Not recommended by anyone.</div>
                        <?php endif; ?>
                        <?php if (get_post_status($pid) === 'publish'): ?>
                            <div style="margin-top:12px; padding-top:12px; border-top:1px solid #f1f5f9;">
                                <div style="margin-bottom:10px;"><strong>Their own DBS refund:</strong>
                                    <?php if ($gb_own_state === 'refunded'): ?>
                                        <span style="color:#166534;">&#10003; paid <?php echo esc_html(gb_os_date((string) get_post_meta($pid, '_gb_own_dbs_refunded', true))); ?><?php echo $gb_own_for ? esc_html(', for recommending ' . get_the_title($gb_own_for)) : ''; ?>.</span>
                                    <?php elseif ($gb_own_state === 'due'): ?>
                                        <span style="color:#92400e;">due, for recommending <?php echo esc_html(get_the_title($gb_own_for)); ?>.</span>
                                        <button type="submit" form="gb-refund-own-form" class="gb-btn-small-os" style="margin-top:8px;" onclick="return confirm('Mark this DBS refund as paid?');">Mark refunded</button>
                                    <?php else: ?>
                                        <span style="color:#64748b;">not yet. It is due when someone they recommended is verified and has done their first job.</span>
                                    <?php endif; ?>
                                </div>
                                <label class="gb-os-label" for="gb-ref-link">Their link to recommend others</label>
                                <input id="gb-ref-link" class="gb-os-input" type="text" readonly value="<?php echo esc_attr(gb_referral_link($pid)); ?>" onclick="this.select();">
                                <div style="margin-top:8px; color:#64748b;"><?php echo esc_html(($gb_ref_made === 1 ? '1 person has signed up from it' : $gb_ref_made . ' people have signed up from it') . ($gb_ref_made ? ', ' . $gb_ref_live . ' now live.' : '.')); ?></div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
            <?php
            // Stripe's view of the listing in the current mode, trial history, and
            // any sign that this is the same person as another cleaner account.
            if ($pid && function_exists('gb_identity_render_manager_panel')) {
                gb_identity_render_manager_panel($pid);
            }
            ?>
        </div>
    </div>
</form>

<?php // Small forms for the vetting buttons above, which sit inside the main form and point here with form="". ?>
<?php foreach (['gb-decline-form' => 'decline_cleaner', 'gb-reopen-form' => 'reopen_cleaner', 'gb-refs-form' => 'request_references', 'gb-refund-form' => 'dbs_refunded'] as $gb_fid => $gb_act): ?>
    <form method="post" id="<?php echo esc_attr($gb_fid); ?>" hidden>
        <input type="hidden" name="post_id" value="<?php echo (int) $pid; ?>">
        <input type="hidden" name="gb_save_action" value="<?php echo esc_attr($gb_act); ?>">
        <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce', true, true); ?>
    </form>
<?php endforeach; ?>
<?php if (!empty($gb_own_for) && isset($gb_own_state) && $gb_own_state === 'due'): ?>
    <?php // This cleaner's own refund is recorded against the recommendation that earned it. ?>
    <form method="post" id="gb-refund-own-form" hidden>
        <input type="hidden" name="post_id" value="<?php echo (int) $gb_own_for; ?>">
        <input type="hidden" name="gb_save_action" value="dbs_refunded">
        <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce', true, true); ?>
    </form>
<?php endif; ?>

<script>
(function () {
    var form = document.getElementById('gb-cleaner-form');
    if (!form) { return; }
    var buttons = form.querySelectorAll('.gb-filter-bar [data-gb-tab]');
    var panels = form.querySelectorAll('[data-gb-panel]');
    var names = ['overview', 'verification', 'profile', 'billing'];
    var key = 'gb-cleaner-tab-' + form.getAttribute('data-cleaner');

    function show(name) {
        if (names.indexOf(name) < 0) { name = 'overview'; }
        buttons.forEach(function (b) {
            var on = b.getAttribute('data-gb-tab') === name;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        panels.forEach(function (p) { p.hidden = p.getAttribute('data-gb-panel') !== name; });
        try { sessionStorage.setItem(key, name); } catch (e) {}
        if (history.replaceState) { history.replaceState(null, '', '#' + name); }
    }

    form.addEventListener('click', function (e) {
        var link = e.target.closest('[data-gb-tab]');
        if (!link) { return; }
        e.preventDefault();
        show(link.getAttribute('data-gb-tab'));
    });

    // Open on the tab in the address, or the one they saved from.
    var start = location.hash.slice(1);
    if (!start) { try { start = sessionStorage.getItem(key) || ''; } catch (e) {} }
    show(start || 'overview');

    // Warn before leaving with unsaved changes.
    var changed = false;
    form.addEventListener('change', function () { changed = true; });
    // Any form on the page (the vetting buttons post their own small forms).
    document.addEventListener('submit', function () { changed = false; }, true);
    window.addEventListener('beforeunload', function (e) { if (changed) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
