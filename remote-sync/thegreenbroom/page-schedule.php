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

$days = [
    'monday'    => 'Monday',
    'tuesday'   => 'Tuesday',
    'wednesday' => 'Wednesday',
    'thursday'  => 'Thursday',
    'friday'    => 'Friday',
    'saturday'  => 'Saturday',
    'sunday'    => 'Sunday',
];

// 2. Save logic
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gb_save_schedule'])) {
    if (empty($_POST['gb_schedule_nonce']) || !wp_verify_nonce($_POST['gb_schedule_nonce'], 'gb_save_schedule')) {
        $msg = '<div class="gb-membership-notice gb-membership-notice-error">Security check failed. Please refresh and try again.</div>';
    } else {
        $posted = isset($_POST['availability']) && is_array($_POST['availability']) ? wp_unslash($_POST['availability']) : [];
        $schedule = [];
        foreach ($days as $key => $label) {
            $row     = isset($posted[$key]) && is_array($posted[$key]) ? $posted[$key] : [];
            $enabled = !empty($row['enabled']);
            $start   = isset($row['start']) ? sanitize_text_field($row['start']) : '09:00';
            $end     = isset($row['end'])   ? sanitize_text_field($row['end'])   : '17:00';
            // Keep only HH:MM (24h) values, fall back to defaults if malformed.
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start)) { $start = '09:00'; }
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end))   { $end   = '17:00'; }
            $schedule[$key] = [
                'enabled' => $enabled ? 1 : 0,
                'start'   => $start,
                'end'     => $end,
            ];
        }
        update_post_meta($cleaner_id, '_gb_cleaner_schedule', $schedule);
        $msg = '<div class="gb-membership-notice gb-membership-notice-ok" role="status">Your schedule is saved.</div>';
    }
}

// 3. Load current schedule (with sensible defaults: Mon–Fri 09:00–17:00, weekend off)
$saved = get_post_meta($cleaner_id, '_gb_cleaner_schedule', true);
if (!is_array($saved)) { $saved = []; }
$schedule = [];
foreach ($days as $key => $label) {
    $default_enabled = !in_array($key, ['saturday', 'sunday'], true);
    $schedule[$key] = [
        'enabled' => isset($saved[$key]['enabled']) ? (int) $saved[$key]['enabled'] : ($default_enabled ? 1 : 0),
        'start'   => isset($saved[$key]['start']) ? $saved[$key]['start'] : '09:00',
        'end'     => isset($saved[$key]['end'])   ? $saved[$key]['end']   : '17:00',
    ];
}

get_header();
gb_cleaner_preview_toolbar($gb_preview);
?>

<div class="gb-page-wrapper gb-subpage">
    <?php gb_cleaner_page_hero('Weekly schedule', 'The days and times you are usually available to work.', $gb_preview); ?>

    <div class="gb-container gb-subpage-body">
        <?php echo $msg; ?>
        <form class="gb-card" method="post" action="">
            <fieldset <?php disabled((bool)$gb_preview); ?>>
            <?php wp_nonce_field('gb_save_schedule', 'gb_schedule_nonce'); ?>
            <?php foreach ($days as $key => $label):
                $row = $schedule[$key];
            ?>
            <div class="gb-day-row">
                <label class="gb-day-toggle">
                    <input type="checkbox" class="gb-switch-input" data-gb-day name="availability[<?php echo esc_attr($key); ?>][enabled]" value="1" <?php checked($row['enabled'], 1); ?>>
                    <span class="gb-switch" aria-hidden="true"></span>
                    <?php echo esc_html($label); ?>
                </label>
                <div class="gb-day-times <?php echo $row['enabled'] ? '' : 'is-off'; ?>">
                    <input type="time" class="gb-input gb-input-sm" aria-label="<?php echo esc_attr($label); ?> start" name="availability[<?php echo esc_attr($key); ?>][start]" value="<?php echo esc_attr($row['start']); ?>">
                    <span>to</span>
                    <input type="time" class="gb-input gb-input-sm" aria-label="<?php echo esc_attr($label); ?> finish" name="availability[<?php echo esc_attr($key); ?>][end]" value="<?php echo esc_attr($row['end']); ?>">
                </div>
            </div>
            <?php endforeach; ?>

            <div class="gb-form-actions" style="margin-top:20px;">
                <button type="submit" name="gb_save_schedule" value="1" class="gb-btn gb-btn-primary">Save schedule</button>
            </div>
            </fieldset>
        </form>
    </div>
</div>

<script>
document.querySelectorAll('[data-gb-day]').forEach(function (t) {
    t.addEventListener('change', function () {
        var times = this.closest('.gb-day-row').querySelector('.gb-day-times');
        if (times) { times.classList.toggle('is-off', !this.checked); }
    });
});
</script>

<?php get_footer(); ?>
