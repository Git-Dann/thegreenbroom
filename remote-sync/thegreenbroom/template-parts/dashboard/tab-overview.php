<?php
// --- 1. DATA AGGREGATION ---
$current_user = wp_get_current_user();
$user_name = !empty($current_user->first_name) ? $current_user->first_name : $current_user->display_name;
$current_hour = (int) current_time('G');
$greeting = ($current_hour < 12) ? 'Good Morning' : (($current_hour < 18) ? 'Good Afternoon' : 'Good Evening');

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

// Professional Stats
$cleaner_counts = wp_count_posts('gb_cleaner');
$active_pros = (int) $cleaner_counts->publish;
$pending_pros = (int) $cleaner_counts->pending;

// Subscription Stats
$subs_query = new WP_Query([
    'post_type'      => 'gb_cleaner',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'no_found_rows'  => true,
    'meta_query'     => [
        ['key' => '_gb_subscription_status', 'value' => 'active'],
    ],
]);
$active_subs_count = count($subs_query->posts);
$mrr_estimate = $active_subs_count * 25; // £25/mo model
wp_reset_postdata();

// Booking, Revenue, and Service Mix Stats
$booking_ids = get_posts([
    'post_type'      => 'gb_booking',
    'post_status'    => ['publish', 'pending'],
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);
$total_jobs = 0;
$total_revenue = 0.0;
$service_counts = [
    'standard'   => 0,
    'deep'       => 0,
    'move'       => 0,
    'commercial' => 0,
];
$now_ts = current_time('timestamp');

// The key figures: bookings this week (Monday to Sunday) and revenue this month.
$gb_week_start  = strtotime('monday this week', $now_ts);
$gb_week_end    = $gb_week_start + 7 * DAY_IN_SECONDS;
$gb_month_start = strtotime(date('Y-m-01 00:00:00', $now_ts));
$gb_week_bookings = 0;
$gb_month_revenue = 0.0;

foreach ($booking_ids as $booking_id) {
    $post_status = get_post_status($booking_id) ?: '';
    $flow_status = $gb_resolve_booking_flow($booking_id, $post_status);
    $payment_status = sanitize_key((string) get_post_meta($booking_id, '_gb_payment_status', true));
    $booking_ts = strtotime(get_post_meta($booking_id, '_gb_booking_date', true) . ' ' . get_post_meta($booking_id, '_gb_booking_time', true));
    if ($flow_status !== 'cancelled' && $booking_ts >= $gb_week_start && $booking_ts < $gb_week_end) {
        $gb_week_bookings++;
    }
    $is_future = $booking_ts >= $now_ts;
    $is_cancelled = $flow_status === 'cancelled';
    $is_countable_job = !$is_cancelled && !$is_future && ($flow_status === 'confirmed' || $payment_status === 'paid');

    if (!$is_countable_job) {
        continue;
    }

    $total_jobs++;
    $stored_total = get_post_meta($booking_id, '_gb_booking_total_gbp', true);
    if (is_numeric($stored_total) && (float) $stored_total > 0) {
        $gb_job_value = (float) $stored_total;
    } else {
        $cleaner_id = (int) get_post_meta($booking_id, '_gb_booking_cleaner_id', true);
        $duration = (float) (get_post_meta($booking_id, '_gb_booking_duration', true) ?: 2);
        $rate = (float) (get_post_meta($cleaner_id, 'hourly_rate', true) ?: 15);
        $gb_job_value = $duration * $rate;
    }
    $total_revenue += $gb_job_value;
    if ($booking_ts >= $gb_month_start) {
        $gb_month_revenue += $gb_job_value;
    }

    $service_name = strtolower(trim((string) get_post_meta($booking_id, '_gb_booking_service', true)));
    if (strpos($service_name, 'deep') !== false) {
        $service_counts['deep']++;
    } elseif (strpos($service_name, 'move') !== false || strpos($service_name, 'tenancy') !== false) {
        $service_counts['move']++;
    } elseif (strpos($service_name, 'commercial') !== false) {
        $service_counts['commercial']++;
    } else {
        $service_counts['standard']++;
    }
}

$service_total = array_sum($service_counts);
$job_counts = [0, 0, 0, 0];
if ($service_total > 0) {
    $job_counts = [
        round(($service_counts['standard'] / $service_total) * 100),
        round(($service_counts['deep'] / $service_total) * 100),
        round(($service_counts['move'] / $service_total) * 100),
        round(($service_counts['commercial'] / $service_total) * 100),
    ];
}

// SEO Widget Stats
$post_ids = get_posts([
    'post_type'      => 'post',
    'post_status'    => ['publish', 'draft', 'pending'],
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);
$seo_total = 0;
$seo_count = 0;
foreach ($post_ids as $post_id) {
    $seo_total += (int) get_post_meta($post_id, '_gb_seo_score', true);
    $seo_count++;
}
$avg_seo_score = $seo_count ? (int) round($seo_total / $seo_count) : 0;
$seo_bar_width = max(0, min(100, $avg_seo_score));

// Content Draft Widget
$latest_draft = get_posts([
    'post_type'      => 'post',
    'post_status'    => ['draft', 'pending'],
    'posts_per_page' => 1,
    'orderby'        => 'modified',
    'order'          => 'DESC',
]);
$latest_draft_post = !empty($latest_draft) ? $latest_draft[0] : null;
$draft_counts = wp_count_posts('post');
$draft_total = (int) $draft_counts->draft + (int) $draft_counts->pending;

// Satisfaction Widget
$cleaner_ids = get_posts([
    'post_type'      => 'gb_cleaner',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);
$rating_weighted_sum = 0.0;
$rating_review_total = 0;
$rating_simple_sum = 0.0;
$rating_simple_count = 0;
foreach ($cleaner_ids as $cleaner_id) {
    /*
     * Computed from approved reviews, not from the numbers that used to be
     * typed into the cleaner editor. A headline average a manager reads as
     * real has to be built from real reviews.
     */
    $rating_data = function_exists('gb_get_cleaner_rating') ? gb_get_cleaner_rating($cleaner_id) : ['average' => 0.0, 'rated' => 0];
    $rating  = (float) $rating_data['average'];
    $reviews = (int) $rating_data['rated'];

    if ($rating > 0) {
        $rating_simple_sum += $rating;
        $rating_simple_count++;
    }
    if ($rating > 0 && $reviews > 0) {
        $rating_weighted_sum += ($rating * $reviews);
        $rating_review_total += $reviews;
    }
}

if ($rating_review_total > 0) {
    $avg_rating = round($rating_weighted_sum / $rating_review_total, 1);
} elseif ($rating_simple_count > 0) {
    $avg_rating = round($rating_simple_sum / $rating_simple_count, 1);
} else {
    $avg_rating = 0.0;
}

// Page + Service Widgets
$core_slugs = ['home', 'what-cleaners-do', 'cleaner-listings'];
$front_id = (int) get_option('page_on_front');
$core_pages_live = 0;

if ($front_id && get_post_status($front_id) === 'publish') {
    $core_pages_live++;
}
foreach ($core_slugs as $core_slug) {
    $page = get_page_by_path($core_slug);
    if ($page && $page->post_status === 'publish') {
        if ($front_id && (int) $page->ID === $front_id) {
            continue;
        }
        $core_pages_live++;
    }
}

$service_post_counts = wp_count_posts('gb_service');
$active_services_count = (int) $service_post_counts->publish;
?>

<style>
    /* Compact Dashboard UI */
    .gb-overview-header { margin-bottom: 25px; display: flex; justify-content: space-between; align-items: flex-end; }
    .gb-overview-header h1 { font-size: 24px; color: #1b5e20; margin: 0; font-weight: 800; }
    
    /* Widgets, stat cards and the overview grid now live in style.css,
       so every tab can use them and not just this one. */

    /* Standardized Buttons */
    .gb-quick-action-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }

    /* Needs you, in brief: one row per section, each opening the panel there. */
    .gb-ov-needs { margin-bottom: 24px; }
    .gb-ov-needs .gb-os-body { padding: 0; }
    .gb-ov-needs-row { display: flex; align-items: center; gap: 12px; padding: 12px 20px; }
    .gb-ov-needs-row + .gb-ov-needs-row { border-top: 1px solid #f1f5f9; }
    .gb-ov-needs-row > .dashicons { flex: 0 0 auto; font-size: 18px; width: 18px; height: 18px; color: #2e7d32; }
    .gb-ov-needs-text { flex: 1 1 auto; min-width: 0; font-size: 13px; color: #64748b; line-height: 1.4; }
    .gb-ov-needs-text strong { color: #0f172a; margin-right: 4px; }
    .gb-ov-needs-text .gb-ov-needs-brief { display: block; margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .gb-ov-needs-row .gb-row-btn { flex: 0 0 auto; height: 34px; padding: 0 14px; box-sizing: border-box; cursor: pointer; font-family: inherit; }
    .gb-ov-empty { padding: 18px 20px; font-size: 13.5px; color: #64748b; }
    .gb-ov-figures { margin-bottom: 24px; }
    .gb-ov-figures a.gb-widget { text-decoration: none; color: inherit; }
    .gb-ov-figures .gb-stat-label { color: #64748b; }
    .gb-ov-hint { font-size: 12px; color: #64748b; margin-top: 8px; }
    .gb-ov-more > summary .gb-acc-title a { color: #2e7d32; font-weight: 700; }
    .gb-ov-more .gb-acc-body { padding-top: 16px; }
    .gb-ov-more .gb-stat-label { color: #64748b; }
    .gb-ov-more .gb-widget-head .dashicons { font-size: 14px; width: 14px; height: 14px; color: #2e7d32; vertical-align: -3px; margin-right: 4px; }
    @media (max-width: 640px) {
        .gb-ov-needs-row { padding: 12px 16px; }
        .gb-ov-needs-row .gb-row-btn { height: 38px; }
        .gb-ov-figures { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
        .gb-ov-figures .gb-widget-body { padding: 16px 14px; }
        .gb-ov-figures .gb-stat-val { font-size: 24px; }
    }

    /* Charts */
    .gb-chart-container { display: flex; align-items: flex-end; gap: 10px; height: 60px; margin-top: 5px; }
    .gb-chart-bar { background: #10b981; width: 100%; border-radius: 4px 4px 0 0; }

</style>

<?php
// Everything waiting on the team, worked out once for this page and the panel.
$gb_todo_items  = isset($gb_todo) ? $gb_todo : (function_exists('gb_manager_todo_items') ? gb_manager_todo_items() : []);
$gb_todo_count  = count($gb_todo_items);
$gb_todo_groups = function_exists('gb_manager_todo_groups') ? gb_manager_todo_groups() : [];
$gb_todo_by     = [];
foreach ($gb_todo_items as $gb_t) {
    $gb_todo_by[$gb_t['group'] ?? 'other'][] = $gb_t;
}
// The same number as "Applications (N)" on the Cleaners page.
$gb_app_count = function_exists('gb_applicant_tracker_rows') ? count(gb_applicant_tracker_rows()) : $pending_pros;
?>

<?php gb_os_header_open($greeting . ', ' . $user_name, ['eyebrow' => 'Dashboard', 'sub' => 'How The Green Broom is doing on ' . date_i18n('l j F Y') . '.']); ?>
    <div class="gb-os-header-actions">
        <button type="button" class="gb-needs-btn" data-needs-open aria-controls="gb-needs-panel" aria-expanded="false">
            <span class="dashicons dashicons-bell" aria-hidden="true"></span> Needs you
            <?php if ($gb_todo_count): ?><span class="gb-nav-count"><?php echo (int) $gb_todo_count; ?><span class="screen-reader-text" style="position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0);"> waiting</span></span><?php endif; ?>
        </button>
        <a href="<?php echo home_url(); ?>" target="_blank" class="gb-btn-small-os" style="background: #2e7d32; color: #fff; border: none; padding: 10px 20px; height: 40px; box-sizing: border-box; display: inline-flex; align-items: center;">View Live Site ↗</a>
    </div>
</div>

<section class="gb-os-card gb-ov-needs" aria-labelledby="gb-ov-needs-title">
    <div class="gb-os-head"><div class="gb-os-head-content">
        <h2 class="gb-os-title" id="gb-ov-needs-title" style="margin:0;"><span class="dashicons dashicons-bell" aria-hidden="true"></span> Needs you<?php if ($gb_todo_count): ?> <span class="gb-todo-count"><?php echo (int) $gb_todo_count; ?></span><?php endif; ?></h2>
    </div></div>
    <div class="gb-os-body">
        <?php if (!$gb_todo_count): ?>
            <div class="gb-ov-empty">Nothing is waiting on you right now.</div>
        <?php endif; ?>
        <?php foreach ($gb_todo_groups + ['other' => ['label' => 'Other', 'icon' => 'dashicons-flag']] as $gb_gk => $gb_g): ?>
            <?php if (empty($gb_todo_by[$gb_gk])) { continue; }
            $gb_first = $gb_todo_by[$gb_gk][0];
            $gb_n     = count($gb_todo_by[$gb_gk]);
            // One or two: what they are. More: the first few names.
            if ($gb_n <= 2) {
                $gb_brief = implode(' · ', array_map(static function ($gb_t) {
                    return trim(($gb_t['who'] !== '' ? $gb_t['who'] . ': ' : '') . (function_exists('gb_todo_short_text') ? gb_todo_short_text($gb_t) : $gb_t['what']));
                }, $gb_todo_by[$gb_gk]));
            } else {
                $gb_names = array_filter(array_column(array_slice($gb_todo_by[$gb_gk], 0, 3), 'who'));
                $gb_brief = $gb_names ? implode(', ', $gb_names) . ($gb_n > count($gb_names) ? ' and ' . ($gb_n - count($gb_names)) . ' more' : '') : '';
            }
            ?>
            <div class="gb-ov-needs-row">
                <span class="dashicons <?php echo esc_attr($gb_g['icon']); ?>" aria-hidden="true"></span>
                <div class="gb-ov-needs-text">
                    <strong><?php echo esc_html($gb_g['label']); ?></strong> <span class="gb-todo-count"><?php echo (int) $gb_n; ?></span>
                    <?php if ($gb_brief !== ''): ?><span class="gb-ov-needs-brief"><?php echo esc_html($gb_brief); ?></span><?php endif; ?>
                </div>
                <button type="button" class="gb-row-btn" data-needs-open data-needs-group="<?php echo esc_attr($gb_gk); ?>" aria-controls="gb-needs-panel" aria-expanded="false" aria-label="<?php echo esc_attr('Review ' . $gb_g['label']); ?>">Review</button>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<div class="gb-grid-stats gb-ov-figures">
    <a class="gb-widget gb-widget-stat" href="?tab=bookings">
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo (int) $gb_week_bookings; ?></div>
            <div class="gb-stat-label">Bookings this week</div>
        </div>
    </a>
    <a class="gb-widget gb-widget-stat" href="?tab=analytics">
        <div class="gb-widget-body">
            <div class="gb-stat-val">£<?php echo esc_html(number_format($gb_month_revenue, 0)); ?></div>
            <div class="gb-stat-label">Revenue this month</div>
            <div class="gb-ov-hint">£<?php echo esc_html(number_format($total_revenue, 0)); ?> in total</div>
        </div>
    </a>
    <a class="gb-widget gb-widget-stat" href="?tab=cleaners">
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo (int) $active_pros; ?></div>
            <div class="gb-stat-label">Live cleaners</div>
        </div>
    </a>
    <a class="gb-widget gb-widget-stat" href="?tab=cleaners&amp;view=applications">
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo (int) $gb_app_count; ?></div>
            <div class="gb-stat-label">Applications in progress</div>
        </div>
    </a>
</div>

<details class="gb-acc gb-ov-more" open>
    <summary><span class="gb-acc-title">More figures <em>Memberships, jobs, reviews, content and more. Charts are on the Analytics page.</em></span></summary>
    <div class="gb-acc-body">
<div class="gb-grid-overview">

    <div class="gb-widget">
        <div class="gb-widget-head"><span><span class="dashicons dashicons-id-alt" aria-hidden="true"></span> Memberships</span> <span>Active</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $active_subs_count; ?></div>
            <div class="gb-stat-label">Cleaners paying for a listing</div>
            <div style="font-size: 11px; color: #166534; font-weight: 700; margin-top: 10px;">About £<?php echo number_format($mrr_estimate, 2); ?> a month</div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head"><span><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> Jobs done</span> <span>All time</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $total_jobs; ?></div>
            <div class="gb-stat-label">Completed bookings</div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head"><span><span class="dashicons dashicons-chart-pie" aria-hidden="true"></span> Service mix</span></div>
        <div class="gb-widget-body">
            <div class="gb-chart-container">
                <?php foreach($job_counts as $val): ?>
                    <div class="gb-chart-bar" style="height:<?php echo $val; ?>%;"></div>
                <?php endforeach; ?>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 10px; margin-top: 8px; color: #64748b; font-weight: 700;">
                <span>Standard</span><span>Deep</span><span>Move</span><span>Office</span>
            </div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head"><span><span class="dashicons dashicons-star-filled" aria-hidden="true"></span> Reviews</span> <span>Average</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo number_format($avg_rating, 1); ?><small style="font-size: 14px; color: #64748b;"> / 5</small></div>
            <div class="gb-stat-label">From <?php echo (int) $rating_review_total; ?> customer reviews</div>
            <a href="?tab=reviews" class="gb-btn-small-os" style="margin-top: 15px;">Open reviews</a>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head"><span><span class="dashicons dashicons-edit" aria-hidden="true"></span> Blog</span> <span><?php echo $draft_total; ?> drafts</span></div>
        <div class="gb-widget-body">
            <div style="font-size: 12px; color: #334155;">
                <?php if ($latest_draft_post): ?>
                    <p style="margin: 0 0 5px; font-weight: 700;">"<?php echo esc_html($latest_draft_post->post_title ?: '(Untitled draft)'); ?>"</p>
                    <span style="color: #64748b; font-size: 11px;">Last edited <?php echo esc_html(human_time_diff((int) get_post_modified_time('U', true, $latest_draft_post), current_time('timestamp', true))); ?> ago</span>
                    <a href="?tab=blog&view=edit&id=<?php echo (int) $latest_draft_post->ID; ?>" style="color: #2e7d32; display: block; margin-top: 8px; font-weight: 700; text-decoration: none;">Carry on writing</a>
                <?php else: ?>
                    <p style="margin: 0 0 5px; font-weight: 700;">No drafts in progress</p>
                    <a href="?tab=blog" style="color: #2e7d32; display: block; margin-top: 8px; font-weight: 700; text-decoration: none;">Start a new post</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head"><span><span class="dashicons dashicons-search" aria-hidden="true"></span> Blog SEO</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $avg_seo_score; ?><small style="font-size: 14px; color: #64748b;">/100</small></div>
            <div class="gb-stat-label">Average score across posts</div>
            <div style="width: 100%; height: 6px; background: #f1f5f9; margin-top: 12px; border-radius: 3px;">
                <div style="width: <?php echo $seo_bar_width; ?>%; height: 100%; background: #2e7d32; border-radius: 3px;"></div>
            </div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head"><span><span class="dashicons dashicons-admin-page" aria-hidden="true"></span> Main pages</span> <span>Live</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $core_pages_live; ?></div>
            <div class="gb-stat-label">Main site pages published</div>
            <a href="?tab=pages" class="gb-btn-small-os" style="margin-top: 15px;">Open content</a>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head"><span><span class="dashicons dashicons-list-view" aria-hidden="true"></span> Services</span> <span>On offer</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $active_services_count; ?></div>
            <div class="gb-stat-label">Services customers can book</div>
            <a href="?tab=services" class="gb-btn-small-os" style="margin-top: 15px;">Open services</a>
        </div>
    </div>

</div>
        <p style="margin:16px 0 0; font-size:13px;"><a href="?tab=analytics" style="color:#2e7d32; font-weight:700;">See everything on the Analytics page</a></p>
    </div>
</details>
