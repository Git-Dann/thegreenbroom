<?php
/**
 * Manager OS page header.
 *
 * Every page in the Manager OS sidebar opens the same way: a small line above
 * the title (the part of the site it belongs to, or a link back to the list),
 * the title, one line saying what the page is for, and the page's own buttons
 * on the right. Call gb_os_header_open(), print any buttons, then
 * gb_os_header_close().
 *
 * 'after' is HTML shown under the subtitle (status pills, a summary).
 *
 * $args: eyebrow (text), back (url), back_label (text), sub (text),
 *        sub_html (already-escaped HTML, used instead of sub).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/needs-actions.php';

function gb_os_header_open( $title, $args = array() ) {
    $args = array_merge( array( 'eyebrow' => '', 'back' => '', 'back_label' => '', 'sub' => '', 'sub_html' => '', 'after' => '' ), $args );
    ?>
    <div class="gb-edit-header gb-os-header">
        <div style="min-width:0;">
            <?php if ( $args['back'] !== '' ) : ?>
                <a href="<?php echo esc_url( $args['back'] ); ?>" class="gb-back-link">&larr; <?php echo esc_html( $args['back_label'] ); ?></a>
            <?php elseif ( $args['eyebrow'] !== '' ) : ?>
                <span class="gb-os-eyebrow"><?php echo esc_html( $args['eyebrow'] ); ?></span>
            <?php endif; ?>
            <h1 class="gb-title"><?php echo esc_html( $title ); ?></h1>
            <?php if ( $args['sub_html'] !== '' ) : ?>
                <p><?php echo $args['sub_html']; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped by the caller ?></p>
            <?php elseif ( $args['sub'] !== '' ) : ?>
                <p><?php echo esc_html( $args['sub'] ); ?></p>
            <?php endif; ?>
            <?php if ( $args['after'] !== '' ) : ?>
                <div class="gb-os-header-extra"><?php echo $args['after']; // phpcs:ignore WordPress.Security.EscapeOutput -- built by the caller ?></div>
            <?php endif; ?>
        </div>
    <?php
    // The header stays open: the page prints its buttons next, then closes
    // it with gb_os_header_close() (or its own closing tag).
}

function gb_os_header_close() {
    echo "\n    </div>\n";
}

/**
 * Everything waiting on the team, for the "Needs you today" card on the
 * Manager OS dashboard. Only things the team has to do: an application
 * waiting on a referee, or on the cleaner, is not listed.
 *
 * Each item: who, what (plain English), url, button, and optionally
 * 'seen' => cleaner id for a "Looks fine" button.
 */
/**
 * Classify a ticket consistently in Helpdesk, Inbox, the Dashboard and the
 * Needs you panel. A ticket that has been replied to counts as resolved, so a
 * reply sent from the message page (or "Mark replied") closes it everywhere,
 * including tickets answered before replies started resolving them.
 */
function gb_helpdesk_ticket_bucket( $id ) {
    if ( get_post_meta( $id, '_gb_spam', true ) === '1' ) {
        return 'spam';
    }
    $status = get_post_meta( $id, '_gb_helpdesk_status', true );
    if ( $status === 'resolved' ) {
        return 'resolved';
    }
    $replied = trim( (string) get_post_meta( $id, '_gb_responded_date', true ) );
    if ( $replied === '' ) {
        return 'active';
    }
    // Reopened by hand: back on the list until the next reply.
    if ( $status === 'open' && strcmp( $replied, (string) get_post_meta( $id, '_gb_helpdesk_reopened', true ) ) <= 0 ) {
        return 'active';
    }
    return 'resolved';
}

/**
 * Where any message stands, in one word, for Inbox and Helpdesk alike:
 * 'replied', 'resolved' (a ticket closed without a reply) or 'waiting'.
 */
function gb_message_state( $id ) {
    $replied = trim( (string) get_post_meta( $id, '_gb_responded_date', true ) ) !== '';
    if ( get_post_meta( $id, '_gb_is_helpdesk', true ) === '1' ) {
        if ( gb_helpdesk_ticket_bucket( $id ) !== 'resolved' ) {
            return 'waiting';
        }
        return $replied ? 'replied' : 'resolved';
    }
    return $replied ? 'replied' : 'waiting';
}

/**
 * Replying to a ticket resolves it. The reply handler (inc/helpdesk.php) and
 * "Mark replied" both record _gb_responded_date; this closes the ticket at the
 * same moment, so Helpdesk and the Needs you count agree with the Inbox.
 */
function gb_message_reply_resolves_ticket( $meta_id, $object_id, $meta_key, $meta_value ) {
    if ( $meta_key !== '_gb_responded_date' || trim( (string) $meta_value ) === '' ) {
        return;
    }
    if ( get_post_meta( $object_id, '_gb_is_helpdesk', true ) !== '1' ) {
        return;
    }
    update_post_meta( $object_id, '_gb_helpdesk_status', 'resolved' );
}
if ( function_exists( 'add_action' ) ) {
    add_action( 'added_post_meta', 'gb_message_reply_resolves_ticket', 10, 4 );
    add_action( 'updated_post_meta', 'gb_message_reply_resolves_ticket', 10, 4 );
}

/**
 * Dates in Manager OS, one UK style everywhere: "15 Dec 2026", or with the
 * time "15 Dec 2026, 11:56am". Takes a timestamp or anything strtotime reads;
 * an empty or unreadable date gives ''.
 */
function gb_os_date( $ts, $with_time = false ) {
    if ( ! is_numeric( $ts ) ) {
        $ts = $ts ? strtotime( (string) $ts ) : false;
    }
    if ( ! $ts ) {
        return '';
    }
    return date_i18n( $with_time ? 'j M Y, g:ia' : 'j M Y', (int) $ts );
}

/** A post's own date (a message received, a booking made), in the same style. */
function gb_os_post_date( $post_id, $with_time = false ) {
    return gb_os_date( (string) get_post_field( 'post_date', $post_id ), $with_time );
}

/**
 * What each tab is called, so the sidebar, the page title and the phone's top
 * bar all use the same name.
 */
function gb_os_tab_label( $tab ) {
    $labels = array(
        'overview'     => 'Dashboard',
        'dashboard'    => 'Dashboard',
        'needs'        => 'Needs you',
        'analytics'    => 'Analytics',
        'bookings'     => 'Bookings',
        'cleaners'     => 'Cleaners',
        'reviews'      => 'Reviews',
        'members'      => 'Members',
        'pages'        => 'Content',
        'eco-products' => 'Eco Products',
        'blog'         => 'Blog & SEO',
        'support'      => 'Inbox',
        'helpdesk'     => 'Helpdesk',
        'services'     => 'Services',
        'settings'     => 'Settings',
    );
    return isset( $labels[ $tab ] ) ? $labels[ $tab ] : ucwords( str_replace( '-', ' ', (string) $tab ) );
}

function gb_helpdesk_ticket_counts() {
    $counts = array( 'active' => 0, 'resolved' => 0, 'spam' => 0 );
    $ids = get_posts( array(
        'post_type' => 'gb_message', 'post_status' => 'publish',
        'posts_per_page' => -1, 'fields' => 'ids',
        'meta_key' => '_gb_is_helpdesk', 'meta_value' => '1',
    ) );
    foreach ( $ids as $id ) {
        $counts[ gb_helpdesk_ticket_bucket( $id ) ]++;
    }
    return $counts;
}

function gb_manager_todo_items( $include_dismissed = false ) {
    $items = array();
    $now   = current_time( 'timestamp' );

    // Submitted applications: what the team still has to do for each.
    $pending = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => 'pending', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'ASC' ) );
    foreach ( $pending as $id ) {
        if ( function_exists( 'gb_cleaner_is_declined' ) && gb_cleaner_is_declined( $id ) ) {
            continue;
        }
        $revision = [];
        foreach (['_gb_check_id','_gb_check_dbs','_gb_check_refs','_gb_dbs_cert_number','_gb_ref1_requested','_gb_ref2_requested','_gb_ref1_response','_gb_ref2_response','_gb_doc_id','_gb_doc_dbs','_gb_dbs_pending'] as $meta_key) {
            $revision[$meta_key] = get_post_meta($id, $meta_key, true);
        }
        $steps = array();
        if ( get_post_meta( $id, '_gb_check_id', true ) !== '1' ) {
            $steps[] = 'check their photo ID';
        }
        // A DBS still on its way is not something the team can act on yet.
        $dbs_later = function_exists( 'gb_dbs_on_its_way' ) && gb_dbs_on_its_way( $id );
        if ( ! $dbs_later && ( get_post_meta( $id, '_gb_check_dbs', true ) !== '1' || trim( (string) get_post_meta( $id, '_gb_dbs_cert_number', true ) ) === '' ) ) {
            $steps[] = 'check their DBS';
        }
        $asked   = get_post_meta( $id, '_gb_ref1_requested', true ) && get_post_meta( $id, '_gb_ref2_requested', true );
        $replied = get_post_meta( $id, '_gb_ref1_response', true ) || get_post_meta( $id, '_gb_ref2_response', true );
        if ( get_post_meta($id, '_gb_check_refs', true) !== '1' && ! $asked ) {
            $steps[] = 'email their referees';
        } elseif ( $replied && get_post_meta( $id, '_gb_check_refs', true ) !== '1' ) {
            $steps[] = 'read the referee replies';
        }
        $ready = function_exists( 'gb_cleaner_approval_blockers' ) && ! gb_cleaner_approval_blockers( $id );
        if ( $ready ) {
            $items[] = array( 'who' => get_the_title( $id ), 'what' => 'Everything is checked. Ready to go live.', 'url' => gb_vetting_manager_url( $id, 'verification' ), 'button' => 'Set live', 'tone' => 'ok', 'group' => 'applications', 'revision' => $revision );
        } elseif ( $steps ) {
            $what    = ucfirst( implode( ', ', array_slice( $steps, 0, -1 ) ) . ( count( $steps ) > 1 ? ' and ' : '' ) . end( $steps ) ) . '.';
            if ( $dbs_later ) {
                $what .= ' Their DBS is on its way.';
            }
            $items[] = array( 'who' => get_the_title( $id ), 'what' => $what, 'url' => gb_vetting_manager_url( $id, 'verification' ), 'button' => 'Review', 'group' => 'applications', 'revision' => $revision );
        } elseif ( function_exists( 'gb_cleaner_approval_blockers' ) ) {
            // Nothing on the usual list, but still not ready (a referee yet to
            // reply, a DBS on its way, a document missing). Keep them in view
            // rather than letting a sent application drop off the list.
            $blockers = array_slice( (array) gb_cleaner_approval_blockers( $id ), 0, 3 );
            $items[]  = array( 'who' => get_the_title( $id ), 'what' => 'Waiting for: ' . implode( ', ', $blockers ) . '.', 'url' => gb_vetting_manager_url( $id, 'verification' ), 'button' => 'Open', 'group' => 'applications', 'revision' => $revision );
        }
    }

    // Live cleaners: new photos nobody has looked at, and DBS renewals.
    $live = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) );
    foreach ( array_merge( $pending, $live ) as $id ) {
        if (function_exists('gb_cleaner_is_declined') && gb_cleaner_is_declined($id)) { continue; }
        if ( get_post_meta( $id, '_gb_photo_new', true ) ) {
            $items[] = array( 'who' => get_the_title( $id ), 'what' => 'Check it is a clear photo of their face.', 'url' => gb_vetting_manager_url( $id, 'profile' ), 'button' => 'View photo', 'seen' => $id, 'group' => 'photos', 'revision' => get_post_meta( $id, '_gb_photo_new', true ) );
        }
    }
    foreach ( $live as $id ) {
        $due = function_exists( 'gb_dbs_renewal_due' ) ? gb_dbs_renewal_due( $id ) : 0;
        if ( $due && $due <= $now + 30 * DAY_IN_SECONDS ) {
            $items[] = array(
                'who'    => get_the_title( $id ),
                'what'   => ( $due < $now ? 'Overdue since ' : 'Due ' ) . date_i18n( 'j F', $due ) . '. Record their new certificate.',
                'url'    => gb_vetting_manager_url( $id, 'verification' ),
                'button' => 'Open',
                'tone'   => $due < $now ? 'warn' : '',
                'group'  => 'renewals',
            );
        }
    }

    // Customers and cleaners waiting on a reply.
    $tickets = 0;
    $unread  = 0;
    $ticket_ids = array();
    $inbox_ids = array();
    foreach ( get_posts( array( 'post_type' => 'gb_message', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $mid ) {
        if ( get_post_meta( $mid, '_gb_spam', true ) === '1' ) {
            continue;
        }
        if ( get_post_meta( $mid, '_gb_is_helpdesk', true ) === '1' ) {
            if (gb_helpdesk_ticket_bucket($mid) === 'active') { $tickets++; $ticket_ids[] = $mid; }
        } elseif ( trim( (string) get_post_meta( $mid, '_gb_responded_date', true ) ) === '' ) {
            $unread++; $inbox_ids[] = $mid;
        }
    }
    sort($ticket_ids); sort($inbox_ids);
    if ( $tickets ) {
        $items[] = array( 'who' => 'Helpdesk', 'what' => $tickets . ( $tickets === 1 ? ' ticket needs' : ' tickets need' ) . ' a reply.', 'url' => home_url( '/manager-dashboard/?tab=helpdesk' ), 'button' => 'Open', 'group' => 'messages', 'revision' => $ticket_ids );
    }
    if ( $unread ) {
        $items[] = array( 'who' => 'Inbox', 'what' => $unread . ( $unread === 1 ? ' message needs' : ' messages need' ) . ' a reply.', 'url' => home_url( '/manager-dashboard/?tab=support' ), 'button' => 'Reply', 'group' => 'messages', 'revision' => $inbox_ids );
    }

    // Reviews held for approval.
    $reviews = function_exists( 'gb_get_pending_review_count' ) ? (int) gb_get_pending_review_count() : 0;
    if ( $reviews ) {
        $items[] = array( 'who' => '', 'what' => $reviews . ( $reviews === 1 ? ' review is' : ' reviews are' ) . ' waiting for approval.', 'url' => home_url( '/manager-dashboard/?tab=reviews' ), 'button' => 'Approve', 'group' => 'reviews', 'revision' => get_comments( array( 'post_type' => 'gb_cleaner', 'status' => 'hold', 'type' => 'comment', 'fields' => 'ids' ) ) );
    }

    // People waiting to join somewhere you do not recruit yet.
    if ( function_exists( 'gb_waitlist_get' ) ) {
        $waiting_entries = array_values( array_filter( gb_waitlist_get(), static function ( $e ) {
            return empty( $e['invited'] );
        } ) );
        usort($waiting_entries, static function ($a, $b) { return strcmp($a['email'], $b['email']); });
        $waiting = count($waiting_entries);
        if ( $waiting ) {
            $items[] = array( 'who' => '', 'what' => $waiting . ( $waiting === 1 ? ' cleaner wants' : ' cleaners want' ) . ' to join outside your areas.', 'url' => home_url( '/manager-dashboard/?tab=cleaners#gb-waitlist' ), 'button' => 'View & clear', 'group' => 'waiting', 'revision' => $waiting_entries );
        }
    }

    // Applicants who have stopped, and DBS refunds now due (inc/application-steps.php, inc/referrals.php).
    if ( function_exists( 'gb_applicant_stuck_todo_items' ) ) {
        $items = array_merge( $items, gb_applicant_stuck_todo_items() );
    }
    if ( function_exists( 'gb_referral_todo_items' ) ) {
        $items = array_merge( $items, gb_referral_todo_items() );
    }

    $dismissed = (array) get_user_meta( get_current_user_id(), '_gb_needs_dismissed', true );
    $snoozed = (array) get_user_meta(get_current_user_id(), '_gb_needs_snoozed', true);
    $claims = (array) get_option('gb_needs_claims', []);
    foreach ( $items as &$item ) {
        if ($item['group'] === 'reviews') { sort($item['revision']); }
        // Fields named in 'volatile' (such as "4 days ago") change without
        // the task changing, so they are left out of its key: dismissing or
        // snoozing it still holds the next day.
        $hashed = $item;
        foreach ( (array) ( $item['volatile'] ?? array() ) as $field ) { unset( $hashed[ $field ] ); }
        unset( $hashed['volatile'] );
        $item['key'] = hash( 'sha256', serialize( $hashed ) );
        $item['identity'] = hash('sha256', $item['group'] . '|' . $item['url']);
        $item['owner'] = (int) ($claims[$item['identity']] ?? 0);
    }
    unset( $item );
    if ( $include_dismissed ) { return $items; }
    return array_values( array_filter( $items, static function ( $item ) use ( $dismissed, $snoozed ) {
        return ! isset( $dismissed[ $item['key'] ] ) && (int) ($snoozed[$item['key']] ?? 0) <= time();
    } ) );
}

/** The sections of the Needs you today card, in the order they show. */
function gb_manager_todo_groups() {
    return array(
        'applications' => array( 'label' => 'Applications', 'icon' => 'dashicons-id-alt' ),
        'stuck'        => array( 'label' => 'Stuck applications', 'icon' => 'dashicons-clock' ),
        'renewals'     => array( 'label' => 'DBS renewals', 'icon' => 'dashicons-shield' ),
        'refunds'      => array( 'label' => 'DBS refunds', 'icon' => 'dashicons-money-alt' ),
        'photos'       => array( 'label' => 'New photos', 'icon' => 'dashicons-format-image' ),
        'messages'     => array( 'label' => 'Messages', 'icon' => 'dashicons-email-alt' ),
        'reviews'      => array( 'label' => 'Reviews', 'icon' => 'dashicons-star-filled' ),
        'waiting'      => array( 'label' => 'Waiting list', 'icon' => 'dashicons-groups' ),
    );
}


/**
 * One short status line for a Needs you row: the sentence each task carries,
 * trimmed to what fits on a phone. The full sentence stays as the tooltip.
 */
function gb_todo_short_text( array $gb_t ) {
    $what = (string) $gb_t['what'];
    if ( ( $gb_t['group'] ?? '' ) === 'stuck' ) {
        if ( preg_match( '/^Stopped at (Step \d)[^,]*, (\d+ days?) ago\./', $what, $m ) ) {
            return $m[1] . ', ' . $m[2];
        }
        if ( preg_match( '/^Has not confirmed their email, (\d+ days?) ago\./', $what, $m ) ) {
            return 'Email not confirmed, ' . $m[1];
        }
    }
    return rtrim( $what );
}

/**
 * The grouped list inside the Needs you panel: a small heading, icon and count
 * per section, the first three rows in each, and the rest behind "Show all".
 *
 * Each row is the name and a short status, one main action, and a "More" menu
 * for the rest (I'll handle this, Snooze, Dismiss), so the buttons never wrap
 * into a wall.
 */
function gb_render_manager_todo_list( array $gb_todo, $gb_full = false ) {
    $messages = ['saved'=>'Done.', 'restored'=>'Your hidden alerts are back.', 'stale'=>'This changed or was already done. Check the latest list before acting.', 'owned'=>'Another manager has taken this. Refresh to see who is handling it.', 'busy'=>'Another action is being saved. Please try again.', 'invalid'=>'That action is not available for this item.', 'forbidden'=>'You do not have permission to manage these items.'];
    $notice = sanitize_key($_GET['needs_notice'] ?? '');
    $gb_has_hidden = get_user_meta(get_current_user_id(), '_gb_needs_dismissed', true) || get_user_meta(get_current_user_id(), '_gb_needs_snoozed', true);
    ?>
        <?php if (isset($messages[$notice])): ?><p role="status" class="gb-todo-notice"><?php echo esc_html($messages[$notice]); ?></p><?php endif; ?>
        <div class="gb-todo-intro">
            <span>Snooze and Dismiss only change your own list.</span>
            <?php if ($gb_has_hidden): ?>
                <form method="post">
                    <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                    <input type="hidden" name="gb_save_action" value="needs_restore">
                    <button class="gb-todo-link" type="submit">Show hidden</button>
                </form>
            <?php endif; ?>
        </div>
        <?php if (!$gb_todo): ?>
            <div class="gb-todo-empty">Nothing is waiting on you. New applications, referee replies, DBS renewals, new photos and messages will show up here.</div>
        <?php endif; ?>
        <?php
        // Grouped into sections, each with its own heading and count, in a fixed order.
        $gb_todo_groups = function_exists('gb_manager_todo_groups') ? gb_manager_todo_groups() : [];
        $gb_todo_by     = [];
        foreach ($gb_todo as $gb_t) {
            $gb_todo_by[$gb_t['group'] ?? 'other'][] = $gb_t;
        }
        $gb_hidden_form = static function ($gb_action, $gb_key, $gb_label) { ?>
            <form method="post">
                <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                <input type="hidden" name="gb_save_action" value="<?php echo esc_attr($gb_action); ?>">
                <input type="hidden" name="gb_needs_key" value="<?php echo esc_attr($gb_key); ?>">
                <button type="submit" class="gb-todo-menu-item"><?php echo esc_html($gb_label); ?></button>
            </form>
        <?php };
        $gb_row = static function ($gb_t) use ($gb_hidden_form) {
            $gb_phone = !empty($gb_t['phone']) ? preg_replace('/[^0-9+]/', '', $gb_t['phone']) : '';
            $gb_short = gb_todo_short_text($gb_t);
            // The one main action. Everything else goes in the menu.
            $gb_secondary = []; // [url, label]
            if ($gb_t['group'] === 'stuck' && $gb_phone !== '') {
                $gb_primary = ['link', 'tel:' . $gb_phone, 'Call'];
                if (!empty($gb_t['email'])) { $gb_secondary[] = ['mailto:' . $gb_t['email'], 'Email']; }
                $gb_secondary[] = [$gb_t['url'], 'Open application'];
            } elseif ($gb_t['group'] === 'stuck' && !empty($gb_t['email'])) {
                $gb_primary = ['link', 'mailto:' . $gb_t['email'], 'Email'];
                $gb_secondary[] = [$gb_t['url'], 'Open application'];
            } elseif (!empty($gb_t['refund'])) {
                $gb_primary = ['refund'];
                $gb_secondary[] = [$gb_t['url'], 'Open their billing'];
            } elseif ($gb_t['group'] === 'waiting') {
                $gb_primary = ['view'];
            } else {
                $gb_primary = ['link', $gb_t['url'], $gb_t['button']];
            }
            $gb_owner_name = '';
            if ($gb_t['owner']) {
                $gb_owner = get_userdata($gb_t['owner']);
                $gb_owner_name = $gb_owner ? $gb_owner->display_name : 'Former team member';
            }
            $gb_can_claim = !$gb_t['owner'] || $gb_t['owner'] === get_current_user_id() || current_user_can('manage_options');
            ?>
            <div class="gb-todo-row<?php echo !empty($gb_t['tone']) ? ' gb-todo-' . esc_attr($gb_t['tone']) : ''; ?>">
                <div class="gb-todo-text" title="<?php echo esc_attr(trim($gb_t['who'] . ' ' . $gb_t['what'])); ?>">
                    <?php if ($gb_t['who'] !== ''): ?><strong><?php echo esc_html($gb_t['who']); ?></strong><span class="gb-todo-sep" aria-hidden="true">&middot;</span><?php endif; ?><span class="gb-todo-status"><?php echo esc_html($gb_short); ?></span>
                    <?php if ($gb_owner_name !== ''): ?><span class="gb-todo-handling">Handling: <?php echo esc_html($gb_owner_name); ?></span><?php endif; ?>
                </div>
                <div class="gb-todo-actions">
                    <?php if ($gb_primary[0] === 'refund'): ?>
                        <form method="post">
                            <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                            <input type="hidden" name="gb_save_action" value="dbs_refunded">
                            <input type="hidden" name="post_id" value="<?php echo (int) $gb_t['refund']; ?>">
                            <button type="submit" class="gb-btn-primary-os gb-todo-main" onclick="return confirm('Mark this DBS refund as paid?');">Mark refunded</button>
                        </form>
                    <?php elseif ($gb_primary[0] === 'view'): ?>
                        <form method="post">
                            <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                            <input type="hidden" name="gb_save_action" value="needs_view">
                            <input type="hidden" name="gb_needs_key" value="<?php echo esc_attr($gb_t['key']); ?>">
                            <button type="submit" class="gb-btn-primary-os gb-todo-main">View &amp; clear</button>
                        </form>
                    <?php else: ?>
                        <a href="<?php echo esc_url($gb_primary[1], ['http', 'https', 'tel', 'mailto']); ?>" class="gb-btn-primary-os gb-todo-main"><?php echo esc_html($gb_primary[2]); ?></a>
                    <?php endif; ?>
                    <details class="gb-todo-menu">
                        <summary class="gb-btn-small-os" aria-label="<?php echo esc_attr('More actions' . ($gb_t['who'] !== '' ? ' for ' . $gb_t['who'] : '')); ?>"><span class="dashicons dashicons-ellipsis" aria-hidden="true"></span></summary>
                        <div class="gb-todo-menu-list">
                            <?php if (!empty($gb_t['seen'])): ?>
                                <form method="post">
                                    <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                                    <input type="hidden" name="gb_save_action" value="needs_photo">
                                    <input type="hidden" name="gb_needs_key" value="<?php echo esc_attr($gb_t['key']); ?>">
                                    <button type="submit" class="gb-todo-menu-item">Looks fine</button>
                                </form>
                            <?php endif; ?>
                            <?php foreach ($gb_secondary as $gb_s): ?>
                                <a href="<?php echo esc_url($gb_s[0], ['http', 'https', 'tel', 'mailto']); ?>" class="gb-todo-menu-item"><?php echo esc_html($gb_s[1]); ?></a>
                            <?php endforeach; ?>
                            <?php if ($gb_can_claim) { $gb_hidden_form($gb_t['owner'] ? 'needs_release' : 'needs_claim', $gb_t['key'], $gb_t['owner'] ? 'Stop handling this' : 'I’ll handle this'); } ?>
                            <?php $gb_hidden_form('needs_snooze', $gb_t['key'], 'Snooze for 24 hours'); ?>
                            <?php $gb_hidden_form('needs_dismiss', $gb_t['key'], 'Dismiss'); ?>
                        </div>
                    </details>
                </div>
            </div>
        <?php };
        ?>
        <?php foreach ($gb_todo_groups + ['other' => ['label' => 'Other', 'icon' => 'dashicons-flag']] as $gb_gk => $gb_g): ?>
            <?php if (empty($gb_todo_by[$gb_gk])) { continue; } ?>
            <section class="gb-todo-group" id="gb-needs-<?php echo esc_attr($gb_gk); ?>" aria-label="<?php echo esc_attr($gb_g['label']); ?>">
                <div class="gb-todo-group-head">
                    <span class="dashicons <?php echo esc_attr($gb_g['icon']); ?>" aria-hidden="true"></span>
                    <?php echo esc_html($gb_g['label']); ?>
                    <span class="gb-todo-count"><?php echo count($gb_todo_by[$gb_gk]); ?></span>
                </div>
                <?php
                $gb_rows  = $gb_todo_by[$gb_gk];
                // Overdue and ready-to-go-live first, then oldest first.
                $gb_rank  = ['warn' => 0, 'ok' => 1];
                uasort($gb_rows, static function ($a, $b) use ($gb_rank) {
                    return ($gb_rank[$a['tone'] ?? ''] ?? 2) <=> ($gb_rank[$b['tone'] ?? ''] ?? 2);
                });
                $gb_rows  = array_values($gb_rows);
                // The panel shows three per section; the Needs you page shows everything.
                $gb_shown = $gb_full ? $gb_rows : array_slice($gb_rows, 0, 3);
                $gb_more  = $gb_full ? array() : array_slice($gb_rows, 3);
                foreach ($gb_shown as $gb_t) { $gb_row($gb_t); }
                ?>
                <?php if ($gb_more && $gb_gk === 'stuck'): ?>
                    <?php // The tracker shows every stuck applicant with their step, phone and email. ?>
                    <a class="gb-todo-showall" href="<?php echo esc_url(home_url('/manager-dashboard/?tab=cleaners&view=applications&show=stuck')); ?>">Show all <?php echo count($gb_rows); ?></a>
                <?php elseif ($gb_more): ?>
                    <details class="gb-todo-more">
                        <summary><span class="gb-more-show">Show all <?php echo count($gb_rows); ?></span><span class="gb-more-less">Show fewer</span></summary>
                        <?php foreach ($gb_more as $gb_t) { $gb_row($gb_t); } ?>
                    </details>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
        <?php gb_render_needs_history(); ?>
    <?php
}

/** The team's last 100 Needs you actions, folded away. Used by the panel and the page. */
function gb_render_needs_history() {
    ?>
        <?php $history = array_reverse((array) get_option('gb_needs_history', [])); ?>
        <?php if ($history): ?>
            <details class="gb-todo-history">
                <summary>Recent activity</summary>
                <p>The last 100 actions taken here, across the team.</p>
                <ol>
                    <?php foreach ($history as $event): $actor = get_userdata((int)$event['user']); ?>
                        <li>
                            <strong><?php echo esc_html($actor ? $actor->display_name : 'Former team member'); ?></strong>
                            <?php echo esc_html($event['action'] . ': ' . $event['label']); ?><br>
                            <small><?php echo esc_html(wp_date('j M Y, g:ia', (int) $event['at'])); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </details>
        <?php endif; ?>
    <?php
}

/**
 * Needs you, as a page: one standard Manager OS table per section (the same
 * gb-table-os design as every other list), with every action on the row
 * rather than behind a menu, because the page has the room. The slide-out
 * panel on the Dashboard keeps the compact list (gb_render_manager_todo_list).
 */
function gb_render_manager_todo_tables( array $gb_todo ) {
    $messages = ['saved'=>'Done.', 'restored'=>'Your hidden alerts are back.', 'stale'=>'This changed or was already done. Check the latest list before acting.', 'owned'=>'Another manager has taken this. Refresh to see who is handling it.', 'busy'=>'Another action is being saved. Please try again.', 'invalid'=>'That action is not available for this item.', 'forbidden'=>'You do not have permission to manage these items.'];
    $notice   = sanitize_key($_GET['needs_notice'] ?? '');
    $gb_has_hidden = get_user_meta(get_current_user_id(), '_gb_needs_dismissed', true) || get_user_meta(get_current_user_id(), '_gb_needs_snoozed', true);
    $gb_groups = (function_exists('gb_manager_todo_groups') ? gb_manager_todo_groups() : []) + ['other' => ['label' => 'Other', 'icon' => 'dashicons-flag']];
    $gb_by = [];
    foreach ($gb_todo as $gb_t) { $gb_by[$gb_t['group'] ?? 'other'][] = $gb_t; }
    $gb_form = static function ($action, $fields, $label, $class = 'gb-row-btn', $confirm = '') { ?>
        <form method="post" class="gb-inline-form">
            <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
            <input type="hidden" name="gb_save_action" value="<?php echo esc_attr($action); ?>">
            <?php foreach ($fields as $k => $v): ?><input type="hidden" name="<?php echo esc_attr($k); ?>" value="<?php echo esc_attr($v); ?>"><?php endforeach; ?>
            <?php // Come back to this page and tab afterwards, not the Dashboard. ?>
            <input type="hidden" name="gb_needs_page" value="<?php echo esc_attr(sanitize_key($_GET['group'] ?? '') ?: '1'); ?>">
            <button type="submit" class="<?php echo esc_attr($class); ?>"<?php echo $confirm !== '' ? ' onclick="return confirm(' . esc_attr(wp_json_encode($confirm)) . ');"' : ''; ?>><?php echo esc_html($label); ?></button>
        </form>
    <?php };
    ?>
    <?php if (isset($messages[$notice])): ?><div class="gb-os-card gb-needs-notice" role="status"><div class="gb-os-body"><?php echo esc_html($messages[$notice]); ?></div></div><?php endif; ?>
    <div class="gb-needs-toolbar">
        <span>Snooze and Dismiss only change your own list. "I'll handle this" shows the team who has it.</span>
        <?php if ($gb_has_hidden): ?><?php $gb_form('needs_restore', [], 'Show hidden items', 'gb-row-btn'); ?><?php endif; ?>
    </div>
    <?php if (!$gb_todo): ?>
        <div class="gb-os-card"><div class="gb-os-body" style="color:#64748b;">Nothing is waiting on you. New applications, referee replies, DBS renewals, new photos and messages will show up here.</div></div>
    <?php endif; ?>
    <?php
    // One section at a time, chosen with tabs like Settings. The first
    // section with anything in it opens by default.
    $gb_present = array_values(array_filter(array_keys($gb_groups), static function ($k) use ($gb_by) { return !empty($gb_by[$k]); }));
    $gb_want    = sanitize_key($_GET['group'] ?? '');
    $gb_current = in_array($gb_want, $gb_present, true) ? $gb_want : ($gb_present[0] ?? '');
    ?>
    <?php if ($gb_present): ?>
        <div class="gb-filter-bar gb-settings-tabs gb-needs-tabs" role="tablist" aria-label="Needs you sections">
            <?php foreach ($gb_present as $gb_k): ?>
                <a href="<?php echo esc_url(add_query_arg(['tab' => 'needs', 'group' => $gb_k], home_url('/manager-dashboard/'))); ?>" role="tab" aria-selected="<?php echo $gb_k === $gb_current ? 'true' : 'false'; ?>" class="btn-os<?php echo $gb_k === $gb_current ? ' active' : ''; ?>"><?php echo esc_html($gb_groups[$gb_k]['label']); ?> <span class="gb-settings-tab-count"><?php echo count($gb_by[$gb_k]); ?></span></a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php foreach ($gb_groups as $gb_gk => $gb_g): ?>
        <?php if (empty($gb_by[$gb_gk]) || $gb_gk !== $gb_current) { continue; } ?>
        <?php
        $gb_rows = $gb_by[$gb_gk];
        $gb_rank = ['warn' => 0, 'ok' => 1];
        uasort($gb_rows, static function ($a, $b) use ($gb_rank) { return ($gb_rank[$a['tone'] ?? ''] ?? 2) <=> ($gb_rank[$b['tone'] ?? ''] ?? 2); });
        $gb_has_contact = (bool) array_filter($gb_rows, static function ($r) { return !empty($r['phone']) || !empty($r['email']); });
        ?>
        <div class="gb-os-card gb-needs-section" id="gb-needs-<?php echo esc_attr($gb_gk); ?>" style="padding:0;">
            <?php // The tab already names the section; only the stuck list gets a link onwards. ?>
            <?php if ($gb_gk === 'stuck'): ?>
                <div class="gb-needs-section-head">
                    <span>Everyone who has stopped for 3 days or more. The applications tracker shows the step each one reached.</span>
                    <a class="gb-row-btn" href="<?php echo esc_url(home_url('/manager-dashboard/?tab=cleaners&view=applications&show=stuck')); ?>">Open the tracker</a>
                </div>
            <?php endif; ?>
            <table class="gb-table-os gb-table-cards gb-needs-table">
                <thead>
                    <tr>
                        <th><?php echo $gb_gk === 'messages' || $gb_gk === 'waiting' ? 'What' : 'Name'; ?></th>
                        <th>What needs doing</th>
                        <?php if ($gb_has_contact): ?><th>Contact</th><?php endif; ?>
                        <th>Handling</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($gb_rows as $gb_t): ?>
                    <?php
                    $gb_phone = !empty($gb_t['phone']) ? preg_replace('/[^0-9+]/', '', $gb_t['phone']) : '';
                    $gb_owner_name = '';
                    if (!empty($gb_t['owner'])) { $gb_o = get_userdata($gb_t['owner']); $gb_owner_name = $gb_o ? $gb_o->display_name : 'Former team member'; }
                    $gb_mine     = !empty($gb_t['owner']) && (int) $gb_t['owner'] === get_current_user_id();
                    $gb_can_claim = empty($gb_t['owner']) || $gb_mine || current_user_can('manage_options');
                    // The name says who; for count-only items (messages, waiting list) the section does.
                    $gb_name = $gb_t['who'] !== '' ? $gb_t['who'] : $gb_g['label'];
                    ?>
                    <tr class="<?php echo !empty($gb_t['tone']) ? 'gb-needs-' . esc_attr($gb_t['tone']) : ''; ?>">
                        <td class="gb-cell-main" style="white-space:nowrap;"><strong><?php echo esc_html($gb_name); ?></strong></td>
                        <?php
                        // The phone number has its own column here, so not again in the sentence.
                        $gb_what = $gb_has_contact && !empty($gb_t['phone']) ? trim(str_replace(' ' . $gb_t['phone'], '', $gb_t['what'])) : $gb_t['what'];
                        ?>
                        <td data-label="What needs doing"><?php echo esc_html($gb_what); ?></td>
                        <?php if ($gb_has_contact): ?>
                            <td data-label="Contact" style="white-space:nowrap;">
                                <?php if ($gb_phone !== ''): ?><a href="<?php echo esc_url('tel:' . $gb_phone, ['tel']); ?>"><?php echo esc_html($gb_t['phone']); ?></a><br><?php endif; ?>
                                <?php if (!empty($gb_t['email'])): ?><a href="<?php echo esc_url('mailto:' . $gb_t['email'], ['mailto']); ?>"><?php echo esc_html($gb_t['email']); ?></a><?php endif; ?>
                                <?php if ($gb_phone === '' && empty($gb_t['email'])): ?><span style="color:#64748b;">&ndash;</span><?php endif; ?>
                            </td>
                        <?php endif; ?>
                        <td data-label="Handling" style="white-space:nowrap;"><?php echo $gb_owner_name !== '' ? '<span class="pill-active">' . esc_html($gb_mine ? 'You' : $gb_owner_name) . '</span>' : '<span style="color:#64748b;">Nobody yet</span>'; ?></td>
                        <td class="gb-cell-actions" style="text-align:right;">
                            <div class="gb-row-actions">
                                <?php if (!empty($gb_t['refund'])): ?>
                                    <?php $gb_form('dbs_refunded', ['post_id' => (int) $gb_t['refund']], 'Mark refunded', 'gb-row-btn gb-row-btn-primary', 'Mark this DBS refund as paid?'); ?>
                                    <a class="gb-row-btn" href="<?php echo esc_url($gb_t['url']); ?>">Open</a>
                                <?php elseif ($gb_gk === 'waiting'): ?>
                                    <?php $gb_form('needs_view', ['gb_needs_key' => $gb_t['key']], 'View & clear', 'gb-row-btn gb-row-btn-primary'); ?>
                                <?php elseif ($gb_gk === 'stuck'): ?>
                                    <?php if ($gb_phone !== ''): ?><a class="gb-row-btn gb-row-btn-primary" href="<?php echo esc_url('tel:' . $gb_phone, ['tel']); ?>">Call</a><?php endif; ?>
                                    <?php if (!empty($gb_t['email'])): ?><a class="gb-row-btn<?php echo $gb_phone === '' ? ' gb-row-btn-primary' : ''; ?>" href="<?php echo esc_url('mailto:' . $gb_t['email'], ['mailto']); ?>">Email</a><?php endif; ?>
                                    <a class="gb-row-btn" href="<?php echo esc_url($gb_t['url']); ?>">Open</a>
                                <?php else: ?>
                                    <a class="gb-row-btn gb-row-btn-primary" href="<?php echo esc_url($gb_t['url']); ?>"><?php echo esc_html($gb_t['button']); ?></a>
                                <?php endif; ?>
                                <?php if (!empty($gb_t['seen'])) { $gb_form('needs_photo', ['gb_needs_key' => $gb_t['key']], 'Looks fine'); } ?>
                                <?php
                                // Handle, Snooze and Dismiss sit in the row on wide screens
                                // and fold into the ⋯ menu when they would wrap.
                                $gb_extras = [];
                                if ($gb_can_claim) { $gb_extras[] = [!empty($gb_t['owner']) ? 'needs_release' : 'needs_claim', !empty($gb_t['owner']) ? 'Stop handling' : 'I’ll handle this']; }
                                $gb_extras[] = ['needs_snooze', 'Snooze 24h'];
                                $gb_extras[] = ['needs_dismiss', 'Dismiss'];
                                ?>
                                <span class="gb-needs-extras">
                                    <?php foreach ($gb_extras as $gb_x) { $gb_form($gb_x[0], ['gb_needs_key' => $gb_t['key']], $gb_x[1]); } ?>
                                </span>
                                <details class="gb-todo-menu gb-needs-more">
                                    <summary class="gb-row-btn" aria-label="<?php echo esc_attr('More actions for ' . $gb_name); ?>"><span class="dashicons dashicons-ellipsis" aria-hidden="true"></span></summary>
                                    <div class="gb-todo-menu-list">
                                        <?php foreach ($gb_extras as $gb_x) { $gb_form($gb_x[0], ['gb_needs_key' => $gb_t['key']], $gb_x[1], 'gb-todo-menu-item'); } ?>
                                    </div>
                                </details>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
    <?php if (get_option('gb_needs_history')): ?>
        <div class="gb-os-card gb-needs-history-card"><div class="gb-os-body"><?php gb_render_needs_history(); ?></div></div>
    <?php endif; ?>
    <?php
}
