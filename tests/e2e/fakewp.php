<?php
/*
 * A small stand-in for WordPress, enough to run the theme's real templates
 * through PHP's built-in server so tests/e2e/run.js can click through the
 * cleaner and Manager OS journeys in a real browser. Data lives in a run
 * folder between requests. WordPress functions not implemented here are
 * no-ops (stubs.php). It is a test tool only and is never deployed.
 */
define('ABSPATH', __DIR__ . '/');
// Data and uploads live outside the repo, in a run folder (GB_E2E_DIR).
define('FW_RUN', getenv('GB_E2E_DIR') ?: sys_get_temp_dir() . '/gb-e2e');
@mkdir(FW_RUN, 0777, true);
define('FW_PORT', getenv('GB_E2E_PORT') ?: '8765');
define('WPINC', 'wp-includes'); define('KB_IN_BYTES', 1024); define('MB_IN_BYTES', 1048576); define('GB_IN_BYTES', 1073741824);
define('HOUR_IN_SECONDS', 3600); define('DAY_IN_SECONDS', 86400); define('WEEK_IN_SECONDS', 604800);
define('MINUTE_IN_SECONDS', 60); define('YEAR_IN_SECONDS', 31536000); define('MONTH_IN_SECONDS', 2592000);
define('WP_CONTENT_DIR', FW_RUN . '/content'); define('OBJECT', 'OBJECT'); define('ARRAY_A', 'ARRAY_A');
$GLOBALS['THEME'] = realpath(__DIR__ . '/../../remote-sync/thegreenbroom');
$GLOBALS['STATE_FILE'] = FW_RUN . '/state.ser';
$GLOBALS['W'] = file_exists($GLOBALS['STATE_FILE']) ? unserialize(file_get_contents($GLOBALS['STATE_FILE'])) : null;
if (!$GLOBALS['W']) { $GLOBALS['W'] = ['posts' => [], 'meta' => [], 'users' => [], 'umeta' => [], 'opt' => [], 'next' => 100, 'mail' => [], 'trans' => []]; }
function fw_save() { file_put_contents($GLOBALS['STATE_FILE'], serialize($GLOBALS['W'])); }
register_shutdown_function('fw_save');
$GLOBALS['HOOKS'] = [];

class WP_Error { public $code; public $msg; public $data;
  function __construct($c = '', $m = '', $d = '') { $this->code = $c; $this->msg = $m; $this->data = $d; }
  function get_error_code() { return $this->code; } function get_error_message() { return $this->msg; } function get_error_messages() { return [$this->msg]; } function get_error_data() { return $this->data; } function has_errors() { return $this->code !== ''; } function add($c,$m){$this->code=$c;$this->msg=$m;} }
class WP_User { public $ID = 0; public $user_email = ''; public $display_name = ''; public $user_login = ''; public $roles = []; public $user_registered = ''; public $first_name = ''; public $last_name = ''; public $user_pass = '';
  function __construct($id = 0) { if (is_object($id)) { foreach (get_object_vars($id) as $k => $v) { $this->$k = $v; } return; } $u = $GLOBALS['W']['users'][(int) $id] ?? null; if ($u) { foreach ($u as $k => $v) { $this->$k = $v; } $this->first_name = get_user_meta($this->ID, 'first_name', true); $this->last_name = get_user_meta($this->ID, 'last_name', true); } }
  function exists() { return $this->ID > 0; } function set_role($r) { $this->roles = [$r]; $GLOBALS['W']['users'][$this->ID]['roles'] = [$r]; } function add_role($r) { $this->roles[] = $r; $GLOBALS['W']['users'][$this->ID]['roles'] = $this->roles; }
  function has_cap($c) { return in_array('administrator', $this->roles, true); } function __get($k) { return get_user_meta($this->ID, $k, true); } }
/* A small meta_query: key/value with =, !=, IN, EXISTS, NOT EXISTS; AND or OR; nested groups. */
function fw_post_meta_query($id, array $q) {
  $or = strtoupper($q['relation'] ?? 'AND') === 'OR'; unset($q['relation']);
  $hit = $or ? false : true;
  foreach ($q as $c) {
    if (!is_array($c)) continue;
    if (!isset($c['key'])) { $ok = fw_post_meta_query($id, $c); }
    else {
      $v = $GLOBALS['W']['meta'][$id][$c['key']] ?? null; $cmp = strtoupper($c['compare'] ?? (isset($c['value']) && is_array($c['value']) ? 'IN' : '='));
      if ($cmp === 'EXISTS') $ok = $v !== null; elseif ($cmp === 'NOT EXISTS') $ok = $v === null;
      elseif ($cmp === 'IN') $ok = $v !== null && in_array((string) $v, array_map('strval', (array) $c['value']), true);
      elseif ($cmp === '!=') $ok = (string) $v !== (string) ($c['value'] ?? '');
      elseif ($cmp === '=') $ok = $v !== null && (!isset($c['value']) || (string) $v === (string) $c['value']);
      else $ok = true;
    }
    $hit = $or ? ($hit || $ok) : ($hit && $ok);
  }
  return $hit;
}
class WP_Post { public $ID; public $post_title = ''; public $post_content = ''; public $post_status = 'publish'; public $post_type = 'post'; public $post_author = 0; public $post_date = ''; public $post_modified = ''; public $post_name = ''; public $post_excerpt = ''; public $post_parent = 0; public $menu_order = 0; public $comment_count = 0; public $post_mime_type = ''; public $guid = ''; public $post_date_gmt = ''; public $post_modified_gmt = '';
  function __construct($a = []) { foreach ($a as $k => $v) { $this->$k = $v; } } }
class WP_Query { public $posts = []; public $post_count = 0; public $found_posts = 0; public $max_num_pages = 1; public $i = 0; public $query_vars = [];
  function __construct($a = []) { $this->query_vars = $a; $this->posts = fw_query($a); $this->post_count = count($this->posts); $this->found_posts = count($this->posts); }
  function have_posts() { return $this->i < count($this->posts); } function the_post() { $GLOBALS['post'] = $this->posts[$this->i++]; } function get_posts() { return $this->posts; } function get($k) { return $this->query_vars[$k] ?? ''; } function reset_postdata() {} }
class WPDB { public $prefix = 'wp_'; public $posts = 'wp_posts'; public $postmeta = 'wp_postmeta'; public $users = 'wp_users'; public $usermeta = 'wp_usermeta'; public $options = 'wp_options'; public $comments = 'wp_comments'; public $insert_id = 0; public $last_error = '';
  function delete($table, $where) { if ($table === $this->options && ($GLOBALS['W']['opt'][$where['option_name']] ?? null) === $where['option_value']) { unset($GLOBALS['W']['opt'][$where['option_name']]); return 1; } return 0; }
  function __call($n, $a) { if (in_array($n, ['get_results', 'get_col'])) return []; if ($n === 'prepare') return $a[0]; if ($n === 'esc_like') return $a[0]; if ($n === 'get_charset_collate') return ''; return null; } }
$GLOBALS['wpdb'] = new WPDB();

function fw_query($a) {
  $type = $a['post_type'] ?? 'post'; $types = (array) $type;
  $status = $a['post_status'] ?? 'publish'; $statuses = $status === 'any' ? null : (array) $status;
  $out = [];
  foreach ($GLOBALS['W']['posts'] as $p) {
    if ($type !== 'any' && !in_array($p['post_type'], $types, true)) continue;
    if ($statuses !== null && !in_array($p['post_status'], $statuses, true)) continue;
    if (!empty($a['p']) && (int) $a['p'] !== (int) $p['ID']) continue;
    if (!empty($a['post__in']) && !in_array($p['ID'], (array) $a['post__in'])) continue;
    if (!empty($a['author']) && (int) $a['author'] !== (int) $p['post_author']) continue;
    if (!empty($a['name']) && $a['name'] !== $p['post_name']) continue;
    if (!empty($a['meta_key'])) { $v = $GLOBALS['W']['meta'][$p['ID']][$a['meta_key']] ?? null; if ($v === null) continue; if (isset($a['meta_value']) && (string) $v !== (string) $a['meta_value']) continue; }
    if (!empty($a['meta_query']) && !fw_post_meta_query($p['ID'], (array) $a['meta_query'])) continue;
    $out[] = new WP_Post($p);
  }
  usort($out, function ($x, $y) { return strcmp($y->post_date, $x->post_date); });
  $n = $a['posts_per_page'] ?? ($a['numberposts'] ?? 10);
  if ((int) $n > 0) $out = array_slice($out, 0, (int) $n);
  if (($a['fields'] ?? '') === 'ids') return array_map(function ($p) { return $p->ID; }, $out);
  return $out;
}
function get_posts($a = []) { return fw_query(array_merge(['numberposts' => 5], $a)); }
function get_post($id = null) { if (is_object($id)) return $id; $id = $id ?: ($GLOBALS['post']->ID ?? 0); $p = $GLOBALS['W']['posts'][(int) $id] ?? null; return $p ? new WP_Post($p) : null; }
function get_post_field($f, $id = null) { $p = get_post($id); return $p ? ($p->$f ?? '') : ''; }
function get_post_status($id = null) { return get_post_field('post_status', $id) ?: false; }
function get_post_type($id = null) { return get_post_field('post_type', $id) ?: false; }
function get_the_title($id = null) { $p = get_post($id); return $p ? apply_filters('the_title', get_post_field('post_title', $p->ID), $p->ID) : ''; }
function the_title() { echo esc_html(get_the_title()); }
function get_the_ID() { return $GLOBALS['post']->ID ?? 0; }
function get_the_content() { return get_post_field('post_content'); }
function the_content() { echo get_the_content(); }
function get_the_date($f = 'j M Y', $id = null) { return date($f, strtotime(get_post_field('post_date', $id) ?: 'now')); }
function get_permalink($id = null) { $p = get_post($id); if (!$p) return home_url('/'); if ($p->post_type === 'page') return home_url('/' . $p->post_name . '/'); if ($p->post_type === 'gb_cleaner') return home_url('/cleaner/' . $p->post_name . '/'); return home_url('/?p=' . $p->ID); }
function fw_insert($arr) { $id = $arr['ID'] ?? 0; if (!$id) { $id = $GLOBALS['W']['next']++; }
  $old = $GLOBALS['W']['posts'][$id] ?? ['ID' => $id, 'post_title' => '', 'post_content' => '', 'post_status' => 'draft', 'post_type' => 'post', 'post_author' => get_current_user_id(), 'post_date' => date('Y-m-d H:i:s'), 'post_name' => ''];
  $new = array_merge($old, array_intersect_key(wp_unslash($arr), array_flip(['post_title', 'post_content', 'post_status', 'post_type', 'post_author', 'post_name', 'post_date', 'post_excerpt'])));
  $new['ID'] = $id; $new['post_modified'] = date('Y-m-d H:i:s');
  if ($new['post_name'] === '') $new['post_name'] = sanitize_title($new['post_title']);
  $GLOBALS['W']['posts'][$id] = $new;
  if (($old['post_status'] ?? '') !== $new['post_status']) do_action('transition_post_status', $new['post_status'], $old['post_status'] ?? 'new', new WP_Post($new));
  return $id; }
function wp_insert_post($a, $e = false) { return fw_insert($a); }
function wp_update_post($a, $e = false) { return fw_insert(is_object($a) ? get_object_vars($a) : $a); }
function wp_delete_post($id, $f = false) { unset($GLOBALS['W']['posts'][$id]); return true; }
function wp_trash_post($id) { return wp_update_post(['ID' => $id, 'post_status' => 'trash']); }
function get_post_meta($id, $k = '', $s = false) { $m = $GLOBALS['W']['meta'][(int) $id] ?? []; if ($k === '') return array_map(function ($v) { return [$v]; }, $m); if (!array_key_exists($k, $m)) return $s ? '' : []; return $s ? $m[$k] : [$m[$k]]; }
function update_post_meta($id, $k, $v, $p = '') { $GLOBALS['W']['meta'][(int) $id][$k] = is_string($v) ? wp_unslash($v) : $v; return true; }
function add_post_meta($id, $k, $v, $u = false) { if ($u && isset($GLOBALS['W']['meta'][$id][$k])) return false; return update_post_meta($id, $k, $v); }
function delete_post_meta($id, $k, $v = '') { if (!isset($GLOBALS['W']['meta'][(int)$id][$k]) || ($v !== '' && $GLOBALS['W']['meta'][(int)$id][$k] !== $v)) return false; unset($GLOBALS['W']['meta'][(int) $id][$k]); return true; }
function get_user_meta($id, $k = '', $s = false) { $m = $GLOBALS['W']['umeta'][(int) $id] ?? []; if ($k === '') return array_map(function ($v) { return [$v]; }, $m); if (!array_key_exists($k, $m)) return $s ? '' : []; return $s ? $m[$k] : [$m[$k]]; }
function update_user_meta($id, $k, $v, $p = '') { $GLOBALS['W']['umeta'][(int) $id][$k] = $v; return true; }
function add_user_meta($id, $k, $v, $u = false) { return update_user_meta($id, $k, $v); }
function delete_user_meta($id, $k, $v = '') { unset($GLOBALS['W']['umeta'][(int) $id][$k]); return true; }
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['W']['opt']) ? $GLOBALS['W']['opt'][$k] : $d; }
function update_option($k, $v, $a = null) { $GLOBALS['W']['opt'][$k] = $v; return true; }
function add_option($k, $v = '', $d = '', $a = null) { if (array_key_exists($k, $GLOBALS['W']['opt'])) return false; $GLOBALS['W']['opt'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['W']['opt'][$k]); return true; }
function get_transient($k) { return $GLOBALS['W']['trans'][$k] ?? false; }
function set_transient($k, $v, $e = 0) { $GLOBALS['W']['trans'][$k] = $v; return true; }
function delete_transient($k) { unset($GLOBALS['W']['trans'][$k]); return true; }
function get_site_option($k, $d = false) { return get_option($k, $d); } function update_site_option($k, $v) { return update_option($k, $v); }
function get_user_by($f, $v) { foreach ($GLOBALS['W']['users'] as $u) { if (($f === 'id' || $f === 'ID') && (int) $u['ID'] === (int) $v) return new WP_User($u['ID']); if ($f === 'email' && strtolower($u['user_email']) === strtolower($v)) return new WP_User($u['ID']); if ($f === 'login' && $u['user_login'] === $v) return new WP_User($u['ID']); } return false; }
function get_userdata($id) { return get_user_by('id', $id); }
function fw_user_meta_match($id, $a) { $conds = []; if (!empty($a['meta_key'])) $conds[] = ['key' => $a['meta_key'], 'value' => $a['meta_value'] ?? null]; foreach ((array) ($a['meta_query'] ?? []) as $k => $c) { if (is_array($c) && isset($c['key'])) $conds[] = $c; }
  foreach ($conds as $c) { $v = $GLOBALS['W']['umeta'][$id][$c['key']] ?? null; if ($v === null) return false; if (isset($c['value']) && $c['value'] !== null) { $vals = (array) $c['value']; $hay = is_array($v) ? $v : [$v]; if (!array_intersect(array_map('strval', $vals), array_map('strval', $hay)) && strpos(serialize($v), (string) $vals[0]) === false) return false; } } return true; }
function get_users($a = []) { $out = []; foreach ($GLOBALS['W']['users'] as $u) { if (!empty($a['role__in']) && !array_intersect($a['role__in'], $u['roles'])) continue; if (!empty($a['role']) && !in_array($a['role'], $u['roles'])) continue; if (!fw_user_meta_match($u['ID'], $a)) continue; if (!empty($a['include']) && !in_array($u['ID'], (array) $a['include'])) continue; $f = $a['fields'] ?? ''; $out[] = ($f === 'ID' || $f === 'ids') ? $u['ID'] : new WP_User($u['ID']); } return $out; }
function email_exists($e) { $u = get_user_by('email', $e); return $u ? $u->ID : false; }
function username_exists($l) { $u = get_user_by('login', $l); return $u ? $u->ID : false; }
function wp_create_user($l, $p, $e = '') { $id = $GLOBALS['W']['next']++; $GLOBALS['W']['users'][$id] = ['ID' => $id, 'user_login' => $l, 'user_email' => $e, 'display_name' => $l, 'roles' => ['subscriber'], 'user_registered' => date('Y-m-d H:i:s'), 'user_pass' => $p]; return $id; }
function wp_insert_user($a) { $id = wp_create_user($a['user_login'], $a['user_pass'] ?? 'x', $a['user_email'] ?? ''); if (!empty($a['role'])) $GLOBALS['W']['users'][$id]['roles'] = [$a['role']]; return $id; }
function wp_update_user($a) { $id = (int) $a['ID']; foreach (['display_name', 'user_email'] as $k) { if (isset($a[$k])) $GLOBALS['W']['users'][$id][$k] = $a[$k]; } foreach (['first_name', 'last_name'] as $k) { if (isset($a[$k])) update_user_meta($id, $k, $a[$k]); } return $id; }
function get_current_user_id() { return (int) ($_COOKIE['fwuser'] ?? 0); }
function wp_get_current_user() { return new WP_User(get_current_user_id()); }
function is_user_logged_in() { return get_current_user_id() > 0; }
function current_user_can($c, ...$a) { $u = wp_get_current_user(); return in_array('administrator', $u->roles, true) || (in_array('gb_manager', $u->roles, true) && $c !== 'manage_options'); }
function user_can($u, $c) { return true; }
function wp_set_current_user($id) { $_COOKIE['fwuser'] = $id; } function wp_set_auth_cookie($id) { setcookie('fwuser', (string) $id, 0, '/'); }
function wp_check_password($p, $h, $id = 0) { return $p === ($GLOBALS['W']['users'][$id]['user_pass'] ?? ''); } function wp_set_password($p, $id) { $GLOBALS['W']['users'][$id]['user_pass'] = $p; }
function wp_logout() { setcookie('fwuser', '', 1, '/'); }

// Hooks
function add_action($h, $cb, $pr = 10, $n = 1) { $GLOBALS['HOOKS'][$h][$pr][] = [$cb, $n]; return true; }
function add_filter($h, $cb, $pr = 10, $n = 1) { return add_action($h, $cb, $pr, $n); }
function do_action($h, ...$args) { if (empty($GLOBALS['HOOKS'][$h])) return; ksort($GLOBALS['HOOKS'][$h]); foreach ($GLOBALS['HOOKS'][$h] as $cbs) { foreach ($cbs as $c) { if (is_callable($c[0])) call_user_func_array($c[0], array_slice($args, 0, max(1, $c[1]))); } } }
function apply_filters($h, $v, ...$args) { if (empty($GLOBALS['HOOKS'][$h])) return $v; ksort($GLOBALS['HOOKS'][$h]); foreach ($GLOBALS['HOOKS'][$h] as $cbs) { foreach ($cbs as $c) { if (is_callable($c[0])) $v = call_user_func_array($c[0], array_slice(array_merge([$v], $args), 0, max(1, $c[1]))); } } return $v; }
function has_action($h, $cb = false) { return !empty($GLOBALS['HOOKS'][$h]); } function has_filter($h, $cb = false) { return has_action($h); }
function remove_action($h, $cb, $p = 10) { return true; } function remove_filter($h, $cb, $p = 10) { return true; } function did_action($h) { return 0; }
function wp_next_scheduled($h, $a = []) { return 1; } function wp_schedule_event() { return true; } function wp_schedule_single_event() { return true; } function wp_clear_scheduled_hook() {}

// Escaping and helpers
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); } function esc_attr($s) { return esc_html($s); } function esc_textarea($s) { return esc_html($s); }
function esc_url($s, $p = null) { return esc_html(preg_match('#^(https?:|mailto:|tel:|/|\#|\?)#i', (string) $s) ? $s : ($s === '' ? '' : 'http://' . $s)); } function esc_url_raw($s) { return (string) $s; } function esc_js($s) { return addslashes((string) $s); }
function esc_html__($s, $d = '') { return esc_html($s); } function esc_attr__($s, $d = '') { return esc_attr($s); } function __($s, $d = '') { return $s; } function _e($s, $d = '') { echo $s; } function esc_html_e($s, $d = '') { echo esc_html($s); } function _n($a, $b, $n, $d = '') { return $n == 1 ? $a : $b; } function _x($s, $c, $d = '') { return $s; } function esc_attr_e($s, $d = '') { echo esc_attr($s); }
function wp_kses_post($s) { return (string) $s; } function wp_kses($s, $a = []) { return (string) $s; } function wp_strip_all_tags($s, $r = false) { return trim(strip_tags((string) $s)); } function wp_kses_data($s) { return $s; }
function sanitize_text_field($s) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $s))); } function sanitize_textarea_field($s) { return trim(strip_tags((string) $s)); }
function sanitize_email($s) { return filter_var(trim((string) $s), FILTER_SANITIZE_EMAIL); } function sanitize_key($s) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $s)); }
function sanitize_title($s) { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(strip_tags((string) $s))), '-'); } function sanitize_file_name($s) { return preg_replace('/[^A-Za-z0-9._-]/', '', $s); } function sanitize_user($s) { return $s; } function sanitize_hex_color($s) { return $s; } function sanitize_html_class($s) { return $s; }
function is_email($e) { return (bool) filter_var($e, FILTER_VALIDATE_EMAIL); } function absint($n) { return abs((int) $n); }
function wp_unslash($v) { return is_array($v) ? array_map('wp_unslash', $v) : (is_string($v) ? stripslashes($v) : $v); } function wp_slash($v) { return is_array($v) ? array_map('wp_slash', $v) : (is_string($v) ? addslashes($v) : $v); }
function home_url($p = '') { return 'http://127.0.0.1:' . FW_PORT . $p; } function site_url($p = '') { return home_url($p); } function admin_url($p = '') { return home_url('/wp-admin/' . $p); } function network_home_url($p = '') { return home_url($p); }
function get_template_directory() { return $GLOBALS['THEME']; } function get_stylesheet_directory() { return $GLOBALS['THEME']; } function get_template_directory_uri() { return home_url('/theme'); } function get_stylesheet_directory_uri() { return home_url('/theme'); } function get_stylesheet_uri() { return home_url('/theme/style.css'); }
function get_template_part($slug, $name = null, $args = []) { $f = $GLOBALS['THEME'] . '/' . $slug . ($name ? '-' . $name : '') . '.php'; if (file_exists($f)) { include $f; } }
function locate_template($t) { foreach ((array) $t as $x) { if (file_exists($GLOBALS['THEME'] . '/' . $x)) return $GLOBALS['THEME'] . '/' . $x; } return ''; }
function add_query_arg(...$a) { if (is_array($a[0])) { $args = $a[0]; $url = $a[1] ?? $_SERVER['REQUEST_URI']; } else { $args = [$a[0] => $a[1]]; $url = $a[2] ?? $_SERVER['REQUEST_URI']; }
  $frag = ''; if (($h = strpos($url, '#')) !== false) { $frag = substr($url, $h); $url = substr($url, 0, $h); }
  $parts = explode('?', $url, 2); parse_str($parts[1] ?? '', $q); foreach ($args as $k => $v) { if ($v === false || $v === null) unset($q[$k]); else $q[$k] = $v; }
  return $parts[0] . ($q ? '?' . http_build_query($q) : '') . $frag; }
function remove_query_arg($k, $url = '') { $url = $url ?: $_SERVER['REQUEST_URI']; $parts = explode('?', $url, 2); parse_str($parts[1] ?? '', $q); foreach ((array) $k as $x) unset($q[$x]); return $parts[0] . ($q ? '?' . http_build_query($q) : ''); }
function wp_redirect($l, $s = 302) { header('Location: ' . $l, true, $s); return true; } function wp_safe_redirect($l, $s = 302) { return wp_redirect($l, $s); } function wp_validate_redirect($l, $d = '') { return $l ?: $d; }
function wp_create_nonce($a = -1) { return 'n' . substr(md5((string) $a), 0, 9); } function wp_verify_nonce($n, $a = -1) { return $n === wp_create_nonce($a) ? 1 : false; }
function wp_nonce_field($a = -1, $n = '_wpnonce', $r = true, $e = true) { $h = '<input type="hidden" name="' . esc_attr($n) . '" value="' . wp_create_nonce($a) . '">'; if ($e) echo $h; return $h; }
function wp_nonce_url($u, $a = -1, $n = '_wpnonce') { return add_query_arg($n, wp_create_nonce($a), $u); } function check_admin_referer($a = -1, $q = '_wpnonce') { return true; } function check_ajax_referer($a = -1, $q = false, $d = true) { return true; }
function wp_die($m = '', $t = '', $a = []) { echo '<h1>wp_die</h1><p>' . (is_object($m) ? $m->get_error_message() : $m) . '</p>'; exit; }
function is_wp_error($t) { return $t instanceof WP_Error; }
function current_time($t, $g = 0) { return $t === 'timestamp' || $t === 'U' ? time() : ($t === 'mysql' ? date('Y-m-d H:i:s') : date($t)); }
function date_i18n($f, $ts = false, $g = false) { return date($f, $ts === false ? time() : (int) $ts); } function wp_date($f, $ts = null, $tz = null) { return date($f, $ts ?? time()); }
function wp_timezone() { return new DateTimeZone('Europe/London'); } function wp_timezone_string() { return 'Europe/London'; } function human_time_diff($a, $b = 0) { return 'a while'; }
function checked($a, $b = true, $e = true) { $r = ((string) $a === (string) $b) ? ' checked="checked"' : ''; if ($e) echo $r; return $r; }
function selected($a, $b = true, $e = true) { $r = ((string) $a === (string) $b) ? ' selected="selected"' : ''; if ($e) echo $r; return $r; }
function disabled($a, $b = true, $e = true) { $r = ((string) $a === (string) $b) ? ' disabled="disabled"' : ''; if ($e) echo $r; return $r; }
function wp_json_encode($d, $o = 0, $dp = 512) { return json_encode($d, $o); } function wp_send_json($d, $s = null) { echo json_encode($d); exit; } function wp_send_json_success($d = null) { wp_send_json(['success' => true, 'data' => $d]); } function wp_send_json_error($d = null) { wp_send_json(['success' => false, 'data' => $d]); }
function wp_generate_password($l = 12, $s = true, $x = false) { return substr(str_repeat(bin2hex(random_bytes(32)), 2), 0, $l); }
function wp_hash($d, $s = 'auth') { return hash_hmac('md5', (string) $d, 'salt'); } function wp_salt($s = 'auth') { return 'salt'; } function wp_rand($a = 0, $b = 0) { return random_int($a, $b ?: PHP_INT_MAX); }
function wp_mail($to, $s, $m, $h = '', $a = []) { $GLOBALS['W']['mail'][] = ['to' => $to, 'subject' => $s, 'body' => $m, 'at' => date('H:i:s')]; return true; }
function wp_remote_post($u, $a = []) { return new WP_Error('offline', 'Offline in QA'); } function wp_remote_get($u, $a = []) { return new WP_Error('offline', 'Offline in QA'); } function wp_remote_request($u, $a = []) { return new WP_Error('offline', 'Offline in QA'); } function wp_safe_remote_post($u, $a = []) { return wp_remote_post($u); } function wp_safe_remote_get($u, $a = []) { return wp_remote_get($u); }
function wp_remote_retrieve_response_code($r) { return 0; } function wp_remote_retrieve_body($r) { return ''; } function wp_remote_retrieve_header($r, $h) { return ''; }
function nocache_headers() {} function status_header($c) { http_response_code($c); } function is_admin() { return false; } function wp_doing_ajax() { return false; } function wp_doing_cron() { return false; } function is_ssl() { return false; } function wp_is_mobile() { return false; }
function trailingslashit($s) { return rtrim($s, '/\\') . '/'; } function untrailingslashit($s) { return rtrim($s, '/\\'); } function wp_parse_args($a, $d = []) { if (is_string($a)) parse_str($a, $a); return array_merge($d, (array) $a); }
function wp_parse_url($u, $c = -1) { return parse_url($u, $c); } function wp_list_pluck($l, $f, $i = null) { $o = []; foreach ($l as $x) { $o[] = is_object($x) ? $x->$f : $x[$f]; } return $o; } function number_format_i18n($n, $d = 0) { return number_format((float) $n, $d); }
function size_format($b, $d = 0) { return round($b / 1048576, $d) . ' MB'; } function wp_max_upload_size() { return 8388608; } function wp_upload_dir($t = null, $c = true, $r = false) { $d = FW_RUN . '/uploads'; @mkdir($d, 0777, true); return ['path' => $d, 'url' => home_url('/uploads'), 'basedir' => $d, 'baseurl' => home_url('/uploads'), 'subdir' => '', 'error' => false]; }
function wp_mkdir_p($d) { return @mkdir($d, 0777, true) || is_dir($d); } function wp_check_filetype($f, $m = null) { $e = strtolower(pathinfo($f, PATHINFO_EXTENSION)); $map = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf', 'webp' => 'image/webp']; return ['ext' => $e, 'type' => $map[$e] ?? false]; }
function wp_check_filetype_and_ext($f, $n, $m = null) { $t = wp_check_filetype($n); return ['ext' => $t['ext'], 'type' => $t['type'], 'proper_filename' => false]; } function wp_get_mime_types() { return []; } function get_allowed_mime_types() { return ['jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'pdf' => 'application/pdf', 'webp' => 'image/webp']; }
function wp_unique_filename($d, $f) { return time() . '-' . $f; } function wp_delete_file($f) { @unlink($f); } function wp_is_writable($p) { return is_writable($p); }
function has_post_thumbnail($id = null) { return (bool) get_post_meta($id ?: get_the_ID(), '_thumbnail_id', true); } function get_post_thumbnail_id($id = null) { return (int) get_post_meta($id ?: get_the_ID(), '_thumbnail_id', true); }
function get_the_post_thumbnail_url($id = null, $s = 'full') { return has_post_thumbnail($id) ? 'data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%22200%22 height=%22200%22><rect width=%22200%22 height=%22200%22 fill=%22%23a7c7a9%22/></svg>' : false; }
function get_the_post_thumbnail($id = null, $s = 'full', $a = []) { $u = get_the_post_thumbnail_url($id); return $u ? '<img src="' . $u . '" alt="">' : ''; } function the_post_thumbnail($s = 'full', $a = []) { echo get_the_post_thumbnail(); }
function set_post_thumbnail($p, $t) { update_post_meta($p, '_thumbnail_id', $t); } function delete_post_thumbnail($p) { delete_post_meta($p, '_thumbnail_id'); }
function wp_get_attachment_url($id) { return home_url('/uploads/' . $id); } function wp_get_attachment_image_url($id, $s = 'full') { return wp_get_attachment_url($id); } function wp_get_attachment_image($id, $s = 'thumbnail', $i = false, $a = []) { return ''; }
function bloginfo($s = '') { echo get_bloginfo($s); } function get_bloginfo($s = '', $f = 'raw') { return $s === 'name' ? 'The Green Broom' : ($s === 'charset' ? 'UTF-8' : ''); } function language_attributes() { echo 'lang="en-GB"'; } function get_locale() { return 'en_GB'; }
function wp_head() { do_action('wp_head'); echo '<link rel="stylesheet" href="/theme/style.css"><link rel="stylesheet" href="https://thegreenbroom.uk/wp-includes/css/dashicons.min.css">'; }
function wp_footer() { do_action('wp_footer'); } function body_class($c = '') { echo 'class="' . esc_attr(is_array($c) ? implode(' ', $c) : $c) . '"'; } function wp_body_open() {}
function get_header($n = null) { $f = $GLOBALS['THEME'] . '/header.php'; if (file_exists($f)) include $f; } function get_footer($n = null) { $f = $GLOBALS['THEME'] . '/footer.php'; if (file_exists($f)) include $f; }
function wp_nav_menu($a = []) { echo '<ul class="menu"><li><a href="/">Home</a></li></ul>'; } function has_nav_menu($l) { return false; } function wp_enqueue_style() {} function wp_enqueue_script() {} function wp_register_style() {} function wp_register_script() {} function wp_localize_script() {} function wp_add_inline_style() {} function wp_add_inline_script() {} function wp_enqueue_media() {} function wp_script_is() { return false; } function wp_style_is() { return false; }
function is_page($p = '') { return false; } function is_front_page() { return ($_SERVER['FW_PATH'] ?? '') === '/'; } function is_home() { return false; } function is_singular($t = '') { return false; } function is_single($p = '') { return false; } function is_archive() { return false; } function is_search() { return false; } function is_404() { return false; } function is_tax() { return false; } function is_post_type_archive($t = '') { return false; }
function is_page_template($t = '') { return $t === ($GLOBALS['FW_TEMPLATE'] ?? ''); } function get_page_template_slug($id = null) { return $GLOBALS['FW_TEMPLATE'] ?? ''; } function get_queried_object_id() { return (int) ($GLOBALS['post']->ID ?? 0); } function get_queried_object() { return $GLOBALS['post'] ?? null; } function get_query_var($v, $d = '') { return $_GET[$v] ?? $d; }
function get_page_by_path($p, $o = OBJECT, $t = 'page') { foreach ($GLOBALS['W']['posts'] as $x) { if ($x['post_name'] === trim($p, '/') && $x['post_type'] === $t) return new WP_Post($x); } return null; }
function wp_reset_postdata() {} function wp_reset_query() {} function setup_postdata($p) { $GLOBALS['post'] = $p; } function have_posts() { return false; } function the_post() {}
function shortcode_atts($d, $a, $s = '') { return array_merge($d, (array) $a); } function add_shortcode() {} function do_shortcode($c) { return $c; } function strip_shortcodes($c) { return preg_replace('/\[[a-z_][^\]]*\]/i', '', (string) $c); } function wpautop($t, $b = true) { return '<p>' . str_replace("\n\n", '</p><p>', (string) $t) . '</p>'; } function wptexturize($t) { return $t; }
function wp_trim_words($t, $n = 55, $m = '&hellip;') { $w = preg_split('/\s+/', strip_tags((string) $t)); return implode(' ', array_slice($w, 0, $n)) . (count($w) > $n ? $m : ''); } function get_the_excerpt($p = null) { return wp_trim_words(get_post_field('post_content', $p), 30); }
function wp_count_posts($t = 'post') { $c = ['publish' => 0, 'draft' => 0, 'pending' => 0, 'trash' => 0, 'future' => 0, 'private' => 0]; foreach ($GLOBALS['W']['posts'] as $p) { if ($p['post_type'] === $t) $c[$p['post_status']] = ($c[$p['post_status']] ?? 0) + 1; } return (object) $c; }
function get_comments($a = []) { return []; } function get_comments_number($p = 0) { return 0; } function wp_count_comments($p = 0) { return (object) ['approved' => 0, 'moderated' => 0, 'spam' => 0, 'total_comments' => 0]; }
function get_terms($a = []) { return []; } function get_the_terms($p, $t) { return false; } function wp_get_post_terms($p, $t, $a = []) { return []; } function get_categories($a = []) { return []; } function get_the_category($p = 0) { return []; } function get_tags($a = []) { return []; }
function wp_cache_get($k, $g = '') { return false; } function wp_cache_set($k, $d, $g = '', $e = 0) { return true; } function wp_cache_delete($k, $g = '') { return true; } function clean_post_cache($p) {} function clean_user_cache($u) {} function wp_suspend_cache_invalidation($s = true) {}
function register_post_type() {} function register_taxonomy() {} function register_post_status() {} function add_role() {} function get_role($r) { return null; } function add_rewrite_rule() {} function add_rewrite_tag() {} function flush_rewrite_rules() {} function register_nav_menus() {} function add_theme_support() {} function add_image_size() {} function register_sidebar() {} function register_activation_hook() {} function register_deactivation_hook() {} function load_theme_textdomain() {} function load_plugin_textdomain() {}
function plugin_dir_path($f) { return trailingslashit(dirname($f)); } function plugin_dir_url($f) { return home_url('/plugin/'); } function plugins_url($p = '', $f = '') { return home_url('/plugin/' . $p); } function plugin_basename($f) { return basename($f); }
function get_avatar($u, $s = 96) { return ''; } function get_avatar_url($u) { return ''; } function wp_get_referer() { return false; } function wp_referer_field() {} function wp_login_url($r = '') { return home_url('/login/'); } function wp_logout_url($r = '') { return home_url('/?logout=1'); } function wp_lostpassword_url($r = '') { return home_url('/lost-password/'); }
function wp_signon($c = [], $s = false) { $u = get_user_by('email', $c['user_login'] ?? '') ?: get_user_by('login', $c['user_login'] ?? ''); if ($u && wp_check_password($c['user_password'] ?? '', '', $u->ID)) { wp_set_auth_cookie($u->ID); return $u; } return new WP_Error('invalid', 'Incorrect email or password.'); }
function wp_authenticate($u, $p) { return wp_signon(['user_login' => $u, 'user_password' => $p]); } function is_multisite() { return false; } function get_current_blog_id() { return 1; } function wp_get_environment_type() { return 'local'; }
function mysql2date($f, $d, $t = true) { return date($f, strtotime($d)); } function get_gmt_from_date($d, $f = 'Y-m-d H:i:s') { return date($f, strtotime($d)); } function get_date_from_gmt($d, $f = 'Y-m-d H:i:s') { return date($f, strtotime($d)); }
function zeroise($n, $t) { return str_pad($n, $t, '0', STR_PAD_LEFT); } function wp_specialchars_decode($s, $q = ENT_NOQUOTES) { return htmlspecialchars_decode($s, $q); } function convert_smilies($t) { return $t; } function make_clickable($t) { return $t; }
function wp_handle_upload(&$f, $o = [], $t = null) { $d = wp_upload_dir(); $n = $d['path'] . '/' . time() . '-' . sanitize_file_name($f['name']); @copy($f['tmp_name'], $n); return ['file' => $n, 'url' => home_url('/uploads/' . basename($n)), 'type' => $f['type']]; }
function media_handle_upload($k, $p, $d = [], $o = []) { $id = fw_insert(['post_type' => 'attachment', 'post_status' => 'inherit', 'post_title' => $_FILES[$k]['name'] ?? 'file']); return $id; } function wp_insert_attachment($a, $f = false, $p = 0) { return fw_insert(array_merge($a, ['post_type' => 'attachment'])); } function wp_generate_attachment_metadata($i, $f) { return []; } function wp_update_attachment_metadata($i, $d) { return true; } function wp_delete_attachment($i, $f = false) { return wp_delete_post($i); }
function is_page_template_x() {} function get_page_templates() { return []; } function get_post_types($a = [], $o = 'names') { return []; } function post_type_exists($t) { return true; } function taxonomy_exists($t) { return false; } function get_post_type_object($t) { return null; }
function is_main_query() { return true; } function in_the_loop() { return true; } function the_ID() { echo get_the_ID(); } function the_permalink() { echo esc_url(get_permalink()); } function the_excerpt() { echo get_the_excerpt(); } function comments_open() { return false; } function post_password_required() { return false; } function edit_post_link() {} function get_edit_post_link($id = 0) { return ''; }
