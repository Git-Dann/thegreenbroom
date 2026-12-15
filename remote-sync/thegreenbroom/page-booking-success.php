<?php
/* Template Name: Booking Success */

$booking_id = isset($_GET['bid']) ? intval($_GET['bid']) : 0;
$access_token = isset($_GET['t']) ? sanitize_text_field(wp_unslash($_GET['t'])) : '';
$valid = false;
$post = null;
$msg = '';
$can_create_guest_account = false;
$payment_notice = '';
$payment_error = '';
$is_paid = true;

// 2. FETCH BOOKING DATA
if ($booking_id) {
    $post = get_post($booking_id);
    if ($post && $post->post_type == 'gb_booking') {
        $current_user = wp_get_current_user();
        $is_manager = current_user_can('administrator') || in_array('gb_manager', (array) $current_user->roles, true);
        $is_owner = is_user_logged_in() && ((int) $post->post_author === get_current_user_id());
        $has_valid_token = gb_booking_token_is_valid($booking_id, $access_token);
        $can_view_booking = $is_manager || $is_owner || $has_valid_token;

        if ($can_view_booking) {
            $valid = true;
        
            $name = get_post_meta($booking_id, '_gb_customer_name', true);
            $date = get_post_meta($booking_id, '_gb_booking_date', true);
            $time = get_post_meta($booking_id, '_gb_booking_time', true);
            $service = get_post_meta($booking_id, '_gb_booking_service', true);
            $cleaner_id = get_post_meta($booking_id, '_gb_booking_cleaner_id', true);
            $cleaner_name = function_exists('gb_cleaner_public_name') ? gb_cleaner_public_name($cleaner_id) : get_the_title($cleaner_id);
            $address = get_post_meta($booking_id, '_gb_customer_address', true);
            
            // Time Calcs
            $duration = (int) get_post_meta($booking_id, '_gb_booking_duration', true);
            $start_ts = strtotime("$date $time");
            $end_ts = $start_ts + ($duration * 3600);
            $end_time_display = gb_clock($end_ts);
            // The real moment, for calendars. $start_ts above is the wall
            // clock for display only; as a timestamp it is an hour out in
            // British Summer Time.
            $cal_start = function_exists('gb_booking_moment') ? gb_booking_moment($date, $time) : $start_ts;
            $cal_end   = $cal_start + ($duration * 3600);
            $checkout_status = isset($_GET['checkout']) ? sanitize_key($_GET['checkout']) : '';
            $checkout_session_id = isset($_GET['session_id']) ? sanitize_text_field(wp_unslash($_GET['session_id'])) : '';

            if ($checkout_status === 'success' && $checkout_session_id && ($has_valid_token || $is_owner || $is_manager)) {
                $sync_result = gb_sync_booking_from_checkout_session($booking_id, $checkout_session_id);
                if (is_wp_error($sync_result)) {
                    $payment_error = 'We could not verify your Stripe payment yet. Please refresh in 10 seconds.';
                } else {
                    $payment_notice = 'Stripe payment received successfully.';
                    $post = get_post($booking_id);
                }
            }

            $payment_status = get_post_meta($booking_id, '_gb_payment_status', true);
            $uses_stripe = get_post_meta($booking_id, '_gb_payment_provider', true) === 'stripe';
            $is_paid = !$uses_stripe || $payment_status === 'paid';

            // A cancelled booking opened again from an email or the history:
            // say so, and say what came back, rather than "Booking Confirmed!".
            $is_cancelled   = get_post_status($booking_id) === 'trash' || get_post_meta($booking_id, '_gb_booking_status', true) === 'cancelled';
            // Tell the Meta Pixel about the purchase, once, if the visitor allowed it.
            if ($uses_stripe && $is_paid && !$is_cancelled && function_exists('gb_tracking_booking_confirmed')) {
                gb_tracking_booking_confirmed($booking_id);
            }
            $refunded_gbp   = (float) get_post_meta($booking_id, '_gb_refund_amount_gbp', true);
            $refund_state   = (string) get_post_meta($booking_id, '_gb_refund_status', true);
            $refund_message = '';
            if ($refunded_gbp > 0) {
                $refund_message = ($refund_state === 'refunded' ? 'This booking has been refunded in full: ' : 'This booking has been partly refunded: ')
                    . '£' . number_format($refunded_gbp, 2) . ' has gone back to your card. Refunds usually take 5 to 10 working days to show.';
            } elseif ($is_cancelled && $refund_state === 'failed') {
                $refund_message = 'Your refund is being sorted out by our team. You do not need to do anything.';
            }

            if ($uses_stripe && !$is_paid && empty($payment_error) && empty($payment_notice)) {
                $payment_notice = 'Payment is still processing. Your slot is held pending confirmation.';
            }

            $can_create_guest_account = ((int) $post->post_author === 0) && $has_valid_token && $is_paid;

            // 3. HANDLE ACCOUNT CREATION POST REQUEST
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gb_create_account']) && $can_create_guest_account) {
                if (empty($_POST['gb_create_account_nonce']) || !wp_verify_nonce($_POST['gb_create_account_nonce'], 'gb_create_account_' . $booking_id)) {
                    $msg = '<div style="color:#b91c1c; margin-bottom:10px;">Security check failed. Please refresh and try again.</div>';
                } else {
                    $password = isset($_POST['new_password']) ? (string) wp_unslash($_POST['new_password']) : '';
                    $email = get_post_meta($booking_id, '_gb_customer_email', true);
                    $name = get_post_meta($booking_id, '_gb_customer_name', true);
                    $rate_state = gb_rate_limit_check('guest_account_create', 5, HOUR_IN_SECONDS, $email);
                    $password_check = gb_validate_account_password($password);

                    if ($rate_state['blocked']) {
                        $msg = '<div style="color:#b91c1c; margin-bottom:10px;">' . esc_html(gb_get_rate_limit_message($rate_state)) . '</div>';
                    } elseif (is_wp_error($password_check)) {
                        $msg = '<div style="color:#b91c1c; margin-bottom:10px;">' . esc_html($password_check->get_error_message()) . '</div>';
                    } elseif (!email_exists($email)) {
                        gb_record_rate_limit_hit('guest_account_create', HOUR_IN_SECONDS, $email);
                        // Create User
                        $user_id = wp_create_user($email, $password, $email);
                        if (!is_wp_error($user_id)) {
                            $user = new WP_User($user_id);
                            $user->set_role('gb_customer');
                            wp_update_user(['ID' => $user_id, 'first_name' => $name, 'display_name' => $name]);

                            // Link Booking to New User
                            wp_update_post(['ID' => $booking_id, 'post_author' => $user_id]);

                            // Auto Login
                            wp_set_current_user($user_id);
                            wp_set_auth_cookie($user_id);
                            
                            // Redirect to Dashboard
                            gb_reset_rate_limit('guest_account_create', $email);
                            $verification_state = gb_prepare_new_user_email_verification($user_id, home_url('/my-account/'));
                            wp_safe_redirect($verification_state['redirect']);
                            exit;
                        }

                        $msg = '<div style="color:#b91c1c; margin-bottom:10px;">We could not create your account. Please try again.</div>';
                    } else {
                        gb_record_rate_limit_hit('guest_account_create', HOUR_IN_SECONDS, $email);
                        $msg = '<div style="color:#b91c1c; margin-bottom:10px;">An account with this email already exists.</div>';
                    }
                }
            }
            
            // ICAL LOGIC
            if (isset($_GET['download_ics'])) {
                $filename = 'booking_' . absint($booking_id) . '.ics';
                $ics_start = gmdate('Ymd\THis\Z', $cal_start);
                $ics_end   = gmdate('Ymd\THis\Z', $cal_end);
                $now       = gmdate('Ymd\THis\Z');
                $summary = preg_replace('/[\r\n]+/', ' ', 'Cleaning: ' . $service . ' with ' . $cleaner_name);
                $location = preg_replace('/[\r\n]+/', ' ', (string) $address);
                
                $ics_content = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//The Green Broom//EN\r\nBEGIN:VEVENT\r\nUID:gb-$booking_id\r\nDTSTAMP:$now\r\nDTSTART:$ics_start\r\nDTEND:$ics_end\r\nSUMMARY:$summary\r\nLOCATION:$location\r\nEND:VEVENT\r\nEND:VCALENDAR";

                header('Content-Type: text/calendar; charset=utf-8');
                header('Content-Disposition: attachment; filename=' . $filename);
                echo $ics_content;
                exit;
            }
            
            // Google Cal Link
            $g_start = gmdate('Ymd\THis\Z', $cal_start);
            $g_end   = gmdate('Ymd\THis\Z', $cal_end);
            $g_text  = urlencode("Cleaning: $service with $cleaner_name");
            $google_link = "https://calendar.google.com/calendar/render?action=TEMPLATE&text=$g_text&dates=$g_start/$g_end";
        }
    }
}

get_header();

/*
 * The confirmation wording is the last thing a customer reads after paying.
 * It reads from the page's meta (Manager OS), with these as the defaults.
 * Pages seeded with an earlier default hold it word for word, so those move
 * to the new wording; anything typed by hand is kept.
 */
$gb_bs_text = static function ( $key, $default, array $old = array() ) {
    $value = gb_page_text( $key, $default, 'booking-success' );
    return in_array( $value, $old, true ) ? $default : $value;
};
$b_paid_title = $gb_bs_text( '_gb_bs_paid_title', 'Your booking is confirmed', array( 'Booking Confirmed!' ) );
$b_pend_title = $gb_bs_text( '_gb_bs_pending_title', 'Your payment is being confirmed', array( 'Payment Pending' ) );
$b_thanks     = gb_page_text( '_gb_bs_thanks', 'Thanks, {name}.', 'booking-success' );
// The old default promised rescheduling, which the site cannot do.
$b_acct_sub   = $gb_bs_text( '_gb_bs_account_sub', 'Create a password to keep this booking in your account, where you can message your cleaner or cancel if your plans change.', array( 'Create a password to manage this appointment, reschedule, or cancel anytime.', 'Create a password to keep this booking in your account, where you can cancel it if your plans change.' ) );
// The cancellation policy, from the same settings the refund is worked out
// from (inc/refunds.php), so the promise and the refund always agree.
$b_policy     = function_exists( 'gb_refund_policy_sentence' ) ? gb_refund_policy_sentence() : '';
$b_acct_btn   = $gb_bs_text( '_gb_bs_account_btn', 'Create my account', array( 'Create Account & View Dashboard' ) );
$b_none       = $gb_bs_text( '_gb_bs_not_found', 'We could not find that booking', array( 'No Booking Found' ) );

$gb_bs_logged = is_user_logged_in();

if ( $valid ) {
    $gb_bs_email   = sanitize_email( (string) get_post_meta( $booking_id, '_gb_customer_email', true ) );
    $gb_bs_total   = (float) get_post_meta( $booking_id, '_gb_booking_total_gbp', true );
    $gb_bs_ts      = strtotime( (string) $date );
    $gb_bs_owner   = $gb_bs_logged && (int) $post->post_author === get_current_user_id();

    // Messaging happens on the cleaner's profile (#message opens it there).
    $gb_bs_msg_url = '';
    if ( $cleaner_id && get_post_type( (int) $cleaner_id ) === 'gb_cleaner' && get_post_status( (int) $cleaner_id ) === 'publish'
        && ( ! function_exists( 'gb_can_contact_cleaners' ) || gb_can_contact_cleaners() ) ) {
        $gb_bs_msg_url = get_permalink( (int) $cleaner_id ) . '#message';
    }

    if ( $is_cancelled ) {
        $gb_bs_head = 'This booking was cancelled';
        $gb_bs_lead = 'Nothing else is needed from you.';
    } elseif ( $is_paid ) {
        $gb_bs_head = $b_paid_title;
        $gb_bs_lead = str_replace( '{name}', (string) $name, $b_thanks ) . ' ' . $cleaner_name . ' is booked for your clean.';
    } else {
        $gb_bs_head = $b_pend_title;
        $gb_bs_lead = 'Your slot is held while Stripe confirms the payment. This usually takes a few seconds.';
    }
}
?>

<style>
    /* Built from the membership success page's layout (gb-success-*), the
       site's cards and buttons. Only what that layout lacks is here. */
    .gb-bs .gb-success-wrap { max-width: 680px; }
    .gb-bs .gb-bs-facts { grid-template-columns: 1fr 1fr; }
    .gb-bs .gb-success-facts .gb-bs-wide { grid-column: 1 / -1; }
    .gb-bs .gb-membership-notice { margin: 0 0 22px; }
    .gb-bs-policy { margin: -10px 0 26px; font-size: .88rem; line-height: 1.55; color: var(--text-muted); text-align: left; }
    .gb-bs-cal { margin: -24px 0 34px; font-size: .9rem; color: var(--text-muted); }
    .gb-bs-cal a { font-weight: 600; }
    .gb-bs .gb-card { text-align: left; margin: 0 0 24px; }
    .gb-bs .gb-card-head { padding-bottom: 14px; margin-bottom: 18px; }
    .gb-bs .gb-card-title { margin: 0; }
    .gb-bs .gb-hint { margin: 0 0 14px; }
    .gb-bs .gb-success-actions .gb-btn { min-height: 46px; box-sizing: border-box; }
    .gb-bs a:focus-visible, .gb-bs button:focus-visible, .gb-bs input:focus-visible { outline: 2px solid var(--color-primary); outline-offset: 2px; border-radius: 8px; }
    @media (max-width: 640px) { .gb-bs .gb-card { padding: 22px 18px; } }
</style>

<main id="main-content" class="gb-success-main gb-bs">
    <div class="gb-container gb-success-wrap">

        <?php if ( $valid ) : ?>
            <div class="gb-success-mark<?php echo ( $is_paid && ! $is_cancelled ) ? '' : ' gb-success-mark-pending'; ?>" aria-hidden="true"><?php echo $is_cancelled ? '&times;' : ( $is_paid ? '&#10003;' : '&hellip;' ); ?></div>
            <h1 class="gb-success-head"><?php echo esc_html( $gb_bs_head ); ?></h1>
            <p class="gb-success-lead"><?php echo esc_html( $gb_bs_lead ); ?></p>

            <?php if ( ! empty( $payment_error ) ) : ?>
                <p class="gb-membership-notice gb-membership-notice-error" role="alert">
                    <?php echo esc_html( $payment_error ); ?>
                    <a href="<?php echo esc_url( add_query_arg( array( 'r' => time() ) ) ); ?>" style="color:inherit; font-weight:700;">Check again</a>
                </p>
            <?php elseif ( ! $is_paid && ! $is_cancelled ) : ?>
                <p class="gb-success-pending">
                    Nothing is lost if you leave this page. Once Stripe confirms, we email you and the booking shows in your account.
                    <a href="<?php echo esc_url( add_query_arg( array( 'r' => time() ) ) ); ?>">Check again</a>.
                </p>
            <?php endif; ?>

            <?php if ( $refund_message !== '' ) : ?>
                <p class="gb-membership-notice gb-membership-notice-ok" role="status"><?php echo esc_html( $refund_message ); ?></p>
            <?php endif; ?>

            <?php /* Two columns of pairs, then the address and any refund full width, so no cell is left empty. */ ?>
            <dl class="gb-success-facts gb-bs-facts">
                <div><dt>Booking reference</dt><dd>#<?php echo (int) $booking_id; ?></dd></div>
                <div><dt>Date</dt><dd><?php echo esc_html( $gb_bs_ts ? date_i18n( 'l j F Y', $gb_bs_ts ) : $date ); ?></dd></div>
                <div><dt>Time</dt><dd><?php echo esc_html( gb_clock( strtotime( $time ) ) ); ?> to <?php echo esc_html( $end_time_display ); ?></dd></div>
                <div><dt>Cleaner</dt><dd><?php echo esc_html( $cleaner_name ); ?></dd></div>
                <div><dt>Service</dt><dd><?php echo esc_html( $service ); ?></dd></div>
                <?php if ( $gb_bs_total > 0 ) : ?>
                    <div><dt><?php echo $is_paid ? 'Total paid' : 'Total'; ?></dt><dd>&pound;<?php echo esc_html( number_format( $gb_bs_total, 2 ) ); ?></dd></div>
                <?php else : ?>
                    <div><dt>Payment</dt><dd><?php echo $is_paid ? 'Paid' : 'Not confirmed yet'; ?></dd></div>
                <?php endif; ?>
                <?php if ( trim( (string) $address ) !== '' ) : ?>
                    <div class="gb-bs-wide"><dt>Address</dt><dd><?php echo esc_html( $address ); ?></dd></div>
                <?php endif; ?>
                <?php if ( $refunded_gbp > 0 ) : ?>
                    <div class="gb-bs-wide"><dt>Refunded</dt><dd>&pound;<?php echo esc_html( number_format( $refunded_gbp, 2 ) ); ?></dd></div>
                <?php endif; ?>
            </dl>

            <?php if ( $is_paid && ! $is_cancelled && $b_policy !== '' && ! $can_create_guest_account ) : ?>
                <p class="gb-bs-policy">
                    <?php if ( $gb_bs_logged ) : ?>Need to cancel? You can from <a href="<?php echo esc_url( home_url( '/my-account/' ) ); ?>">your account</a>.<?php else : ?>Need to cancel? <a href="<?php echo esc_url( home_url( '/contact-support/' ) ); ?>">Get in touch</a> and we will sort it.<?php endif; ?>
                    <?php echo esc_html( $b_policy ); ?>
                </p>
            <?php endif; ?>

            <div class="gb-success-actions">
                <?php if ( $is_cancelled ) : ?>
                    <a class="gb-btn gb-btn-primary" href="<?php echo esc_url( home_url( '/cleaner-listings/' ) ); ?>">Find a cleaner</a>
                    <?php if ( $gb_bs_logged ) : ?>
                        <a class="gb-btn gb-btn-secondary" href="<?php echo esc_url( home_url( '/my-account/' ) ); ?>">Go to my account</a>
                    <?php endif; ?>
                <?php else : ?>
                    <?php if ( $gb_bs_logged ) : ?>
                        <a class="gb-btn gb-btn-primary" href="<?php echo esc_url( home_url( '/my-account/' ) . ( $gb_bs_owner ? '#gb-upcoming' : '' ) ); ?>"><?php echo $gb_bs_owner ? 'View my booking' : 'Go to my account'; ?></a>
                    <?php elseif ( ! $can_create_guest_account ) : ?>
                        <a class="gb-btn gb-btn-primary" href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( home_url( '/my-account/' ) ), home_url( '/login/' ) ) ); ?>">Log in to see your bookings</a>
                    <?php endif; ?>
                    <?php if ( $gb_bs_msg_url !== '' ) : ?>
                        <a class="gb-btn gb-btn-secondary" href="<?php echo esc_url( $gb_bs_msg_url ); ?>">Message <?php echo esc_html( $cleaner_name ); ?></a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if ( $is_paid && ! $is_cancelled ) : ?>
                <p class="gb-bs-cal">
                    Add it to your calendar:
                    <a href="<?php echo esc_url( $google_link ); ?>" target="_blank" rel="noopener">Google Calendar</a>
                    or
                    <a href="<?php echo esc_url( add_query_arg( array( 'bid' => $booking_id, 't' => $access_token, 'download_ics' => 1 ), home_url( '/booking-success' ) ) ); ?>">Apple or Outlook (.ics)</a>
                </p>

                <div class="gb-card">
                    <div class="gb-card-head"><h2 class="gb-card-title">What happens next</h2></div>
                    <ol class="gb-apply-timeline">
                        <li class="is-done"><span class="gb-step-num" aria-hidden="true">&#10003;</span><span><strong>Confirmation email sent</strong><small><?php echo $gb_bs_email !== '' ? 'The details are on their way to ' . esc_html( $gb_bs_email ) . '.' : 'The details are on their way to you by email.'; ?></small></span></li>
                        <li class="is-done"><span class="gb-step-num" aria-hidden="true">&#10003;</span><span><strong><?php echo esc_html( $cleaner_name ); ?> has your booking</strong><small>We have sent them the date, time and address.</small></span></li>
                        <li class="is-current"><span class="gb-step-num" aria-hidden="true">3</span><span><strong>Anything they should know?</strong><small>Parking, pets or how to get in: message <?php echo esc_html( $cleaner_name ); ?> <?php echo ( $gb_bs_logged || $can_create_guest_account ) ? 'from your account' : 'from their profile'; ?> before the day.</small></span></li>
                    </ol>
                </div>
            <?php endif; ?>

            <?php if ( $can_create_guest_account ) : ?>
                <form method="post" class="gb-card">
                    <input type="hidden" name="gb_create_account" value="1">
                    <?php wp_nonce_field( 'gb_create_account_' . $booking_id, 'gb_create_account_nonce' ); ?>
                    <div class="gb-card-head"><h2 class="gb-card-title">Keep this booking in an account</h2></div>
                    <p class="gb-hint"><?php echo esc_html( $b_acct_sub ); ?><?php echo $b_policy !== '' ? ' ' . esc_html( $b_policy ) : ''; ?></p>
                    <?php echo $msg; ?>
                    <label class="gb-label" for="gb-bs-password">Create a password</label>
                    <input id="gb-bs-password" type="password" name="new_password" class="gb-input" required autocomplete="new-password" aria-describedby="gb-bs-password-help">
                    <p id="gb-bs-password-help" class="gb-hint" style="margin-top:8px;">At least 10 characters, with upper and lower case letters and a number.</p>
                    <button type="submit" class="gb-btn gb-btn-primary gb-btn-block"><?php echo esc_html( $b_acct_btn ); ?></button>
                </form>
            <?php endif; ?>

        <?php else : ?>
            <h1 class="gb-success-head"><?php echo esc_html( $b_none ); ?></h1>
            <p class="gb-success-lead">
                The link may be incomplete or out of date.
                <?php echo $gb_bs_logged ? 'All your bookings are in your account.' : 'If you have an account, your bookings are all there. Otherwise, use the link in your confirmation email.'; ?>
            </p>
            <div class="gb-success-actions">
                <?php if ( $gb_bs_logged ) : ?>
                    <a class="gb-btn gb-btn-primary" href="<?php echo esc_url( home_url( '/my-account/' ) ); ?>">Go to my account</a>
                <?php else : ?>
                    <a class="gb-btn gb-btn-primary" href="<?php echo esc_url( add_query_arg( 'redirect_to', rawurlencode( home_url( '/my-account/' ) ), home_url( '/login/' ) ) ); ?>">Log in to see your bookings</a>
                <?php endif; ?>
                <a class="gb-btn gb-btn-secondary" href="<?php echo esc_url( home_url( '/cleaner-listings/' ) ); ?>">Find a cleaner</a>
            </div>
        <?php endif; ?>

        <p class="gb-success-help">
            Something not right? <a href="<?php echo esc_url( home_url( '/contact-support/' ) ); ?>">Get in touch</a> and we will sort it.
        </p>
    </div>
</main>

<?php get_footer(); ?>
