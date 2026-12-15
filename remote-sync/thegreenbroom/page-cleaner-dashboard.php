<?php
/* Template Name: Cleaner Dashboard */

if ( ! is_user_logged_in() ) { wp_redirect( home_url('/login') ); exit; }

$gb_preview = gb_cleaner_preview_context();
$gb_page_user = $gb_preview ? $gb_preview['user'] : wp_get_current_user();
$first_name   = get_user_meta( $gb_page_user->ID, 'first_name', true ) ?: $gb_page_user->display_name;

$gb_resolve_booking_flow = static function($booking_id, $post_status = '') {
    $flow_status = sanitize_key((string) get_post_meta($booking_id, '_gb_booking_status', true));
    if ($flow_status !== '') {
        return $flow_status;
    }

    if ($post_status === 'publish') {
        return 'confirmed';
    }
    if ($post_status === 'trash') {
        return 'cancelled';
    }
    return 'pending_payment';
};

// Data Query
$args = array('post_type' => 'gb_cleaner', 'p' => $gb_preview ? $gb_preview['id'] : 0, 'author' => $gb_page_user->ID, 'posts_per_page' => 1, 'post_status' => ['publish', 'pending', 'draft']);
$cleaner_query = new WP_Query($args);
if (!$cleaner_query->have_posts()) {
    get_header();
gb_cleaner_preview_toolbar($gb_preview);
    get_template_part('template-parts/cleaner-no-profile');
    get_footer();
    return;
}
get_header();
gb_cleaner_preview_toolbar($gb_preview);

$cleaner_id = 0; $profile_link = '#'; $is_verified = false; $earnings = '0.00'; $jobs_done = 0; $rating = '–'; // No reviews yet: a dash, not an invented 5.0. $view_count = 0;
$sub_status = 'trial';
$is_live = false; $profile_status = 'draft'; $view_count = 0;

if ( $cleaner_query->have_posts() ) {
    $post = $cleaner_query->posts[0];
    $cleaner_id = $post->ID;
    $profile_status = $post->post_status;
    $profile_link = get_permalink( $cleaner_id );
    $hourly_rate = get_post_meta($cleaner_id, 'hourly_rate', true) ?: 15;
    /*
 * Same rule the customer sees. Deriving this from post status alone meant the
 * dashboard said "Verified" while the public badge was withheld, with nothing
 * telling the cleaner which check was outstanding.
 */
$is_live      = ($post->post_status === 'publish');
$is_verified  = function_exists('gb_cleaner_is_fully_verified')
    ? gb_cleaner_is_fully_verified($post->ID)
    : $is_live;
    
    // Get Subscription Status from profile meta
    $sub_status = get_post_meta($cleaner_id, '_gb_subscription_status', true) ?: 'trial'; 
    
    /*
     * The real rating, computed from approved reviews - the same figure the
     * public profile shows.
     *
     * This used to read _gb_rating, a number typed by hand into the manager
     * dashboard. A cleaner could be told they were rated 4.8 while their own
     * public profile said "no reviews yet".
     */
    $rating_data  = function_exists('gb_get_cleaner_rating') ? gb_get_cleaner_rating($cleaner_id) : ['average' => 0.0, 'rated' => 0];
    $rating_value = (float) $rating_data['average'];
    if ($rating_value > 0) {
        $rating = number_format($rating_value, 1, '.', '');
    }

    // Stats Calc
    $bookings = get_posts([
        'post_type' => 'gb_booking',
        'meta_key' => '_gb_booking_cleaner_id',
        'meta_value' => $cleaner_id,
        'numberposts' => -1,
        'post_status' => ['publish', 'pending'],
    ]);
    $now_ts = current_time('timestamp');
    $gb_upcoming = [];
    foreach ($bookings as $job) {
        $booking_post_status = get_post_status($job->ID);
        $flow_status = $gb_resolve_booking_flow($job->ID, $booking_post_status ?: '');
        if ($flow_status === 'cancelled') {
            continue;
        }

        $booking_ts = strtotime(get_post_meta($job->ID, '_gb_booking_date', true) . ' ' . get_post_meta($job->ID, '_gb_booking_time', true));
        $payment_status = sanitize_key((string) get_post_meta($job->ID, '_gb_payment_status', true));
        // Jobs still to come, for "Your next jobs" below.
        if ($booking_ts >= $now_ts && ($flow_status === 'confirmed' || $payment_status === 'paid')) {
            $gb_upcoming[] = [
                'ts'       => $booking_ts,
                'hours'    => (float) (get_post_meta($job->ID, '_gb_booking_duration', true) ?: 2),
                'service'  => (string) get_post_meta($job->ID, '_gb_booking_service', true),
                'customer' => strtok(trim((string) get_post_meta($job->ID, '_gb_customer_name', true)), ' ') ?: 'Customer',
                'address'  => (string) get_post_meta($job->ID, '_gb_customer_address', true),
            ];
        }
        if ($booking_ts < $now_ts && ($flow_status === 'confirmed' || $payment_status === 'paid')) {
            $jobs_done++;

            $cleaner_net = (float) get_post_meta($job->ID, '_gb_cleaner_payout_estimate_gbp', true);
            if ($cleaner_net <= 0) {
                $booking_total = (float) get_post_meta($job->ID, '_gb_booking_total_gbp', true);
                $platform_fee = (float) get_post_meta($job->ID, '_gb_platform_fee_gbp', true);
                if ($booking_total > 0) {
                    $cleaner_net = max(0, $booking_total - $platform_fee);
                } else {
                    $duration = (float) (get_post_meta($job->ID, '_gb_booking_duration', true) ?: 2);
                    $cleaner_net = $duration * $hourly_rate;
                }
            }

            $earnings += $cleaner_net;
        }
    }
    $earnings = number_format($earnings, 2);
    usort($gb_upcoming, static function ($a, $b) { return $a['ts'] <=> $b['ts']; });
    $view_count = (int) get_post_meta($cleaner_id, '_gb_profile_views', true);
}

// Membership Badge Logic
$listing_state = $cleaner_id ? gb_identity_listing_state($cleaner_id) : ['label'=>'No subscription', 'paid'=>false];
$sub_label = $listing_state['label'];
// "Team profile" is the team's word for a profile they created; to the cleaner it is simply free.
if ($sub_label === 'Team profile') { $sub_label = 'Free listing'; }
$sub_class = $listing_state['paid'] ? 'gb-badge-success' : 'gb-badge-warning';
// Outside the areas we cover: nothing is being reviewed, so say paused.
$gb_pilot_paused = $cleaner_id && function_exists('gb_cleaner_pilot_paused') && gb_cleaner_pilot_paused($cleaner_id);
?>

<div class="gb-page-wrapper" style="padding-top:0;">
    
    <div class="gb-hero-sm">
        <div class="gb-container" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:20px;">
            <div style="text-align:left;">
                <div style="display:flex; align-items:center; flex-wrap:wrap; gap:12px;">
                    <h1 style="margin:0;">Hello, <?php echo esc_html(function_exists('gb_first_name_only') ? gb_first_name_only($first_name) : $first_name); ?>!</h1>
                    <span class="gb-badge <?php echo $sub_class; ?>" style="margin-top:5px;"><?php echo $sub_label; ?></span>
                    <?php if (!$is_live): ?>
                        <?php // Sits beside the subscription pill so the two read as one status line. ?>
                        <?php $gb_hero_declined = $cleaner_id && function_exists('gb_cleaner_is_declined') && gb_cleaner_is_declined($cleaner_id); ?>
                        <span class="gb-badge <?php echo $gb_hero_declined ? 'gb-badge-danger' : 'gb-badge-warning'; ?>" style="margin-top:5px;"><?php echo $gb_hero_declined ? 'Not accepted' : ($gb_pilot_paused ? 'Paused' : ($profile_status === 'pending' ? 'In review' : 'Setup incomplete')); ?></span>
                    <?php endif; ?>
                </div>
                <p>Here is what's happening with your business today.</p>
            </div>
            <?php if($is_live): ?>
                <?php // Live means the profile exists and is bookable; the badge is separate. ?>
                <a href="<?php echo esc_url($profile_link); ?>" target="_blank" class="gb-btn gb-btn-secondary">View Public Profile ↗</a>
            <?php endif; ?>
        </div>
    </div>

    <?php
    /*
     * A cleaner who cannot be booked has to be told, on the screen they
     * actually open.
     *
     * The listing says "Not taking bookings" to customers and the manager
     * dashboard shows the Connect status, so everybody could see this except
     * the one person who can fix it. A cleaner signs up, completes their
     * profile, gets verified, and then waits for work that cannot reach them,
     * with nothing anywhere telling them why.
     *
     * Only shown while it is true, and it names the next action rather than
     * the internal reason - "Stripe onboarding incomplete" is our vocabulary,
     * not theirs.
     */
    $gb_block = function_exists('gb_cleaner_booking_block_reason')
        ? gb_cleaner_booking_block_reason($cleaner_id)
        : true;
    ?>
    <?php if ($gb_pilot_paused): ?><div class="gb-container"><?php gb_pilot_notice(); ?></div><?php endif; ?>
    <?php
    /*
     * Signed up but not submitted yet: this is where most cleaners stop.
     * Instead of one line of instructions, show exactly what is done, what is
     * left, and help with the step people get stuck on (the DBS), so finishing
     * feels close. Each item opens the form at the right section.
     */
    $gb_declined = $cleaner_id && function_exists('gb_cleaner_is_declined') && gb_cleaner_is_declined($cleaner_id);
    $gb_applying = $cleaner_id && !$is_live && !$gb_pilot_paused && !$gb_declined && $profile_status !== 'pending' && $gb_block === 'not_live';
    if ($gb_declined): ?>
        <div class="gb-container" style="margin-top:-50px; position:relative; z-index:10;">
            <div class="gb-card" style="padding:20px 24px; margin-bottom:20px;">
                <h2 style="margin:0 0 6px; font-size:1.15rem;">Your application was not accepted</h2>
                <?php $gb_dr = (string) get_post_meta($cleaner_id, '_gb_decline_reason', true); ?>
                <?php if ($gb_dr !== ''): ?><p style="margin:0 0 8px;"><?php echo nl2br(esc_html($gb_dr)); ?></p><?php endif; ?>
                <p style="margin:0; font-size:14px; color:var(--text-muted);">Your ID and DBS certificate have been deleted. Questions? <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/contact-support/'), $gb_preview)); ?>">Contact the team</a>.</p>
            </div>
        </div>
    <?php endif;
    if ($gb_applying):
        // The same four steps as the application form (inc/application-steps.php).
        $gb_steps = [];
        $gb_n = 0;
        foreach (gb_application_steps($cleaner_id) as $gb_k => $gb_st) {
            $gb_n++;
            $gb_steps[] = ['done' => $gb_st['done'], 'short' => 'Step ' . $gb_n . ': ' . $gb_st['label'], 'url' => gb_application_step_url($gb_k), 'waiting' => $gb_st['state'] === 'waiting'];
        }
        $gb_done  = count(array_filter(array_column($gb_steps, 'done')));
        $gb_total = count($gb_steps);
        $gb_left  = $gb_total - $gb_done;
        $gb_next_url = gb_application_step_url();
        $gb_title = $gb_left === 0 ? 'Everything is ready: send your application' : ($gb_left === 1 ? 'Just one step left' : 'You are ' . $gb_left . ' steps away from sending your application');
    ?>
        <div class="gb-container" style="margin-top:-50px; position:relative; z-index:10;">
            <div class="gb-card" style="padding:20px 24px; margin-bottom:20px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:12px 20px; flex-wrap:wrap;">
                    <div style="min-width:0;">
                        <h2 style="margin:0 0 2px; font-size:1.15rem;"><?php echo esc_html($gb_title); ?></h2>
                        <p style="margin:0; font-size:14px; color:var(--text-muted);"><?php echo (int) $gb_done; ?> of <?php echo (int) $gb_total; ?> steps done, about ten minutes in all. No DBS yet? You can send your application without it.</p>
                    </div>
                    <a href="<?php echo esc_url(gb_cleaner_preview_link($gb_next_url, $gb_preview)); ?>" class="gb-btn gb-btn-primary" style="white-space:nowrap;"><?php echo $gb_left === 0 ? 'Send my application' : ($gb_done === 0 ? 'Start my application' : 'Continue my application'); ?></a>
                </div>
                <div style="height:6px; background:#e8f5e9; border-radius:999px; overflow:hidden; margin:14px 0 12px;" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $gb_total; ?>" aria-valuenow="<?php echo (int) $gb_done; ?>" aria-label="Application progress">
                    <div style="height:100%; width:<?php echo (int) round($gb_done / $gb_total * 100); ?>%; background:var(--color-primary);"></div>
                </div>
                <ul style="display:flex; flex-wrap:wrap; gap:6px 20px; margin:0; padding:0; list-style:none; font-size:13.5px;">
                    <?php foreach ($gb_steps as $gb_s): ?>
                        <li style="display:flex; align-items:center; gap:7px;">
                            <span aria-hidden="true" style="width:16px; height:16px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:10px; font-weight:800; <?php echo $gb_s['done'] ? 'background:var(--color-primary); color:#fff;' : 'border:1.5px solid #cbd5e1; color:transparent;'; ?>">&#10003;</span>
                            <?php if ($gb_s['done']): ?>
                                <span style="color:var(--text-muted);"><?php echo esc_html($gb_s['short']); ?><span class="screen-reader-text"><?php echo $gb_s['done'] ? ' (done)' : ''; ?></span></span>
                            <?php else: ?>
                                <a href="<?php echo esc_url(gb_cleaner_preview_link($gb_s['url'], $gb_preview)); ?>" style="font-weight:600;"><?php echo esc_html($gb_s['short']); ?></a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($gb_block !== true && !$gb_pilot_paused && empty($gb_applying) && empty($gb_declined)): ?>
        <div class="gb-container" style="margin-top:-50px; position:relative; z-index:10;">
            <div style="background:#fffbeb; border:1px solid #fde68a; border-radius:12px; padding:20px 22px; margin-bottom:20px;">
                <div style="font-weight:800; color:#92400e; font-size:16px; margin-bottom:6px;">
                    <?php echo $gb_block === 'not_live' ? ($profile_status === 'pending' ? 'Your application is with our team' : 'Next: complete your verification') : ($gb_block === 'paused' ? 'Online booking is paused for now' : 'Customers cannot book you yet'); ?>
                </div>
                <p style="margin:0 0 14px; color:#92400e; font-size:14px; line-height:1.65;">
                    <?php if ($gb_block === 'paused'): ?>
                        The team has paused online booking across The Green Broom for a short while. There is nothing
                        you need to do: your profile stays up, and customers can book you again as soon as it is back on.
                    <?php elseif ($gb_block === 'listing_inactive'): ?>
                        Your listing subscription is not active, so customers cannot find or book you. Restart it
                        from Become a Cleaner and your profile goes straight back on.
                    <?php elseif ($gb_block === 'not_live'): ?>
                        <?php if ($profile_status === 'pending' && gb_dbs_on_its_way($cleaner_id)): ?>
                            We are checking your ID and references now. Your DBS certificate is the last thing we need:
                            add it as soon as it arrives and you can go live once we have seen it.
                        <?php elseif ($profile_status === 'pending'): ?>
                            Your documents and references have been submitted. You do not need to send them again.
                            While we review them, you can finish your photo, services and availability.
                        <?php else: ?>
                            Your application has not been submitted yet. Add your photo ID, DBS certificate,
                            two references and signed terms. You can save part of the form and return later.
                        <?php endif; ?>
                    <?php elseif ($gb_block === 'fully_booked'): ?>
                        You have marked yourself as fully booked, so new customers cannot book you. Change your
                        availability on Edit Profile when you have space again.
                    <?php elseif ($gb_block === 'not_connected'): ?>
                        Your profile is live, but we have no way to pay you, so the Book Now button is hidden on your
                        listing. Setting up payouts takes a few minutes and is done securely with Stripe, who handle
                        the payments &mdash; we never see your bank details.
                    <?php else: ?>
                        You have started setting up payouts but Stripe still needs something from you. Until that is
                        finished we cannot pay you, so the Book Now button stays hidden on your listing. Picking up
                        where you left off usually takes a couple of minutes.
                    <?php endif; ?>
                </p>
                <?php
                $gb_block_cta = [
                    'listing_inactive' => ['/join/', 'Restart my listing'],
                    'not_live'         => $profile_status === 'pending' ? (gb_dbs_on_its_way($cleaner_id) ? ['/verify-profile/?step=documents', 'Add my DBS'] : ['/edit-profile/', 'Finish my profile']) : ['/verify-profile/', 'Continue my application'],
                    'fully_booked'     => ['/edit-profile/', 'Update my availability'],
                    'not_connected'    => ['/settings/', 'Set up payouts'],
                ];
                list($gb_cta_url, $gb_cta_label) = isset($gb_block_cta[$gb_block]) ? $gb_block_cta[$gb_block] : ['/settings/', 'Finish setting up payouts'];
                ?>
                <?php if ($gb_block !== 'paused'): ?>
                    <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url($gb_cta_url), $gb_preview)); ?>" class="gb-btn gb-btn-primary" style="text-decoration:none;"><?php echo esc_html($gb_cta_label); ?></a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="gb-container" style="margin-top:<?php echo $gb_block !== true ? '0' : '-50px'; ?>; position:relative; z-index:10;">
        <?php
        /*
         * Not a requirement, so not a warning: a friendly nudge. Listings
         * without a photo fall back to a grey silhouette and look noticeably
         * worse beside those with one, and the client asked for cleaners to be
         * encouraged to add one. Disappears as soon as a photo is set.
         */
        ?>
        <?php if ($cleaner_id && !has_post_thumbnail($cleaner_id) && empty($gb_declined)): ?>
            <div style="display:flex; gap:16px; align-items:center; flex-wrap:wrap; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:12px; padding:18px 22px; margin-bottom:20px;">
                <div style="font-size:2rem; line-height:1;">📸</div>
                <div style="flex:1 1 260px;">
                    <div style="font-weight:800; color:#166534; font-size:16px; margin-bottom:4px;">Add a profile photo</div>
                    <p style="margin:0; color:#166534; font-size:14px; line-height:1.6;">
                        Help customers recognise you with a clear, friendly photo. This is optional
                        and is separate from the ID needed for verification.
                    </p>
                </div>
                <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/edit-profile/#photo'), $gb_preview)); ?>" class="gb-btn gb-btn-primary" style="text-decoration:none; white-space:nowrap;">Add your photo</a>
            </div>
        <?php endif; ?>
        <?php if (!$is_live): ?>
            <?php
            // Until they are live the figures below can only be zero, which is
            // no reason to carry on. Show what finishing gets them instead.
            ?>
            <?php if (empty($gb_declined)): ?>
            <div class="gb-grid-4 mb-20">
                <?php foreach ([['3 months', 'Free to start'], ['0%', 'Commission taken'], ['Insured', 'Cover included'], ['Local', 'Customers near you']] as $gb_perk): ?>
                    <div class="gb-card text-center">
                        <span style="font-size:2rem; font-weight:800; color:var(--color-primary); display:block;"><?php echo esc_html($gb_perk[0]); ?></span>
                        <span style="font-size:0.8rem; text-transform:uppercase; color:var(--text-muted); font-weight:700;"><?php echo esc_html($gb_perk[1]); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        <?php else: ?>
        <?php
        /*
         * The jobs coming up, first. Cleaners could see what they had earned
         * but not where they were going next.
         */
        $gb_next = array_slice(isset($gb_upcoming) ? $gb_upcoming : [], 0, 5);
        ?>
        <div class="gb-card mb-20" id="gb-next-jobs">
            <div class="gb-card-head">
                <h2 class="gb-card-title">Your next jobs</h2>
                <?php if (!empty($gb_upcoming)): ?><span class="gb-badge gb-badge-success"><?php echo count($gb_upcoming); ?> booked</span><?php endif; ?>
            </div>
            <?php if ($gb_next): ?>
                <ul class="gb-job-list">
                    <?php foreach ($gb_next as $gb_job): ?>
                        <li class="gb-job">
                            <div class="gb-job-when">
                                <strong><?php echo esc_html(date_i18n('D j M', $gb_job['ts'])); ?></strong>
                                <span><?php echo esc_html(function_exists('gb_clock') ? gb_clock($gb_job['ts']) : date_i18n('g:ia', $gb_job['ts'])); ?></span>
                            </div>
                            <div class="gb-job-what">
                                <strong><?php echo esc_html(($gb_job['service'] !== '' ? $gb_job['service'] : 'Clean') . ' for ' . $gb_job['customer']); ?></strong>
                                <span><?php echo esc_html(rtrim(rtrim(number_format($gb_job['hours'], 1), '0'), '.') . ' hours' . ($gb_job['address'] !== '' ? ' · ' . $gb_job['address'] : '')); ?></span>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/inbox/'), $gb_preview)); ?>" class="gb-btn gb-btn-secondary gb-btn-sm">Message a customer</a>
            <?php else: ?>
                <p class="gb-hint" style="margin:0 0 12px;">No jobs booked yet. Keep your working week up to date so customers can book you.</p>
                <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/schedule/'), $gb_preview)); ?>" class="gb-btn gb-btn-secondary gb-btn-sm">Check my working week</a>
            <?php endif; ?>
        </div>
        <div class="gb-grid-4 mb-20">
            <div class="gb-card text-center">
                <span style="font-size:2rem; font-weight:800; color:var(--color-primary); display:block;">£<?php echo $earnings; ?></span>
                <span style="font-size:0.8rem; text-transform:uppercase; color:var(--text-muted); font-weight:700;">Earnings</span>
            </div>
            <div class="gb-card text-center">
                <span style="font-size:2rem; font-weight:800; color:var(--color-primary); display:block;"><?php echo $jobs_done; ?></span>
                <span style="font-size:0.8rem; text-transform:uppercase; color:var(--text-muted); font-weight:700;">Jobs Done</span>
            </div>
            <div class="gb-card text-center">
                <span style="font-size:2rem; font-weight:800; color:var(--color-primary); display:block;"><?php echo $rating; ?></span>
                <span style="font-size:0.8rem; text-transform:uppercase; color:var(--text-muted); font-weight:700;">Rating</span>
            </div>
            <div class="gb-card text-center">
                <span style="font-size:2rem; font-weight:800; color:var(--color-primary); display:block;"><?php echo $view_count; ?></span>
                <span style="font-size:0.8rem; text-transform:uppercase; color:var(--text-muted); font-weight:700;">Views</span>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($is_live && function_exists('gb_referral_link') && ($gb_ref_link = gb_referral_link($cleaner_id)) !== ''): ?>
            <?php
            /*
             * Recommend a cleaner (inc/referrals.php). When a friend who joins
             * from this link is verified and has done their first job, this
             * cleaner gets their own DBS fee refunded (once).
             */
            $gb_own_refund = function_exists('gb_referrer_refund_state') ? gb_referrer_refund_state($cleaner_id) : '';
            /*
             */
            $gb_ref_count = count(gb_referrals_made_by($cleaner_id, true)); // Live cleaners only: "joined" means working with us.
            $gb_ref_share = 'I clean with The Green Broom and thought you would like it. Join with my link: ' . $gb_ref_link;
            ?>
            <div class="gb-card mb-20" id="gb-recommend">
                <div class="gb-card-head">
                    <h2 class="gb-card-title">Know a great cleaner?</h2>
                    <?php if ($gb_ref_count): ?><span class="gb-badge gb-badge-success"><?php echo (int) $gb_ref_count; ?> joined</span><?php endif; ?>
                </div>
                <p class="gb-hint" style="margin-top:0;"><?php echo $gb_own_refund === 'refunded'
                    ? 'Thank you for recommending cleaners. Your DBS fee has been refunded. Keep sharing your link.'
                    : ($gb_own_refund === 'due'
                        ? 'Someone you recommended is verified and has done their first job, so your DBS refund is on its way. Thank you.'
                        : 'Share your link. When someone joins, gets verified and does their first job, we refund the cost of your DBS certificate.'); ?></p>
                <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                    <input class="gb-input" id="gb-ref-link" type="text" readonly value="<?php echo esc_attr($gb_ref_link); ?>" style="flex:1 1 260px; min-width:0;" aria-label="Your recommendation link">
                    <button type="button" class="gb-btn gb-btn-secondary" data-copy="#gb-ref-link">Copy link</button>
                    <a class="gb-btn gb-btn-primary" href="<?php echo esc_url('https://wa.me/?text=' . rawurlencode($gb_ref_share)); ?>" target="_blank" rel="noopener">Share on WhatsApp</a>
                </div>
            </div>
            <script>
            document.querySelectorAll('[data-copy]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var input = document.querySelector(btn.getAttribute('data-copy'));
                    if (!input) return;
                    input.select();
                    var done = function () { var t = btn.textContent; btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = t; }, 1800); };
                    if (navigator.clipboard) { navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); }); }
                    else { document.execCommand('copy'); done(); }
                });
            });
            </script>
        <?php endif; ?>

        <h2 class="mb-20">Manage Your Business</h2>
        
        <div class="gb-grid-3">
            <a href="<?php echo gb_cleaner_preview_link(home_url('/edit-profile'), $gb_preview); ?>" class="gb-card">
                <div style="font-size:2rem; margin-bottom:15px;">👤</div>
                <h3 class="gb-card-title">Edit Profile</h3>
                <p style="color:var(--text-muted); font-size:0.9rem;">Update bio, photos & rates.</p>
            </a>
            
            <a href="<?php echo $gb_pilot_paused ? '#gb-pilot-notice' : gb_cleaner_preview_link(home_url('/schedule'), $gb_preview); ?>" class="gb-card" <?php if ($gb_pilot_paused): ?>aria-disabled="true" style="opacity:.55; cursor:not-allowed;"<?php endif; ?>>
                <div style="font-size:2rem; margin-bottom:15px;">📅</div>
                <h3 class="gb-card-title">Schedule<?php echo $gb_pilot_paused ? ' · Paused' : ''; ?></h3>
                <p style="color:var(--text-muted); font-size:0.9rem;">Set your availability.</p>
            </a>

            <a href="<?php echo gb_cleaner_preview_link(home_url('/inbox'), $gb_preview); ?>" class="gb-card">
                <div style="font-size:2rem; margin-bottom:15px;">💬</div>
                <h3 class="gb-card-title">Messages</h3>
                <p style="color:var(--text-muted); font-size:0.9rem;">Reply to customers.</p>
            </a>

            <a href="<?php echo $gb_pilot_paused ? '#gb-pilot-notice' : gb_cleaner_preview_link(home_url('/verify-profile'), $gb_preview); ?>" class="gb-card" <?php if ($gb_pilot_paused): ?>aria-disabled="true" style="opacity:.55; cursor:not-allowed;"<?php endif; ?>>
                <div style="display:flex; justify-content:space-between; align-items:flex-start;">
                    <div style="font-size:2rem; margin-bottom:15px;">🛡️</div>
                    <?php if($is_verified): ?>
                        <span class="gb-badge gb-badge-success">Verified</span>
                    <?php elseif($is_live): ?>
                        <span class="gb-badge" style="background:#fffbeb; color:#92400e; border:1px solid #fde68a;">Checks due</span>
                    <?php elseif ($gb_pilot_paused): ?>
                        <span class="gb-badge gb-badge-warning">Paused</span>
                    <?php elseif ($profile_status === 'pending'): ?>
                        <span class="gb-badge gb-badge-warning">In review</span>
                    <?php else: ?>
                        <span class="gb-badge gb-badge-danger">Complete setup</span>
                    <?php endif; ?>
                </div>
                <h3 class="gb-card-title"><?php echo $is_live ? 'Verification' : 'Your application'; ?><?php echo $gb_pilot_paused ? ' · Paused' : ''; ?></h3>
                <p style="color:var(--text-muted); font-size:0.9rem;"><?php echo $is_live ? 'Your checks, and your DBS renewal.' : ($profile_status === 'pending' ? 'Sent. See what happens next, and what to do while you wait.' : 'Four short steps. Your DBS can follow later.'); ?></p>
            </a>

            <a href="<?php echo gb_cleaner_preview_link(home_url('/settings'), $gb_preview); ?>" class="gb-card">
                <div style="font-size:2rem; margin-bottom:15px;">⚙️</div>
                <h3 class="gb-card-title">Settings</h3>
                <p style="color:var(--text-muted); font-size:0.9rem;">Manage your account and subscription.</p>
            </a>

            <a href="<?php echo gb_cleaner_preview_link(home_url('/contact-support'), $gb_preview); ?>" class="gb-card">
                <div style="font-size:2rem; margin-bottom:15px;">❓</div>
                <h3 class="gb-card-title">Support</h3>
                <p style="color:var(--text-muted); font-size:0.9rem;">Contact the team.</p>
            </a>
        </div>

        <h2 class="mb-20" style="margin-top:35px;">Cleaner Resources</h2>
        <div class="gb-grid-3">
            <a href="<?php echo esc_url(home_url('/eco-products')); ?>" class="gb-card">
                <div style="font-size:2rem; margin-bottom:15px;">🌿</div>
                <h3 class="gb-card-title">Eco Cleaning Products Guide</h3>
                <p style="color:var(--text-muted); font-size:0.9rem;">Open the public guide to eco-friendly cleaning products.</p>
            </a>
            <a href="<?php echo esc_url(function_exists('gb_get_resource_url') ? gb_get_resource_url('cleaner-handbook') : '#'); ?>" target="_blank" rel="noopener" class="gb-card">
                <div style="font-size:2rem; margin-bottom:15px;">📘</div>
                <h3 class="gb-card-title">Cleaner Handbook</h3>
                <p style="color:var(--text-muted); font-size:0.9rem;">Read the welcome and information booklet.</p>
            </a>
            <a href="<?php echo esc_url(function_exists('gb_get_resource_url') ? gb_get_resource_url('certificate-of-insurance') : '#'); ?>" target="_blank" rel="noopener" class="gb-card">
                <div style="font-size:2rem; margin-bottom:15px;">🛡️</div>
                <h3 class="gb-card-title">Insurance Certificate</h3>
                <p style="color:var(--text-muted); font-size:0.9rem;">View The Green Broom insurance certificate.</p>
            </a>
        </div>
    </div>
</div>
<?php get_footer(); ?>
