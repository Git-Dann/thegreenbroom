<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
foreach (['/theme/' => __DIR__ . '/../../remote-sync/thegreenbroom/', '/plugin/' => __DIR__ . '/../../remote-sync/greenbroom-core/'] as $pre => $dir) {
    if (strpos($path, $pre) === 0) { $f = $dir . substr($path, strlen($pre)); if (is_file($f)) { $ext = pathinfo($f, PATHINFO_EXTENSION); header('Content-Type: ' . (['css' => 'text/css', 'js' => 'application/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'woff2' => 'font/woff2'][$ext] ?? 'application/octet-stream')); readfile($f); return true; } http_response_code(404); return true; }
}
if ($path === '/fw-mail') { $W = unserialize(file_get_contents((getenv('GB_E2E_DIR') ?: sys_get_temp_dir() . '/gb-e2e') . '/state.ser')); header('Content-Type: application/json'); echo json_encode($W['mail']); return true; }
if ($path === '/fw-meta') { $W = unserialize(file_get_contents((getenv('GB_E2E_DIR') ?: sys_get_temp_dir() . '/gb-e2e') . '/state.ser')); header('Content-Type: application/json'); echo json_encode(['meta' => $W['meta'][(int) $_GET['id']] ?? [], 'post' => $W['posts'][(int) $_GET['id']] ?? null]); return true; }
if ($path === '/fw-find') { $W = unserialize(file_get_contents((getenv('GB_E2E_DIR') ?: sys_get_temp_dir() . '/gb-e2e') . '/state.ser')); foreach ($W['posts'] as $x) { if ($x['post_type'] === 'gb_cleaner' && stripos($x['post_title'], $_GET['t']) !== false) { echo $x['ID']; return true; } } echo 0; return true; }
if ($path === '/fw-cron') { require __DIR__ . '/boot.php'; do_action('gb_vetting_daily'); echo 'ok'; return true; }
if ($path === '/fw-user') { $W = unserialize(file_get_contents((getenv('GB_E2E_DIR') ?: sys_get_temp_dir() . '/gb-e2e') . '/state.ser')); foreach ($W['users'] as $u) { if ($u['user_email'] === $_GET['email']) { echo $u['ID']; return true; } } echo 0; return true; }
if ($path === '/fw-login') { setcookie('fwuser', (string) (int) $_GET['u'], 0, '/'); header('Location: ' . ($_GET['to'] ?? '/')); return true; }
$_SERVER['FW_PATH'] = $path;
require __DIR__ . '/boot.php';
$slug = trim($path, '/');
$T = $GLOBALS['THEME'];
$template = '';
if ($slug === '') { $template = file_exists("$T/front-page.php") ? "$T/front-page.php" : "$T/index.php"; }
elseif (preg_match('#^cleaner/([^/]+)$#', $slug, $m)) {
    foreach ($GLOBALS['W']['posts'] as $p) { if ($p['post_type'] === 'gb_cleaner' && $p['post_name'] === $m[1]) { $GLOBALS['post'] = new WP_Post($p); } }
    $template = "$T/single-gb_cleaner.php";
} elseif (file_exists("$T/virtual-$slug.php")) {
    $template = "$T/virtual-$slug.php";
} elseif (file_exists("$T/page-$slug.php")) {
    $template = "$T/page-$slug.php";
}
if ($template === '') { http_response_code(404); echo "No template for /$slug"; return true; }
$GLOBALS['FW_TEMPLATE'] = basename($template);
if (empty($GLOBALS['post'])) {
    $pg = get_page_by_path($slug);
    if (!$pg && $slug !== '') { $id = fw_insert(['post_type' => 'page', 'post_status' => 'publish', 'post_title' => ucwords(str_replace('-', ' ', $slug)), 'post_name' => $slug]); $pg = get_post($id); }
    $GLOBALS['post'] = $pg;
}
do_action('template_redirect');
include $template;
return true;
