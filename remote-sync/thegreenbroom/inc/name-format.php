<?php
/**
 * Tidy the capital letters in people's names.
 *
 * Applicants often type their name all in lower case ("olivia colligan"), and
 * it then appears that way on their public profile and across Manager OS.
 * Only words typed entirely in lower case are touched, so a name someone took
 * care over (McDonald, DeShawn, MacLeod, VAN) is left exactly as they typed it.
 * Small joining words in the middle of a name (da, de, van, von...) stay lower
 * case, as they usually are: "maria da silva" becomes "Maria da Silva".
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function gb_tidy_person_name( $name ) {
    $name = trim( preg_replace( '/\s+/u', ' ', (string) $name ) );
    if ( $name === '' || strpos( $name, '@' ) !== false ) {
        return $name; // Empty, or an email address standing in for a name.
    }

    $lower     = function_exists( 'mb_strtolower' ) ? static function ( $s ) { return mb_strtolower( $s, 'UTF-8' ); } : 'strtolower';
    $upper     = function_exists( 'mb_strtoupper' ) ? static function ( $s ) { return mb_strtoupper( $s, 'UTF-8' ); } : 'strtoupper';
    $particles = array( 'da', 'das', 'de', 'del', 'della', 'der', 'des', 'di', 'do', 'dos', 'du', 'la', 'le', 'van', 'von', 'den', 'ter', 'bin', 'binti', 'al', 'el' );

    $words = explode( ' ', $name );
    $last  = count( $words ) - 1;
    foreach ( $words as $i => $word ) {
        if ( $lower( $word ) !== $word ) {
            continue; // Already has capitals: leave it as typed.
        }
        if ( $i > 0 && $i < $last && in_array( $word, $particles, true ) ) {
            continue;
        }
        // Start of the word, and after a hyphen or apostrophe: o'brien, smith-jones.
        $words[ $i ] = preg_replace_callback( "/(^|[-'\x{2019}])(\p{Ll})/u", static function ( $m ) use ( $upper ) {
            return $m[1] . $upper( $m[2] );
        }, $word );
    }

    return implode( ' ', $words );
}

/** The first name alone, for greetings: "Hello, Patricia!" */
function gb_first_name_only( $name ) {
    $name = gb_tidy_person_name( $name );
    $parts = explode( ' ', $name );
    return $parts[0];
}

/**
 * One-off: tidy the names already saved on cleaner profiles and on cleaner
 * and customer accounts. Written straight to the database so nothing else
 * (emails, stats, Stripe syncs) is set off by "saving" a profile.
 */
function gb_tidy_existing_names() {
    global $wpdb;
    if ( get_option( 'gb_names_tidied_v1' ) ) {
        return;
    }

    $posts = $wpdb->get_results( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = 'gb_cleaner' AND post_status <> 'trash'" );
    foreach ( (array) $posts as $row ) {
        $tidy = gb_tidy_person_name( $row->post_title );
        if ( $tidy !== '' && $tidy !== $row->post_title ) {
            $wpdb->update( $wpdb->posts, array( 'post_title' => $tidy ), array( 'ID' => (int) $row->ID ) );
            clean_post_cache( (int) $row->ID );
        }
    }

    $users = get_users( array( 'role__in' => array( 'gb_cleaner', 'gb_customer' ), 'fields' => array( 'ID', 'display_name' ) ) );
    foreach ( $users as $user ) {
        foreach ( array( 'first_name', 'last_name' ) as $key ) {
            $value = (string) get_user_meta( $user->ID, $key, true );
            $tidy  = gb_tidy_person_name( $value );
            if ( $tidy !== $value ) {
                update_user_meta( $user->ID, $key, $tidy );
            }
        }
        $tidy = gb_tidy_person_name( $user->display_name );
        if ( $tidy !== '' && $tidy !== $user->display_name && ! is_email( $user->display_name ) ) {
            $wpdb->update( $wpdb->users, array( 'display_name' => $tidy ), array( 'ID' => (int) $user->ID ) );
            clean_user_cache( (int) $user->ID );
        }
    }

    update_option( 'gb_names_tidied_v1', 1, false );
}
