<?php
// The Schedule page is the one place availability is set; saving it must
// produce the morning/afternoon/evening grid the public profile shows.
define('ABSPATH', __DIR__);
$GLOBALS['meta'] = [];
function get_post_meta($id, $k, $s = true) { return $GLOBALS['meta'][$id][$k] ?? ''; }
function update_post_meta($id, $k, $v) { $GLOBALS['meta'][$id][$k] = $v; }
function delete_post_meta($id, $k) { unset($GLOBALS['meta'][$id][$k]); }
function sanitize_text_field($v) { return trim((string) $v); }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string) $v)); }
function wp_unslash($v) { return $v; }
require __DIR__ . '/../remote-sync/thegreenbroom/inc/cleaner-availability.php';
function check($ok, $m) { if (!$ok) { fwrite(STDERR, "FAIL: $m\n"); exit(1); } }

// Nothing saved, no grid: weekdays 9 to 5 as a starting point, not shown publicly.
$s = gb_get_cleaner_schedule(7);
check(!$s['saved'] && $s['days']['monday']['enabled'] && !$s['days']['sunday']['enabled'], 'Default schedule');
check(gb_schedule_summary(7) === '', 'Unsaved schedule must not show on the profile');

// Save Mon-Fri 9-5 and Saturday morning.
$post = [];
foreach (['monday','tuesday','wednesday','thursday','friday'] as $d) { $post[$d] = ['enabled' => '1', 'start' => '09:00', 'end' => '17:00']; }
$post['saturday'] = ['enabled' => '1', 'start' => '10:00', 'end' => '12:00'];
$post['sunday'] = ['start' => '09:00', 'end' => '17:00'];
gb_save_cleaner_schedule(7, $post);
$slots = gb_get_availability_slots(7);
check(in_array('mon_morning', $slots, true) && in_array('fri_afternoon', $slots, true), 'Weekday slots');
check(!in_array('mon_evening', $slots, true), '9 to 5 is not an evening');
check(in_array('sat_morning', $slots, true) && !in_array('sat_afternoon', $slots, true), 'Saturday morning only');
check(!array_filter($slots, function ($s) { return strpos($s, 'sun_') === 0; }), 'Sunday off');
check(gb_schedule_summary(7) === 'Mon to Fri 9am to 5pm, Sat 10am to 12pm', 'Summary: ' . gb_schedule_summary(7));

// Switching every day off clears the public grid.
gb_save_cleaner_schedule(7, []);
check(gb_get_availability_slots(7) === [], 'All days off clears the grid');

// Bad times are corrected, not stored.
$d = gb_sanitize_schedule(['monday' => ['enabled' => 1, 'start' => '25:00', 'end' => 'x']]);
check($d['monday']['start'] === '09:00' && $d['monday']['end'] === '17:00', 'Invalid times fall back');
$d = gb_sanitize_schedule(['monday' => ['enabled' => 1, 'start' => '14:00', 'end' => '10:00']]);
check(strcmp($d['monday']['end'], $d['monday']['start']) > 0, 'Finish before start is corrected');

// An old grid with no schedule is turned into hours to edit.
$GLOBALS['meta'][9]['_gb_availability_slots'] = ['tue_afternoon', 'tue_evening'];
$s = gb_get_cleaner_schedule(9);
check($s['days']['tuesday'] === ['enabled' => 1, 'start' => '12:00', 'end' => '21:00'] && !$s['days']['monday']['enabled'], 'Schedule from old grid');

echo "Schedule and profile availability checks passed.\n";
