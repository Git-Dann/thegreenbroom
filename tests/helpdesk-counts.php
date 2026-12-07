<?php
define('ABSPATH', __DIR__);
$meta = [
    1 => [],
    2 => ['_gb_helpdesk_status' => 'open'],
    3 => ['_gb_helpdesk_status' => 'resolved'],
    4 => ['_gb_spam' => '1'],
    5 => ['_gb_spam' => '1', '_gb_helpdesk_status' => 'resolved'],
    6 => ['_gb_spam' => '0'],
];
function get_post_meta($id, $key, $single = true) {
    global $meta;
    return $meta[$id][$key] ?? '';
}
function get_posts($args) { return [1, 2, 3, 4, 5, 6]; }
require __DIR__ . '/../remote-sync/thegreenbroom/inc/manager-ui.php';
$expected = [1 => 'active', 2 => 'active', 3 => 'resolved', 4 => 'spam', 5 => 'spam', 6 => 'active'];
foreach ($expected as $id => $bucket) {
    if (gb_helpdesk_ticket_bucket($id) !== $bucket) {
        fwrite(STDERR, "Incorrect ticket bucket for $id\n");
        exit(1);
    }
}
if (gb_helpdesk_ticket_counts() !== ['active' => 3, 'resolved' => 1, 'spam' => 2]) {
    fwrite(STDERR, "Incorrect Helpdesk totals\n");
    exit(1);
}
echo "Helpdesk category tests passed.\n";
