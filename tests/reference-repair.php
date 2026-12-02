<?php
// The December 2026 repair: automatic reference ticks are removed from
// applicants, kept but flagged on live cleaners, and genuine ticks are left alone.
define('ABSPATH', __DIR__);
$GLOBALS['opts'] = [];
$GLOBALS['meta'] = [
    1 => ['status' => 'pending', '_gb_check_refs' => '1', 'log' => []],                                   // applicant, automatic tick
    2 => ['status' => 'pending', '_gb_check_refs' => '1', 'log' => [['event' => 'check_passed', 'actor_id' => 3, 'detail' => ['check' => 'Two references']]]], // applicant, real tick
    3 => ['status' => 'publish', '_gb_check_refs' => '1', 'log' => []],                                   // live, automatic tick
];
function get_option($k, $d = false) { return $GLOBALS['opts'][$k] ?? $d; }
function update_option($k, $v, $a = null) { $GLOBALS['opts'][$k] = $v; }
function get_posts($a) { return array_keys(array_filter($GLOBALS['meta'], function ($m) { return $m['_gb_check_refs'] === '1'; })); }
function get_post_status($id) { return $GLOBALS['meta'][$id]['status']; }
function get_the_title($id) { return 'Cleaner ' . $id; }
function update_post_meta($id, $k, $v) { $GLOBALS['meta'][$id][$k] = $v; }
class GB_Verification_Log {
    static function get($id) { return $GLOBALS['meta'][$id]['log']; }
    static function record($id, $event, $detail = []) { $GLOBALS['meta'][$id]['log'][] = ['event' => $event, 'actor_id' => 0, 'detail' => $detail]; }
}
require __DIR__ . '/../remote-sync/thegreenbroom/inc/verification-repair.php';
function expect($ok, $why) { if (!$ok) { throw new RuntimeException($why); } }

gb_reset_inferred_reference_checks();
expect($GLOBALS['meta'][1]['_gb_check_refs'] === '0', 'Automatic applicant tick must be removed');
expect(end($GLOBALS['meta'][1]['log'])['event'] === 'check_cleared', 'Removal must be recorded in the audit trail');
expect($GLOBALS['meta'][2]['_gb_check_refs'] === '1', 'A manager tick must be kept');
expect($GLOBALS['meta'][3]['_gb_check_refs'] === '1', 'A live cleaner must keep their badge');
expect(array_keys(gb_refs_to_confirm()) === [3], 'Only the live automatic tick needs confirming');

gb_refs_confirmation_saved(3, true);
expect(gb_refs_to_confirm() === [], 'Saving the profile settles it');
expect(end($GLOBALS['meta'][3]['log'])['event'] === 'check_passed', 'Confirmation must be recorded');

$before = $GLOBALS['meta'];
gb_reset_inferred_reference_checks();
expect($GLOBALS['meta'] === $before, 'The repair runs once only');
echo "Reference repair checks passed.\n";
