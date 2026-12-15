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

        /*
         * Not saved, with a reason, rather than quietly changed:
         * - contact details in About me (customers pay a membership to reach
         *   cleaners and book through the site, so a number or link there is
         *   a way round both);
         * - an hourly rate outside the range the team has set.
         * Everything else on the form still saves.
         */
        $gb_form_errors = [];
        $gb_bio_issue = function_exists('gb_bio_contact_problem') ? gb_bio_contact_problem($bio) : '';
        if ($gb_bio_issue !== '') {
            $gb_form_errors[] = 'Your About me was not saved because it contains ' . $gb_bio_issue . '. Customers contact and book you through The Green Broom, so please take it out.';
            $gb_bio_draft = $bio;
        } else {
            wp_update_post(['ID' => $cleaner_id, 'post_content' => $bio]);
        }
        $gb_rate_issue = function_exists('gb_rate_problem') ? gb_rate_problem($rate) : '';
        if ($gb_rate_issue !== '' && $rate !== '') {
            $gb_form_errors[] = 'Your hourly rate was not changed. ' . $gb_rate_issue;
        } elseif ($gb_rate_issue === '') {
            update_post_meta($cleaner_id, 'hourly_rate', $rate);
        }

        /*
         * All three location keys, the same set the manager dashboard writes.
         * This screen used to write only two, so _gb_location kept whatever a
         * manager had typed months earlier - and the search matches on every
         * key, which is how a Liverpool cleaner was still turning up under
         * "Manchester".
         */
        gb_set_cleaner_location($cleaner_id, $loc);
        // How their name shows to customers (inc/cleaner-display-name.php).
        if (isset($_POST['name_display']) && function_exists('gb_set_cleaner_name_display')) {
            gb_set_cleaner_name_display($cleaner_id, sanitize_key(wp_unslash($_POST['name_display'])));
        }
        if (isset($_POST['postcodes']) && function_exists('gb_normalise_postcode_districts')) {
            update_post_meta($cleaner_id, '_gb_postcodes', gb_normalise_postcode_districts(wp_unslash($_POST['postcodes'])));
        }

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

        // Availability is set on the Schedule page now, which keeps the
        // public grid in step with the hours. Nothing to save here.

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
            } elseif (function_exists('gb_notify_team_of_new_photo')) {
                // Goes up straight away; the team is told so it is never unseen.
                gb_notify_team_of_new_photo($cleaner_id);
            }
        }

        gb_onboarding_record($gb_page_user->ID, 'profile_saved');
        if (!empty($gb_form_errors)) {
            $msg = '<div class="gb-membership-notice gb-membership-notice-error" role="alert">' . implode('<br>', array_map('esc_html', $gb_form_errors)) . ($gb_photo_error !== '' ? '<br>Your photo was not saved: ' . esc_html($gb_photo_error) : '') . '<br>Everything else is saved.</div>';
        } elseif ($gb_photo_error !== '') {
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
$gb_bio_edit = html_entity_decode((string) (isset($gb_bio_draft) ? $gb_bio_draft : $bio), ENT_QUOTES | ENT_HTML5, 'UTF-8');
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

<?php
$gb_profile_live = get_post_status($cleaner_id) === 'publish';
// The preview card shows the name exactly as customers will see it.
$gb_display_name = function_exists('gb_cleaner_public_name') ? gb_cleaner_public_name($cleaner_id) : get_the_title($cleaner_id);
$gb_area_label   = $gb_area === 'outside' ? 'Outside our areas' : $gb_area;
?>
<div class="gb-page-wrapper gb-subpage">
    <?php gb_cleaner_page_hero('Edit profile', 'What customers see on your listing.', $gb_preview); ?>

    <div class="gb-container gb-subpage-body">
        <?php echo $msg; ?>
        <form method="post" enctype="multipart/form-data" data-gb-unsaved>
            <fieldset <?php disabled((bool)$gb_preview); ?>>
            <input type="hidden" name="gb_save" value="1">
            <?php wp_nonce_field('gb_edit_profile', 'gb_edit_profile_nonce'); ?>

            <div class="gb-subpage-layout">
                <div>
                    <div class="gb-card">
                        <div class="gb-card-head"><h2 class="gb-card-title">About you</h2></div>
                        <div class="gb-form-group">
                            <label class="gb-label" for="gb-bio">About me</label>
                            <p class="gb-hint">A few lines about you, your experience and how you work. This is the first thing customers read. Please do not include phone numbers, email addresses or links: customers contact you through The Green Broom.</p>
                            <textarea id="gb-bio" name="bio" class="gb-textarea" style="min-height:200px;"><?php echo esc_textarea($gb_bio_edit); ?></textarea>
                        </div>
                        <div class="gb-grid-3" style="gap:16px 20px;">
                            <div class="gb-form-group" style="margin-bottom:0;">
                                <label class="gb-label" for="gb-rate">Hourly rate (£)</label>
                                <input id="gb-rate" type="number" name="rate" class="gb-input" step="0.5" inputmode="decimal" value="<?php echo esc_attr($rate); ?>" placeholder="e.g. 16" aria-describedby="gb-rate-hint">
                                <p class="gb-hint" id="gb-rate-hint" style="margin:6px 0 0; font-size:.8rem;">Between £<?php echo esc_html(function_exists('gb_rate_min') ? rtrim(rtrim(number_format(gb_rate_min(), 2), '0'), '.') : '13'); ?> and £<?php echo esc_html(function_exists('gb_rate_max') ? rtrim(rtrim(number_format(gb_rate_max(), 2), '0'), '.') : '35'); ?>.</p>
                            </div>
                            <div class="gb-form-group" style="margin-bottom:0;">
                                <label class="gb-label" for="gb-location">Town or area</label>
                                <input id="gb-location" type="text" name="location" class="gb-input" value="<?php echo esc_attr($loc); ?>" placeholder="e.g. Crosby">
                            </div>
                            <div class="gb-form-group" style="margin-bottom:0;">
                                <label class="gb-label" for="gb-service-area">Service area</label>
                                <select id="gb-service-area" name="service_area" class="gb-select">
                                    <option value="">Choose your area</option>
                                    <?php foreach (gb_application_areas() as $area): ?><option value="<?php echo esc_attr($area); ?>" <?php selected($gb_area, $area); ?>><?php echo esc_html($area); ?></option><?php endforeach; ?>
                                    <option value="outside" <?php selected($gb_area, 'outside'); ?>>Outside these areas</option>
                                </select>
                            </div>
                        </div>
                        <div class="gb-form-group" style="margin:16px 0 0;">
                            <label class="gb-label" for="gb-postcodes">Postcodes you cover</label>
                            <input id="gb-postcodes" type="text" name="postcodes" class="gb-input" value="<?php echo esc_attr((string) get_post_meta($cleaner_id, '_gb_postcodes', true)); ?>" placeholder="e.g. L21, L22, L23" autocapitalize="characters" aria-describedby="gb-postcodes-hint">
                            <p class="gb-hint" id="gb-postcodes-hint" style="margin:6px 0 0; font-size:.8rem;">Customers search by postcode, so list the first part of each one you travel to.</p>
                        </div>
                        <?php if (function_exists('gb_cleaner_name_display')): $gb_full = get_post_field('post_title', $cleaner_id, 'raw'); $gb_nd = gb_cleaner_name_display($cleaner_id); ?>
                            <div class="gb-form-group" role="group" aria-labelledby="gb-name-display-label" style="margin:20px 0 0; padding-top:20px; border-top:1px solid #f1f5f9;">
                                <span class="gb-label" id="gb-name-display-label">How customers see your name</span>
                                <div class="gb-option-grid" style="grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); margin:6px 0 8px;">
                                    <label class="gb-option"><input type="radio" name="name_display" value="initial" <?php checked($gb_nd, 'initial'); ?>><span><strong><?php echo esc_html(gb_public_name_from($gb_full, 'initial')); ?></strong><br>First name and initial</span></label>
                                    <label class="gb-option"><input type="radio" name="name_display" value="full" <?php checked($gb_nd, 'full'); ?>><span><strong><?php echo esc_html(gb_public_name_from($gb_full, 'full')); ?></strong><br>Full name</span></label>
                                </div>
                                <p class="gb-hint" style="margin:0; font-size:.8rem;">Only your public profile changes. We always keep your full, verified name for checks and payouts. Your photo is optional too.</p>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($gb_services_all)): ?>
                    <div class="gb-card">
                        <div class="gb-card-head">
                            <h2 class="gb-card-title">Services you offer</h2>
                            <span class="gb-badge <?php echo $gb_mine ? 'gb-badge-success' : 'gb-badge-warning'; ?>"><?php echo count($gb_mine) ? count($gb_mine) . ' chosen' : 'None chosen'; ?></span>
                        </div>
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

                    <?php if (function_exists('gb_schedule_summary')): $gb_hours = gb_schedule_summary($cleaner_id); ?>
                    <div class="gb-card">
                        <div class="gb-card-head">
                            <h2 class="gb-card-title">When you work</h2>
                            <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/schedule/'), $gb_preview)); ?>" class="gb-btn gb-btn-secondary gb-btn-sm">Change my schedule</a>
                        </div>
                        <?php if ($gb_hours !== ''): ?>
                            <p style="margin:0 0 6px; font-weight:600;"><?php echo esc_html($gb_hours); ?></p>
                            <p class="gb-hint" style="margin:0;">Shown on your profile. Change your days and hours on your Schedule.</p>
                        <?php else: ?>
                            <p class="gb-hint" style="margin:0;">You have not set your working days yet. Add them on your Schedule and customers will see when you are usually free.</p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <div class="gb-form-actions gb-only-narrow gb-sticky-save">
                        <button type="submit" class="gb-btn gb-btn-primary">Save changes</button>
                    </div>
                </div>

                <aside class="gb-subpage-aside gb-subpage-aside-first">
                    <div class="gb-card text-center" id="photo">
                        <?php if ($gb_photo_url): ?>
                            <img src="<?php echo esc_url($gb_photo_url); ?>" alt="Your profile photo" style="width:120px; height:120px; border-radius:50%; object-fit:cover; border:1px solid var(--border-color); display:block; margin:0 auto 14px;">
                        <?php else: ?>
                            <span aria-hidden="true" class="dashicons dashicons-camera" style="display:block; width:120px; height:120px; margin:0 auto 14px; border-radius:50%; background:#f1f5f9; color:#94a3b8; font-size:40px; line-height:120px; text-align:center;"></span>
                        <?php endif; ?>
                        <div style="font-weight:700; font-size:1.1rem;"><?php echo esc_html($gb_display_name); ?></div>
                        <div class="gb-hint" style="margin:2px 0 14px;"><?php echo esc_html(trim(implode(' · ', array_filter([$loc, $gb_area_label, $rate !== '' ? '£' . $rate . '/hr' : ''])))); ?></div>
                        <?php if (!$gb_photo_url): ?>
                            <p class="gb-hint" style="text-align:left;">No photo yet. It is optional, but listings with a clear, friendly photo of your face get more bookings.</p>
                        <?php endif; ?>
                        <label class="gb-label" for="gb-photo" style="text-align:left;"><?php echo $gb_photo_url ? 'Replace photo' : 'Add a photo'; ?></label>
                        <input id="gb-photo" type="file" name="gb_profile_photo" accept="image/jpeg,image/png,image/webp">
                        <p class="gb-hint" style="text-align:left; margin:8px 0 0; font-size:.8rem;">JPG, PNG or WebP, up to 8MB.</p>
                    </div>

                    <div class="gb-card gb-only-wide">
                        <button type="submit" class="gb-btn gb-btn-primary gb-btn-block">Save changes</button>
                        <p class="gb-hint" style="margin:12px 0 0; text-align:center;">
                            <?php if ($gb_profile_live): ?>
                                Changes show on your listing straight away.
                                <a href="<?php echo esc_url(get_permalink($cleaner_id)); ?>" target="_blank" rel="noopener">View my profile</a>
                            <?php else: ?>
                                Your listing goes live once you are verified.
                            <?php endif; ?>
                        </p>
                    </div>
                </aside>
            </div>
            </fieldset>
        </form>
    </div>
</div>
<?php get_footer(); ?>
