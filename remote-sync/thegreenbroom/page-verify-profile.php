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
    $msg = '<div class="gb-alert error">Security check failed. Refresh the page and try again.</div>';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gb_upload_docs']) && !empty($_POST['verify_nonce']) && wp_verify_nonce($_POST['verify_nonce'], 'gb_verify_action')) {
    $gb_save_progress = isset($_POST['gb_save_progress']);
    $gb_upload_failed = false;
    $rate_state = gb_rate_limit_check('cleaner_verification_upload', 5, HOUR_IN_SECONDS, (string) $cleaner_id);
    if ($rate_state['blocked']) {
        gb_onboarding_record($gb_page_user->ID, 'rate_limited');
        $msg .= '<div class="gb-alert error">' . esc_html(gb_get_rate_limit_message($rate_state)) . '</div>';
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
        ];
        foreach ($text_fields as $meta_key => $post_key) {
            $val = isset($_POST[$post_key]) ? sanitize_text_field(wp_unslash($_POST[$post_key])) : '';
            update_post_meta($cleaner_id, $meta_key, $val);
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

        // 2. Process document uploads. Photo ID and DBS only: proof of address
        // is no longer asked for.
        if (class_exists('GB_Uploads') && method_exists('GB_Uploads', 'store_cleaner_verification_document')) {
            foreach (['doc_id', 'doc_dbs'] as $field) {
                if (!empty($_FILES[$field]['name'])) {
                    $upload_result = GB_Uploads::store_cleaner_verification_document($cleaner_id, $field, $_FILES[$field]);
                    if (is_wp_error($upload_result)) {
                        $gb_upload_failed = true;
                        gb_onboarding_record($gb_page_user->ID, 'upload_error', sanitize_key($upload_result->get_error_code()));
                        $msg .= '<div class="gb-alert error">Error uploading document: ' . esc_html($upload_result->get_error_message()) . '</div>';
                    }
                }
            }
        } else {
            $gb_upload_failed = true;
            gb_onboarding_record($gb_page_user->ID, 'upload_error', 'upload_service_unavailable');
            $msg .= '<div class="gb-alert error">Secure upload handling is unavailable right now. Please contact support.</div>';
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
            $msg .= '<div class="gb-alert success">Your progress is saved. You can return to finish later. Submit for verification when you are ready.</div>';
        } elseif (empty($missing) && !$gb_upload_failed) {
            gb_onboarding_record($gb_page_user->ID, 'submission');
            wp_update_post(['ID' => $cleaner_id, 'post_status' => 'pending']);
            gb_sync_cleaner_verification_state($cleaner_id, 'pending');
            $status = 'pending';
            $msg = '<div class="gb-alert success">✅ Everything received. Your profile is now under review.</div>';
        } else {
            gb_onboarding_record($gb_page_user->ID, 'incomplete', implode(', ', $missing));
            $msg .= '<div class="gb-alert error"><strong>Your progress is saved, but you cannot be verified yet.</strong><br>Still required: ' . esc_html(implode(', ', $missing)) . '</div>';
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

<style>
    #gb-page-wrapper { width: 100vw; position: relative; left: 50%; margin-left: -50vw; background: #f4f6f8; min-height: 100vh; font-family: sans-serif; }
    #gb-page-wrapper .gb-hero-sm { background: #0f172a; padding: 60px 0 100px; color: white; text-align: center; }
    #gb-page-wrapper .gb-container { max-width: 640px; margin: -50px auto 50px; position: relative; padding: 0 20px; }
    #gb-page-wrapper .gb-card { background: white; padding: 40px; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); }

    #gb-page-wrapper .gb-back-link { display: inline-flex; align-items: center; color: white; text-decoration: none; font-weight: 600; margin-bottom: 20px; opacity: 0.8; }
    #gb-page-wrapper .gb-back-link:hover { opacity: 1; text-decoration: underline; }

    #gb-page-wrapper .gb-alert { padding: 15px; border-radius: 8px; margin-bottom: 20px; font-weight: 600; line-height: 1.5; }
    #gb-page-wrapper .gb-alert.success { background: #dcfce7; color: #166534; }
    #gb-page-wrapper .gb-alert.error { background: #fee2e2; color: #991b1b; }

    #gb-page-wrapper .gb-section-head { font-size: 13px; font-weight: 800; color: #0f172a; text-transform: uppercase; letter-spacing: 0.5px; margin: 30px 0 12px; padding-bottom: 8px; border-bottom: 1px solid #eee; }
    #gb-page-wrapper .gb-upload-box { border: 2px dashed #cbd5e1; padding: 18px; border-radius: 8px; text-align: center; margin-bottom: 16px; transition: 0.2s; background: #f8fafc; }
    #gb-page-wrapper .gb-upload-box.done { border-color: #10b981; background: #f0fdf4; }
    #gb-page-wrapper .gb-upload-label { font-weight: 700; display: block; margin-bottom: 6px; color: #334155; }
    #gb-page-wrapper input[type="file"] { width: 100%; }
    #gb-page-wrapper .gb-field { margin-bottom: 14px; }
    #gb-page-wrapper .gb-field label { display:block; font-size:12px; font-weight:700; color:#475569; margin-bottom:5px; }
    #gb-page-wrapper .gb-field input { width:100%; padding:11px; border:1px solid #cbd5e1; border-radius:8px; font-size:14px; box-sizing:border-box; font-family:inherit; }
    #gb-page-wrapper .gb-ref-card { border:1px solid #e2e8f0; border-radius:10px; padding:18px; margin-bottom:16px; background:#f8fafc; }
    #gb-page-wrapper .gb-req { color:#ef4444; }
    .gb-saved-checklist { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:8px; margin:16px 0; }
    .gb-saved-checklist a { display:flex; justify-content:space-between; gap:8px; border:1px solid #e2e8f0; border-radius:8px; padding:9px 10px; font-size:12px; color:#334155; }
    .gb-saved-checklist a.is-saved { background:#f0fdf4; border-color:#bbf7d0; }
    .gb-saved-checklist a:focus-visible { outline:2px solid #166534; outline-offset:2px; }
    #gb-verification-form [id] { scroll-margin-top:100px; }
    #gb-verification-form progress { width:100%; height:10px; accent-color:#166534; }
    #gb-verification-form [hidden] { display:none !important; }
    @media(max-width:640px) {
        #gb-page-wrapper .gb-card { padding:22px 18px; }
        #gb-page-wrapper .gb-hero-sm { padding-left:20px; padding-right:20px; }
        #gb-page-wrapper .gb-field input { font-size:16px; }
        .gb-saved-checklist { grid-template-columns:minmax(0,1fr); }
    }
</style>

<div id="gb-page-wrapper">
    <div class="gb-hero-sm">
        <div style="max-width:640px; margin:0 auto; text-align:left; padding:0 20px;">
            <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/cleaner-dashboard/'), $gb_preview)); ?>" class="gb-back-link">← Back to Dashboard</a>
        </div>
        <h1>Get Verified</h1>
        <p>All items below are required before you can go live and accept jobs. You can save your progress and finish later.</p>
    </div>

    <div class="gb-container">

        <?php echo $msg; ?>

        <?php if (!$gb_has_photo): ?>
            <div style="display:flex; gap:16px; align-items:center; flex-wrap:wrap; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:12px; padding:18px 20px; margin-bottom:20px;">
                <span class="dashicons dashicons-camera" style="font-size:34px; width:34px; height:34px; color:#10b981; flex:0 0 auto;"></span>
                <div style="flex:1 1 260px;">
                    <strong style="display:block; color:#166534; font-size:15px; margin-bottom:4px;">Add a profile photo</strong>
                    <span style="color:#166534; font-size:13px; line-height:1.55;">
                        A profile photo helps customers recognise you. It is optional and separate from your photo ID.
                        A clear, friendly photo of your face works best.
                    </span>
                </div>
                <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/edit-profile/#photo'), $gb_preview)); ?>" style="background:#10b981; color:white; padding:10px 18px; border-radius:8px; text-decoration:none; font-weight:700; font-size:14px; white-space:nowrap;">Add your photo</a>
            </div>
        <?php endif; ?>

        <div class="gb-card">
            <?php
            /*
             * "Verified" here has to mean the same thing it means to a customer.
             * This page used to declare it from post status alone, so a cleaner
             * whose profile was live but still had a check outstanding was told
             * "You are Verified! No further action is needed" while the public
             * badge was correctly withheld - and no screen told them why.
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
            ?>
            <?php if($status === 'publish' && $gb_fully): ?>
                <div style="text-align:center; padding:40px 0;">
                    <span class="dashicons dashicons-yes-alt" style="font-size:64px; color:#10b981; margin-bottom:20px; display:block; width:auto; height:auto;"></span>
                    <h2 style="margin:0; color:#10b981;">You are Verified!</h2>
                    <p style="color:#64748b;">Your verification checks are complete. Check your dashboard for listing and payout setup.<?php echo $gb_verified_on !== '' ? '<br>Green Broom Verified &mdash; ' . esc_html($gb_verified_on) : ''; ?></p>
                    <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/cleaner-dashboard/'), $gb_preview)); ?>" style="display:inline-block; margin-top:20px; background:#0f172a; color:white; padding:10px 20px; border-radius:6px; text-decoration:none; font-weight:600;">Go to Dashboard</a>
                </div>
            <?php elseif($status === 'publish'): ?>
                <div style="text-align:center; padding:34px 0 10px;">
                    <span class="dashicons dashicons-clock" style="font-size:60px; color:#f59e0b; margin-bottom:18px; display:block; width:auto; height:auto;"></span>
                    <h2 style="margin:0; color:#b45309;">Your profile is live, with checks outstanding</h2>
                    <p style="color:#64748b; max-width:520px; margin:12px auto 0;">
                        Your profile has been published, but the Green Broom Verified badge stays hidden until
                        our team has confirmed every check below. Your dashboard shows any listing or payout setup still needed.
                    </p>
                    <?php if (!empty($gb_pending_checks)): ?>
                        <div style="display:inline-block; text-align:left; margin-top:18px; padding:14px 18px; background:#fffbeb; border:1px solid #fde68a; border-radius:10px;">
                            <strong style="display:block; font-size:13px; color:#92400e; margin-bottom:6px;">Still to confirm</strong>
                            <ul style="margin:0; padding-left:18px; color:#92400e; font-size:14px;">
                                <?php foreach ($gb_pending_checks as $gb_pc): ?><li><?php echo esc_html($gb_pc); ?></li><?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                    <p style="color:#64748b; font-size:13px; margin-top:16px;">
                        If you have already supplied these, the team still needs to check them.
                        Add anything missing below, or contact support if you are unsure.
                    </p>
                </div>
            <?php elseif($status === 'pending'): ?>
                <div style="text-align:center; padding:30px 0 20px;">
                    <span class="dashicons dashicons-hourglass" style="font-size:64px; color:#f59e0b; margin-bottom:20px; display:block; width:auto; height:auto;"></span>
                    <h2 style="margin:0; color:#f59e0b;">Under Review</h2>
                    <p style="color:#64748b;">Our team is reviewing your documents and references.<br>This usually takes 24-48 hours.</p>
                    <hr style="border:0; border-top:1px solid #eee; margin:24px 0;">
                    <p style="font-size:14px; color:#999;">Need to update something? Edit and resubmit below.</p>
                </div>
            <?php endif; ?>

            <?php if($status !== 'publish' || !$gb_fully): ?>
                <form method="post" enctype="multipart/form-data" id="gb-verification-form">
                    <fieldset <?php disabled((bool)$gb_preview); ?> style="border:0; padding:0; margin:0; min-width:0;">
                    <?php wp_nonce_field('gb_verify_action', 'verify_nonce'); ?>
                    <input type="hidden" name="gb_upload_docs" value="1">
                    <?php $gb_checklist = gb_cleaner_saved_checklist($cleaner_id); $gb_saved_count = count(array_filter($gb_checklist, function($item) { return $item['saved']; })); ?>
                    <section aria-label="Saved verification progress" style="padding:16px; border:1px solid #e2e8f0; border-radius:10px; background:#f8fafc;">
                        <strong><?php echo (int)$gb_saved_count; ?> of 6 requirements saved</strong>
                        <p style="font-size:13px; color:#64748b; margin:6px 0 12px;">Saved does not mean approved. Complete a section, save, and come back when you are ready.</p>
                        <progress value="<?php echo (int)$gb_saved_count; ?>" max="6" aria-label="Requirements saved"></progress>
                        <div class="gb-saved-checklist">
                            <?php foreach ($gb_checklist as $gb_item): ?>
                                <a href="#<?php echo esc_attr($gb_item['anchor']); ?>" class="<?php echo $gb_item['saved'] ? 'is-saved' : ''; ?>"><span><?php echo esc_html($gb_item['label']); ?></span><strong><?php echo $gb_item['saved'] ? 'Saved' : 'To add'; ?></strong></a>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" name="gb_save_progress" value="1" formnovalidate style="background:#166534; color:#fff; border:0; border-radius:8px; padding:11px 16px; font:inherit; font-weight:700; cursor:pointer;">Save progress</button>
                        <p data-unsaved hidden role="status" style="font-size:12px; color:#92400e; margin:10px 0 0;">You have unsaved changes.</p>
                        <p style="font-size:12px; margin:12px 0 0;"><a href="<?php echo esc_url(home_url('/contact-support/')); ?>">Need help with a document or reference? Contact the team.</a></p>
                    </section>

                    <div id="gb-contact" class="gb-section-head">Your Contact Details</div>
                    <div class="gb-field">
                        <label>Your Phone Number <span class="gb-req">*</span></label>
                        <input type="tel" name="cleaner_phone" value="<?php echo esc_attr($v_phone); ?>" placeholder="e.g. 07123 456789" required>
                    </div>

                    <div class="gb-section-head">Documents</div>
                    <div id="gb-document-id" class="gb-upload-box <?php echo $gb_doc_present('doc_id') ? 'done' : ''; ?>">
                        <label class="gb-upload-label">Government ID <span class="gb-req">*</span></label>
                        <p style="font-size:12px; color:#64748b; margin:0 0 10px;">Passport or Driving License (JPG, PNG or PDF, up to 8MB)<?php echo $gb_doc_present('doc_id') ? ' — ✅ on file (upload again to replace)' : ''; ?></p>
                        <input type="file" name="doc_id" accept=".jpg,.jpeg,.png,.pdf" <?php echo $gb_doc_present('doc_id') ? '' : 'required'; ?>>
                    </div>
                    <div id="gb-document-dbs" class="gb-upload-box <?php echo $gb_doc_present('doc_dbs') ? 'done' : ''; ?>">
                        <label class="gb-upload-label">DBS Certificate <span class="gb-req">*</span></label>
                        <p style="font-size:12px; color:#64748b; margin:0 0 10px;">Your Disclosure &amp; Barring Service certificate (JPG, PNG or PDF, up to 8MB)<?php echo $gb_doc_present('doc_dbs') ? ' — ✅ on file (upload again to replace)' : ''; ?></p>
                        <input type="file" name="doc_dbs" accept=".jpg,.jpeg,.png,.pdf" <?php echo $gb_doc_present('doc_dbs') ? '' : 'required'; ?>>
                    </div>

                    <div class="gb-section-head">Character References</div>
                    <p style="font-size:13px; color:#64748b; margin:0 0 16px; line-height:1.6;">
                        Give us two people who can vouch for your honesty and reliability, such as a past employer,
                        a client you have cleaned for, a neighbour or a long-standing friend.
                        <strong style="color:#0f172a;">They must not be a relative.</strong>
                        We will contact both of them, so please check their details are correct.
                    </p>

                    <?php foreach ([
                        ['1', $v_ref1_name, $v_ref1_addr, $v_ref1_email, $v_ref1_rel, $v_ref1_notrel],
                        ['2', $v_ref2_name, $v_ref2_addr, $v_ref2_email, $v_ref2_rel, $v_ref2_notrel],
                    ] as $gb_ref): list($rn, $r_name, $r_addr, $r_email, $r_rel, $r_notrel) = $gb_ref; ?>
                        <div class="gb-ref-card" id="gb-reference-<?php echo esc_attr($rn); ?>">
                            <div style="font-weight:800; color:#0f172a; margin-bottom:12px;">Reference <?php echo esc_html($rn); ?></div>
                            <div class="gb-field"><label>Full Name <span class="gb-req">*</span></label><input type="text" name="ref<?php echo esc_attr($rn); ?>_name" value="<?php echo esc_attr($r_name); ?>" required></div>
                            <div class="gb-field"><label>Address <span class="gb-req">*</span></label><input type="text" name="ref<?php echo esc_attr($rn); ?>_address" value="<?php echo esc_attr($r_addr); ?>" required></div>
                            <div class="gb-field"><label>Email Address <span class="gb-req">*</span></label><input type="email" name="ref<?php echo esc_attr($rn); ?>_email" value="<?php echo esc_attr($r_email); ?>" required></div>
                            <div class="gb-field"><label>How do you know them? <span class="gb-req">*</span></label><input type="text" name="ref<?php echo esc_attr($rn); ?>_relationship" value="<?php echo esc_attr($r_rel); ?>" placeholder="e.g. Former employer, 3 years" maxlength="120" required></div>
                            <label style="display:flex; gap:10px; align-items:flex-start; font-size:13px; color:#334155; cursor:pointer;">
                                <input type="checkbox" name="ref<?php echo esc_attr($rn); ?>_not_relative" value="1" style="margin-top:3px;" <?php checked($r_notrel); ?> required>
                                <span>I confirm this person is not related to me.</span>
                            </label>
                        </div>
                    <?php endforeach; ?>

                    <div id="gb-terms" class="gb-section-head">Terms of Association <span class="gb-req">*</span></div>
                    <?php if ($toa_signed): ?>
                        <div class="gb-alert success" style="margin-bottom:16px;">✅ Signed by <?php echo esc_html($toa_signed_name); ?> (<?php echo esc_html($toa_signed_title); ?>)<?php echo $toa_signed_date ? ' on ' . esc_html(date_i18n('j M Y', strtotime($toa_signed_date))) : ''; ?>. Re-sign below only if you need to update it.</div>
                    <?php endif; ?>
                    <div style="max-height:220px; overflow:auto; border:1px solid #e2e8f0; border-radius:8px; padding:16px; background:#f8fafc; font-size:13px; line-height:1.6; color:#334155; white-space:pre-wrap; margin-bottom:16px;"><?php echo wp_kses_post($toa_text); ?></div>
                    <div class="gb-field"><label>Type your full name <span class="gb-req">*</span></label><input type="text" name="toa_name" value="<?php echo esc_attr($toa_signed ? $toa_signed_name : $cleaner_post[0]->post_title); ?>" <?php echo $toa_signed ? '' : 'required'; ?>></div>
                    <div class="gb-field"><label>Your title / role <span class="gb-req">*</span></label><input type="text" name="toa_title" value="<?php echo esc_attr($toa_signed ? $toa_signed_title : 'Cleaner'); ?>" placeholder="e.g. Cleaner, Sole Trader" <?php echo $toa_signed ? '' : 'required'; ?>></div>
                    <label style="display:flex; gap:10px; align-items:flex-start; font-size:13px; color:#334155; margin:6px 0 4px; cursor:pointer;">
                        <input type="checkbox" name="toa_agree" value="1" style="margin-top:3px;" <?php echo $toa_signed ? 'checked' : 'required'; ?>>
                        <span>I confirm I have read and agree to the Terms of Association above, and that typing my name constitutes my legal signature.</span>
                    </label>

                    <button type="submit" name="gb_save_progress" value="1" formnovalidate style="width:100%; background:#fff; color:#166534; border:1px solid #166534; padding:15px; border-radius:8px; font-weight:700; cursor:pointer; margin-top:16px;">Save progress &amp; finish later</button>
                    <button type="submit" style="width:100%; background:#10b981; color:white; border:none; padding:15px; border-radius:8px; font-weight:700; font-size:16px; cursor:pointer; margin-top:16px;">Submit for Verification</button>
                    <p style="text-align:center; font-size:12px; color:#64748b; margin:14px 0 0;">You will not go live until all documents and references are provided and approved.</p>
                </fieldset></form>
            <?php endif; ?>
        </div>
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
