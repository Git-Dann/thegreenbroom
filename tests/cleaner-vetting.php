<?php
// Cleaner vetting rules: phone numbers, DBS age, references, About me, rate,
// what blocks going live, and the waiting list.
define('ABSPATH', __DIR__); define('DAY_IN_SECONDS', 86400); define('YEAR_IN_SECONDS', 31536000); define('HOUR_IN_SECONDS', 3600);
$GLOBALS['meta'] = []; $GLOBALS['opt'] = []; $GLOBALS['mail'] = []; $GLOBALS['content'] = [];
function get_option($k, $d = false) { return $k === 'page_on_front' ? 1 : ($GLOBALS['opt'][$k] ?? $d); }
function update_option($k, $v) { $GLOBALS['opt'][$k] = $v; }
function get_post_meta($id, $k, $s = true) { return $GLOBALS['meta'][$id][$k] ?? ''; }
function update_post_meta($id, $k, $v) { $GLOBALS['meta'][$id][$k] = $v; }
function delete_post_meta($id, $k) { unset($GLOBALS['meta'][$id][$k]); }
function get_post_field($f, $id) { return $f === 'post_author' ? 5 : ($GLOBALS['content'][$id] ?? ''); }
function get_user_by($f, $v) { return (object) ['ID' => 5, 'user_email' => 'cleaner@example.com', 'first_name' => 'Pat', 'display_name' => 'Pat Smith', 'user_registered' => '2026-11-01 10:00:00']; }
function current_time($t) { return $t === 'timestamp' ? strtotime('2026-12-02 12:00:00') : '2026-12-02 12:00:00'; }
function sanitize_email($e) { return trim($e); } function is_email($e) { return (bool) filter_var($e, FILTER_VALIDATE_EMAIL); }
function sanitize_text_field($v) { return trim((string) $v); } function wp_strip_all_tags($v) { return strip_tags((string) $v); }
function add_action() {} function get_the_title($id) { return 'Pat Smith'; } function home_url($p = '') { return 'https://x.test' . $p; }
function add_query_arg($a, $b = null, $c = null) { return is_array($a) ? $b . '?' . http_build_query($a) : $c . '?' . $a . '=' . $b; }
function gb_send_brevo_template_email($to, $s, $b) { $GLOBALS['mail'][] = [$to, $s]; return true; }
function gb_get_support_email() { return 'team@example.com'; }
function gb_cleaner_verification_missing($id) { return []; }
function gb_get_cleaner_schedule($id) { return ['saved' => !empty($GLOBALS['meta'][$id]['_gb_cleaner_schedule'])]; }
require __DIR__ . '/../remote-sync/thegreenbroom/inc/cleaner-vetting.php';
function check($ok, $m) { if (!$ok) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

// Phones
foreach (['07123 456789', '+44 7123 456789', '0151 123 4567', '(0151) 1234567', '020 7946 0958'] as $p) { check(gb_valid_uk_phone($p), "valid phone $p"); }
foreach (['12345', '07123', 'call me', '08001234567x', '+1 555 123 4567'] as $p) { check(!gb_valid_uk_phone($p), "invalid phone $p"); }

// DBS age (today is 2 Dec 2026, limit 12 months)
check(gb_dbs_date_problem('2026-06-01') === '', 'recent DBS ok');
check(strpos(gb_dbs_date_problem('2025-11-01'), 'last 12 months') !== false, 'old DBS refused');
check(gb_dbs_date_problem('2027-01-01') !== '', 'future DBS refused');
check(gb_dbs_date_problem('') !== '' && gb_dbs_date_problem('01/06/2026') !== '', 'missing/bad DBS date');
$GLOBALS['meta'][1]['_gb_dbs_max_age_months'] = '36';
check(gb_dbs_date_problem('2025-01-01') === '', 'setting changes the limit');
unset($GLOBALS['meta'][1]['_gb_dbs_max_age_months']);

// References
$m = &$GLOBALS['meta'][9];
$m = ['_gb_ref1_name' => 'Ann Lee', '_gb_ref1_email' => 'ann@example.com', '_gb_ref1_phone' => '07111 111111',
      '_gb_ref2_name' => 'Bob Ray', '_gb_ref2_email' => 'bob@example.com', '_gb_ref2_phone' => '07222 222222'];
check(gb_reference_problems(9) === [], 'two good references');
$m['_gb_ref2_email'] = 'ANN@example.com';
check(count(gb_reference_problems(9)) === 1, 'same email twice');
$m['_gb_ref2_email'] = 'cleaner@example.com';
check(strpos(implode(' ', gb_reference_problems(9)), 'your own email') !== false, 'own email as referee');
$m['_gb_ref2_email'] = 'bob@example.com'; $m['_gb_ref2_phone'] = '123';
check(strpos(implode(' ', gb_reference_problems(9)), 'UK phone') !== false, 'referee phone checked');
unset($m);

// About me
check(gb_bio_contact_problem('Friendly, reliable cleaner with 10 years experience & fully insured.') === '', 'normal bio');
check(gb_bio_contact_problem('Call me on 07123 456 789') === 'a phone number', 'phone in bio');
check(gb_bio_contact_problem('email pat (at) gmail.com') === 'an email address', 'email in bio');
check(gb_bio_contact_problem('see www.patcleans.co.uk') === 'a website link', 'link in bio');
check(gb_bio_contact_problem('message me on WhatsApp') !== '', 'messaging app in bio');
check(gb_bio_contact_problem('I have cleaned 300 homes since 2015') === '', 'numbers that are not phones');

// Rate
check(gb_rate_problem('16') === '' && gb_rate_problem('13') === '' && gb_rate_problem('35') === '', 'rates in range');
check(gb_rate_problem('9') !== '' && gb_rate_problem('100') !== '' && gb_rate_problem('') !== '' && gb_rate_problem('abc') !== '', 'rates out of range');

// Going live
$GLOBALS['meta'][20] = [];
$b = gb_cleaner_approval_blockers(20);
check(in_array('Identity check ticked', $b, true) && in_array('DBS certificate number recorded', $b, true) && in_array('Profile: About me', $b, true), 'blockers listed');
$GLOBALS['meta'][20] = ['_gb_check_id' => '1', '_gb_check_dbs' => '1', '_gb_check_refs' => '1', '_gb_dbs_cert_number' => '001234567890', '_gb_dbs_issue_date' => '2026-05-01',
    'gb_services' => ['Deep clean'], 'hourly_rate' => '16', '_gb_cleaner_schedule' => ['x']];
$GLOBALS['content'][20] = 'About me text';
check(gb_cleaner_approval_blockers(20) === [], 'nothing blocks a complete cleaner: ' . implode(' | ', gb_cleaner_approval_blockers(20)));
check(gb_cleaner_approval_blockers(20, ['bio' => '']) === ['Profile: About me'], 'posted values count');
$GLOBALS['meta'][20]['_gb_check_refs'] = '0';
check(gb_cleaner_approval_blockers(20) === ['References check ticked (both referees contacted)'], 'unticked check blocks');

// Waiting list
gb_waitlist_add('Jo Bloggs', 'jo@example.com', 'St Helens');
gb_waitlist_add('Jo Bloggs', 'jo@example.com', 'St Helens');
check(count(gb_waitlist_get()) === 1, 'no duplicates');
gb_waitlist_on_areas_saved(['Warrington']);
check(gb_waitlist_get()[0]['invited'] === '', 'other area does not invite');
$before = count($GLOBALS['mail']);
gb_waitlist_on_areas_saved(['st helens']);
check(gb_waitlist_get()[0]['invited'] !== '' && count($GLOBALS['mail']) === $before + 1, 'matching area invites once');
gb_waitlist_on_areas_saved(['St Helens']);
check(count($GLOBALS['mail']) === $before + 1, 'not invited twice');

// A changed referee withdraws the old form and reply, and unticks references.
$GLOBALS['meta'][30] = ['_gb_ref1_token' => 'abc', '_gb_ref1_requested' => 'x', '_gb_ref1_response' => ['trust' => 'yes'], '_gb_check_refs' => '1'];
gb_reference_details_changed(30, '1');
check(!isset($GLOBALS['meta'][30]['_gb_ref1_token']) && !isset($GLOBALS['meta'][30]['_gb_ref1_response']) && $GLOBALS['meta'][30]['_gb_check_refs'] === '0', 'reference change resets');

// Services and a working week posted from Manager OS count; an all-off week does not.
check(in_array('Profile: At least one service', gb_cleaner_approval_blockers(20, ['services' => []]), true), 'no services blocks');
$GLOBALS['meta'][20]['_gb_check_refs'] = '1';
check(gb_cleaner_approval_blockers(20, ['services' => ['Deep clean']]) === [], 'posted services count');

// Token lookups never accept arrays.
check(gb_reference_from_token(['x']) === null, 'array token refused');

echo "Cleaner vetting checks passed.\n";
