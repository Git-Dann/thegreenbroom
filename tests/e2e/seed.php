<?php
require __DIR__ . '/boot.php';
$home = fw_insert(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Home', 'post_name' => 'home']);
update_option('page_on_front', $home);
update_option('gb_migration_version', 99);
foreach (['Regular clean', 'Deep clean', 'End of tenancy', 'Oven clean', 'Ironing', 'Windows'] as $s) { fw_insert(['post_type' => 'gb_service', 'post_status' => 'publish', 'post_title' => $s]); }
$admin = wp_create_user('nick', 'pass', 'nick@example.com'); $GLOBALS['W']['users'][$admin]['roles'] = ['administrator']; $GLOBALS['W']['users'][$admin]['display_name'] = 'Nick';
update_user_meta($admin, 'first_name', 'Nick');
function mk_cleaner($name, $email, $status, $days_ago, $meta = [], $bio = '') {
    $u = wp_create_user($email, 'pass', $email);
    $GLOBALS['W']['users'][$u]['roles'] = ['gb_cleaner']; $GLOBALS['W']['users'][$u]['display_name'] = $name;
    $GLOBALS['W']['users'][$u]['user_registered'] = date('Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS);
    update_user_meta($u, 'first_name', $name); update_user_meta($u, 'gb_email_verified', '1');
    $p = fw_insert(['post_type' => 'gb_cleaner', 'post_status' => $status, 'post_title' => $name, 'post_author' => $u, 'post_content' => $bio, 'post_date' => date('Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS)]);
    update_post_meta($p, '_gb_application_service_area', 'Merseyside'); update_post_meta($p, '_gb_location', 'Crosby');
    foreach ($meta as $k => $v) update_post_meta($p, $k, $v);
    return [$u, $p];
}
$week = []; foreach (['monday','tuesday','wednesday','thursday','friday'] as $d) $week[$d] = ['enabled' => 1, 'start' => '09:00', 'end' => '17:00'];
$live = ['_gb_check_id' => '1', '_gb_check_dbs' => '1', '_gb_check_refs' => '1', '_gb_dbs_cert_number' => '001234567890', '_gb_dbs_issue_date' => date('Y-m-d', strtotime('-11 months -10 days')),
    '_gb_cleaner_phone' => '07123 456789', 'hourly_rate' => '16', 'gb_services' => ['Regular clean', 'Deep clean'], '_gb_cleaner_schedule' => $week, 'is_verified' => '1', '_gb_verified_date' => date('Y-m-d H:i:s', strtotime('-3 days')), '_gb_toa_signed' => '1'];
mk_cleaner('Cara Live', 'cara@example.com', 'publish', 60, $live, 'Friendly, reliable cleaner with eight years of experience in homes across Crosby and Formby.');
mk_cleaner('Dee Declined', 'dee@example.com', 'draft', 20, ['_gb_declined_at' => date('Y-m-d H:i:s', strtotime('-2 days')), '_gb_decline_reason' => 'We could not reach either of your referees.']);
$ref = ['_gb_cleaner_phone' => '07222 333444', '_gb_ref1_name' => 'Ann Lee', '_gb_ref1_email' => 'ann@example.com', '_gb_ref1_phone' => '07111 111111', '_gb_ref1_address' => '1 Moor Lane, Crosby', '_gb_ref1_relationship' => 'Former employer, 3 years', '_gb_ref1_not_relative' => '1',
    '_gb_ref2_name' => 'Bob Ray', '_gb_ref2_email' => 'bob@example.com', '_gb_ref2_phone' => '07333 333333', '_gb_ref2_address' => '9 Kings Road, Formby', '_gb_ref2_relationship' => 'Neighbour, 6 years', '_gb_ref2_not_relative' => '1',
    '_gb_toa_signed' => '1', '_gb_toa_signed_name' => 'Ben Ready', '_gb_toa_signed_title' => 'Cleaner', '_gb_dbs_issue_date' => date('Y-m-d', strtotime('-2 months')), '_gb_confirm_age' => date('Y-m-d H:i:s'), '_gb_confirm_rtw' => date('Y-m-d H:i:s'),
    'hourly_rate' => '17', 'gb_services' => ['Regular clean'], '_gb_cleaner_schedule' => $week];
mk_cleaner('Ben Ready', 'ben@example.com', 'pending', 5, $ref, 'I have cleaned family homes in Formby for five years. Careful, quiet and thorough.');
$GLOBALS['W']['mail'] = [];
echo "seeded; admin id $admin\n";
foreach ($GLOBALS['W']['users'] as $u) echo $u['ID'], ' ', $u['user_email'], ' ', implode(',', $u['roles']), "\n";
