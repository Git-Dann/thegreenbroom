<?php
/* Template Name: Dashboard - Schedule */
if ( ! is_user_logged_in() ) {
    wp_redirect(home_url('/login'));
    exit;
}

$gb_preview = gb_cleaner_preview_context();
list($gb_page_user, $cleaner_id) = gb_cleaner_page_subject($gb_preview);

if (!$cleaner_id) {
    get_header();
    gb_cleaner_preview_toolbar($gb_preview);
    get_template_part('template-parts/cleaner-no-profile');
    get_footer();
    exit;
}

// 2. Save. The shared saver also updates the availability grid on the
// public profile, so what the cleaner sets here is what customers see.
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gb_save_schedule'])) {
    if (empty($_POST['gb_schedule_nonce']) || !wp_verify_nonce($_POST['gb_schedule_nonce'], 'gb_save_schedule')) {
        $msg = '<div class="gb-membership-notice gb-membership-notice-error">Security check failed. Please refresh and try again.</div>';
    } else {
        gb_save_cleaner_schedule($cleaner_id, isset($_POST['availability']) ? $_POST['availability'] : []);
        $msg = '<div class="gb-membership-notice gb-membership-notice-ok" role="status">Your schedule is saved and now shows on your profile.</div>';
    }
}
$gb_schedule = gb_get_cleaner_schedule($cleaner_id);
$gb_summary  = gb_schedule_summary($cleaner_id);

get_header();
gb_cleaner_preview_toolbar($gb_preview);
?>

<div class="gb-page-wrapper gb-subpage">
    <?php gb_cleaner_page_hero('Weekly schedule', 'The days and times you are usually available to work.', $gb_preview); ?>

    <div class="gb-container gb-subpage-body">
        <?php echo $msg; ?>
        <div class="gb-subpage-layout">
            <form class="gb-card" method="post" action="" data-gb-unsaved>
                <fieldset <?php disabled((bool)$gb_preview); ?>>
                <div class="gb-card-head"><h2 class="gb-card-title">Your working week</h2><?php if (!$gb_schedule['saved']): ?><span class="gb-badge gb-badge-warning">Not saved yet</span><?php endif; ?></div>
                <?php wp_nonce_field('gb_save_schedule', 'gb_schedule_nonce'); ?>
                <?php gb_render_schedule_editor($cleaner_id, 'availability'); ?>
                <div class="gb-form-actions" style="margin-top:20px;">
                    <button type="submit" name="gb_save_schedule" value="1" class="gb-btn gb-btn-primary">Save schedule</button>
                </div>
                </fieldset>
            </form>

            <aside class="gb-subpage-aside">
                <div class="gb-card">
                    <div class="gb-card-head"><h2 class="gb-card-title">What customers see</h2></div>
                    <?php if ($gb_summary !== ''): ?>
                        <p style="margin:0 0 12px; font-weight:600;"><?php echo esc_html($gb_summary); ?></p>
                        <p class="gb-hint" style="margin:0;">Your profile shows these hours and which mornings, afternoons and evenings you are free. Customers still message you to agree a time.</p>
                    <?php elseif ($gb_schedule['saved']): ?>
                        <p class="gb-hint" style="margin:0;">Every day is switched off, so your profile does not show any availability.</p>
                    <?php else: ?>
                        <p class="gb-hint" style="margin:0;">Nothing yet. Set your days and hours, then press Save schedule and they will show on your profile.</p>
                    <?php endif; ?>
                </div>
            </aside>
        </div>
    </div>
</div>

<?php get_footer(); ?>
