<?php $action = isset($_GET['action']) ? $_GET['action'] : ''; ?>

<style>
    /* --- NEW CORE UI TOKENS (No Bloat) --- */
    .gb-os-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; margin-bottom: 24px; box-shadow: 0 1px 2px rgba(0,0,0,0.03); }
    
    /* SEAMLESS EDGE HEADERS: Border spans absolute full width */
    .gb-os-head { border-bottom: 1px solid #f1f5f9; background: #fff; }
    .gb-os-head-content { padding: 12px 20px; display: flex; align-items: center; justify-content: space-between; }
    .gb-os-title { font-weight: 800; font-size: 10px; text-transform: uppercase; color: #64748b; letter-spacing: 0.6px; display: flex; align-items: center; gap: 8px; }
    .gb-os-title .dashicons { font-size: 16px; width: 16px; height: 16px; color: #2e7d32; }

    /* UNIFIED BODY PADDING */
    .gb-os-body { padding: 20px; }
    
    /* OS INPUT SYSTEM */
    .gb-os-label { display: block; font-size: 10px; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 8px; letter-spacing: 0.5px; }
    .gb-os-input { width: 100%; padding: 11px 14px; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 13px; color: #0f172a; font-family: inherit; transition: all 0.2s; background: #fff; }
    .gb-os-input:focus { border-color: #10b981; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.05); outline: none; }

    /* IDENTITY HERO */
    .gb-identity-block { display: flex; align-items: center; gap: 24px; padding: 24px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 24px; }
    .gb-avatar-large { width: 88px; height: 88px; border-radius: 50%; object-fit: cover; border: 1px solid #e2e8f0; background: #f8fafc; }

    /* TABLE SYNERGY */
    .gb-table-os { width: 100%; border-collapse: collapse; font-size: 13px; }
    .gb-table-os th { text-align: left; padding: 12px 20px; background: #f8fafc; color: #64748b; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #e2e8f0; }
    .gb-table-os td { padding: 15px 20px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    
    /* PILLS & BADGES */
    .pill-active { background: #dcfce7; color: #166534; padding: 3px 8px; border-radius: 4px; font-weight: 800; font-size: 9px; text-transform: uppercase; }
    .pill-trial { background: #fffbeb; color: #92400e; padding: 3px 8px; border-radius: 4px; font-weight: 800; font-size: 9px; text-transform: uppercase; }
    .pill-verified { background: #fff; color: #2e7d32; border: 1px solid #e2e8f0; padding: 4px 10px; border-radius: 20px; font-weight: 800; font-size: 10px; display: inline-flex; align-items: center; gap: 5px; }

    /* Fleet rows keep actions on one line; narrow screens scroll the table. */
    .gb-main .gb-fleet-table th, .gb-main .gb-fleet-table td { padding: 12px 14px; }
    .gb-main .gb-fleet-table tbody tr:nth-child(even) { background: #fafcfb; }
    .gb-main .gb-fleet-table tbody tr:hover { background: #f0f7f1; }
    .gb-main .gb-fleet-table td { line-height: 1.5; white-space: nowrap; }
    .gb-main .gb-fleet-table td:nth-child(3) { min-width: 125px; }
    .gb-main .gb-fleet-table td:nth-child(4),
    .gb-main .gb-fleet-table td:nth-child(5),
    .gb-main .gb-fleet-table td:nth-child(6) { white-space: nowrap; }
    .gb-main .gb-fleet-table .pill-active, .gb-main .gb-fleet-table .pill-trial { font-size: 10px; }
    .gb-main .gb-fleet-table td:nth-child(7) { min-width: 115px; }
    .gb-fleet-detail { border: 0; background: transparent; color: inherit; font: inherit; padding: 0; cursor: help; text-align: left; }
    /* The setup stage is a pill: keep its colour, which the reset above cleared. */
    .gb-fleet-detail.pill-active { background: #dcfce7; padding: 3px 8px; }
    .gb-fleet-detail.pill-trial { background: #fffbeb; padding: 3px 8px; }
    .gb-fleet-detail:focus-visible { outline: 2px solid #2e7d32; outline-offset: 4px; }
    .gb-fleet-tooltip { position: fixed; z-index: 1000; max-width: 300px; padding: 10px 14px; border-radius: 8px; background: #0f172a; color: #fff; font-size: 12px; line-height: 1.5; box-shadow: 0 4px 16px #0002; pointer-events: none; }
    /* Keep the actions visible inside the scrolling viewport, even when the
       other columns need more width than the card provides. */
    .gb-main .gb-fleet-table th:last-child,
    .gb-main .gb-fleet-table td:last-child {
        position: sticky; right: 0; z-index: 2; width: 1%; min-width: 190px;
        background: #fff; box-shadow: -8px 0 10px -10px #64748b;
    }
    .gb-main .gb-fleet-table th:last-child { z-index: 3; text-align: right !important; }
    .gb-main .gb-fleet-table tbody tr:nth-child(even) td:last-child { background: #fafcfb; }
    .gb-main .gb-fleet-table tbody tr:hover td:last-child { background: #f0f7f1; }
    .gb-main .gb-fleet-table td:last-child > .gb-fleet-actions { display: flex; flex-wrap: nowrap; gap: 8px; width: max-content; margin-left: auto; }
    .gb-main .gb-fleet-table .gb-fleet-actions a { flex: 0 0 auto; white-space: nowrap; }

    /* Keep profile fields roomy and verification controls together. */
    .gb-profile-editor { container-type: inline-size; }
    /* Tabs on a cleaner's page: the grid's display would otherwise beat [hidden]. */
    .gb-profile-editor [data-gb-panel][hidden] { display: none !important; }
    .gb-profile-editor .gb-os-grid { grid-template-columns: minmax(0, 3fr) minmax(320px, 2fr); }
    .gb-profile-editor .gb-os-main, .gb-profile-editor .gb-os-sidebar { min-width: 0; }
    .gb-profile-editor .gb-os-input { box-sizing: border-box; max-width: 100%; }
    .gb-profile-editor .gb-os-body { overflow-wrap: anywhere; }
    .gb-profile-editor .gb-avatar-large { flex-shrink: 0; }
    .gb-profile-editor .gb-identity-block > div:last-child { min-width: 0; }
    .gb-profile-editor .gb-edit-header { gap: 20px; flex-wrap: wrap; }
    /* Section tabs scroll sideways on a phone rather than squashing a label
       ("Billing & Payouts") onto three lines. */
    @media (max-width: 640px) {
        .gb-profile-editor .gb-filter-bar { flex-wrap: nowrap; overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .gb-profile-editor .gb-filter-bar .btn-os { flex: 0 0 auto; white-space: nowrap; }
    }
    .gb-profile-editor .gb-edit-header > div:last-child { flex-wrap: wrap; }
    .gb-profile-editor .gb-avail-editor { overflow-x: auto; }
    .gb-profile-editor .gb-avail-table { min-width: 380px; }
    .gb-profile-editor .gb-avail-table th { white-space: nowrap; }
    @container (max-width: 900px) {
        .gb-profile-editor .gb-os-grid { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 560px) {
        .gb-profile-editor .gb-identity-block { align-items: flex-start; gap: 12px; padding: 16px; }
        .gb-profile-editor .gb-avatar-large { width: 56px; height: 56px; }
    }
</style>

<?php if ($action == 'edit') {
    // The cleaner page lives in its own file: Overview, Verification,
    // Profile and Billing tabs over a single form.
    $pid = intval($_GET['id']);
    include get_template_directory() . '/template-parts/dashboard/cleaner-edit.php';
?>
<?php } else {
    // --- LIST VIEW (Full Table Aligned) ---
?>
    <?php
    $gb_view     = isset($_GET['view']) && $_GET['view'] === 'applications' ? 'applications' : 'all';
    $gb_app_rows = function_exists('gb_applicant_tracker_rows') ? count(gb_applicant_tracker_rows()) : 0;
    gb_os_header_open('Cleaners', ['eyebrow' => 'People', 'sub' => $gb_view === 'applications' ? 'Everyone applying to join, and exactly where they are up to.' : 'Every cleaner, where they are up to, and their subscription.']);
    ?>
        <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
            <a href="?tab=cleaners" class="btn-os <?php echo $gb_view === 'all' ? 'active' : ''; ?>">All cleaners</a>
            <a href="?tab=cleaners&view=applications" class="btn-os <?php echo $gb_view === 'applications' ? 'active' : ''; ?>">Applications (<?php echo (int) $gb_app_rows; ?>)</a>
            <a href="?tab=cleaners&action=edit&id=0" class="gb-btn-primary-os" style="background:#2e7d32; color:#fff; text-decoration:none; padding:10px 20px; border-radius:8px; font-weight:700; font-size:14px;">+ Add cleaner</a>
        </div>
    </div>

    <?php if ($gb_view === 'applications'): ?>
        <?php include get_template_directory() . '/template-parts/dashboard/applicant-tracker.php'; ?>
    <?php else: ?>

    <div class="gb-os-card" style="padding:0; overflow:hidden;">
        <div class="gb-table-scroll">
        <table class="gb-table-os gb-fleet-table gb-table-cards">
            <thead>
                <tr>
                    <th style="width:60px;"></th>
                    <th>Professional</th>
                    <th>Subscription</th>
                    <th>Rate</th>
                    <th>Payments</th>
                    <th>Setup stage</th>
                    <th>Vetting</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                // Paged: it used to show the 20 newest and nothing else, so any
                // cleaner past that - older applicants included - could not be
                // reached from the list at all.
                $gb_fleet_page = isset($_GET['fleet_page']) ? max(1, absint($_GET['fleet_page'])) : 1;
                $cleaners = new WP_Query(['post_type' => 'gb_cleaner', 'post_status' => ['publish', 'pending', 'draft'], 'posts_per_page' => 25, 'paged' => $gb_fleet_page]);
                if($cleaners->have_posts()): while($cleaners->have_posts()): $cleaners->the_post(); 
                    $cid = get_the_ID(); $st = get_post_status(); $rate = get_post_meta($cid, 'hourly_rate', true);
                    $sub = get_post_meta($cid, '_gb_subscription_status', true) ?: 'trial';
                    $thumb = get_the_post_thumbnail_url($cid, 'thumbnail');
                    $connect_status = get_post_meta($cid, '_gb_stripe_connect_status', true) ?: 'not_connected';
                    $charges_enabled = get_post_meta($cid, '_gb_stripe_charges_enabled', true) === '1';
                    $payouts_enabled = get_post_meta($cid, '_gb_stripe_payouts_enabled', true) === '1';
                    $loc = gb_get_cleaner_location($cid);
                    if ($loc === '') {
                        // A manager needs to see that this is missing, not a
                        // stand-in that reads like a real answer.
                        $loc = 'No location set';
                    }
                    $vetting_gaps = function_exists('gb_get_cleaner_vetting_gaps') ? gb_get_cleaner_vetting_gaps($cid) : [];
                ?>
                <tr>
                    <td class="gb-cell-hide">
                        <?php if($thumb): ?><img src="<?php echo esc_url($thumb); ?>" style="width:36px; height:36px; border-radius:50%; object-fit:cover; border:1px solid #e2e8f0;"><?php else: ?><div style="width:36px; height:36px; border-radius:50%; background:#f1f5f9; display:flex; align-items:center; justify-content:center; border:1px solid #e2e8f0;"><span class="dashicons dashicons-admin-users" style="color:#cbd5e1; font-size:18px;"></span></div><?php endif; ?>
                    </td>
                    <td class="gb-cell-main">
                        <?php
                        ob_start();
                        if (function_exists('gb_identity_render_list_badges')) { gb_identity_render_list_badges($cid); }
                        $gb_identity_detail = trim(wp_strip_all_tags(ob_get_clean()));
                        $gb_profile_detail = $loc . (!$thumb ? ' · No profile photo' : '') . ($gb_identity_detail !== '' ? ' · ' . $gb_identity_detail : '');
                        ?>
                        <button type="button" class="gb-fleet-detail" data-fleet-detail="<?php echo esc_attr($gb_profile_detail); ?>" aria-label="<?php echo esc_attr(get_the_title() . ': ' . $gb_profile_detail); ?>">
                            <strong style="color:#1b5e20; font-size:14px;"><?php the_title(); ?></strong><?php if ($gb_identity_detail !== ''): ?> <span style="color:#b45309;">ⓘ</span><?php endif; ?>
                        </button>
                        <?php $gb_email_user = get_user_by('id', (int)get_post_field('post_author', $cid)); if ($gb_email_user): ?>
                            <a href="<?php echo esc_url('mailto:' . $gb_email_user->user_email); ?>" style="margin-left:8px; font-size:12px;" title="<?php echo esc_attr($gb_email_user->user_email); ?>">Email</a>
                        <?php endif; ?>
                    </td>
                    <td data-label="Listing">
                        <?php
                        // The listing as Stripe has it in the current mode, not
                        // the hand-set Account Type, which is not tied to a mode.
                        if (function_exists('gb_identity_render_listing_pill')) {
                            gb_identity_render_listing_pill($cid);
                        } else {
                            ?><span class="<?php echo ($sub === 'active') ? 'pill-active' : 'pill-trial'; ?>"><?php echo esc_html($sub); ?></span><?php
                        }
                        ?>
                    </td>
                    <td class="gb-cell-hide" style="font-weight:700; color:#0f172a;"><?php echo $rate !== '' ? '£' . esc_html($rate) . '/hr' : '<span style="color:#64748b; font-weight:600;">Not set</span>'; ?></td>
                    <td class="gb-cell-hide">
                        <?php if ($connect_status === 'active' && $charges_enabled): ?>
                            <span class="pill-active">Ready</span>
                        <?php elseif ($connect_status === 'not_connected'): ?>
                            <span class="pill-trial" style="background:#f1f5f9; color:#64748b;">Not Connected</span>
                        <?php else: ?>
                            <span class="pill-trial"><?php echo esc_html(ucwords(str_replace('_', ' ', $connect_status))); ?></span>
                        <?php endif; ?>
                        <?php if ($charges_enabled && !$payouts_enabled): ?>
                            <span title="Payouts pending" aria-label="Payouts pending" style="color:#b45309;">ⓘ</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Stage">
                        <?php $gb_stage = gb_onboarding_stage($cid); ?>
                        <button type="button" class="gb-fleet-detail pill-<?php echo esc_attr($gb_stage['tone']); ?>" data-fleet-detail="<?php echo esc_attr($gb_stage['detail']); ?>" aria-label="<?php echo esc_attr($gb_stage['label'] . '. ' . $gb_stage['detail']); ?>"><?php echo esc_html($gb_stage['label']); ?></button>
                    </td>
                    <td data-label="Checks">
                        <?php if (empty($vetting_gaps)): ?>
                            <span class="pill-active">Complete</span>
                        <?php else: ?>
                            <button type="button" class="gb-fleet-detail gb-vetting-count" data-fleet-detail="<?php echo esc_attr('Outstanding: ' . implode(', ', $vetting_gaps)); ?>" aria-label="<?php echo esc_attr('Outstanding: ' . implode(', ', $vetting_gaps)); ?>"><?php echo count($vetting_gaps); ?> outstanding ⓘ</button>
                        <?php endif; ?>
                    </td>
                    <td class="gb-cell-actions" style="text-align:right;">
                        <div class="gb-fleet-actions" style="display:flex; justify-content:flex-end; gap:8px;">
                            <a class="gb-row-btn" href="?tab=cleaners&action=edit&id=<?php echo $cid; ?>">Edit Profile</a>
                            <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'delete_entity', 'id' => $cid], home_url('/manager-dashboard')), 'gb_manager_action_delete_entity_' . $cid)); ?>" class="gb-row-btn gb-row-btn-danger" onclick="return confirm(<?php echo esc_attr(wp_json_encode('Delete ' . get_the_title($cid) . '? Their profile comes off the site straight away, and their ID and DBS documents are deleted for good.')); ?>);">Delete</a>
                        </div>
                    </td>
                </tr>
                <?php endwhile; wp_reset_postdata(); endif; ?>
            </tbody>
        </table>
        <?php if ($cleaners->max_num_pages > 1): ?>
            <div style="display:flex; gap:6px; flex-wrap:wrap; padding:14px 18px; border-top:1px solid #f1f5f9;">
                <?php for ($gb_p = 1; $gb_p <= (int) $cleaners->max_num_pages; $gb_p++): ?>
                    <a href="<?php echo esc_url(add_query_arg(['tab' => 'cleaners', 'fleet_page' => $gb_p], home_url('/manager-dashboard/'))); ?>"
                       style="padding:6px 11px; border-radius:6px; font-size:13px; font-weight:700; text-decoration:none; <?php echo $gb_p === $gb_fleet_page ? 'background:#2e7d32; color:#fff;' : 'background:#f1f5f9; color:#334155;'; ?>"
                       <?php echo $gb_p === $gb_fleet_page ? 'aria-current="page"' : ''; ?>><?php echo (int) $gb_p; ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
        </div>
    </div>

    <?php endif; ?>

    <?php $gb_wait = function_exists('gb_waitlist_get') ? gb_waitlist_get() : []; ?>
    <?php if ($gb_wait): ?>
        <div class="gb-os-card" id="gb-waitlist" style="padding:0; overflow:hidden; margin-top:24px;">
            <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Waiting list: outside your areas (<?php echo count($gb_wait); ?>)</div></div></div>
            <div style="padding:12px 18px 0; font-size:12.5px; color:#64748b;">Cleaners who asked to join somewhere you are not recruiting yet. Add their area under Settings &gt; Website &gt; Contact &amp; social &gt; Recruitment areas and they are emailed an invitation automatically. Removed after a year.</div>
            <div class="gb-table-scroll">
                <table class="gb-booking-table gb-table-cards">
                    <thead><tr><th>Name</th><th>Email</th><th>Area</th><th>Joined</th><th>Invited</th></tr></thead>
                    <tbody>
                        <?php foreach (array_reverse($gb_wait) as $gb_w): ?>
                            <tr>
                                <td class="gb-cell-main"><strong><?php echo esc_html($gb_w['name']); ?></strong></td>
                                <td data-label="Email"><a href="<?php echo esc_url('mailto:' . $gb_w['email']); ?>"><?php echo esc_html($gb_w['email']); ?></a></td>
                                <td data-label="Area"><?php echo esc_html($gb_w['area']); ?></td>
                                <td data-label="Joined"><?php echo esc_html(gb_os_date($gb_w['at'])); ?></td>
                                <td data-label="Invited"><?php echo $gb_w['invited'] !== '' ? '<span class="pill-active">' . esc_html(gb_os_date($gb_w['invited'])) . '</span>' : '<span style="color:#64748b;">Not yet</span>'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
<?php } ?>

<script>
(function () {
    var items = document.querySelectorAll('[data-fleet-detail]');
    if (!items.length) return;
    var tip = document.createElement('div');
    tip.className = 'gb-fleet-tooltip'; tip.id = 'gb-fleet-tooltip';
    tip.setAttribute('role', 'tooltip'); tip.hidden = true;
    document.body.appendChild(tip);
    var active;
    function hide() {
        tip.hidden = true;
        if (active) active.removeAttribute('aria-describedby');
        active = null;
    }
    function show(item) {
        hide(); active = item;
        tip.textContent = item.getAttribute('data-fleet-detail');
        tip.hidden = false; item.setAttribute('aria-describedby', tip.id);
        var rect = item.getBoundingClientRect();
        tip.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - tip.offsetWidth - 8)) + 'px';
        tip.style.top = (rect.bottom + tip.offsetHeight + 16 > window.innerHeight ? Math.max(8, rect.top - tip.offsetHeight - 8) : rect.bottom + 8) + 'px';
    }
    items.forEach(function (item) {
        item.addEventListener('mouseenter', function () { show(item); });
        item.addEventListener('mouseleave', hide);
        item.addEventListener('focus', function () { show(item); });
        item.addEventListener('blur', hide);
        item.addEventListener('click', function () { show(item); });
    });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') hide(); });
    document.addEventListener('click', function (event) { if (active && !active.contains(event.target)) hide(); });
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
})();
</script>
