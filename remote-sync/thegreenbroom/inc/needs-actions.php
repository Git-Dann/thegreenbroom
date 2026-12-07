<?php
if (!defined('ABSPATH')) { exit; }

function gb_needs_can_manage() {
    $user = wp_get_current_user();
    return current_user_can('manage_options') || in_array('gb_manager', (array) $user->roles, true);
}

/** Short database-backed mutex: serialises state changes across staff and tabs. */
function gb_needs_lock() {
    $name = 'gb_needs_action_lock';
    $token = time() . ':' . bin2hex(random_bytes(16));
    if (add_option($name, $token, '', false)) { return $token; }
    $old = get_option($name);
    if (is_string($old) && (int) $old < time() - 120) {
        global $wpdb;
        // Compare-and-delete: never remove a replacement lock acquired by another request.
        $wpdb->delete($wpdb->options, ['option_name'=>$name, 'option_value'=>$old]);
        wp_cache_delete($name, 'options');
        if (add_option($name, $token, '', false)) { return $token; }
    }
    return false;
}
function gb_needs_unlock($token) {
    global $wpdb;
    $wpdb->delete($wpdb->options, ['option_name'=>'gb_needs_action_lock', 'option_value'=>$token]);
    wp_cache_delete('gb_needs_action_lock', 'options');
}

function gb_needs_log($action, $item = []) {
    $history = (array) get_option('gb_needs_history', []);
    $history[] = ['at'=>time(), 'user'=>get_current_user_id(), 'action'=>$action,
        'label'=>trim(($item['who'] ?? '') . ' ' . ($item['what'] ?? 'Your hidden alerts'))];
    update_option('gb_needs_history', array_slice($history, -100), false);
}

/** Nonce is checked by the controller; permission and current revision are checked here too. */
function gb_needs_act($action, $key = '') {
    if (!gb_needs_can_manage()) { return ['status'=>'forbidden']; }
    if (!in_array($action, ['dismiss','view','snooze','claim','release','photo','restore'], true)) { return ['status'=>'invalid']; }
    $lock = gb_needs_lock();
    if (!$lock) { return ['status'=>'busy']; }
    try {
        $uid = get_current_user_id();
        if ($action === 'restore') {
            $changed = get_user_meta($uid, '_gb_needs_dismissed', true) || get_user_meta($uid, '_gb_needs_snoozed', true);
            delete_user_meta($uid, '_gb_needs_dismissed');
            delete_user_meta($uid, '_gb_needs_snoozed');
            if ($changed) { gb_needs_log('restored'); }
            return ['status'=>'restored'];
        }
        $items = gb_manager_todo_items(true);
        $item = null;
        foreach ($items as $candidate) {
            if (hash_equals($candidate['key'], (string) $key)) { $item = $candidate; break; }
        }
        // A stale form must never acknowledge a newer revision, or a completed item.
        if (!$item) { return ['status'=>'stale']; }
        if ($action === 'view' && $item['group'] !== 'waiting') { return ['status'=>'invalid']; }
        if ($action === 'photo') {
            if (empty($item['seen'])) { return ['status'=>'invalid']; }
            if (!delete_post_meta($item['seen'], '_gb_photo_new', $item['revision'])) { return ['status'=>'stale']; }
            gb_needs_log('photo checked', $item);
        } elseif ($action === 'claim' || $action === 'release') {
            $claims = (array) get_option('gb_needs_claims', []);
            $active = array_column($items, 'identity');
            $claims = array_intersect_key($claims, array_flip($active));
            $owner = (int) ($claims[$item['identity']] ?? 0);
            if ($owner && $owner !== $uid && !($action === 'release' && current_user_can('manage_options'))) { return ['status'=>'owned']; }
            if ($action === 'claim' && !$owner) {
                $claims[$item['identity']] = $uid;
                gb_needs_log('taken ownership', $item);
            } elseif ($action === 'release' && $owner) {
                unset($claims[$item['identity']]);
                gb_needs_log('released ownership', $item);
            }
            update_option('gb_needs_claims', $claims, false);
        } else {
            $field = $action === 'snooze' ? '_gb_needs_snoozed' : '_gb_needs_dismissed';
            $state = (array) get_user_meta($uid, $field, true);
            $already = isset($state[$key]) && ($action !== 'snooze' || $state[$key] > time());
            if (!$already) {
                $state[$key] = $action === 'snooze' ? time() + DAY_IN_SECONDS : time();
                update_user_meta($uid, $field, array_slice($state, -500, null, true));
                gb_needs_log($action === 'snooze' ? 'snoozed for 24 hours' : ($action === 'view' ? 'viewed waiting list' : 'dismissed'), $item);
            }
        }
        return ['status'=>'saved', 'url'=>$action === 'view' ? $item['url'] : ''];
    } finally { gb_needs_unlock($lock); }
}
