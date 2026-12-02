<?php
/* Template Name: Contact Support */
$gb_preview = gb_cleaner_preview_context();
$user = $gb_preview ? $gb_preview['user'] : wp_get_current_user();
get_header();
gb_cleaner_preview_toolbar($gb_preview);
$sent = isset($_GET['contact_success']);
$error = isset($_GET['contact_error']);
$support_phone = function_exists('gb_get_support_phone') ? gb_get_support_phone() : '';
$gb_subject = isset($_GET['subject']) ? sanitize_text_field(wp_unslash($_GET['subject'])) : '';
?>

<?php
/*
 * Same as the public contact page: the wording lived in the template and so
 * could not be changed from the dashboard. Defaults are the previous text.
 */
$s_back    = gb_page_text('_gb_csup_back',    'Back to Dashboard');
$s_title   = gb_page_text('_gb_csup_title',   'Contact Support');
$s_sub     = gb_page_text('_gb_csup_sub',     'Having trouble? Our team in Liverpool is here to help.');
$s_phone_l = gb_page_text('_gb_csup_phone_label', 'Phone:');
$s_hours   = gb_page_text('_gb_csup_hours',   'Monday to Friday, 9 am to 5 pm');
$s_ok_t    = gb_page_text('_gb_csup_success_title', 'Message sent!');
$s_ok_b    = gb_page_text('_gb_csup_success_body',  "We'll be in touch shortly.");
$s_err_t   = gb_page_text('_gb_csup_error_title',   'Please check your details.');
$s_err_b   = gb_page_text('_gb_csup_error_body',    'All fields are required, including a valid email.');
$s_btn     = gb_page_text('_gb_csup_btn',     'Send Message');
?>

<div class="gb-page-wrapper gb-subpage">
    <?php gb_cleaner_page_hero($s_title, $s_sub, $gb_preview); ?>

    <div class="gb-container gb-subpage-body">
        <?php if ($sent): ?>
            <div class="gb-membership-notice gb-membership-notice-ok" role="status"><strong><?php echo esc_html($s_ok_t); ?></strong> <?php echo esc_html($s_ok_b); ?></div>
        <?php elseif ($error): ?>
            <div class="gb-membership-notice gb-membership-notice-error" role="alert"><strong><?php echo esc_html($s_err_t); ?></strong> <?php echo esc_html($s_err_b); ?></div>
        <?php endif; ?>

        <div class="gb-subpage-layout">
        <div>
        <?php if (!$sent): ?>
        <form class="gb-card" method="post">
            <fieldset <?php disabled((bool)$gb_preview); ?>>
            <div class="gb-card-head"><h2 class="gb-card-title">Send us a message</h2></div>
            <input type="hidden" name="gb_contact_action" value="submit_helpdesk">
            <?php wp_nonce_field('gb_contact_submit', 'gb_contact_nonce'); ?>
            <input type="text" name="gb_contact_website" value="" autocomplete="off" tabindex="-1" style="position:absolute; left:-9999px; opacity:0;" aria-hidden="true">
            <input type="hidden" name="gb_contact_ts" value="<?php echo esc_attr( gb_form_timing_token() ); ?>">

            <div class="gb-grid-2" style="gap:0 20px;">
                <div class="gb-form-group">
                    <label class="gb-label" for="gb-c-name">Name</label>
                    <input class="gb-input" id="gb-c-name" type="text" name="c_name" value="<?php echo esc_attr($user->exists() ? $user->display_name : ''); ?>" required autocomplete="name">
                </div>
                <div class="gb-form-group">
                    <label class="gb-label" for="gb-c-email">Email</label>
                    <input class="gb-input" id="gb-c-email" type="email" name="c_email" value="<?php echo esc_attr($user->exists() ? $user->user_email : ''); ?>" required autocomplete="email">
                </div>
            </div>
            <div class="gb-form-group">
                <label class="gb-label" for="gb-c-subject">Subject</label>
                <input class="gb-input" id="gb-c-subject" type="text" name="c_subject" value="<?php echo esc_attr($gb_subject); ?>" required>
            </div>
            <div class="gb-form-group">
                <label class="gb-label" for="gb-c-message">Message</label>
                <textarea class="gb-textarea" id="gb-c-message" name="c_message" rows="5" required></textarea>
            </div>
            <div class="gb-form-actions">
                <button type="submit" class="gb-btn gb-btn-primary"><?php echo esc_html($s_btn); ?></button>
            </div>
            </fieldset>
        </form>
        <?php endif; ?>
        </div>
        <aside class="gb-subpage-aside">
        <div class="gb-card">
            <div class="gb-card-head">
                <h2 class="gb-card-title">Call us</h2>
                <span class="gb-hint" style="margin:0;"><?php echo esc_html($s_hours); ?></span>
            </div>
            <p style="margin:0; font-size:1.1rem; font-weight:700;">
                <?php $gb_phone = $support_phone ?: '07974 903568'; ?>
                <a href="tel:<?php echo esc_attr(preg_replace('/[^0-9+]/', '', $gb_phone)); ?>"><?php echo esc_html($gb_phone); ?></a>
            </p>
        </div>

        </aside>
        </div>
    </div>
</div>
<?php get_footer(); ?>
