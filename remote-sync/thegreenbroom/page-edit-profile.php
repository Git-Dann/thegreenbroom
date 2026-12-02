<?php
/* Template Name: Edit Profile */

if (!is_user_logged_in()) { wp_redirect(home_url('/login')); exit; }
$gb_preview = gb_cleaner_preview_context();
$gb_page_user = $gb_preview ? $gb_preview['user'] : wp_get_current_user();

// 1. Find Profile Directly (No helper function needed)
$cleaner_query = new WP_Query([
    'post_type' => 'gb_cleaner', 'p' => $gb_preview ? $gb_preview['id'] : 0,
    'author' => $gb_page_user->ID,
    'posts_per_page' => 1,
    'post_status' => ['publish', 'pending', 'draft'],
]);

if (!$cleaner_query->have_posts()) {
    get_header();
gb_cleaner_preview_toolbar($gb_preview);
    get_template_part('template-parts/cleaner-no-profile');
    get_footer();
    return;
}
$cleaner_id = $cleaner_query->posts[0]->ID;

// 2. Save Logic
$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gb_save'])) {
    if (empty($_POST['gb_edit_profile_nonce']) || !wp_verify_nonce($_POST['gb_edit_profile_nonce'], 'gb_edit_profile')) {
        $msg = '<div class="gb-membership-notice gb-membership-notice-error" role="alert">Security check failed. Please refresh and try again.</div>';
    } else {
        if (isset($_POST['service_area'])) {
            $area = sanitize_text_field(wp_unslash($_POST['service_area']));
            if ($area === 'outside' || gb_application_area_allowed($area)) { update_post_meta($cleaner_id, '_gb_application_service_area', $area); }
        }
        $bio = isset($_POST['bio']) ? wp_kses_post(wp_unslash($_POST['bio'])) : '';
        $rate = isset($_POST['rate']) ? sanitize_text_field(wp_unslash($_POST['rate'])) : '';
        $loc = isset($_POST['location']) ? sanitize_text_field(wp_unslash($_POST['location'])) : '';

        wp_update_post(['ID' => $cleaner_id, 'post_content' => $bio]);
        update_post_meta($cleaner_id, 'hourly_rate', $rate);

        /*
         * All three location keys, the same set the manager dashboard writes.
         * This screen used to write only two, so _gb_location kept whatever a
         * manager had typed months earlier - and the search matches on every
         * key, which is how a Liverpool cleaner was still turning up under
         * "Manchester".
         */
        gb_set_cleaner_location($cleaner_id, $loc);

        /*
         * Services the cleaner offers. Stored as an array of published
         * gb_service TITLES, because that is exactly what the listings filter
         * matches against and what the public profile renders. Anything not in
         * the current catalogue is discarded, so a stale or hand-crafted POST
         * cannot write a value that will never match.
         */
        $gb_catalogue = wp_list_pluck(get_posts([
            'post_type'   => 'gb_service',
            'post_status' => 'publish',
            'numberposts' => -1,
        ]), 'post_title');
        $gb_chosen = isset($_POST['gb_services']) && is_array($_POST['gb_services'])
            ? array_map('sanitize_text_field', wp_unslash($_POST['gb_services']))
            : [];
        update_post_meta($cleaner_id, 'gb_services', array_values(array_intersect($gb_catalogue, $gb_chosen))); 

        /*
         * Availability. Passed through unconditionally, including when nothing
         * is ticked: a cleaner who has stopped working Saturdays has to be able
         * to say so, and unchecked boxes submit nothing at all.
         */
        if (function_exists('gb_save_availability_slots')) {
            gb_save_availability_slots($cleaner_id, isset($_POST['gb_availability_slots']) ? $_POST['gb_availability_slots'] : []);
        }

        /*
         * Profile photo. Optional, and only touched when a file was chosen, so
         * saving the rest of the form never removes a photo. A failed upload
         * still saves everything else; the cleaner is told what went wrong.
         */
        $gb_photo_error = '';
        if (!empty($_FILES['gb_profile_photo']['name']) && function_exists('gb_save_cleaner_profile_photo')) {
            $gb_photo_result = gb_save_cleaner_profile_photo($cleaner_id, $_FILES['gb_profile_photo']);
            if (is_wp_error($gb_photo_result)) {
                $gb_photo_error = $gb_photo_result->get_error_message();
            }
        }

        gb_onboarding_record($gb_page_user->ID, 'profile_saved');
        if ($gb_photo_error !== '') {
            $msg = '<div class="gb-membership-notice gb-membership-notice-error" role="alert">Your other changes are saved, but your photo was not: ' . esc_html($gb_photo_error) . '</div>';
        } else {
            $msg = '<div class="gb-membership-notice gb-membership-notice-ok" role="status">Your profile is saved.</div>';
        }
    }
}

// 3. Get Data
$bio = get_post_field('post_content', $cleaner_id);
$rate = get_post_meta($cleaner_id, 'hourly_rate', true);
$loc = gb_get_cleaner_location($cleaner_id);
$gb_photo_url = get_the_post_thumbnail_url($cleaner_id, 'medium') ?: '';

get_header();
gb_cleaner_preview_toolbar($gb_preview);

/*
 * The bio is saved through wp_kses_post, which stores "&" as "&amp;". Printed
 * straight into the textarea that was escaped a second time, so cleaners saw
 * "&amp;" in their own About text. Decode once for editing; saving encodes it
 * again, and the public profile shows a plain "&".
 */
$gb_bio_edit = html_entity_decode((string) $bio, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$gb_area = get_post_meta($cleaner_id, '_gb_application_service_area', true);
$gb_services_all = get_posts([
    'post_type'   => 'gb_service',
    'post_status' => 'publish',
    'numberposts' => -1,
    'orderby'     => 'title',
    'order'       => 'ASC',
]);
$gb_mine = get_post_meta($cleaner_id, 'gb_services', true);
$gb_mine = is_array($gb_mine) ? $gb_mine : [];
?>

<div class="gb-page-wrapper gb-subpage">
    <?php gb_cleaner_page_hero('Edit profile', 'What customers see on your listing. Save at the bottom when you are done.', $gb_preview); ?>

    <div class="gb-container gb-subpage-body">
        <?php echo $msg; ?>
        <form method="post" enctype="multipart/form-data">
            <fieldset <?php disabled((bool)$gb_preview); ?>>
            <input type="hidden" name="gb_save" value="1">
            <?php wp_nonce_field('gb_edit_profile', 'gb_edit_profile_nonce'); ?>

            <div class="gb-card" id="photo">
                <div class="gb-card-head"><h2 class="gb-card-title">Profile photo</h2><?php if (!$gb_photo_url): ?><span class="gb-badge gb-badge-warning">Not added</span><?php endif; ?></div>
                <div style="display:flex; gap:20px; align-items:center; flex-wrap:wrap;">
                    <?php if ($gb_photo_url): ?>
                        <img src="<?php echo esc_url($gb_photo_url); ?>" alt="Your profile photo" style="width:88px; height:88px; border-radius:50%; object-fit:cover; flex:0 0 auto; border:1px solid var(--border-color);">
                    <?php else: ?>
                        <span aria-hidden="true" class="dashicons dashicons-camera" style="width:88px; height:88px; border-radius:50%; background:#f1f5f9; color:#94a3b8; font-size:32px; line-height:88px; text-align:center; flex:0 0 auto;"></span>
                    <?php endif; ?>
                    <div style="flex:1 1 260px; min-width:0;">
                        <p class="gb-hint">
                            <?php echo $gb_photo_url
                                ? 'This is the photo customers see. Choose a new one to replace it.'
                                : 'Optional, but listings with a clear, friendly photo of your face get more bookings.'; ?>
                        </p>
                        <input type="file" name="gb_profile_photo" accept="image/jpeg,image/png,image/webp" aria-label="Profile photo">
                        <p class="gb-hint" style="margin:8px 0 0; font-size:.8rem;">JPG, PNG or WebP, up to 8MB.</p>
                    </div>
                </div>
            </div>

            <div class="gb-card">
                <div class="gb-card-head"><h2 class="gb-card-title">About you</h2></div>
                <div class="gb-form-group">
                    <label class="gb-label" for="gb-bio">About me</label>
                    <p class="gb-hint">A few lines about you, your experience and how you work.</p>
                    <textarea id="gb-bio" name="bio" class="gb-textarea"><?php echo esc_textarea($gb_bio_edit); ?></textarea>
                </div>
                <div class="gb-grid-2" style="gap:0 20px;">
                    <div class="gb-form-group">
                        <label class="gb-label" for="gb-rate">Hourly rate (£)</label>
                        <input id="gb-rate" type="number" name="rate" class="gb-input" min="0" step="0.5" value="<?php echo esc_attr($rate); ?>">
                    </div>
                    <div class="gb-form-group">
                        <label class="gb-label" for="gb-location">Town or area</label>
                        <input id="gb-location" type="text" name="location" class="gb-input" value="<?php echo esc_attr($loc); ?>" placeholder="e.g. Crosby">
                    </div>
                </div>
                <div class="gb-form-group" style="margin-bottom:0;">
                    <label class="gb-label" for="gb-service-area">Where will you provide cleaning?</label>
                    <select id="gb-service-area" name="service_area" class="gb-select">
                        <option value="">Choose your service area</option>
                        <?php foreach (gb_application_areas() as $area): ?><option value="<?php echo esc_attr($area); ?>" <?php selected($gb_area, $area); ?>><?php echo esc_html($area); ?></option><?php endforeach; ?>
                        <option value="outside" <?php selected($gb_area, 'outside'); ?>>Outside these areas</option>
                    </select>
                </div>
            </div>

            <?php if (!empty($gb_services_all)): ?>
            <div class="gb-card">
                <div class="gb-card-head"><h2 class="gb-card-title">Services you offer</h2></div>
                <p class="gb-hint">Customers filter by these. Tick none and you will not show up when someone searches for a particular service.</p>
                <div class="gb-option-grid" style="margin-bottom:0;">
                    <?php foreach ($gb_services_all as $gb_sv): ?>
                        <label class="gb-option">
                            <input type="checkbox" name="gb_services[]" value="<?php echo esc_attr($gb_sv->post_title); ?>" <?php checked(in_array($gb_sv->post_title, $gb_mine, true)); ?>>
                            <span><?php echo esc_html($gb_sv->post_title); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (function_exists('gb_render_availability_editor')): ?>
            <div class="gb-card">
                <div class="gb-card-head"><h2 class="gb-card-title">When you are usually free</h2></div>
                <p class="gb-hint">Shown on your profile. Leave it all unticked and it will not show.</p>
                <?php gb_render_availability_editor($cleaner_id); ?>
            </div>
            <?php endif; ?>

            <div class="gb-form-actions">
                <button type="submit" class="gb-btn gb-btn-primary">Save changes</button>
            </div>
            </fieldset>
        </form>
    </div>
</div>
<?php get_footer(); ?>
