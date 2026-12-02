<?php
/* Template Name: Cleaner Verification */

if ( ! is_user_logged_in() ) {
    wp_redirect(home_url('/login'));
    exit;
}

$gb_preview = gb_cleaner_preview_context();
$gb_page_user = $gb_preview ? $gb_preview['user'] : wp_get_current_user();
$cleaner_post = get_posts([
    'post_type' => 'gb_cleaner', 'p' => $gb_preview ? $gb_preview['id'] : 0,
    'author' => $gb_page_user->ID,
    'posts_per_page' => 1,
    'post_status' => ['publish', 'pending', 'draft'],
]);

if (empty($cleaner_post)) {
    get_header();
gb_cleaner_preview_toolbar($gb_preview);
    get_template_part('template-parts/cleaner-no-profile');
    get_footer();
    return;
}
$cleaner_id = $cleaner_post[0]->ID;
$status = $cleaner_post[0]->post_status;

$msg = '';

// Helper: is a verification document already stored?
$gb_doc_present = function($field) use ($cleaner_id) {
    if (class_exists('GB_Uploads') && method_exists('GB_Uploads', 'get_cleaner_verification_document')) {
        $doc = GB_Uploads::get_cleaner_verification_document($cleaner_id, $field);
        return !empty($doc);
    }
    return (bool) get_post_meta($cleaner_id, '_gb_' . $field, true);
};

// --- HANDLE SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gb_upload_docs']) && (empty($_POST['verify_nonce']) || !wp_verify_nonce($_POST['verify_nonce'], 'gb_verify_action'))) {
    gb_onboarding_record($gb_page_user->ID, 'security_error');
    $msg = '<div class="gb-membership-notice gb-membership-notice-error" role="alert">Security check failed. Refresh the page and try again.</div>';
}
$gb_declined = function_exists('gb_cleaner_is_declined') && gb_cleaner_is_declined($cleaner_id);

/*
 * DBS renewal for a cleaner who is already live and verified: just the new
 * certificate and its date. The team is told and checks it in Manager OS.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gb_dbs_renewal']) && !empty($_POST['verify_nonce']) && wp_verify_nonce($_POST['verify_nonce'], 'gb_verify_action')
    && !$gb_declined && $status === 'publish' && class_exists('GB_Uploads')) {
    $gb_new_date = isset($_POST['dbs_issue_date']) ? sanitize_text_field(wp_unslash($_POST['dbs_issue_date'])) : '';
    $gb_date_problem = function_exists('gb_dbs_date_problem') ? gb_dbs_date_problem($gb_new_date) : '';
    $gb_renew_rate = gb_rate_limit_check('dbs_renewal_upload', 5, DAY_IN_SECONDS, (string) $cleaner_id);
    if ($gb_renew_rate['blocked']) {
        $msg = '<div class="gb-membership-notice gb-membership-notice-error" role="alert">' . esc_html(gb_get_rate_limit_message($gb_renew_rate)) . '</div>';
    } elseif (empty($_FILES['doc_dbs']['name'])) {
        $msg = '<div class="gb-membership-notice gb-membership-notice-error" role="alert">Please choose your new DBS certificate to upload.</div>';
    } elseif ($gb_date_problem !== '') {
        $msg = '<div class="gb-membership-notice gb-membership-notice-error" role="alert">We need ' . esc_html($gb_date_problem) . '.</div>';
    } else {
        gb_record_rate_limit_hit('dbs_renewal_upload', DAY_IN_SECONDS, (string) $cleaner_id);
        $gb_up = GB_Uploads::store_cleaner_verification_document($cleaner_id, 'doc_dbs', $_FILES['doc_dbs']);
        if (is_wp_error($gb_up)) {
            $msg = '<div class="gb-membership-notice gb-membership-notice-error" role="alert">' . esc_html($gb_up->get_error_message()) . '</div>';
        } else {
            update_post_meta($cleaner_id, '_gb_dbs_renewal_pending', $gb_new_date);
            if (function_exists('gb_vetting_send')) {
                gb_vetting_send(gb_vetting_team_email(), 'New DBS certificate to check: ' . get_the_title($cleaner_id), [
                    get_the_title($cleaner_id) . ' has uploaded a renewed DBS certificate, issued ' . date_i18n('j F Y', strtotime($gb_new_date)) . '.',
                    '',
                    'Check it, update the DBS number and issue date, and save:',
                    gb_vetting_manager_url($cleaner_id, 'verification'),
                ]);
            }
            $msg = '<div class="gb-membership-notice gb-membership-notice-ok" role="status">Thank you. Your new DBS certificate is with our team to check.</div>';
        }
    }
}

if (!$gb_declined && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gb_upload_docs']) && !empty($_POST['verify_nonce']) && wp_verify_nonce($_POST['verify_nonce'], 'gb_verify_action')) {
    $gb_save_progress = isset($_POST['gb_save_progress']);
    $gb_upload_failed = false;
    $rate_state = gb_rate_limit_check('cleaner_verification_upload', 5, HOUR_IN_SECONDS, (string) $cleaner_id);
    if ($rate_state['blocked']) {
        gb_onboarding_record($gb_page_user->ID, 'rate_limited');
        $msg .= '<div class="gb-membership-notice gb-membership-notice-error" role="alert">' . esc_html(gb_get_rate_limit_message($rate_state)) . '</div>';
    } else {
        gb_record_rate_limit_hit('cleaner_verification_upload', HOUR_IN_SECONDS, (string) $cleaner_id);

        // 1. Save text fields (persist progress even if submission is incomplete).
        $text_fields = [
            '_gb_cleaner_phone' => 'cleaner_phone',
            '_gb_ref1_name'     => 'ref1_name',
            '_gb_ref1_address'  => 'ref1_address',
            '_gb_ref1_email'    => 'ref1_email',
            '_gb_ref1_relationship' => 'ref1_relationship',
            '_gb_ref2_name'     => 'ref2_name',
            '_gb_ref2_address'  => 'ref2_address',
            '_gb_ref2_email'    => 'ref2_email',
            '_gb_ref2_relationship' => 'ref2_relationship',
            '_gb_ref1_phone'    => 'ref1_phone',
            '_gb_ref2_phone'    => 'ref2_phone',
        ];
        $gb_ref_before = [];
        foreach (['1', '2'] as $n) {
            $gb_ref_before[$n] = strtolower(trim(get_post_meta($cleaner_id, "_gb_ref{$n}_name", true) . '|' . get_post_meta($cleaner_id, "_gb_ref{$n}_email", true) . '|' . preg_replace('/\D/', '', get_post_meta($cleaner_id, "_gb_ref{$n}_phone", true))));
        }
        foreach ($text_fields as $meta_key => $post_key) {
            $val = isset($_POST[$post_key]) ? sanitize_text_field(wp_unslash($_POST[$post_key])) : '';
            update_post_meta($cleaner_id, $meta_key, $val);
        }
        foreach (['1', '2'] as $n) {
            $gb_after = strtolower(trim(get_post_meta($cleaner_id, "_gb_ref{$n}_name", true) . '|' . get_post_meta($cleaner_id, "_gb_ref{$n}_email", true) . '|' . preg_replace('/\D/', '', get_post_meta($cleaner_id, "_gb_ref{$n}_phone", true))));
            if ($gb_after !== $gb_ref_before[$n] && function_exists('gb_reference_details_changed')) {
                gb_reference_details_changed($cleaner_id, $n);
            }
        }

        /*
         * The client asks for two character references who are not relatives.
         * Each one carries its own explicit confirmation, saved as '1' or '0'
         * rather than deleted when unticked, so the manager can tell "said no"
         * apart from "submitted before we asked" (no value at all).
         */
        foreach (['1', '2'] as $n) {
            update_post_meta($cleaner_id, "_gb_ref{$n}_not_relative", !empty($_POST["ref{$n}_not_relative"]) ? '1' : '0');
        }

        // The DBS issue date (checked against the maximum age on submission)
        // and the two confirmations the photo ID is checked against.
        $gb_dbs_date = isset($_POST['dbs_issue_date']) ? sanitize_text_field(wp_unslash($_POST['dbs_issue_date'])) : '';
        // Once the team has recorded the certificate (its number is filled
        // in), their date is the one that counts and is not overwritten.
        if (trim((string) get_post_meta($cleaner_id, '_gb_dbs_cert_number', true)) === '') {
            update_post_meta($cleaner_id, '_gb_dbs_issue_date', preg_match('/^\d{4}-\d{2}-\d{2}$/', $gb_dbs_date) ? $gb_dbs_date : '');
        }
        foreach (['confirm_age' => '_gb_confirm_age', 'confirm_rtw' => '_gb_confirm_rtw'] as $gb_field => $gb_key) {
            if (!empty($_POST[$gb_field])) {
                if (get_post_meta($cleaner_id, $gb_key, true) === '') { update_post_meta($cleaner_id, $gb_key, current_time('mysql')); }
            } else {
                delete_post_meta($cleaner_id, $gb_key);
            }
        }

        // 2. Process document uploads. Photo ID and DBS only: proof of address
        // is no longer asked for.
        if (class_exists('GB_Uploads') && method_exists('GB_Uploads', 'store_cleaner_verification_document')) {
            foreach (['doc_id', 'doc_dbs'] as $field) {
                if (!empty($_FILES[$field]['name'])) {
                    $upload_result = GB_Uploads::store_cleaner_verification_document($cleaner_id, $field, $_FILES[$field]);
                    if (is_wp_error($upload_result)) {
                        $gb_upload_failed = true;
                        gb_onboarding_record($gb_page_user->ID, 'upload_error', sanitize_key($upload_result->get_error_code()));
                        $msg .= '<div class="gb-membership-notice gb-membership-notice-error" role="alert">Error uploading document: ' . esc_html($upload_result->get_error_message()) . '</div>';
                    }
                }
            }
        } else {
            $gb_upload_failed = true;
            gb_onboarding_record($gb_page_user->ID, 'upload_error', 'upload_service_unavailable');
            $msg .= '<div class="gb-membership-notice gb-membership-notice-error" role="alert">Secure upload handling is unavailable right now. Please contact support.</div>';
        }

        // 3. Capture Terms of Association e-signature.
        $agree      = !empty($_POST['toa_agree']);
        $sign_name  = isset($_POST['toa_name'])  ? sanitize_text_field(wp_unslash($_POST['toa_name']))  : '';
        $sign_title = isset($_POST['toa_title']) ? sanitize_text_field(wp_unslash($_POST['toa_title'])) : '';
        if ($agree && $sign_name && $sign_title) {
            update_post_meta($cleaner_id, '_gb_toa_signed', '1');
            update_post_meta($cleaner_id, '_gb_toa_signed_name', $sign_name);
            update_post_meta($cleaner_id, '_gb_toa_signed_title', $sign_title);
            update_post_meta($cleaner_id, '_gb_toa_signed_date', current_time('mysql'));
            update_post_meta($cleaner_id, '_gb_toa_signed_version', gb_get_terms_of_association_version());
            update_post_meta($cleaner_id, '_gb_toa_signed_ip', isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '');
            update_post_meta($cleaner_id, '_gb_toa_signed_text', wp_kses_post(gb_get_terms_of_association()));
        }

        // 4. Hard-block completeness check (docs + phone + references + signature).
        // 'submission' also requires the relationship answer and the
        // not-a-relative confirmation for each referee.
        $missing = function_exists('gb_cleaner_verification_missing')
            ? gb_cleaner_verification_missing($cleaner_id, 'submission')
            : [];

        if ($gb_save_progress) {
            gb_onboarding_record($gb_page_user->ID, 'progress_saved', implode(', ', $missing));
            $msg .= '<div class="gb-membership-notice gb-membership-notice-ok" role="status">Your progress is saved. You can return to finish later. Submit for verification when you are ready.</div>';
        } elseif (empty($missing) && !$gb_upload_failed) {
            gb_onboarding_record($gb_page_user->ID, 'submission');
            $gb_first_submission = get_post_status($cleaner_id) !== 'pending';
            wp_update_post(['ID' => $cleaner_id, 'post_status' => 'pending']);
            gb_sync_cleaner_verification_state($cleaner_id, 'pending');
            $status = 'pending';
            if ($gb_first_submission && function_exists('gb_on_application_submitted')) { gb_on_application_submitted($cleaner_id); }
            $msg = '<div class="gb-membership-notice gb-membership-notice-ok" role="status">Everything received. Your application is now with our team.</div>';
        } else {
            gb_onboarding_record($gb_page_user->ID, 'incomplete', implode(', ', $missing));
            $msg .= '<div class="gb-membership-notice gb-membership-notice-error" role="alert"><strong>Your progress is saved, but you cannot be verified yet.</strong><br>Still required: ' . esc_html(implode(', ', $missing)) . '</div>';
        }
    }
}

// Prefill values
$v_phone       = get_post_meta($cleaner_id, '_gb_cleaner_phone', true);
$v_ref1_name   = get_post_meta($cleaner_id, '_gb_ref1_name', true);
$v_ref1_addr   = get_post_meta($cleaner_id, '_gb_ref1_address', true);
$v_ref1_email  = get_post_meta($cleaner_id, '_gb_ref1_email', true);
$v_ref1_rel    = get_post_meta($cleaner_id, '_gb_ref1_relationship', true);
$v_ref1_notrel = get_post_meta($cleaner_id, '_gb_ref1_not_relative', true) === '1';
$v_ref2_name   = get_post_meta($cleaner_id, '_gb_ref2_name', true);
$v_ref2_addr   = get_post_meta($cleaner_id, '_gb_ref2_address', true);
$v_ref2_email  = get_post_meta($cleaner_id, '_gb_ref2_email', true);
$v_ref2_rel    = get_post_meta($cleaner_id, '_gb_ref2_relationship', true);
$v_ref2_notrel = get_post_meta($cleaner_id, '_gb_ref2_not_relative', true) === '1';
$v_ref1_phone  = get_post_meta($cleaner_id, '_gb_ref1_phone', true);
$v_ref2_phone  = get_post_meta($cleaner_id, '_gb_ref2_phone', true);
$v_dbs_date    = get_post_meta($cleaner_id, '_gb_dbs_issue_date', true);
$v_conf_age    = get_post_meta($cleaner_id, '_gb_confirm_age', true) !== '';
$v_conf_rtw    = get_post_meta($cleaner_id, '_gb_confirm_rtw', true) !== '';

/*
 * A profile photo is not a verification requirement, but listings without
 * one look noticeably worse next to those with one, and the client wants
 * cleaners nudged to add it. The listings and the public profile both use
 * the gb_cleaner post's featured image, so that is what is checked here.
 */
$gb_has_photo = has_post_thumbnail($cleaner_id);

$toa_signed      = get_post_meta($cleaner_id, '_gb_toa_signed', true) === '1';
$toa_signed_name = get_post_meta($cleaner_id, '_gb_toa_signed_name', true) ?: $cleaner_post[0]->post_title;
$toa_signed_title= get_post_meta($cleaner_id, '_gb_toa_signed_title', true) ?: 'Cleaner';
$toa_signed_date = get_post_meta($cleaner_id, '_gb_toa_signed_date', true);
$toa_text        = function_exists('gb_get_terms_of_association') ? gb_get_terms_of_association() : '';

get_header();
gb_cleaner_preview_toolbar($gb_preview);
?>

<div class="gb-page-wrapper gb-subpage">
    <?php gb_cleaner_page_hero('Get verified', 'Everything we need before your profile can go live. Save as you go and finish later.', $gb_preview); ?>

    <div class="gb-container gb-subpage-body">
        <?php echo $msg; ?>

        <?php
        /*
         * "Verified" here has to mean the same thing it means to a customer:
         * from the checks, not from the post status alone.
         */
        $gb_fully  = function_exists('gb_cleaner_is_fully_verified') && gb_cleaner_is_fully_verified($cleaner_id);
        $gb_checks = function_exists('gb_get_cleaner_checks') ? gb_get_cleaner_checks($cleaner_id) : array();
        $gb_pending_checks = array();
        foreach (array('id' => 'Photo ID', 'dbs' => 'Basic DBS certificate', 'refs' => 'Two references') as $gb_k => $gb_lbl) {
            if (isset($gb_checks[$gb_k]) && ! $gb_checks[$gb_k]) {
                $gb_pending_checks[] = $gb_lbl;
            }
        }
        $gb_verified_on = function_exists('gb_get_cleaner_verified_date') ? gb_get_cleaner_verified_date($cleaner_id) : '';
        $gb_dash = gb_cleaner_preview_link(home_url('/cleaner-dashboard/'), $gb_preview);
        ?>

        <?php if ($gb_declined): ?>
            <div class="gb-card">
                <div class="gb-card-head"><h2 class="gb-card-title">Your application was not accepted</h2><span class="gb-badge gb-badge-danger">Declined</span></div>
                <?php $gb_reason = (string) get_post_meta($cleaner_id, '_gb_decline_reason', true); ?>
                <?php if ($gb_reason !== ''): ?><p style="margin:0 0 12px;"><?php echo nl2br(esc_html($gb_reason)); ?></p><?php endif; ?>
                <p class="gb-hint" style="margin:0;">Your ID and DBS certificate have been deleted. If you have any questions, <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/contact-support/'), $gb_preview)); ?>">contact the team</a>.</p>
            </div>
        <?php elseif ($status === 'publish' && $gb_fully): ?>
            <div class="gb-card">
                <div class="gb-card-head"><h2 class="gb-card-title">You are verified</h2><span class="gb-badge gb-badge-success">Verified</span></div>
                <p class="gb-hint">All your checks are complete<?php echo $gb_verified_on !== '' ? ' (' . esc_html($gb_verified_on) . ')' : ''; ?>. Your dashboard shows anything else to set up, such as payouts.</p>
                <a href="<?php echo esc_url($gb_dash); ?>" class="gb-btn gb-btn-primary">Go to my dashboard</a>
            </div>
            <?php $gb_due = function_exists('gb_dbs_renewal_due') ? gb_dbs_renewal_due($cleaner_id) : 0; ?>
            <?php if ($gb_due && $gb_due - 45 * DAY_IN_SECONDS <= current_time('timestamp')): ?>
                <form class="gb-card" method="post" enctype="multipart/form-data" id="gb-dbs-renewal">
                    <fieldset <?php disabled((bool)$gb_preview); ?>>
                    <?php wp_nonce_field('gb_verify_action', 'verify_nonce'); ?>
                    <input type="hidden" name="gb_dbs_renewal" value="1">
                    <div class="gb-card-head"><h2 class="gb-card-title">Renew your DBS certificate</h2><span class="gb-badge gb-badge-warning">Due <?php echo esc_html(date_i18n('j M Y', $gb_due)); ?></span></div>
                    <?php if (get_post_meta($cleaner_id, '_gb_dbs_renewal_pending', true)): ?>
                        <p class="gb-hint" style="margin:0;">Thank you, your new certificate is with our team to check.</p>
                    <?php else: ?>
                        <p class="gb-hint">We ask for a new Basic DBS every year. Request one from <a href="https://www.gov.uk/request-copy-criminal-record" target="_blank" rel="noopener">GOV.UK</a>, then upload it here.</p>
                        <div class="gb-grid-2" style="gap:0 20px;">
                            <div class="gb-form-group"><label class="gb-label" for="gb-renew-file">New DBS certificate</label><input id="gb-renew-file" type="file" name="doc_dbs" accept=".jpg,.jpeg,.png,.pdf" required></div>
                            <div class="gb-form-group"><label class="gb-label" for="gb-renew-date">Date of issue</label><input class="gb-input" id="gb-renew-date" type="date" name="dbs_issue_date" max="<?php echo esc_attr(current_time('Y-m-d')); ?>" required></div>
                        </div>
                        <div class="gb-form-actions"><button type="submit" class="gb-btn gb-btn-primary">Send my new DBS</button></div>
                    <?php endif; ?>
                    </fieldset>
                </form>
            <?php endif; ?>
        <?php elseif ($status === 'publish'): ?>
            <div class="gb-card">
                <div class="gb-card-head"><h2 class="gb-card-title">Your profile is live</h2><span class="gb-badge gb-badge-warning">Checks outstanding</span></div>
                <p class="gb-hint">The Green Broom Verified badge shows once our team has confirmed every check<?php echo $gb_pending_checks ? ': ' . esc_html(implode(', ', $gb_pending_checks)) : ''; ?>. If you have already sent these, we just need to check them. Add anything missing below.</p>
            </div>
        <?php elseif ($status === 'pending'): ?>
            <div class="gb-card">
                <div class="gb-card-head"><h2 class="gb-card-title">Your application is with our team</h2><span class="gb-badge gb-badge-warning">In review</span></div>
                <p class="gb-hint" style="margin:0;">We are checking your documents and references, which usually takes a day or two. Need to change something? Update it below and submit again.</p>
            </div>
        <?php endif; ?>


        <?php if (!$gb_declined && ($status !== 'publish' || !$gb_fully)): ?>
            <form method="post" enctype="multipart/form-data" id="gb-verification-form">
                <fieldset <?php disabled((bool)$gb_preview); ?>>
                <?php wp_nonce_field('gb_verify_action', 'verify_nonce'); ?>
                <input type="hidden" name="gb_upload_docs" value="1">
                <?php
                $gb_checklist   = gb_cleaner_saved_checklist($cleaner_id);
                $gb_saved_count = count(array_filter($gb_checklist, function ($item) { return $item['saved']; }));
                $gb_total_items = max(1, count($gb_checklist));
                $gb_saved_map   = array();
                foreach ($gb_checklist as $gb_item) { $gb_saved_map[$gb_item['anchor']] = $gb_item['saved']; }
                $gb_tag = function ($anchor) use ($gb_saved_map) {
                    if (!isset($gb_saved_map[$anchor])) { return ''; }
                    return $gb_saved_map[$anchor]
                        ? '<span class="gb-badge gb-badge-success">Saved</span>'
                        : '<span class="gb-badge gb-badge-warning">To add</span>';
                };
                ?>
                <div class="gb-subpage-layout">
                <div>
                <div class="gb-card" id="gb-contact">
                    <div class="gb-card-head"><h2 class="gb-card-title">Your phone number</h2><?php echo $gb_tag('gb-contact'); ?></div>
                    <label class="gb-label" for="gb-phone">Mobile or landline</label>
                    <input class="gb-input" id="gb-phone" type="tel" name="cleaner_phone" value="<?php echo esc_attr($v_phone); ?>" placeholder="e.g. 07123 456789" autocomplete="tel" required>
                </div>

                <div class="gb-card">
                    <div class="gb-card-head"><h2 class="gb-card-title">Documents</h2></div>
                    <div class="gb-form-group" id="gb-document-id">
                        <div style="display:flex; justify-content:space-between; gap:12px; align-items:center;"><label class="gb-label" for="gb-doc-id">Photo ID</label><?php echo $gb_tag('gb-document-id'); ?></div>
                        <p class="gb-hint">Passport or driving licence. JPG, PNG or PDF, up to 8MB.<?php echo $gb_doc_present('doc_id') ? ' We have this on file; upload again only to replace it.' : ''; ?></p>
                        <input id="gb-doc-id" type="file" name="doc_id" accept=".jpg,.jpeg,.png,.pdf" <?php echo $gb_doc_present('doc_id') ? '' : 'required'; ?>>
                    </div>
                    <div class="gb-form-group" id="gb-document-dbs" style="margin:0; padding-top:20px; border-top:1px solid #f1f5f9;">
                        <div style="display:flex; justify-content:space-between; gap:12px; align-items:center;"><label class="gb-label" for="gb-doc-dbs">Basic DBS certificate</label><?php echo $gb_tag('gb-document-dbs'); ?></div>
                        <p class="gb-hint">JPG, PNG or PDF, up to 8MB.<?php echo $gb_doc_present('doc_dbs') ? ' We have this on file; upload again only to replace it.' : ' Not got one yet? Apply on <a href="https://www.gov.uk/request-copy-criminal-record" target="_blank" rel="noopener">GOV.UK</a>, save the rest of this form, and add it when it arrives.'; ?></p>
                        <input id="gb-doc-dbs" type="file" name="doc_dbs" accept=".jpg,.jpeg,.png,.pdf" <?php echo $gb_doc_present('doc_dbs') ? '' : 'required'; ?>>
                        <div style="margin-top:16px; max-width:260px;">
                            <label class="gb-label" for="gb-dbs-date">Date of issue</label>
                            <input class="gb-input" id="gb-dbs-date" type="date" name="dbs_issue_date" value="<?php echo esc_attr($v_dbs_date); ?>" max="<?php echo esc_attr(current_time('Y-m-d')); ?>" required>
                        </div>
                        <p class="gb-hint" style="margin:8px 0 0;">Printed on the certificate. It needs to be from the last <?php echo (int) (function_exists('gb_dbs_max_age_months') ? gb_dbs_max_age_months() : 12); ?> months.</p>
                    </div>
                </div>

                <?php foreach ([
                    ['1', $v_ref1_name, $v_ref1_addr, $v_ref1_email, $v_ref1_rel, $v_ref1_notrel],
                    ['2', $v_ref2_name, $v_ref2_addr, $v_ref2_email, $v_ref2_rel, $v_ref2_notrel],
                ] as $gb_ref): list($rn, $r_name, $r_addr, $r_email, $r_rel, $r_notrel) = $gb_ref; ?>
                    <div class="gb-card" id="gb-reference-<?php echo esc_attr($rn); ?>">
                        <div class="gb-card-head"><h2 class="gb-card-title">Reference <?php echo esc_html($rn); ?></h2><?php echo $gb_tag('gb-reference-' . $rn); ?></div>
                        <?php if ($rn === '1'): ?>
                            <p class="gb-hint">Two different people who can vouch for you, such as a past employer, a client, a neighbour or a long-standing friend. <strong>Not a relative, and not you.</strong> We contact them, so please check their details.</p>
                        <?php endif; ?>
                        <div class="gb-grid-2" style="gap:0 20px;">
                            <div class="gb-form-group"><label class="gb-label" for="gb-r<?php echo esc_attr($rn); ?>-name">Full name</label><input class="gb-input" id="gb-r<?php echo esc_attr($rn); ?>-name" type="text" name="ref<?php echo esc_attr($rn); ?>_name" value="<?php echo esc_attr($r_name); ?>" required></div>
                            <div class="gb-form-group"><label class="gb-label" for="gb-r<?php echo esc_attr($rn); ?>-email">Email address</label><input class="gb-input" id="gb-r<?php echo esc_attr($rn); ?>-email" type="email" name="ref<?php echo esc_attr($rn); ?>_email" value="<?php echo esc_attr($r_email); ?>" required></div>
                        </div>
                        <div class="gb-form-group"><label class="gb-label" for="gb-r<?php echo esc_attr($rn); ?>-phone">Phone number</label><input class="gb-input" id="gb-r<?php echo esc_attr($rn); ?>-phone" type="tel" name="ref<?php echo esc_attr($rn); ?>_phone" value="<?php echo esc_attr($rn === '1' ? $v_ref1_phone : $v_ref2_phone); ?>" placeholder="e.g. 07123 456789" autocomplete="off" required></div>
                        <div class="gb-form-group"><label class="gb-label" for="gb-r<?php echo esc_attr($rn); ?>-addr">Address</label><input class="gb-input" id="gb-r<?php echo esc_attr($rn); ?>-addr" type="text" name="ref<?php echo esc_attr($rn); ?>_address" value="<?php echo esc_attr($r_addr); ?>" required></div>
                        <div class="gb-form-group"><label class="gb-label" for="gb-r<?php echo esc_attr($rn); ?>-rel">How do you know them?</label><input class="gb-input" id="gb-r<?php echo esc_attr($rn); ?>-rel" type="text" name="ref<?php echo esc_attr($rn); ?>_relationship" value="<?php echo esc_attr($r_rel); ?>" placeholder="e.g. Former employer, 3 years" maxlength="120" required></div>
                        <label class="gb-option" style="margin:0;">
                            <input type="checkbox" name="ref<?php echo esc_attr($rn); ?>_not_relative" value="1" <?php checked($r_notrel); ?> required>
                            <span>I confirm this person is not related to me.</span>
                        </label>
                    </div>
                <?php endforeach; ?>

                <div class="gb-card" id="gb-confirm">
                    <div class="gb-card-head"><h2 class="gb-card-title">About you</h2></div>
                    <label class="gb-option" style="margin:0 0 10px;">
                        <input type="checkbox" name="confirm_age" value="1" <?php checked($v_conf_age); ?> required>
                        <span>I am 18 or over.</span>
                    </label>
                    <label class="gb-option" style="margin:0;">
                        <input type="checkbox" name="confirm_rtw" value="1" <?php checked($v_conf_rtw); ?> required>
                        <span>I have the right to work in the UK.</span>
                    </label>
                    <p class="gb-hint" style="margin:10px 0 0;">We check both against your photo ID.</p>
                </div>

                <div class="gb-card" id="gb-terms">
                    <div class="gb-card-head"><h2 class="gb-card-title">Terms of Association</h2><?php echo $toa_signed ? '<span class="gb-badge gb-badge-success">Signed</span>' : $gb_tag('gb-terms'); ?></div>
                    <?php if ($toa_signed): ?>
                        <p class="gb-hint">Signed by <?php echo esc_html($toa_signed_name); ?> (<?php echo esc_html($toa_signed_title); ?>)<?php echo $toa_signed_date ? ' on ' . esc_html(date_i18n('j M Y', strtotime($toa_signed_date))) : ''; ?>. Sign again only if you need to update it.</p>
                    <?php endif; ?>
                    <div style="max-height:220px; overflow:auto; border:1px solid var(--border-color); border-radius:8px; padding:16px; background:var(--bg-body); font-size:.875rem; line-height:1.6; white-space:pre-wrap; margin-bottom:20px;"><?php echo wp_kses_post($toa_text); ?></div>
                    <div class="gb-grid-2" style="gap:0 20px;">
                        <div class="gb-form-group"><label class="gb-label" for="gb-toa-name">Type your full name</label><input class="gb-input" id="gb-toa-name" type="text" name="toa_name" value="<?php echo esc_attr($toa_signed ? $toa_signed_name : $cleaner_post[0]->post_title); ?>" <?php echo $toa_signed ? '' : 'required'; ?>></div>
                        <div class="gb-form-group"><label class="gb-label" for="gb-toa-title">Your title or role</label><input class="gb-input" id="gb-toa-title" type="text" name="toa_title" value="<?php echo esc_attr($toa_signed ? $toa_signed_title : 'Cleaner'); ?>" placeholder="e.g. Cleaner, Sole Trader" <?php echo $toa_signed ? '' : 'required'; ?>></div>
                    </div>
                    <label class="gb-option" style="margin:0;">
                        <input type="checkbox" name="toa_agree" value="1" <?php echo $toa_signed ? 'checked' : 'required'; ?>>
                        <span>I have read and agree to the Terms of Association above, and typing my name counts as my signature.</span>
                    </label>
                </div>

                </div>
                <aside class="gb-subpage-aside">
                    <div class="gb-card">
                        <div class="gb-card-head">
                            <h2 class="gb-card-title">Your progress</h2>
                            <span style="font-weight:700; font-size:.9rem;"><?php echo (int) $gb_saved_count; ?> of <?php echo (int) $gb_total_items; ?> saved</span>
                        </div>
                        <div style="height:6px; background:#e8f5e9; border-radius:999px; overflow:hidden; margin-bottom:14px;" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $gb_total_items; ?>" aria-valuenow="<?php echo (int) $gb_saved_count; ?>" aria-label="Requirements saved">
                            <div style="height:100%; width:<?php echo (int) round($gb_saved_count / $gb_total_items * 100); ?>%; background:var(--color-primary);"></div>
                        </div>
                        <div class="gb-fact-list" style="margin-bottom:16px;">
                            <?php foreach ($gb_checklist as $gb_item): ?>
                                <a class="gb-fact" href="#<?php echo esc_attr($gb_item['anchor']); ?>" style="color:inherit;">
                                    <span><?php echo esc_html($gb_item['label']); ?></span>
                                    <?php echo $gb_tag($gb_item['anchor']); ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="gb-btn gb-btn-primary gb-btn-block">Submit for verification</button>
                        <button type="submit" name="gb_save_progress" value="1" formnovalidate class="gb-btn gb-btn-secondary gb-btn-block" style="margin-top:10px;">Save and finish later</button>
                        <p data-unsaved hidden role="status" class="gb-hint" style="margin:10px 0 0; color:var(--text-warning);">You have unsaved changes.</p>
                        <p class="gb-hint" style="margin:12px 0 0;">Saved is not the same as approved: we check everything once you submit. Stuck? <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/contact-support/'), $gb_preview)); ?>">Ask the team</a>.</p>
                    </div>
                </aside>
                </div>
                </fieldset>
            </form>
        <?php endif; ?>

        <?php if (!$gb_has_photo && !$gb_declined): ?>
            <div class="gb-membership-notice gb-membership-notice-info" style="margin-top:20px; display:flex; gap:12px; align-items:center; justify-content:space-between; flex-wrap:wrap;">
                <span style="flex:1 1 300px;"><strong>Add a profile photo.</strong> Optional, and separate from your photo ID, but it helps customers recognise you.</span>
                <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/edit-profile/#photo'), $gb_preview)); ?>" class="gb-btn gb-btn-secondary gb-btn-sm">Add your photo</a>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    var marker = document.querySelector('input[name="gb_upload_docs"]');
    if (!marker || <?php echo $gb_preview ? 'true' : 'false'; ?>) return;
    var form = marker.form, timer, dirty = false;
    form.addEventListener('input', function () { dirty = true; form.querySelector('[data-unsaved]').hidden = false; });
    form.addEventListener('change', function () { dirty = true; form.querySelector('[data-unsaved]').hidden = false; });
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (event) {
        if (dirty) { event.preventDefault(); event.returnValue = ''; }
    });
    form.addEventListener('invalid', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            var data = new FormData();
            data.append('action', 'gb_onboarding_validation');
            data.append('nonce', form.querySelector('[name="verify_nonce"]').value);
            form.querySelectorAll(':invalid').forEach(function (input) { if (input.name) data.append('fields[]', input.name); });
            fetch(<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>, {method:'POST', body:data, credentials:'same-origin', keepalive:true}).catch(function () {});
        }, 100);
    }, true);
})();
</script>
<?php get_footer(); ?>
