<?php
/**
 * Messaging
 *
 * Extracted verbatim from functions.php, which had grown to 6,642 lines -
 * long enough that a function could be called but never defined without
 * anyone noticing. Nothing here was rewritten in the move.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* ==========================================================================
   4. MESSAGING SYSTEM
   ========================================================================== */

function gb_send_cleaner_message() {
    if (!empty($_POST['gb_honeypot'])) wp_send_json_error(['message'=>'Spam detected.']);
    check_ajax_referer('gb_msg_nonce', 'security');

    // Messaging cleaners is for members once the gate is on. Enforced here,
    // not just by hiding the button.
    if (function_exists('gb_can_contact_cleaners') && !gb_can_contact_cleaners()) {
        wp_send_json_error(['message' => 'Messaging cleaners is for members. Become a member to get in touch.']);
    }

    $cleaner_id = intval($_POST['cleaner_id']);

    /*
     * Only to a live, approved cleaner. Any profile used to do, including a
     * draft one the sender had just made by registering as a cleaner - who
     * could then "reply" from their inbox and have the site email any address
     * they had typed in as the sender, from the site's own verified domain.
     */
    if (get_post_type($cleaner_id) !== 'gb_cleaner' || get_post_status($cleaner_id) !== 'publish'
        // Hidden by the paid-listing gate: not findable, so not messageable either.
        || (function_exists('gb_listing_gate_enabled') && gb_listing_gate_enabled()
            && function_exists('gb_cleaner_listing_is_paid') && !gb_cleaner_listing_is_paid($cleaner_id))) {
        wp_send_json_error(['message' => 'That cleaner is not available to message.']);
    }

    /*
     * A signed-in account always writes as itself. The name and email boxes
     * used to be taken at face value, so a member could type somebody else's
     * address and the cleaner's reply went there instead.
     */
    $sender_user = wp_get_current_user();
    $sender_id   = ($sender_user && $sender_user->exists()) ? (int) $sender_user->ID : 0;
    if ($sender_id) {
        list($name, $email) = gb_message_sender_from_account($sender_user);
    } else {
        $name  = isset($_POST['sender_name']) ? sanitize_text_field(wp_unslash($_POST['sender_name'])) : '';
        $email = isset($_POST['sender_email']) ? sanitize_email(wp_unslash($_POST['sender_email'])) : '';
    }
    $body = isset($_POST['message_body']) ? sanitize_textarea_field(wp_unslash($_POST['message_body'])) : '';

    // Same anti-spam layers as the contact/helpdesk form, so spam can't simply
    // move to this endpoint instead.
    $rate_state = gb_rate_limit_check('cleaner_message', 3, HOUR_IN_SECONDS, $email);
    $ip_state   = gb_rate_limit_check('cleaner_message_ip', 6, HOUR_IN_SECONDS);
    if ($rate_state['blocked'] || $ip_state['blocked']) {
        wp_send_json_error(['message' => gb_get_rate_limit_message($rate_state['blocked'] ? $rate_state : $ip_state)]);
    }
    gb_record_rate_limit_hit('cleaner_message', HOUR_IN_SECONDS, $email);
    gb_record_rate_limit_hit('cleaner_message_ip', HOUR_IN_SECONDS);

    if (!$name || !$email || !$body) wp_send_json_error(['message'=>'Please fill in all fields.']);

    // Identical payload replayed, or promotional content: acknowledge success
    // so bots get nothing to tune against, but store nothing.
    $subject_line = 'Inquiry from ' . $name;
    if (
        gb_message_is_duplicate($email, $subject_line, $body)
        || gb_message_looks_like_spam($name, $email, $subject_line, $body)
    ) {
        wp_send_json_success(['message' => gb_enquiry_sent_message($cleaner_id, (bool) $sender_id)]);
    }

    $msg_id = wp_insert_post(['post_type'=>'gb_message', 'post_title'=>'Inquiry from '.$name, 'post_content'=>$body, 'post_status'=>'publish']);

    if ($msg_id) {
        // Only attach a related cleaner when we genuinely have a valid cleaner
        // target. Without this guard a missing/zero cleaner_id (or a manager-
        // directed message) gets bucketed under whichever cleaner post the
        // stray ID resolves to in the inbox, which is how manager messages
        // ended up showing "To: Alston Knight".
        if ($cleaner_id > 0 && get_post_type($cleaner_id) === 'gb_cleaner') {
            update_post_meta($msg_id, '_gb_related_cleaner', $cleaner_id);
        }
        update_post_meta($msg_id, '_gb_sender_name', $name);
        update_post_meta($msg_id, '_gb_sender_email', $email);
        update_post_meta($msg_id, '_gb_responded_date', '');
        if ($sender_id) {
            update_post_meta($msg_id, '_gb_sender_user_id', $sender_id);
        }
        // The team still gets every enquiry, as before: they keep an eye on them.
        gb_notify_support_message($msg_id, 'Cleaner enquiry');
        // The cleaner is the one who has to answer it.
        gb_notify_cleaner_of_enquiry($msg_id, $cleaner_id);
        // A copy for the sender, only to an account's own address: a typed
        // one could be anybody's, and this would mail them whatever was typed.
        if ($sender_id) {
            gb_send_enquiry_copy_to_sender($msg_id, $cleaner_id);
        }
        if (function_exists('gb_track')) {
            gb_track('cleaner_enquiry', 'Lead', [
                'content_name'     => get_the_title($cleaner_id),
                'content_category' => 'Cleaner enquiry',
                'content_ids'      => [(string) $cleaner_id],
            ], ['label' => get_the_title($cleaner_id), 'email' => $email]);
        }
        wp_send_json_success(['message' => gb_enquiry_sent_message($cleaner_id, (bool) $sender_id)]);
    } else {
        wp_send_json_error(['message'=>'System error.']);
    }
}
add_action('wp_ajax_gb_send_message', 'gb_send_cleaner_message');
add_action('wp_ajax_nopriv_gb_send_message', 'gb_send_cleaner_message');


/**
 * The name and email an enquiry from a signed-in account goes out under: the
 * account's own, never what was typed in the form.
 *
 * @return array{0:string,1:string}
 */
function gb_message_sender_from_account($user) {
    $first = trim((string) $user->first_name);
    $last  = trim((string) $user->last_name);
    $name  = trim($first . ' ' . $last);
    if ($name === '') {
        $name = trim((string) $user->display_name) !== '' ? $user->display_name : $user->user_login;
    }
    $name = sanitize_text_field($name);
    if (function_exists('gb_tidy_person_name')) {
        $name = gb_tidy_person_name($name);
    }

    return [$name, sanitize_email((string) $user->user_email)];
}

/**
 * A cleaner's name for emails: their first name, from the profile title.
 */
function gb_cleaner_first_name($cleaner_id) {
    $title = html_entity_decode((string) get_post_field('post_title', $cleaner_id), ENT_QUOTES, 'UTF-8');
    $first = function_exists('gb_first_name_only') ? gb_first_name_only($title) : strtok(trim($title), ' ');

    return $first !== '' && $first !== false ? $first : 'your cleaner';
}

/**
 * What the sender sees once their message has gone.
 */
function gb_enquiry_sent_message($cleaner_id, $has_account) {
    $first = gb_cleaner_first_name($cleaner_id);

    return $has_account
        ? sprintf('Message sent. We have emailed %s and sent you a copy. Their reply will come to your email.', $first)
        : sprintf('Message sent. We have emailed %s, and their reply will come to your email.', $first);
}

/**
 * Email the cleaner a new enquiry, pointing them at their inbox to answer it.
 *
 * Replying through the inbox is what records the reply and emails the
 * customer, so the email sends them there rather than carrying the
 * customer's address. Its Reply-To is the site's usual one (the team).
 */
function gb_notify_cleaner_of_enquiry($msg_id, $cleaner_id) {
    $author_id = function_exists('gb_get_cleaner_author_id') ? gb_get_cleaner_author_id($cleaner_id) : (int) get_post_field('post_author', $cleaner_id);
    $cleaner   = $author_id ? get_userdata($author_id) : false;
    if (!$cleaner || !is_email($cleaner->user_email)) {
        return false;
    }

    $sender       = (string) get_post_meta($msg_id, '_gb_sender_name', true);
    $sender_first = function_exists('gb_first_name_only') ? gb_first_name_only($sender) : $sender;
    $body_text    = (string) get_post_field('post_content', $msg_id);
    // First name only, as the booking emails greet cleaners.
    $hello        = trim((string) $cleaner->first_name) !== '' && function_exists('gb_brevo_first_name')
        ? gb_brevo_first_name($cleaner->first_name)
        : gb_cleaner_first_name($cleaner_id);
    $site         = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);

    $subject = sprintf('New message from %s on %s', $sender, $site);
    $body    = "Hello {$hello},\n\n"
        . "{$sender} has sent you a message through {$site}:\n\n"
        . $body_text . "\n\n"
        . "Please reply from your inbox, so {$sender_first} gets your answer by email and it is kept with their message:\n"
        . home_url('/inbox/') . "\n\n"
        . "Replying to this email reaches The Green Broom team, not {$sender_first}.\n\n"
        . "The Green Broom team\n";

    if (function_exists('gb_send_branded_email')) {
        return gb_send_branded_email($cleaner->user_email, $subject, 'enquiry_cleaner', [
            'first_name'   => $hello,
            'sender_name'  => $sender,
            'sender_first' => $sender_first,
            'message'      => $body_text,
            'inbox_url'    => home_url('/inbox/'),
        ], $body);
    }

    return wp_mail($cleaner->user_email, $subject, $body);
}

/**
 * A short copy of the enquiry for the member who sent it.
 */
function gb_send_enquiry_copy_to_sender($msg_id, $cleaner_id) {
    $to = sanitize_email((string) get_post_meta($msg_id, '_gb_sender_email', true));
    if (!is_email($to)) {
        return false;
    }

    $sender    = (string) get_post_meta($msg_id, '_gb_sender_name', true);
    $hello     = function_exists('gb_brevo_first_name') ? gb_brevo_first_name($sender) : $sender;
    $cleaner   = gb_cleaner_first_name($cleaner_id);
    $body_text = (string) get_post_field('post_content', $msg_id);
    $profile   = get_permalink($cleaner_id);

    $subject = sprintf('Your message to %s', $cleaner);
    $body    = "Hello {$hello},\n\n"
        . "We have passed your message on to {$cleaner}. When they reply, it will come to this email address.\n\n"
        . "Your message:\n"
        . $body_text . "\n\n"
        . "To add anything, send another message from {$cleaner}'s profile:\n"
        . $profile . "\n\n"
        . "Replying to this email reaches The Green Broom team, not {$cleaner}.\n\n"
        . "The Green Broom team\n";

    if (function_exists('gb_send_branded_email')) {
        return gb_send_branded_email($to, $subject, 'enquiry_copy', [
            'first_name'   => $hello,
            'cleaner_name' => $cleaner,
            'message'      => $body_text,
            'profile_url'  => $profile,
        ], $body);
    }

    return wp_mail($to, $subject, $body);
}
