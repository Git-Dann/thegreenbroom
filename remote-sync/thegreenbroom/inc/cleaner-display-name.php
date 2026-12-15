<?php
/**
 * How a cleaner's name appears to the public, and an avatar when there is
 * no photo.
 *
 * Some cleaners are uncomfortable with their full name and face on a public
 * website: they are private people, or do not want everyone they know finding
 * them. So each cleaner chooses how customers see them:
 *
 *   'initial'  first name and initial, "Cara J."   (the default)
 *   'full'     their full name, "Cara Jones"
 *
 * This is a privacy choice, nothing more. The Green Broom always holds their
 * full, verified identity: Manager OS, the checks, Stripe payouts and their
 * own account all use the real name. Only the public pages (profile,
 * listings, booking, page titles) and customer emails use the display name.
 *
 * The web address follows the choice too (/cleaner/cara-j-121/ rather than
 * /cleaner/cara-jones/), because a surname in the address would defeat the
 * point. WordPress remembers old addresses and redirects them, so links
 * already shared keep working.
 *
 * And a profile photo stays optional: without one, customers see a tidy
 * initials avatar instead of a grey silhouette.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** 'initial' or 'full'. */
function gb_cleaner_name_display( $cleaner_id ) {
    $mode = (string) get_post_meta( (int) $cleaner_id, '_gb_name_display', true );
    return in_array( $mode, array( 'initial', 'full' ), true ) ? $mode : (string) apply_filters( 'gb_default_name_display', 'initial' );
}

/** "Cara Jones" as the chosen mode: "Cara J." or "Cara Jones". One word stays as it is. */
function gb_public_name_from( $full, $mode = 'initial' ) {
    $full  = trim( preg_replace( '/\s+/', ' ', (string) $full ) );
    $words = $full === '' ? array() : explode( ' ', $full );
    if ( $mode === 'full' || count( $words ) < 2 ) {
        return $full;
    }
    $last    = end( $words );
    $initial = function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $last, 0, 1 ) ) : strtoupper( substr( $last, 0, 1 ) );
    return $words[0] . ' ' . $initial . '.';
}

/** The name customers see. */
function gb_cleaner_public_name( $cleaner_id ) {
    return gb_public_name_from( get_post_field( 'post_title', (int) $cleaner_id, 'raw' ), gb_cleaner_name_display( $cleaner_id ) );
}

/** Up to two letters for the avatar: "CJ". */
function gb_cleaner_initials( $cleaner_id ) {
    $words = preg_split( '/\s+/', trim( (string) get_post_field( 'post_title', (int) $cleaner_id, 'raw' ) ) );
    $words = array_values( array_filter( (array) $words ) );
    if ( ! $words ) {
        return '?';
    }
    $first = $words[0];
    $last  = count( $words ) > 1 ? end( $words ) : '';
    $pick  = static function ( $w ) {
        return function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $w, 0, 1 ) ) : strtoupper( substr( $w, 0, 1 ) );
    };
    return $pick( $first ) . ( $last !== '' ? $pick( $last ) : '' );
}

/* --------------------------------------------------------------------------
 * Public pages use the display name
 * ------------------------------------------------------------------------ */

/**
 * True while a public page is being built. Manager OS and wp-admin keep the
 * full name. Decided once per request, after WordPress knows which page it is.
 */
function gb_public_names_active() {
    return ! empty( $GLOBALS['gb_public_names'] );
}

add_action( 'template_redirect', function () {
    // Manager OS, wp-admin and the cleaner's own account pages keep the full
    // name: emails to the team are often sent from those requests, and the
    // cleaner signs their terms with their real name.
    $private = array(
        'page-manager-dashboard.php', 'page-cleaner-dashboard.php', 'page-edit-profile.php',
        'page-verify-profile.php', 'page-schedule.php', 'page-inbox.php', 'page-settings.php',
        'page-contact-support.php',
    );
    $is_private = is_page( 'manager-dashboard' );
    foreach ( $private as $template ) {
        $is_private = $is_private || is_page_template( $template );
    }
    // Pages that use a template by name (/verify-profile/ loads
    // page-verify-profile.php) have no template saved, so check the slug too,
    // as gb_is_account_gated_request() does.
    if ( ! $is_private && is_page() ) {
        $slug       = (string) get_post_field( 'post_name', get_queried_object_id() );
        $is_private = $slug !== '' && in_array( 'page-' . $slug . '.php', $private, true );
    }
    $GLOBALS['gb_public_names'] = ! is_admin() && ! $is_private;
}, 1 );

/** A cleaner's title on public pages is their display name. */
function gb_filter_cleaner_public_title( $title, $post_id = 0 ) {
    if ( ! gb_public_names_active() || ! $post_id || get_post_type( $post_id ) !== 'gb_cleaner' ) {
        return $title;
    }
    return esc_html( gb_cleaner_public_name( $post_id ) );
}
add_filter( 'the_title', 'gb_filter_cleaner_public_title', 20, 2 );

add_filter( 'single_post_title', function ( $title, $post ) {
    return ( $post instanceof WP_Post ) ? gb_filter_cleaner_public_title( $title, $post->ID ) : $title;
}, 20, 2 );

/* --------------------------------------------------------------------------
 * A web address without the surname
 * ------------------------------------------------------------------------ */

/** The address a cleaner's profile should have for their chosen display. */
function gb_cleaner_public_slug( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    $name       = gb_cleaner_public_name( $cleaner_id );
    return gb_cleaner_name_display( $cleaner_id ) === 'full'
        ? sanitize_title( $name )
        : sanitize_title( str_replace( '.', '', $name ) . ' ' . $cleaner_id );
}

/**
 * Bring the profile address in line with the display choice. WordPress saves
 * the old address and redirects it (wp_old_slug_redirect), so nothing that
 * was shared breaks.
 */
function gb_sync_cleaner_slug( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    if ( get_post_type( $cleaner_id ) !== 'gb_cleaner' ) {
        return;
    }
    $want = gb_cleaner_public_slug( $cleaner_id );
    $have = (string) get_post_field( 'post_name', $cleaner_id );
    if ( $want === '' || $have === $want || ( gb_cleaner_name_display( $cleaner_id ) === 'full' && preg_match( '/^' . preg_quote( $want, '/' ) . '(-\d+)?$/', $have ) ) ) {
        return;
    }
    /*
     * Only the address changes. wp_update_post() would also stamp the post
     * as modified now, and "last modified" is how the site tells an
     * abandoned application from an active one (gb_cleaner_last_activity:
     * stuck reminders, and deleting old documents), so it is set directly.
     * The old address is kept, as WordPress itself does, so it redirects.
     */
    global $wpdb;
    if ( function_exists( 'wp_unique_post_slug' ) && isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'update' ) && ! empty( $wpdb->posts ) ) {
        $status = (string) get_post_status( $cleaner_id );
        $want   = wp_unique_post_slug( $want, $cleaner_id, $status === 'publish' ? 'publish' : 'draft', 'gb_cleaner', 0 );
        if ( $have !== '' && $status === 'publish' ) {
            $old = (array) get_post_meta( $cleaner_id, '_wp_old_slug' );
            if ( ! in_array( $have, $old, true ) ) {
                add_post_meta( $cleaner_id, '_wp_old_slug', $have );
            }
        }
        $wpdb->update( $wpdb->posts, array( 'post_name' => $want ), array( 'ID' => $cleaner_id ) );
        clean_post_cache( $cleaner_id );
        return;
    }
    wp_update_post( array( 'ID' => $cleaner_id, 'post_name' => $want ) );
}

/** Save a cleaner's choice and update the address to match. */
function gb_set_cleaner_name_display( $cleaner_id, $mode ) {
    $mode = in_array( $mode, array( 'initial', 'full' ), true ) ? $mode : 'initial';
    update_post_meta( (int) $cleaner_id, '_gb_name_display', $mode );
    gb_sync_cleaner_slug( $cleaner_id );
}

/** One-off: give every existing cleaner an address that matches their display name. */
function gb_sync_all_cleaner_slugs() {
    foreach ( get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => array( 'publish', 'pending', 'draft' ), 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $id ) {
        gb_sync_cleaner_slug( $id );
    }
}

/* --------------------------------------------------------------------------
 * Avatar
 * ------------------------------------------------------------------------ */

/**
 * The cleaner's photo, or an initials avatar in the brand green when they
 * have not added one. $class is added to either, so it can take the place
 * of the image it replaces.
 */
function gb_cleaner_avatar_html( $cleaner_id, $size = 'medium', $class = '' ) {
    $cleaner_id = (int) $cleaner_id;
    $name       = gb_cleaner_public_name( $cleaner_id );
    if ( has_post_thumbnail( $cleaner_id ) ) {
        return get_the_post_thumbnail( $cleaner_id, $size, array( 'class' => $class, 'alt' => $name . ' profile photo' ) );
    }
    return '<span class="gb-avatar-initials ' . esc_attr( $class ) . '" role="img" aria-label="' . esc_attr( $name ) . '"><span aria-hidden="true">' . esc_html( gb_cleaner_initials( $cleaner_id ) ) . '</span></span>';
}
