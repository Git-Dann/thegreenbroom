<?php
/* Template Name: Manager Dashboard (Green OS) */

function gb_manager_sanitize_meta_value($value) {
    if (is_array($value)) {
        return array_map('gb_manager_sanitize_meta_value', $value);
    }

    return wp_kses_post(wp_unslash($value));
}

if (
    isset($_GET['tab'], $_GET['action'], $_SERVER['REQUEST_METHOD'])
    && $_SERVER['REQUEST_METHOD'] === 'GET'
    && sanitize_key(wp_unslash($_GET['tab'])) === 'blog'
    && sanitize_key(wp_unslash($_GET['action'])) === 'edit'
) {
    $legacy_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
    $legacy_url = $legacy_id > 0
        ? home_url('/manager-dashboard/?tab=blog&view=edit&id=' . $legacy_id)
        : home_url('/manager-dashboard/?tab=blog');

    wp_safe_redirect($legacy_url);
    exit;
}

// 1. SECURITY & SETUP
$current_user = wp_get_current_user();
if (!in_array('gb_manager', (array) $current_user->roles) && !current_user_can('administrator')) {
    wp_redirect(home_url('/login')); exit;
}
add_filter('show_admin_bar', '__return_false');

/*
 * A fresh reply token for the Inbox reply form, fetched by the pre-save check
 * at the bottom of this page.
 *
 * That check refreshes gb_manager_nonce through gb_session_check, but the
 * reply form carries gb_reply_nonce, which that endpoint does not hand out. A
 * reply typed into a message left open overnight was refused by the reply
 * handler with a bare "Security check failed." page, and the reply was lost.
 * Only reached past the manager check above, so a signed-out visitor is sent
 * to the login page instead and the check treats that as "signed out".
 */
if (isset($_GET['gb_reply_token'])) {
    nocache_headers();
    wp_send_json(['signed_in' => true, 'reply_nonce' => wp_create_nonce('gb_reply_message')]);
}

// Required for wp.media() (featured image picker, page-builder image fields,
// TinyMCE "Add Media") to work on this front-end template — without this,
// clicking those buttons does nothing because the media library JS/templates
// are never loaded outside wp-admin.
wp_enqueue_media();

$tab = isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'overview';
$action = isset($_GET['action']) ? sanitize_key($_GET['action']) : '';
if ($tab === 'blog' && isset($_GET['view'])) {
    $action = sanitize_key($_GET['view']);
}
$msg = isset($_GET['msg']) ? sanitize_key($_GET['msg']) : '';

// Printable / downloadable signed Terms of Association (opens as a clean doc).
if (isset($_GET['agreement_id'])) {
    $agr_id = intval($_GET['agreement_id']);
    if (get_post_type($agr_id) === 'gb_cleaner' && get_post_meta($agr_id, '_gb_toa_signed', true) === '1') {
        $a_name    = get_post_meta($agr_id, '_gb_toa_signed_name', true);
        $a_title   = get_post_meta($agr_id, '_gb_toa_signed_title', true);
        $a_date    = get_post_meta($agr_id, '_gb_toa_signed_date', true);
        $a_ip      = get_post_meta($agr_id, '_gb_toa_signed_ip', true);
        $a_version = get_post_meta($agr_id, '_gb_toa_signed_version', true);
        $a_text    = get_post_meta($agr_id, '_gb_toa_signed_text', true);
        if (trim((string) $a_text) === '' && function_exists('gb_get_terms_of_association')) {
            $a_text = gb_get_terms_of_association();
        }
        ?><!DOCTYPE html><html><head><meta charset="utf-8"><title>Terms of Association — <?php echo esc_html($a_name); ?></title>
        <style>
            body { font-family: Georgia, 'Times New Roman', serif; max-width: 800px; margin: 40px auto; padding: 0 30px; color: #1a1a1a; line-height: 1.6; }
            h1 { font-size: 22px; border-bottom: 2px solid #1b5e20; padding-bottom: 10px; }
            .doc-body { white-space: pre-wrap; font-size: 14px; margin: 24px 0; }
            .sig { margin-top: 40px; border-top: 1px solid #ccc; padding-top: 20px; font-size: 14px; }
            .sig .name { font-size: 22px; font-family: 'Segoe Script', 'Brush Script MT', cursive; color: #1b5e20; }
            .meta { color: #555; font-size: 12px; margin-top: 12px; }
            .noprint { margin: 20px 0; }
            @media print { .noprint { display: none; } body { margin: 0; } }
            button { background: #1b5e20; color: #fff; border: 0; padding: 10px 20px; border-radius: 6px; font-size: 14px; cursor: pointer; }
        </style></head><body>
        <div class="noprint"><button onclick="window.print()">🖨 Print / Save as PDF</button></div>
        <h1><?php echo esc_html(get_bloginfo('name')); ?> — Terms of Association</h1>
        <div class="doc-body"><?php echo wp_kses_post($a_text); ?></div>
        <div class="sig">
            <div>Signed by:</div>
            <div class="name"><?php echo esc_html($a_name); ?></div>
            <div><strong><?php echo esc_html($a_title); ?></strong></div>
            <div class="meta">
                Cleaner profile: <?php echo esc_html(get_the_title($agr_id)); ?><br>
                Date signed: <?php echo $a_date ? esc_html(date_i18n('j F Y, g:i a', strtotime($a_date))) : '—'; ?><br>
                Agreement version: <?php echo esc_html($a_version ?: 'n/a'); ?><?php echo $a_ip ? ' · IP: ' . esc_html($a_ip) : ''; ?>
            </div>
        </div>
        </body></html><?php
        exit;
    }
    wp_die('No signed agreement found for this cleaner.');
}

// In-dashboard message replies are handled by the shared init handler in
// functions.php so the manager inbox and cleaner inbox use the same flow.

// 2. CONTROLLER: HANDLE SAVES & ACTIONS
if (isset($_POST['gb_manager_action']) && sanitize_key(wp_unslash($_POST['gb_manager_action'])) === 'create_blog_post') {
    if (empty($_POST['gb_manager_nonce']) || !wp_verify_nonce($_POST['gb_manager_nonce'], 'gb_manager_action')) {
        wp_safe_redirect(home_url('/manager-dashboard/?tab=blog&msg=security_refresh'));
        exit;
    }

    $pid = wp_insert_post([
        'post_type'    => 'post',
        'post_title'   => 'Untitled Draft',
        'post_content' => '',
        'post_status'  => 'draft',
        'post_author'  => get_current_user_id(),
    ], true);

    if (is_wp_error($pid) || !$pid) {
        wp_safe_redirect(home_url('/manager-dashboard/?tab=blog&msg=create_failed'));
        exit;
    }

    wp_safe_redirect(home_url('/manager-dashboard/?tab=blog&view=edit&id=' . (int) $pid . '&msg=draft_created'));
    exit;
}

/*
 * Every save on this screen comes through here.
 *
 * This used to also require post_id, which every editor form on the dashboard
 * happens to send because it is editing a post. The two membership actions are
 * not: a membership is user meta, so they send gb_member_user and no post_id,
 * and the condition was false for both. The handler never ran. Pressing Save
 * or Sync from Stripe on the Members tab re-rendered the page and did nothing
 * whatsoever - no error, no message, no change.
 *
 * I added save_membership without ever pressing the button, and then built
 * Sync from Stripe on top of the same broken door and spent an afternoon
 * looking for the fault inside Stripe.
 *
 * The action alone is the trigger now. The nonce is still checked first, and
 * each case still validates its own target: the post-based ones reject a
 * missing or wrong-typed post exactly as before, and the user-meta ones return
 * before reaching that check.
 */
if (isset($_POST['gb_save_action'])) {
    if (empty($_POST['gb_manager_nonce']) || !wp_verify_nonce($_POST['gb_manager_nonce'], 'gb_manager_action')) {
        // Back to the same screen - including the page editor, which the
        // redirect used to drop, so a failed save landed on the page list
        // looking as if it had been thrown away.
        $redirect_args = [
            'tab'     => isset($_GET['tab']) ? sanitize_key($_GET['tab']) : 'overview',
            'view'    => isset($_GET['view']) ? sanitize_key($_GET['view']) : '',
            'action'  => isset($_GET['action']) ? sanitize_key($_GET['action']) : '',
            'section' => isset($_GET['section']) ? sanitize_key($_GET['section']) : '',
            'id'      => isset($_POST['post_id']) ? intval($_POST['post_id']) : 0,
            'msg'     => 'security_refresh',
        ];
        wp_safe_redirect(add_query_arg(array_filter($redirect_args, static function ($value) {
            return $value !== '' && $value !== 0;
        }), home_url('/manager-dashboard/')));
        exit;
    }

    // Absent for the membership actions, which is now allowed; the cases that
    // need a real post still refuse a zero.
    $pid = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
    $save_action = sanitize_key(wp_unslash($_POST['gb_save_action']));

    switch ($save_action) {
        case 'save_page':
            if (!$pid || get_post_type($pid) !== 'page') {
                wp_die('Invalid page target.');
            }
            break;
        case 'save_post':
            if ($pid && get_post_type($pid) !== 'post') {
                wp_die('Invalid post target.');
            }
            break;
        case 'save_cleaner':
            if ($pid && get_post_type($pid) !== 'gb_cleaner') {
                wp_die('Invalid cleaner target.');
            }
            break;
        case 'decline_cleaner':
        case 'reopen_cleaner':
        case 'request_references':
            // Cleaner vetting actions (inc/cleaner-vetting.php). Handled here
            // so they never reach the generic meta saver below.
            if (!$pid || get_post_type($pid) !== 'gb_cleaner' || !function_exists('gb_decline_cleaner')) {
                wp_die('Invalid cleaner target.');
            }
            if ($save_action === 'decline_cleaner') {
                gb_decline_cleaner($pid, isset($_POST['gb_decline_reason']) ? wp_unslash($_POST['gb_decline_reason']) : '');
                $gb_vet_msg = 'declined';
            } elseif ($save_action === 'reopen_cleaner') {
                gb_reopen_cleaner($pid);
                $gb_vet_msg = 'reopened';
            } else {
                $gb_which = isset($_POST['gb_ref_which']) && in_array($_POST['gb_ref_which'], ['1', '2'], true) ? [$_POST['gb_ref_which']] : ['1', '2'];
                $gb_vet_msg = gb_send_reference_requests($pid, $gb_which) > 0 ? 'refs_sent' : 'refs_failed';
            }
            wp_redirect(home_url('/manager-dashboard?tab=cleaners&action=edit&id=' . $pid . '&msg=' . $gb_vet_msg . '#verification'));
            exit;
        case 'needs_restore':
        case 'needs_dismiss':
        case 'needs_view':
        case 'needs_snooze':
        case 'needs_claim':
        case 'needs_release':
        case 'needs_photo':
            $result = gb_needs_act(substr($save_action, 6), sanitize_text_field(wp_unslash($_POST['gb_needs_key'] ?? '')));
            // Back to wherever it was done: the Needs you page, or the Dashboard panel.
            // The page's forms say so themselves: WordPress drops the referer
            // when a form posts back to the same address.
            $gb_page_flag = sanitize_key(wp_unslash($_POST['gb_needs_page'] ?? ''));
            $gb_from_page = $gb_page_flag !== '';
            $gb_ref_group = $gb_page_flag !== '' && $gb_page_flag !== '1' ? $gb_page_flag : '';
            $target = !empty($result['url']) ? $result['url'] : home_url('/manager-dashboard/?' . ($gb_from_page ? 'tab=needs&' . ($gb_ref_group !== '' ? 'group=' . $gb_ref_group . '&' : '') : '') . 'needs_notice=' . rawurlencode($result['status']) . ($gb_from_page ? '' : '#needs-you'));
            wp_safe_redirect($target);
            exit;
        case 'dbs_refunded':
            // A recommended cleaner's DBS refund has been paid (inc/referrals.php).
            $gb_ok = $pid && get_post_type($pid) === 'gb_cleaner' && function_exists('gb_mark_dbs_refunded')
                && (!function_exists('gb_needs_can_manage') || gb_needs_can_manage()) && gb_mark_dbs_refunded($pid);
            if ($gb_ok && function_exists('gb_needs_log')) {
                gb_needs_log('marked DBS refund paid', ['who' => get_the_title($pid), 'what' => '']);
            }
            // Back to the page it was done on. wp_get_referer() is empty when the
            // form posts to its own address (the cleaner page does), so read the
            // raw referer and keep it only if it is a Manager OS address.
            $gb_page_flag = sanitize_key(wp_unslash($_POST['gb_needs_page'] ?? ''));
            if ($gb_page_flag !== '') {
                $gb_back = home_url('/manager-dashboard/?tab=needs' . ($gb_page_flag !== '1' ? '&group=' . $gb_page_flag : ''));
            } else {
                $gb_back = function_exists('wp_get_raw_referer') ? (string) wp_get_raw_referer() : (string) wp_unslash($_POST['_wp_http_referer'] ?? ($_SERVER['HTTP_REFERER'] ?? ''));
                if ($gb_back !== '' && $gb_back[0] === '/' && (strlen($gb_back) < 2 || $gb_back[1] !== '/')) {
                    $gb_back = preg_replace('#^(https?://[^/]+).*$#', '$1', home_url('/')) . $gb_back;
                }
                if ($gb_back === '' || strpos($gb_back, home_url('/manager-dashboard')) !== 0) {
                    $gb_back = home_url('/manager-dashboard/?tab=overview');
                }
            }
            $gb_back = remove_query_arg('needs_notice', strtok($gb_back, '#'));
            wp_safe_redirect(add_query_arg('needs_notice', $gb_ok ? 'saved' : 'stale', $gb_back) . (strpos($gb_back, 'action=edit') !== false ? '#billing' : (strpos($gb_back, 'tab=needs') !== false ? '' : '#needs-you')));
            exit;
        case 'save_booking':
            if (!$pid || get_post_type($pid) !== 'gb_booking') {
                wp_die('Invalid booking target.');
            }
            break;
        case 'save_service':
            if ($pid && get_post_type($pid) !== 'gb_service') {
                wp_die('Invalid service target.');
            }
            break;
        case 'save_eco_product':
            if ($pid && get_post_type($pid) !== 'gb_eco_product') {
                wp_die('Invalid eco product target.');
            }
            break;
        case 'save_membership':
            /*
             * Customer memberships are user meta, so this handler returns
             * before the post-target validation below - there is no post to
             * validate, and $pid is meaningless here.
             */
            if ( ! function_exists('gb_set_membership') ) {
                wp_die('Membership handling unavailable.');
            }
            $gb_member_user = isset($_POST['gb_member_user']) ? (int) $_POST['gb_member_user'] : 0;
            if ( $gb_member_user < 1 || ! get_userdata($gb_member_user) ) {
                wp_die('Invalid customer.');
            }
            gb_set_membership(
                $gb_member_user,
                isset($_POST['gb_member_status']) ? sanitize_key(wp_unslash($_POST['gb_member_status'])) : 'none',
                isset($_POST['gb_member_plan']) ? sanitize_key(wp_unslash($_POST['gb_member_plan'])) : '',
                isset($_POST['gb_member_expires']) ? sanitize_text_field(wp_unslash($_POST['gb_member_expires'])) : '',
                'manual',
                'Set by hand from the manager dashboard'
            );
            wp_redirect(home_url('/manager-dashboard?tab=members&msg=saved'));
            exit;
        case 'sync_membership':
            /*
             * Ask Stripe again rather than waiting for it to tell us.
             *
             * Same shape as save_membership: user meta, no post to validate.
             */
            if ( ! function_exists('gb_membership_resync_user') ) {
                wp_die('Membership handling unavailable.');
            }
            $gb_member_user = isset($_POST['gb_member_user']) ? (int) $_POST['gb_member_user'] : 0;
            if ( $gb_member_user < 1 || ! get_userdata($gb_member_user) ) {
                wp_die('Invalid customer.');
            }
            $gb_synced = gb_membership_resync_user($gb_member_user);
            wp_redirect(add_query_arg(
                is_wp_error($gb_synced)
                    ? ['tab' => 'members', 'msg' => 'sync_failed', 'detail' => rawurlencode($gb_synced->get_error_message())]
                    : ['tab' => 'members', 'msg' => 'synced', 'detail' => rawurlencode(is_string($gb_synced) ? $gb_synced : '')],
                home_url('/manager-dashboard/')
            ));
            exit;
        case 'verify_email_by_hand':
            /*
             * The backstop for when email is not working at all.
             *
             * Verification exists to prove somebody owns the address they
             * signed up with. A manager who has just spoken to that person
             * knows it at least as well as an email does, and a signup that
             * cannot proceed because a third-party mail provider is refusing
             * is not a security posture, it is a locked door.
             *
             * Recorded against the user with who did it, so it is an audited
             * decision rather than an invisible one.
             */
            if ( ! function_exists('gb_mark_user_email_verified') ) {
                wp_die('Verification handling unavailable.');
            }
            $gb_verify_user = isset($_POST['gb_member_user']) ? (int) $_POST['gb_member_user'] : 0;
            if ( $gb_verify_user < 1 || ! get_userdata($gb_verify_user) ) {
                wp_die('Invalid account.');
            }
            gb_mark_user_email_verified($gb_verify_user);
            $gb_actor = wp_get_current_user();
            update_user_meta($gb_verify_user, 'gb_email_verified_by_hand', [
                'at' => current_time('mysql'),
                'by' => $gb_actor && $gb_actor->exists() ? $gb_actor->user_email : 'unknown',
            ]);
            wp_redirect(add_query_arg(['tab' => 'members', 'msg' => 'verified_by_hand'], home_url('/manager-dashboard/')));
            exit;
        case 'sync_all_memberships':
            if ( ! function_exists('gb_membership_resync_all') ) {
                wp_die('Membership handling unavailable.');
            }
            $gb_sync_all = gb_membership_resync_all();
            wp_redirect(add_query_arg([
                'tab'     => 'members',
                'msg'     => 'synced_all',
                'checked' => (int) $gb_sync_all['checked'],
                'failed'  => (int) $gb_sync_all['failed'],
                'capped'  => $gb_sync_all['capped'] ? 1 : 0,
            ], home_url('/manager-dashboard/')));
            exit;
        case 'meta_capi_test':
            // Analytics > Meta: send one test event and say what Meta answered.
            $gb_capi = function_exists('gb_meta_capi_test') ? gb_meta_capi_test() : ['ok' => false, 'message' => 'Tracking is not loaded.'];
            wp_safe_redirect(add_query_arg([
                'tab'         => 'analytics',
                'capi_notice' => $gb_capi['ok'] ? 'ok' : 'error',
                'capi_msg'    => rawurlencode($gb_capi['message']),
            ], home_url('/manager-dashboard/')));
            exit;
        case 'meta_capi_disconnect':
            $gb_settings_id = (int) get_option('page_on_front');
            if ($gb_settings_id) {
                delete_post_meta($gb_settings_id, '_gb_meta_capi_token');
            }
            delete_option('gb_meta_capi_last_test');
            wp_safe_redirect(add_query_arg(['tab' => 'analytics', 'msg' => 'saved'], home_url('/manager-dashboard/')));
            exit;
        case 'resend_email':
        case 'dismiss_email':
        case 'unblock_email':
            /*
             * The email log on Settings -> Email. Nothing here is post meta,
             * so it returns before the post-target validation, like the
             * membership actions.
             */
            if ( ! function_exists('gb_outbox_retry_one') ) {
                wp_die('Email log unavailable.');
            }
            $gb_log_id = isset($_POST['gb_email_log_id']) ? absint($_POST['gb_email_log_id']) : 0;
            if ($save_action === 'unblock_email') {
                /*
                 * Brevo keeps a list of addresses it will never send to again
                 * after one bounce or complaint. Take this one off it, and if
                 * the email has not already gone another way, send it now.
                 */
                $gb_row = gb_outbox_get($gb_log_id);
                $gb_unblocked = $gb_row ? gb_brevo_unblock($gb_row->to_email) : new WP_Error('gb_no_row', 'That email is no longer in the log.');
                if (is_wp_error($gb_unblocked)) {
                    $gb_notice = ['error', 'Brevo would not unblock it: ' . $gb_unblocked->get_error_message()];
                } else {
                    gb_outbox_update($gb_log_id, ['delivery' => '']);
                    /*
                     * An email Brevo "sent" to a blocked address never arrived,
                     * so put it back in the queue before resending: the queue
                     * will not resend a row that says sent.
                     */
                    if ($gb_row->status === 'sent' && $gb_row->route === 'brevo' && !empty($gb_row->payload)) {
                        global $wpdb;
                        $wpdb->query($wpdb->prepare(
                            "UPDATE {$wpdb->prefix}gb_email_log SET status = 'retrying' WHERE id = %d AND status = 'sent' AND route = 'brevo'",
                            $gb_log_id
                        ));
                    }
                    $gb_resent = ($gb_row->status !== 'sent' || $gb_row->route === 'brevo') && !empty($gb_row->payload) ? gb_outbox_retry_one($gb_log_id) : false;
                    $gb_notice = ['ok', $gb_row->to_email . ' is off Brevo\'s block list' . ($gb_resent ? ' and the email has been sent again.' : '. Future emails to it will go through Brevo as normal.')];
                }
            } elseif ($save_action === 'dismiss_email') {
                gb_outbox_update($gb_log_id, ['status' => 'dismissed', 'payload' => null, 'next_attempt_at' => null]);
                $gb_notice = ['ok', 'Cleared from the list.'];
            } else {
                $gb_resent = gb_outbox_retry_one($gb_log_id);
                $gb_row    = gb_outbox_get($gb_log_id);
                if ($gb_resent) {
                    $gb_notice = ['ok', 'Sent again' . ($gb_row && $gb_row->route ? ' by ' . gb_outbox_route_label($gb_row->route) : '') . '.'];
                } elseif ($gb_row && in_array($gb_row->status, ['sending', 'sent'], true)) {
                    // The queue got to it first (it claims each email before sending).
                    $gb_notice = ['ok', 'That email is already being sent, or has just gone. Nothing more to do.'];
                } else {
                    $gb_notice = ['error', 'Still could not send it. It stays in the queue; the reason is in the log below.'];
                }
            }
            wp_safe_redirect(gb_get_manager_settings_url([
                'section'      => 'email-log',
                'brevo_notice' => $gb_notice[0],
                'brevo_msg'    => $gb_notice[1],
            ]));
            exit;
        case 'save_settings':
            if ($pid !== (int) get_option('page_on_front')) {
                wp_die('Invalid settings target.');
            }
            break;
        default:
            wp_die('Unsupported save action.');
    }
    
    /*
     * Snapshot the verification state before anything is written, so the audit
     * log records what actually CHANGED rather than what was submitted. The
     * documents are destroyed on approval by design; this is what is left to
     * evidence the decision.
     */
    $gb_audit_before = [];
    if ($save_action === 'save_cleaner' && $pid && class_exists('GB_Verification_Log')) {
        $gb_audit_before = [
            'checks' => function_exists('gb_get_cleaner_checks') ? gb_get_cleaner_checks($pid) : [],
            'status' => get_post_status($pid),
        ];
    }

    // For the waiting list: which recruitment areas are new after this save.
    $gb_areas_before = function_exists('gb_application_areas') ? gb_application_areas() : [];

    // Global Meta Saver
    foreach ($_POST as $key => $value) {
        if (strpos($key, '_gb_') === 0) {
            // Secret fields are intentionally blank when a saved key is being
            // kept. These are write-only in the UI: the settings screen no
            // longer renders the stored value into the page source, so a blank
            // submission means "unchanged", never "clear it".
            $gb_write_only_secrets = [
                '_gb_brevo_api_key',
                '_gb_backup_smtp_pass',
                '_gb_stripe_test_secret_key',
                '_gb_stripe_test_webhook_secret',
                '_gb_stripe_test_connect_webhook_secret',
                '_gb_stripe_live_secret_key',
                '_gb_stripe_live_webhook_secret',
                '_gb_stripe_live_connect_webhook_secret',
                '_gb_stripe_test_v2_webhook_secret',
                '_gb_stripe_live_v2_webhook_secret',
                '_gb_stripe_secret_key',
                '_gb_stripe_webhook_secret',
                '_gb_stripe_connect_webhook_secret',
                '_gb_meta_capi_token',
            ];
            if (in_array($key, $gb_write_only_secrets, true) && trim((string) wp_unslash($value)) === '') {
                continue;
            }
            /*
             * Secrets are stored exactly as typed.
             *
             * Everything else here goes through wp_kses_post, which is right
             * for page content and wrong for a password: it turns "&" into
             * "&amp;", deletes anything between < and >, and update_post_meta
             * then strips backslashes. A mailbox password with any of those
             * in it was saved as a different password, and the backup
             * mailbox could never sign in. wp_slash() so update_post_meta's
             * own unslash hands back the original. They are only ever sent
             * to the service they belong to, never printed on a page.
             */
            if (in_array($key, $gb_write_only_secrets, true)) {
                update_post_meta($pid, $key, wp_slash((string) wp_unslash($value)));
                continue;
            }
            /*
             * wp_slash() for the same reason as the secrets above:
             * gb_manager_sanitize_meta_value() has already unslashed the
             * value, and update_post_meta() unslashes it a second time, which
             * deleted every backslash anyone typed. The same goes for
             * wp_insert_post() and wp_update_post() below, which is why
             * every array handed to them is wrapped in wp_slash() too.
             */
            update_post_meta($pid, $key, wp_slash(gb_manager_sanitize_meta_value($value)));
        }
    }

    // A. SAVE PAGES
    if ($save_action === 'save_page') {
        if (isset($_POST['gb_main_content'])) {
            wp_update_post(wp_slash(['ID' => $pid, 'post_content' => wp_kses_post(wp_unslash($_POST['gb_main_content']))]));
        }
        wp_redirect(home_url('/manager-dashboard?tab=pages&action=edit&id='.$pid.'&msg=saved')); exit;
    }
    
    // B. SAVE BLOG POSTS
    if ($save_action === 'save_post') {
        /*
         * 'future' is here so a scheduled post can be edited without losing its
         * schedule: the editor offers "Keep Scheduled" for one. WordPress keeps
         * the post's existing date on update and publishes it at that time, or
         * straight away if the date has already passed.
         */
        $allowed_statuses = ['publish', 'draft', 'pending', 'private', 'future'];
        $post_status = isset($_POST['post_status']) ? sanitize_key(wp_unslash($_POST['post_status'])) : 'draft';
        if (!in_array($post_status, $allowed_statuses, true)) {
            $post_status = 'draft';
        }

        $post_data = [
            'ID' => $pid,
            'post_title' => isset($_POST['post_title']) ? sanitize_text_field(wp_unslash($_POST['post_title'])) : '',
            'post_content' => isset($_POST['post_content']) ? wp_kses_post(wp_unslash($_POST['post_content'])) : '',
            'post_status' => $post_status
        ];
        
        if ($pid === 0) { 
            unset($post_data['ID']); 
            $post_data['post_type'] = 'post';
            $post_data['post_author'] = get_current_user_id();
            $pid = wp_insert_post(wp_slash($post_data)); 
        } else { 
            wp_update_post(wp_slash($post_data)); 
        }

        /*
         * Native WP featured image. "Remove" in the editor sends an empty
         * _thumbnail_id, and set_post_thumbnail() with 0 does nothing at all,
         * so the image used to come straight back after saving. Zero means
         * take it off.
         */
        if (isset($_POST['_thumbnail_id'])) {
            $gb_thumb_id = intval($_POST['_thumbnail_id']);
            if ($gb_thumb_id > 0) {
                set_post_thumbnail($pid, $gb_thumb_id);
            } else {
                delete_post_thumbnail($pid);
            }
        }
        
        // Sync SEO Score
        if (isset($_POST['_gb_seo_score'])) {
            update_post_meta($pid, '_gb_seo_score', intval($_POST['_gb_seo_score']));
        }
        
        wp_safe_redirect(home_url('/manager-dashboard/?tab=blog&view=edit&id='.$pid.'&msg=saved')); exit;
    }

    // C. SAVE CLEANERS
    if ($save_action === 'save_cleaner') {
        $allowed_cleaner_statuses = ['publish', 'pending', 'draft'];
        $cleaner_status = isset($_POST['post_status']) ? sanitize_key(wp_unslash($_POST['post_status'])) : 'draft';
        if (!in_array($cleaner_status, $allowed_cleaner_statuses, true)) {
            $cleaner_status = 'draft';
        }
        // "Approve and make live" (cleaner-edit.php): the same save, status live.
        if (!empty($_POST['gb_approve_live'])) {
            $cleaner_status = 'publish';
        }

        /*
         * Going live from this form gets the same hard check as the Approve
         * action: ID, DBS, references, phone and signed terms all on file.
         * Before, the status box defaulted to "Verified (Live)" for a new or
         * draft profile, so saving any edit published a cleaner with none of
         * the checks done (and purged whatever documents they had sent). A
         * profile that is already live is left alone. The rest of the edit
         * still saves; only the status stays where it was.
         */
        $gb_publish_blocked = false;
        $gb_previous_status = $pid ? (string) get_post_status($pid) : '';
        if ($cleaner_status === 'publish' && $gb_previous_status !== 'publish') {
            // Everything on file, all three checks ticked by the team, the DBS
            // details recorded and a profile customers can find. The bio,
            // rate and working week in this same form count.
            $gb_missing = ($pid && function_exists('gb_cleaner_approval_blockers'))
                ? gb_cleaner_approval_blockers($pid, [
                    'bio'      => isset($_POST['post_content']) ? wp_unslash($_POST['post_content']) : get_post_field('post_content', $pid),
                    'rate'     => isset($_POST['hourly_rate']) ? wp_unslash($_POST['hourly_rate']) : get_post_meta($pid, 'hourly_rate', true),
                    'schedule' => !empty($_POST['gb_schedule_present']) && is_array($_POST['gb_schedule'] ?? null) && array_filter(array_column($_POST['gb_schedule'], 'enabled')),
                    'services' => !empty($_POST['gb_services_present']) ? (array) ($_POST['gb_services_mgr'] ?? []) : get_post_meta($pid, 'gb_services', true),
                ])
                : ['ID, DBS, references and signed terms'];
            if (!empty($gb_missing)) {
                $cleaner_status = in_array($gb_previous_status, ['pending', 'draft'], true) ? $gb_previous_status : 'pending';
                $gb_publish_blocked = true;
            }
        }

        /*
         * Availability. Handled here rather than by the global meta saver
         * above: that only picks up _gb_ keys, and an all-unticked grid submits
         * nothing at all, so it could never be cleared.
         */
        if (!empty($_POST['gb_services_present'])) {
            // Only names from the current services list are kept, as on the cleaner's own form.
            $gb_catalogue = wp_list_pluck(get_posts(['post_type' => 'gb_service', 'post_status' => 'publish', 'numberposts' => -1]), 'post_title');
            $gb_picked = isset($_POST['gb_services_mgr']) && is_array($_POST['gb_services_mgr']) ? array_map('sanitize_text_field', wp_unslash($_POST['gb_services_mgr'])) : [];
            update_post_meta($pid, 'gb_services', array_values(array_intersect($gb_catalogue, $gb_picked)));
        }
        if (!empty($_POST['gb_schedule_present']) && function_exists('gb_save_cleaner_schedule')) {
            // The working week, which also sets the availability grid on the profile.
            gb_save_cleaner_schedule($pid, isset($_POST['gb_schedule']) ? $_POST['gb_schedule'] : []);
        }

        $hourly_rate = isset($_POST['hourly_rate']) ? sanitize_text_field(wp_unslash($_POST['hourly_rate'])) : '';
        $location = isset($_POST['_gb_location']) ? sanitize_text_field(wp_unslash($_POST['_gb_location'])) : '';
        $payout_interval = isset($_POST['_gb_stripe_payout_interval']) ? gb_normalize_payout_interval(wp_unslash($_POST['_gb_stripe_payout_interval'])) : 'daily';

        $post_data = [
            'ID' => $pid,
            'post_title' => isset($_POST['post_title']) ? gb_tidy_person_name(sanitize_text_field(wp_unslash($_POST['post_title']))) : '', // "olivia colligan" -> "Olivia Colligan"
            'post_content' => isset($_POST['post_content']) ? wp_kses_post(wp_unslash($_POST['post_content'])) : '',
            'post_status' => $cleaner_status,
            'post_type' => 'gb_cleaner'
        ];
        if ($pid === 0) { unset($post_data['ID']); $pid = wp_insert_post(wp_slash($post_data)); } 
        else { wp_update_post(wp_slash($post_data)); }
        
        // Same as blog posts: an emptied photo field means remove it.
        if (isset($_POST['_thumbnail_id'])) {
            $gb_thumb_id = intval($_POST['_thumbnail_id']);
            if ($gb_thumb_id > 0) {
                set_post_thumbnail($pid, $gb_thumb_id);
            } else {
                delete_post_thumbnail($pid);
            }
        }
        update_post_meta($pid, 'hourly_rate', wp_slash($hourly_rate));

        if ($gb_audit_before && class_exists('GB_Verification_Log')) {
            $gb_labels = [
                'id'   => 'Identity',
                'dbs'  => 'Basic DBS certificate',
                'refs' => 'Two references',
            ];
            $gb_after = function_exists('gb_get_cleaner_checks') ? gb_get_cleaner_checks($pid) : [];
            foreach ($gb_labels as $gb_k => $gb_label) {
                $was = !empty($gb_audit_before['checks'][$gb_k]);
                $now = !empty($gb_after[$gb_k]);
                if ($was === $now) {
                    continue;
                }
                GB_Verification_Log::record($pid, $now ? 'check_passed' : 'check_cleared', [
                    'check' => $gb_label,
                ]);
            }

            if ($gb_audit_before['status'] !== $cleaner_status) {
                if ($cleaner_status === 'publish') {
                    GB_Verification_Log::record($pid, 'listing_published', ['from' => (string) $gb_audit_before['status']]);
                } else {
                    GB_Verification_Log::record($pid, 'listing_withdrawn', ['to' => $cleaner_status]);
                }
            }
        }

        // A live cleaner whose reference tick was set automatically before
        // 2 December: this save is the manager's decision on it.
        if (function_exists('gb_refs_confirmation_saved') && function_exists('gb_get_cleaner_checks')) {
            gb_refs_confirmation_saved($pid, !empty(gb_get_cleaner_checks($pid)['refs']));
        }

        // Keep location keys synced for manager/public cleaner pages.
        gb_set_cleaner_location($pid, $location);
        // How their name shows to customers, and the web address that follows it.
        if (isset($_POST['gb_name_display']) && function_exists('gb_set_cleaner_name_display')) {
            gb_set_cleaner_name_display($pid, sanitize_key(wp_unslash($_POST['gb_name_display'])));
        }
        if (isset($_POST['_gb_postcodes']) && function_exists('gb_normalise_postcode_districts')) {
            update_post_meta($pid, '_gb_postcodes', gb_normalise_postcode_districts(wp_unslash($_POST['_gb_postcodes'])));
        }

        // Keep verification badge state aligned with manager status selection.
        gb_sync_cleaner_verification_state($pid, $cleaner_status);
        // The ID and DBS files go once the team has checked them: on going
        // live, and again after a renewed DBS is checked. Not before, so a
        // live cleaner's new certificate waits for the team to see it.
        $gb_all_ticked = get_post_meta($pid, '_gb_check_id', true) === '1' && get_post_meta($pid, '_gb_check_dbs', true) === '1' && get_post_meta($pid, '_gb_check_refs', true) === '1';
        // A renewed DBS waits until the new issue date has been typed in
        // (on or after the date the cleaner gave), i.e. until it was checked.
        $gb_renewal_date = (string) get_post_meta($pid, '_gb_dbs_renewal_pending', true);
        $gb_renewal_checked = $gb_renewal_date === '' || strcmp((string) get_post_meta($pid, '_gb_dbs_issue_date', true), $gb_renewal_date) >= 0;
        if ($cleaner_status === 'publish' && $gb_all_ticked && $gb_renewal_checked) {
            $gb_docs_now = function_exists('gb_get_cleaner_verification_documents') ? gb_get_cleaner_verification_documents($pid) : [];
            if (!empty($gb_docs_now)) {
                if (function_exists('gb_record_dbs_details_at_approval')) { gb_record_dbs_details_at_approval($pid); }
                gb_purge_cleaner_verification_documents($pid);
            }
            delete_post_meta($pid, '_gb_dbs_renewal_pending');
        }
        update_post_meta($pid, '_gb_stripe_payout_interval', $payout_interval);

        $connected_account_id = sanitize_text_field((string) get_post_meta($pid, '_gb_stripe_account_id', true));
        if ($connected_account_id !== '') {
            $schedule_sync = gb_update_connected_account_payout_schedule($connected_account_id, $payout_interval);
            if (is_wp_error($schedule_sync)) {
                update_post_meta($pid, '_gb_stripe_last_error', $schedule_sync->get_error_message());
            } else {
                gb_sync_cleaner_connect_account($pid);
            }
        }
        
        wp_redirect(home_url('/manager-dashboard?tab=cleaners&action=edit&id='.$pid.'&msg=' . ($gb_publish_blocked ? 'incomplete' : 'saved'))); exit;
    }

    // D. SAVE BOOKINGS
    if ($save_action === 'save_booking') {
        $allowed_booking_statuses = ['publish', 'pending', 'trash'];
        $booking_status = isset($_POST['post_status']) ? sanitize_key(wp_unslash($_POST['post_status'])) : 'publish';
        if (!in_array($booking_status, $allowed_booking_statuses, true)) {
            $booking_status = 'publish';
        }

        $customer_name = isset($_POST['_gb_customer_name']) ? sanitize_text_field(wp_unslash($_POST['_gb_customer_name'])) : '';
        $booking_date = isset($_POST['_gb_booking_date']) ? sanitize_text_field(wp_unslash($_POST['_gb_booking_date'])) : '';
        $booking_time = isset($_POST['_gb_booking_time']) ? sanitize_text_field(wp_unslash($_POST['_gb_booking_time'])) : '';
        $new_title = sprintf('%s - %s (%s)', $customer_name, $booking_date, $booking_time);

        wp_update_post(wp_slash(['ID' => $pid, 'post_title' => $new_title, 'post_status' => $booking_status]));

        // Keep lifecycle meta aligned with manager-selected post status.
        if (!isset($_POST['_gb_booking_status'])) {
            if ($booking_status === 'publish') {
                update_post_meta($pid, '_gb_booking_status', 'confirmed');
            } elseif ($booking_status === 'pending') {
                update_post_meta($pid, '_gb_booking_status', 'pending_payment');
            } elseif ($booking_status === 'trash') {
                update_post_meta($pid, '_gb_booking_status', 'cancelled');
            }
        }

        wp_redirect(home_url('/manager-dashboard?tab=bookings&action=edit&id='.$pid.'&msg=saved')); exit;
    }

    // E. SAVE SERVICES
    if ($save_action === 'save_service') {
        $duration = isset($_POST['_gb_service_duration']) ? intval(wp_unslash($_POST['_gb_service_duration'])) : 2;
        if ($duration < 1) {
            $duration = 1;
        }

        $icon = isset($_POST['_gb_service_icon']) ? sanitize_text_field(wp_unslash($_POST['_gb_service_icon'])) : '🧹';
        $service_status = isset($_POST['post_status']) ? sanitize_key(wp_unslash($_POST['post_status'])) : 'publish';
        if (!in_array($service_status, ['publish', 'draft'], true)) {
            $service_status = 'publish';
        }
        $service_price_raw = isset($_POST['service_price']) ? wp_unslash($_POST['service_price']) : '0';
        $service_price = is_numeric($service_price_raw) ? (float) $service_price_raw : 0.0;
        if ($service_price < 0) {
            $service_price = 0.0;
        }
        $service_destination_cleaner_id = isset($_POST['_gb_service_destination_cleaner_id']) ? absint($_POST['_gb_service_destination_cleaner_id']) : 0;

        $post_data = [
            'ID' => $pid,
            'post_title' => isset($_POST['post_title']) ? sanitize_text_field(wp_unslash($_POST['post_title'])) : '',
            'post_content' => isset($_POST['post_content']) ? wp_kses_post(wp_unslash($_POST['post_content'])) : '',
            'post_status' => $service_status,
            'post_type' => 'gb_service'
        ];
        $gb_old_service_title = $pid ? (string) get_post_field('post_title', $pid, 'raw') : '';
        if ($pid === 0) { unset($post_data['ID']); $pid = wp_insert_post(wp_slash($post_data)); }
        else { wp_update_post(wp_slash($post_data)); }

        /*
         * Carry a rename through to the cleaners who offer it.
         *
         * Each cleaner's gb_services meta is an array of service TITLES (see
         * page-edit-profile.php), because that is what the Find a Cleaner
         * filter and the public profile match against. Renaming "Deep Clean"
         * to "Deep Cleaning" used to leave every cleaner holding the old
         * title, so the service vanished from all their profiles and the
         * filter found nobody. Rewrite the old title to the new one on every
         * cleaner who had it ticked, whatever their status.
         */
        $gb_new_service_title = ($pid && !is_wp_error($pid)) ? (string) get_post_field('post_title', $pid, 'raw') : '';
        if ($gb_old_service_title !== '' && $gb_new_service_title !== '' && $gb_old_service_title !== $gb_new_service_title) {
            $gb_offering = get_posts([
                'post_type'      => 'gb_cleaner',
                'post_status'    => 'any',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                // Quoted, as on the listings page, so it matches a whole array
                // element; the exact check below is what decides.
                'meta_query'     => [[
                    'key'     => 'gb_services',
                    'value'   => '"' . $gb_old_service_title . '"',
                    'compare' => 'LIKE',
                ]],
            ]);
            foreach ($gb_offering as $gb_cleaner_id) {
                $gb_ticked = get_post_meta($gb_cleaner_id, 'gb_services', true);
                if (!is_array($gb_ticked) || !in_array($gb_old_service_title, $gb_ticked, true)) {
                    continue;
                }
                $gb_ticked = array_map(static function ($title) use ($gb_old_service_title, $gb_new_service_title) {
                    return $title === $gb_old_service_title ? $gb_new_service_title : $title;
                }, $gb_ticked);
                update_post_meta($gb_cleaner_id, 'gb_services', wp_slash(array_values(array_unique($gb_ticked))));
            }
        }

        update_post_meta($pid, '_gb_service_duration', $duration);
        update_post_meta($pid, '_gb_service_icon', wp_slash($icon));
        update_post_meta($pid, 'service_price', number_format($service_price, 2, '.', ''));
        update_post_meta($pid, '_gb_service_destination_cleaner_id', $service_destination_cleaner_id);

        $stripe_sync_state = 'not_configured';
        $stripe_sync_message = '';
        if (function_exists('gb_sync_service_to_stripe_product')) {
            $sync_result = gb_sync_service_to_stripe_product($pid);
            if (is_wp_error($sync_result)) {
                $stripe_sync_state = 'error';
                $stripe_sync_message = $sync_result->get_error_message();
            } else {
                $stripe_sync_state = 'ok';
            }
        }

        wp_redirect(add_query_arg([
            'tab' => 'services',
            'action' => 'edit',
            'id' => $pid,
            'msg' => 'saved',
            'stripe_sync' => $stripe_sync_state,
            'stripe_sync_msg' => $stripe_sync_message,
        ], home_url('/manager-dashboard'))); exit;
    }

    // E2. SAVE ECO PRODUCTS
    if ($save_action === 'save_eco_product') {
        $eco_status = isset($_POST['post_status']) ? sanitize_key(wp_unslash($_POST['post_status'])) : 'publish';
        if (!in_array($eco_status, ['publish', 'draft'], true)) {
            $eco_status = 'publish';
        }

        $post_data = [
            'ID'           => $pid,
            'post_title'   => isset($_POST['post_title']) ? sanitize_text_field(wp_unslash($_POST['post_title'])) : '',
            'post_excerpt' => isset($_POST['post_excerpt']) ? sanitize_textarea_field(wp_unslash($_POST['post_excerpt'])) : '',
            'post_status'  => $eco_status,
            'post_type'    => 'gb_eco_product',
            'menu_order'   => isset($_POST['menu_order']) ? intval(wp_unslash($_POST['menu_order'])) : 0,
        ];

        /*
         * Absent is not empty.
         *
         * The editor hides the body for an eco product that is superseded by a
         * page of the same slug, because editing it there changes nothing the
         * public sees. Writing an unconditional '' would then have destroyed
         * the stored copy on the first save of the title or the card
         * description - the same shape as the write-only secrets on Settings,
         * where a blank submission has to mean "unchanged".
         */
        if (isset($_POST['post_content'])) {
            $post_data['post_content'] = wp_kses_post(wp_unslash($_POST['post_content']));
        }
        if ($pid === 0) {
            unset($post_data['ID']);
            $pid = wp_insert_post(wp_slash($post_data));
        } else {
            wp_update_post(wp_slash($post_data));
        }

        if (!$pid || is_wp_error($pid)) {
            wp_redirect(home_url('/manager-dashboard?tab=eco-products&msg=save_failed')); exit;
        }

        // On a brand new product the global _gb_ meta saver above ran against
        // post 0, so these fields have to be written once the post exists.
        $eco_file = isset($_POST['_gb_eco_file']) ? absint($_POST['_gb_eco_file']) : 0;
        if ($eco_file && get_post_type($eco_file) === 'attachment') {
            update_post_meta($pid, '_gb_eco_file', $eco_file);
        } else {
            delete_post_meta($pid, '_gb_eco_file');
        }

        // Site-relative paths ("/make-your-own") are as valid here as absolute
        // URLs, and esc_url_raw() would keep them, so only trim and strip tags.
        $eco_link = isset($_POST['_gb_eco_link']) ? trim(sanitize_text_field(wp_unslash($_POST['_gb_eco_link']))) : '';
        if ($eco_link !== '') {
            update_post_meta($pid, '_gb_eco_link', wp_slash($eco_link));
        } else {
            delete_post_meta($pid, '_gb_eco_link');
        }

        // Same reason as the fields above: on a new product the global _gb_
        // meta saver ran against post 0, so these are written here.
        foreach (['_gb_eco_cta_label', '_gb_eco_soon_label'] as $eco_label_key) {
            $eco_label = isset($_POST[$eco_label_key]) ? trim(sanitize_text_field(wp_unslash($_POST[$eco_label_key]))) : '';
            if ($eco_label !== '') {
                update_post_meta($pid, $eco_label_key, wp_slash($eco_label));
            } else {
                delete_post_meta($pid, $eco_label_key);
            }
        }

        $eco_thumb = isset($_POST['gb_eco_thumb_id']) ? absint($_POST['gb_eco_thumb_id']) : 0;
        if ($eco_thumb && get_post_type($eco_thumb) === 'attachment') {
            set_post_thumbnail($pid, $eco_thumb);
        } else {
            delete_post_thumbnail($pid);
        }

        wp_redirect(home_url('/manager-dashboard?tab=eco-products&msg=saved')); exit;
    }

    if ($save_action === 'save_settings') {
        // The Meta settings live on the Analytics screen, so go back there.
        if (isset($_POST['gb_return_tab']) && sanitize_key(wp_unslash($_POST['gb_return_tab'])) === 'analytics') {
            wp_safe_redirect(add_query_arg(['tab' => 'analytics', 'msg' => 'saved'], home_url('/manager-dashboard/'))); exit;
        }
        $settings_section = isset($_POST['_gb_settings_section']) ? sanitize_key(wp_unslash($_POST['_gb_settings_section'])) : 'env';
        $allowed_settings_sections = ['env', 'safeguarding', 'email', 'email-log', 'social', 'cookies', 'documents', 'agreement', 'monetisation', 'stripe', 'stripe-keys', 'stripe-tools', 'stripe-plans', 'pricing', 'membership', 'retention', 'account'];
        // Anyone waiting for an area that has just been added is invited.
        if (isset($_POST['_gb_application_areas']) && function_exists('gb_waitlist_on_areas_saved')) {
            $gb_areas_added = array_diff(gb_application_areas(), $gb_areas_before);
            if ($gb_areas_added) { gb_waitlist_on_areas_saved($gb_areas_added); }
        }
        if (!in_array($settings_section, $allowed_settings_sections, true)) {
            $settings_section = 'env';
        }
        wp_safe_redirect(add_query_arg([
            'tab' => 'settings',
            'section' => $settings_section,
            'msg' => 'saved',
        ], home_url('/manager-dashboard'))); exit;
    }
}

// 3. HANDLE ACTIONS
if (isset($_GET['action']) && isset($_GET['id'])) {
    $mid = intval($_GET['id']);
    if ($action === 'delete_message' || $action === 'mark_replied' || $action === 'toggle_service' || $action === 'sync_service_product' || $action === 'delete_entity' || $action === 'archive_message' || $action === 'unarchive_message' || $action === 'resolve_ticket' || $action === 'reopen_ticket') {
        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'gb_manager_action_' . $action . '_' . $mid)) {
            wp_die('Security check failed.');
        }
    }

    if ($action === 'delete_message') {
        if (get_post_type($mid) == 'gb_message') { wp_trash_post($mid); wp_redirect(home_url('/manager-dashboard?tab=support&msg=deleted')); exit; }
    }
    if ($action === 'mark_replied') {
        if (get_post_type($mid) == 'gb_message') { update_post_meta($mid, '_gb_responded_date', current_time('mysql')); wp_redirect(home_url('/manager-dashboard?tab=support&action=view_message&id='.$mid.'&msg=replied')); exit; }
    }
    /*
     * Helpdesk tickets, from the Helpdesk list or the message page. Handled
     * here, before the page is drawn, so the Needs you count on the page that
     * follows already agrees. Replying resolves a ticket by itself (see
     * gb_message_reply_resolves_ticket); these are for closing one without a
     * reply, and for putting one back.
     */
    if ($action === 'resolve_ticket' || $action === 'reopen_ticket') {
        if (get_post_type($mid) === 'gb_message') {
            update_post_meta($mid, '_gb_helpdesk_status', $action === 'resolve_ticket' ? 'resolved' : 'open');
            if ($action === 'reopen_ticket') {
                // A reply after this moment resolves it again.
                update_post_meta($mid, '_gb_helpdesk_reopened', current_time('mysql'));
            }
            $gb_flag = $action === 'resolve_ticket' ? 'ticket_resolved' : 'ticket_reopened';
            if (isset($_GET['back']) && $_GET['back'] === 'message') {
                $gb_to = add_query_arg(array_filter(['tab' => 'support', 'action' => 'view_message', 'id' => $mid, 'from' => (isset($_GET['from']) && $_GET['from'] === 'helpdesk') ? 'helpdesk' : '', 'msg' => $gb_flag]), home_url('/manager-dashboard'));
            } else {
                $gb_hd_status = isset($_GET['status']) && in_array($_GET['status'], ['active', 'resolved'], true) ? $_GET['status'] : 'active';
                $gb_to = add_query_arg(['tab' => 'helpdesk', 'status' => $gb_hd_status, 'msg' => $gb_flag], home_url('/manager-dashboard'));
            }
            wp_safe_redirect($gb_to); exit;
        }
    }
    if ($action === 'archive_message') {
        if (get_post_type($mid) == 'gb_message') { update_post_meta($mid, '_gb_archived', '1'); wp_redirect(home_url('/manager-dashboard?tab=support&msg=archived')); exit; }
    }
    if ($action === 'unarchive_message') {
        if (get_post_type($mid) == 'gb_message') { delete_post_meta($mid, '_gb_archived'); wp_redirect(home_url('/manager-dashboard?tab=support&view=archived&msg=unarchived')); exit; }
    }

    if ($action === 'toggle_service') {
        if (get_post_type($mid) === 'gb_service') {
            $target_state = isset($_GET['state']) ? sanitize_key(wp_unslash($_GET['state'])) : 'draft';
            if (!in_array($target_state, ['publish', 'draft'], true)) {
                $target_state = 'draft';
            }

            wp_update_post([
                'ID' => $mid,
                'post_status' => $target_state,
            ]);

            $sync_state = 'ok';
            $sync_msg = '';
            if (function_exists('gb_sync_service_to_stripe_product')) {
                $sync = gb_sync_service_to_stripe_product($mid, true);
                if (is_wp_error($sync)) {
                    $sync_state = 'error';
                    $sync_msg = $sync->get_error_message();
                }
            }

            wp_redirect(add_query_arg([
                'tab' => 'services',
                'msg' => 'saved',
                'stripe_sync' => $sync_state,
                'stripe_sync_msg' => $sync_msg,
            ], home_url('/manager-dashboard'))); exit;
        }
    }

    if ($action === 'sync_service_product') {
        if (get_post_type($mid) === 'gb_service') {
            $sync_state = 'ok';
            $sync_msg = '';
            if (function_exists('gb_sync_service_to_stripe_product')) {
                $sync = gb_sync_service_to_stripe_product($mid, true);
                if (is_wp_error($sync)) {
                    $sync_state = 'error';
                    $sync_msg = $sync->get_error_message();
                }
            }

            wp_redirect(add_query_arg([
                'tab' => 'services',
                'msg' => 'saved',
                'stripe_sync' => $sync_state,
                'stripe_sync_msg' => $sync_msg,
            ], home_url('/manager-dashboard'))); exit;
        }
    }

    // Unified delete: eco products, services, bookings, cleaners, blog posts, pages.
    if ($action === 'delete_entity') {
        $type_to_tab = [
            'gb_service'     => 'services',
            'gb_eco_product' => 'eco-products',
            'gb_booking'     => 'bookings',
            'gb_cleaner'     => 'cleaners',
            'post'           => 'blog',
            'page'           => 'pages',
        ];
        $ptype = get_post_type($mid);
        if ($mid && isset($type_to_tab[$ptype])) {
            // Bookings represent a "cancelled" appointment using the 'trash'
            // post status, and the bookings list intentionally shows trashed
            // (cancelled) rows. That means wp_trash_post() is a no-op on an
            // already-cancelled booking and never removes it — so "Delete"
            // appeared to do nothing for confirmed, pending OR cancelled
            // bookings. Permanently delete bookings so they actually disappear.
            if ($ptype === 'gb_booking') {
                // A paid booking that is still on must be cancelled first, so
                // the customer is refunded and told (inc/refunds.php). Deleting
                // it outright would skip both, and Stripe could no longer match
                // a later refund to it.
                if (get_post_status($mid) !== 'trash' && get_post_meta($mid, '_gb_payment_status', true) === 'paid') {
                    wp_redirect(home_url('/manager-dashboard?tab=bookings&action=edit&id=' . $mid . '&msg=cancel_first')); exit;
                }
                wp_delete_post($mid, true);
            } else {
                wp_trash_post($mid);
            }
            wp_redirect(home_url('/manager-dashboard?tab=' . $type_to_tab[$ptype] . '&msg=deleted')); exit;
        }
        wp_redirect(home_url('/manager-dashboard?msg=delete_failed')); exit;
    }
}

// 4. APPROVE CLEANER
if (isset($_GET['approve_cleaner']) && (in_array('gb_manager', (array) $current_user->roles, true) || current_user_can('administrator'))) {
    $cleaner_id = intval($_GET['approve_cleaner']);
    if (!isset($_GET['_wpnonce']) || !wp_verify_nonce($_GET['_wpnonce'], 'gb_manager_action_approve_cleaner_' . $cleaner_id)) {
        wp_die('Security check failed.');
    }

    $cleaner_id = intval($_GET['approve_cleaner']);
    if (get_post_type($cleaner_id) === 'gb_cleaner') {
        // Hard block: cannot go live until DBS + ID docs, phone, two references
        // and the signed terms are all present. Proof of address is no longer
        // required (see gb_cleaner_verification_missing()).
        // The same gate as the edit form: nothing goes live on the quick link
        // that the team has not ticked as checked.
        $missing = function_exists('gb_cleaner_approval_blockers') ? gb_cleaner_approval_blockers($cleaner_id) : array('Checks');
        if (!empty($missing)) {
            wp_redirect(home_url('/manager-dashboard?tab=cleaners&action=edit&id=' . $cleaner_id . '&msg=incomplete')); exit;
        }
        wp_update_post(array('ID' => $cleaner_id, 'post_status' => 'publish'));
        gb_sync_cleaner_verification_state($cleaner_id, 'publish');
        if (function_exists('gb_record_dbs_details_at_approval')) { gb_record_dbs_details_at_approval($cleaner_id); }
        gb_purge_cleaner_verification_documents($cleaner_id);
        wp_redirect(home_url('/manager-dashboard?tab=cleaners&msg=approved')); exit;
    }
}
?>

<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manager OS | <?php bloginfo('name'); ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <?php wp_head(); ?>
    
    <style>
        html { margin-top: 0 !important; }
        /* Buttons in this dashboard set display:inline-flex, which beats the
           [hidden] attribute's default display:none — so "Remove" buttons kept
           showing on rows with nothing to remove, in Settings > Documents as
           well as Eco Products. One guard covers every tab. */
        [hidden] { display: none !important; }
        body { margin: 0; font-family: 'Inter', sans-serif; background: #f8fafc; color: #334155; padding: 0; overflow-x: hidden; }
        .gb-app { display: flex; min-height: 100vh; width: 100%; }
        .gb-sidebar { width: 260px; background: #0f172a; padding: 30px 0; display: flex; flex-direction: column; position: fixed; height: 100vh; z-index: 100; top:0; left:0; border-right: 1px solid rgba(255,255,255,0.05); }
        .gb-main { margin-left: 260px; flex-grow: 1; padding: 40px 5%; width: calc(100% - 260px); box-sizing: border-box; }
        .gb-brand { padding: 0 30px 40px; display: flex; align-items: center; }
        .gb-logo-wrapper { background: #ffffff; padding: 12px 15px; border-radius: 12px; box-shadow: 0 4px 10px rgba(0,0,0,0.1); display: flex; justify-content: center; align-items: center; width: 100%; box-sizing: border-box; }
        .gb-logo-img { max-width: 100%; height: auto; display: block; }
        .gb-nav-item { display: flex; align-items: center; gap: 14px; padding: 14px 30px; color: #94a3b8; text-decoration: none; font-size: 14px; font-weight: 600; transition: all 0.2s; border-left: 3px solid transparent; }
        .gb-nav-item:hover { color: white; background: rgba(255,255,255,0.03); }
        .gb-nav-item.active { color: #10b981; background: rgba(16, 185, 129, 0.1); border-left-color: #10b981; }
        .gb-nav-item .dashicons { font-size: 18px; width: 18px; height: 18px; }
        /* The menu grew taller than a laptop screen (Reviews was the one too
           many) and the sidebar is a fixed full-height column, so Log Out
           was pushed off the bottom with no way to reach it. The links now
           scroll in their own area and Log Out stays pinned at the foot. */
        .gb-nav-scroll { flex: 1 1 auto; min-height: 0; overflow-y: auto; scrollbar-width: thin; scrollbar-color: rgba(255,255,255,0.15) transparent; }
        .gb-nav-logout { flex: 0 0 auto; border-top: 1px solid rgba(255,255,255,0.08); margin-top: 8px; }
        @media (max-height: 820px) {
            .gb-brand { padding-bottom: 20px; }
            .gb-sidebar { padding-top: 20px; padding-bottom: 10px; }
            .gb-nav-item { padding-top: 10px; padding-bottom: 10px; }
        }
        .gb-title { font-size: 28px; font-weight: 800; color: #0f172a; margin: 0; letter-spacing: -0.5px; }
        .gb-card { background: white; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 1px 3px rgba(0,0,0,0.05); padding: 24px; }
        /* The Manager OS card (gb-os-card), for every tab. Its rules used to
           live only in the Cleaners tab, so a card on any other screen had
           no header or body spacing. Same values as there. */
        .gb-os-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; margin-bottom: 24px; box-shadow: 0 1px 2px rgba(0,0,0,0.03); }
        .gb-os-head { border-bottom: 1px solid #f1f5f9; background: #fff; }
        .gb-os-head-content { padding: 12px 20px; display: flex; align-items: center; justify-content: space-between; }
        .gb-os-title { font-weight: 800; font-size: 10px; text-transform: uppercase; color: #64748b; letter-spacing: 0.6px; display: flex; align-items: center; gap: 8px; }
        .gb-os-title .dashicons { font-size: 16px; width: 16px; height: 16px; color: #2e7d32; }
        .gb-os-body { padding: 20px; }
        /* Status pills, for every tab (these too were only in the Cleaners tab). */
        .pill-active { background: #dcfce7; color: #166534; padding: 3px 8px; border-radius: 4px; font-weight: 800; font-size: 9px; text-transform: uppercase; }
        .pill-trial { background: #fffbeb; color: #92400e; padding: 3px 8px; border-radius: 4px; font-weight: 800; font-size: 9px; text-transform: uppercase; }
        /* MOBILE
           The sidebar used to be display:none below 1024px, which left the
           dashboard with no navigation at all on a phone — every tab was
           unreachable once you were in one. It is now a slide-in drawer
           driven by a top bar, reusing the same nav markup. */
        .gb-mobile-bar { display: none; }
        .gb-sidebar-backdrop { display: none; }

        /* ---- Needs you: notification centre --------------------------------
           A button in the sidebar (a bell in the phone top bar) with a count,
           opening a panel from the right. Kept off the dashboard itself so a
           busy day never pushes everything else down the page. */
        /* The Needs you button sits next to View Live Site on the dashboard. */
        .gb-needs-btn { display: inline-flex; align-items: center; gap: 8px; height: 40px; padding: 0 16px !important; background: #fff; color: #0f172a; border: 1px solid #dbe3ec; border-radius: 8px; font-family: inherit; font-size: 12px; font-weight: 700; line-height: 1; box-sizing: border-box; cursor: pointer; }
        .gb-needs-btn:hover { background: #f8fafc; border-color: #cbd5e1; }
        .gb-needs-btn .dashicons { font-size: 16px; width: 16px; height: 16px; color: #2e7d32; }
        .gb-needs-btn .gb-nav-count { margin-left: 2px; }
        button.gb-nav-item.gb-nav-needs { width: 100%; background: none; border-top: 0; border-right: 0; border-bottom: 0; font-family: inherit; line-height: inherit; text-align: left; cursor: pointer; }
        .gb-mobile-needs { position: relative; display: none; }
        /* On a phone the two dashboard buttons sit side by side, equal width. */
        @media (max-width: 760px) {
            .gb-main .gb-os-header .gb-os-header-actions { display: flex !important; flex-wrap: nowrap; gap: 10px; width: 100%; }
            .gb-main .gb-os-header .gb-os-header-actions > * { flex: 1 1 0 !important; width: auto !important; min-width: 0; justify-content: center; margin: 0 !important; }
        }
        .gb-nav-count { margin-left: auto; background: #f59e0b; color: #0f172a; font-size: 11px; font-weight: 800; line-height: 1; padding: 4px 8px; border-radius: 999px; }
                .gb-needs-backdrop { position: fixed; inset: 0; z-index: 480; background: rgba(15,23,42,.45); opacity: 0; pointer-events: none; transition: opacity .2s ease; }
        .gb-needs-backdrop.is-open { opacity: 1; pointer-events: auto; }
        .gb-needs-panel { position: fixed; top: 0; right: 0; bottom: 0; z-index: 490; width: 440px; max-width: 100vw; background: #fff; box-shadow: -12px 0 40px rgba(15,23,42,.18); display: flex; flex-direction: column; transform: translateX(100%); visibility: hidden; transition: transform .25s ease, visibility 0s linear .25s; }
        .gb-needs-panel.is-open { transform: translateX(0); visibility: visible; transition: transform .25s ease, visibility 0s linear 0s; }
        .gb-needs-head { display: flex; align-items: center; gap: 10px; padding: 18px 20px; border-bottom: 1px solid #e2e8f0; }
        .gb-needs-head h2 { margin: 0; font-size: 17px; font-weight: 800; color: #0f172a; }
        .gb-needs-head p { margin: 2px 0 0; font-size: 12.5px; color: #64748b; }
        .gb-needs-close { margin-left: auto; width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; color: #334155; cursor: pointer; }
        .gb-needs-body { flex: 1 1 auto; overflow-y: auto; overscroll-behavior: contain; }
        /* Needs you rows: the name and a short status on one line, one main
           action, and a "More" menu for the rest, so a long day is a list
           to read rather than a wall of buttons. */
        .gb-todo-notice { margin: 0; padding: 10px 20px; background: #f0fdf4; color: #166534; font-size: 13px; font-weight: 600; }
        .gb-todo-intro { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 20px 0; font-size: 12.5px; color: #64748b; }
        .gb-todo-intro form { margin: 0; flex: 0 0 auto; }
        .gb-todo-link { background: none; border: 0; padding: 4px 0; font-family: inherit; font-size: 12.5px; font-weight: 700; color: #2e7d32; cursor: pointer; }
        .gb-todo-link:hover { text-decoration: underline; }
        .gb-todo-group + .gb-todo-group { border-top: 1px solid #e2e8f0; }
        .gb-todo-group-head { display: flex; align-items: center; gap: 6px; padding: 12px 20px 2px; font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b; }
        .gb-todo-group-head .dashicons { font-size: 14px; width: 14px; height: 14px; color: #2e7d32; }
        .gb-todo-count { background: #f1f5f9; color: #334155; border-radius: 20px; padding: 1px 7px; font-size: 10.5px; letter-spacing: 0; }
        .gb-todo-row { display: flex; align-items: center; gap: 10px; padding: 7px 20px; }
        .gb-todo-row + .gb-todo-row, .gb-todo-more > .gb-todo-row { border-top: 1px solid #f1f5f9; }
        .gb-todo-group > .gb-todo-row:last-child { padding-bottom: 12px; }
        .gb-todo-text { flex: 1 1 auto; min-width: 0; font-size: 13px; color: #64748b; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .gb-todo-text strong { color: #0f172a; font-weight: 700; }
        /* The Needs you page (template-parts/dashboard/tab-needs.php): one standard table per section. */
        .gb-needs-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin: 0 0 16px; font-size: 13px; color: #64748b; }
        .gb-needs-tabs { margin-bottom: 20px; flex-wrap: wrap; overflow: visible !important; }
        .gb-needs-tabs .btn-os { white-space: nowrap; }
        .gb-needs-section { margin-bottom: 20px; }
        .gb-needs-section-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding: 12px 20px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b; }
        .gb-needs-section-head .gb-os-title { display: flex; align-items: center; gap: 8px; }
        .gb-needs-section-head .dashicons { color: #2e7d32; }
        .gb-inline-form { display: inline-flex; margin: 0; }
        .gb-needs-table td { vertical-align: middle; }
        /* The section card lets the ⋯ menu spill out, so round the header row itself. */
        .gb-os-card.gb-needs-section { overflow: visible; }
        .gb-needs-section > .gb-needs-table:first-child thead th:first-child { border-top-left-radius: 12px; }
        .gb-needs-section > .gb-needs-table:first-child thead th:last-child { border-top-right-radius: 12px; }
        /* Buttons start at the same place on every row, ⋯ last. */
        .gb-needs-table .gb-row-actions { flex-wrap: nowrap !important; align-items: center; justify-content: flex-start !important; }
        .gb-needs-table td.gb-cell-actions { white-space: nowrap; }
        /* Same column widths on every tab, so switching tabs nothing jumps. */
        @media (min-width: 721px) {
            .gb-needs-table { table-layout: fixed; width: 100%; }
            .gb-needs-table .gb-col-name { width: 190px; }
            .gb-needs-table .gb-col-contact { width: 240px; }
            .gb-needs-table .gb-col-handling { width: 120px; }
            .gb-needs-table .gb-col-actions { width: 250px; }
            .gb-needs-table td.gb-cell-contact a { display: inline-block; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; vertical-align: top; }
        }
        .gb-needs-more > summary.gb-row-btn { width: auto; height: auto; padding: 7px 9px !important; align-self: stretch; }
        .gb-needs-more > summary .dashicons { font-size: 14px; width: 14px; height: 14px; line-height: 1; }
        .gb-needs-more .gb-inline-form { display: block; }
        @media (max-width: 720px) {
            .gb-main table.gb-table-cards td.gb-cell-actions .gb-needs-more { flex: 0 0 auto; }
            .gb-main table.gb-table-cards td.gb-cell-actions .gb-needs-more > summary { min-height: 40px; padding: 0 14px !important; }
            .gb-main table.gb-table-cards td.gb-cell-actions .gb-todo-menu-list button { min-height: 0; justify-content: flex-start; }
        }
        .gb-needs-table tr.gb-needs-warn td.gb-cell-main strong { color: #92400e; }
        .gb-needs-table tr.gb-needs-ok td.gb-cell-main strong { color: #166534; }
        .gb-needs-notice .gb-os-body { color: #166534; font-weight: 600; }
        /* The Needs you page has room for the whole sentence; the panel keeps it to two lines. */
        .gb-needs-page .gb-todo-text { display: block; -webkit-line-clamp: unset; overflow: visible; }
        @media (max-width: 640px) {
            .gb-needs-page .gb-todo-row { flex-wrap: wrap; padding: 12px 16px; }
            .gb-needs-page .gb-todo-text { flex-basis: 100%; }
            .gb-needs-page .gb-todo-actions { margin-left: auto; }
        }
        .gb-todo-sep { margin: 0 5px; color: #cbd5e1; }
        .gb-todo-handling { display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: 10.5px; font-weight: 700; white-space: nowrap; vertical-align: 1px; }
        .gb-todo-ok .gb-todo-text strong { color: #166534; }
        .gb-todo-warn .gb-todo-text strong { color: #92400e; }
        .gb-todo-actions { display: flex; align-items: center; gap: 6px; flex: 0 0 auto; }
        .gb-todo-actions form { margin: 0; display: flex; }
        .gb-needs-panel .gb-todo-main, .gb-main .gb-todo-main { min-width: 72px; justify-content: center; height: 34px !important; padding: 0 12px !important; font-family: inherit; font-size: 12px !important; line-height: 1; white-space: nowrap; box-sizing: border-box; }
        .gb-todo-menu { position: relative; }
        .gb-todo-menu > summary { list-style: none; width: 34px; height: 34px; padding: 0 !important; justify-content: center; box-sizing: border-box; color: #64748b; }
        .gb-todo-menu > summary::-webkit-details-marker { display: none; }
        .gb-todo-menu > summary .dashicons { font-size: 18px; width: 18px; height: 18px; }
        .gb-todo-menu[open] > summary { background: #f1f5f9; border-color: #cbd5e1; }
        .gb-todo-menu-list { position: absolute; right: 0; top: calc(100% + 4px); z-index: 5; min-width: 190px; padding: 4px; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; box-shadow: 0 12px 30px rgba(15,23,42,.14); }
        .gb-todo-menu-list form { margin: 0; }
        .gb-todo-menu-item { display: block; width: 100%; padding: 9px 12px; background: none; border: 0; border-radius: 7px; font-family: inherit; font-size: 13px; font-weight: 600; color: #334155; text-align: left; text-decoration: none; cursor: pointer; box-sizing: border-box; }
        .gb-todo-menu-item:hover, .gb-todo-menu-item:focus-visible { background: #f8fafc; color: #0f172a; }
        .gb-todo-more > summary, .gb-todo-showall { display: inline-block; list-style: none; cursor: pointer; padding: 4px 20px 12px; font-size: 12.5px; font-weight: 700; color: #2e7d32; text-decoration: none; }
        .gb-todo-more > summary::-webkit-details-marker { display: none; }
        .gb-todo-more > summary:hover, .gb-todo-showall:hover { text-decoration: underline; }
        .gb-todo-more .gb-more-less, .gb-todo-more[open] .gb-more-show { display: none; }
        .gb-todo-more[open] .gb-more-less { display: inline; }
        .gb-todo-empty { padding: 16px 20px; font-size: 13.5px; color: #64748b; }
        .gb-todo-history { padding: 14px 20px; border-top: 1px solid #e2e8f0; font-size: 12.5px; color: #64748b; }
        /* Same slate chevron as the Manager OS accordions (.gb-acc), not the browser's triangle. */
        .gb-todo-history > summary { cursor: pointer; font-weight: 700; color: #334155; list-style: none; display: flex; align-items: center; gap: 10px; }
        .gb-todo-history > summary::-webkit-details-marker { display: none; }
        .gb-todo-history > summary::before { content: ""; flex: 0 0 auto; width: 7px; height: 7px; border-right: 2px solid #64748b; border-bottom: 2px solid #64748b; transform: rotate(-45deg); transition: transform .15s ease; }
        .gb-todo-history[open] > summary::before { transform: rotate(45deg); }
        /* On the Needs you page the history sits in its own card, so no divider line above it. */
        .gb-needs-history-card .gb-os-body { padding: 16px 20px; }
        .gb-needs-history-card .gb-todo-history { border-top: 0; padding: 0; }
        .gb-todo-history p { font-size: 12px; margin: 8px 0; }
        .gb-todo-history ol { padding-left: 20px; margin: 0; font-size: 12px; }
        .gb-todo-history li { margin-bottom: 10px; overflow-wrap: anywhere; }
        @media (max-width: 640px) {
            .gb-todo-row { padding: 8px 16px; }
            .gb-todo-group-head, .gb-todo-intro { padding-left: 16px; padding-right: 16px; }
            .gb-needs-panel .gb-todo-main { height: 38px !important; }
            .gb-todo-menu > summary { width: 38px; height: 38px; }
        }

        @media (max-width: 1024px) {
            .gb-mobile-title { margin-left: auto; }
        }

        @media (max-width: 1024px) {
            .gb-main { margin-left: 0; width: 100%; padding: 20px; padding-top: 84px; }

            .gb-mobile-bar {
                display: flex; align-items: center; gap: 14px;
                position: fixed; top: 0; left: 0; right: 0; z-index: 300;
                height: 64px; padding: 0 16px; box-sizing: border-box;
                background: #0f172a; border-bottom: 1px solid rgba(255,255,255,.08);
            }
            .gb-mobile-bar img { height: 30px; width: auto; display: block; background: #fff; padding: 5px 8px; border-radius: 7px; }
            .gb-mobile-title { color: #e2e8f0; font-size: 14px; font-weight: 700; margin-left: auto; text-transform: capitalize; }
            .gb-mobile-needs {
                display: inline-flex; align-items: center; justify-content: center; gap: 4px;
                height: 42px; min-width: 42px; padding: 0 10px; box-sizing: border-box;
                background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.16);
                border-radius: 9px; color: #fff; cursor: pointer;
            }
            .gb-mobile-needs .dashicons { font-size: 20px; width: 20px; height: 20px; }
            .gb-mobile-needs .gb-nav-count { margin-left: 0; }
            .gb-menu-btn {
                display: inline-flex; align-items: center; justify-content: center;
                width: 42px; height: 42px; flex: 0 0 42px; padding: 0;
                background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.16);
                border-radius: 9px; color: #fff; cursor: pointer;
            }
            .gb-menu-btn .dashicons { font-size: 22px; width: 22px; height: 22px; }

            /* Closed, the drawer is only slid off screen, so its links were
               still reachable with Tab: keyboard focus vanished into a menu
               nobody could see. visibility:hidden takes them out of the tab
               order and away from screen readers. It switches after the slide
               when closing and at once when opening, so the animation runs
               both ways. */
            .gb-sidebar {
                display: flex; width: 280px; max-width: 86vw; z-index: 400;
                transform: translateX(-100%); visibility: hidden;
                transition: transform .25s ease, visibility 0s linear .25s;
                overflow-y: auto; padding-top: 20px;
            }
            .gb-sidebar.is-open {
                transform: translateX(0); visibility: visible;
                transition: transform .25s ease, visibility 0s linear 0s;
            }
            .gb-sidebar-backdrop {
                display: block; position: fixed; inset: 0; z-index: 350;
                background: rgba(15,23,42,.55); opacity: 0; pointer-events: none;
                transition: opacity .25s ease;
            }
            .gb-sidebar-backdrop.is-open { opacity: 1; pointer-events: auto; }
            .gb-nav-item { padding: 13px 24px; }
            /* In the phone drawer the whole menu scrolls as one, with Log Out
               at the end of the list. Pinned to the foot, it sat over
               Settings on an ordinary phone. */
            .gb-nav-scroll { flex: 0 0 auto; overflow: visible; }
            .gb-nav-logout { margin-top: 4px; }
            .gb-brand { padding-bottom: 20px; }

            /* Stop any single wide child forcing the whole page sideways. */
            .gb-app, .gb-main { max-width: 100vw; overflow-x: hidden; }
        }

        @media (max-width: 760px) {
            .gb-main { padding: 16px; padding-top: 80px; }

            /* Page headers: title and action button stack instead of squashing
               the button into two words per line. */
            .gb-main .gb-edit-header,
            .gb-main .gb-services-header,
            .gb-main .gb-support-header,
            .gb-main .gb-builder-header,
            .gb-main .booking-controls,
            .gb-main .gb-header,
            .gb-main .gb-eco-toolbar,
            .gb-main .gb-services-toolbar {
                display: flex !important;
                flex-direction: column !important;
                align-items: stretch !important;
                gap: 14px !important;
            }
            .gb-main .gb-edit-header > *, .gb-main .gb-eco-toolbar > * { min-width: 0; }
            .gb-main .gb-edit-header button,
            .gb-main .gb-edit-header .gb-header-btn,
            .gb-main .gb-eco-primary,
            .gb-main .gb-btn-primary-os {
                width: 100%; justify-content: center; white-space: nowrap;
            }
            .gb-main .gb-title { font-size: 22px !important; }

            /* Two-column form rows are laid out with inline grid styles all over
               these tabs; collapse them rather than editing every template. */
            .gb-main [style*="grid-template-columns"] { grid-template-columns: minmax(0, 1fr) !important; }
            .gb-main .gb-link-row { display: block !important; }

            /* The rule above only reaches INLINE grid styles. These layouts are
               defined in each tab's stylesheet with a fixed second column
               (1fr 320px, 280px 1fr, and so on), so they never collapsed and
               forced the panel sideways - which is how the page builder's
               image field ended up overlapping its own buttons. */
            .gb-main .gb-blog-layout,
            .gb-main .gb-builder-layout,
            .gb-main .gb-os-grid,
            .gb-main .gb-settings-shell,
            .gb-main .gb-support-grid,
            .gb-main .gb-grid-overview,
            .gb-main .gb-quick-action-grid,
            .gb-main .gb-media-field {
                /* minmax(0, 1fr), not 1fr: a plain 1fr column still grows to
                   fit the widest table inside it, which pushed the cleaner
                   editor 500px off the side of a phone. */
                grid-template-columns: minmax(0, 1fr) !important;
            }

            /* Media picker: stack the field, let its buttons wrap instead of
               being squeezed, and cap the preview so it cannot dominate. */
            .gb-main .gb-media-toolbar { flex-wrap: wrap !important; }
            .gb-main .gb-media-input-row { flex: 1 1 100% !important; }
            .gb-main .gb-media-actions { width: 100%; }
            .gb-main .gb-media-actions .gb-btn-small-os { flex: 1 1 0; justify-content: center; }
            .gb-main .gb-media-preview { max-height: 180px; }
            .gb-main .gb-media-preview.is-empty { min-height: 0; height: 88px; }
            .gb-main .gb-media-preview img { max-height: 180px; object-fit: contain; }

            /* Tables scroll via .gb-table-scroll rather than display:block on
               the table itself, which detaches thead from tbody and misaligns
               every column. */

            .gb-card, .gb-config-card, .gb-editor-section { padding: 16px !important; }

            /* iOS zooms the page in on focus for any input under 16px. */
            .gb-main input, .gb-main select, .gb-main textarea { font-size: 16px !important; }

            .gb-eco-cards { grid-template-columns: 1fr !important; }
            .gb-settings-shell, .gb-settings-layout { display: block !important; }
        }
    </style>
</head>
<body>

<?php
// Everything waiting on the team, for the Needs you panel (inc/manager-ui.php).
$gb_todo   = function_exists('gb_manager_todo_items') ? gb_manager_todo_items() : [];
$gb_todo_n = count($gb_todo);
?>
<div class="gb-app">
    <header class="gb-mobile-bar">
        <button type="button" class="gb-menu-btn" id="gb-menu-btn" aria-label="Open menu" aria-expanded="false" aria-controls="gb-sidebar">
            <span class="dashicons dashicons-menu" aria-hidden="true"></span>
        </button>
        <img src="https://thegreenbroom.uk/wp-content/uploads/2025/12/tgb-main-logo.png" alt="Green Broom">
        <span class="gb-mobile-title"><?php echo esc_html(function_exists('gb_os_tab_label') ? gb_os_tab_label(($tab === 'support' && isset($_GET['from']) && $_GET['from'] === 'helpdesk') ? 'helpdesk' : $tab) : str_replace('-', ' ', $tab)); ?></span>
        <?php
        // Needs you from a phone: the slide-out panel on the Dashboard, the
        // Needs you page from anywhere else.
        $gb_on_dash = in_array($tab, ['overview', 'dashboard'], true);
        $gb_bell_label = 'Needs you' . ($gb_todo_n ? ', ' . $gb_todo_n . ' waiting' : '');
        ?>
        <?php if ($gb_on_dash): ?>
            <button type="button" class="gb-mobile-needs" data-needs-open aria-controls="gb-needs-panel" aria-expanded="false" aria-label="<?php echo esc_attr($gb_bell_label); ?>">
        <?php else: ?>
            <a href="?tab=needs" class="gb-mobile-needs" aria-label="<?php echo esc_attr($gb_bell_label); ?>"<?php echo $tab === 'needs' ? ' aria-current="page"' : ''; ?>>
        <?php endif; ?>
            <span class="dashicons dashicons-bell" aria-hidden="true"></span>
            <?php if ($gb_todo_n): ?><span class="gb-nav-count" aria-hidden="true"><?php echo (int) $gb_todo_n; ?></span><?php endif; ?>
        <?php echo $gb_on_dash ? '</button>' : '</a>'; ?>
    </header>
    <div class="gb-sidebar-backdrop" id="gb-sidebar-backdrop" hidden></div>

    <div class="gb-needs-backdrop" id="gb-needs-backdrop"></div>
    <aside class="gb-needs-panel" id="gb-needs-panel" role="dialog" aria-modal="true" aria-labelledby="gb-needs-title">
        <div class="gb-needs-head">
            <div>
                <h2 id="gb-needs-title">Needs you</h2>
                <p><?php echo $gb_todo_n ? (int) $gb_todo_n . ($gb_todo_n === 1 ? ' thing is' : ' things are') . ' waiting on you' : 'All clear'; ?></p>
            </div>
            <button type="button" class="gb-needs-close" data-needs-close aria-label="Close"><span class="dashicons dashicons-no-alt" aria-hidden="true"></span></button>
        </div>
        <div class="gb-needs-body">
            <?php if (function_exists('gb_render_manager_todo_list')) { gb_render_manager_todo_list($gb_todo); } ?>
        </div>
    </aside>

    <nav class="gb-sidebar" id="gb-sidebar">
        <div class="gb-brand">
            <div class="gb-logo-wrapper">
                <img src="https://thegreenbroom.uk/wp-content/uploads/2025/12/tgb-main-logo.png" alt="Green Broom" class="gb-logo-img">
            </div>
        </div>
        
        <div class="gb-nav-scroll">
        <a href="?tab=overview" class="gb-nav-item <?php echo $tab=='overview'||$tab=='dashboard'?'active':''; ?>"><span class="dashicons dashicons-dashboard"></span> Dashboard</a>
        <?php // The Needs you page: everything waiting, as a full page like the other tabs. ?>
        <a href="?tab=needs" class="gb-nav-item <?php echo $tab=='needs'?'active':''; ?>">
            <span class="dashicons dashicons-bell"></span> Needs you
            <?php if ($gb_todo_n): ?><span class="gb-nav-count"><?php echo (int) $gb_todo_n; ?><span class="screen-reader-text" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0);"> waiting</span></span><?php endif; ?>
        </a>
        <a href="?tab=analytics" class="gb-nav-item <?php echo $tab=='analytics'?'active':''; ?>"><span class="dashicons dashicons-chart-bar"></span> Analytics</a>
        <a href="?tab=bookings" class="gb-nav-item <?php echo $tab=='bookings'?'active':''; ?>"><span class="dashicons dashicons-calendar-alt"></span> Bookings</a>
        <a href="?tab=cleaners" class="gb-nav-item <?php echo $tab=='cleaners'?'active':''; ?>"><span class="dashicons dashicons-id"></span> Cleaners</a>
        <?php
        /* Reviews wait here for approval (inc/reviews.php). The badge is the
           number waiting, so a manager sees there is something to do from
           any tab. Spam is not counted: it never joins the queue. */
        $gb_pending_reviews = function_exists('gb_get_pending_review_count') ? gb_get_pending_review_count() : 0;
        ?>
        <a href="?tab=reviews" class="gb-nav-item <?php echo $tab=='reviews'?'active':''; ?>">
            <span class="dashicons dashicons-star-filled"></span> Reviews
            <?php if ($gb_pending_reviews > 0): ?>
                <span class="gb-nav-badge" style="margin-left:auto; background:#f59e0b; color:#0f172a; font-size:11px; font-weight:800; line-height:1; padding:4px 8px; border-radius:999px;" title="<?php echo esc_attr($gb_pending_reviews . ' waiting for approval'); ?>"><?php echo (int) $gb_pending_reviews; ?><span class="screen-reader-text" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0);"> waiting for approval</span></span>
            <?php endif; ?>
        </a>
        <a href="?tab=members" class="gb-nav-item <?php echo $tab=='members'?'active':''; ?>"><span class="dashicons dashicons-groups"></span> Members</a>
        <a href="?tab=pages" class="gb-nav-item <?php echo $tab=='pages'?'active':''; ?>"><span class="dashicons dashicons-welcome-write-blog"></span> Content</a>
        <a href="?tab=eco-products" class="gb-nav-item <?php echo $tab=='eco-products'?'active':''; ?>"><span class="dashicons dashicons-carrot"></span> Eco Products</a>
        <a href="?tab=blog" class="gb-nav-item <?php echo $tab=='blog'?'active':''; ?>"><span class="dashicons dashicons-edit"></span> Blog & SEO</a>
        <?php // A ticket opened from Helpdesk keeps Helpdesk lit, though it is shown by the Inbox page. ?>
        <?php $gb_nav_tab = ($tab === 'support' && isset($_GET['from']) && $_GET['from'] === 'helpdesk') ? 'helpdesk' : $tab; ?>
        <a href="?tab=support" class="gb-nav-item <?php echo $gb_nav_tab=='support'?'active':''; ?>"><span class="dashicons dashicons-email"></span> Inbox</a>
        <a href="?tab=helpdesk" class="gb-nav-item <?php echo $gb_nav_tab=='helpdesk'?'active':''; ?>">
            <span class="dashicons dashicons-editor-help"></span> Helpdesk
        </a>
        <a href="?tab=services" class="gb-nav-item <?php echo $tab=='services'?'active':''; ?>"><span class="dashicons dashicons-list-view"></span> Services</a>
        <a href="?tab=settings" class="gb-nav-item <?php echo $tab=='settings'?'active':''; ?>">
            <span class="dashicons dashicons-admin-generic"></span> Settings
        </a>
        </div>
        <a href="<?php echo esc_url(wp_logout_url(home_url())); ?>" class="gb-nav-item gb-nav-logout"><span class="dashicons dashicons-migrate"></span> Log Out</a>
    </nav>

    <main class="gb-main gb-tab-<?php echo esc_attr($tab); ?>">
        <?php
        /*
         * Email trouble is shown on every screen, not just Settings. The
         * outage on 29 September was only found because the person it
         * happened to said so; this is here so a manager sees it first.
         */
        $gb_mail_flag = function_exists('gb_outbox_needs_attention') ? gb_outbox_needs_attention() : ['any' => false];
        if (!empty($gb_mail_flag['any'])):
            $gb_mail_bits = [];
            if (!empty($gb_mail_flag['brevo_down'])) { $gb_mail_bits[] = 'Brevo is refusing the site'; }
            if (!empty($gb_mail_flag['backup_down'])) { $gb_mail_bits[] = 'the backup mailbox will not sign in'; }
            if (!empty($gb_mail_flag['brevo_limited'])) { $gb_mail_bits[] = 'Brevo cannot send everything it should'; }
            if (!empty($gb_mail_flag['dead'])) { $gb_mail_bits[] = (int) $gb_mail_flag['dead'] . ' email' . ((int) $gb_mail_flag['dead'] === 1 ? '' : 's') . ' not delivered'; }
            if (!empty($gb_mail_flag['retrying'])) { $gb_mail_bits[] = (int) $gb_mail_flag['retrying'] . ' waiting to retry'; }
            ?>
            <div class="gb-card" style="margin-bottom:20px; padding:14px 16px; background:#fffbeb; border-color:#fde68a; color:#92400e; display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px;">
                <span><strong>Email needs a look:</strong> <?php echo esc_html(ucfirst(implode(', ', $gb_mail_bits))); ?>.</span>
                <a href="<?php echo esc_url(function_exists('gb_get_manager_settings_url') ? gb_get_manager_settings_url(['section' => 'email']) : home_url('/manager-dashboard/?tab=settings&section=email')); ?>" class="gb-btn-small-os">Open email health</a>
            </div>
        <?php endif; ?>
        <?php if($msg == 'security_refresh' && $tab !== 'blog'): ?><div class="gb-card" style="margin-bottom: 20px; background:#fffbeb; border-color:#fde68a; color:#92400e; padding:15px;">That page had been open too long to save safely, so nothing was changed. Make the edit again and press Save. It will go through this time.</div><?php endif; ?>
        <?php if($msg == 'saved'): ?><div class="gb-card" style="margin-bottom: 20px; background:#f0fdf4; border-color:#dcfce7; color:#166534; padding:15px;">✅ Saved successfully.</div><?php endif; ?>
        <?php if($msg == 'verified_by_hand'): ?><div class="gb-card" style="margin-bottom: 20px; background:#f0fdf4; border-color:#dcfce7; color:#166534; padding:15px;">✅ Account verified by hand. They can sign in and carry on now.</div><?php endif; ?>
        <?php if($msg == 'synced_all'):
            $gb_n_checked = isset($_GET['checked']) ? absint($_GET['checked']) : 0;
            $gb_n_failed  = isset($_GET['failed']) ? absint($_GET['failed']) : 0;
            $gb_n_capped  = !empty($_GET['capped']); ?>
            <div class="gb-card" style="margin-bottom: 20px; padding:15px; <?php echo $gb_n_failed ? 'background:#fffbeb; border-color:#fde68a; color:#92400e;' : 'background:#f0fdf4; border-color:#dcfce7; color:#166534;'; ?>">
                Checked <strong><?php echo (int) $gb_n_checked; ?></strong> <?php echo $gb_n_checked === 1 ? 'membership' : 'memberships'; ?> against Stripe.
                <?php if ($gb_n_failed): ?>
                    <strong><?php echo (int) $gb_n_failed; ?></strong> could not be read &mdash; those rows still show what we had before.
                <?php endif; ?>
                <?php if ($gb_n_capped): ?>
                    More were found than one run checks; press it again to continue.
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if($msg == 'synced'): ?>
            <div class="gb-card" style="margin-bottom: 20px; background:#f0fdf4; border-color:#dcfce7; color:#166534; padding:15px;">
                ✅ Asked Stripe again, and applied what it said.
                <?php $gb_sync_detail = isset($_GET['detail']) ? sanitize_text_field(rawurldecode(wp_unslash($_GET['detail']))) : ''; ?>
                <?php if ($gb_sync_detail !== ''): ?>
                    <br><span style="font-family:ui-monospace, SFMono-Regular, Menlo, monospace; font-size:12.5px; color:#166534;">Stripe returned: <?php echo esc_html($gb_sync_detail); ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <?php if($msg == 'sync_failed'): ?><div class="gb-card" style="margin-bottom: 20px; background:#fef2f2; border-color:#fecaca; color:#991b1b; padding:15px;">Could not read that subscription from Stripe: <?php echo esc_html(isset($_GET['detail']) ? sanitize_text_field(rawurldecode(wp_unslash($_GET['detail']))) : 'no reason given'); ?></div><?php endif; ?>
        <?php if($msg == 'approved'): ?><div class="gb-card" style="margin-bottom: 20px; background:#f0fdf4; border-color:#dcfce7; color:#166534; padding:15px;">✅ Cleaner approved.</div><?php endif; ?>
        <?php if($msg == 'deleted'): ?><div class="gb-card" style="margin-bottom: 20px; background:#fef2f2; border-color:#fee2e2; color:#991b1b; padding:15px;">🗑️ Item deleted.</div><?php endif; ?>
        <?php if($msg == 'save_failed'): ?><div class="gb-card" style="margin-bottom: 20px; background:#fef2f2; border-color:#fee2e2; color:#991b1b; padding:15px;">⚠️ That could not be saved. Please check the title is filled in and try again.</div><?php endif; ?>

        <?php 
        $file = get_template_directory() . '/template-parts/dashboard/tab-' . $tab . '.php';
        if($tab == 'dashboard') $file = get_template_directory() . '/template-parts/dashboard/tab-overview.php';
        
        if (file_exists($file)) { 
            include $file; 
        } else { 
            echo '<div class="gb-os-card"><div class="gb-os-body">That page does not exist. <a href="?tab=overview">Back to the Dashboard</a></div></div>';
        }
        ?>

        <style id="gb-manager-unified-ui">
            /* Unified visual language for all manager tabs except Dashboard/Overview. */
            .gb-main:not(.gb-tab-overview) .gb-edit-header,
            .gb-main:not(.gb-tab-overview) .gb-services-header,
            .gb-main:not(.gb-tab-overview) .gb-support-header,
            .gb-main:not(.gb-tab-overview) .gb-builder-header,
            .gb-main:not(.gb-tab-overview) .booking-controls,
            .gb-main:not(.gb-tab-overview) .gb-header {
                display: flex !important;
                justify-content: space-between !important;
                align-items: flex-end !important;
                gap: 16px !important;
                margin-bottom: 24px !important;
                background: transparent !important;
                border: none !important;
                border-radius: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-title,
            .gb-main:not(.gb-tab-overview) .gb-edit-header h1,
            .gb-main:not(.gb-tab-overview) .gb-services-header h1,
            .gb-main:not(.gb-tab-overview) .gb-support-header h1,
            .gb-main:not(.gb-tab-overview) .gb-builder-header h1,
            .gb-main:not(.gb-tab-overview) .booking-controls h1,
            .gb-main:not(.gb-tab-overview) .gb-header h1 {
                margin: 0 !important;
                font-size: 28px !important;
                font-weight: 800 !important;
                color: #0f172a !important;
                letter-spacing: -0.6px !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-edit-header p,
            .gb-main:not(.gb-tab-overview) .gb-services-header p,
            .gb-main:not(.gb-tab-overview) .gb-support-header p,
            .gb-main:not(.gb-tab-overview) .gb-builder-header p,
            .gb-main:not(.gb-tab-overview) .booking-controls p,
            .gb-main:not(.gb-tab-overview) .gb-header p {
                margin: 6px 0 0 !important;
                color: #64748b !important;
                font-size: 14px !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-back-link {
                text-decoration: none !important;
                color: #2e7d32 !important;
                font-weight: 700 !important;
                font-size: 13px !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-btn-primary-os,
            .gb-main:not(.gb-tab-overview) .gb-header-btn,
            .gb-main:not(.gb-tab-overview) .gb-btn-small-os,
            .gb-main:not(.gb-tab-overview) .btn-os {
                border-radius: 8px !important;
                font-weight: 700 !important;
                text-decoration: none !important;
                transition: all 0.2s ease !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-btn-primary-os,
            .gb-main:not(.gb-tab-overview) .gb-header-btn {
                background: #2e7d32 !important;
                color: #ffffff !important;
                border: 1px solid #2e7d32 !important;
                height: 44px !important;
                padding: 0 20px !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                font-size: 13px !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-btn-primary-os:hover,
            .gb-main:not(.gb-tab-overview) .gb-header-btn:hover {
                background: #1b5e20 !important;
                border-color: #1b5e20 !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-btn-small-os,
            .gb-main:not(.gb-tab-overview) .btn-os {
                background: #ffffff !important;
                color: #334155 !important;
                border: 1px solid #e2e8f0 !important;
                padding: 9px 14px !important;
                font-size: 12px !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-btn-small-os:hover,
            .gb-main:not(.gb-tab-overview) .btn-os:hover {
                background: #f8fafc !important;
                border-color: #cbd5e1 !important;
            }

            .gb-main:not(.gb-tab-overview) .btn-os.active {
                background: #2e7d32 !important;
                color: #ffffff !important;
                border-color: #2e7d32 !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-card,
            .gb-main:not(.gb-tab-overview) .gb-os-card,
            .gb-main:not(.gb-tab-overview) .gb-panel,
            .gb-main:not(.gb-tab-overview) .gb-config-card,
            .gb-main:not(.gb-tab-overview) .gb-editor-section,
            .gb-main:not(.gb-tab-overview) .gb-nav-card,
            .gb-main:not(.gb-tab-overview) .gb-writer-card,
            .gb-main:not(.gb-tab-overview) .gb-log-box {
                border: 1px solid #e2e8f0 !important;
                border-radius: 12px !important;
                background: #ffffff !important;
                box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04) !important;
            }

            /* ONE TABLE DESIGN
               Every list in Manager OS (cleaners, bookings, inbox, helpdesk,
               members, blog, services, content, analytics) uses these rules,
               so a table looks the same wherever it appears. */
            .gb-main:not(.gb-tab-overview) table.gb-booking-table,
            .gb-main:not(.gb-tab-overview) table.gb-table,
            .gb-main:not(.gb-tab-overview) table.gb-table-os,
            .gb-main:not(.gb-tab-overview) table.gb-blog-table,
            .gb-main:not(.gb-tab-overview) table.gb-services-table,
            .gb-main:not(.gb-tab-overview) table.gb-support-table,
            .gb-main:not(.gb-tab-overview) table.gb-helpdesk-table,
            .gb-main:not(.gb-tab-overview) table.gb-an-table {
                width: 100% !important;
                border-collapse: collapse !important;
                background: #ffffff !important;
                font-size: 13.5px !important;
            }

            .gb-main:not(.gb-tab-overview) table.gb-booking-table th,
            .gb-main:not(.gb-tab-overview) table.gb-table th,
            .gb-main:not(.gb-tab-overview) table.gb-table-os th,
            .gb-main:not(.gb-tab-overview) table.gb-blog-table th,
            .gb-main:not(.gb-tab-overview) table.gb-services-table th,
            .gb-main:not(.gb-tab-overview) table.gb-support-table th,
            .gb-main:not(.gb-tab-overview) table.gb-helpdesk-table th,
            .gb-main:not(.gb-tab-overview) table.gb-an-table th {
                padding: 14px 16px !important;
                background: #f8fafc !important;
                color: #64748b !important;
                font-size: 11px !important;
                font-weight: 700 !important;
                text-transform: uppercase !important;
                letter-spacing: 0.06em !important;
                border-bottom: 1px solid #e2e8f0 !important;
                text-align: left !important;
                white-space: nowrap;
            }

            .gb-main:not(.gb-tab-overview) table.gb-booking-table td,
            .gb-main:not(.gb-tab-overview) table.gb-table td,
            .gb-main:not(.gb-tab-overview) table.gb-table-os td,
            .gb-main:not(.gb-tab-overview) table.gb-blog-table td,
            .gb-main:not(.gb-tab-overview) table.gb-services-table td,
            .gb-main:not(.gb-tab-overview) table.gb-support-table td,
            .gb-main:not(.gb-tab-overview) table.gb-helpdesk-table td,
            .gb-main:not(.gb-tab-overview) table.gb-an-table td {
                padding: 16px !important;
                border-bottom: 1px solid #f1f5f9 !important;
                vertical-align: middle !important;
                font-size: 13.5px !important;
                color: #334155;
            }

            .gb-main:not(.gb-tab-overview) table.gb-booking-table tbody tr:last-child td,
            .gb-main:not(.gb-tab-overview) table.gb-table tbody tr:last-child td,
            .gb-main:not(.gb-tab-overview) table.gb-table-os tbody tr:last-child td,
            .gb-main:not(.gb-tab-overview) table.gb-blog-table tbody tr:last-child td,
            .gb-main:not(.gb-tab-overview) table.gb-services-table tbody tr:last-child td,
            .gb-main:not(.gb-tab-overview) table.gb-support-table tbody tr:last-child td,
            .gb-main:not(.gb-tab-overview) table.gb-helpdesk-table tbody tr:last-child td,
            .gb-main:not(.gb-tab-overview) table.gb-an-table tbody tr:last-child td {
                border-bottom: 0 !important;
            }

            .gb-main:not(.gb-tab-overview) table.gb-booking-table tbody tr:hover td,
            .gb-main:not(.gb-tab-overview) table.gb-table tbody tr:hover td,
            .gb-main:not(.gb-tab-overview) table.gb-table-os tbody tr:hover td,
            .gb-main:not(.gb-tab-overview) table.gb-blog-table tbody tr:hover td,
            .gb-main:not(.gb-tab-overview) table.gb-services-table tbody tr:hover td,
            .gb-main:not(.gb-tab-overview) table.gb-support-table tbody tr:hover td,
            .gb-main:not(.gb-tab-overview) table.gb-helpdesk-table tbody tr:hover td,
            .gb-main:not(.gb-tab-overview) table.gb-an-table tbody tr:hover td {
                background: #f8fafc;
            }

            /* An empty list: one quiet line, not a styled row. */
            .gb-main:not(.gb-tab-overview) .gb-table-empty td,
            .gb-main:not(.gb-tab-overview) td.gb-table-empty {
                padding: 36px 16px !important;
                text-align: center !important;
                color: #64748b !important;
                background: #fff !important;
            }

            /* Bulk actions only appear once a row is ticked. */
            .gb-bulk-bar[hidden] { display: none !important; }

            /* PAGE HEADER (gb_os_header): a small line above the title, either
               the section the page sits in or a way back to the list. */
            .gb-main .gb-os-eyebrow {
                display: block;
                color: #64748b;
                font-size: 12px;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.06em;
            }
            .gb-main .gb-os-header .gb-back-link {
                text-transform: uppercase;
                letter-spacing: 0.04em;
                font-size: 12px !important;
            }
            .gb-main .gb-os-header { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 24px; }
            .gb-main .gb-os-header .gb-title { margin: 8px 0 0 !important; font-size: 28px !important; font-weight: 800 !important; color: #0f172a !important; letter-spacing: -0.6px !important; }
            .gb-main .gb-os-header p { margin: 6px 0 0 !important; color: #64748b !important; font-size: 14px !important; }
            .gb-main .gb-os-header p a { color: #2e7d32; }
            .gb-os-header-extra > * { margin-top: 0 !important; }
            .gb-os-header-actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: flex-end; }
            .gb-os-header-actions:empty { display: none; }
            .gb-os-header-extra { margin-top: 14px; }
            /* On a phone the header stacks; keep it left-aligned. The rule above
               aligns to the bottom-right for the desktop row, which pushed the
               stacked title over to the right. */
            @media (max-width: 760px) {
                .gb-main:not(.gb-tab-overview) .gb-edit-header,
                .gb-main:not(.gb-tab-overview) .booking-controls,
                .gb-main .gb-os-header { align-items: stretch !important; }
                .gb-os-header-actions { justify-content: flex-start; }
                /* The buttons beside a page title (a status box and Save, a
                   filter and a button) sit side by side at equal width, not a
                   half-width box over a full-width button. */
                .gb-main .gb-os-header > div:last-child:not(:first-child):has(> select) { display: flex !important; flex-wrap: wrap; gap: 10px; width: 100%; }
                .gb-main .gb-os-header > div:last-child:not(:first-child):has(> select) > * { flex: 1 1 140px; min-width: 0 !important; width: auto !important; height: 44px; }
                /* Search boxes take the full row; filters and Apply share the next. */
                .gb-main .gb-filter-bar form .gb-search-container { flex: 1 1 100% !important; min-width: 0; }
                .gb-main .gb-filter-bar form select, .gb-main .gb-filter-bar form button { flex: 1 1 auto; }
                /* Cleaners list: the email link goes under the name instead of being cut off. */
                .gb-main .gb-fleet-table td:nth-child(2) a[href^="mailto:"] { display: block; margin: 2px 0 0 !important; font-size: 12px; }
            }

            .gb-main:not(.gb-tab-overview) .gb-filter-bar {
                background: #ffffff !important;
                border: 1px solid #e2e8f0 !important;
                border-radius: 12px !important;
                padding: 14px !important;
                margin-bottom: 20px !important;
                gap: 12px !important;
            }

            .gb-main:not(.gb-tab-overview) .gb-input,
            .gb-main:not(.gb-tab-overview) .gb-os-input,
            .gb-main:not(.gb-tab-overview) .gb-search-input,
            .gb-main:not(.gb-tab-overview) .gb-header-select,
            .gb-main:not(.gb-tab-overview) select.gb-input,
            .gb-main:not(.gb-tab-overview) textarea.gb-input {
                border: 1px solid #dbe3ec !important;
                border-radius: 8px !important;
                /* Colour only: the shorthand wiped the drop-down chevron. */
                background-color: #ffffff !important;
                color: #0f172a !important;
                font-size: 13px !important;
            }

            /* TABLES
               Three listing tables had neither a scroll container nor a minimum
               width, so rather than scrolling they compressed: every cell
               wrapped, names broke across lines and the vetting chips stacked
               into a column. They now scroll, with a floor on the width so the
               columns keep readable proportions at any screen size. */
            .gb-table-scroll { width: 100%; overflow-x: auto; -webkit-overflow-scrolling: touch; }
            .gb-table-scroll > table { width: 100%; }
            .gb-table-scroll > .gb-table-os { min-width: 1040px; }
            .gb-table-scroll > .gb-blog-table { min-width: 820px; }
            .gb-table-scroll > .gb-booking-table { min-width: 900px; }
            /* The membership row carries two dropdowns, a date and a button, which
               need more room than 900px leaves before they wrap onto a second line. */
            .gb-table-scroll > .gb-members-table { min-width: 1120px; }
            /* Column 1 is the avatar, not the name. An earlier min-width here
               overrode the header's width:60px and stretched that cell to 210px,
               leaving a large gap before the name. !important is needed because
               the unified table rule above sets padding with it. Scoped through
               .gb-table-scroll so the bookings sub-table inside the cleaner
               editor, which shares this class, is untouched. */
            .gb-table-scroll > table.gb-table-os td:first-child,
            .gb-table-scroll > table.gb-table-os th:first-child {
                /* Sized to the 36px avatar itself: anything wider leaves dead
                   space inside the cell, which reads as a gap before the name. */
                width: 36px !important; min-width: 36px !important;
                padding-right: 0 !important; padding-left: 14px !important;
            }
            .gb-table-scroll > table.gb-table-os td:nth-child(2),
            .gb-table-scroll > table.gb-table-os th:nth-child(2) {
                padding-left: 10px !important; min-width: 190px;
            }
            /* Names were breaking across two lines once the column was starved. */
            .gb-table-scroll > table.gb-table-os td:nth-child(2) strong { white-space: nowrap; }

            /* VETTING CELL
               Seven chips in a starved column stacked one per line and tripled
               the row height. Give the column room so they flow, and show a
               count with the first few rather than every one. */
            .gb-table-scroll > table.gb-table-os td:nth-child(7) { min-width: 210px; }
            .gb-vetting-cell { display: flex; flex-wrap: wrap; align-items: center; gap: 5px; }
            .gb-vetting-count { font-size: 11px; font-weight: 800; color: #92400e; white-space: nowrap; }
            .gb-vetting-chip {
                background: #fef2f2; color: #991b1b; border: 1px solid #fee2e2;
                border-radius: 999px; padding: 2px 8px; font-size: 10px;
                font-weight: 800; white-space: nowrap;
            }
            .gb-vetting-more { background: #f8fafc; color: #64748b; border-color: #e2e8f0; }

            /* ROW ACTIONS
               These were inline-styled links with no nowrap, so "Edit Profile"
               broke over two lines and set the row height. */
            .gb-table-scroll > table.gb-table-os td:last-child { white-space: nowrap; }
            .gb-row-btn {
                display: inline-flex; align-items: center; white-space: nowrap;
                background: #fff; border: 1px solid #e2e8f0; border-radius: 7px;
                padding: 7px 12px; font-weight: 700; color: #334155;
                text-decoration: none; font-size: 11px; line-height: 1;
            }
            .gb-row-btn:hover { background: #f8fafc; border-color: #cbd5e1; color: #0f172a; }
            .gb-row-btn-primary { background: #2e7d32; border-color: #2e7d32; color: #fff !important; }
            .gb-row-btn-primary:hover { background: #256428; border-color: #256428; color: #fff !important; }
            .gb-row-btn-danger { border-color: #fecaca; color: #ef4444; }
            .gb-row-btn-danger:hover { background: #fef2f2; border-color: #fca5a5; color: #dc2626; }

            /* EVERY DASHBOARD TABLE, not just Manage Cleaners.
               gb-btn-small-os is defined without nowrap in Services, Helpdesk,
               Support, Bookings and Blog, so their action buttons could break
               mid-label the same way "Edit Profile" did. A label should wrap
               between buttons, never inside one. */
            .gb-main .gb-btn-small-os,
            .gb-main .gb-row-btn,
            .gb-main .gb-btn-primary-os,
            .gb-main .gb-eco-btn,
            .gb-main table .button,
            .gb-main table a[class*="btn"] { white-space: nowrap !important; }

            /* Keep the action column's buttons on one row where there is space,
               and let them wrap as a group rather than tearing labels apart. */
            .gb-main table td:last-child > div:not(.gb-modal-overlay),
            .gb-main table td:last-child > .gb-row-actions {
                display: flex; flex-wrap: wrap; gap: 6px; justify-content: flex-end;
            }

            /* Status pills across all tabs should never break either. */
            .gb-main .gb-pill-ok, .gb-main .gb-pill-muted, .gb-main .gb-pill-warn,
            .gb-main .gb-eco-chip, .gb-main .gb-vetting-chip { white-space: nowrap; }

            /* Short cells should never wrap - a rate or an action button broken
               over two lines is what made those rows so tall. */
            .gb-main .pill-verified, .gb-main .pill-trial, .gb-main .pill-active { white-space: nowrap; }

            /* Drop-downs: the white box of every other input, with the
               site-wide chevron from style.css (Dashicons arrow-down-alt2). */
            body .gb-main select,
            body .gb-main:not(.gb-tab-overview) select {
                -webkit-appearance: none !important;
                -moz-appearance: none !important;
                appearance: none !important;
                background-color: #ffffff !important;
                background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20'%3E%3Cpath d='M5 6l5 5 5-5 2 1-7 7-7-7 2-1z' fill='%2364748b'/%3E%3C/svg%3E") !important;
                background-repeat: no-repeat !important;
                background-position: right 12px center !important;
                background-size: 16px 16px !important;
                padding-right: 40px !important;
                cursor: pointer;
            }

            /* LIST TABLES ON A PHONE (class gb-table-cards)
               Below 720px each row becomes a card: the name first, then the
               columns that matter as "Label  value" lines (from each cell's
               data-label), then the row's buttons at full width. Cells marked
               gb-cell-hide are left out on a phone. One pattern for Cleaners,
               Applications, Bookings, Inbox, Helpdesk and Members, instead of
               tables that scroll sideways with the status and buttons off
               screen. */
            @media (max-width: 720px) {
                .gb-main table.gb-table-cards,
                .gb-main .gb-table-scroll > table.gb-table-cards { display: block; width: 100% !important; min-width: 0 !important; border: 0 !important; }
                .gb-main table.gb-table-cards thead { display: none; }
                .gb-main table.gb-table-cards tbody { display: block; }
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody tr { display: flex; flex-direction: column; gap: 7px; padding: 14px 16px; border-bottom: 1px solid #e2e8f0; background: #fff; }
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody tr:last-child { border-bottom: 0; }
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody tr:hover td { background: transparent; }
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody td {
                    display: block; position: relative !important; width: auto !important; min-width: 0 !important; max-width: none !important;
                    padding: 0 !important; border: 0 !important; background: transparent !important; box-shadow: none !important;
                    text-align: left !important; white-space: normal !important; font-size: 13.5px !important; line-height: 1.45;
                }
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody td[data-label] { padding-left: 104px !important; min-height: 20px; }
                .gb-main table.gb-table-cards tbody td[data-label]::before {
                    content: attr(data-label); position: absolute; left: 0; top: 2px; width: 96px;
                    font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #64748b; line-height: 1.4;
                }
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody td.gb-cell-main { order: -1; font-size: 14px !important; }
                .gb-main table.gb-table-cards td.gb-cell-main strong { white-space: normal !important; }
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody td.gb-cell-hide { display: none !important; }
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody td.gb-cell-actions { margin-top: 4px; padding-top: 10px !important; border-top: 1px solid #f1f5f9 !important; }
                .gb-main table.gb-table-cards td.gb-cell-actions > div,
                .gb-main table.gb-table-cards td.gb-cell-actions > form { display: flex !important; flex-wrap: wrap !important; gap: 8px !important; width: 100% !important; margin: 0 !important; justify-content: flex-start !important; }
                .gb-main table.gb-table-cards td.gb-cell-actions a,
                .gb-main table.gb-table-cards td.gb-cell-actions button { flex: 1 1 0; min-height: 40px; justify-content: center; box-sizing: border-box; }
                .gb-main table.gb-table-cards td.gb-cell-actions > div > form { flex: 1 1 0; display: flex; }
                .gb-main table.gb-table-cards td.gb-cell-actions > div > form button { width: 100%; }
                .gb-main table.gb-table-cards td.gb-cell-actions select,
                .gb-main table.gb-table-cards td.gb-cell-actions input[type="date"] { flex: 1 1 140px; min-width: 0 !important; height: 40px; }
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody tr.gb-table-empty td,
                .gb-main:not(.gb-tab-overview) table.gb-table-cards tbody td.gb-table-empty { padding: 28px 8px !important; text-align: center !important; }
                /* The rows are the cards, so the box around them needs no padding
                   of its own (the phone rule above gives every .gb-card 16px). */
                .gb-main .gb-card:has(> .gb-table-scroll > table.gb-table-cards),
                .gb-main .gb-card:has(> table.gb-table-cards) { padding: 0 !important; }
                /* The card holds the whole list, so it no longer needs to scroll. */
                .gb-main .gb-table-scroll:has(> table.gb-table-cards),
                .gb-main .gb-card:has(> table.gb-table-cards) { overflow-x: visible !important; }
            }

            /* Row buttons big enough to tap on a phone. */
            @media (max-width: 760px) {
                .gb-main .gb-row-btn, .gb-main table .gb-btn-small-os { min-height: 36px; box-sizing: border-box; justify-content: center; }
            }

            /* SAVE BAR: appears at the foot of the screen once a form marked
               data-gb-guard has unsaved changes, so Save is always in reach. */
            .gb-save-bar { position: fixed; left: 260px; right: 0; bottom: 0; z-index: 250; display: flex; align-items: center; justify-content: flex-end; gap: 14px; padding: 12px 5%; background: #fff; border-top: 1px solid #e2e8f0; box-shadow: 0 -8px 24px rgba(15,23,42,.08); box-sizing: border-box; }
            .gb-save-bar-text { margin-right: auto; font-size: 13.5px; font-weight: 600; color: #334155; display: inline-flex; align-items: center; gap: 8px; }
            .gb-save-bar-text .dashicons { color: #d97706; font-size: 18px; width: 18px; height: 18px; }
            body.gb-has-save-bar .gb-main { padding-bottom: 96px; }
            @media (max-width: 1024px) { .gb-save-bar { left: 0; padding: 10px 16px; } }
            @media (max-width: 520px) {
                .gb-save-bar-text { font-size: 12.5px; }
                .gb-save-bar .gb-btn-primary-os { flex: 0 0 auto; }
            }
        </style>
        <div class="gb-save-bar" id="gb-save-bar" role="region" aria-label="Unsaved changes" hidden>
            <span class="gb-save-bar-text"><span class="dashicons dashicons-warning" aria-hidden="true"></span> You have changes that are not saved yet.</span>
            <button type="button" class="gb-btn-primary-os" id="gb-save-bar-btn">Save changes</button>
        </div>
    </main>
</div>

<script>
/*
 * Unsaved changes, for any Manager OS form marked data-gb-guard (Settings,
 * and the booking, service and eco product editors). The same idea as the
 * cleaner page's guard: leaving with changes asks first. Here a change is
 * worked out by comparing the form with how it loaded, so a change undone by
 * hand is not "unsaved", and fields filled in by the page's own scripts count
 * too. While anything is unsaved, a save bar sits at the foot of the screen.
 */
(function () {
    var forms = Array.prototype.slice.call(document.querySelectorAll('form[data-gb-guard]'));
    var bar = document.getElementById('gb-save-bar');
    var barBtn = document.getElementById('gb-save-bar-btn');
    if (!forms.length || !bar || !window.FormData) { return; }
    var base = new Map();
    var dirty = null;

    function snap(f) {
        var skip = (f.getAttribute('data-gb-guard-ignore') || '').split(/\s+/).concat(['gb_manager_nonce', '_wpnonce', '_wp_http_referer']);
        var out = [];
        new FormData(f).forEach(function (v, k) {
            if (typeof v === 'string' && skip.indexOf(k) === -1) { out.push(k + '=' + v); }
        });
        return out.join('&');
    }
    function check() {
        dirty = null;
        forms.forEach(function (f) {
            if (!dirty && !f.gbSubmitting && base.has(f) && snap(f) !== base.get(f)) { dirty = f; }
        });
        bar.hidden = !dirty;
        document.body.classList.toggle('gb-has-save-bar', !!dirty);
    }
    var t = null;
    function soon() { clearTimeout(t); t = setTimeout(check, 120); }

    // Taken once the page's own scripts have filled their fields in.
    function start() { forms.forEach(function (f) { base.set(f, snap(f)); }); check(); }
    if (document.readyState === 'complete') { start(); } else { window.addEventListener('load', start); }

    ['input', 'change', 'click', 'keyup'].forEach(function (ev) { document.addEventListener(ev, soon, true); });

    // A save on the guarded form itself is not "leaving". If something stops
    // the save (a confirm answered No, the signed-out check), it is unsaved
    // again; the signed-out check re-sends it, which counts as saving.
    document.addEventListener('submit', function (e) {
        if (forms.indexOf(e.target) !== -1) { e.target.gbSubmitting = true; bar.hidden = true; }
    }, true);
    window.addEventListener('submit', function (e) {
        if (forms.indexOf(e.target) !== -1 && e.defaultPrevented) { e.target.gbSubmitting = false; soon(); }
    });

    barBtn.addEventListener('click', function () {
        if (!dirty) { return; }
        var f = dirty;
        var btn = document.querySelector('[data-gb-guard-save][form="' + f.id + '"]') || f.querySelector('[data-gb-guard-save]');
        if (!btn) {
            btn = Array.prototype.slice.call(f.querySelectorAll('button[type="submit"], input[type="submit"]')).filter(function (b) { return b.form === f && !b.name; })[0];
        }
        if (f.requestSubmit) { f.requestSubmit(btn && btn.form === f ? btn : undefined); } else if (btn) { btn.click(); } else { f.submit(); }
    });

    window.addEventListener('beforeunload', function (e) {
        check();
        if (dirty) { e.preventDefault(); e.returnValue = ''; }
    });
})();
</script>

<script>
/* Needs you panel: open from the sidebar item or the phone bell, close with
   the cross, the backdrop or Escape. Focus goes into the panel and back to
   the button that opened it. */
(function () {
    var panel = document.getElementById('gb-needs-panel');
    var backdrop = document.getElementById('gb-needs-backdrop');
    if (!panel || !backdrop) { return; }
    var openers = document.querySelectorAll('[data-needs-open]');
    var last = null;
    function setOpen(open) {
        panel.classList.toggle('is-open', open);
        backdrop.classList.toggle('is-open', open);
        openers.forEach(function (b) { b.setAttribute('aria-expanded', open ? 'true' : 'false'); });
        document.body.style.overflow = open ? 'hidden' : '';
        if (open) { panel.querySelector('[data-needs-close]').focus(); } else if (last) { last.focus(); }
    }
    openers.forEach(function (b) {
        b.addEventListener('click', function () {
            last = b; setOpen(true);
            // From a Dashboard summary row: go straight to that section.
            var group = b.getAttribute('data-needs-group');
            var target = group && document.getElementById('gb-needs-' + group);
            if (target) { setTimeout(function () { target.scrollIntoView({ block: 'start' }); }, 60); }
        });
    });
    // "More" menus on each row: one open at a time, closed by a click
    // elsewhere or Escape.
    var menus = panel.querySelectorAll('.gb-todo-menu');
    menus.forEach(function (m) {
        m.addEventListener('toggle', function () {
            if (!m.open) { return; }
            menus.forEach(function (o) { if (o !== m) { o.open = false; } });
        });
    });
    document.addEventListener('click', function (e) {
        menus.forEach(function (m) { if (m.open && !m.contains(e.target)) { m.open = false; } });
    });
    panel.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }
        var open = panel.querySelector('.gb-todo-menu[open]');
        if (open) { e.stopPropagation(); open.open = false; open.querySelector('summary').focus(); }
    });
    panel.querySelector('[data-needs-close]').addEventListener('click', function () { setOpen(false); });
    backdrop.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && panel.classList.contains('is-open')) { setOpen(false); }
    });
    // Back on the dashboard after "Looks fine": open again where they were.
    if (location.hash === '#needs-you') { setOpen(true); }
    window.addEventListener('hashchange', function () {
        if (location.hash === '#needs-you') { setOpen(true); }
    });
})();
</script>

<script>
(function () {
    var btn = document.getElementById('gb-menu-btn');
    var sidebar = document.getElementById('gb-sidebar');
    var backdrop = document.getElementById('gb-sidebar-backdrop');
    if (!btn || !sidebar || !backdrop) { return; }

    function setOpen(open) {
        sidebar.classList.toggle('is-open', open);
        backdrop.classList.toggle('is-open', open);
        backdrop.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
        document.body.style.overflow = open ? 'hidden' : '';
    }

    btn.addEventListener('click', function () {
        setOpen(!sidebar.classList.contains('is-open'));
    });
    backdrop.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && sidebar.classList.contains('is-open')) { setOpen(false); btn.focus(); }
    });
    // The Needs you panel opens over the menu, so the menu closes first.
    document.querySelectorAll('[data-needs-open]').forEach(function (b) {
        b.addEventListener('click', function () { if (sidebar.classList.contains('is-open')) { setOpen(false); } });
    });
    // Leaving mobile width with the drawer open would otherwise lock scrolling.
    window.addEventListener('resize', function () {
        if (window.innerWidth > 1024 && sidebar.classList.contains('is-open')) { setOpen(false); }
    });
})();
</script>

<script>
/*
 * Before any Manager OS form is saved, make sure it can be.
 *
 * Asks the site whether this browser is still signed in and gets a fresh
 * security token for the form. Signed out: the save is held, a banner says
 * so, and nothing typed is lost - sign in in another tab and press Save
 * again. Signed in: the fresh token goes into the form, so a page left open
 * overnight saves as well as one opened a minute ago.
 *
 * If the check itself cannot be made (offline, an old browser), the form is
 * submitted exactly as it always was.
 */
(function () {
    var endpoint = <?php echo wp_json_encode(admin_url('admin-ajax.php?action=gb_session_check')); ?>;
    var loginUrl = <?php echo wp_json_encode(home_url('/login/')); ?>;

    function banner() {
        var el = document.getElementById('gb-session-banner');
        if (el) { el.scrollIntoView({ behavior: 'smooth', block: 'center' }); return; }
        el = document.createElement('div');
        el.id = 'gb-session-banner';
        el.setAttribute('role', 'alert');
        el.style.cssText = 'position:fixed;left:50%;top:18px;transform:translateX(-50%);z-index:100000;max-width:560px;width:calc(100% - 32px);background:#fffbeb;border:1px solid #fde68a;color:#92400e;border-radius:12px;padding:14px 16px;font:14px/1.5 system-ui,sans-serif;box-shadow:0 12px 30px rgba(15,23,42,.18);';
        el.innerHTML = '<strong>You have been signed out, so this was not saved yet.</strong><br>Your changes are still on this page. <a href="' + loginUrl + '" target="_blank" rel="noopener" style="color:#92400e;font-weight:700;">Sign in again in a new tab</a>, then come back here and press Save.';
        document.body.appendChild(el);
    }

    // Sent synchronously, so the flag is cleared again straight after; a
    // form stopped by its own validation is checked afresh next time.
    function resubmit(form, submitter) {
        form.dataset.gbChecked = '1';
        try { form.requestSubmit(submitter); } finally { delete form.dataset.gbChecked; }
    }

    /*
     * The Inbox reply form carries gb_reply_nonce rather than
     * gb_manager_nonce, so it used to skip this check altogether. Its fresh
     * token comes from this page itself (see gb_reply_token at the top),
     * which also answers "signed in?": signed out, the page redirects to the
     * login screen and the reply is not JSON.
     */
    var replyEndpoint = <?php echo wp_json_encode(add_query_arg('gb_reply_token', '1', home_url('/manager-dashboard/'))); ?>;

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || !form.querySelector || form.dataset.gbChecked === '1') { return; }
        // Forms that ask "are you sure?" first would ask twice when re-sent.
        if (form.hasAttribute('onsubmit')) { return; }
        var nonce = form.querySelector('input[name="gb_manager_nonce"]');
        var replyNonce = form.querySelector('input[name="gb_reply_nonce"]');
        if ((!nonce && !replyNonce) || !window.fetch || !form.requestSubmit) { return; }

        e.preventDefault();
        var submitter = e.submitter || null;

        fetch(nonce ? endpoint : replyEndpoint, { credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) {
                // For the reply token, a redirect to the login page is HTML,
                // not JSON: signed out. The admin-ajax check answers JSON
                // either way, so anything else from it still falls through to
                // submitting as before.
                if (nonce) { return r.json(); }
                return r.json().catch(function () { return { signed_in: false }; });
            })
            .then(function (data) {
                if (!data || !data.signed_in) { banner(); return; }
                if (data.nonce) {
                    document.querySelectorAll('input[name="gb_manager_nonce"]').forEach(function (i) { i.value = data.nonce; });
                }
                if (data.reply_nonce) {
                    document.querySelectorAll('input[name="gb_reply_nonce"]').forEach(function (i) { i.value = data.reply_nonce; });
                }
                var old = document.getElementById('gb-session-banner');
                if (old) { old.remove(); }
                resubmit(form, submitter);
            })
            .catch(function () { resubmit(form, submitter); });
    }, true);
})();
</script>
<?php wp_footer(); ?>
</body>
</html>
