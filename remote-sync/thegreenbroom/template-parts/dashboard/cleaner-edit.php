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

$gb_chip = static function ($label, $value, $tone, $tab) {
    printf(
        '<button type="button" class="gb-cp-chip is-%s" data-gb-tab="%s"><span>%s</span><strong>%s</strong></button>',
        esc_attr($tone), esc_attr($tab), esc_html($label), esc_html($value)
    );
};
?>
<form method="post" class="gb-profile-editor gb-cp" id="gb-cleaner-form" data-cleaner="<?php echo (int) $pid; ?>">
    <input type="hidden" name="post_id" value="<?php echo (int) $pid; ?>">
    <input type="hidden" name="gb_save_action" value="save_cleaner">
    <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>

    <div class="gb-cp-bar">
        <div class="gb-cp-who">
            <a href="?tab=cleaners" class="gb-cp-back">&larr; All cleaners</a>
            <div class="gb-cp-id">
                <?php if ($image_url): ?>
                    <img src="<?php echo esc_url($image_url); ?>" alt="" class="gb-cp-avatar">
                <?php else: ?>
                    <span class="gb-cp-avatar gb-cp-avatar-empty" aria-hidden="true"><?php echo esc_html(strtoupper(substr((string) $post->post_title, 0, 1)) ?: '?'); ?></span>
                <?php endif; ?>
                <div>
                    <h1><?php echo esc_html($post->post_title ?: 'New cleaner'); ?></h1>
                    <div class="gb-cp-contact">
                        <span class="gb-cp-status is-<?php echo esc_attr($gb_status); ?>"><?php echo esc_html($gb_status_labels[$gb_status]); ?></span>
                        <?php if ($gb_applicant): ?>
                            <a href="<?php echo esc_url('mailto:' . $gb_applicant->user_email); ?>"><?php echo esc_html($gb_applicant->user_email); ?></a>
                        <?php endif; ?>
                        <?php if ($v_phone): ?>
                            <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $v_phone)); ?>"><?php echo esc_html($v_phone); ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <div class="gb-cp-save">
            <label class="screen-reader-text" for="gb-cp-status">Status</label>
            <?php // A new or draft profile starts on Pending, never on Live. ?>
            <select name="post_status" id="gb-cp-status" class="gb-os-input">
                <option value="pending" <?php selected($gb_status, 'pending'); ?>>Pending approval</option>
                <option value="draft" <?php selected($gb_status, 'draft'); ?>>Not applied yet</option>
                <option value="publish" <?php selected($gb_status, 'publish'); ?>>Live (verified)</option>
            </select>
            <button type="submit" class="gb-cp-btn">Save</button>
            <span class="gb-cp-dirty" hidden>Unsaved changes</span>
        </div>
    </div>

    <?php if (isset($_GET['msg']) && $_GET['msg'] === 'incomplete'): ?>
        <?php $gb_still_missing = function_exists('gb_cleaner_verification_missing') ? gb_cleaner_verification_missing($pid) : []; ?>
        <div class="gb-cp-alert is-warn">
            Saved, but <strong>not made live</strong>: this cleaner cannot go live until everything is on file.
            <?php if (!empty($gb_still_missing)): ?>Still missing: <?php echo esc_html(implode(', ', $gb_still_missing)); ?>.<?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($connect_notice === 'error' && $connect_notice_msg !== ''): ?>
        <div class="gb-cp-alert is-error">Stripe: <?php echo esc_html($connect_notice_msg); ?></div>
    <?php elseif (in_array($connect_notice, ['returned', 'synced'], true)): ?>
        <div class="gb-cp-alert is-ok">Stripe <?php echo $connect_notice === 'synced' ? 'status updated.' : 'setup returned successfully.'; ?></div>
    <?php endif; ?>
    <?php if ($gb_refs_confirm): ?>
        <div class="gb-cp-alert is-warn">
            <strong>Please confirm this cleaner's references.</strong> Before 2 December the references box ticked itself when referee names were filled in, so it may not reflect a real check. If you have spoken to both referees, leave it ticked and press Save. If not, untick it and save.
            <button type="button" class="gb-cp-link" data-gb-tab="verification">Go to references</button>
        </div>
    <?php endif; ?>

    <?php if ($pid): ?>
        <div class="gb-cp-chips" aria-label="Summary">
            <?php
            $gb_chip('Stage', $gb_stage['label'], 'info', 'overview');
            $gb_chip('Area', $gb_area_paused ? $gb_area_label . ' (paused)' : $gb_area_label, $gb_area_paused ? 'warn' : 'ok', 'overview');
            $gb_chip('Photo ID', $gb_checks['id'] ? 'Verified' : ($gb_doc_on_file('doc_id') ? 'To check' : 'Not uploaded'), $gb_checks['id'] ? 'ok' : ($gb_doc_on_file('doc_id') ? 'todo' : 'off'), 'verification');
            $gb_chip('DBS', $gb_checks['dbs'] ? 'Verified' : ($gb_doc_on_file('doc_dbs') ? 'To check' : 'Not uploaded'), $gb_checks['dbs'] ? 'ok' : ($gb_doc_on_file('doc_dbs') ? 'todo' : 'off'), 'verification');
            $gb_chip('References', $gb_checks['refs'] ? ($gb_refs_confirm ? 'Please confirm' : 'Verified') : ($gb_has_refs ? 'To contact' : 'Not given'), $gb_checks['refs'] ? ($gb_refs_confirm ? 'todo' : 'ok') : ($gb_has_refs ? 'todo' : 'off'), 'verification');
            $gb_chip('Terms', $toa_signed ? 'Signed' : 'Not signed', $toa_signed ? 'ok' : 'off', 'overview');
            $gb_chip('Badge', $gb_badge_shown ? 'Shown' : 'Hidden', $gb_badge_shown ? 'ok' : 'off', 'verification');
            $gb_chip('Payouts', $connect_status_label, $stripe_connect_status === 'active' ? 'ok' : 'off', 'billing');
            $gb_chip('Listing', ['trial' => 'Free trial', 'active' => 'Paying', 'cancelled' => 'Cancelled'][$sub_st] ?? ucfirst($sub_st), $sub_st === 'cancelled' ? 'warn' : 'ok', 'billing');
            ?>
        </div>
    <?php endif; ?>

    <nav class="gb-cp-tabs" role="tablist" aria-label="Cleaner sections">
        <button type="button" role="tab" data-gb-tab="overview" id="gb-cp-tab-overview" aria-controls="gb-cp-overview">Overview</button>
        <button type="button" role="tab" data-gb-tab="verification" id="gb-cp-tab-verification" aria-controls="gb-cp-verification">
            Verification<?php if ($pid && $gb_outstanding): ?> <span class="gb-cp-count"><?php echo (int) $gb_outstanding; ?></span><?php endif; ?>
        </button>
        <button type="button" role="tab" data-gb-tab="profile" id="gb-cp-tab-profile" aria-controls="gb-cp-profile">Profile</button>
        <button type="button" role="tab" data-gb-tab="billing" id="gb-cp-tab-billing" aria-controls="gb-cp-billing">Billing &amp; payouts</button>
    </nav>

    <!-- OVERVIEW -->
    <section class="gb-cp-panel" id="gb-cp-overview" role="tabpanel" aria-labelledby="gb-cp-tab-overview" data-gb-panel="overview">
        <div class="gb-cp-next is-<?php echo esc_attr($gb_next[0]); ?>">
            <span class="gb-cp-next-kicker">What to do next</span>
            <strong><?php echo esc_html($gb_next[1]); ?></strong>
            <p><?php echo esc_html($gb_next[2]); ?></p>
        </div>

        <div class="gb-cp-grid">
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Area</div></div></div>
                <div class="gb-os-body">
                    <dl class="gb-cp-dl">
                        <dt>Chose at sign-up</dt><dd><?php echo esc_html($gb_area === 'outside' ? 'Outside our areas' : ($gb_area ?: 'Not asked (signed up before 2 December)')); ?></dd>
                        <dt>Location on profile</dt><dd><?php echo esc_html($loc ?: 'Not given'); ?></dd>
                        <dt>Areas we cover</dt><dd><?php echo esc_html(implode(', ', $gb_area_list)); ?></dd>
                        <dt>Setup</dt><dd><strong style="color:<?php echo $gb_area_paused ? '#b45309' : '#166534'; ?>;"><?php echo $gb_area_paused ? 'Paused: outside the pilot' : 'Allowed'; ?></strong></dd>
                    </dl>
                    <?php if ($pid && function_exists('gb_cleaner_pilot_paused')): ?>
                        <label class="gb-os-label" for="gb-pilot-status" style="margin-top:14px;">Area decision</label>
                        <select id="gb-pilot-status" name="_gb_pilot_area_status" class="gb-os-input">
                            <?php foreach (['' => 'Decide from their area (automatic)', 'allowed' => 'Area confirmed, allow setup', 'outside' => 'Outside the pilot, pause setup'] as $gb_v => $gb_l): ?>
                                <option value="<?php echo esc_attr($gb_v); ?>" <?php selected($gb_pilot_state, $gb_v); ?>><?php echo esc_html($gb_l); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="gb-cp-hint">Live cleaners are never paused automatically. Areas we cover are set in Settings.</p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Terms of Association</div></div></div>
                <div class="gb-os-body">
                    <?php if ($toa_signed): ?>
                        <div style="font-weight:700; color:#166534;">Signed</div>
                        <div class="gb-cp-hint" style="margin-top:4px;">
                            <?php echo esc_html($toa_name); ?><?php echo $toa_title ? ' (' . esc_html($toa_title) . ')' : ''; ?><?php echo $toa_date ? ', ' . esc_html(date_i18n('j M Y', strtotime($toa_date))) : ''; ?>
                        </div>
                        <a href="<?php echo esc_url(add_query_arg('agreement_id', $pid, home_url('/manager-dashboard'))); ?>" target="_blank" rel="noopener" class="gb-btn-small-os" style="margin-top:12px;">Print or download</a>
                    <?php else: ?>
                        <div style="color:#b91c1c; font-weight:700;">Not signed yet</div>
                        <div class="gb-cp-hint" style="margin-top:4px;">The cleaner must sign before they can go live.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <?php if ($pid) { include get_template_directory() . '/template-parts/dashboard/cleaner-onboarding.php'; } ?>
    </section>

    <!-- VERIFICATION -->
    <section class="gb-cp-panel" id="gb-cp-verification" role="tabpanel" aria-labelledby="gb-cp-tab-verification" data-gb-panel="verification" hidden>
        <div class="gb-cp-grid">
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Green Broom Verified checks</div></div></div>
                <div class="gb-os-body">
                    <p class="gb-cp-hint" style="margin:0 0 6px;">
                        Customers see the Verified badge only when all three are ticked. Tick each one once you have confirmed it yourself.
                        <?php if (!$gb_all_checks): ?><strong style="color:#b45309;">The badge is hidden for now.</strong><?php endif; ?>
                    </p>
                    <?php foreach ([
                        'id'   => ['_gb_check_id', 'Identity verified', 'Government-issued photo ID checked against the person'],
                        'dbs'  => ['_gb_check_dbs', 'Basic DBS certificate verified', 'Basic DBS certificate checked; status reviewed from time to time'],
                        'refs' => ['_gb_check_refs', '2 references verified', 'You have contacted both referees and have their replies on file'],
                    ] as $gb_ck => $gb_cfg): list($gb_meta, $gb_lbl, $gb_note) = $gb_cfg; ?>
                        <label class="gb-cp-check<?php echo ($gb_ck === 'refs' && $gb_refs_confirm) ? ' is-flagged' : ''; ?>">
                            <input type="hidden" name="<?php echo esc_attr($gb_meta); ?>" value="0">
                            <input type="checkbox" name="<?php echo esc_attr($gb_meta); ?>" value="1" <?php checked($gb_checks[$gb_ck]); ?>>
                            <span>
                                <strong><?php echo esc_html($gb_lbl); ?></strong>
                                <small><?php echo esc_html($gb_note); ?></small>
                                <?php if ($gb_ck === 'refs' && $gb_refs_confirm): ?><em>Ticked automatically before 2 December. Please confirm.</em><?php endif; ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <p class="gb-cp-hint" style="margin:12px 0 0;">Referee details being filled in does not mean they have been checked.</p>
                </div>
            </div>

            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Documents</div></div></div>
                <div class="gb-os-body">
                    <?php if ($post->post_status === 'publish'): ?>
                        <p class="gb-cp-hint" style="margin:0;">This cleaner is live, so the ID and DBS files they uploaded have been deleted, as they should be. The audit trail below records what was checked and when.</p>
                    <?php else: ?>
                        <?php
                        // Proof of address is no longer asked for; it is only listed
                        // when an earlier applicant already uploaded one.
                        $gb_doc_rows = ['doc_id' => 'Photo ID', 'doc_dbs' => 'Basic DBS certificate'];
                        if (!empty($verification_docs['doc_address'])) {
                            $gb_doc_rows['doc_address'] = 'Proof of address (no longer needed)';
                        }
                        foreach ($gb_doc_rows as $doc_key => $doc_label):
                            $doc      = isset($verification_docs[$doc_key]) && is_array($verification_docs[$doc_key]) ? $verification_docs[$doc_key] : [];
                            $doc_url  = function_exists('gb_get_cleaner_verification_document_url') ? gb_get_cleaner_verification_document_url($pid, $doc_key) : '';
                            $uploaded = !empty($doc['uploaded_at']) ? date_i18n('j M Y, H:i', strtotime((string) $doc['uploaded_at'])) : '';
                            $on_file  = !empty($doc['status']) && $doc['status'] === 'available';
                            ?>
                            <div class="gb-cp-row">
                                <div>
                                    <strong><?php echo esc_html($doc_label); ?></strong>
                                    <small><?php echo $on_file ? 'Uploaded ' . esc_html($uploaded) : 'Not uploaded yet'; ?></small>
                                </div>
                                <?php if ($doc_url !== '' && $on_file): ?>
                                    <a href="<?php echo esc_url($doc_url); ?>" target="_blank" rel="noopener" class="gb-btn-small-os">View</a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <p class="gb-cp-hint" style="margin:10px 0 0;">Kept in private storage and deleted automatically when the cleaner goes live.</p>
                    <?php endif; ?>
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
            ];
        }
        ?>
        <div class="gb-os-card" id="gb-cp-references">
            <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">References to contact</div></div></div>
            <div class="gb-os-body">
                <p class="gb-cp-hint" style="margin:0 0 12px;">Referees must be contactable and must not be relatives. Contact both before ticking "2 references verified".</p>
                <div class="gb-cp-grid">
                    <?php foreach ($gb_refs as $rn => $r): ?>
                        <div class="gb-cp-ref">
                            <span class="gb-cp-ref-n">Reference <?php echo esc_html($rn); ?></span>
                            <?php if ($r['name'] || $r['addr'] || $r['email']): ?>
                                <strong><?php echo esc_html($r['name'] ?: 'Name not given'); ?></strong>
                                <?php if ($r['email']): ?><a href="<?php echo esc_url('mailto:' . $r['email']); ?>"><?php echo esc_html($r['email']); ?></a><?php endif; ?>
                                <?php if ($r['addr']): ?><span><?php echo esc_html($r['addr']); ?></span><?php endif; ?>
                                <span>Knows them as: <?php echo $r['rel'] !== '' ? '<strong>' . esc_html($r['rel']) . '</strong>' : 'not given'; ?></span>
                                <?php if ($r['notrel'] === '1'): ?>
                                    <span class="gb-cp-ok">Cleaner confirmed they are not a relative</span>
                                <?php elseif ($r['notrel'] === '0'): ?>
                                    <span class="gb-cp-bad">Not confirmed as a non-relative</span>
                                <?php else: ?>
                                    <span class="gb-cp-warn">Given before we asked about relatives: check when you contact them</span>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="gb-cp-bad">Not provided yet</span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php $gb_audit = ($pid && class_exists('GB_Verification_Log')) ? GB_Verification_Log::get($pid) : []; ?>
        <details class="gb-os-card gb-cp-audit">
            <summary>
                <span class="gb-os-title">Audit trail</span>
                <span class="gb-cp-hint"><?php echo $gb_audit ? count($gb_audit) . ' entries: what was checked, by whom and when' : 'Nothing recorded yet'; ?></span>
            </summary>
            <div class="gb-os-body">
                <p class="gb-cp-hint" style="margin:0 0 12px;">
                    Evidence of the checks, kept after the documents are deleted. Each document is fingerprinted, so a certificate shown again can be matched to the one seen. No identity data is stored.
                    Kept for <?php echo esc_html(function_exists('gb_get_audit_retention_years') ? gb_get_audit_retention_years() : 6); ?> years after a profile is taken down (Settings, Data retention).
                    <?php if ($gb_audit): ?>
                        <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['gb_action' => 'export_verification_log', 'cleaner' => $pid], home_url('/')), 'gb_export_verification_log_' . $pid)); ?>">Download as a spreadsheet (CSV)</a>
                    <?php endif; ?>
                </p>
                <?php if ($gb_audit): ?>
                    <div class="gb-table-scroll">
                        <table class="gb-booking-table">
                            <thead><tr><th>When</th><th>What</th><th>Details</th><th>By</th></tr></thead>
                            <tbody>
                            <?php foreach (array_reverse($gb_audit) as $gb_row): ?>
                                <tr>
                                    <td style="white-space:nowrap; font-size:12px;"><?php echo esc_html(date_i18n('j M Y, H:i', strtotime($gb_row['at']))); ?></td>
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
                <?php endif; ?>
            </div>
        </details>
    </section>

    <!-- PROFILE -->
    <section class="gb-cp-panel" id="gb-cp-profile" role="tabpanel" aria-labelledby="gb-cp-tab-profile" data-gb-panel="profile" hidden>
        <p class="gb-cp-hint" style="margin:0 0 14px;">What customers see on this cleaner's public profile. Cleaners can also change these from their own dashboard.</p>
        <div class="gb-cp-grid">
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">About</div></div></div>
                <div class="gb-os-body">
                    <label class="gb-os-label" for="gb-cp-name">Display name</label>
                    <input type="text" id="gb-cp-name" name="post_title" class="gb-os-input" value="<?php echo esc_attr($post->post_title); ?>">
                    <?php if (!$image_url && $pid): ?>
                        <p class="gb-cp-hint" style="color:#92400e;">No profile photo yet. Their listing shows a placeholder until they add one from their dashboard.</p>
                    <?php endif; ?>
                    <label class="gb-os-label" for="gb-cp-about" style="margin-top:14px;">Experience and about</label>
                    <textarea id="gb-cp-about" name="post_content" class="gb-os-input" rows="9"><?php echo esc_textarea($post->post_content); ?></textarea>
                </div>
            </div>

            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Service details</div></div></div>
                <div class="gb-os-body">
                    <div class="gb-cp-pair">
                        <div>
                            <label class="gb-os-label" for="gb-cp-rate">Hourly rate (&pound;)</label>
                            <input type="number" id="gb-cp-rate" name="hourly_rate" class="gb-os-input" value="<?php echo esc_attr($rate); ?>" step="0.5" min="0">
                        </div>
                        <div>
                            <label class="gb-os-label" for="gb-cp-avail">Availability</label>
                            <select id="gb-cp-avail" name="_gb_availability" class="gb-os-input">
                                <option value="Available" <?php selected($avail, 'Available'); ?>>Available</option>
                                <option value="Booked" <?php selected($avail, 'Booked'); ?>>Fully booked</option>
                            </select>
                        </div>
                    </div>
                    <label class="gb-os-label" for="gb-cp-loc" style="margin-top:14px;">Location</label>
                    <input type="text" id="gb-cp-loc" name="_gb_location" class="gb-os-input" value="<?php echo esc_attr($loc); ?>">
                    <label class="gb-os-label" for="gb-cp-exp" style="margin-top:14px;">Experience</label>
                    <input type="text" id="gb-cp-exp" name="_gb_experience" class="gb-os-input" value="<?php echo esc_attr($exp); ?>">
                    <?php
                    // Rating and track record are counted from real reviews and
                    // bookings, so there is nothing to type in.
                    $gb_real_rating   = function_exists('gb_get_cleaner_rating') ? gb_get_cleaner_rating($pid) : ['average' => 0.0, 'rated' => 0];
                    $gb_cleaner_stats = function_exists('gb_get_cleaner_stats') ? gb_get_cleaner_stats($pid) : ['completed' => 0, 'repeat' => 0];
                    ?>
                    <dl class="gb-cp-dl" style="margin-top:16px;">
                        <dt>Rating</dt>
                        <dd><?php echo (int) $gb_real_rating['rated'] > 0 ? esc_html(number_format((float) $gb_real_rating['average'], 1)) . ' from ' . (int) $gb_real_rating['rated'] . ' reviews' : 'No reviews yet'; ?></dd>
                        <dt>Track record</dt>
                        <dd><?php echo (int) $gb_cleaner_stats['completed']; ?> cleans, <?php echo (int) $gb_cleaner_stats['repeat']; ?> repeat customers</dd>
                    </dl>
                    <p class="gb-cp-hint">Counted automatically, so they cannot be edited.</p>
                </div>
            </div>
        </div>

        <?php if (function_exists('gb_render_availability_editor')): ?>
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Usual working hours</div></div></div>
                <div class="gb-os-body gb-avail-editor"><?php gb_render_availability_editor($pid); ?></div>
            </div>
        <?php endif; ?>
    </section>

    <!-- BILLING -->
    <section class="gb-cp-panel" id="gb-cp-billing" role="tabpanel" aria-labelledby="gb-cp-tab-billing" data-gb-panel="billing" hidden>
        <div class="gb-cp-grid">
            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Listing subscription</div></div></div>
                <div class="gb-os-body">
                    <label class="gb-os-label" for="gb-cp-sub">Account type</label>
                    <select id="gb-cp-sub" name="_gb_subscription_status" class="gb-os-input">
                        <option value="trial" <?php selected($sub_st, 'trial'); ?>>Free trial</option>
                        <option value="active" <?php selected($sub_st, 'active'); ?>>Paying member</option>
                        <?php // Stripe can set this; without the option a cancelled cleaner would revert to Free trial on save. ?>
                        <option value="cancelled" <?php selected($sub_st, 'cancelled'); ?>>Cancelled</option>
                    </select>
                    <label class="gb-os-label" for="gb-cp-renew" style="margin-top:14px;">Next renewal</label>
                    <input type="date" id="gb-cp-renew" name="_gb_sub_renewal" class="gb-os-input" value="<?php echo esc_attr(get_post_meta($pid, '_gb_sub_renewal', true)); ?>">
                </div>
            </div>

            <div class="gb-os-card">
                <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Payouts (Stripe)</div></div></div>
                <div class="gb-os-body">
                    <dl class="gb-cp-dl">
                        <dt>Status</dt><dd><strong><?php echo esc_html($connect_status_label); ?></strong> (<?php echo $stripe_mode === 'live' ? 'live' : 'test'; ?> mode)</dd>
                        <dt>Can take payments</dt><dd><?php echo $stripe_charges_enabled ? 'Yes' : 'No'; ?></dd>
                        <dt>Can be paid out</dt><dd><?php echo $stripe_payouts_enabled ? 'Yes' : 'No'; ?></dd>
                        <dt>Details sent to Stripe</dt><dd><?php echo $stripe_details_submitted ? 'Yes' : 'Not yet'; ?><?php echo $stripe_requirements_due_count ? ', ' . (int) $stripe_requirements_due_count . ' still needed' : ''; ?></dd>
                        <?php if ($stripe_account_id): ?><dt>Stripe account</dt><dd><code><?php echo esc_html($stripe_account_id); ?></code></dd><?php endif; ?>
                        <?php if ($stripe_last_sync): ?><dt>Last checked</dt><dd><?php echo esc_html(date_i18n('j M Y, H:i', strtotime($stripe_last_sync))); ?></dd><?php endif; ?>
                    </dl>
                    <?php if (!empty($stripe_last_error)): ?><p class="gb-cp-hint" style="color:#b91c1c;"><?php echo esc_html($stripe_last_error); ?></p><?php endif; ?>

                    <label class="gb-os-label" for="gb-cp-payout" style="margin-top:14px;">How often they are paid</label>
                    <select id="gb-cp-payout" name="_gb_stripe_payout_interval" class="gb-os-input">
                        <option value="daily" <?php selected($payout_interval, 'daily'); ?>>Daily</option>
                        <option value="weekly" <?php selected($payout_interval, 'weekly'); ?>>Weekly</option>
                        <option value="monthly" <?php selected($payout_interval, 'monthly'); ?>>Monthly</option>
                        <option value="manual" <?php selected($payout_interval, 'manual'); ?>>Manual</option>
                    </select>

                    <div class="gb-cp-actions">
                        <a href="<?php echo esc_url($connect_onboard_url); ?>" class="gb-btn-small-os"><?php echo $stripe_account_id ? 'Continue Stripe setup' : 'Start Stripe setup'; ?></a>
                        <?php if ($stripe_account_id): ?>
                            <a href="<?php echo esc_url($connect_login_url); ?>" class="gb-btn-small-os">Open their Stripe dashboard</a>
                            <a href="<?php echo esc_url($connect_sync_url); ?>" class="gb-btn-small-os">Check status with Stripe</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <?php
        // Stripe's view of the listing in the current mode, trial history, and
        // any sign that this is the same person as another cleaner account.
        if ($pid && function_exists('gb_identity_render_manager_panel')) {
            gb_identity_render_manager_panel($pid);
        }
        ?>
    </section>
</form>

<script>
(function () {
    var form = document.getElementById('gb-cleaner-form');
    if (!form) { return; }
    var tabs = form.querySelectorAll('.gb-cp-tabs [data-gb-tab]');
    var panels = form.querySelectorAll('[data-gb-panel]');
    var key = 'gb-cp-tab-' + form.getAttribute('data-cleaner');
    var names = ['overview', 'verification', 'profile', 'billing'];

    function show(name, focus) {
        if (names.indexOf(name) < 0) { name = 'overview'; }
        tabs.forEach(function (t) {
            var on = t.getAttribute('data-gb-tab') === name;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            if (on && focus) { t.focus(); }
        });
        panels.forEach(function (p) { p.hidden = p.getAttribute('data-gb-panel') !== name; });
        try { sessionStorage.setItem(key, name); } catch (e) {}
        if (history.replaceState) { history.replaceState(null, '', '#' + name); }
    }

    form.addEventListener('click', function (e) {
        var b = e.target.closest('[data-gb-tab]');
        if (!b) { return; }
        e.preventDefault();
        show(b.getAttribute('data-gb-tab'));
        if (!b.closest('.gb-cp-tabs')) {
            var nav = form.querySelector('.gb-cp-tabs');
            if (nav) { nav.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        }
    });

    // Arrow keys move between tabs, as screen reader users expect.
    form.querySelector('.gb-cp-tabs').addEventListener('keydown', function (e) {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') { return; }
        var cur = names.indexOf(location.hash.slice(1));
        var next = (cur + (e.key === 'ArrowRight' ? 1 : -1) + names.length) % names.length;
        show(names[next], true);
    });

    // Open where they were: the address, or the tab they saved from.
    var start = location.hash.slice(1);
    if (!start) { try { start = sessionStorage.getItem(key) || ''; } catch (e) {} }
    show(start || 'overview');

    // Say so when something has been changed and not saved yet.
    var dirty = form.querySelector('.gb-cp-dirty');
    var changed = false;
    form.addEventListener('input', function () { changed = true; if (dirty) { dirty.hidden = false; } });
    form.addEventListener('change', function () { changed = true; if (dirty) { dirty.hidden = false; } });
    form.addEventListener('submit', function () { changed = false; });
    window.addEventListener('beforeunload', function (e) { if (changed) { e.preventDefault(); e.returnValue = ''; } });
})();
</script>
