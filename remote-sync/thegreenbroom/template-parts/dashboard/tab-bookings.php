<?php 
$action = isset($_GET['action']) ? $_GET['action'] : ''; 
$status_filter = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : 'any';
$allowed_status_filters = ['any', 'confirmed', 'pending', 'cancelled'];
if (!in_array($status_filter, $allowed_status_filters, true)) {
    $status_filter = 'any';
}

$gb_resolve_booking_flow = static function($booking_id, $post_status = '') {
    $flow_status = sanitize_key((string) get_post_meta($booking_id, '_gb_booking_status', true));
    if ($flow_status !== '') {
        return $flow_status;
    }

    if ($post_status === 'publish') {
        return 'confirmed';
    }
    if ($post_status === 'trash') {
        return 'cancelled';
    }
    return 'pending_payment';
};

$gb_flow_label = static function($flow_status) {
    $labels = [
        'confirmed' => 'Confirmed',
        'pending_payment' => 'Pending Payment',
        'cancelled' => 'Cancelled',
    ];
    return isset($labels[$flow_status]) ? $labels[$flow_status] : ucfirst(str_replace('_', ' ', $flow_status));
};

$gb_flow_class = static function($flow_status) {
    $classes = [
        'confirmed' => 'status-confirmed',
        'pending_payment' => 'status-pending',
        'cancelled' => 'status-cancelled',
    ];
    return isset($classes[$flow_status]) ? $classes[$flow_status] : 'status-pending';
};

$gb_payment_label = static function($payment_status, $provider = '') {
    if ($provider !== 'stripe' && $payment_status === '') {
        return 'N/A';
    }
    if ($payment_status === 'paid') {
        return 'Paid';
    }
    if ($payment_status === 'unpaid') {
        return 'Unpaid';
    }
    if ($payment_status === 'failed') {
        return 'Failed';
    }
    return 'Pending';
};

$gb_payment_class = static function($payment_status) {
    if ($payment_status === 'paid') {
        return 'status-paid';
    }
    if ($payment_status === 'failed') {
        return 'status-failed';
    }
    return 'status-awaiting';
};
?>

<style>
    /* --- SHARED & LIST VIEW STYLES --- */
    .gb-booking-table th { text-align: left; padding: 12px 15px; border-bottom: 2px solid #f1f5f9; color: #64748b; text-transform: uppercase; font-size: 10px; letter-spacing: 0.5px; }
    .gb-booking-table td { padding: 15px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    
    .status-confirmed { background: #dcfce7; color: #166534; padding: 4px 10px; border-radius: 20px; font-weight: 700; font-size: 11px; }
    .status-pending { background: #fef3c7; color: #9a3412; padding: 4px 10px; border-radius: 20px; font-weight: 700; font-size: 11px; }
    .status-cancelled { background: #fee2e2; color: #991b1b; padding: 4px 10px; border-radius: 20px; font-weight: 700; font-size: 11px; }
    .status-paid { background: #dcfce7; color: #166534; padding: 4px 10px; border-radius: 20px; font-weight: 700; font-size: 11px; }
    .status-awaiting { background: #fff7ed; color: #9a3412; padding: 4px 10px; border-radius: 20px; font-weight: 700; font-size: 11px; }
    .status-failed { background: #fee2e2; color: #991b1b; padding: 4px 10px; border-radius: 20px; font-weight: 700; font-size: 11px; }

    .cleaner-tag { display: inline-flex; align-items: center; gap: 6px; background: #f1f5f9; padding: 4px 8px; border-radius: 6px; color: #475569; font-weight: 600; text-decoration: none; }
    .cleaner-tag:hover { background: #e2e8f0; }

    .booking-controls { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }

    /* --- MANAGE APPOINTMENT (EDIT) STYLES --- */
    
    /* Header Dropdown & Button Scaling */
    .gb-header-actions { display: flex; gap: 12px; align-items: center; }
    .gb-header-select { height: 44px; padding: 0 15px; border-radius: 8px; border: 1px solid #e2e8f0; font-weight: 600; font-size: 14px; background: #fff; min-width: 180px; }
    .gb-header-btn { height: 44px; background: #2e7d32; color: white; border: none; padding: 0 25px; border-radius: 8px; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 8px; transition: 0.2s; }
    .gb-header-btn:hover { background: #1b5e20; }

    /* Section Headings with Larger Icons */
    .gb-card-head { padding: 16px 20px; border-bottom: 1px solid #f1f5f9; font-weight: 700; font-size: 12px; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px; display: flex; align-items: center; }
    .gb-card-head .dashicons { font-size: 20px; width: 20px; height: 20px; margin-right: 12px; color: #1b5e20; }

    /* Summary Dashboard */
    .gb-summary-bar { background: #fff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 24px; margin-bottom: 25px; display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); text-align: center; }
    .gb-summary-item { border-right: 1px solid #f1f5f9; }
    .gb-summary-item:last-child { border-right: none; }
    .gb-summary-val { display: block; font-size: 20px; font-weight: 800; color: #1b5e20; margin-bottom: 4px; }
    .gb-summary-lab { font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase; }

    /* Client Sidebar & Quick Action */
    .gb-mgmt-label { display: block; font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; margin-bottom: 8px; }
    .gb-quick-action { background: #fffbeb; border: 1px solid #fde68a; border-radius: 12px; padding: 20px; margin-top: 20px; }
    .gb-qa-title { display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 800; color: #92400e; margin-bottom: 12px; }
    .gb-qa-title .dashicons { font-size: 18px; width: 18px; height: 18px; }
    .gb-qa-btn { display: flex; justify-content: space-between; align-items: center; background: #fff; border: 1px solid #fde68a; padding: 12px 16px; border-radius: 8px; color: #92400e; font-weight: 700; text-decoration: none; font-size: 13px; transition: 0.2s; }
    .gb-qa-btn:hover { background: #fff9db; border-color: #f59e0b; }
    .gb-qa-btn .dashicons { font-size: 16px; width: 16px; height: 16px; }

    /* System Log Box */
    .gb-log-box { background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0; padding: 20px; margin-top: 20px; }
    .gb-log-item { font-size: 13px; color: #64748b; margin-bottom: 8px; display: flex; align-items: center; gap: 8px; }
    .gb-log-item strong { color: #334155; }
</style>

<?php if ($action == 'edit' && isset($_GET['id'])): 
    // --- MANAGE APPOINTMENT VIEW ---
    $pid = intval($_GET['id']);
    $post = get_post($pid);
    if (!$post || $post->post_type !== 'gb_booking') {
        echo '<div class="gb-card">Booking not found.</div>';
        return;
    }
    
    $cleaner_id = get_post_meta($pid, '_gb_booking_cleaner_id', true);
    $date       = get_post_meta($pid, '_gb_booking_date', true);
    $time       = get_post_meta($pid, '_gb_booking_time', true);
    $duration   = get_post_meta($pid, '_gb_booking_duration', true) ?: 2;
    $service    = get_post_meta($pid, '_gb_booking_service', true);
    $cust_name  = get_post_meta($pid, '_gb_customer_name', true);
    $cust_email = get_post_meta($pid, '_gb_customer_email', true);
    $cust_addr  = get_post_meta($pid, '_gb_customer_address', true);
    $booking_total = (float) get_post_meta($pid, '_gb_booking_total_gbp', true);
    $platform_fee_gbp = (float) get_post_meta($pid, '_gb_platform_fee_gbp', true);
    $cleaner_net_gbp = (float) get_post_meta($pid, '_gb_cleaner_payout_estimate_gbp', true);
    $destination_account_id = sanitize_text_field((string) get_post_meta($pid, '_gb_stripe_destination_account', true));
    $payment_provider = sanitize_key((string) get_post_meta($pid, '_gb_payment_provider', true));
    $payment_status = sanitize_key((string) get_post_meta($pid, '_gb_payment_status', true));
    $flow_status = $gb_resolve_booking_flow($pid, $post ? $post->post_status : '');
    $flow_label = $gb_flow_label($flow_status);
    $status_color_map = [
        'confirmed' => '#10b981',
        'pending_payment' => '#f59e0b',
        'cancelled' => '#ef4444',
    ];
    $status_color = isset($status_color_map[$flow_status]) ? $status_color_map[$flow_status] : '#64748b';

    /*
     * Refunds (inc/refunds.php). Read from the booking's own meta, which the
     * refund code and the Stripe webhook keep up to date, so opening a
     * booking never waits on Stripe.
     */
    $gb_rf_status   = sanitize_key((string) get_post_meta($pid, '_gb_refund_status', true));
    $gb_rf_amount   = (float) get_post_meta($pid, '_gb_refund_amount_gbp', true);
    $gb_rf_id       = (string) get_post_meta($pid, '_gb_refund_id', true);
    $gb_rf_at       = (string) get_post_meta($pid, '_gb_refund_at', true);
    $gb_rf_error    = (string) get_post_meta($pid, '_gb_refund_error', true);
    $gb_rf_note     = (string) get_post_meta($pid, '_gb_refund_note', true);
    $gb_rf_by       = (string) get_post_meta($pid, '_gb_cancelled_by', true);
    $gb_rf_label    = function_exists('gb_refund_status_label') ? gb_refund_status_label($gb_rf_status) : '';
    $gb_rf_left     = max(0, round($booking_total - $gb_rf_amount, 2));
    // Offered on cancelled bookings only: refunding one that is still going
    // ahead is not something to do with a single click.
    $gb_rf_can_top  = function_exists('gb_refund_booking') && $flow_status === 'cancelled' && $payment_status === 'paid' && $gb_rf_left > 0
        && get_post_meta($pid, '_gb_stripe_payment_intent', true) !== '';
    $gb_rf_notice   = isset($_GET['gb_refund']) ? sanitize_key(wp_unslash($_GET['gb_refund'])) : '';
    $gb_rf_notices  = [
        'done'    => ['#f0fdf4', '#166534', 'Refund sent. The customer has been emailed.'],
        'failed'  => ['#fef2f2', '#991b1b', 'Stripe did not accept the refund. The error is shown below.'],
        'nothing' => ['#f8fafc', '#475569', 'There was nothing left to refund on this booking.'],
        'expired' => ['#fffbeb', '#92400e', 'That page had been open a while, so nothing was refunded. Please try again.'],
    ];
?>
    <?php if (isset($gb_rf_notices[$gb_rf_notice])): ?>
        <div style="margin-bottom:16px; padding:12px 15px; border-radius:9px; font-size:13px; background:<?php echo esc_attr($gb_rf_notices[$gb_rf_notice][0]); ?>; color:<?php echo esc_attr($gb_rf_notices[$gb_rf_notice][1]); ?>;">
            <?php echo esc_html($gb_rf_notices[$gb_rf_notice][2]); ?>
        </div>
    <?php endif; ?>
    <?php if (isset($_GET['msg']) && sanitize_key(wp_unslash($_GET['msg'])) === 'cancel_first'): ?>
        <div class="gb-os-notice gb-os-notice-warn" role="alert" style="margin-bottom:16px; padding:12px 14px; border:1px solid #fde68a; background:#fffbeb; color:#92400e; border-radius:8px; font-size:13px;">
            <strong>Not deleted.</strong> This booking has been paid for. Cancel it first (Cancel booking, then Save booking), so the customer is refunded and told. You can delete it after that.
        </div>
    <?php endif; ?>
    <?php
    // What cancelling will do, said before it happens (inc/refunds.php).
    $gb_cancel_quote = function_exists('gb_booking_refund_quote') ? gb_booking_refund_quote($pid, null, false) : null;
    if ($gb_cancel_quote && !empty($gb_cancel_quote['remaining_pence']) && empty($gb_cancel_quote['started'])) {
        $gb_cancel_confirm = 'Cancel this booking? ' . (function_exists('gb_auto_refunds_enabled') && !gb_auto_refunds_enabled()
            ? 'Automatic refunds are off, so you will need to refund ' . gb_refund_money($gb_cancel_quote['remaining_pence']) . ' yourself.'
            : 'The customer will be refunded ' . gb_refund_money($gb_cancel_quote['remaining_pence']) . ' in full.') . ' The customer will be emailed.';
    } else {
        $gb_cancel_confirm = 'Cancel this booking? The customer will be emailed if the clean has not happened yet.';
    }
    ?>
    <form method="post" data-gb-guard data-cancel-confirm="<?php echo esc_attr($gb_cancel_confirm); ?>" data-was-cancelled="<?php echo (get_post_meta($pid, '_gb_booking_status', true) === 'cancelled' || $post->post_status === 'trash') ? '1' : '0'; ?>" onsubmit="var s=this.querySelector('select[name=post_status]'); return !(s && s.value==='trash' && this.getAttribute('data-was-cancelled')!=='1') || confirm(this.getAttribute('data-cancel-confirm'));">
        <input type="hidden" name="post_id" value="<?php echo $pid; ?>">
        <input type="hidden" name="gb_save_action" value="save_booking">
        <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
        
        <?php ob_start(); ?>
            <div style="display:flex; align-items:center; gap:8px; margin-top:5px;">
                    <span style="width:8px; height:8px; border-radius:50%; background:<?php echo $status_color; ?>;"></span>
                    <span style="font-size:12px; font-weight:700; color:<?php echo $status_color; ?>; text-transform:uppercase;">
                        <?php echo esc_html($flow_label); ?>
                    </span>
                </div>
        <?php gb_os_header_open('Booking #' . $pid, array_merge(['back' => '?tab=bookings', 'back_label' => 'Back to bookings', 'sub' => 'Manage schedule, assignment and customer details.'], ['after' => ob_get_clean()])); ?>
            <div class="gb-header-actions">
                <?php
                // A customer cancelling only marks the booking cancelled; the
                // post itself stays published. Show it as cancelled here too,
                // or saving any other edit quietly confirmed it again.
                $gb_bk_status = get_post_meta($pid, '_gb_booking_status', true) === 'cancelled' ? 'trash' : $post->post_status;
                ?>
                <select name="post_status" class="gb-header-select">
                    <option value="publish" <?php selected($gb_bk_status, 'publish'); ?>>Confirm Booking</option>
                    <option value="pending" <?php selected($gb_bk_status, 'pending'); ?>>Set to Pending</option>
                    <option value="trash" <?php selected($gb_bk_status, 'trash'); ?>>Cancel booking</option>
                </select>
                <button type="submit" class="gb-header-btn">
                    Save booking
                </button>
            </div>
        </div>

        <div class="gb-summary-bar">
            <div class="gb-summary-item">
                <span class="gb-summary-lab">Service</span>
                <span class="gb-summary-val"><?php echo esc_html($service); ?></span>
            </div>
            <div class="gb-summary-item">
                <span class="gb-summary-lab">Length</span>
                <span class="gb-summary-val"><?php echo $duration; ?> Hours</span>
            </div>
            <div class="gb-summary-item">
                <span class="gb-summary-lab">Customer</span>
                <span class="gb-summary-val"><?php echo esc_html($cust_name); ?></span>
            </div>
            <div class="gb-summary-item">
                <span class="gb-summary-lab">Flow</span>
                <span class="gb-summary-val" style="font-size:16px;"><?php echo esc_html($flow_label); ?></span>
            </div>
            <div class="gb-summary-item">
                <span class="gb-summary-lab">Payment</span>
                <span class="gb-summary-val" style="font-size:16px;"><?php echo esc_html($gb_payment_label($payment_status, $payment_provider)); ?></span>
                <?php if ($booking_total > 0): ?>
                    <div style="margin-top:4px; font-size:11px; color:#64748b;">£<?php echo number_format($booking_total, 2); ?></div>
                <?php endif; ?>
                <?php if ($platform_fee_gbp > 0 || $cleaner_net_gbp > 0): ?>
                    <div style="margin-top:2px; font-size:10px; color:#64748b;">Fee £<?php echo number_format($platform_fee_gbp, 2); ?> / Net £<?php echo number_format($cleaner_net_gbp, 2); ?></div>
                <?php endif; ?>
                <?php if ($gb_rf_amount > 0): ?>
                    <div style="margin-top:4px; font-size:11px; font-weight:700; color:#b45309;">Refunded £<?php echo esc_html(number_format($gb_rf_amount, 2)); ?></div>
                <?php elseif ($gb_rf_status === 'failed'): ?>
                    <div style="margin-top:4px; font-size:11px; font-weight:700; color:#991b1b;">Refund failed</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="gb-grid" style="grid-template-columns: 2fr 1fr; gap:25px; align-items:start;">
            <div class="gb-card">
                <div class="gb-card-head">
                    <span class="dashicons dashicons-calendar-alt"></span> Scheduling & Assignment
                </div>
                <div class="gb-card-body" style="padding:25px;">
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:25px;">
                        <div>
                            <label class="gb-mgmt-label">Visit Date</label>
                            <input type="date" name="_gb_booking_date" class="gb-input" value="<?php echo esc_attr($date); ?>">
                        </div>
                        <div>
                            <label class="gb-mgmt-label">Arrival Window</label>
                            <input type="time" name="_gb_booking_time" class="gb-input" value="<?php echo esc_attr($time); ?>">
                        </div>
                    </div>
                    
                    <div style="margin-bottom:25px;">
                        <label class="gb-mgmt-label">Assigned Professional</label>
                        <select name="_gb_booking_cleaner_id" class="gb-input">
                            <option value="">-- Click to Assign --</option>
                            <?php 
                            $cleaners = get_posts(['post_type'=>'gb_cleaner', 'post_status'=>'publish', 'numberposts'=>-1]);
                            foreach($cleaners as $c) {
                                echo '<option value="'.$c->ID.'" '.selected($cleaner_id, $c->ID, false).'>'.$c->post_title.' (Verified)</option>';
                            }
                            ?>
                        </select>
                    </div>

                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">
                        <div>
                            <label class="gb-mgmt-label">Service Type</label>
                            <input type="text" name="_gb_booking_service" class="gb-input" value="<?php echo esc_attr($service); ?>">
                        </div>
                        <div>
                            <label class="gb-mgmt-label">Length (Hours)</label>
                            <input type="number" name="_gb_booking_duration" class="gb-input" value="<?php echo esc_attr($duration); ?>">
                        </div>
                    </div>
                </div>
            </div>

            <div class="gb-sidebar-panels">
                <div class="gb-card">
                    <div class="gb-card-head">
                        <span class="dashicons dashicons-admin-users"></span> Client Details
                    </div>
                    <div class="gb-card-body" style="padding:25px;">
                        <div style="margin-bottom:20px;">
                            <label class="gb-mgmt-label">Contact Name</label>
                            <input type="text" name="_gb_customer_name" class="gb-input" value="<?php echo esc_attr($cust_name); ?>">
                        </div>
                        <div style="margin-bottom:20px;">
                            <label class="gb-mgmt-label">Email Address</label>
                            <input type="email" name="_gb_customer_email" class="gb-input" value="<?php echo esc_attr($cust_email); ?>">
                        </div>
                        <div>
                            <label class="gb-mgmt-label">Service Address</label>
                            <textarea name="_gb_customer_address" class="gb-input" style="height:100px;"><?php echo esc_textarea($cust_addr); ?></textarea>
                        </div>

                        <div class="gb-quick-action">
                            <div class="gb-qa-title">
                                <span class="dashicons dashicons-megaphone"></span> Quick Action
                            </div>
                            <a href="mailto:<?php echo esc_attr($cust_email); ?>?subject=Update regarding your booking #<?php echo $pid; ?>" class="gb-qa-btn">
                                Email Client <span class="dashicons dashicons-external"></span>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="gb-log-box">
                    <div style="display:flex; align-items:center; gap:10px; margin-bottom:15px; font-weight:800; color:#64748b; font-size:11px; text-transform:uppercase;">
                        <span class="dashicons dashicons-shield"></span> System Log
                    </div>
                    <div class="gb-log-item">Booking made: <strong><?php echo esc_html(gb_os_post_date($pid)); ?></strong></div>
                    <div class="gb-log-item">Status: <strong><?php echo esc_html($flow_label); ?></strong></div>
                    <div class="gb-log-item">Payment Status: <strong><?php echo esc_html($gb_payment_label($payment_status, $payment_provider)); ?></strong></div>
                    <?php if ($destination_account_id !== ''): ?>
                        <div class="gb-log-item">Connected Account: <strong><?php echo esc_html($destination_account_id); ?></strong></div>
                    <?php endif; ?>
                    <?php if ($payment_status === 'paid'): ?>
                        <div class="gb-log-item">Paid: <strong>£<?php echo esc_html(number_format($booking_total, 2)); ?></strong></div>
                        <div class="gb-log-item">Refunded: <strong>£<?php echo esc_html(number_format($gb_rf_amount, 2)); ?><?php echo $gb_rf_label !== '' ? ' (' . esc_html($gb_rf_label) . ')' : ''; ?></strong></div>
                        <?php if ($gb_rf_at !== '' && $gb_rf_amount > 0): ?>
                            <div class="gb-log-item">Last refund: <strong><?php echo esc_html(gb_os_date($gb_rf_at, true)); ?></strong></div>
                        <?php endif; ?>
                        <?php if ($gb_rf_id !== ''): ?>
                            <div class="gb-log-item">Refund ID: <strong><?php echo esc_html($gb_rf_id); ?></strong></div>
                        <?php endif; ?>
                        <?php if ($gb_rf_by !== ''): ?>
                            <div class="gb-log-item">Cancelled by: <strong><?php echo esc_html($gb_rf_by === 'customer' ? 'The customer' : 'The team'); ?></strong></div>
                        <?php endif; ?>
                        <?php if ($gb_rf_status === 'failed' && $gb_rf_error !== ''): ?>
                            <div style="margin-top:10px; padding:10px 12px; border-radius:8px; background:#fef2f2; border:1px solid #fecaca; color:#991b1b; font-size:12px; line-height:1.5;">
                                <strong>Last refund failed.</strong> Stripe said: <?php echo esc_html($gb_rf_error); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($gb_rf_note !== ''): ?>
                            <div style="margin-top:10px; padding:10px 12px; border-radius:8px; background:#fffbeb; border:1px solid #fde68a; color:#92400e; font-size:12px; line-height:1.5;">
                                <?php echo esc_html($gb_rf_note); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($gb_rf_can_top): ?>
                            <?php
                            // The button belongs to the separate form below
                            // (form="..."), as forms cannot be nested and this
                            // whole editor is the booking's save form.
                            ?>
                            <button type="submit" form="gb-refund-form-<?php echo esc_attr($pid); ?>" class="gb-qa-btn" style="width:100%; margin-top:12px; cursor:pointer;"
                                onclick="return confirm('<?php echo esc_js('Refund the remaining £' . number_format($gb_rf_left, 2) . ' to the customer now? The cleaner\'s share is taken back from their Stripe account. This cannot be undone.'); ?>');">
                                Refund the rest in full (£<?php echo esc_html(number_format($gb_rf_left, 2)); ?>)
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>
    <?php if ($gb_rf_can_top): ?>
        <form method="post" id="gb-refund-form-<?php echo esc_attr($pid); ?>" action="<?php echo esc_url(home_url('/manager-dashboard/?tab=bookings&action=edit&id=' . $pid)); ?>" style="display:none;">
            <input type="hidden" name="gb_refund_action" value="refund_remaining">
            <input type="hidden" name="gb_refund_booking_id" value="<?php echo esc_attr($pid); ?>">
            <?php wp_nonce_field('gb_refund_remaining_' . $pid, 'gb_refund_nonce'); ?>
        </form>
    <?php endif; ?>

<?php else: 
    // --- LIST VIEW (BASE FUNCTIONS PRESERVED) ---
?>
    <?php gb_os_header_open('Bookings', ['eyebrow' => 'Operations', 'sub' => 'Track appointment status, assignments and visit timing.']); ?>
        <div style="display:flex; gap:10px;">
            <a href="?tab=bookings&status=any" class="btn-os <?php echo $status_filter == 'any' ? 'active' : ''; ?>">All</a>
            <a href="?tab=bookings&status=confirmed" class="btn-os <?php echo $status_filter == 'confirmed' ? 'active' : ''; ?>">Confirmed</a>
            <a href="?tab=bookings&status=pending" class="btn-os <?php echo $status_filter == 'pending' ? 'active' : ''; ?>">Pending</a>
            <a href="?tab=bookings&status=cancelled" class="btn-os <?php echo $status_filter == 'cancelled' ? 'active' : ''; ?>">Cancelled</a>
        </div>
    </div>

    <div class="gb-card" style="padding:0; overflow:hidden;">
        <div class="gb-table-scroll">
        <table class="gb-booking-table gb-table-cards">
            <thead>
                <tr>
                    <th>Date & Time</th>
                    <th>Customer</th>
                    <th>Service</th>
                    <th>Assigned To</th>
                    <th>Status</th>
                    <th>Payment</th>
                    <th>Total</th>
                    <th style="text-align:right;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $args = [
                    'post_type' => 'gb_booking',
                    'posts_per_page' => 50,
                    'post_status' => ['publish', 'pending', 'trash'],
                    'orderby' => 'date',
                    'order' => 'DESC',
                ];
                $query = new WP_Query($args);
                $has_visible_rows = false;

                if($query->have_posts()): while($query->have_posts()): $query->the_post(); 
                    $bid = get_the_ID();
                    $date = get_post_meta($bid, '_gb_booking_date', true);
                    $time = get_post_meta($bid, '_gb_booking_time', true);
                    $cid = get_post_meta($bid, '_gb_booking_cleaner_id', true);
                    $service = get_post_meta($bid, '_gb_booking_service', true);
                    $status = get_post_status($bid);
                    $flow_status = $gb_resolve_booking_flow($bid, $status);
                    $payment_status = sanitize_key((string) get_post_meta($bid, '_gb_payment_status', true));
                    $payment_provider = sanitize_key((string) get_post_meta($bid, '_gb_payment_provider', true));
                    $total_gbp = (float) get_post_meta($bid, '_gb_booking_total_gbp', true);

                    if ($status_filter === 'confirmed' && $flow_status !== 'confirmed') {
                        continue;
                    }
                    if ($status_filter === 'pending' && !in_array($flow_status, ['pending_payment', 'pending'], true)) {
                        continue;
                    }
                    if ($status_filter === 'cancelled' && $flow_status !== 'cancelled') {
                        continue;
                    }
                    $has_visible_rows = true;
                ?>
                <tr>
                    <td data-label="When">
                        <div style="font-weight:700; color:#1b5e20;"><?php echo esc_html(gb_os_date($date)); ?></div>
                        <div style="color:#64748b; font-size:11px;"><?php echo esc_html($time); ?></div>
                    </td>
                    <td class="gb-cell-main"><div style="font-weight:700; color:#0f172a;"><?php echo esc_html(get_post_meta($bid, '_gb_customer_name', true) ?: 'No name given'); ?></div></td>
                    <td data-label="Service"><div style="text-transform: capitalize;"><?php echo esc_html($service); ?></div></td>
                    <td data-label="Cleaner">
                        <?php if($cid): ?>
                            <a href="?tab=cleaners&action=edit&id=<?php echo $cid; ?>" class="cleaner-tag">
                                <span class="dashicons dashicons-admin-users"></span> <?php echo get_the_title($cid); ?>
                            </a>
                        <?php else: ?>
                            <span class="cleaner-tag" style="border:1px dashed #cbd5e1; color:#64748b; background:transparent;">Unassigned</span>
                        <?php endif; ?>
                    </td>
                    <td data-label="Status">
                        <span class="<?php echo esc_attr($gb_flow_class($flow_status)); ?>">
                            <?php echo esc_html($gb_flow_label($flow_status)); ?>
                        </span>
                    </td>
                    <td data-label="Payment">
                        <span class="<?php echo esc_attr($gb_payment_class($payment_status)); ?>"><?php echo esc_html($gb_payment_label($payment_status, $payment_provider)); ?></span>
                        <?php
                        $gb_row_refund        = (float) get_post_meta($bid, '_gb_refund_amount_gbp', true);
                        $gb_row_refund_status = (string) get_post_meta($bid, '_gb_refund_status', true);
                        ?>
                        <?php if ($gb_row_refund > 0): ?>
                            <div style="margin-top:4px; font-size:11px; font-weight:700; color:#b45309;">Refunded £<?php echo esc_html(number_format($gb_row_refund, 2)); ?></div>
                        <?php endif; ?>
                        <?php if ($gb_row_refund_status === 'failed'): ?>
                            <div style="margin-top:4px; font-size:11px; font-weight:700; color:#991b1b;">Refund failed</div>
                        <?php endif; ?>
                    </td>
                    <td data-label="Total" style="font-weight:700; color:#0f172a;"><?php echo $total_gbp > 0 ? '£' . number_format($total_gbp, 2) : '—'; ?></td>
                    <?php
                    $gb_del_confirm = ($payment_status === 'paid')
                        ? 'WARNING: this booking has a recorded PAID payment. Deleting it permanently removes the local record of that charge/payout (this does NOT refund the customer in Stripe). Delete anyway?'
                        : 'Permanently delete this booking? This cannot be undone.';
                    ?>
                    <td class="gb-cell-actions" style="text-align:right;">
                        <div style="display:flex; justify-content:flex-end; gap:8px;">
                            <a href="?tab=bookings&action=edit&id=<?php echo $bid; ?>" class="gb-btn-small-os">Manage</a>
                            <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'delete_entity', 'id' => $bid], home_url('/manager-dashboard')), 'gb_manager_action_delete_entity_' . $bid)); ?>" class="gb-btn-small-os" style="color:#ef4444;" onclick="return confirm('<?php echo esc_js($gb_del_confirm); ?>');">Delete</a>
                        </div>
                    </td>
                </tr>
                <?php endwhile; if (!$has_visible_rows): ?>
                    <tr class="gb-table-empty"><td colspan="8">No bookings found.</td></tr>
                <?php endif; wp_reset_postdata(); else: ?>
                    <tr class="gb-table-empty"><td colspan="8">No bookings found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
<?php endif; ?>
