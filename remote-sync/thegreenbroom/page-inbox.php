<?php
/* Template Name: Inbox */

if (!is_user_logged_in()) { wp_redirect(home_url('/login')); exit; }
$gb_preview = gb_cleaner_preview_context();
list($gb_page_user, $cleaner_id) = gb_cleaner_page_subject($gb_preview);

get_header();
gb_cleaner_preview_toolbar($gb_preview);

$inbox_notice = isset($_GET['msg']) ? sanitize_key(wp_unslash($_GET['msg'])) : '';
$gb_inbox_notices = [
    'reply_sent'     => ['ok',    'Reply sent and marked as replied.'],
    'reply_expired'  => ['warn',  'That form had timed out, so nothing was sent. Your reply is back in its box below: press Send again.'],
    'reply_queued'   => ['warn',  'Reply saved and marked as replied. The email service did not take it just now, so it is queued and will be retried automatically. There is no need to send it again.'],
    'replied_nomail' => ['warn',  'Marked as replied, but the email could not be sent (no valid sender email, or mail is not configured yet).'],
    'reply_error'    => ['error', 'Could not send that reply. Please add a message and try again.'],
];
?>

<div class="gb-page-wrapper gb-subpage">
    <?php gb_cleaner_page_hero('Messages', 'Enquiries from customers. Reply here so the conversation is kept on your account.', $gb_preview); ?>

    <div class="gb-container gb-subpage-body">
        <?php if (isset($gb_inbox_notices[$inbox_notice])): list($gb_tone, $gb_text) = $gb_inbox_notices[$inbox_notice]; ?>
            <div class="gb-membership-notice gb-membership-notice-<?php echo esc_attr($gb_tone); ?>" role="status"><?php echo esc_html($gb_text); ?></div>
        <?php endif; ?>

        <?php
        $msgs = $cleaner_id ? new WP_Query([
            'post_type'      => 'gb_message',
            'meta_key'       => '_gb_related_cleaner',
            'meta_value'     => $cleaner_id,
            'posts_per_page' => 20,
        ]) : null;
        ?>

        <?php if (!$cleaner_id): ?>
            <div class="gb-card">We could not find a cleaner profile on this account. <a href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/contact-support/'), $gb_preview)); ?>">Contact the team</a> and we will sort it out.</div>
        <?php elseif (!$msgs->have_posts()): ?>
            <div class="gb-card text-center">
                <h2 class="gb-card-title" style="margin-bottom:6px;">No messages yet</h2>
                <p class="gb-hint" style="margin:0;">When a customer sends you an enquiry it will appear here, and we will email you too.</p>
            </div>
        <?php else: ?>
            <?php while ($msgs->have_posts()): $msgs->the_post();
                $sender    = get_post_meta(get_the_ID(), '_gb_sender_name', true);
                $email     = get_post_meta(get_the_ID(), '_gb_sender_email', true);
                $responded = get_post_meta(get_the_ID(), '_gb_responded_date', true);
            ?>
                <article class="gb-card">
                    <div class="gb-card-head">
                        <div>
                            <h2 class="gb-card-title"><?php echo esc_html($sender ?: 'Customer'); ?></h2>
                            <?php /* Plain text, not a mailto link: replying outside the platform
                                     records nothing, so the thread stayed on "Awaiting reply". */ ?>
                            <div class="gb-hint" style="margin:2px 0 0;"><?php echo esc_html($email); ?> &middot; <?php echo esc_html(get_the_date('j M Y, g:i a')); ?></div>
                        </div>
                        <span class="gb-badge <?php echo $responded ? 'gb-badge-success' : 'gb-badge-warning'; ?>"><?php echo $responded ? 'Replied' : 'Awaiting reply'; ?></span>
                    </div>
                    <div style="line-height:1.6; margin-bottom:18px;"><?php echo nl2br(esc_html(get_the_content())); ?></div>

                    <?php if (is_email($email)): ?>
                        <form method="post" action="<?php echo esc_url(home_url('/inbox')); ?>">
                            <fieldset <?php disabled((bool)$gb_preview); ?>>
                                <input type="hidden" name="gb_reply_action" value="reply_message">
                                <input type="hidden" name="message_id" value="<?php echo get_the_ID(); ?>">
                                <input type="hidden" name="gb_reply_redirect" value="<?php echo esc_url(home_url('/inbox')); ?>">
                                <?php wp_nonce_field('gb_reply_message', 'gb_reply_nonce'); ?>
                                <label class="gb-label" for="gb-reply-<?php echo get_the_ID(); ?>">Your reply</label>
                                <textarea id="gb-reply-<?php echo get_the_ID(); ?>" name="gb_reply_body" class="gb-textarea" required style="min-height:100px;"><?php echo esc_textarea(!$gb_preview && function_exists('gb_take_reply_draft') ? gb_take_reply_draft(get_the_ID()) : ''); ?></textarea>
                                <div class="gb-form-actions">
                                    <button type="submit" class="gb-btn gb-btn-primary">Send reply</button>
                                </div>
                            </fieldset>
                        </form>
                    <?php else: ?>
                        <div class="gb-membership-notice gb-membership-notice-warn" style="margin:0;">No valid reply address came with this enquiry, so it cannot be answered from here.</div>
                    <?php endif; ?>
                </article>
            <?php endwhile; wp_reset_postdata(); ?>
        <?php endif; ?>
    </div>
</div>
<?php get_footer(); ?>
