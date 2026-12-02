<?php
// A booking must fit the cleaner's working week: the booking page used to
// accept a Sunday evening with someone who works Monday to Friday.
define('ABSPATH', __DIR__);
define('HOUR_IN_SECONDS', 3600);
$GLOBALS['meta'] = [];
function get_post_meta($id, $k, $s = true) { return $GLOBALS['meta'][$id][$k] ?? ''; }
function update_post_meta($id, $k, $v) { $GLOBALS['meta'][$id][$k] = $v; }
function delete_post_meta($id, $k) { unset($GLOBALS['meta'][$id][$k]); }
function sanitize_text_field($v) { return trim((string) $v); }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)); }
function wp_unslash($v) { return $v; }
function get_the_title($id) { return 'Cara'; }
require __DIR__ . '/../remote-sync/thegreenbroom/inc/cleaner-availability.php';
function check($ok, $m) { if (!$ok) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

// No saved schedule: nothing to check against, so nothing is refused.
check(gb_booking_schedule_problem(5, '2026-12-06', '16:00', 8) === '', 'Unsaved schedule allows any time');
check(gb_booking_schedule_for_script(5) === null, 'Unsaved schedule gives the script nothing');

$post = [];
foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday'] as $d) { $post[$d] = ['enabled' => '1', 'start' => '09:00', 'end' => '17:00']; }
gb_save_cleaner_schedule(5, $post);

// 2026-12-06 is a Sunday, 2026-12-07 a Monday.
check(strpos(gb_booking_schedule_problem(5, '2026-12-06', '10:00', 2), 'does not work on Sundays') !== false, 'Day off refused');
check(gb_booking_schedule_problem(5, '2026-12-07', '09:00', 8) === '', '9 to 5 fits exactly');
check(gb_booking_schedule_problem(5, '2026-12-07', '14:00', 3) === '', '2pm for 3 hours fits');
check(strpos(gb_booking_schedule_problem(5, '2026-12-07', '15:00', 3), 'finish by 5pm') !== false, 'Running past 5pm refused');
check(gb_booking_schedule_problem(5, '2026-12-07', '08:00', 2) !== '', 'Starting before 9am refused');
$w = gb_booking_schedule_for_script(5);
check($w['monday'] === ['09:00', '17:00'] && $w['sunday'] === null, 'Script gets the week');

echo "booking-hours: ok\n";
