<?php
// Run: php tests/email-log-query.php (no WordPress installation needed).
define('ABSPATH', __DIR__ . '/');
function add_action(...$args) {}
function add_filter(...$args) {}
class EmailLogDatabase {
    public $prefix = 'wp_';
    public $sql;
    public $args;
    function prepare($sql, ...$args) {
        $this->sql = $sql;
        $this->args = is_array($args[0]) ? $args[0] : $args;
        return $sql;
    }
    function get_var($sql) { return 'wp_gb_email_log'; }
    function get_results($sql) { return []; }
    function esc_like($value) { return addcslashes($value, '_%\\'); }
}
$wpdb = new EmailLogDatabase();
require __DIR__ . '/../remote-sync/thegreenbroom/inc/outbox.php';
function expect($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
gb_outbox_recent();
expect(strpos($wpdb->sql, 'WHERE') === false, 'Default view must show all recipients');
expect($wpdb->args === [25, 0], 'Default limit and first page');
gb_outbox_recent(51, "o'hara_%@example.com", 50);
expect(strpos($wpdb->sql, 'WHERE to_email LIKE %s') !== false, 'Search must be parameterized');
expect($wpdb->args === ["%o'hara\\_\\%@example.com%", 51, 50], 'Search must escape LIKE wildcards and preserve pagination');
expect(strpos($wpdb->sql, 'ORDER BY id DESC LIMIT %d OFFSET %d') !== false, 'Stable newest-first pages');
gb_outbox_recent(10000, '', -10);
expect($wpdb->args === [100, 0], 'Bound expensive or negative pagination inputs');
echo "Email log query checks passed.\n";
