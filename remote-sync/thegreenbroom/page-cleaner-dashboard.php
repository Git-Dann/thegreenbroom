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
    foreach ($bookings as $job) {
        $booking_post_status = get_post_status($job->ID);
        $flow_status = $gb_resolve_booking_flow($job->ID, $booking_post_status ?: '');
        if ($flow_status === 'cancelled') {
            continue;
        }

        $booking_ts = strtotime(get_post_meta($job->ID, '_gb_booking_date', true) . ' ' . get_post_meta($job->ID, '_gb_booking_time', true));
        $payment_status = sanitize_key((string) get_post_meta($job->ID, '_gb_payment_status', true));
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
    $view_count = (int) get_post_meta($cleaner_id, '_gb_profile_views', true);
}

// Membership Badge Logic
$listing_state = $cleaner_id ? gb_identity_listing_state($cleaner_id) : ['label'=>'No subscription', 'paid'=>false];
$sub_label = $listing_state['label'];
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
                        <span class="gb-badge gb-badge-warning" style="margin-top:5px;"><?php echo $gb_pilot_paused ? 'Paused' : ($profile_status === 'pending' ? 'In review' : 'Setup incomplete'); ?></span>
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
    $gb_applying = $cleaner_id && !$is_live && !$gb_pilot_paused && $profile_status !== 'pending' && $gb_block === 'not_live';
    if ($gb_applying):
        $gb_gaps = function_exists('gb_get_cleaner_vetting_gaps') ? gb_get_cleaner_vetting_gaps($cleaner_id) : [];
        $gb_steps = [
            ['done' => true, 'label' => 'Create your account', 'help' => 'Done. Welcome to The Green Broom.', 'anchor' => ''],
            ['done' => !in_array('Phone', $gb_gaps, true), 'label' => 'Add your phone number', 'help' => 'So we can reach you about your application.', 'anchor' => '#gb-contact'],
            ['done' => !in_array('ID', $gb_gaps, true), 'label' => 'Upload your photo ID', 'help' => 'A passport or driving licence. A clear photo or scan is fine.', 'anchor' => '#gb-document-id'],
            ['done' => !in_array('DBS', $gb_gaps, true), 'label' => 'Upload your Basic DBS certificate', 'help' => 'dbs', 'anchor' => '#gb-document-dbs'],
            ['done' => !in_array('Ref 1', $gb_gaps, true) && !in_array('Ref 2', $gb_gaps, true), 'label' => 'Add two character references', 'help' => 'Two people who know you and are not relatives. We contact them, not you.', 'anchor' => '#gb-reference-1'],
            ['done' => !in_array('Terms', $gb_gaps, true), 'label' => 'Sign the Terms of Association', 'help' => 'Read and sign online in a couple of minutes.', 'anchor' => '#gb-terms'],
        ];
        $gb_done  = count(array_filter(array_column($gb_steps, 'done')));
        $gb_total = count($gb_steps);
        $gb_left  = $gb_total - $gb_done;
        $gb_next_anchor = '';
        foreach ($gb_steps as $gb_s) { if (!$gb_s['done']) { $gb_next_anchor = $gb_s['anchor']; break; } }
        $gb_title = $gb_left === 0 ? 'Everything is ready: submit your application' : ($gb_left === 1 ? 'Just one step left' : 'You are ' . $gb_left . ' steps away from going live');
    ?>
        <div class="gb-container" style="margin-top:-50px; position:relative; z-index:10;">
            <div class="gb-card" style="padding:24px 26px; margin-bottom:20px;">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:16px; flex-wrap:wrap;">
                    <div style="flex:1 1 320px;">
                        <div style="font-size:0.8rem; text-transform:uppercase; color:var(--text-muted); font-weight:700; letter-spacing:.04em;">Finish your application</div>
                        <h2 style="margin:6px 0 6px; font-size:1.5rem;"><?php echo esc_html($gb_title); ?></h2>
                        <p style="margin:0; color:var(--text-muted); font-size:15px; line-height:1.6;">
                            Once it is in and checked, your profile goes live and local customers can start booking you.
                            Everything you add is saved, so you can do it in stages.
                        </p>
                    </div>
                    <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/verify-profile/' . $gb_next_anchor), $gb_preview)); ?>" class="gb-btn gb-btn-primary" style="text-decoration:none; white-space:nowrap;"><?php echo $gb_left === 0 ? 'Submit my application' : 'Continue my application'; ?></a>
                </div>

                <div style="margin:18px 0 6px; display:flex; justify-content:space-between; font-size:13px; font-weight:700; color:var(--color-primary);">
                    <span><?php echo (int) $gb_done; ?> of <?php echo (int) $gb_total; ?> done</span>
                </div>
                <div style="height:10px; background:#e8f5e9; border-radius:999px; overflow:hidden;" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $gb_total; ?>" aria-valuenow="<?php echo (int) $gb_done; ?>" aria-label="Application progress">
                    <div style="height:100%; width:<?php echo (int) round($gb_done / $gb_total * 100); ?>%; background:var(--color-primary); border-radius:999px;"></div>
                </div>

                <ol style="list-style:none; margin:18px 0 0; padding:0;">
                    <?php foreach ($gb_steps as $gb_s): ?>
                        <li style="display:flex; gap:14px; align-items:flex-start; padding:12px 0; border-top:1px solid #f1f5f9;">
                            <span aria-hidden="true" style="flex:0 0 26px; width:26px; height:26px; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-weight:800; font-size:14px; <?php echo $gb_s['done'] ? 'background:var(--color-primary); color:#fff;' : 'border:2px solid #cbd5e1; color:transparent;'; ?>">&#10003;</span>
                            <div style="flex:1 1 auto; min-width:0;">
                                <?php if ($gb_s['done'] || $gb_s['anchor'] === ''): ?>
                                    <strong style="display:block; color:<?php echo $gb_s['done'] ? 'var(--text-muted)' : 'inherit'; ?>;"><?php echo esc_html($gb_s['label']); ?><span class="screen-reader-text"><?php echo $gb_s['done'] ? ' (done)' : ''; ?></span></strong>
                                <?php else: ?>
                                    <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/verify-profile/' . $gb_s['anchor']), $gb_preview)); ?>" style="display:block; font-weight:800; color:inherit;"><?php echo esc_html($gb_s['label']); ?></a>
                                <?php endif; ?>
                                <?php if (!$gb_s['done']): ?>
                                    <span style="display:block; color:var(--text-muted); font-size:14px; line-height:1.55; margin-top:2px;">
                                        <?php if ($gb_s['help'] === 'dbs'): ?>
                                            Not got one yet? You can apply online on <a href="https://www.gov.uk/request-copy-criminal-record" target="_blank" rel="noopener">GOV.UK</a> and add it here when it arrives. Carry on with the other steps meanwhile.
                                        <?php else: ?>
                                            <?php echo esc_html($gb_s['help']); ?>
                                        <?php endif; ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ol>
                <p style="margin:14px 0 0; font-size:14px; color:var(--text-muted);">Stuck on anything? <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/contact-support/'), $gb_preview)); ?>">Ask the team</a> and we will help.</p>
            </div>
        </div>
    <?php endif; ?>
    <?php if ($gb_block !== true && !$gb_pilot_paused && empty($gb_applying)): ?>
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
                        <?php if ($profile_status === 'pending'): ?>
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
                    'not_live'         => $profile_status === 'pending' ? ['/edit-profile/', 'Finish my profile'] : ['/verify-profile/', 'Continue my verification'],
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
        <?php if ($cleaner_id && !has_post_thumbnail($cleaner_id)): ?>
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
            <div class="gb-grid-4 mb-20">
                <?php foreach ([['3 months', 'Free to start'], ['0%', 'Commission taken'], ['Insured', 'Cover included'], ['Local', 'Customers near you']] as $gb_perk): ?>
                    <div class="gb-card text-center">
                        <span style="font-size:2rem; font-weight:800; color:var(--color-primary); display:block;"><?php echo esc_html($gb_perk[0]); ?></span>
                        <span style="font-size:0.8rem; text-transform:uppercase; color:var(--text-muted); font-weight:700;"><?php echo esc_html($gb_perk[1]); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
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
                <h3 class="gb-card-title">Get Verified<?php echo $gb_pilot_paused ? ' · Paused' : ''; ?></h3>
                <p style="color:var(--text-muted); font-size:0.9rem;">Photo ID, a Basic DBS and two references.</p>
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
