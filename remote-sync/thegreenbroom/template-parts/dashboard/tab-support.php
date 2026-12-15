<?php 
$action = isset($_GET['action']) ? $_GET['action'] : ''; 
$cleaner_id_filter = isset($_GET['cleaner_id']) ? intval($_GET['cleaner_id']) : 0;
$search_query = isset($_GET['s']) ? sanitize_text_field($_GET['s']) : '';
$orderby = isset($_GET['sort']) ? sanitize_text_field($_GET['sort']) : 'date_desc';
$view = (isset($_GET['view']) && $_GET['view'] === 'archived') ? 'archived' : 'inbox';
?>

<style>
    /* Green OS Support Styling */
    .gb-support-header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 24px; }
    .gb-support-grid { display: grid; grid-template-columns: 1fr 340px; gap: 30px; align-items: start; }
    
    /* Filtering Bar */
    
    /* Inbox Table */
    .gb-support-table { width: 100%; border-collapse: collapse; background: white; border-radius: 12px; overflow: hidden; border: 1px solid #e2e8f0; }
    .gb-support-table th { text-align: left; padding: 15px; background: #f8fafc; color: #64748b; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #e2e8f0; }
    .gb-support-table td { padding: 20px 15px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }

    /* Action Buttons - Synced with Blog */
    .gb-btn-reply { background: #2e7d32 !important; color: white !important; border: none !important; }

    /* Avatar & Status */
    .gb-avatar-circle { width: 36px; height: 36px; background: #f1f5f9; border-radius: 50%; color: #64748b; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 13px; }
    .status-badge { font-size: 10px; padding: 4px 8px; border-radius: 4px; font-weight: 800; text-transform: uppercase; }

    /* Same anti-clipping rules as the Helpdesk table. */
    .gb-booking-table td:first-child, .gb-booking-table th:first-child { width: 36px; padding-left: 12px; padding-right: 0; }
    .gb-booking-table td:last-child, .gb-booking-table th:last-child { white-space: nowrap; padding-right: 20px; }
</style>

<?php if ($action == 'view_message' && isset($_GET['id'])): 
    $mid = intval($_GET['id']);
    $msg_post = get_post($mid);
    if (!$msg_post || $msg_post->post_type !== 'gb_message') {
        echo '<div class="gb-card">Message not found.</div>';
        return;
    }
    $related_cleaner_id = get_post_meta($mid, '_gb_related_cleaner', true);
    $is_helpdesk_msg = get_post_meta($mid, '_gb_is_helpdesk', true) === '1';
    if ($related_cleaner_id && get_post_type($related_cleaner_id) === 'gb_cleaner') {
        $related_cleaner_name = get_the_title($related_cleaner_id);
    } elseif ($is_helpdesk_msg) {
        $related_cleaner_name = 'The team (Helpdesk)';
    } else {
        $related_cleaner_name = 'General Inquiry';
    }
    $sender_email = get_post_meta($mid, '_gb_sender_email', true) ?: 'Guest';
    $sender_name = get_post_meta($mid, '_gb_sender_name', true) ?: 'Unknown Sender';
    $responded_date = get_post_meta($mid, '_gb_responded_date', true);
    $existing_reply = get_post_meta($mid, '_gb_reply_body', true);
    $reply_notice = isset($_GET['msg']) ? sanitize_key(wp_unslash($_GET['msg'])) : '';
    // Opened from Helpdesk: the way back goes there, and so does the reply.
    $gb_from_helpdesk = isset($_GET['from']) && $_GET['from'] === 'helpdesk';
    $gb_state = function_exists('gb_message_state') ? gb_message_state($mid) : ($responded_date ? 'replied' : 'waiting');
    $gb_msg_url = home_url('/manager-dashboard?tab=support&action=view_message&id=' . (int) $mid . ($gb_from_helpdesk ? '&from=helpdesk' : ''));
    $gb_ticket_link = function ($do) use ($mid, $gb_from_helpdesk) {
        return wp_nonce_url(add_query_arg(array_filter(['tab' => 'support', 'action' => $do, 'id' => $mid, 'back' => 'message', 'from' => $gb_from_helpdesk ? 'helpdesk' : '']), home_url('/manager-dashboard')), 'gb_manager_action_' . $do . '_' . $mid);
    };
?>
    <?php if ($reply_notice === 'reply_sent'): ?>
        <div class="gb-card" style="margin-bottom:20px; background:#f0fdf4; border-color:#dcfce7; color:#166534; padding:15px;">✅ Reply sent and marked as replied<?php echo $is_helpdesk_msg ? '. The Helpdesk ticket is resolved too' : ''; ?>.</div>
    <?php elseif ($reply_notice === 'replied'): ?>
        <div class="gb-card" style="margin-bottom:20px; background:#f0fdf4; border-color:#dcfce7; color:#166534; padding:15px;">✅ Message marked as replied.</div>
    <?php elseif ($reply_notice === 'reply_queued'): ?>
        <div class="gb-card" style="margin-bottom:20px; background:#fffbeb; border-color:#fde68a; color:#92400e; padding:15px;">Reply saved and marked as replied. The email service did not take it just now, so it is queued and will be retried automatically. There is no need to send it again.</div>
    <?php elseif ($reply_notice === 'reply_expired'): ?>
        <div class="gb-card" style="margin-bottom:20px; background:#fffbeb; border-color:#fde68a; color:#92400e; padding:15px;">That form had timed out, so nothing was sent. Your reply is back in the box below: press Send again.</div>
    <?php elseif ($reply_notice === 'replied_nomail'): ?>
        <div class="gb-card" style="margin-bottom:20px; background:#fffbeb; border-color:#fde68a; color:#92400e; padding:15px;">Message marked as replied, but the email could not be sent (no valid sender email, or mail is not configured yet). Your reply is saved below.</div>
    <?php elseif ($reply_notice === 'ticket_resolved'): ?>
        <div class="gb-card" style="margin-bottom:20px; background:#f0fdf4; border-color:#dcfce7; color:#166534; padding:15px;">Ticket resolved. It no longer counts in Needs you.</div>
    <?php elseif ($reply_notice === 'ticket_reopened'): ?>
        <div class="gb-card" style="margin-bottom:20px; background:#fffbeb; border-color:#fde68a; color:#92400e; padding:15px;">Ticket reopened. It is back in Helpdesk and Needs you.</div>
    <?php elseif ($reply_notice === 'reply_error'): ?>
        <div class="gb-card" style="margin-bottom:20px; background:#fef2f2; border-color:#fee2e2; color:#991b1b; padding:15px;">Could not send that reply. Please add a message and try again.</div>
    <?php endif; ?>
    <?php gb_os_header_open('Message', $gb_from_helpdesk ? ['back' => '?tab=helpdesk', 'back_label' => 'Back to Helpdesk', 'sub' => 'Read the ticket and reply. Replying resolves it.'] : ['back' => '?tab=support', 'back_label' => 'Back to Inbox', 'sub' => $is_helpdesk_msg ? 'A Helpdesk ticket. Read it and reply; replying resolves it.' : 'Read the message and reply.']); ?>
        <div style="display:flex; gap:12px; flex-wrap:wrap;">
            <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'delete_message', 'id' => $mid]), 'gb_manager_action_delete_message_' . $mid)); ?>" class="gb-btn-small-os" style="color:#ef4444;" onclick="return confirm('Delete this message?');">Delete</a>
            <?php if ($is_helpdesk_msg): ?>
                <?php if ($gb_state === 'waiting'): ?>
                    <a href="<?php echo esc_url($gb_ticket_link('resolve_ticket')); ?>" class="gb-btn-small-os">Resolve without replying</a>
                <?php else: ?>
                    <a href="<?php echo esc_url($gb_ticket_link('reopen_ticket')); ?>" class="gb-btn-small-os">Reopen ticket</a>
                <?php endif; ?>
            <?php elseif(!$responded_date): ?>
                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'mark_replied', 'id' => $mid]), 'gb_manager_action_mark_replied_' . $mid)); ?>" class="gb-btn-small-os">Mark replied</a>
            <?php endif; ?>
            <?php if (get_post_meta($mid, '_gb_archived', true)): ?>
                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'unarchive_message', 'id' => $mid], home_url('/manager-dashboard')), 'gb_manager_action_unarchive_message_' . $mid)); ?>" class="gb-btn-small-os">Restore</a>
            <?php else: ?>
                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'archive_message', 'id' => $mid], home_url('/manager-dashboard')), 'gb_manager_action_archive_message_' . $mid)); ?>" class="gb-btn-small-os">Archive</a>
            <?php endif; ?>
        </div>
    </div>

    <div class="gb-support-grid">
        <div class="gb-card" style="padding:30px;">
            <h3 style="margin-top:0; font-size:20px; font-weight:800; color:#0f172a; border-bottom:1px solid #f1f5f9; padding-bottom:15px; margin-bottom:20px;">
                <?php echo get_the_title($mid); ?>
            </h3>
            <div style="font-size:15px; line-height:1.7; color:#334155; white-space: pre-wrap;">
                <?php echo esc_html($msg_post->post_content); ?>
            </div>
        </div>

        <div class="gb-card" style="padding:25px;">
            <label class="gb-label">Message Information</label>
            <div style="margin:20px 0;">
                <div style="font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; margin-bottom:5px;">Status</div>
                <?php if ($gb_state === 'replied'): ?>
                    <span class="status-badge" style="background:#dcfce7; color:#166534;">Replied <?php echo esc_html(gb_os_date($responded_date)); ?></span>
                <?php elseif ($gb_state === 'resolved'): ?>
                    <span class="status-badge" style="background:#f1f5f9; color:#475569;">Resolved</span>
                <?php else: ?>
                    <span class="status-badge" style="background:#fff7ed; color:#9a3412;">Waiting for a reply</span>
                <?php endif; ?>
                <?php if ($is_helpdesk_msg): ?>
                    <div style="margin-top:8px; font-size:12.5px; color:#64748b;">Helpdesk ticket. <a href="?tab=helpdesk" style="color:#2e7d32; font-weight:700;">See all tickets</a></div>
                <?php endif; ?>
            </div>
            <div style="margin-bottom:20px;">
                <div style="font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; margin-bottom:5px;">Received</div>
                <div style="font-weight:700; color:#0f172a; font-size:14px;"><?php echo esc_html(gb_os_post_date($mid, true)); ?></div>
            </div>
            <div style="margin-bottom:20px;">
                <div style="font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; margin-bottom:5px;">Sender</div>
                <div style="display:flex; align-items:center; gap:10px;">
                    <div class="gb-avatar-circle"><?php echo strtoupper(substr($sender_name, 0, 1)); ?></div>
                    <div>
                        <div style="font-weight:700; color:#0f172a; font-size:14px;"><?php echo esc_html($sender_name); ?></div>
                        <div style="color:#64748b; font-size:12px;"><?php echo esc_html($sender_email); ?></div>
                    </div>
                </div>
            </div>
            <div>
                <div style="font-size:11px; color:#64748b; text-transform:uppercase; font-weight:700; margin-bottom:5px;">Sent to</div>
                <span class="status-badge" style="background:#f1f5f9; color:#475569;"><?php echo esc_html($related_cleaner_name); ?></span>
            </div>
        </div>
    </div>

    <div class="gb-card" style="padding:30px; margin-top:30px;">
        <h3 style="margin-top:0; font-size:16px; font-weight:800; color:#0f172a; margin-bottom:6px;">Reply</h3>
        <p style="margin:0 0 18px; color:#64748b; font-size:13px;">
            Send a reply straight from here. It emails <strong><?php echo esc_html($sender_email); ?></strong> and marks this message as replied<?php echo $is_helpdesk_msg ? ', which also resolves the Helpdesk ticket' : ''; ?>.
            <?php if (!is_email($sender_email)): ?><br><span style="color:#9a3412;">This sender has no valid email address, so sending will only mark it replied.</span><?php endif; ?>
        </p>
        <?php if ($existing_reply): ?>
            <div style="background:#f0fdf4; border:1px solid #dcfce7; border-radius:8px; padding:15px; margin-bottom:18px;">
                <div style="font-size:11px; color:#166534; text-transform:uppercase; font-weight:700; margin-bottom:6px;">Last reply sent</div>
                <div style="font-size:14px; color:#334155; white-space:pre-wrap;"><?php echo esc_html($existing_reply); ?></div>
            </div>
        <?php endif; ?>
        <form method="post" action="<?php echo esc_url(home_url('/manager-dashboard')); ?>">
            <input type="hidden" name="gb_reply_action" value="reply_message">
            <input type="hidden" name="message_id" value="<?php echo (int) $mid; ?>">
            <input type="hidden" name="gb_reply_redirect" value="<?php echo esc_url($gb_msg_url); ?>">
            <?php wp_nonce_field('gb_reply_message', 'gb_reply_nonce'); ?>
            <textarea name="gb_reply_body" class="gb-input" aria-label="Your reply" required style="width:100%; min-height:140px; padding:12px; border:1px solid #e2e8f0; border-radius:8px; font-family:inherit; font-size:14px; box-sizing:border-box; line-height:1.5;" placeholder="Type your reply…"><?php echo esc_textarea(function_exists('gb_take_reply_draft') ? gb_take_reply_draft((int) $mid) : ''); ?></textarea>
            <div style="margin-top:15px; display:flex; gap:12px; align-items:center;">
                <button type="submit" class="gb-header-btn" style="background:#2e7d32; color:#fff; border:none; height:44px; padding:0 24px; border-radius:8px; font-weight:700; cursor:pointer;">Send Reply</button>
                <a href="mailto:<?php echo esc_attr($sender_email); ?>?subject=<?php echo rawurlencode('Re: ' . get_the_title($mid)); ?>" class="gb-btn-small-os">Reply in mail app instead ↗</a>
            </div>
        </form>
    </div>

<?php else: ?>
    
    <?php
    $gb_open_tickets = function_exists('gb_helpdesk_ticket_counts') ? (int) gb_helpdesk_ticket_counts()['active'] : 0;
    gb_os_header_open($view === 'archived' ? 'Archived messages' : 'Inbox', [
        'eyebrow'  => 'Messages',
        'sub_html' => $view === 'archived'
            ? esc_html('Messages archived automatically after 30 days, or by hand.')
            : esc_html('Every message, from customers to the team and to cleaners. Open one to read it and reply.') . ' <a href="?tab=helpdesk">' . esc_html('Helpdesk') . '</a> ' . esc_html('lists just the tickets sent to the team' . ($gb_open_tickets ? ' (' . $gb_open_tickets . ' waiting)' : '') . '.'),
    ]);
    ?>
        <div style="display:flex; gap:8px;">
            <a href="?tab=support" class="btn-os <?php echo $view !== 'archived' ? 'active' : ''; ?>">Inbox</a>
            <a href="?tab=support&view=archived" class="btn-os <?php echo $view === 'archived' ? 'active' : ''; ?>">Archived</a>
        </div>
    </div>

    <div class="gb-filter-bar">
        <form method="get" style="display:flex; flex-wrap:wrap; gap:12px; width:100%; align-items:center;">
            <input type="hidden" name="tab" value="support">
            <div class="gb-search-container" style="flex:1 1 220px; min-width:0;">
                <span class="dashicons dashicons-search"></span>
                <input type="search" name="s" class="gb-search-input" value="<?php echo esc_attr($search_query); ?>" placeholder="Search subject or content..." aria-label="Search messages">
            </div>
            <select name="cleaner_id" class="gb-input" aria-label="Show messages for" style="flex:1 1 160px; max-width:200px; min-width:0; padding:10px;">
                <option value="0">Everyone</option>
                <?php 
                $cleaners = get_posts(['post_type'=>'gb_cleaner', 'numberposts'=>-1, 'post_status'=>'publish']);
                foreach($cleaners as $c): ?>
                    <option value="<?php echo $c->ID; ?>" <?php selected($cleaner_id_filter, $c->ID); ?>><?php echo esc_html($c->post_title); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="sort" class="gb-input" aria-label="Order" style="flex:1 1 140px; max-width:160px; min-width:0; padding:10px;">
                <option value="date_desc" <?php selected($orderby, 'date_desc'); ?>>Newest First</option>
                <option value="date_asc" <?php selected($orderby, 'date_asc'); ?>>Oldest First</option>
            </select>
            <button type="submit" class="gb-btn-small-os" style="background:#0f172a; color:white; border:none; padding:11px 20px;">Apply Filter</button>
            <?php if($search_query || $cleaner_id_filter > 0): ?>
                <a href="?tab=support" class="gb-btn-small-os" style="padding:10px;">Clear</a>
            <?php endif; ?>
        </form>
    </div>

    <?php $gb_sup_redirect = add_query_arg(['tab' => 'support'] + ($view === 'archived' ? ['view' => 'archived'] : []), home_url('/manager-dashboard')); ?>
    <form method="post" id="gb-sup-bulk" style="margin:0;" onsubmit="return gbSupConfirmDelete();">
        <input type="hidden" name="gb_bulk_action" value="delete_messages">
        <input type="hidden" name="gb_bulk_redirect" value="<?php echo esc_url($gb_sup_redirect); ?>">
        <?php wp_nonce_field('gb_bulk_messages', 'gb_bulk_nonce'); ?>
        <?php // Only shown once at least one message is ticked. ?>
        <div class="gb-bulk-bar" hidden style="display:flex; align-items:center; gap:12px; margin-bottom:14px;">
            <button type="submit" class="gb-btn-small-os" style="color:#991b1b; border-color:#fecaca;">🗑️ Delete selected</button>
            <span id="gb-sup-count" style="color:#64748b; font-size:12px;" aria-live="polite">0 selected</span>
        </div>
    </form>

    <div class="gb-card" style="padding:0; overflow-x:auto;">
        <table class="gb-booking-table gb-table-cards gb-inbox-table">
            <thead>
                <tr>
                    <th style="width:36px;"><input type="checkbox" id="gb-sup-select-all" title="Select all on this page" aria-label="Select all messages on this page" style="width:16px; height:16px; cursor:pointer;"></th>
                    <th style="width:200px;">Sender</th>
                    <th>Message Content</th>
                    <th style="width:120px;">Status</th>
                    <th style="width:140px;">Received</th>
                    <th style="text-align:right; width:100px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $args = [
                    'post_type' => 'gb_message',
                    'posts_per_page' => 20,
                    'post_status' => 'publish',
                    'orderby' => 'date',
                    'order' => ($orderby == 'date_asc') ? 'ASC' : 'DESC'
                ];
                $meta_query = ['relation' => 'AND'];
                if ($view === 'archived') {
                    $meta_query[] = ['key' => '_gb_archived', 'value' => '1'];
                } else {
                    $meta_query[] = ['key' => '_gb_archived', 'compare' => 'NOT EXISTS'];
                }
                // Quarantined spam never shows in the working inbox.
                $meta_query[] = ['key' => '_gb_spam', 'compare' => 'NOT EXISTS'];
                if ($cleaner_id_filter > 0) $meta_query[] = ['key' => '_gb_related_cleaner', 'value' => $cleaner_id_filter];
                $args['meta_query'] = $meta_query;
                if ($search_query) $args['s'] = $search_query;

                $messages = new WP_Query($args);
                if($messages->have_posts()): while($messages->have_posts()): $messages->the_post(); 
                    $cleaner_id = get_post_meta(get_the_ID(), '_gb_related_cleaner', true);
                    $is_helpdesk_msg = get_post_meta(get_the_ID(), '_gb_is_helpdesk', true) === '1';
                    if ($cleaner_id && get_post_type($cleaner_id) === 'gb_cleaner') {
                        $cleaner_name = get_the_title($cleaner_id);
                    } elseif ($is_helpdesk_msg) {
                        $cleaner_name = 'Helpdesk ticket';
                    } else {
                        $cleaner_name = 'General Inquiry';
                    }
                    $sender = get_post_meta(get_the_ID(), '_gb_sender_email', true) ?: 'Guest';
                    $sender_name = get_post_meta(get_the_ID(), '_gb_sender_name', true) ?: $sender;
                    $gb_row_state = function_exists('gb_message_state') ? gb_message_state(get_the_ID()) : (get_post_meta(get_the_ID(), '_gb_responded_date', true) ? 'replied' : 'waiting');
                ?>
                <tr>
                    <td class="gb-cell-hide"><input type="checkbox" class="gb-sup-cb" form="gb-sup-bulk" name="message_ids[]" value="<?php echo (int) get_the_ID(); ?>" aria-label="<?php echo esc_attr('Select message from ' . $sender_name); ?>" style="width:16px; height:16px; cursor:pointer;"></td>
                    <td class="gb-cell-main">
                        <div style="display:flex; align-items:center; gap:12px;">
                            <div class="gb-avatar-circle"><?php echo strtoupper(substr($sender_name, 0, 1)); ?></div>
                            <div style="overflow:hidden;">
                                <div style="font-weight:700; color:#0f172a; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; font-size:14px;"><?php echo esc_html($sender_name); ?></div>
                                <div style="font-size:11px; color:#64748b;"><?php echo esc_html($sender); ?></div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div style="margin-bottom:5px;">
                            <span class="status-badge" style="background:#f1f5f9; color:#64748b; font-size:9px;"><?php echo esc_html($is_helpdesk_msg ? 'Helpdesk ticket' : 'To: ' . $cleaner_name); ?></span>
                        </div>
                        <div style="font-weight:700; color:#1b5e20; font-size:13px; margin-bottom:2px;"><?php the_title(); ?></div>
                        <div style="color:#64748b; font-size:12px;"><?php echo wp_trim_words(get_the_content(), 10); ?></div>
                    </td>
                    <td data-label="Status">
                        <?php if ($gb_row_state === 'replied'): ?>
                            <span class="pill-active">Replied</span>
                        <?php elseif ($gb_row_state === 'resolved'): ?>
                            <span class="pill-trial" style="background:#f1f5f9; color:#475569;">Resolved</span>
                        <?php else: ?>
                            <span class="pill-trial">Needs a reply</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Received" style="color:#64748b; font-size:12px; font-weight:500; white-space:nowrap;">
                        <?php echo esc_html(gb_os_post_date(get_the_ID())); ?>
                    </td>
                    <td class="gb-cell-actions" style="text-align:right;">
                        <div style="display:flex; justify-content:flex-end; gap:6px;">
                            <a href="?tab=support&action=view_message&id=<?php echo get_the_ID(); ?>" class="gb-btn-small-os">Open</a>
                            <?php if ($view === 'archived'): ?>
                                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'unarchive_message', 'id' => get_the_ID()], home_url('/manager-dashboard')), 'gb_manager_action_unarchive_message_' . get_the_ID())); ?>" class="gb-btn-small-os">Restore</a>
                            <?php else: ?>
                                <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'archive_message', 'id' => get_the_ID()], home_url('/manager-dashboard')), 'gb_manager_action_archive_message_' . get_the_ID())); ?>" class="gb-btn-small-os">Archive</a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                    <tr class="gb-table-empty"><td colspan="6">No messages here.</td></tr>
                <?php endif; wp_reset_postdata(); ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<script>
(function () {
    var selectAll = document.getElementById('gb-sup-select-all');
    var boxes = Array.prototype.slice.call(document.querySelectorAll('.gb-sup-cb'));
    var counter = document.getElementById('gb-sup-count');
    var bar = document.querySelector('#gb-sup-bulk .gb-bulk-bar');
    if (!boxes.length) { if (selectAll) { selectAll.hidden = true; } return; }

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

    window.gbSupConfirmDelete = function () {
        var n = boxes.filter(function (b) { return b.checked; }).length;
        if (n === 0) { alert('Select at least one message to delete.'); return false; }
        return confirm('Permanently delete ' + n + ' message' + (n === 1 ? '' : 's') + '? This cannot be undone.');
    };
})();
</script>
