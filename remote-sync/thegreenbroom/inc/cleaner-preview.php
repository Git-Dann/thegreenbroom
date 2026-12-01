<?php
/** Admin-only read-only previews; the authenticated user is never changed. */
if (!defined('ABSPATH')) { exit; }
function gb_cleaner_preview_context() {
    if (!isset($_GET['gb_preview_cleaner'])) { return null; }
    if (!current_user_can('manage_options')) { wp_die('Administrator access required.', '', ['response'=>403]); }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { wp_die('Cleaner previews are read-only.', '', ['response'=>405]); }
    $id = absint($_GET['gb_preview_cleaner']);
    $profile = get_post($id);
    if (!$profile || $profile->post_type !== 'gb_cleaner' || !in_array($profile->post_status, ['draft','pending','publish'], true)) {
        wp_die('Choose an available cleaner profile.', '', ['response'=>404]);
    }
    $user = get_user_by('id', (int)$profile->post_author);
    if (!$user) { wp_die('This profile has no linked account.', '', ['response'=>404]); }
    nocache_headers();
    return ['id'=>$id, 'user'=>$user];
}
function gb_cleaner_preview_link($url, $preview) {
    if (!$preview) { return $url; }
    $path = trim((string)parse_url($url, PHP_URL_PATH), '/');
    if (in_array($path, ['cleaner-dashboard','edit-profile','verify-profile'], true)) {
        return add_query_arg('gb_preview_cleaner', $preview['id'], $url);
    }
    return '#gb-preview-notice';
}
function gb_cleaner_preview_toolbar($preview = null) {
    if (!current_user_can('manage_options')) { return; }
    $profiles = get_posts(['post_type'=>'gb_cleaner', 'post_status'=>['publish','pending','draft'], 'posts_per_page'=>-1, 'orderby'=>'title', 'order'=>'ASC', 'suppress_filters'=>true]);
    ?>
    <aside id="gb-preview-notice" style="padding:18px 24px; background:#fffbeb; border-bottom:1px solid #fde68a; color:#78350f;">
        <strong>Admin only · Cleaner preview</strong>
        <p style="margin:6px 0 12px;">View the dashboard, profile editor and verification form as a selected cleaner. This preview is read-only; messages, payments and other actions are unavailable.</p>
        <form method="get" action="<?php echo esc_url(home_url('/cleaner-dashboard/')); ?>" style="display:flex; flex-wrap:wrap; gap:10px; align-items:center;">
            <label for="gb-preview-select">Cleaner</label>
            <select id="gb-preview-select" name="gb_preview_cleaner" required style="max-width:100%; padding:8px;">
                <option value="">Choose a cleaner</option>
                <?php foreach ($profiles as $profile): ?>
                    <option value="<?php echo (int)$profile->ID; ?>" <?php selected($preview ? $preview['id'] : 0, $profile->ID); ?>><?php echo esc_html($profile->post_title); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="gb-btn gb-btn-primary">Preview cleaner</button>
            <?php if ($preview): ?><a href="<?php echo esc_url(add_query_arg('gb_preview_cleaner', $preview['id'], home_url('/cleaner-dashboard/'))); ?>">Preview dashboard</a><?php endif; ?>
            <a href="<?php echo esc_url(home_url('/manager-dashboard/')); ?>">Exit to Manager</a>
        </form>
    </aside>
    <?php
}
