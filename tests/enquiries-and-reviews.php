<?php
// Enquiries reach the cleaner (and a copy the member), the cleaner's reply
// reads as the cleaner's, and only customers with a booking can review.
define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS', 3600); define('DAY_IN_SECONDS', 86400); define('WEEK_IN_SECONDS', 604800);

class GBStop extends Exception { public $data; function __construct($d) { parent::__construct('stop'); $this->data = $d; } }
class GBUser {
    public $ID = 0; public $user_email = ''; public $display_name = ''; public $user_login = ''; public $first_name = ''; public $last_name = ''; public $roles = [];
    function __construct($a = []) { foreach ($a as $k => $v) $this->$k = $v; }
    function exists() { return $this->ID > 0; }
}

$GLOBALS['posts'] = []; $GLOBALS['meta'] = []; $GLOBALS['users'] = []; $GLOBALS['me'] = 0;
$GLOBALS['mail'] = []; $GLOBALS['comments'] = []; $GLOBALS['cmeta'] = []; $GLOBALS['hooks'] = []; $GLOBALS['unverified'] = [];

function add_action($h, $cb, $p = 10, $n = 1) { $GLOBALS['hooks'][$h][] = $cb; }
function add_filter($h, $cb, $p = 10, $n = 1) {}
function get_post_meta($id, $k, $s = true) { return $GLOBALS['meta'][$id][$k] ?? ''; }
function update_post_meta($id, $k, $v) { $GLOBALS['meta'][$id][$k] = $v; }
function get_post_type($id) { return $GLOBALS['posts'][$id]['type'] ?? false; }
function get_post_status($id) { return $GLOBALS['posts'][$id]['status'] ?? false; }
function get_post_field($f, $id) { $map = ['post_title' => 'title', 'post_content' => 'content', 'post_author' => 'author']; return $GLOBALS['posts'][$id][$map[$f]] ?? ''; }
function get_permalink($id) { return 'https://example.test/cleaner/' . $id . '/'; }
function home_url($p = '') { return 'https://example.test' . $p; }
function get_bloginfo($k) { return 'The Green Broom'; }
function wp_specialchars_decode($s, $q = 0) { return $s; }
function get_option($k) { return 0; }
function current_time($t) { return '2026-12-02 10:00:00'; }
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_textarea_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_email($v) { return trim((string) $v); }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)); }
function is_email($e) { return (bool) filter_var($e, FILTER_VALIDATE_EMAIL); }
function wp_unslash($v) { return $v; }
function absint($v) { return abs((int) $v); }
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url($s) { return htmlspecialchars((string) $s, ENT_QUOTES); }
function esc_url_raw($s) { return (string) $s; }
function add_query_arg($k, $v = null, $u = null) { if (is_array($k)) { $u = $v; $q = http_build_query($k); } else { $q = $k . '=' . $v; } return $u . (strpos((string) $u, '?') === false ? '?' : '&') . $q; }
function wp_strip_all_tags($s) { return strip_tags((string) $s); }
function wp_mail($to, $s, $b, $h = []) { $GLOBALS['mail'][] = ['to' => $to, 'subject' => $s, 'body' => $b, 'headers' => $h]; return true; }
function get_userdata($id) { return isset($GLOBALS['users'][$id]) ? new GBUser($GLOBALS['users'][$id]) : false; }
function get_current_user_id() { return $GLOBALS['me']; }
function wp_get_current_user() { return get_userdata($GLOBALS['me']) ?: new GBUser(); }
function is_user_logged_in() { return $GLOBALS['me'] > 0; }
function current_user_can($c) { return false; }
function gb_get_cleaner_author_id($cid) { return (int) ($GLOBALS['posts'][$cid]['author'] ?? 0); }
function gb_user_requires_email_verification($u) { return in_array($u->ID, $GLOBALS['unverified'], true); }
function gb_first_name_only($n) { $p = explode(' ', trim($n)); return $p[0]; }
function gb_tidy_person_name($n) { return $n; }
function gb_brevo_first_name($n, $f = 'there') { $n = trim($n); return $n === '' ? $f : explode(' ', $n)[0]; }
function gb_get_support_email() { return 'team@example.test'; }
// get_posts: bookings for a cleaner, by author or by customer email; or a cleaner owned by an author.
function get_posts($a) {
    $out = [];
    foreach ($GLOBALS['posts'] as $id => $p) {
        if ($p['type'] !== $a['post_type']) continue;
        if (isset($a['post_status']) && !in_array($p['status'], (array) $a['post_status'], true)) continue;
        if (isset($a['author']) && (int) $p['author'] !== (int) $a['author']) continue;
        if (isset($a['include']) && !in_array($id, $a['include'], true)) continue;
        foreach ($a['meta_query'] ?? [] as $mq) {
            if (strtolower((string) get_post_meta($id, $mq['key'])) !== strtolower((string) $mq['value'])) continue 2;
        }
        $out[] = $id;
    }
    return $out;
}
function check($ok, $m) { if (!$ok) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

// Anti-spam and plumbing the handlers call.
function check_ajax_referer($a, $f) { return true; }
function wp_verify_nonce($n, $a) { return $n === 'ok'; }
function wp_validate_redirect($u, $f = '') { return $u; }
function gb_rate_limit_check() { return ['blocked' => false]; }
function gb_record_rate_limit_hit() {}
function gb_message_is_duplicate() { return false; }
function gb_message_looks_like_spam() { return false; }
function gb_message_spam_score() { return 0; }
function gb_form_timing_too_fast() { return false; } function gb_form_timing_token() { return "t"; } function wp_nonce_field($a, $n, $r = true) { echo "<input type=hidden name=$n value=ok>"; }
function gb_get_request_ip() { return '1.2.3.4'; }
function get_transient($k) { return false; } function set_transient($k, $v, $t) {}
function wp_send_json_success($d) { throw new GBStop(['ok' => true] + $d); }
function wp_send_json_error($d) { throw new GBStop(['ok' => false] + $d); }
function wp_safe_redirect($u) { throw new GBStop(['url' => $u]); }
function wp_die($m) { throw new GBStop(['die' => $m]); }
function wp_insert_post($a) { $id = 1000 + count($GLOBALS['posts']); $GLOBALS['posts'][$id] = ['type' => $a['post_type'], 'status' => $a['post_status'], 'title' => $a['post_title'], 'content' => $a['post_content'], 'author' => 0]; return $id; }
function get_comments($a) { return !empty($a['count']) ? 0 : []; }
function wp_insert_comment($c) { $id = count($GLOBALS['comments']) + 1; $GLOBALS['comments'][$id] = $c; $GLOBALS['cmeta'][$id] = $c['comment_meta']; return $id; }
function get_comment($id) { return null; }
function gb_get_brevo_template_id($k) { return 5; }
function gb_get_email_recipient_url($e) { return 'https://example.test/contact-support'; }
function gb_send_brevo_template_email($to, $s, $b, $h, $t, $p) { $GLOBALS['mail'][] = ['to' => $to, 'subject' => $s, 'body' => $b, 'headers' => $h, 'template' => $t]; return true; }
function gb_notify_support_message($id, $ctx) { $GLOBALS['mail'][] = ['to' => gb_get_support_email(), 'subject' => 'support: ' . $ctx, 'body' => '']; }

$theme = __DIR__ . '/../remote-sync/thegreenbroom';
require $theme . '/inc/messaging.php';
require $theme . '/inc/helpdesk.php';
require $theme . '/inc/reviews.php';

// --- Data: Cara (cleaner, user 5, profile 50), Nora (customer, 6), Mike (customer, 7), Ian (unverified, 8).
$GLOBALS['users'] = [
    5 => ['ID' => 5, 'user_email' => 'cara.private@example.test', 'display_name' => 'Cara Jones', 'first_name' => 'Cara', 'roles' => ['gb_cleaner']],
    6 => ['ID' => 6, 'user_email' => 'nora@example.test', 'display_name' => 'Nora Field', 'first_name' => 'Nora', 'last_name' => 'Field', 'roles' => ['gb_customer']],
    7 => ['ID' => 7, 'user_email' => 'mike@example.test', 'display_name' => 'Mike Hall', 'first_name' => 'Mike', 'last_name' => 'Hall', 'roles' => ['gb_customer']],
    8 => ['ID' => 8, 'user_email' => 'paid@example.test', 'display_name' => 'Ian Imposter', 'roles' => ['gb_customer']],
];
$GLOBALS['unverified'] = [8];
$GLOBALS['posts'][50] = ['type' => 'gb_cleaner', 'status' => 'publish', 'title' => 'Cara Jones', 'content' => '', 'author' => 5];
$GLOBALS['posts'][51] = ['type' => 'gb_cleaner', 'status' => 'publish', 'title' => 'Bob Other', 'content' => '', 'author' => 9];
$booking = function ($id, $author, $cleaner, $status, $date, $email = '', $post_status = 'publish') {
    $GLOBALS['posts'][$id] = ['type' => 'gb_booking', 'status' => $post_status, 'title' => 'b', 'content' => '', 'author' => $author];
    $GLOBALS['meta'][$id] = ['_gb_booking_cleaner_id' => $cleaner, '_gb_booking_status' => $status, '_gb_booking_date' => $date, '_gb_booking_time' => '09:00', '_gb_customer_email' => $email];
};
$past = date('Y-m-d', time() - 5 * 86400); $future = date('Y-m-d', time() + 5 * 86400);
$booking(60, 6, 50, 'confirmed', $past, 'nora@example.test');         // Nora: real past clean with Cara
$booking(61, 7, 50, 'cancelled', $past, 'mike@example.test');         // Mike: cancelled
$booking(62, 7, 50, 'confirmed', $past, 'mike@example.test', 'trash'); // Mike: deleted
$booking(63, 7, 51, 'confirmed', $past, 'mike@example.test');         // Mike: a clean with somebody else
$booking(64, 7, 50, 'pending_payment', $past, 'mike@example.test');   // Mike: never paid
$booking(65, 0, 50, 'confirmed', $past, 'paid@example.test');         // Entered by a manager under an email

// --- Which bookings count.
$now = time();
check(gb_booking_review_state(['post_status' => 'publish', 'status' => 'confirmed', 'date' => $past, 'time' => '09:00'], $now) === 'done', 'Past confirmed booking counts');
check(gb_booking_review_state(['post_status' => 'publish', 'status' => 'confirmed', 'date' => $future, 'time' => '09:00'], $now) === 'upcoming', 'Future booking is upcoming');
check(gb_booking_review_state(['post_status' => 'publish', 'status' => 'cancelled', 'date' => $past], $now) === '', 'Cancelled never counts');
check(gb_booking_review_state(['post_status' => 'pending', 'status' => 'pending_payment', 'date' => $past], $now) === '', 'Unpaid never counts');
check(gb_booking_review_state(['post_status' => 'trash', 'status' => 'confirmed', 'date' => $past], $now) === '', 'Deleted never counts');
check(gb_booking_review_state(['post_status' => 'publish', 'status' => 'confirmed', 'date' => ''], $now) === '', 'No date, no review');

// --- Who may review Cara.
check(gb_review_eligibility(0, 50)['state'] === 'login', 'Guest must log in');
check(gb_review_eligibility(5, 50)['state'] === 'own', 'Cara cannot review herself');
$e = gb_review_eligibility(6, 50);
check($e['state'] === 'ok' && $e['booking_id'] === 60, 'Nora has booked Cara');
check(gb_review_eligibility(7, 50)['state'] === 'none', 'Cancelled, deleted, unpaid or other-cleaner bookings do not count');
check(gb_review_eligibility(8, 50)['state'] === 'none', 'Unconfirmed account cannot claim a booking by email');
$GLOBALS['unverified'] = [];
check(gb_review_eligibility(8, 50)['state'] === 'ok', 'Confirmed email matches a booking entered for them');
$GLOBALS['unverified'] = [8];
$booking(66, 7, 50, 'confirmed', $future, 'mike@example.test');
check(gb_review_eligibility(7, 50)['state'] === 'upcoming', 'Booked but not yet cleaned');

// --- The profile shows the form only to those who can use it.
$_GET = [];
$render = function ($uid) { $GLOBALS['me'] = $uid; ob_start(); gb_render_review_form(50); return ob_get_clean(); };
$h = $render(0);
check(strpos($h, '<form') === false && strpos($h, 'Only customers who have booked Cara can leave a review.') !== false && strpos($h, 'Log in') !== false, 'Guest sees the line and a log in link');
$h = $render(7);
check(strpos($h, '<form') === false && strpos($h, 'You can review Cara once your clean has taken place.') !== false, 'Upcoming customer is told when');
check(trim($render(5)) === '', 'Cara sees nothing on her own profile');
$h = $render(6);
check(strpos($h, '<form') !== false && !preg_match('/<input[^>]*\bchecked/', $h) && strpos($h, 'name="gb_rating" value="5" required') !== false, 'Form has no star chosen in advance and needs one');
check(strpos($h, 'gb_review_email') === false, 'No email box to type somebody else into');
check(!preg_match('/\x{2014}/u', $h), 'No em dash in the form');

// --- Submitting a review.
$submit = function ($uid, $post) {
    $GLOBALS['me'] = $uid;
    $_POST = $post + ['gb_review_action' => 'submit_review', 'gb_review_cleaner' => 50, 'gb_review_nonce' => 'ok', 'gb_rating' => 4, 'gb_review_text' => 'Cara was brilliant, the kitchen has never looked better.'];
    try { gb_handle_review_submission(); } catch (GBStop $s) { return $s->data['url']; }
    return '';
};
check(strpos($submit(0, ['gb_review_name' => 'Fake', 'gb_review_email' => 'nora@example.test']), 'review=booking') !== false && !$GLOBALS['comments'], 'A guest typing a customer email is turned away');
check(strpos($submit(7, []), 'review=booking') !== false && !$GLOBALS['comments'], 'A member without a past booking is turned away');
check(strpos($submit(6, ['gb_rating' => '']), 'review=rating') !== false, 'No star chosen is sent back');
check(strpos($submit(6, ['gb_review_email' => 'someone@else.test']), 'review=sent') !== false, 'Nora can review');
$c = end($GLOBALS['comments']);
check($c['comment_author_email'] === 'nora@example.test' && $c['user_id'] === 6, 'Review is under Nora\'s own account');
check($c['comment_meta']['gb_verified_client'] === '1' && $c['comment_meta']['gb_review_booking_id'] === 60 && $c['comment_meta']['gb_rating'] === 4, 'Badge and booking stored with the review');

// --- A member's enquiry.
$send = function ($uid, $post) {
    $GLOBALS['me'] = $uid; $GLOBALS['mail'] = [];
    $_POST = $post + ['cleaner_id' => 50, 'message_body' => 'Hello, do you bring your own vacuum?'];
    try { gb_send_cleaner_message(); } catch (GBStop $s) { return $s->data; }
    return [];
};
$r = $send(6, ['sender_name' => 'Somebody Else', 'sender_email' => 'victim@example.test']);
check($r['ok'] && strpos($r['message'], 'Cara') !== false, 'Member told it went to Cara');
$mid = max(array_keys($GLOBALS['posts']));
check(get_post_meta($mid, '_gb_sender_email') === 'nora@example.test' && get_post_meta($mid, '_gb_sender_name') === 'Nora Field', 'Account name and email used, typed ones ignored');
$to = array_column($GLOBALS['mail'], 'to');
check($to === ['team@example.test', 'cara.private@example.test', 'nora@example.test'], 'Team, Cara and Nora each get one email: ' . implode(', ', $to));
$cara = $GLOBALS['mail'][1];
check(strpos($cara['body'], 'Nora Field') !== false && strpos($cara['body'], 'own vacuum') !== false && strpos($cara['body'], 'https://example.test/inbox/') !== false, 'Cara is told who wrote, what, and where to reply');
$copy = $GLOBALS['mail'][2];
check(strpos($copy['body'], 'own vacuum') !== false && strpos($copy['body'], 'https://example.test/cleaner/50/') !== false && strpos($copy['body'], 'cara.private') === false, 'Nora gets a copy, without Cara\'s address');

// A guest (gate off): typed details, no copy to a typed address.
$r = $send(0, ['sender_name' => 'Gina Guest', 'sender_email' => 'gina@example.test']);
check($r['ok'] && array_column($GLOBALS['mail'], 'to') === ['team@example.test', 'cara.private@example.test'], 'Guest enquiry reaches team and Cara, no copy');

// --- Cara replies from her inbox.
$reply = null;
foreach ($GLOBALS['hooks']['init'] as $cb) {
    if (!$cb instanceof Closure) continue;
    $rf = new ReflectionFunction($cb);
    $src = implode('', array_slice(file($rf->getFileName()), $rf->getStartLine() - 1, $rf->getEndLine() - $rf->getStartLine() + 1));
    if (strpos($src, "'reply_message'") !== false) { $reply = $cb; }
}
check($reply !== null, 'Found the reply handler');
$GLOBALS['me'] = 5; $GLOBALS['mail'] = [];
$_POST = ['gb_reply_action' => 'reply_message', 'gb_reply_nonce' => 'ok', 'message_id' => $mid, 'gb_reply_body' => 'Yes, I bring everything.', 'gb_reply_redirect' => 'https://example.test/inbox'];
try { $reply(); } catch (GBStop $s) { check(strpos($s->data['url'] ?? '', 'reply_sent') !== false, 'Reply sent'); }
$m = $GLOBALS['mail'][0];
check($m['to'] === 'nora@example.test' && $m['subject'] === 'Cara has replied to your message', 'Reply names Cara: ' . $m['subject']);
check(strpos($m['body'], 'Yes, I bring everything.') !== false && strpos($m['body'], 'https://example.test/cleaner/50/') !== false, 'Reply text and profile link');
check(strpos($m['body'], 'Our team has replied') === false && strpos($m['body'], 'through your Green Broom account') === false, 'No team wording');
$all = implode("\n", array_merge([$m['body']], (array) $m['headers']));
check(strpos($all, 'cara.private') === false, 'Cara\'s own address is never shown to the customer');
check(!preg_match('/\x{2014}/u', $m['body'] . $cara['body'] . $copy['body']), 'No em dashes in the new emails');

// A manager answering the same enquiry still sends the team's branded reply.
$GLOBALS['users'][4] = ['ID' => 4, 'user_email' => 'boss@example.test', 'display_name' => 'Boss', 'roles' => ['gb_manager']];
$GLOBALS['me'] = 4; $GLOBALS['mail'] = [];
try { $reply(); } catch (GBStop $s) {}
check(($GLOBALS['mail'][0]['template'] ?? 0) === 5, 'Manager reply keeps the team template');

echo "Enquiry and review checks passed.\n";
