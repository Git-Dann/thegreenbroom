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
/** Classify a ticket consistently in Helpdesk and the Needs you panel. */
function gb_helpdesk_ticket_bucket( $id ) {
    if ( get_post_meta( $id, '_gb_spam', true ) === '1' ) {
        return 'spam';
    }
    return get_post_meta( $id, '_gb_helpdesk_status', true ) === 'resolved' ? 'resolved' : 'active';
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
        $items[] = array( 'who' => 'Helpdesk', 'what' => $tickets . ( $tickets === 1 ? ' ticket is' : ' tickets are' ) . ' still open.', 'url' => home_url( '/manager-dashboard/?tab=helpdesk' ), 'button' => 'Handle', 'group' => 'messages', 'revision' => $ticket_ids );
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
 * The grouped list inside the Needs you panel: a heading, icon and count per
 * section, the first three in each, and the rest behind "Show N more".
 */
function gb_render_manager_todo_list( array $gb_todo ) {
    $messages = ['saved'=>'Action saved.', 'restored'=>'Your hidden alerts have been restored.', 'stale'=>'This item changed or was completed. Review the latest list before acting.', 'owned'=>'Another manager has taken this item. Refresh to see who is handling it.', 'busy'=>'Another action is being saved. Please try again.', 'invalid'=>'That action is not available for this item.', 'forbidden'=>'You do not have permission to manage these items.'];
    $notice = sanitize_key($_GET['needs_notice'] ?? '');
    ?>
        <?php if (isset($messages[$notice])): ?><p role="status" style="padding:12px 24px; background:#f0fdf4;"><?php echo esc_html($messages[$notice]); ?></p><?php endif; ?>
        <p style="padding:0 24px; color:#64748b; font-size:13px;">Dismiss and snooze only affect your list. Ownership is visible to the team. New activity brings alerts back; review and completion happen in the linked record.</p>
        <?php if (get_user_meta(get_current_user_id(), '_gb_needs_dismissed', true) || get_user_meta(get_current_user_id(), '_gb_needs_snoozed', true)): ?>
            <form method="post" style="padding:0 24px 16px;">
                <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                <input type="hidden" name="gb_save_action" value="needs_restore">
                <button class="gb-btn-small-os" type="submit">Restore dismissed / snoozed alerts</button>
            </form>
        <?php endif; ?>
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
        ?>
        <?php foreach ($gb_todo_groups + ['other' => ['label' => 'Other', 'icon' => 'dashicons-flag']] as $gb_gk => $gb_g): ?>
            <?php if (empty($gb_todo_by[$gb_gk])) { continue; } ?>
            <section class="gb-todo-group" aria-label="<?php echo esc_attr($gb_g['label']); ?>">
                <div class="gb-todo-group-head">
                    <span class="dashicons <?php echo esc_attr($gb_g['icon']); ?>" aria-hidden="true"></span>
                    <?php echo esc_html($gb_g['label']); ?>
                    <span class="gb-todo-count"><?php echo count($gb_todo_by[$gb_gk]); ?></span>
                </div>
                <?php
                // The first three show; the rest open in place, so fifty
                // applications is still a short card.
                $gb_rows  = $gb_todo_by[$gb_gk];
                // Overdue and ready-to-go-live first, then oldest first.
                $gb_rank  = ['warn' => 0, 'ok' => 1];
                uasort($gb_rows, static function ($a, $b) use ($gb_rank) {
                    return ($gb_rank[$a['tone'] ?? ''] ?? 2) <=> ($gb_rank[$b['tone'] ?? ''] ?? 2);
                });
                $gb_rows  = array_values($gb_rows);
                $gb_shown = array_slice($gb_rows, 0, 3);
                $gb_more  = array_slice($gb_rows, 3);
                $gb_row = static function ($gb_t) { ?>
                    <div class="gb-todo-row<?php echo !empty($gb_t['tone']) ? ' gb-todo-' . esc_attr($gb_t['tone']) : ''; ?>">
                        <div class="gb-todo-text"><?php if ($gb_t['who'] !== ''): ?><strong><?php echo esc_html($gb_t['who']); ?></strong><?php endif; ?><?php echo esc_html($gb_t['what']); ?>
                            <?php if ($gb_t['owner']): $gb_owner = get_userdata($gb_t['owner']); ?>
                                <small style="display:block; margin-top:6px; color:#166534;">Handling: <?php echo esc_html($gb_owner ? $gb_owner->display_name : 'Former team member'); ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="gb-todo-actions">
                            <?php if (!empty($gb_t['seen'])): ?>
                                <form method="post">
                                    <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                                    <input type="hidden" name="gb_save_action" value="needs_photo">
                                    <input type="hidden" name="gb_needs_key" value="<?php echo esc_attr($gb_t['key']); ?>">
                                    <button type="submit" class="gb-btn-small-os">Looks fine</button>
                                </form>
                            <?php endif; ?>
                            <?php if (!empty($gb_t['phone'])): ?>
                                <a href="<?php echo esc_url('tel:' . preg_replace('/[^0-9+]/', '', $gb_t['phone'])); ?>" class="gb-btn-small-os">Call</a>
                            <?php elseif (!empty($gb_t['email'])): ?>
                                <a href="<?php echo esc_url('mailto:' . $gb_t['email']); ?>" class="gb-btn-small-os">Email</a>
                            <?php endif; ?>
                            <?php if (!empty($gb_t['refund'])): ?>
                                <form method="post">
                                    <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                                    <input type="hidden" name="gb_save_action" value="dbs_refunded">
                                    <input type="hidden" name="post_id" value="<?php echo (int) $gb_t['refund']; ?>">
                                    <button type="submit" class="gb-btn-small-os" onclick="return confirm('Mark this DBS refund as paid?');">Mark refunded</button>
                                </form>
                            <?php endif; ?>
                            <?php if ($gb_t['group'] === 'waiting'): ?>
                                <form method="post">
                                    <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                                    <input type="hidden" name="gb_save_action" value="needs_view">
                                    <input type="hidden" name="gb_needs_key" value="<?php echo esc_attr($gb_t['key']); ?>">
                                    <button type="submit" class="gb-btn-small-os">View &amp; clear</button>
                                </form>
                            <?php else: ?>
                                <a href="<?php echo esc_url($gb_t['url']); ?>" class="gb-btn-small-os"><?php echo esc_html($gb_t['button']); ?></a>
                            <?php endif; ?>
                            <?php if (!$gb_t['owner'] || $gb_t['owner'] === get_current_user_id() || current_user_can('manage_options')): ?>
                                <form method="post">
                                    <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                                    <input type="hidden" name="gb_save_action" value="<?php echo $gb_t['owner'] ? 'needs_release' : 'needs_claim'; ?>">
                                    <input type="hidden" name="gb_needs_key" value="<?php echo esc_attr($gb_t['key']); ?>">
                                    <button type="submit" class="gb-btn-small-os"><?php echo $gb_t['owner'] ? 'Release' : 'I’ll handle this'; ?></button>
                                </form>
                            <?php endif; ?>
                            <form method="post">
                                <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                                <input type="hidden" name="gb_save_action" value="needs_snooze">
                                <input type="hidden" name="gb_needs_key" value="<?php echo esc_attr($gb_t['key']); ?>">
                                <button type="submit" class="gb-btn-small-os">Snooze 24h</button>
                            </form>
                            <form method="post">
                                <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>
                                <input type="hidden" name="gb_save_action" value="needs_dismiss">
                                <input type="hidden" name="gb_needs_key" value="<?php echo esc_attr($gb_t['key']); ?>">
                                <button type="submit" class="gb-btn-small-os">Dismiss</button>
                            </form>
                        </div>
                    </div>
                <?php };
                foreach ($gb_shown as $gb_t) { $gb_row($gb_t); }
                ?>
                <?php if ($gb_more): ?>
                    <details class="gb-todo-more">
                        <summary><span class="gb-more-show">Show <?php echo count($gb_more); ?> more</span><span class="gb-more-less">Show fewer</span></summary>
                        <?php foreach ($gb_more as $gb_t) { $gb_row($gb_t); } ?>
                    </details>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
        <?php $history = array_reverse((array) get_option('gb_needs_history', [])); ?>
        <?php if ($history): ?>
            <details style="padding:16px 24px; border-top:1px solid #e2e8f0;">
                <summary>Recent activity</summary>
                <p style="font-size:12px; color:#64748b;">Last 100 task-centre actions across the team.</p>
                <ol style="padding-left:20px; font-size:12px;">
                    <?php foreach ($history as $event): $actor = get_userdata((int)$event['user']); ?>
                        <li style="margin-bottom:12px; overflow-wrap:anywhere;">
                            <strong><?php echo esc_html($actor ? $actor->display_name : 'Former team member'); ?></strong>
                            <?php echo esc_html($event['action'] . ' — ' . $event['label']); ?><br>
                            <small><?php echo esc_html(wp_date('j M Y, g:ia', $event['at'])); ?></small>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </details>
        <?php endif; ?>
    <?php
}
