<?php
/**
 * Tab Content: Support Helpdesk
 * Synced with tab-bookings.php Table UI
 * Integrated with tab-support.php Filtering & Search
 */

// 1. GET FILTER PARAMETERS
$status_filter = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : 'active';
if (!in_array($status_filter, ['active', 'resolved', 'spam'], true)) {
    $status_filter = 'active';
}
$search_query = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
$orderby = isset($_GET['sort']) ? sanitize_text_field($_GET['sort']) : 'date_desc';

// Page size, so a large spam backlog can be selected and cleared in few passes.
$allowed_per_page = [20, 50, 100, 200];
$per_page = isset($_GET['per_page']) ? intval($_GET['per_page']) : 20;
if (!in_array($per_page, $allowed_per_page, true)) {
    $per_page = 20;
}

// Where bulk actions should return to.
$gb_hd_redirect = add_query_arg(
    ['tab' => 'helpdesk', 'status' => $status_filter, 'per_page' => $per_page],
    home_url('/manager-dashboard')
);

// Result notice from a bulk action.
$gb_bulk_msg = isset($_GET['msg']) ? sanitize_key(wp_unslash($_GET['msg'])) : '';
$gb_bulk_n   = isset($_GET['n']) ? intval($_GET['n']) : 0;

// 2. HANDLE RESOLVE ACTION
if (isset($_POST['gb_resolve_ticket'])) {
    $ticket_id_to_resolve = intval($_POST['ticket_id']);
    if (
        !empty($_POST['gb_helpdesk_nonce']) &&
        wp_verify_nonce($_POST['gb_helpdesk_nonce'], 'gb_helpdesk_resolve_' . $ticket_id_to_resolve) &&
        get_post_type($ticket_id_to_resolve) === 'gb_message'
    ) {
        update_post_meta($ticket_id_to_resolve, '_gb_helpdesk_status', 'resolved');
        echo '<div style="background:#dcfce7; border:1px solid #166534; color:#166534; padding:15px; border-radius:12px; margin-bottom:25px; font-weight:700; font-size:14px;">✅ Ticket marked as resolved.</div>';
    } else {
        echo '<div style="background:#fee2e2; border:1px solid #991b1b; color:#991b1b; padding:15px; border-radius:12px; margin-bottom:25px; font-weight:700; font-size:14px;">Security validation failed.</div>';
    }
}
?>

<style>
    /* --- SYNCED STYLES FROM TAB-BOOKINGS.PHP & TAB-SUPPORT.PHP --- */
    .gb-helpdesk-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .gb-helpdesk-table th { text-align: left; padding: 12px 15px; border-bottom: 2px solid #f1f5f9; color: #64748b; text-transform: uppercase; font-size: 10px; letter-spacing: 0.5px; }
    .gb-helpdesk-table td { padding: 15px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }

    /* Keep the action buttons fully visible: the select column added width, so
       the card scrolls instead of clipping, dates stay on one line, and the
       Actions column is never squeezed or cut off. */
    .gb-helpdesk-table { min-width: 900px; }
    .gb-helpdesk-table td:first-child, .gb-helpdesk-table th:first-child { width: 36px; padding-left: 12px; padding-right: 0; }
    .gb-helpdesk-table td:nth-child(2) { white-space: nowrap; }
    .gb-helpdesk-table td:last-child, .gb-helpdesk-table th:last-child { white-space: nowrap; padding-right: 20px; }
    
    

    
    .gb-hd-preview { color:#64748b; font-size:12px; line-height:1.4; max-width: 350px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .gb-main:not(.gb-tab-overview) .gb-btn-small-os.gb-btn-reply { background: #2e7d32 !important; color: #fff !important; border-color: #2e7d32 !important; }
    @media (max-width: 720px) { .gb-hd-preview { max-width: none; white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; } }
    .gb-modal-overlay { display:none; position:fixed; inset:0; background:rgba(15,23,42,0.8); z-index:99999; align-items:center; justify-content:center; padding:20px; text-align:left; backdrop-filter: blur(4px); }
</style>

<?php $gb_hd_counts = gb_helpdesk_ticket_counts(); ?>
<?php gb_os_header_open('Helpdesk', ['eyebrow' => 'Messages', 'sub_html' => esc_html('Messages sent to the team through the contact form. Open one to read it and reply: replying resolves the ticket. Every message, including those to cleaners, is in') . ' <a href="?tab=support">' . esc_html('Inbox') . '</a>.']); ?>
    <div style="display:flex; gap:10px;">
        <a href="?tab=helpdesk&status=active&per_page=<?php echo (int) $per_page; ?>" class="btn-os <?php echo $status_filter == 'active' ? 'active' : ''; ?>">Active (<?php echo (int) $gb_hd_counts['active']; ?>)</a>
        <a href="?tab=helpdesk&status=resolved&per_page=<?php echo (int) $per_page; ?>" class="btn-os <?php echo $status_filter == 'resolved' ? 'active' : ''; ?>">Resolved (<?php echo (int) $gb_hd_counts['resolved']; ?>)</a>
        <a href="?tab=helpdesk&status=spam&per_page=<?php echo (int) $per_page; ?>" class="btn-os <?php echo $status_filter == 'spam' ? 'active' : ''; ?>" style="<?php echo $status_filter == 'spam' ? 'background:#991b1b; border-color:#991b1b;' : ''; ?>">Spam (<?php echo (int) $gb_hd_counts['spam']; ?>)</a>
    </div>
</div>

<?php if ($gb_bulk_msg === 'ticket_resolved'): ?>
    <div style="background:#f0fdf4; border:1px solid #dcfce7; color:#166534; padding:14px 16px; border-radius:12px; margin-bottom:20px; font-weight:600;">Ticket resolved. It no longer counts in Needs you.</div>
<?php elseif ($gb_bulk_msg === 'ticket_reopened'): ?>
    <div style="background:#fffbeb; border:1px solid #fde68a; color:#92400e; padding:14px 16px; border-radius:12px; margin-bottom:20px; font-weight:600;">Ticket reopened.</div>
<?php elseif ($gb_bulk_msg === 'bulk_deleted'): ?>
    <div style="background:#fef2f2; border:1px solid #fee2e2; color:#991b1b; padding:14px 16px; border-radius:12px; margin-bottom:20px; font-weight:600;">🗑️ Deleted <?php echo (int) $gb_bulk_n; ?> message<?php echo $gb_bulk_n === 1 ? '' : 's'; ?>.</div>
<?php elseif ($gb_bulk_msg === 'spam_scanned'): ?>
    <div style="background:#fffbeb; border:1px solid #fde68a; color:#92400e; padding:14px 16px; border-radius:12px; margin-bottom:20px; font-weight:600;">Flagged <?php echo (int) $gb_bulk_n; ?> existing message<?php echo $gb_bulk_n === 1 ? '' : 's'; ?> as spam. Review them under <strong>Spam</strong>, then delete.</div>
<?php elseif ($gb_bulk_msg === 'spam_purged'): ?>
    <div style="background:#f0fdf4; border:1px solid #dcfce7; color:#166534; padding:14px 16px; border-radius:12px; margin-bottom:20px; font-weight:600;">✅ Permanently deleted <?php echo (int) $gb_bulk_n; ?> spam message<?php echo $gb_bulk_n === 1 ? '' : 's'; ?>.</div>
<?php endif; ?>

<div style="display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-bottom:18px;">
    <form method="post" style="margin:0;">
        <input type="hidden" name="gb_bulk_action" value="scan_spam">
        <input type="hidden" name="gb_bulk_redirect" value="<?php echo esc_url($gb_hd_redirect); ?>">
        <?php wp_nonce_field('gb_bulk_messages', 'gb_bulk_nonce'); ?>
        <button type="submit" class="gb-btn-small-os" title="Score existing messages and flag the junk so you can review and clear it">🔎 Scan existing messages for spam</button>
    </form>
    <?php if ($status_filter === 'spam'): ?>
    <form method="post" style="margin:0;" onsubmit="return confirm('Permanently delete ALL messages flagged as spam? This cannot be undone.');">
        <input type="hidden" name="gb_bulk_action" value="purge_spam">
        <input type="hidden" name="gb_bulk_redirect" value="<?php echo esc_url($gb_hd_redirect); ?>">
        <?php wp_nonce_field('gb_bulk_messages', 'gb_bulk_nonce'); ?>
        <button type="submit" class="gb-btn-small-os" style="color:#991b1b; border-color:#fecaca;">🗑️ Delete ALL spam</button>
    </form>
    <?php endif; ?>
    <span style="color:#64748b; font-size:12px;">Show:</span>
    <?php foreach ($allowed_per_page as $pp): ?>
        <a href="?tab=helpdesk&status=<?php echo esc_attr($status_filter); ?>&per_page=<?php echo (int) $pp; ?>" class="btn-os <?php echo $per_page === $pp ? 'active' : ''; ?>" style="padding:6px 12px;"><?php echo (int) $pp; ?></a>
    <?php endforeach; ?>
</div>

<div class="gb-filter-bar">
    <form method="get" style="display:flex; flex-wrap:wrap; gap:12px; width:100%; align-items:center;">
        <input type="hidden" name="tab" value="helpdesk">
        <input type="hidden" name="status" value="<?php echo esc_attr($status_filter); ?>">
        
        <div class="gb-search-container">
            <span class="dashicons dashicons-search"></span>
            <input type="search" name="s" class="gb-search-input" value="<?php echo esc_attr($search_query); ?>" placeholder="Search subject or sender..." aria-label="Search tickets">
        </div>
        
        <select name="sort" class="gb-input" aria-label="Order" style="width:160px; padding:10px; border-radius:8px; border:1px solid #e2e8f0;">
            <option value="date_desc" <?php selected($orderby, 'date_desc'); ?>>Newest First</option>
            <option value="date_asc" <?php selected($orderby, 'date_asc'); ?>>Oldest First</option>
        </select>
        
        <button type="submit" class="gb-btn-small-os" style="background:#0f172a; color:white; border:none; padding:11px 20px;">Apply</button>
        <?php if($search_query): ?>
            <a href="?tab=helpdesk&status=<?php echo $status_filter; ?>" class="gb-btn-small-os">Clear</a>
        <?php endif; ?>
    </form>
</div>

<?php // Bulk form lives OUTSIDE the table: rows contain their own <form> elements
      // (Resolve), and nesting forms is invalid HTML. Checkboxes join this form
      // via the HTML5 form="" attribute instead. ?>
<form method="post" id="gb-hd-bulk" style="margin:0;" onsubmit="return gbHdConfirmDelete();">
    <input type="hidden" name="gb_bulk_action" value="delete_messages">
    <input type="hidden" name="gb_bulk_redirect" value="<?php echo esc_url($gb_hd_redirect); ?>">
    <?php wp_nonce_field('gb_bulk_messages', 'gb_bulk_nonce'); ?>
    <?php // Only shown once at least one ticket is ticked. ?>
    <div class="gb-bulk-bar" hidden style="display:flex; align-items:center; gap:12px; margin-bottom:14px;">
        <button type="submit" class="gb-btn-small-os" style="color:#991b1b; border-color:#fecaca;">🗑️ Delete selected</button>
        <span id="gb-hd-count" style="color:#64748b; font-size:12px;">0 selected</span>
    </div>
</form>

<div class="gb-card" style="padding:0; overflow-x:auto; background: white; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02);">
    <table class="gb-helpdesk-table gb-table-cards">
        <thead>
            <tr>
                <th style="width:36px;"><input type="checkbox" id="gb-hd-select-all" title="Select all on this page" aria-label="Select all tickets on this page" style="width:16px; height:16px; cursor:pointer;"></th>
                <th>Received</th>
                <th>Sender</th>
                <th>Subject & Preview</th>
                <th style="text-align:right;">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $args = [
                'post_type' => 'gb_message',
                'post_status' => 'publish',
                'posts_per_page' => -1,
                'fields' => 'ids',
                'orderby' => 'date',
                'order' => ($orderby == 'date_asc') ? 'ASC' : 'DESC',
                'meta_query' => [
                    ['key' => '_gb_is_helpdesk', 'value' => '1'],
                ],
            ];
            if ($search_query) {
                $args['s'] = $search_query;
            }
            /*
             * Sorted into Active, Resolved and Spam by the same rule as the
             * counts above and the Needs you panel (gb_helpdesk_ticket_bucket),
             * so a ticket answered from its message page is Resolved here too.
             */
            $gb_hd_ids = array_slice(array_values(array_filter((array) get_posts($args), static function ($id) use ($status_filter) {
                return gb_helpdesk_ticket_bucket($id) === $status_filter;
            })), 0, $per_page);

            if ($gb_hd_ids): foreach ($gb_hd_ids as $ticket_id):
                $sender_name = get_post_meta($ticket_id, '_gb_sender_name', true);
                $sender_email = get_post_meta($ticket_id, '_gb_sender_email', true);
                $content = (string) get_post_field('post_content', $ticket_id);
                $gb_open_url = '?tab=support&action=view_message&id=' . (int) $ticket_id . '&from=helpdesk';
                $gb_replied = trim((string) get_post_meta($ticket_id, '_gb_responded_date', true)) !== '';
                ?>
                <tr>
                    <td class="gb-cell-hide">
                        <input type="checkbox" class="gb-hd-cb" form="gb-hd-bulk" name="message_ids[]" value="<?php echo (int) $ticket_id; ?>" aria-label="<?php echo esc_attr('Select ticket from ' . ($sender_name ?: $sender_email)); ?>" style="width:16px; height:16px; cursor:pointer;">
                    </td>
                    <td data-label="Received">
                        <div style="font-weight:700; color:#1b5e20; white-space:nowrap;"><?php echo esc_html(gb_os_post_date($ticket_id)); ?></div>
                        <div style="color:#64748b; font-size:11px;"><?php echo esc_html(date_i18n('g:ia', strtotime((string) get_post_field('post_date', $ticket_id)))); ?></div>
                    </td>
                    <td class="gb-cell-main">
                        <div style="font-weight:700; color: #0f172a;"><?php echo esc_html($sender_name); ?></div>
                        <div style="color:#64748b; font-size:12px;"><?php echo esc_html($sender_email); ?></div>
                    </td>
                    <td>
                        <div style="font-weight:700; color:#334155; margin-bottom: 4px;"><?php echo esc_html(get_the_title($ticket_id)); ?></div>
                        <div class="gb-hd-preview"><?php echo esc_html(wp_strip_all_tags($content)); ?></div>
                        <?php if ($status_filter === 'resolved'): ?>
                            <span class="<?php echo $gb_replied ? 'pill-active' : 'pill-trial'; ?>" style="display:inline-block; margin-top:6px; <?php echo $gb_replied ? '' : 'background:#f1f5f9; color:#475569;'; ?>"><?php echo $gb_replied ? 'Replied' : 'Resolved without a reply'; ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="gb-cell-actions" style="text-align:right;">
                        <div style="display:flex; gap:8px; align-items:center; justify-content:flex-end;">
                            <a href="<?php echo esc_attr($gb_open_url); ?>" class="gb-btn-small-os gb-btn-reply">Open and reply</a>
                            <?php if ($status_filter === 'active'): ?>
                                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['tab' => 'helpdesk', 'action' => 'resolve_ticket', 'id' => $ticket_id], home_url('/manager-dashboard')), 'gb_manager_action_resolve_ticket_' . $ticket_id)); ?>" class="gb-btn-small-os">Resolve</a>
                            <?php elseif ($status_filter === 'resolved'): ?>
                                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['tab' => 'helpdesk', 'action' => 'reopen_ticket', 'id' => $ticket_id, 'status' => 'resolved'], home_url('/manager-dashboard')), 'gb_manager_action_reopen_ticket_' . $ticket_id)); ?>" class="gb-btn-small-os">Reopen</a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; else : ?>
                <tr>
                    <td colspan="5" class="gb-table-empty">No tickets here.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<script>
(function () {
    var selectAll = document.getElementById('gb-hd-select-all');
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.gb-hd-cb'));
    var counter = document.getElementById('gb-hd-count');
    var bar = document.querySelector('#gb-hd-bulk .gb-bulk-bar');
    if (!boxes.length && selectAll) { selectAll.hidden = true; }

    function refresh() {
        var n = boxes.filter(function (b) { return b.checked; }).length;
        if (counter) { counter.textContent = n + ' selected'; }
        if (bar) { bar.hidden = n === 0; }
        if (selectAll) {
            selectAll.checked = (n > 0 && n === boxes.length);
            selectAll.indeterminate = (n > 0 && n < boxes.length);
        }
    }

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            boxes.forEach(function (b) { b.checked = selectAll.checked; });
            refresh();
        });
    }
    boxes.forEach(function (b) { b.addEventListener('change', refresh); });
    refresh();

    window.gbHdConfirmDelete = function () {
        var n = boxes.filter(function (b) { return b.checked; }).length;
        if (n === 0) { alert('Select at least one message to delete.'); return false; }
        return confirm('Permanently delete ' + n + ' message' + (n === 1 ? '' : 's') + '? This cannot be undone.');
    };
})();

</script>
