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

/*
 * The application, one step per screen (inc/application-steps.php has the
 * four steps). Each screen posts only its own fields, marked by gb_step, and
 * only those are saved: a field that is not on the page is left alone, never
 * blanked. A post without gb_step is the whole form at once (older pages
 * still open in a tab), and saves everything as before.
 *
 * gb_nav says where to go once it is saved:
 *   next       on to the next step, if this one is complete
 *   go_<step>  straight to that step (Back, and the step bar), no checks
 *   save       stay here ("Save and finish later")
 *   send       check everything and send the application
 */
$gb_go = null;
if (!$gb_declined && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gb_upload_docs']) && !empty($_POST['verify_nonce']) && wp_verify_nonce($_POST['verify_nonce'], 'gb_verify_action')) {
    $gb_step_keys  = function_exists('gb_application_step_defs') ? array_keys(gb_application_step_defs()) : array('about', 'documents', 'references', 'terms');
    $gb_posted     = isset($_POST['gb_step']) ? sanitize_key(wp_unslash($_POST['gb_step'])) : '';
    $gb_whole_form = !in_array($gb_posted, $gb_step_keys, true);
    $gb_has_step   = function ($key) use ($gb_whole_form, $gb_posted) { return $gb_whole_form || $gb_posted === $key; };
    $gb_nav        = isset($_POST['gb_nav']) ? sanitize_key(wp_unslash($_POST['gb_nav'])) : '';
    if ($gb_nav === '') { $gb_nav = isset($_POST['gb_save_progress']) ? 'save' : 'send'; }
    $gb_save_progress = $gb_nav !== 'send';
    $gb_upload_failed = false;
    $rate_state = gb_rate_limit_check('cleaner_verification_upload', 30, HOUR_IN_SECONDS, (string) $cleaner_id);
    if ($rate_state['blocked']) {
        gb_onboarding_record($gb_page_user->ID, 'rate_limited');
        $msg .= '<div class="gb-membership-notice gb-membership-notice-error" role="alert">' . esc_html(gb_get_rate_limit_message($rate_state)) . '</div>';
    } else {
        gb_record_rate_limit_hit('cleaner_verification_upload', HOUR_IN_SECONDS, (string) $cleaner_id);

        // 1. Text fields, for the steps on the page.
        $text_fields = [
            '_gb_cleaner_phone'     => ['cleaner_phone', 'about'],
            '_gb_ref1_name'         => ['ref1_name', 'references'],
            '_gb_ref1_address'      => ['ref1_address', 'references'],
            '_gb_ref1_email'        => ['ref1_email', 'references'],
            '_gb_ref1_relationship' => ['ref1_relationship', 'references'],
            '_gb_ref1_phone'        => ['ref1_phone', 'references'],
            '_gb_ref2_name'         => ['ref2_name', 'references'],
            '_gb_ref2_address'      => ['ref2_address', 'references'],
            '_gb_ref2_email'        => ['ref2_email', 'references'],
            '_gb_ref2_relationship' => ['ref2_relationship', 'references'],
            '_gb_ref2_phone'        => ['ref2_phone', 'references'],
        ];
        $gb_ref_before = [];
        foreach (['1', '2'] as $n) {
            $gb_ref_before[$n] = strtolower(trim(get_post_meta($cleaner_id, "_gb_ref{$n}_name", true) . '|' . get_post_meta($cleaner_id, "_gb_ref{$n}_email", true) . '|' . preg_replace('/\D/', '', get_post_meta($cleaner_id, "_gb_ref{$n}_phone", true))));
        }
        foreach ($text_fields as $meta_key => $gb_field) {
            if (!$gb_has_step($gb_field[1])) { continue; }
            $val = isset($_POST[$gb_field[0]]) ? sanitize_text_field(wp_unslash($_POST[$gb_field[0]])) : '';
            update_post_meta($cleaner_id, $meta_key, $val);
        }
        if ($gb_has_step('references')) {
            foreach (['1', '2'] as $n) {
                $gb_after = strtolower(trim(get_post_meta($cleaner_id, "_gb_ref{$n}_name", true) . '|' . get_post_meta($cleaner_id, "_gb_ref{$n}_email", true) . '|' . preg_replace('/\D/', '', get_post_meta($cleaner_id, "_gb_ref{$n}_phone", true))));
                if ($gb_after !== $gb_ref_before[$n] && function_exists('gb_reference_details_changed')) {
                    gb_reference_details_changed($cleaner_id, $n);
                }
            }
            /*
             * The client asks for two character references who are not
             * relatives. Each one carries its own explicit confirmation, saved
             * as '1' or '0' rather than deleted when unticked, so the manager
             * can tell "said no" apart from "submitted before we asked".
             */
            foreach (['1', '2'] as $n) {
                update_post_meta($cleaner_id, "_gb_ref{$n}_not_relative", !empty($_POST["ref{$n}_not_relative"]) ? '1' : '0');
            }
        }

        // 18 or over, and right to work: checked against the photo ID.
        if ($gb_has_step('about')) {
            foreach (['confirm_age' => '_gb_confirm_age', 'confirm_rtw' => '_gb_confirm_rtw'] as $gb_field => $gb_key) {
                if (!empty($_POST[$gb_field])) {
                    if (get_post_meta($cleaner_id, $gb_key, true) === '') { update_post_meta($cleaner_id, $gb_key, current_time('mysql')); }
                } else {
                    delete_post_meta($cleaner_id, $gb_key);
                }
            }
        }

        // 2. Photo ID and DBS.
        $gb_was_waiting  = gb_dbs_on_its_way($cleaner_id);
        $gb_dbs_uploaded = false;
        if ($gb_has_step('documents')) {
            // The DBS issue date (checked against the maximum age on
            // submission). Once the team has recorded the certificate (its
            // number is filled in), their date is the one that counts.
            $gb_dbs_date = isset($_POST['dbs_issue_date']) ? sanitize_text_field(wp_unslash($_POST['dbs_issue_date'])) : '';
            if (trim((string) get_post_meta($cleaner_id, '_gb_dbs_cert_number', true)) === '') {
                update_post_meta($cleaner_id, '_gb_dbs_issue_date', preg_match('/^\d{4}-\d{2}-\d{2}$/', $gb_dbs_date) ? $gb_dbs_date : '');
            }
            // "I have one" or "I am getting one".
            $gb_route = isset($_POST['dbs_route']) ? sanitize_key(wp_unslash($_POST['dbs_route'])) : '';
            if ($gb_route === 'getting') {
                if ((string) get_post_meta($cleaner_id, '_gb_dbs_pending', true) === '') { update_post_meta($cleaner_id, '_gb_dbs_pending', current_time('mysql')); }
            } elseif ($gb_route === 'have') {
                delete_post_meta($cleaner_id, '_gb_dbs_pending');
            }
        }

        // Who recommended them, when they did not come from a referral link.
        if (isset($_POST['referred_by']) && function_exists('gb_referral_set_text')) {
            gb_referral_set_text($cleaner_id, wp_unslash($_POST['referred_by']));
        }

        // Document uploads: photo ID and DBS. Proof of address is no longer asked for.
        if (class_exists('GB_Uploads') && method_exists('GB_Uploads', 'store_cleaner_verification_document')) {
            foreach (['doc_id', 'doc_dbs'] as $field) {
                if (!empty($_FILES[$field]['name'])) {
                    $upload_result = GB_Uploads::store_cleaner_verification_document($cleaner_id, $field, $_FILES[$field]);
                    if (!is_wp_error($upload_result) && $field === 'doc_dbs') { $gb_dbs_uploaded = true; }
                    if (is_wp_error($upload_result)) {
                        $gb_upload_failed = true;
                        gb_onboarding_record($gb_page_user->ID, 'upload_error', sanitize_key($upload_result->get_error_code()));
                        $msg .= '<div class="gb-membership-notice gb-membership-notice-error" role="alert">That file did not upload: ' . esc_html($upload_result->get_error_message()) . '</div>';
                    }
                }
            }
        } elseif (!empty($_FILES['doc_id']['name']) || !empty($_FILES['doc_dbs']['name']) || $gb_nav === 'send') {
            $gb_upload_failed = true;
            gb_onboarding_record($gb_page_user->ID, 'upload_error', 'upload_service_unavailable');
            $msg .= '<div class="gb-membership-notice gb-membership-notice-error" role="alert">Secure upload handling is unavailable right now. Please contact support.</div>';
        }

        // The certificate itself has arrived: it is the one that counts now,
        // and the team is told if they were waiting for it.
        if ($gb_dbs_uploaded) {
            delete_post_meta($cleaner_id, '_gb_dbs_pending');
            if ($gb_was_waiting && get_post_status($cleaner_id) === 'pending' && function_exists('gb_on_dbs_arrived')) {
                gb_on_dbs_arrived($cleaner_id);
            }
        }

        // 3. Terms of Association e-signature. The role defaults to Cleaner.
        if ($gb_has_step('terms')) {
            $agree      = !empty($_POST['toa_agree']);
            $sign_name  = isset($_POST['toa_name'])  ? sanitize_text_field(wp_unslash($_POST['toa_name']))  : '';
            $sign_title = isset($_POST['toa_title']) ? sanitize_text_field(wp_unslash($_POST['toa_title'])) : '';
            if ($sign_title === '') { $sign_title = 'Cleaner'; }
            if ($agree && $sign_name) {
                update_post_meta($cleaner_id, '_gb_toa_signed', '1');
                update_post_meta($cleaner_id, '_gb_toa_signed_name', $sign_name);
                update_post_meta($cleaner_id, '_gb_toa_signed_title', $sign_title);
                update_post_meta($cleaner_id, '_gb_toa_signed_date', current_time('mysql'));
                update_post_meta($cleaner_id, '_gb_toa_signed_version', gb_get_terms_of_association_version());
                update_post_meta($cleaner_id, '_gb_toa_signed_ip', isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '');
                update_post_meta($cleaner_id, '_gb_toa_signed_text', wp_kses_post(gb_get_terms_of_association()));
            }
        }

        // 4. What is still needed (docs, phone, references, signature, and
        // the checks made on sending: DBS date, UK numbers, 18+, right to work).
        $missing = function_exists('gb_cleaner_verification_missing')
            ? gb_cleaner_verification_missing($cleaner_id, 'submission')
            : [];
        // Just this step's part of it, for "Continue".
        $gb_step_missing = [];
        if (!$gb_whole_form) {
            foreach ($missing as $gb_gap) {
                if ((function_exists('gb_application_gap_step') ? gb_application_gap_step($gb_gap) : '') === $gb_posted) { $gb_step_missing[] = $gb_gap; }
            }
        }

        if ($gb_nav === 'next') {
            if (empty($gb_step_missing) && !$gb_upload_failed) {
                gb_onboarding_record($gb_page_user->ID, 'step_saved', $gb_posted);
                $gb_i = array_search($gb_posted, $gb_step_keys, true);
                $gb_go = ['step' => $status === 'draft' && isset($gb_step_keys[$gb_i + 1]) ? $gb_step_keys[$gb_i + 1] : '', 'done' => ''];
            } else {
                gb_onboarding_record($gb_page_user->ID, 'incomplete', implode(', ', $gb_step_missing));
                if ($gb_step_missing) {
                    $msg .= '<div class="gb-membership-notice gb-membership-notice-error" role="alert"><strong>Saved. Just check:</strong> ' . esc_html(implode('; ', $gb_step_missing)) . '</div>';
                }
            }
        } elseif ($gb_save_progress) {
            gb_onboarding_record($gb_page_user->ID, 'progress_saved', implode(', ', $missing));
            if (!$gb_upload_failed) {
                $gb_target = strpos($gb_nav, 'go_') === 0 ? substr($gb_nav, 3) : '';
                $gb_go = in_array($gb_target, $gb_step_keys, true) || $gb_target === 'summary'
                    ? ['step' => $gb_target, 'done' => '']
                    : ['step' => $gb_whole_form ? '' : $gb_posted, 'done' => 'saved'];
            }
        } elseif (empty($missing) && !$gb_upload_failed) {
            gb_onboarding_record($gb_page_user->ID, 'submission');
            $gb_first_submission = get_post_status($cleaner_id) !== 'pending';
            wp_update_post(['ID' => $cleaner_id, 'post_status' => 'pending']);
            gb_sync_cleaner_verification_state($cleaner_id, 'pending');
            $status = 'pending';
            if ($gb_first_submission && function_exists('gb_on_application_submitted')) { gb_on_application_submitted($cleaner_id); }
            if (!$gb_first_submission && $gb_dbs_uploaded && $gb_was_waiting) {
                $gb_done = 'dbs_received';
            } elseif (!$gb_first_submission) {
                $gb_done = 'updated';
            } else {
                $gb_done = gb_dbs_on_its_way($cleaner_id) ? 'sent_dbs_later' : 'sent';
            }
            $gb_go = ['step' => '', 'done' => $gb_done];
        } else {
            gb_onboarding_record($gb_page_user->ID, 'incomplete', implode(', ', $missing));
            $gb_still = [];
            foreach ($missing as $gb_gap) {
                $gb_still[function_exists('gb_application_gap_step') ? gb_application_gap_step($gb_gap) : ''][] = $gb_gap;
            }
            $gb_list = '';
            $gb_defs = function_exists('gb_application_step_defs') ? gb_application_step_defs() : [];
            foreach ($gb_step_keys as $gb_i => $gb_key) {
                if (empty($gb_still[$gb_key])) { continue; }
                $gb_list .= '<li><a href="?step=' . esc_attr($gb_key) . '">Step ' . ($gb_i + 1) . (isset($gb_defs[$gb_key]) ? ': ' . esc_html($gb_defs[$gb_key]['label']) : '') . '</a>. ' . esc_html(implode('; ', $gb_still[$gb_key])) . '</li>';
            }
            $msg .= '<div class="gb-membership-notice gb-membership-notice-error" role="alert"><strong>Nearly there. Still needed before you can send it:</strong>' . ($gb_list !== '' ? '<ul style="margin:6px 0 0; padding-left:18px;">' . $gb_list . '</ul>' : '<br>' . esc_html(implode('; ', $missing))) . '</div>';
        }
    }
}

// Prefill values
if (!empty($gb_go)) {
    // Post, then redirect, so a refresh never sends the form twice.
    $gb_to = remove_query_arg(['step', 'gb_done']);
    if ($gb_go['step'] !== '') { $gb_to = add_query_arg('step', $gb_go['step'], $gb_to); }
    if ($gb_go['done'] !== '') { $gb_to = add_query_arg('gb_done', $gb_go['done'], $gb_to); }
    wp_safe_redirect($gb_to);
    exit;
}
$gb_done_msgs = [
    'saved'          => ['ok', '<strong>Saved.</strong> Come back any time: we will keep your place.'],
    'sent'           => ['ok', '<strong>Application sent.</strong> Everything is with our team, and we will email you as soon as you are live.'],
    'sent_dbs_later' => ['ok', '<strong>Application sent.</strong> We will check your ID and contact your referees now. Add your DBS certificate here when it arrives: you can go live once we have seen it.'],
    'dbs_received'   => ['ok', '<strong>Thank you, your DBS certificate is with our team.</strong> We will check it and let you know as soon as you are live.'],
    'updated'        => ['ok', '<strong>Saved.</strong> Your application is up to date with our team.'],
];
$gb_done_key = isset($_GET['gb_done']) ? sanitize_key(wp_unslash($_GET['gb_done'])) : '';
$gb_done_shown = $msg === '' && isset($gb_done_msgs[$gb_done_key]);
// On the summary, "What happens next" already opens with "Application sent".
$gb_done_quiet = $gb_done_shown && in_array($gb_done_key, array('sent', 'sent_dbs_later'), true) && !isset($_GET['step']);
if ($gb_done_shown && !$gb_done_quiet) {
    $msg = '<div class="gb-membership-notice gb-membership-notice-ok" role="status">' . $gb_done_msgs[$gb_done_key][1] . '</div>';
}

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
 * cleaners nudged to add it. Shown once the application is in, so it never
 * competes with the steps.
 */
$gb_has_photo = has_post_thumbnail($cleaner_id);

$toa_signed      = get_post_meta($cleaner_id, '_gb_toa_signed', true) === '1';
$toa_signed_name = get_post_meta($cleaner_id, '_gb_toa_signed_name', true) ?: $cleaner_post[0]->post_title;
$toa_signed_title= get_post_meta($cleaner_id, '_gb_toa_signed_title', true) ?: 'Cleaner';
$toa_signed_date = get_post_meta($cleaner_id, '_gb_toa_signed_date', true);
$toa_text        = function_exists('gb_get_terms_of_association') ? gb_get_terms_of_association() : '';

/*
 * Which screen. A draft opens on the first step still to do (or Sign and
 * send once everything else is in). Once sent, the application opens on a
 * short summary, or straight on step 2 while the DBS is on its way, because
 * adding it is the one thing left to do.
 */
$gb_steps     = gb_application_steps($cleaner_id);
$gb_step_keys = array_keys($gb_steps);
$gb_waiting   = gb_dbs_on_its_way($cleaner_id);
$gb_view      = isset($_GET['step']) ? sanitize_key(wp_unslash($_GET['step'])) : '';
if (isset($gb_posted) && !$gb_whole_form && $msg !== '') {
    $gb_view = $gb_posted; // A post that stayed put shows the same step.
} elseif (isset($gb_posted) && $gb_whole_form && $msg !== '' && $status === 'draft') {
    $gb_view = 'terms';
}
if (!isset($gb_steps[$gb_view])) {
    if ($status === 'draft') {
        $gb_view = gb_application_next_step($cleaner_id) ?: 'terms';
    } else {
        $gb_view = 'summary';
    }
}
$gb_view_n    = array_search($gb_view, $gb_step_keys, true);
$gb_sent      = $status !== 'draft';

get_header();
gb_cleaner_preview_toolbar($gb_preview);
?>

<div class="gb-page-wrapper gb-subpage">
    <?php gb_cleaner_page_hero('Your application', $gb_sent ? '' : 'Four short steps, about ten minutes. We save as you go.', $gb_preview); ?>

    <div class="gb-container gb-subpage-body">
        <div class="gb-apply">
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
        $gb_step_link = function ($key) use ($gb_preview) {
            return gb_cleaner_preview_link(add_query_arg('step', $key, home_url('/verify-profile/')), $gb_preview);
        };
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
                <p class="gb-hint" style="margin:0;">The Green Broom Verified badge shows once our team has confirmed every check<?php echo $gb_pending_checks ? ': ' . esc_html(implode(', ', $gb_pending_checks)) : ''; ?>. If you have already sent these, we just need to check them.</p>
            </div>
        <?php elseif ($status === 'pending' && !$gb_done_shown && $gb_view !== 'summary'): /* The confirmation above, or the summary's "What happens next", already says it. */ ?>
            <div class="gb-card">
                <div class="gb-card-head"><h2 class="gb-card-title">Your application is with our team</h2><span class="gb-badge gb-badge-warning">In review</span></div>
                <?php if ($gb_waiting): ?>
                    <p class="gb-hint" style="margin:0;">We are checking your ID and references now. <strong>Your DBS certificate is the last thing we need.</strong> Add it below when it arrives.</p>
                <?php else: ?>
                    <p class="gb-hint" style="margin:0;">We are checking your documents and references, which usually takes a day or two. We will email you as soon as you are live.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!$gb_declined && ($status !== 'publish' || !$gb_fully)): ?>

            <?php if ($gb_view === 'summary'): ?>
                <?php
                /*
                 * Once sent, this page answers "what now?": where the
                 * application is, and the one useful thing to do while the
                 * team checks it, which is getting the profile ready for
                 * customers. What they sent sits underneath, folded away.
                 */
                $gb_pgaps = function_exists('gb_profile_gaps') ? gb_profile_gaps($cleaner_id) : array();
                $gb_has_gap = function ($label) use ($gb_pgaps) { return in_array($label, $gb_pgaps, true); };
                $gb_todo = array();
                if ($gb_waiting) {
                    $gb_todo[] = array('label' => 'Add your DBS certificate', 'hint' => 'When it arrives. You go live once we have seen it.', 'done' => false, 'url' => $gb_step_link('documents'), 'button' => 'Add my DBS');
                }
                $gb_todo[] = array('label' => 'Add a profile photo', 'hint' => 'Customers book people they can see. A friendly, clear photo of you.', 'done' => $gb_has_photo, 'url' => gb_cleaner_preview_link(home_url('/edit-profile/#photo'), $gb_preview), 'button' => 'Add my photo');
                $gb_todo[] = array('label' => 'Write a few lines about you', 'hint' => 'Your experience, and what you love about cleaning.', 'done' => !$gb_has_gap('About me'), 'url' => gb_cleaner_preview_link(home_url('/edit-profile/'), $gb_preview), 'button' => 'Write about me');
                $gb_todo[] = array('label' => 'Choose your services and rate', 'hint' => 'What you offer, and your hourly rate.', 'done' => !$gb_has_gap('At least one service') && !$gb_has_gap('An hourly rate'), 'url' => gb_cleaner_preview_link(home_url('/edit-profile/'), $gb_preview), 'button' => 'Choose my services');
                $gb_todo[] = array('label' => 'Set your working week', 'hint' => 'The days and hours customers can book you.', 'done' => !$gb_has_gap('Working week (Schedule)'), 'url' => gb_cleaner_preview_link(home_url('/schedule/'), $gb_preview), 'button' => 'Set my week');
                // Without payouts, customers cannot book them even once live.
                $gb_todo[] = array('label' => 'Set up payouts', 'hint' => 'So we can pay you for every clean. About five minutes with Stripe.', 'done' => get_post_meta($cleaner_id, '_gb_stripe_payouts_enabled', true) === '1', 'url' => gb_cleaner_preview_link(home_url('/settings/#gb-payouts'), $gb_preview), 'button' => 'Set up payouts');
                $gb_first = null;
                // The main button is the first thing they can do today (the DBS
                // is listed, but it cannot be added until it arrives).
                foreach ($gb_todo as $gb_t) { if (!$gb_t['done'] && $gb_t['button'] !== 'Add my DBS') { $gb_first = $gb_t; break; } }
                $gb_todo_done = count(array_filter(array_column($gb_todo, 'done')));
                ?>
                <?php if ($status === 'pending'): ?>
                    <div class="gb-card">
                        <div class="gb-card-head"><h2 class="gb-card-title">What happens next</h2><span class="gb-badge gb-badge-warning">In review</span></div>
                        <ol class="gb-apply-timeline">
                            <li class="is-done"><span class="gb-step-num" aria-hidden="true">&#10003;</span><span><strong>Application sent</strong><small><?php echo !empty($gb_done_quiet) ? 'Thank you, it is with our team. ' : ''; ?>Nothing else to send<?php echo $gb_waiting ? ' apart from your DBS' : ''; ?>.</small></span></li>
                            <li class="is-current"><span class="gb-step-num" aria-hidden="true">2</span><span><strong>We check everything</strong><small>Your ID and references, usually within a day or two<?php echo $gb_waiting ? ', and your DBS once it arrives' : ''; ?>.</small></span></li>
                            <li><span class="gb-step-num" aria-hidden="true">3</span><span><strong>You go live</strong><small>We email you, and customers can book you.</small></span></li>
                        </ol>
                    </div>
                <?php endif; ?>

                <div class="gb-card">
                    <div class="gb-card-head">
                        <h2 class="gb-card-title"><?php echo $gb_first ? 'While you wait: get ready for customers' : 'Your profile is ready'; ?></h2>
                        <span style="font-weight:700; font-size:.9rem;"><?php echo (int) $gb_todo_done; ?> of <?php echo count($gb_todo); ?></span>
                    </div>
                    <?php if ($gb_first): ?>
                        <p class="gb-apply-lead" style="margin-bottom:6px;">Do these now and you can take bookings the moment you are live.</p>
                    <?php else: ?>
                        <p class="gb-apply-lead" style="margin-bottom:6px;">Everything is set. We will email you as soon as you are live.</p>
                    <?php endif; ?>
                    <?php if (!$gb_has_photo): /* The single biggest difference to bookings, so it gets its own panel. */ ?>
                        <div class="gb-apply-photo">
                            <?php echo gb_cleaner_avatar_html($cleaner_id, 'thumbnail', 'gb-apply-photo-avatar'); ?>
                            <div class="gb-apply-photo-text">
                                <strong>Start with a profile photo</strong>
                                <span>Customers choose people they can see. A clear, friendly photo of you, smiling, in good light.</span>
                            </div>
                            <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/edit-profile/#photo'), $gb_preview)); ?>" class="gb-btn gb-btn-primary">Add my photo</a>
                        </div>
                    <?php endif; ?>
                    <ol class="gb-step-list">
                        <?php foreach ($gb_todo as $gb_i => $gb_t): if (!$gb_has_photo && $gb_t['button'] === 'Add my photo') { continue; } ?>
                            <li class="gb-step <?php echo $gb_t['done'] ? 'is-done' : ''; ?><?php echo $gb_t === $gb_first ? ' is-current' : ''; ?>">
                                <a href="<?php echo esc_url($gb_t['url']); ?>">
                                    <span class="gb-step-num" aria-hidden="true"><?php $gb_n = isset($gb_n) ? $gb_n + 1 : 1; echo $gb_t['done'] ? '&#10003;' : (int) $gb_n; ?></span>
                                    <span class="gb-step-text" style="flex:1;"><strong><?php echo esc_html($gb_t['label']); ?></strong><small><?php echo $gb_t['done'] ? 'Done' : esc_html($gb_t['hint']); ?></small></span>
                                    <?php if (!$gb_t['done']): ?><span class="gb-apply-change" aria-hidden="true">&rarr;</span><?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <div class="gb-apply-actions" style="margin-top:6px;">
                        <a href="<?php echo esc_url($gb_dash); ?>" class="gb-btn gb-btn-secondary">My dashboard</a>
                        <?php if ($gb_first && $gb_has_photo): /* Without a photo, the photo panel's button is the main one. */ ?>
                            <a href="<?php echo esc_url($gb_first['url']); ?>" class="gb-btn gb-btn-primary"><?php echo esc_html($gb_first['button']); ?></a>
                        <?php endif; ?>
                    </div>
                </div>

                <details class="gb-guide gb-apply-sent">
                    <summary>Check or change what you sent</summary>
                    <ol class="gb-step-list" style="margin:0; padding:0 16px 6px;">
                        <?php foreach ($gb_steps as $gb_key => $gb_st): $gb_i = array_search($gb_key, $gb_step_keys, true) + 1; ?>
                            <li class="gb-step is-<?php echo esc_attr($gb_st['state']); ?>">
                                <a href="<?php echo esc_url($gb_step_link($gb_key)); ?>">
                                    <span class="gb-step-num" aria-hidden="true"><?php echo $gb_st['done'] ? '&#10003;' : (int) $gb_i; ?></span>
                                    <span class="gb-step-text" style="flex:1;"><strong><?php echo esc_html($gb_st['label']); ?></strong><small><?php echo $gb_st['state'] === 'waiting' ? 'DBS on its way' : ($gb_st['done'] ? 'Done' : esc_html(implode('; ', $gb_st['gaps']))); ?></small></span>
                                    <span class="gb-apply-change">Change</span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </details>

            <?php else: ?>
            <form method="post" enctype="multipart/form-data" id="gb-verification-form" class="gb-card gb-apply-card" data-gb-step="<?php echo esc_attr($gb_view); ?>">
                <fieldset <?php disabled((bool)$gb_preview); ?>>
                <?php wp_nonce_field('gb_verify_action', 'verify_nonce'); ?>
                <input type="hidden" name="gb_upload_docs" value="1">
                <input type="hidden" name="gb_step" value="<?php echo esc_attr($gb_view); ?>">

                <?php if (!$gb_sent): /* Once sent, Back returns to the summary instead. */ ?>
                <nav aria-label="Application steps">
                    <ol class="gb-stepper">
                        <?php foreach ($gb_steps as $gb_key => $gb_st): $gb_i = array_search($gb_key, $gb_step_keys, true) + 1; $gb_here = $gb_key === $gb_view; ?>
                            <li class="<?php echo $gb_here ? 'is-current' : ''; ?><?php echo $gb_st['done'] ? ' is-done' : ''; ?>">
                                <button type="submit" name="gb_nav" value="go_<?php echo esc_attr($gb_key); ?>" formnovalidate <?php echo $gb_here ? 'aria-current="step"' : ''; ?>>
                                    <span class="gb-step-num" aria-hidden="true"><?php echo $gb_st['done'] && !$gb_here ? '&#10003;' : (int) $gb_i; ?></span>
                                    <span class="gb-stepper-label"><?php echo esc_html($gb_st['short']); ?><span class="screen-reader-text"><?php echo $gb_st['done'] ? ' (done)' : ''; ?></span></span>
                                </button>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </nav>

                <span class="gb-step-eyebrow">Step <?php echo (int) $gb_view_n + 1; ?> of <?php echo count($gb_steps); ?></span>
                <?php endif; ?>

                <?php if ($gb_view === 'about'): ?>
                    <h2 class="gb-apply-title" id="gb-step-about">About you</h2>
                    <p class="gb-apply-lead">So we can reach you about your application.</p>
                    <div class="gb-form-group" id="gb-contact">
                        <label class="gb-label" for="gb-phone">Phone number</label>
                        <input class="gb-input" id="gb-phone" type="tel" name="cleaner_phone" value="<?php echo esc_attr($v_phone); ?>" placeholder="07123 456789" autocomplete="tel" required>
                    </div>
                    <div id="gb-confirm">
                        <label class="gb-option" style="margin:0 0 10px;">
                            <input type="checkbox" name="confirm_age" value="1" <?php checked($v_conf_age); ?> required>
                            <span>I am 18 or over</span>
                        </label>
                        <label class="gb-option" style="margin:0;">
                            <input type="checkbox" name="confirm_rtw" value="1" <?php checked($v_conf_rtw); ?> required>
                            <span>I have the right to work in the UK</span>
                        </label>
                    </div>

                <?php elseif ($gb_view === 'documents'): ?>
                    <?php
                    $gb_has_id  = $gb_doc_present('doc_id');
                    $gb_has_dbs = $gb_doc_present('doc_dbs');
                    $gb_route   = $gb_has_dbs ? 'have' : ($gb_waiting ? 'getting' : 'have');
                    // Sent and waiting for the DBS: that is all this screen is about.
                    $gb_dbs_only = $gb_sent && $gb_waiting && $gb_has_id;
                    ?>
                    <h2 class="gb-apply-title" id="gb-step-documents"><?php echo $gb_dbs_only ? 'Add your DBS certificate' : 'Photo ID and DBS'; ?></h2>
                    <p class="gb-apply-lead">A clear photo from your phone is fine.</p>
                    <?php if ($gb_dbs_only): ?>
                    <?php elseif ($gb_sent && $gb_has_id): ?>
                        <p class="gb-apply-have" id="gb-document-id">&#10003; Photo ID received</p>
                    <?php else: ?>
                    <div class="gb-form-group" id="gb-document-id">
                        <label class="gb-label" for="gb-doc-id">Passport or driving licence</label>
                        <p class="gb-hint" style="margin:0 0 8px;">JPG, PNG or PDF, up to 8MB.</p>
                        <?php if ($gb_has_id): ?><p class="gb-apply-have">&#10003; We have this. Choose a file only to replace it.</p><?php endif; ?>
                        <input id="gb-doc-id" type="file" name="doc_id" accept=".jpg,.jpeg,.png,.pdf" <?php echo $gb_has_id ? '' : 'required'; ?>>
                    </div>
                    <?php endif; ?>
                    <div class="gb-form-group<?php echo $gb_dbs_only ? '' : ' gb-apply-divider'; ?>" id="gb-document-dbs" role="group" aria-labelledby="gb-dbs-heading" style="margin-bottom:0;">
                        <span class="gb-label<?php echo $gb_dbs_only ? ' screen-reader-text' : ''; ?>" id="gb-dbs-heading">Basic DBS certificate</span>
                        <?php if ($gb_has_dbs): ?>
                            <input type="hidden" name="dbs_route" value="have">
                            <p class="gb-apply-have">&#10003; We have this. Choose a file only to replace it.</p>
                        <?php else: ?>
                            <div class="gb-option-grid" style="grid-template-columns:1fr 1fr; margin:2px 0 16px;">
                                <label class="gb-option"><input type="radio" name="dbs_route" value="have" <?php checked($gb_route, 'have'); ?>><span><strong><?php echo $gb_waiting ? 'It has arrived' : 'I have one'; ?></strong></span></label>
                                <label class="gb-option"><input type="radio" name="dbs_route" value="getting" <?php checked($gb_route, 'getting'); ?>><span><strong><?php echo $gb_waiting ? 'Still waiting' : 'I am getting one'; ?></strong></span></label>
                            </div>
                        <?php endif; ?>
                        <div data-dbs-route="have" <?php echo $gb_route === 'getting' ? 'hidden' : ''; ?>>
                            <p class="gb-hint" style="margin:0 0 8px;">JPG, PNG or PDF, up to 8MB.</p>
                            <input id="gb-doc-dbs" type="file" name="doc_dbs" accept=".jpg,.jpeg,.png,.pdf" <?php echo $gb_has_dbs || $gb_route === 'getting' ? '' : 'required'; ?> data-required-when-have="<?php echo $gb_has_dbs ? '0' : '1'; ?>">
                            <div style="margin-top:14px; max-width:240px;">
                                <label class="gb-label" for="gb-dbs-date">Date of issue</label>
                                <input class="gb-input" id="gb-dbs-date" type="date" name="dbs_issue_date" value="<?php echo esc_attr($v_dbs_date); ?>" max="<?php echo esc_attr(current_time('Y-m-d')); ?>" <?php echo $gb_route === 'getting' ? '' : 'required'; ?> data-required-when-have="1" aria-describedby="gb-dbs-date-hint">
                            </div>
                            <p class="gb-hint" id="gb-dbs-date-hint" style="margin:6px 0 0;">Printed on the certificate. It needs to be from the last <?php echo (int) gb_dbs_max_age_months(); ?> months.</p>
                        </div>
                        <?php if (!$gb_has_dbs): ?>
                            <div data-dbs-route="getting" <?php echo $gb_route === 'getting' ? '' : 'hidden'; ?>>
                                <p class="gb-apply-lead" style="margin:0;"><?php echo $gb_waiting ? 'No problem. Add it here when it arrives.' : 'No problem. Send your application now and add it when it arrives.'; ?></p>
                                <details class="gb-guide">
                                    <summary>How to get one</summary>
                                    <ol>
                                        <li>Apply at <a href="https://www.gov.uk/request-copy-criminal-record" target="_blank" rel="noopener">GOV.UK</a>. It takes about 10 minutes.</li>
                                        <li>Have ready: your addresses for the last 5 years, your National Insurance number, and your passport or driving licence.</li>
                                        <li>There is a small fee. If a Green Broom cleaner recommended you, we refund it after your first job.</li>
                                        <li>It usually arrives within two weeks.</li>
                                    </ol>
                                </details>
                            </div>
                        <?php endif; ?>
                    </div>

                <?php elseif ($gb_view === 'references'): ?>
                    <h2 class="gb-apply-title" id="gb-step-references">References</h2>
                    <p class="gb-apply-lead">Two people who can vouch for you, like a past employer or client. Not a relative. We will email them, so let them know to expect it.</p>
                    <?php foreach ([
                        ['1', $v_ref1_name, $v_ref1_addr, $v_ref1_email, $v_ref1_rel, $v_ref1_notrel, $v_ref1_phone],
                        ['2', $v_ref2_name, $v_ref2_addr, $v_ref2_email, $v_ref2_rel, $v_ref2_notrel, $v_ref2_phone],
                    ] as $gb_ref): list($rn, $r_name, $r_addr, $r_email, $r_rel, $r_notrel, $r_phone) = $gb_ref; $rid = 'gb-r' . $rn; ?>
                        <fieldset id="gb-reference-<?php echo esc_attr($rn); ?>" class="gb-apply-ref<?php echo $rn === '2' ? ' gb-apply-divider' : ''; ?>">
                            <legend class="gb-apply-ref-title">Referee <?php echo esc_html($rn); ?></legend>
                            <div class="gb-grid-2" style="gap:0 16px;">
                                <div class="gb-form-group"><label class="gb-label" for="<?php echo esc_attr($rid); ?>-name">Full name</label><input class="gb-input" id="<?php echo esc_attr($rid); ?>-name" type="text" name="ref<?php echo esc_attr($rn); ?>_name" value="<?php echo esc_attr($r_name); ?>" autocomplete="off" required></div>
                                <div class="gb-form-group"><label class="gb-label" for="<?php echo esc_attr($rid); ?>-rel">How you know them</label><input class="gb-input" id="<?php echo esc_attr($rid); ?>-rel" type="text" name="ref<?php echo esc_attr($rn); ?>_relationship" value="<?php echo esc_attr($r_rel); ?>" placeholder="e.g. Former employer" maxlength="120" required></div>
                                <div class="gb-form-group"><label class="gb-label" for="<?php echo esc_attr($rid); ?>-email">Email</label><input class="gb-input" id="<?php echo esc_attr($rid); ?>-email" type="email" name="ref<?php echo esc_attr($rn); ?>_email" value="<?php echo esc_attr($r_email); ?>" autocomplete="off" required></div>
                                <div class="gb-form-group"><label class="gb-label" for="<?php echo esc_attr($rid); ?>-phone">Phone</label><input class="gb-input" id="<?php echo esc_attr($rid); ?>-phone" type="tel" name="ref<?php echo esc_attr($rn); ?>_phone" value="<?php echo esc_attr($r_phone); ?>" autocomplete="off" required></div>
                            </div>
                            <div class="gb-form-group"><label class="gb-label" for="<?php echo esc_attr($rid); ?>-addr">Address</label><input class="gb-input" id="<?php echo esc_attr($rid); ?>-addr" type="text" name="ref<?php echo esc_attr($rn); ?>_address" value="<?php echo esc_attr($r_addr); ?>" autocomplete="off" required></div>
                            <label class="gb-option" style="margin:0;">
                                <input type="checkbox" name="ref<?php echo esc_attr($rn); ?>_not_relative" value="1" <?php checked($r_notrel); ?> required>
                                <span>They are not related to me</span>
                            </label>
                        </fieldset>
                    <?php endforeach; ?>

                <?php else: /* terms */ ?>
                    <h2 class="gb-apply-title" id="gb-step-terms"><?php echo $gb_sent ? 'Your signature' : 'Sign and send'; ?></h2>
                    <?php if ($toa_signed): ?>
                        <p class="gb-apply-have" id="gb-terms">&#10003; Signed by <?php echo esc_html($toa_signed_name); ?><?php echo $toa_signed_date ? ' on ' . esc_html(date_i18n('j F Y', strtotime($toa_signed_date))) : ''; ?>.</p>
                        <details class="gb-guide">
                            <summary>Read the Terms of Association</summary>
                            <div class="gb-apply-terms"><?php echo wp_kses_post($toa_text); ?></div>
                        </details>
                    <?php else: ?>
                        <p class="gb-apply-lead" id="gb-terms">Our agreement with you, as a self-employed cleaner.</p>
                        <details class="gb-guide" style="margin:0 0 18px;">
                            <summary>Read the Terms of Association</summary>
                            <div class="gb-apply-terms"><?php echo wp_kses_post($toa_text); ?></div>
                        </details>
                        <div class="gb-form-group">
                            <label class="gb-label" for="gb-toa-name">Type your full name to sign</label>
                            <input class="gb-input" id="gb-toa-name" type="text" name="toa_name" value="<?php echo esc_attr($cleaner_post[0]->post_title); ?>" autocomplete="name" required>
                        </div>
                        <input type="hidden" name="toa_title" value="<?php echo esc_attr($toa_signed_title); ?>">
                        <label class="gb-option" style="margin:0;">
                            <input type="checkbox" name="toa_agree" value="1" required>
                            <span>I agree to the Terms of Association</span>
                        </label>
                    <?php endif; ?>
                    <?php
                    // Anything from earlier steps still to do, before they press Send.
                    $gb_before = array();
                    foreach ($gb_steps as $gb_key => $gb_st) {
                        if ($gb_key !== 'terms' && !$gb_st['done']) { $gb_before[$gb_key] = $gb_st; }
                    }
                    ?>
                    <?php if (!$gb_sent && $gb_before): ?>
                        <div class="gb-membership-notice gb-membership-notice-warn" style="margin:18px 0 0;">
                            <strong>Before you send:</strong>
                            <?php $gb_bits = array(); foreach ($gb_before as $gb_key => $gb_st) { $gb_bits[] = '<button type="submit" name="gb_nav" value="go_' . esc_attr($gb_key) . '" formnovalidate class="gb-apply-link">Step ' . (int) (array_search($gb_key, $gb_step_keys, true) + 1) . ': ' . esc_html($gb_st['label']) . '</button>'; } echo implode(', ', $gb_bits); ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <div class="gb-apply-actions">
                    <?php if ($gb_sent): ?>
                        <button type="submit" name="gb_nav" value="go_summary" formnovalidate class="gb-btn gb-btn-secondary">Back</button>
                        <button type="submit" name="gb_nav" value="send" class="gb-btn gb-btn-primary"><?php echo $gb_view === 'documents' && $gb_waiting ? 'Save' : 'Save changes'; ?></button>
                    <?php else: ?>
                        <?php if ($gb_view_n > 0): ?>
                            <button type="submit" name="gb_nav" value="go_<?php echo esc_attr($gb_step_keys[$gb_view_n - 1]); ?>" formnovalidate class="gb-btn gb-btn-secondary">Back</button>
                        <?php else: ?>
                            <span></span>
                        <?php endif; ?>
                        <?php if ($gb_view === 'terms'): ?>
                            <button type="submit" name="gb_nav" value="send" class="gb-btn gb-btn-primary">Send my application</button>
                        <?php else: ?>
                            <button type="submit" name="gb_nav" value="next" class="gb-btn gb-btn-primary">Continue</button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                </fieldset>
            </form>
            <p class="gb-apply-foot">
                <?php if (!$gb_sent): ?>
                    <button type="submit" form="gb-verification-form" name="gb_nav" value="save" formnovalidate class="gb-apply-link" <?php disabled((bool) $gb_preview); ?>>Save and finish later</button>
                    <span aria-hidden="true">&middot;</span>
                <?php endif; ?>
                <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/contact-support/'), $gb_preview)); ?>">Need help?</a>
            </p>
            <?php endif; ?>
        <?php endif; ?>
        </div>
    </div>
</div>
<script>
(function () {
    // Links in older emails point at a section of the old one-page form:
    // open the step that section now lives on.
    var map = {'gb-step-about':'about','gb-contact':'about','gb-confirm':'about','gb-step-documents':'documents','gb-document-id':'documents','gb-document-dbs':'documents','gb-step-references':'references','gb-reference-1':'references','gb-reference-2':'references','gb-step-terms':'terms','gb-terms':'terms'};
    var want = map[location.hash.replace('#', '')];
    var form = document.getElementById('gb-verification-form');
    var here = form ? form.getAttribute('data-gb-step') : 'summary';
    if (want && want !== here && !/[?&]step=/.test(location.search)) {
        var url = new URL(location.href);
        url.hash = '';
        url.searchParams.set('step', want);
        location.replace(url.toString());
    }
})();
(function () {
    // "I have one" shows the upload and date and makes them required;
    // "I am getting one" shows the reassurance and the guide.
    var radios = document.querySelectorAll('input[name="dbs_route"][type="radio"]');
    if (!radios.length) return;
    var apply = function () {
        var picked = document.querySelector('input[name="dbs_route"]:checked');
        var route = picked ? picked.value : 'have';
        document.querySelectorAll('[data-dbs-route]').forEach(function (el) { el.hidden = el.getAttribute('data-dbs-route') !== route; });
        document.querySelectorAll('[data-required-when-have="1"]').forEach(function (el) { el.required = route === 'have'; });
    };
    radios.forEach(function (r) { r.addEventListener('change', apply); });
    apply();
})();
(function () {
    var form = document.getElementById('gb-verification-form');
    if (!form || <?php echo $gb_preview ? 'true' : 'false'; ?>) return;
    // Back, the step bar and "Save and finish later" skip the browser's
    // checks (formnovalidate), so a half-done step can still be saved.
    var dirty = false, timer;
    form.addEventListener('input', function () { dirty = true; });
    form.addEventListener('change', function () { dirty = true; });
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
