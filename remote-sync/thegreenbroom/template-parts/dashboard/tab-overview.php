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

foreach ($booking_ids as $booking_id) {
    $post_status = get_post_status($booking_id) ?: '';
    $flow_status = $gb_resolve_booking_flow($booking_id, $post_status);
    $payment_status = sanitize_key((string) get_post_meta($booking_id, '_gb_payment_status', true));
    $booking_ts = strtotime(get_post_meta($booking_id, '_gb_booking_date', true) . ' ' . get_post_meta($booking_id, '_gb_booking_time', true));
    $is_future = $booking_ts >= $now_ts;
    $is_cancelled = $flow_status === 'cancelled';
    $is_countable_job = !$is_cancelled && !$is_future && ($flow_status === 'confirmed' || $payment_status === 'paid');

    if (!$is_countable_job) {
        continue;
    }

    $total_jobs++;
    $stored_total = get_post_meta($booking_id, '_gb_booking_total_gbp', true);
    if (is_numeric($stored_total) && (float) $stored_total > 0) {
        $total_revenue += (float) $stored_total;
    } else {
        $cleaner_id = (int) get_post_meta($booking_id, '_gb_booking_cleaner_id', true);
        $duration = (float) (get_post_meta($booking_id, '_gb_booking_duration', true) ?: 2);
        $rate = (float) (get_post_meta($cleaner_id, 'hourly_rate', true) ?: 15);
        $total_revenue += ($duration * $rate);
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

// Inbox + Helpdesk Stats
$message_ids = get_posts([
    'post_type'      => 'gb_message',
    'post_status'    => 'publish',
    'posts_per_page' => -1,
    'fields'         => 'ids',
]);
$unread_messages = 0;
$active_helpdesk_tickets = 0;

foreach ($message_ids as $message_id) {
    $is_helpdesk = get_post_meta($message_id, '_gb_is_helpdesk', true) === '1';
    $responded_date = trim((string) get_post_meta($message_id, '_gb_responded_date', true));
    $helpdesk_status = sanitize_key((string) get_post_meta($message_id, '_gb_helpdesk_status', true));

    if ($is_helpdesk) {
        if ($helpdesk_status !== 'resolved') {
            $active_helpdesk_tickets++;
        }
        continue;
    }

    if ($responded_date === '') {
        $unread_messages++;
    }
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

    /* Charts */
    .gb-chart-container { display: flex; align-items: flex-end; gap: 10px; height: 60px; margin-top: 5px; }
    .gb-chart-bar { background: #10b981; width: 100%; border-radius: 4px 4px 0 0; }

    /* Needs you today: one full-width widget above the stats. */
    .gb-todo { min-height: 0; margin-bottom: 20px; }
    .gb-todo:hover { transform: none; box-shadow: none; }
    /* Never taller than this, however much is waiting: the rest scrolls
       inside the card, so the dashboard below never moves. */
    .gb-todo .gb-widget-body { padding: 0; display: block; max-height: 440px; overflow-y: auto; overscroll-behavior: contain; }
    .gb-todo.is-scrolling .gb-widget-body { box-shadow: inset 0 -14px 12px -12px rgba(15,23,42,.12); }
    .gb-todo-group + .gb-todo-group { border-top: 1px solid #e2e8f0; }
    .gb-todo-group-head { display: flex; align-items: center; gap: 8px; padding: 14px 16px 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #64748b; }
    .gb-todo-group-head .dashicons { font-size: 16px; width: 16px; height: 16px; color: #2e7d32; }
    .gb-todo-count { background: #f1f5f9; color: #334155; border-radius: 20px; padding: 1px 8px; font-size: 11px; letter-spacing: 0; }
    .gb-todo-row { display: flex; align-items: center; gap: 14px; padding: 10px 16px; }
    .gb-todo-row + .gb-todo-row { border-top: 1px solid #f1f5f9; }
    .gb-todo-group > .gb-todo-row:last-child { padding-bottom: 14px; }
    .gb-todo-more > summary { list-style: none; cursor: pointer; padding: 8px 16px 14px; font-size: 13px; font-weight: 700; color: #2e7d32; }
    .gb-todo-more > summary::-webkit-details-marker { display: none; }
    .gb-todo-more > summary:hover { text-decoration: underline; }
    .gb-todo-more .gb-more-less, .gb-todo-more[open] .gb-more-show { display: none; }
    .gb-todo-more[open] .gb-more-less { display: inline; }
    .gb-todo-more > .gb-todo-row { border-top: 1px solid #f1f5f9; }
    .gb-todo-text { flex: 1 1 auto; min-width: 0; font-size: 13.5px; color: #334155; line-height: 1.45; }
    .gb-todo-text strong { color: #0f172a; margin-right: 6px; }
    .gb-todo-actions { display: flex; gap: 6px; flex: 0 0 auto; }
    .gb-todo-actions form { margin: 0; display: flex; }
    /* The form button and the link next to it, the same size. */
    .gb-todo-actions .gb-btn-small-os { display: inline-flex; align-items: center; justify-content: center; height: 34px; padding: 0 14px; box-sizing: border-box; font-family: inherit; font-size: 12px; line-height: 1; white-space: nowrap; }
    .gb-todo-ok .gb-todo-text strong { color: #166534; }
    .gb-todo-warn .gb-todo-text strong { color: #92400e; }
    .gb-todo-empty { padding: 16px; font-size: 13.5px; color: #64748b; }
    @media (max-width: 640px) {
        .gb-todo-row { flex-wrap: wrap; gap: 8px; }
        .gb-todo-actions { width: 100%; }
        .gb-todo-actions > * { flex: 1 1 0; text-align: center; }
        .gb-todo-actions form .gb-btn-small-os, .gb-todo-actions > .gb-btn-small-os { width: 100%; height: 40px; }
    }

</style>

<?php gb_os_header_open($greeting . ', ' . $user_name, ['eyebrow' => 'Dashboard', 'sub' => 'How The Green Broom is doing on ' . date_i18n('l j F Y') . '.']); ?>
    <a href="<?php echo home_url(); ?>" target="_blank" class="gb-btn-small-os" style="background: #2e7d32; color: #fff; border: none; padding: 10px 20px;">View Live Site ↗</a>
</div>

<?php $gb_todo = function_exists('gb_manager_todo_items') ? gb_manager_todo_items() : []; ?>
<div class="gb-widget gb-todo" id="gb-todo">
    <div class="gb-widget-head">✅ Needs you today <span><?php echo $gb_todo ? count($gb_todo) . ' to do' : 'All clear'; ?></span></div>
    <div class="gb-widget-body">
        <?php if (!$gb_todo): ?>
            <div class="gb-todo-empty">Nothing is waiting on you. New applications, referee replies, DBS renewals, new photos and messages will show up here.</div>
        <?php endif; ?>
        <?php
        // Grouped into sections, each with its own heading and count, in a fixed order.
        $gb_todo_groups = function_exists('gb_manager_todo_groups') ? gb_manager_todo_groups() : [];
        $gb_todo_by     = [];
        foreach ($gb_todo as $gb_t) {
            $gb_todo_by[$gb_t['group'] ?? 'other'][] = $gb_t;
        }
        ?>
        <?php foreach ($gb_todo_groups + ['other' => ['label' => 'Other', 'icon' => 'dashicons-flag']] as $gb_gk => $gb_g): ?>
            <?php if (empty($gb_todo_by[$gb_gk])) { continue; } ?>
            <section class="gb-todo-group" aria-label="<?php echo esc_attr($gb_g['label']); ?>">
                <div class="gb-todo-group-head">
                    <span class="dashicons <?php echo esc_attr($gb_g['icon']); ?>" aria-hidden="true"></span>
                    <?php echo esc_html($gb_g['label']); ?>
                    <span class="gb-todo-count"><?php echo count($gb_todo_by[$gb_gk]); ?></span>
                </div>
                <?php
                // The first three show; the rest open in place, so fifty
                // applications is still a short card.
                $gb_rows  = $gb_todo_by[$gb_gk];
                // Overdue and ready-to-go-live first, then oldest first.
                $gb_rank  = ['warn' => 0, 'ok' => 1];
                uasort($gb_rows, static function ($a, $b) use ($gb_rank) {
                    return ($gb_rank[$a['tone'] ?? ''] ?? 2) <=> ($gb_rank[$b['tone'] ?? ''] ?? 2);
                });
                $gb_rows  = array_values($gb_rows);
                $gb_shown = array_slice($gb_rows, 0, 3);
                $gb_more  = array_slice($gb_rows, 3);
                $gb_row = static function ($gb_t) { ?>
                    <div class="gb-todo-row<?php echo !empty($gb_t['tone']) ? ' gb-todo-' . esc_attr($gb_t['tone']) : ''; ?>">
                        <div class="gb-todo-text"><?php if ($gb_t['who'] !== ''): ?><strong><?php echo esc_html($gb_t['who']); ?></strong><?php endif; ?><?php echo esc_html($gb_t['what']); ?></div>
                        <div class="gb-todo-actions">
                            <?php if (!empty($gb_t['seen'])): ?>
                                <form method="post">
                                    <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                                    <input type="hidden" name="gb_save_action" value="photo_seen">
                                    <input type="hidden" name="post_id" value="<?php echo (int) $gb_t['seen']; ?>">
                                    <button type="submit" class="gb-btn-small-os">Looks fine</button>
                                </form>
                            <?php endif; ?>
                            <a href="<?php echo esc_url($gb_t['url']); ?>" class="gb-btn-small-os"><?php echo esc_html($gb_t['button']); ?></a>
                        </div>
                    </div>
                <?php };
                foreach ($gb_shown as $gb_t) { $gb_row($gb_t); }
                ?>
                <?php if ($gb_more): ?>
                    <details class="gb-todo-more">
                        <summary><span class="gb-more-show">Show <?php echo count($gb_more); ?> more</span><span class="gb-more-less">Show fewer</span></summary>
                        <?php foreach ($gb_more as $gb_t) { $gb_row($gb_t); } ?>
                    </details>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>

<script>
(function () {
    // A soft edge at the bottom while there is more to scroll to.
    var card = document.getElementById('gb-todo');
    if (!card) return;
    var body = card.querySelector('.gb-widget-body');
    function mark() { card.classList.toggle('is-scrolling', body.scrollHeight - body.scrollTop - body.clientHeight > 4); }
    body.addEventListener('scroll', mark, { passive: true });
    card.addEventListener('toggle', mark, true);
    window.addEventListener('resize', mark);
    mark();
})();
</script>

<div class="gb-grid-overview">
    
    <div class="gb-widget" style="<?php echo ($active_helpdesk_tickets > 0) ? 'border-color: #f59e0b; background: #fffcf0;' : ''; ?>">
        <div class="gb-widget-head">🆘 Support Alerts <span style="<?php echo ($active_helpdesk_tickets > 0) ? 'color: #92400e;' : ''; ?>"><?php echo $active_helpdesk_tickets; ?> Active</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val" style="<?php echo ($active_helpdesk_tickets > 0) ? 'color: #92400e;' : ''; ?>"><?php echo $active_helpdesk_tickets; ?></div>
            <div class="gb-stat-label">Unresolved helpdesk tickets</div>
            <a href="?tab=helpdesk" class="gb-btn-small-os" style="margin-top: 15px; <?php echo ($active_helpdesk_tickets > 0) ? 'background: #f59e0b; color: #fff; border: none;' : ''; ?>">Handle Tickets</a>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">💳 Subscriptions <span>Active</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $active_subs_count; ?></div>
            <div class="gb-stat-label">Active professional memberships</div>
            <div style="font-size: 11px; color: #10b981; font-weight: 700; margin-top: 10px;">£<?php echo number_format($mrr_estimate, 2); ?> MRR Est.</div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">⚡ Verifications <span><?php echo $pending_pros; ?> Alerts</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $pending_pros; ?></div>
            <div class="gb-stat-label">Cleaners awaiting approval</div>
            <a href="?tab=cleaners" class="gb-btn-small-os" style="margin-top: 15px;">Review Queue</a>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">🧾 Job Volume <span>Live</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $total_jobs; ?></div>
            <div class="gb-stat-label">Total completed bookings</div>
            <div style="font-size: 11px; color: #10b981; font-weight: 700; margin-top: 10px;"><?php echo $total_jobs > 0 ? '🟢 Platform is active' : '🟠 Awaiting first completed job'; ?></div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">💰 Gross Revenue <span>Est.</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val">£<?php echo number_format($total_revenue, 2); ?></div>
            <div class="gb-stat-label">Total processed value</div>
            <div style="font-size: 11px; color: #64748b; margin-top: 10px;">Calculated from booking rates</div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">🚀 Quick Launch</div>
        <div class="gb-widget-body">
            <div class="gb-quick-action-grid">
                <a href="?tab=cleaners&action=edit&id=0" class="gb-btn-small-os">Add Pro</a>
                <a href="?tab=blog" class="gb-btn-small-os">New Post</a>
                <a href="?tab=bookings" class="gb-btn-small-os">Jobs</a>
                <a href="?tab=support" class="gb-btn-small-os">Inbox</a>
            </div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">📈 Service Mix</div>
        <div class="gb-widget-body">
            <div class="gb-chart-container">
                <?php foreach($job_counts as $val): ?>
                    <div class="gb-chart-bar" style="height:<?php echo $val; ?>%;"></div>
                <?php endforeach; ?>
            </div>
            <div style="display: flex; justify-content: space-between; font-size: 9px; margin-top: 8px; color: #94a3b8; font-weight: 700;">
                <span>STD</span><span>DEEP</span><span>MOVE</span><span>COMM</span>
            </div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">📩 Inbox <span><?php echo $unread_messages; ?> New</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $unread_messages; ?></div>
            <div class="gb-stat-label">Messages requiring reply</div>
            <a href="?tab=support" class="gb-btn-small-os" style="margin-top: 15px;">Open Inbox</a>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">🚀 SEO Health</div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $avg_seo_score; ?><small style="font-size: 14px; color: #94a3b8;">/100</small></div>
            <div class="gb-stat-label">Average optimization score</div>
            <div style="width: 100%; height: 6px; background: #f1f5f9; margin-top: 12px; border-radius: 3px;">
                <div style="width: <?php echo $seo_bar_width; ?>%; height: 100%; background: #10b981; border-radius: 3px;"></div>
            </div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">📝 Content <span><?php echo $draft_total; ?> Drafts</span></div>
        <div class="gb-widget-body">
            <div style="font-size: 12px; color: #334155;">
                <?php if ($latest_draft_post): ?>
                    <p style="margin: 0 0 5px; font-weight: 700;">"<?php echo esc_html($latest_draft_post->post_title ?: '(Untitled Draft)'); ?>"</p>
                    <span style="color: #94a3b8; font-size: 10px;">Last edited <?php echo esc_html(human_time_diff((int) get_post_modified_time('U', true, $latest_draft_post), current_time('timestamp', true))); ?> ago</span>
                    <a href="?tab=blog&view=edit&id=<?php echo (int) $latest_draft_post->ID; ?>" style="color: #10b981; display: block; margin-top: 8px; font-weight: 700; text-decoration: none;">Continue Writing →</a>
                <?php else: ?>
                    <p style="margin: 0 0 5px; font-weight: 700;">No drafts in progress</p>
                    <span style="color: #94a3b8; font-size: 10px;">Create a new article to start writing.</span>
                    <a href="?tab=blog" style="color: #10b981; display: block; margin-top: 8px; font-weight: 700; text-decoration: none;">Start New Draft →</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">🧹 Fleet Size <span>Active</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $active_pros; ?></div>
            <div class="gb-stat-label">Verified professionals live</div>
            <div style="font-size: 10px; color: #64748b; margin-top: 10px; background: #f0fdf4; padding: 4px; border-radius: 4px; text-align: center;">
                Capacity: <strong>~<?php echo $active_pros * 40; ?> hrs/wk</strong>
            </div>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">⭐ Satisfaction <span>Avg.</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo number_format($avg_rating, 1); ?><small style="font-size: 14px; color: #fbbf24;">★</small></div>
            <div class="gb-stat-label">Based on <?php echo (int) $rating_review_total; ?> client reviews</div>
            <a href="?tab=cleaners" class="gb-btn-small-os" style="margin-top: 15px;">View Feedback</a>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">📄 Page Status <span>Core</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $core_pages_live; ?></div>
            <div class="gb-stat-label">Total system pages live</div>
            <a href="?tab=pages" class="gb-btn-small-os" style="margin-top: 15px;">Manage Content</a>
        </div>
    </div>

    <div class="gb-widget">
        <div class="gb-widget-head">🛠️ Services <span>Active</span></div>
        <div class="gb-widget-body">
            <div class="gb-stat-val"><?php echo $active_services_count; ?></div>
            <div class="gb-stat-label">Available service types</div>
            <a href="?tab=services" class="gb-btn-small-os" style="margin-top: 15px;">Configure Rates</a>
        </div>
    </div>

</div>
