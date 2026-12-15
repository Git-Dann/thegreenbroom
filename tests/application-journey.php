<?php
/*
 * The application journey Nick asked for: four steps, "DBS on its way",
 * stuck applicants in Needs you, the referral DBS refund, and display names.
 */
define('ABSPATH', __DIR__); define('DAY_IN_SECONDS', 86400);
$meta = []; $posts = []; $missing = []; $docs = []; $bookings = []; $now = strtotime('2026-12-15 12:00:00'); $verified = true; $logged = [];
function get_post_meta($id, $key, $single = true) { global $meta; return $meta[$id][$key] ?? ''; }
function update_post_meta($id, $key, $v) { global $meta; $meta[$id][$key] = $v; return true; }
function delete_post_meta($id, $key) { global $meta; unset($meta[$id][$key]); return true; }
function get_post_status($id) { global $posts; return $posts[$id]['status'] ?? false; }
function get_post_type($id) { global $posts; return isset($posts[$id]) ? ($posts[$id]['type'] ?? 'gb_cleaner') : false; }
function get_post_field($f, $id, $ctx = '') { global $posts; $map = ['post_title' => 'title', 'post_name' => 'slug', 'post_author' => 'author', 'post_modified' => 'modified', 'post_date' => 'modified']; return $posts[$id][$map[$f] ?? $f] ?? ''; }
function get_the_title($id) { return get_post_field('post_title', $id); }
function wp_update_post($a) { global $posts; if (isset($a['post_name'])) $posts[$a['ID']]['slug'] = $a['post_name']; return $a['ID']; }
function get_posts($args) {
    global $posts, $bookings;
    if ($args['post_type'] === 'gb_booking') return array_keys($bookings);
    $want = (array) $args['post_status']; $out = [];
    foreach ($posts as $id => $p) {
        if (($p['type'] ?? 'gb_cleaner') !== $args['post_type'] || !in_array($p['status'], $want, true)) continue;
        $mq = $args['meta_query'] ?? [];
        if (($mq['relation'] ?? '') === 'OR') { unset($mq['relation']); $any = false; foreach ($mq as $q) { $any = $any || get_post_meta($id, $q['key']) !== ''; } if (!$any) continue; $mq = []; }
        foreach ($mq as $q) { if ((string) get_post_meta($id, $q['key']) !== (string) $q['value']) continue 2; }
        $out[] = $id;
    }
    return $out;
}
function get_userdata($id) { return (object) ['ID' => $id, 'user_email' => "u$id@example.test", 'user_registered' => '2026-12-01 09:00:00']; }
function get_user_meta($id, $k, $s = true) { return ''; }
function current_time($f) { global $now; return $f === 'timestamp' ? $now : date('Y-m-d H:i:s', $now); }
function apply_filters($h, $v) { return $v; }
function add_action(...$a) {} function add_filter(...$a) {}
function home_url($p = '') { return 'https://example.test' . $p; }
function add_query_arg($a, $b = null, $c = null) { if (is_array($a)) { $url = $b; $args = $a; } else { $url = $c; $args = [$a => $b]; } return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($args); }
function sanitize_text_field($v) { return trim(strip_tags($v)); }
function sanitize_title($v) { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($v)), '-'); }
function esc_html($v) { return htmlspecialchars($v); } function esc_attr($v) { return htmlspecialchars($v); }
function has_post_thumbnail($id) { return false; }
function date_i18n($f, $t) { return date($f, $t); }
function get_current_user_id() { return 1; }
function gb_cleaner_verification_missing($id, $ctx) { global $missing; return $missing[$id] ?? []; }
function gb_cleaner_is_fully_verified($id) { global $verified; return $verified; }
function gb_vetting_log($id, $what) { global $logged; $logged[] = $what; }
function gb_cleaner_last_activity($id) { global $posts; return strtotime($posts[$id]['modified']); }
class GB_Uploads { static function get_cleaner_verification_document($id, $f) { global $docs; return $docs[$id][$f] ?? null; } }
require __DIR__ . '/../remote-sync/thegreenbroom/inc/application-steps.php';
require __DIR__ . '/../remote-sync/thegreenbroom/inc/referrals.php';
require __DIR__ . '/../remote-sync/thegreenbroom/inc/cleaner-display-name.php';
function expect($ok, $message) { gb_applicant_tracker_flush(); if (!$ok) { throw new Exception('FAIL ' . $message); } echo "PASS $message\n"; }

/* ---------------- Steps ---------------- */
expect(gb_application_gap_step('Phone number') === 'about', 'Phone belongs to step 1');
expect(gb_application_gap_step('Confirmation that you are 18 or over') === 'about', '18 or over belongs to step 1');
expect(gb_application_gap_step('Government ID') === 'documents' && gb_application_gap_step('DBS Certificate') === 'documents', 'ID and DBS belong to step 2');
expect(gb_application_gap_step('A DBS certificate issued in the last 12 months') === 'documents', 'The DBS date belongs to step 2');
expect(gb_application_gap_step('Reference 2') === 'references' && gb_application_gap_step('Two different referees') === 'references', 'Referees belong to step 3');
expect(gb_application_gap_step('Signed Terms of Association') === 'terms', 'Signature belongs to step 4');
expect(gb_application_step_url('references') === 'https://example.test/verify-profile/?step=references', 'Each step has its own address');
expect(gb_application_step_url('nonsense') === 'https://example.test/verify-profile/', 'An unknown step opens the form itself');

$posts[10] = ['status' => 'draft', 'title' => 'Zoe Wood', 'author' => 5, 'modified' => '2026-12-14 10:00:00'];
$missing[10] = ['Government ID', 'DBS Certificate', 'Reference 1', 'Signed Terms of Association'];
$s = gb_application_steps(10);
expect($s['about']['done'] && !$s['documents']['done'], 'Step 1 done, step 2 not');
expect(gb_application_next_step(10) === 'documents' && gb_application_steps_done(10) === 1, 'Next step and count follow the gaps');

// DBS on its way: step 2 is complete for sending, shown as waiting.
$meta[10]['_gb_dbs_pending'] = '2026-12-01 10:00:00';
$missing[10] = ['Reference 1', 'Signed Terms of Association'];
$s = gb_application_steps(10);
expect(gb_dbs_on_its_way(10) && $s['documents']['state'] === 'waiting', 'A DBS on its way shows step 2 as waiting');
$docs[10]['doc_dbs'] = ['file' => 'x'];
expect(!gb_dbs_on_its_way(10), 'An uploaded certificate always wins over "on its way"');
unset($docs[10]);

/* ---------------- Stuck applicants ---------------- */
$p = gb_applicant_progress(10);
expect($p['stage'] === 'references' && $p['stage_label'] === 'Step 3: References', 'Tracker says where they stopped');
expect(!$p['stuck'], 'Active yesterday is not stuck');
$posts[10]['modified'] = '2026-12-10 10:00:00';
$meta[10]['_gb_cleaner_phone'] = '07444 555666';
$p = gb_applicant_progress(10);
expect($p['stuck'] && $p['idle_days'] === 5, 'Five quiet days is stuck');
$items = gb_applicant_stuck_todo_items();
expect(count($items) === 1 && $items[0]['group'] === 'stuck' && strpos($items[0]['what'], 'Stopped at Step 3: References, 5 days ago. 07444 555666') === 0, 'Needs you shows where they stopped and their number');
expect(($items[0]['volatile'] ?? []) === ['what'], 'The day count is left out of the task key, so a dismissal holds the next day');
$rev = $items[0]['revision'];
$posts[10]['modified'] = '2026-12-11 10:00:00';
expect(gb_applicant_stuck_todo_items()[0]['revision'] !== $rev, 'New activity changes the item, so a dismissed one can come back');
$posts[10]['status'] = 'pending';
expect(gb_applicant_stuck_todo_items() === [], 'Sent applications are never stuck');
$posts[10]['status'] = 'draft';
$posts[11] = ['status' => 'draft', 'title' => 'Old Applicant', 'author' => 0, 'modified' => '2026-08-01 10:00:00'];
$f = gb_applicant_funnel(gb_applicant_tracker_rows());
expect($f['references'] >= 1, 'The funnel counts applicants by step');

/* ---------------- Referral and the DBS refund ---------------- */
$posts[20] = ['status' => 'publish', 'title' => 'Cara Jones', 'author' => 6, 'modified' => '2026-12-01 10:00:00'];
$code = gb_referral_code_for_cleaner(20);
expect(preg_match('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{6}$/', $code) === 1, 'Codes are six easy-to-read characters');
expect(gb_referral_code_for_cleaner(20) === $code, 'A cleaner keeps the same code');
expect(gb_referral_cleaner_by_code(strtolower($code)) === 20, 'Codes are found whatever the case');
expect(strpos(gb_referral_link(20), 'ref=' . $code) !== false && strpos(gb_referral_link(20), 'type=cleaner') !== false, 'The share link opens cleaner sign-up with the code');
gb_referral_capture_on_register(10, $code, 'Somebody else');
expect((int) get_post_meta(10, '_gb_referred_by_cleaner') === 20 && gb_referral_source_label(10) === 'Cara Jones', 'A link records who recommended them');
gb_referral_set_text(10, 'Typed name');
expect(get_post_meta(10, '_gb_referred_by_text') === '', 'A typed name cannot replace a link referral');
gb_referral_capture_on_register(20, $code, '');
expect(get_post_meta(20, '_gb_referred_by_cleaner') === '', 'Nobody can recommend themselves');
$posts[12] = ['status' => 'draft', 'title' => 'Ivy Typed', 'author' => 0, 'modified' => '2026-12-14 10:00:00'];
gb_referral_set_text(12, '  Cara from Crosby  ');
expect(gb_cleaner_is_referred(12) && gb_referral_source_label(12) === 'Cara from Crosby', 'A typed name counts as a recommendation');
expect(gb_referrals_made_by(20) === [10] && gb_referrals_made_by(20, true) === [], 'Signed up from a link, and live from a link, are counted apart');
expect(gb_referral_is_typed(12) && !gb_referral_is_typed(10), 'A typed name is marked for the team to check');

expect(gb_dbs_refund_state(11) === '', 'No recommendation, no refund');
expect(gb_dbs_refund_state(10) === 'waiting', 'Recommended but not live: waiting');
expect(!gb_mark_dbs_refunded(10), 'Cannot be marked refunded before it is due');
$posts[10]['status'] = 'publish';
expect(gb_dbs_refund_state(10) === 'waiting', 'Live but no work yet: still waiting');
$bookings[90] = true; $meta[90] = ['_gb_booking_cleaner_id' => 10, '_gb_booking_status' => 'confirmed', '_gb_payment_status' => 'paid', '_gb_booking_date' => '2026-12-20', '_gb_booking_time' => '10:00'];
expect(gb_dbs_refund_state(10) === 'waiting', 'A booked job still to come does not count');
$meta[90]['_gb_booking_date'] = '2026-12-12';
$meta[91] = ['_gb_booking_cleaner_id' => 10, '_gb_booking_status' => 'cancelled', '_gb_payment_status' => 'paid', '_gb_booking_date' => '2026-12-01']; $bookings[91] = true;
expect(gb_cleaner_first_paid_job(10) === strtotime('2026-12-12 10:00'), 'A cancelled job is ignored');
$verified = false;
expect(gb_dbs_refund_state(10) === 'waiting', 'Not fully verified: still waiting');
$verified = true;
expect(gb_dbs_refund_state(10) === 'due', 'Verified, live and worked: refund due');
$r = gb_referral_todo_items();
expect(count($r) === 1 && $r[0]['group'] === 'refunds' && (int) $r[0]['refund'] === 10, 'A due refund shows in Needs you');
expect($r[0]['who'] === 'Cara Jones' && strpos($r[0]['what'], 'Recommended Zoe Wood') === 0, 'The refund is for the cleaner who recommended them, not the new cleaner');
expect(gb_referrer_refund_state(20) === 'due', 'The recommender sees their own refund is due');
// A second recommendation by Cara qualifies at the same time: still one refund.
$posts[13] = ['status' => 'publish', 'title' => 'Ned Second', 'author' => 0, 'modified' => '2026-12-14 10:00:00'];
$meta[13]['_gb_referred_by_cleaner'] = 20;
$bookings[92] = true; $meta[92] = ['_gb_booking_cleaner_id' => 13, '_gb_booking_status' => 'confirmed', '_gb_payment_status' => 'paid', '_gb_booking_date' => '2026-12-13', '_gb_booking_time' => '09:00'];
expect(count(gb_referral_todo_items()) === 1, 'Two qualifying recommendations by one cleaner show as one refund');
expect(gb_mark_dbs_refunded(10) && gb_dbs_refund_state(10) === 'refunded' && in_array('dbs_refunded', $logged, true), 'Marking it refunded records it');
expect(get_post_meta(20, '_gb_own_dbs_refunded') !== '' && (int) get_post_meta(20, '_gb_own_dbs_refund_for') === 10 && gb_referrer_refund_state(20) === 'refunded', 'It is recorded against the recommender');
expect(gb_dbs_refund_state(13) === 'already', 'Once per recommender: a later recommendation does not pay again');
expect(!gb_mark_dbs_refunded(10) && !gb_mark_dbs_refunded(13) && gb_referral_todo_items() === [], 'It cannot be paid twice, and leaves Needs you');

/* ---------------- Display names ---------------- */
expect(gb_public_name_from('Cara Jones') === 'Cara J.', 'First name and initial by default');
expect(gb_public_name_from('cara  de la cruz') === 'cara C.', 'The initial is from the last name, in capitals');
expect(gb_public_name_from('Cara Jones', 'full') === 'Cara Jones', 'Full name when they choose it');
expect(gb_public_name_from('Madonna') === 'Madonna', 'One name stays as it is');
expect(gb_cleaner_name_display(20) === 'initial', 'Private by default');
expect(gb_cleaner_public_name(20) === 'Cara J.' && gb_cleaner_initials(20) === 'CJ', 'Public name and avatar initials');
gb_sync_cleaner_slug(20);
expect($posts[20]['slug'] === 'cara-j-20', 'The web address has no surname');
gb_set_cleaner_name_display(20, 'full');
expect($posts[20]['slug'] === 'cara-jones' && gb_cleaner_public_name(20) === 'Cara Jones', 'Choosing full name updates the address');
gb_set_cleaner_name_display(20, 'anything');
expect(gb_cleaner_name_display(20) === 'initial', 'Unknown choices fall back to private');
expect(strpos(gb_cleaner_avatar_html(20, 'medium', 'x'), '>CJ<') !== false, 'No photo shows an initials avatar');
$GLOBALS['gb_public_names'] = false;
expect(gb_filter_cleaner_public_title('Cara Jones', 20) === 'Cara Jones', 'Manager OS and private pages keep the full name');
$GLOBALS['gb_public_names'] = true;
expect(gb_filter_cleaner_public_title('Cara Jones', 20) === 'Cara J.', 'Public pages show the display name');
expect(gb_filter_cleaner_public_title('A blog post', 999) === 'A blog post', 'Other titles are untouched');
echo "Application journey checks passed.\n";
