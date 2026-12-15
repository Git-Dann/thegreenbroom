<?php
/* Template Name: Custom Register */
if ( is_user_logged_in() ) { wp_safe_redirect( gb_get_post_login_redirect_url( wp_get_current_user() ) ); exit; }
$msg = '';

if ( $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['gb_register']) ) {
    if (empty($_POST['gb_register_nonce']) || !wp_verify_nonce($_POST['gb_register_nonce'], 'gb_register_action')) {
        $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">⚠️ Security check failed. Please refresh and try again.</div>';
    } else {
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $name = isset($_POST['full_name']) ? sanitize_text_field(wp_unslash($_POST['full_name'])) : (isset($_POST['first_name']) ? sanitize_text_field(wp_unslash($_POST['first_name'])) : '');
        // "olivia colligan" -> "Olivia Colligan" on their profile and in Manager OS.
        if (function_exists('gb_tidy_person_name')) { $name = gb_tidy_person_name($name); }
        $pass = isset($_POST['password']) ? (string) wp_unslash($_POST['password']) : '';
        $type = isset($_POST['user_type']) ? sanitize_text_field(wp_unslash($_POST['user_type'])) : 'customer';
        $service_area = isset($_POST['service_area']) ? sanitize_text_field(wp_unslash($_POST['service_area'])) : '';
        $terms_accepted = ! empty($_POST['terms_acceptance']);
        $rate_state = gb_rate_limit_check('register', 5, HOUR_IN_SECONDS, $email);
        $password_check = gb_validate_account_password($pass);

        if ($rate_state['blocked']) {
            $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">⚠️ ' . esc_html(gb_get_rate_limit_message($rate_state)) . '</div>';
        } elseif ($type === 'cleaner' && $service_area === 'outside' && function_exists('gb_waitlist_add')) {
            /*
             * Outside the areas we recruit in: rather than turning them away,
             * put them on the waiting list. They are emailed an invitation
             * when the team adds their area. No account is made.
             */
            $gb_wait_area = isset($_POST['waitlist_area']) ? sanitize_text_field(wp_unslash($_POST['waitlist_area'])) : '';
            $gb_wait_rate = gb_rate_limit_check('cleaner_waitlist', 3, HOUR_IN_SECONDS, '');
            if ($gb_wait_rate['blocked']) {
                $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">' . esc_html(gb_get_rate_limit_message($gb_wait_rate)) . '</div>';
            } elseif (!is_email($email) || $gb_wait_area === '' || trim($name) === '') {
                $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">Please give your name, email and the town or area where you clean.</div>';
            } else {
                gb_record_rate_limit_hit('cleaner_waitlist', HOUR_IN_SECONDS, '');
                gb_waitlist_add($name, $email, $gb_wait_area);
                $gb_waitlisted = $gb_wait_area;
            }
        } elseif ($type === 'cleaner' && !gb_application_area_allowed($service_area)) {
            $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">We currently accept cleaners serving ' . esc_html(implode(' or ', gb_application_areas())) . '. Choose the area where you will provide cleaning. If you work elsewhere, please contact the team before applying.</div>';
        } elseif ( ! is_email($email) ) {
            $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">⚠️ Please enter a valid email address.</div>';
        } elseif ( ! $terms_accepted ) {
            $agreement_name = $type === 'customer' ? "Subscribers' Terms of Association" : 'Terms & Conditions';
            $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">⚠️ Please confirm that you have read and agree to the ' . esc_html( $agreement_name ) . '.</div>';
        } elseif ( is_wp_error($password_check) ) {
            $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">⚠️ ' . esc_html($password_check->get_error_message()) . '</div>';
        } elseif ( email_exists($email) ) {
            gb_record_rate_limit_hit('register', HOUR_IN_SECONDS, $email);
            $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">⚠️ Email already registered.</div>';
        } elseif ( $type === 'cleaner' && function_exists('gb_identity_email_belongs_to_account') && gb_identity_email_belongs_to_account($email) ) {
            /*
             * The same inbox written differently: J.Smith@gmail.com,
             * jsmith+2@googlemail.com and jsmith@gmail.com all deliver to one
             * person. A second cleaner account from it was how the free three
             * months were being taken again, so it is refused here and they are
             * pointed at the account they already have.
             */
            gb_record_rate_limit_hit('register', HOUR_IN_SECONDS, $email);
            $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">It looks like you already have an account. <a href="' . esc_url(home_url('/login/')) . '">Log in</a> or <a href="' . esc_url(home_url('/lost-password/')) . '">reset your password</a>.</div>';
        } else {
            gb_record_rate_limit_hit('register', HOUR_IN_SECONDS, $email);
            $uid = wp_create_user($email, $pass, $email);
            if(!is_wp_error($uid)) {
                wp_update_user(['ID'=>$uid, 'first_name'=>$name, 'display_name'=>$name]);
                update_user_meta($uid, '_gb_terms_accepted', '1');
                update_user_meta($uid, '_gb_terms_accepted_at', current_time('mysql'));
                if ($type === 'customer') {
                    update_user_meta($uid, '_gb_subscriber_terms_accepted', '1');
                    update_user_meta($uid, '_gb_subscriber_terms_accepted_at', current_time('mysql'));
                    update_user_meta($uid, '_gb_subscriber_terms_accepted_version', function_exists('gb_get_subscriber_terms_of_association_version') ? gb_get_subscriber_terms_of_association_version() : 'current');
                }
                $u = new WP_User($uid);

                // They clicked a price before they had an account. Hold on to
                // it so their account page can offer it back, rather than
                // losing the thing they were actually trying to do.
                $chosen_plan = isset($_POST['gb_plan']) ? sanitize_key(wp_unslash($_POST['gb_plan'])) : '';
                if ($chosen_plan !== '' && function_exists('gb_membership_set_pending_plan')) {
                    gb_membership_set_pending_plan($uid, $chosen_plan);
                }
                
                if($type === 'cleaner') {
                    $u->set_role('gb_cleaner');
                    $pid = wp_insert_post(['post_title'=>$name, 'post_type'=>'gb_cleaner', 'post_status'=>'draft', 'post_author'=>$uid]);
                    // No made-up rate: the cleaner sets their own before going live.
                    update_post_meta($pid, '_gb_application_service_area', $service_area);
                    gb_set_cleaner_location($pid, $service_area);
                    gb_sync_cleaner_verification_state($pid, 'draft');
                    if ($pid && !is_wp_error($pid)) {
                        gb_notify_application_started($pid);
                        // Who recommended them: a referral link, or a name they typed.
                        if (function_exists('gb_referral_capture_on_register')) {
                            gb_referral_capture_on_register($pid,
                                isset($_POST['gb_ref']) ? sanitize_text_field(wp_unslash($_POST['gb_ref'])) : '',
                                isset($_POST['referred_by']) ? wp_unslash($_POST['referred_by']) : '');
                        }
                        // A web address that matches how their name is shown (inc/cleaner-display-name.php).
                        if (function_exists('gb_sync_cleaner_slug')) { gb_sync_cleaner_slug($pid); }
                    }
                    // Fingerprint them (sign-up IP included, which is only
                    // known now) and flag a likely second account. Allowed
                    // through either way: see inc/identity-guard.php.
                    if (function_exists('gb_identity_on_cleaner_registered')) {
                        gb_identity_on_cleaner_registered($uid);
                    }
                    wp_set_current_user($uid); wp_set_auth_cookie($uid);
                    if (function_exists('gb_track')) {
                        gb_track('cleaner_signup', 'CompleteRegistration', ['content_name' => 'Cleaner', 'status' => true], ['user_id' => $uid, 'email' => $email]);
                    }
                    $verification_state = gb_prepare_new_user_email_verification($uid, home_url('/verify-profile'));
                    wp_safe_redirect($verification_state['redirect']); exit;
                } else {
                    $u->set_role('gb_customer');
                    wp_set_current_user($uid); wp_set_auth_cookie($uid);
                    if (function_exists('gb_track')) {
                        gb_track('customer_signup', 'CompleteRegistration', ['content_name' => 'Customer', 'status' => true], ['user_id' => $uid, 'email' => $email]);
                    }
                    $verification_state = gb_prepare_new_user_email_verification($uid, home_url('/my-account/'));
                    wp_safe_redirect($verification_state['redirect']); exit;
                }
            }

            $msg = '<div class="gb-badge gb-badge-danger" style="display:block; margin-bottom:15px;">⚠️ We could not create your account. Please try again.</div>';
        }
    }
}
get_header(); 
?>

<main id="main-content" class="gb-auth-wrapper">
    <div class="gb-card gb-auth-card">
        <h1 class="text-center">Create Account</h1>
        <p class="text-center text-muted mb-20">Join The Green Broom today.</p>
        <?php echo $msg; ?>

        <?php if (!empty($gb_waitlisted)): ?>
            <div class="gb-membership-notice gb-membership-notice-ok" role="status" style="text-align:left;">
                <strong>You are on the waiting list.</strong> We will email you as soon as we start taking cleaners in <?php echo esc_html($gb_waitlisted); ?>. Thank you for your interest in The Green Broom.
            </div>
            <p class="text-center"><a href="<?php echo esc_url(home_url('/')); ?>">Back to the home page</a></p>
        <?php else: ?>
        <form method="post">
            <input type="hidden" name="gb_register" value="1">
            <?php wp_nonce_field('gb_register_action', 'gb_register_nonce'); ?>
            <?php
            // Carried through from a price they clicked while logged out.
            $gb_reg_plan = isset($_GET['plan']) ? sanitize_key(wp_unslash($_GET['plan'])) : '';
            $gb_reg_cat  = function_exists('gb_subscription_catalogue') ? gb_subscription_catalogue() : [];
            if ($gb_reg_plan !== '' && isset($gb_reg_cat[$gb_reg_plan])) :
            ?>
                <input type="hidden" name="gb_plan" value="<?php echo esc_attr($gb_reg_plan); ?>">
                <p class="gb-reg-plan-note">Creating your account first &mdash; we will pick up <strong><?php echo esc_html($gb_reg_cat[$gb_reg_plan]['label']); ?></strong> straight after.</p>
            <?php endif; ?>
            <div class="gb-form-group">
                <label class="gb-label" for="register-user-type">I want to...</label>
                <select id="register-user-type" name="user_type" class="gb-input">
                    <option value="customer">Book a Clean</option>
                    <option value="cleaner" <?php selected(isset($_POST['user_type']) ? $_POST['user_type'] : ($_GET['type'] ?? ''), 'cleaner'); ?>>Work as Cleaner</option>
                </select>
            </div>
            <div id="gb-application-area" class="gb-form-group">
                <label class="gb-label" for="register-service-area">Where will you provide cleaning?</label>
                <select id="register-service-area" name="service_area" class="gb-input">
                    <option value="">Choose your service area</option>
                    <?php foreach (gb_application_areas() as $area): ?><option value="<?php echo esc_attr($area); ?>" <?php selected($service_area ?? '', $area); ?>><?php echo esc_html($area); ?></option><?php endforeach; ?>
                    <option value="outside" <?php selected($service_area ?? '', 'outside'); ?>>Outside these areas</option>
                </select>
                <p style="font-size:13px; color:#64748b;">We are taking cleaners in <?php echo esc_html(implode(', ', gb_application_areas())); ?>. Somewhere else? Choose "Outside these areas" and we will let you know when we reach you.</p>
            </div>
            <div id="gb-waitlist-area" class="gb-form-group" hidden>
                <label class="gb-label" for="register-waitlist-area">Which town or area do you clean in?</label>
                <input id="register-waitlist-area" type="text" name="waitlist_area" class="gb-input" maxlength="80" placeholder="e.g. Warrington" value="<?php echo esc_attr(isset($_POST['waitlist_area']) ? sanitize_text_field(wp_unslash($_POST['waitlist_area'])) : ''); ?>">
                <p style="font-size:13px; color:#64748b;">We will add you to our waiting list and email you when we start taking cleaners there. You will not need a password yet.</p>
            </div>
            <div class="gb-form-group"><label class="gb-label" for="register-full-name">Full Name</label><input id="register-full-name" type="text" name="full_name" class="gb-input" required autocomplete="name" value="<?php echo isset($_POST['full_name']) ? esc_attr(sanitize_text_field(wp_unslash($_POST['full_name']))) : ''; ?>"></div>
            <div class="gb-form-group"><label class="gb-label" for="register-email">Email Address</label><input id="register-email" type="email" name="email" class="gb-input" required autocomplete="email" value="<?php echo isset($_POST['email']) ? esc_attr(sanitize_text_field(wp_unslash($_POST['email']))) : ''; ?>"></div>
            <?php
            /*
             * What a cleaner applicant is told here has to match what the
             * pricing panel on Become a Cleaner promised them a click earlier,
             * so the free-trial line is read from the same stored field the
             * panel prints. Edit it once in Settings and both agree.
             *
             * "Booking link coming soon" was a leftover placeholder on a live
             * page and is gone.
             */
            $gb_reg_free = function_exists('gb_pricing_field') ? trim((string) gb_pricing_field('_gb_price_clean_free')) : '';
            $gb_reg_show_free = $gb_reg_free !== '' && (!function_exists('gb_pricing_panel_enabled') || gb_pricing_panel_enabled('cleaner'));
            ?>
            <p id="gb-cleaner-signup-note" style="display:none; margin:0 0 18px; padding:12px 14px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; color:#166534; font-size:13px; line-height:1.5;"><?php if ($gb_reg_show_free): ?><strong><?php echo esc_html($gb_reg_free); ?>.</strong> Nothing to pay today. <?php endif; ?>Your application takes about ten minutes: photo ID, two references and a Basic DBS certificate. No DBS yet? You can apply without one and add it later.</p>
            <?php
            // Arrived from a Green Broom cleaner's referral link (inc/referrals.php).
            $gb_ref_code = isset($_REQUEST['ref']) ? sanitize_text_field(wp_unslash($_REQUEST['ref'])) : (isset($_POST['gb_ref']) ? sanitize_text_field(wp_unslash($_POST['gb_ref'])) : '');
            $gb_ref_from = ($gb_ref_code !== '' && function_exists('gb_referral_cleaner_by_code')) ? gb_referral_cleaner_by_code($gb_ref_code) : 0;
            ?>
            <?php if ($gb_ref_from): ?>
                <input type="hidden" name="gb_ref" value="<?php echo esc_attr($gb_ref_code); ?>">
                <p id="gb-referral-note" style="margin:0 0 18px; padding:12px 14px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; color:#166534; font-size:13px; line-height:1.5;"><strong><?php echo esc_html(function_exists('gb_cleaner_public_name') ? gb_cleaner_public_name($gb_ref_from) : get_the_title($gb_ref_from)); ?> recommended you.</strong> Once you are verified and have done your first job, we will refund the cost of your DBS certificate.</p>
            <?php else: ?>
                <div class="gb-form-group" id="gb-referred-by-group" hidden>
                    <label class="gb-label" for="register-referred-by">Recommended by a Green Broom cleaner? (optional)</label>
                    <input id="register-referred-by" type="text" name="referred_by" class="gb-input" maxlength="80" placeholder="Their name" value="<?php echo esc_attr(isset($_POST['referred_by']) ? sanitize_text_field(wp_unslash($_POST['referred_by'])) : ''); ?>">
                    <p style="margin:8px 0 0; font-size:12px; color:#64748b;">Recommended cleaners get their DBS fee refunded once they are verified and have done their first job.</p>
                </div>
            <?php endif; ?>
            <div class="gb-form-group" id="gb-register-password-group">
                <label class="gb-label" for="register-password">Password</label>
                <input id="register-password" type="password" name="password" class="gb-input" required minlength="10" autocomplete="new-password" aria-describedby="register-password-help">
                <p id="register-password-help" style="margin:8px 0 0; font-size:12px; color:#64748b;">Use at least 10 characters with upper and lower case letters plus a number.</p>
            </div>
            <label id="gb-register-terms" style="display:flex; gap:10px; align-items:flex-start; margin:0 0 18px; font-size:13px; line-height:1.5; color:#334155;">
                <input type="checkbox" name="terms_acceptance" value="1" required style="margin-top:3px;" <?php checked(!empty($_POST['terms_acceptance'])); ?>>
                <span id="gb-terms-acceptance-copy">I have read and agree to the <a id="gb-terms-acceptance-link" href="<?php echo esc_url(function_exists('gb_get_subscriber_terms_page_url') ? gb_get_subscriber_terms_page_url() : home_url('/subscribers-terms-of-association/')); ?>" target="_blank" rel="noopener">Subscribers' Terms of Association</a>.</span>
            </label>
            <button type="submit" class="gb-btn gb-btn-primary gb-btn-block" id="gb-register-submit">Sign Up</button>
        </form>
        <?php endif; ?>
        
        <p class="text-center mt-20" style="font-size:0.9rem;">
            Already have an account? <a href="<?php echo home_url('/login'); ?>">Log In</a>
        </p>
    </div>
</main>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var typeSelect = document.querySelector('select[name="user_type"]');
    var cleanerNote = document.getElementById('gb-cleaner-signup-note');
    var termsLink = document.getElementById('gb-terms-acceptance-link');
    if (!typeSelect || !cleanerNote || !termsLink) return;
    var updateCleanerNote = function () {
        var isCleaner = typeSelect.value === 'cleaner';
        document.getElementById('gb-application-area').hidden = !isCleaner;
        document.getElementById('register-service-area').required = isCleaner;
        cleanerNote.style.display = isCleaner ? 'block' : 'none';
        termsLink.href = isCleaner ? '<?php echo esc_url(function_exists('gb_get_terms_page_url') ? gb_get_terms_page_url() : home_url('/terms/')); ?>' : '<?php echo esc_url(function_exists('gb_get_subscriber_terms_page_url') ? gb_get_subscriber_terms_page_url() : home_url('/subscribers-terms-of-association/')); ?>';
        termsLink.textContent = isCleaner ? 'Terms & Conditions' : "Subscribers' Terms of Association";
    };
    // Outside the recruitment areas: a waiting list, not an account.
    var areaSelect = document.getElementById('register-service-area');
    var updateWaitlist = function () {
        var waiting = typeSelect.value === 'cleaner' && areaSelect && areaSelect.value === 'outside';
        document.getElementById('gb-waitlist-area').hidden = !waiting;
        document.getElementById('register-waitlist-area').required = waiting;
        document.getElementById('gb-register-password-group').hidden = waiting;
        document.getElementById('gb-register-terms').style.display = waiting ? 'none' : 'flex';
        document.getElementById('register-password').required = !waiting;
        document.querySelector('input[name="terms_acceptance"]').required = !waiting;
        cleanerNote.style.display = (typeSelect.value === 'cleaner' && !waiting) ? 'block' : 'none';
        var refGroup = document.getElementById('gb-referred-by-group');
        if (refGroup) { refGroup.hidden = !(typeSelect.value === 'cleaner' && !waiting); }
        var refNote = document.getElementById('gb-referral-note');
        if (refNote) { refNote.style.display = (typeSelect.value === 'cleaner' && !waiting) ? 'block' : 'none'; }
        document.getElementById('gb-register-submit').textContent = waiting ? 'Join the waiting list' : 'Sign Up';
    };
    typeSelect.addEventListener('change', function () { updateCleanerNote(); updateWaitlist(); });
    if (areaSelect) { areaSelect.addEventListener('change', updateWaitlist); }
    updateCleanerNote();
    updateWaitlist();
});
</script>
<?php get_footer(); ?>
