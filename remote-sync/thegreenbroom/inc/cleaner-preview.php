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
    // Every page linked from the cleaner dashboard can be previewed. Anything
    // else (the public site, Stripe) is out of bounds while previewing.
    if (in_array($path, ['cleaner-dashboard','edit-profile','verify-profile','schedule','inbox','settings','contact-support'], true)) {
        $fragment = (string)parse_url($url, PHP_URL_FRAGMENT);
        $url = add_query_arg('gb_preview_cleaner', $preview['id'], preg_replace('/#.*$/', '', $url));
        return $fragment !== '' ? $url . '#' . $fragment : $url;
    }
    return '#gb-preview-notice';
}
/**
 * The green header shared by every page that opens from the cleaner
 * dashboard: a way back, the page title and one line on what it is for.
 */
function gb_cleaner_page_hero($title, $subtitle = '', $preview = null) {
    ?>
    <div class="gb-hero-sm">
        <div class="gb-container">
            <a class="gb-subpage-back" href="<?php echo esc_url(gb_cleaner_preview_link(home_url('/cleaner-dashboard/'), $preview)); ?>">&larr; Back to dashboard</a>
            <h1><?php echo esc_html($title); ?></h1>
            <?php if ($subtitle !== ''): ?><p><?php echo esc_html($subtitle); ?></p><?php endif; ?>
        </div>
    </div>
    <?php
}

/**
 * The cleaner profile a page should show: the one being previewed, or the
 * signed-in cleaner's own. Returns [user, profile id] (id 0 if none).
 */
function gb_cleaner_page_subject($preview) {
    $user = $preview ? $preview['user'] : wp_get_current_user();
    $ids = get_posts([
        'post_type' => 'gb_cleaner', 'p' => $preview ? $preview['id'] : 0,
        'author' => $user->ID, 'posts_per_page' => 1, 'fields' => 'ids',
        'post_status' => ['publish', 'pending', 'draft'],
    ]);
    return [$user, $ids ? (int)$ids[0] : 0];
}

function gb_cleaner_preview_toolbar($preview = null) {
    if (!current_user_can('manage_options')) { return; }
    $profiles = get_posts(['post_type'=>'gb_cleaner', 'post_status'=>['publish','pending','draft'], 'posts_per_page'=>-1, 'orderby'=>'title', 'order'=>'ASC', 'suppress_filters'=>true]);
    ?>
    <style>
        #gb-preview-notice { padding:16px 24px; background:#f8fafc; border-bottom:1px solid #e2e8f0; color:#334155; font-size:14px; line-height:1.5; }
        #gb-preview-notice p { margin:4px 0 12px; font-size:13px; color:#64748b; }
        #gb-preview-notice form { display:flex; flex-wrap:wrap; gap:10px; align-items:center; margin:0; }
        #gb-preview-notice label { margin:0; font-size:13px; font-weight:600; }
        #gb-preview-notice select { appearance:none; -webkit-appearance:none; box-sizing:border-box; width:280px; max-width:100%; min-width:0; height:40px; margin:0; padding:0 38px 0 12px; border:1px solid #cbd5e1; border-radius:8px; background:#fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364758b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E") no-repeat right 12px center; color:#0f172a; font:inherit; font-size:14px; text-overflow:ellipsis; cursor:pointer; }
        #gb-preview-notice select:hover { border-color:#94a3b8; }
        #gb-preview-notice select:focus-visible, #gb-preview-notice button:focus-visible { outline:2px solid #166534; outline-offset:3px; }
        #gb-preview-notice button { height:40px; min-height:0; padding:0 16px; border:0; border-radius:8px; font:inherit; font-size:14px; font-weight:600; line-height:40px; white-space:nowrap; }
        #gb-preview-notice a { font-size:13px; font-weight:600; color:#166534; padding:8px 4px; }
        @media(max-width:600px) { #gb-preview-notice { padding:16px; } #gb-preview-notice label { width:100%; } #gb-preview-notice select { flex:1 1 180px; width:auto; font-size:16px; } }
    </style>
    <aside id="gb-preview-notice">
        <strong>Admin only · Cleaner preview</strong>
        <p>Read-only preview. Changes, messages and payments are disabled.</p>
        <form method="get" action="<?php echo esc_url(home_url('/cleaner-dashboard/')); ?>">
            <label for="gb-preview-select">Cleaner</label>
            <select id="gb-preview-select" name="gb_preview_cleaner" required>
                <option value="">Choose a cleaner</option>
                <?php foreach ($profiles as $profile): ?>
                    <option value="<?php echo (int)$profile->ID; ?>" <?php selected($preview ? $preview['id'] : 0, $profile->ID); ?>><?php echo esc_html($profile->post_title); ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="gb-btn gb-btn-primary">Preview</button>
            <?php if ($preview): ?><a href="<?php echo esc_url(add_query_arg('gb_preview_cleaner', $preview['id'], home_url('/cleaner-dashboard/'))); ?>">Preview dashboard</a><?php endif; ?>
            <a href="<?php echo esc_url(home_url('/manager-dashboard/')); ?>">Exit to Manager</a>
        </form>
    </aside>
    <?php
}
