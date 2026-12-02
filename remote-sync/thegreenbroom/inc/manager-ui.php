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
function gb_manager_todo_items() {
    $items = array();
    $now   = current_time( 'timestamp' );

    // Submitted applications: what the team still has to do for each.
    $pending = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => 'pending', 'posts_per_page' => 100, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'ASC' ) );
    foreach ( $pending as $id ) {
        if ( function_exists( 'gb_cleaner_is_declined' ) && gb_cleaner_is_declined( $id ) ) {
            continue;
        }
        $steps = array();
        if ( get_post_meta( $id, '_gb_check_id', true ) !== '1' ) {
            $steps[] = 'check their photo ID';
        }
        if ( get_post_meta( $id, '_gb_check_dbs', true ) !== '1' || trim( (string) get_post_meta( $id, '_gb_dbs_cert_number', true ) ) === '' ) {
            $steps[] = 'check their DBS';
        }
        $asked   = get_post_meta( $id, '_gb_ref1_requested', true ) || get_post_meta( $id, '_gb_ref2_requested', true );
        $replied = get_post_meta( $id, '_gb_ref1_response', true ) || get_post_meta( $id, '_gb_ref2_response', true );
        if ( ! $asked ) {
            $steps[] = 'email their referees';
        } elseif ( $replied && get_post_meta( $id, '_gb_check_refs', true ) !== '1' ) {
            $steps[] = 'read the referee replies';
        }
        $ready = function_exists( 'gb_cleaner_approval_blockers' ) && ! gb_cleaner_approval_blockers( $id );
        if ( $ready ) {
            $items[] = array( 'who' => get_the_title( $id ), 'what' => 'Everything is checked. Ready to go live.', 'url' => gb_vetting_manager_url( $id, 'verification' ), 'button' => 'Set live', 'tone' => 'ok', 'group' => 'applications' );
        } elseif ( $steps ) {
            $what    = ucfirst( implode( ', ', array_slice( $steps, 0, -1 ) ) . ( count( $steps ) > 1 ? ' and ' : '' ) . end( $steps ) ) . '.';
            $items[] = array( 'who' => get_the_title( $id ), 'what' => $what, 'url' => gb_vetting_manager_url( $id, 'verification' ), 'button' => 'Review', 'group' => 'applications' );
        }
    }

    // Live cleaners: new photos nobody has looked at, and DBS renewals.
    $live = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) );
    foreach ( array_merge( $pending, $live ) as $id ) {
        if ( get_post_meta( $id, '_gb_photo_new', true ) ) {
            $items[] = array( 'who' => get_the_title( $id ), 'what' => 'Check it is a clear photo of their face.', 'url' => gb_vetting_manager_url( $id, 'profile' ), 'button' => 'View photo', 'seen' => $id, 'group' => 'photos' );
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
    foreach ( get_posts( array( 'post_type' => 'gb_message', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $mid ) {
        if ( get_post_meta( $mid, '_gb_is_helpdesk', true ) === '1' ) {
            $tickets += sanitize_key( (string) get_post_meta( $mid, '_gb_helpdesk_status', true ) ) !== 'resolved' ? 1 : 0;
        } elseif ( trim( (string) get_post_meta( $mid, '_gb_responded_date', true ) ) === '' ) {
            $unread++;
        }
    }
    if ( $tickets ) {
        $items[] = array( 'who' => 'Helpdesk', 'what' => $tickets . ( $tickets === 1 ? ' ticket is' : ' tickets are' ) . ' still open.', 'url' => home_url( '/manager-dashboard/?tab=helpdesk' ), 'button' => 'Handle', 'group' => 'messages' );
    }
    if ( $unread ) {
        $items[] = array( 'who' => 'Inbox', 'what' => $unread . ( $unread === 1 ? ' message needs' : ' messages need' ) . ' a reply.', 'url' => home_url( '/manager-dashboard/?tab=support' ), 'button' => 'Reply', 'group' => 'messages' );
    }

    // People waiting to join somewhere you do not recruit yet.
    if ( function_exists( 'gb_waitlist_get' ) ) {
        $waiting = count( array_filter( gb_waitlist_get(), static function ( $e ) {
            return empty( $e['invited'] );
        } ) );
        if ( $waiting ) {
            $items[] = array( 'who' => '', 'what' => $waiting . ( $waiting === 1 ? ' cleaner wants' : ' cleaners want' ) . ' to join outside your areas.', 'url' => home_url( '/manager-dashboard/?tab=cleaners#gb-waitlist' ), 'button' => 'View', 'group' => 'waiting' );
        }
    }

    return $items;
}

/** The sections of the Needs you today card, in the order they show. */
function gb_manager_todo_groups() {
    return array(
        'applications' => array( 'label' => 'Applications', 'icon' => 'dashicons-id-alt' ),
        'renewals'     => array( 'label' => 'DBS renewals', 'icon' => 'dashicons-shield' ),
        'photos'       => array( 'label' => 'New photos', 'icon' => 'dashicons-format-image' ),
        'messages'     => array( 'label' => 'Messages', 'icon' => 'dashicons-email-alt' ),
        'waiting'      => array( 'label' => 'Waiting list', 'icon' => 'dashicons-groups' ),
    );
}
