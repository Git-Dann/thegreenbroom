<?php
/* Template Name: Account Settings */

if ( ! is_user_logged_in() ) { wp_redirect( home_url('/login') ); exit; }
$gb_preview = gb_cleaner_preview_context();
$current_user = $gb_preview ? $gb_preview['user'] : wp_get_current_user();

// Fetch cleaner data for subscription status
$args = array(
    'post_type' => 'gb_cleaner', 
    'p' => $gb_preview ? $gb_preview['id'] : 0,
    'author' => $current_user->ID,
    'posts_per_page' => 1,
    'post_status' => ['publish', 'pending', 'draft']
);
$cleaner_query = new WP_Query($args);

$cleaner_id = 0;

$stripe_account_id = '';
$stripe_connect_status = 'not_connected';
$stripe_charges_enabled = false;
$stripe_payouts_enabled = false;
$stripe_payout_interval = 'daily';
$stripe_config_error = '';
$stripe_live_error = '';

if ( $cleaner_query->have_posts() ) {
    $cleaner_id = $cleaner_query->posts[0]->ID;

    $stripe_account_id = sanitize_text_field((string) get_post_meta($cleaner_id, '_gb_stripe_account_id', true));
    $stripe_connect_status = get_post_meta($cleaner_id, '_gb_stripe_connect_status', true) ?: 'not_connected';
    $stripe_charges_enabled = get_post_meta($cleaner_id, '_gb_stripe_charges_enabled', true) === '1';
    $stripe_payouts_enabled = get_post_meta($cleaner_id, '_gb_stripe_payouts_enabled', true) === '1';
    $stripe_payout_interval = function_exists('gb_normalize_payout_interval')
        ? gb_normalize_payout_interval(get_post_meta($cleaner_id, '_gb_stripe_payout_interval', true))
        : 'daily';
}

$settings_page_url = get_permalink() ?: home_url('/settings/');

/*
 * Billing, as opposed to Connect. Connect is money coming IN to the cleaner;
 * this is the listing subscription going out. They are two different Stripe
 * relationships and were being shown as one thing ("Membership & Billing")
 * with no way to act on either.
 */
$gb_billing_manageable  = function_exists('gb_membership_has_billing_account')
    && gb_membership_has_billing_account($current_user->ID);

$gb_listing_state = $cleaner_id ? gb_identity_listing_state($cleaner_id) : ['label'=>'No subscription', 'paid'=>false, 'tone'=>'none'];
$gb_billing_label = $gb_listing_state['label'] === 'Team profile' ? 'Free listing' : $gb_listing_state['label'];
$gb_billing_class = $gb_listing_state['paid'] ? 'gb-badge-success' : 'gb-badge-warning';
// Renewal dates must belong to the same subscription/mode as the status.
$gb_has_subscription = $gb_listing_state['paid'] && !in_array($gb_listing_state['label'], ['Free listing', 'Team profile'], true);
$gb_billing_renewal_raw = $gb_has_subscription ? get_user_meta($current_user->ID, '_gb_listing_renews', true) : '';
$gb_billing_renewal = $gb_billing_renewal_raw && strtotime($gb_billing_renewal_raw) ? date_i18n('j F Y', strtotime($gb_billing_renewal_raw)) : 'Not applicable';
$gb_billing_cancels_raw = $gb_has_subscription ? get_user_meta($current_user->ID, '_gb_listing_cancels_at', true) : '';
$gb_billing_cancels = $gb_billing_cancels_raw && strtotime($gb_billing_cancels_raw) ? date_i18n('j F Y', strtotime($gb_billing_cancels_raw)) : '';
$gb_billing_ending = $gb_billing_cancels !== '';
if ($gb_billing_ending) { $gb_billing_label = 'Ending'; }

$gb_billing_notice = isset($_GET['gb_billing']) ? sanitize_key(wp_unslash($_GET['gb_billing'])) : '';
$gb_billing_detail = isset($_GET['gb_billing_msg']) ? sanitize_text_field(rawurldecode(wp_unslash($_GET['gb_billing_msg']))) : '';
$gb_billing_copy   = [
    'expired' => 'That page had been open a while, so we stopped before anything was changed. Please try again.',
    'error'   => $gb_billing_detail !== '' ? $gb_billing_detail : 'We could not open your billing page.',
    'already' => 'You already have an active membership.',
];
$connect_notice = isset($_GET['connect']) ? sanitize_key(wp_unslash($_GET['connect'])) : '';
$connect_notice_msg = isset($_GET['connect_msg']) ? sanitize_text_field(wp_unslash($_GET['connect_msg'])) : '';

if (function_exists('gb_require_stripe_config')) {
    $stripe_config_check = gb_require_stripe_config(['secret_key']);
    if (is_wp_error($stripe_config_check)) {
        $stripe_config_error = $stripe_config_check->get_error_message();
    }
}

// Not while an admin previews: the live check writes the result back.
if (!$gb_preview && $cleaner_id && $stripe_account_id !== '' && $stripe_config_error === '' && function_exists('gb_get_cleaner_connect_status_live')) {
    $live_status = gb_get_cleaner_connect_status_live($cleaner_id);
    if (is_wp_error($live_status)) {
        $stripe_live_error = $live_status->get_error_message();
    } else {
        $stripe_connect_status = get_post_meta($cleaner_id, '_gb_stripe_connect_status', true) ?: $stripe_connect_status;
        $stripe_charges_enabled = get_post_meta($cleaner_id, '_gb_stripe_charges_enabled', true) === '1';
        $stripe_payouts_enabled = get_post_meta($cleaner_id, '_gb_stripe_payouts_enabled', true) === '1';
        $stripe_payout_interval = function_exists('gb_normalize_payout_interval')
            ? gb_normalize_payout_interval(get_post_meta($cleaner_id, '_gb_stripe_payout_interval', true))
            : $stripe_payout_interval;
    }
}

$connect_labels = [
    'active' => 'Payments Active',
    'pending_review' => 'Payments Pending',
    'restricted' => 'Action Required',
    'needs_onboarding' => 'Complete Onboarding',
    'not_connected' => 'Not Connected',
];
$connect_label = isset($connect_labels[$stripe_connect_status]) ? $connect_labels[$stripe_connect_status] : ucwords(str_replace('_', ' ', $stripe_connect_status));
$connect_is_active = ($stripe_connect_status === 'active' && $stripe_charges_enabled);
$connect_badge_class = $connect_is_active ? 'gb-badge-success' : ($stripe_connect_status === 'restricted' ? 'gb-badge-danger' : 'gb-badge-warning');

$connect_actions_enabled = $cleaner_id && $stripe_config_error === '' && !$gb_preview;
$connect_onboarding_url = $connect_actions_enabled ? wp_nonce_url(
    gb_connect_action_url('gb_connect_onboarding', $cleaner_id, $settings_page_url),
    'gb_connect_onboarding_' . $cleaner_id
) : '#';
$connect_login_url = $connect_actions_enabled ? wp_nonce_url(
    gb_connect_action_url('gb_connect_login_link', $cleaner_id, $settings_page_url),
    'gb_connect_login_' . $cleaner_id
) : '#';
$connect_sync_url = $connect_actions_enabled ? wp_nonce_url(
    gb_connect_action_url('gb_connect_sync', $cleaner_id, $settings_page_url),
    'gb_connect_sync_' . $cleaner_id
) : '#';

get_header();
gb_cleaner_preview_toolbar($gb_preview);
$gb_support_url = gb_cleaner_preview_link(home_url('/contact-support/'), $gb_preview);
?>

<div class="gb-page-wrapper gb-subpage">
    <?php gb_cleaner_page_hero('Account settings', 'Your membership, how you get paid, and your password.', $gb_preview); ?>

    <div class="gb-container gb-subpage-body">

        <?php echo gb_password_notice_html(); ?>

        <?php if ($connect_notice === 'error' && $connect_notice_msg !== ''): ?>
            <div class="gb-membership-notice gb-membership-notice-error" role="alert">Payouts: <?php echo esc_html($connect_notice_msg); ?></div>
        <?php elseif (in_array($connect_notice, ['returned', 'synced'], true)): ?>
            <div class="gb-membership-notice gb-membership-notice-ok" role="status"><?php echo $connect_notice === 'synced' ? 'Your payout status is up to date.' : 'Your payout setup has been updated.'; ?></div>
        <?php endif; ?>

        <div class="gb-subpage-split">
        <div>
        <div class="gb-card" id="gb-billing">
            <div class="gb-card-head">
                <h2 class="gb-card-title">Membership</h2>
                <span class="gb-badge <?php echo esc_attr($gb_billing_class); ?>"><?php echo esc_html($gb_billing_label); ?></span>
            </div>

            <?php if (isset($gb_billing_copy[$gb_billing_notice])): ?>
                <div class="gb-membership-notice gb-membership-notice-error" role="alert">
                    <?php echo esc_html($gb_billing_copy[$gb_billing_notice]); ?>
                    <?php if ($gb_billing_notice === 'error'): ?>
                        <br><strong>Nothing has been charged or changed.</strong>
                        Try again, and if it keeps happening <a href="<?php echo esc_url($gb_support_url); ?>" style="color:inherit; text-decoration:underline;">tell us</a>
                        and we will sort your membership out for you.
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($gb_has_subscription): ?>
            <div class="gb-fact-list">
                <div class="gb-fact"><span><?php echo $gb_billing_ending ? 'Ends' : 'Renews'; ?></span><strong><?php echo esc_html($gb_billing_ending && $gb_billing_cancels !== '' ? $gb_billing_cancels : $gb_billing_renewal); ?></strong></div>
            </div>
            <?php endif; ?>

            <?php if ($gb_billing_ending): ?>
                <p class="gb-hint">
                    You have cancelled your listing, so it will <strong>not</strong> renew. It stays live until
                    <strong><?php echo esc_html($gb_billing_cancels); ?></strong> and stops then. You can turn
                    renewal back on any time before that.
                </p>
            <?php endif; ?>

            <?php if ($gb_billing_manageable): ?>
                <form method="post" action="<?php echo esc_url($settings_page_url); ?>" style="margin:0;">
                    <fieldset <?php disabled((bool)$gb_preview); ?>>
                    <input type="hidden" name="gb_membership_action" value="portal">
                    <input type="hidden" name="gb_return" value="settings">
                    <?php wp_nonce_field('gb_membership_portal', 'gb_membership_nonce'); ?>
                    <button type="submit" class="gb-btn gb-btn-primary"><?php echo $gb_billing_ending ? 'Restart or manage your listing' : 'Manage or cancel your listing'; ?></button>
                    </fieldset>
                </form>
                <p class="gb-hint" style="margin:12px 0 0;">
                    Opens your billing page with Stripe, where you can change your card, download a receipt
                    <?php echo $gb_billing_ending ? 'or turn renewal back on' : 'or stop your listing'; ?>.
                    <a href="<?php echo esc_url($gb_support_url); ?>">Ask us</a> if you would rather we did it for you.
                </p>
            <?php elseif (in_array($gb_listing_state['label'], ['Free listing', 'Team profile'], true)): ?>
                <p class="gb-hint" style="margin:0;">Your listing is free, so there is nothing to pay. <a href="<?php echo esc_url($gb_support_url); ?>">Ask us</a> if you have any questions.</p>
            <?php else: ?>
                <?php
                /*
                 * No listing subscription yet (or it has ended): say what it
                 * costs and offer the button, rather than "nothing to manage",
                 * which contradicted the free-three-months offer on Join.
                 */
                $gb_restart = $gb_listing_state['label'] === 'Cancelled';
                ?>
                <p class="gb-hint"><?php echo $gb_restart
                    ? 'Your listing has ended, so customers cannot book you. Restart it any time.'
                    : 'Start your listing so customers can book you. Your first three months are free, and you can cancel any time before you pay anything.'; ?></p>
                <?php if (!function_exists('gb_pricing_checkout_button') || !gb_pricing_checkout_button('cleaner_monthly', $gb_restart ? 'Restart my listing' : 'Start my free three months')): ?>
                    <a href="<?php echo esc_url($gb_support_url); ?>" class="gb-btn gb-btn-secondary">Ask the team about your listing</a>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <div class="gb-card" id="gb-payouts">
            <div class="gb-card-head">
                <h2 class="gb-card-title">Getting paid</h2>
                <span class="gb-badge <?php echo esc_attr($connect_badge_class); ?>"><?php echo esc_html($connect_label); ?></span>
            </div>
            <p class="gb-hint">Customers pay through Stripe, who send the money to your bank. We never see your bank details.</p>

            <?php if ($stripe_config_error !== ''): ?>
                <div class="gb-membership-notice gb-membership-notice-warn">Payments are temporarily unavailable. Please contact support.</div>
            <?php elseif ($stripe_live_error !== ''): ?>
                <div class="gb-membership-notice gb-membership-notice-warn">Could not refresh your Stripe status right now: <?php echo esc_html($stripe_live_error); ?></div>
            <?php endif; ?>

            <div class="gb-fact-list">
                <div class="gb-fact"><span>Taking payments</span><strong><?php echo $stripe_charges_enabled ? 'Yes' : 'Not yet'; ?></strong></div>
                <div class="gb-fact"><span>Payouts to your bank</span><strong><?php echo $stripe_payouts_enabled ? 'Yes' : 'Not yet'; ?></strong></div>
                <div class="gb-fact"><span>Payout schedule</span><strong><?php echo esc_html(ucfirst($stripe_payout_interval)); ?></strong></div>
                <div class="gb-fact"><span>Stripe account</span><strong><?php echo esc_html($stripe_account_id !== '' ? $stripe_account_id : 'Not connected'); ?></strong></div>
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:10px;">
                <?php if ($connect_actions_enabled): ?>
                    <a href="<?php echo esc_url($connect_onboarding_url); ?>" class="gb-btn gb-btn-primary"><?php echo $stripe_account_id ? 'Continue setup' : 'Set up payouts'; ?></a>
                    <?php if ($stripe_account_id !== ''): ?>
                        <a href="<?php echo esc_url($connect_login_url); ?>" class="gb-btn gb-btn-secondary">Open Stripe</a>
                        <a href="<?php echo esc_url($connect_sync_url); ?>" class="gb-btn gb-btn-secondary">Refresh status</a>
                    <?php endif; ?>
                <?php else: ?>
                    <button type="button" class="gb-btn gb-btn-secondary" disabled><?php echo $gb_preview ? 'Not available in preview' : 'Unavailable'; ?></button>
                <?php endif; ?>
            </div>
        </div>

        </div>
        <div>
        <form class="gb-card" id="gb-password" method="post" action="<?php echo esc_url($settings_page_url); ?>">
            <fieldset <?php disabled((bool)$gb_preview); ?>>
            <div class="gb-card-head"><h2 class="gb-card-title">Change password</h2></div>
            <input type="hidden" name="gb_pw_action" value="change_password">
            <input type="hidden" name="gb_pw_redirect" value="<?php echo esc_url($settings_page_url); ?>">
            <?php wp_nonce_field('gb_change_password', 'gb_pw_nonce'); ?>
            <div class="gb-form-group">
                <label class="gb-label" for="gb-pw-current">Current password</label>
                <input class="gb-input" id="gb-pw-current" type="password" name="gb_current_password" required autocomplete="current-password">
            </div>
            <div>
                <div class="gb-form-group">
                    <label class="gb-label" for="gb-pw-new">New password</label>
                    <input class="gb-input" id="gb-pw-new" type="password" name="gb_new_password" required minlength="10" autocomplete="new-password">
                </div>
                <div class="gb-form-group">
                    <label class="gb-label" for="gb-pw-confirm">Confirm new password</label>
                    <input class="gb-input" id="gb-pw-confirm" type="password" name="gb_confirm_password" required minlength="10" autocomplete="new-password">
                </div>
            </div>
            <p class="gb-hint">At least 10 characters, with upper and lower case letters and a number.</p>
            <div class="gb-form-actions">
                <button type="submit" class="gb-btn gb-btn-primary">Update password</button>
            </div>
            </fieldset>
        </form>

        <div class="gb-card">
            <div class="gb-card-head"><h2 class="gb-card-title">Close your account</h2></div>
            <p class="gb-hint">Closing your account removes your profile and listing for good. So nothing is lost by accident, and so booking and payment records stay correct, the team does this for you on request.</p>
            <a href="<?php echo esc_url(gb_cleaner_preview_link(add_query_arg('subject', rawurlencode('Account deletion request'), home_url('/contact-support/')), $gb_preview)); ?>" class="gb-btn gb-btn-danger">Ask to close my account</a>
        </div>
        </div>
        </div>

    </div>
</div>

<?php get_footer(); ?>
