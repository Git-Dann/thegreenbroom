<?php
/**
 * Recommend a cleaner, and the DBS refund that comes with it.
 *
 * Nick's idea: a cleaner who recommends someone gets THEIR OWN DBS fee
 * refunded once the person they recommended is verified and has started
 * work (Nick, December 2026: "the DBS refund to the original cleaner, not
 * the referred one"). Once per recommending cleaner: it is their one DBS
 * fee that is paid back. This file:
 *
 *   - gives every live cleaner a personal link to share
 *     (/register/?type=cleaner&ref=CODE);
 *   - records who recommended a new cleaner, from that link or from a name
 *     they type on sign-up or in their application;
 *   - works out when the refund is due (verified, live and a first paid job
 *     done) so it can show in Needs you, and records it once paid;
 *   - thanks the cleaner who made the recommendation when it goes live.
 *
 * The refund itself is paid by the team outside the site (it is a small
 * amount to a known person); the site makes sure nobody is forgotten.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* --------------------------------------------------------------------------
 * Codes and links
 * ------------------------------------------------------------------------ */

/** A cleaner's personal referral code, created the first time it is asked for. */
function gb_referral_code_for_cleaner( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    $code       = (string) get_post_meta( $cleaner_id, '_gb_ref_code', true );
    if ( $code !== '' ) {
        return $code;
    }
    // No 0/O or 1/I/L, so a code read out over the phone cannot be misheard.
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    for ( $try = 0; $try < 20; $try++ ) {
        $code = '';
        for ( $i = 0; $i < 6; $i++ ) {
            $code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
        }
        if ( ! gb_referral_cleaner_by_code( $code, false ) ) {
            update_post_meta( $cleaner_id, '_gb_ref_code', $code );
            return $code;
        }
    }
    return '';
}

/** The cleaner a code belongs to (live cleaners only, unless $live_only is false), or 0. */
function gb_referral_cleaner_by_code( $code, $live_only = true ) {
    $code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
    if ( strlen( $code ) !== 6 ) {
        return 0;
    }
    $ids = get_posts( array(
        'post_type'      => 'gb_cleaner',
        'post_status'    => $live_only ? 'publish' : array( 'publish', 'pending', 'draft' ),
        'posts_per_page' => 1,
        'fields'         => 'ids',
        'meta_query'     => array( array( 'key' => '_gb_ref_code', 'value' => $code ) ),
    ) );
    return $ids ? (int) $ids[0] : 0;
}

/** The link a cleaner shares. */
function gb_referral_link( $cleaner_id ) {
    $code = gb_referral_code_for_cleaner( $cleaner_id );
    return $code !== '' ? add_query_arg( array( 'type' => 'cleaner', 'ref' => $code ), home_url( '/register/' ) ) : '';
}

/* --------------------------------------------------------------------------
 * Who recommended whom
 * ------------------------------------------------------------------------ */

/** Record the recommendation on a new cleaner's profile at sign-up. */
function gb_referral_capture_on_register( $new_cleaner_id, $code, $text ) {
    $new_cleaner_id = (int) $new_cleaner_id;
    $referrer       = gb_referral_cleaner_by_code( $code );
    if ( $referrer && $referrer !== $new_cleaner_id ) {
        update_post_meta( $new_cleaner_id, '_gb_referred_by_cleaner', $referrer );
        update_post_meta( $new_cleaner_id, '_gb_referred_at', current_time( 'mysql' ) );
        return;
    }
    gb_referral_set_text( $new_cleaner_id, $text );
}

/**
 * The name they typed for whoever recommended them. Ignored once a referral
 * link has been recorded, so a link cannot be overwritten by a typed name.
 */
function gb_referral_set_text( $cleaner_id, $text ) {
    $cleaner_id = (int) $cleaner_id;
    if ( (int) get_post_meta( $cleaner_id, '_gb_referred_by_cleaner', true ) ) {
        return;
    }
    $text = trim( sanitize_text_field( (string) $text ) );
    $text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 80 ) : substr( $text, 0, 80 );
    if ( $text === '' ) {
        delete_post_meta( $cleaner_id, '_gb_referred_by_text' );
        return;
    }
    if ( (string) get_post_meta( $cleaner_id, '_gb_referred_by_text', true ) !== $text ) {
        update_post_meta( $cleaner_id, '_gb_referred_by_text', $text );
        update_post_meta( $cleaner_id, '_gb_referred_at', current_time( 'mysql' ) );
    }
}

/** Was this cleaner recommended by someone? */
function gb_cleaner_is_referred( $cleaner_id ) {
    return (int) get_post_meta( (int) $cleaner_id, '_gb_referred_by_cleaner', true ) > 0
        || trim( (string) get_post_meta( (int) $cleaner_id, '_gb_referred_by_text', true ) ) !== '';
}

/** True when the recommendation is a name they typed, not a referral link, so the team should check it. */
function gb_referral_is_typed( $cleaner_id ) {
    return ! (int) get_post_meta( (int) $cleaner_id, '_gb_referred_by_cleaner', true ) && gb_cleaner_is_referred( $cleaner_id );
}

/** Who recommended them, in words ('' when nobody). */
function gb_referral_source_label( $cleaner_id ) {
    $referrer = (int) get_post_meta( (int) $cleaner_id, '_gb_referred_by_cleaner', true );
    if ( $referrer && get_post_type( $referrer ) === 'gb_cleaner' ) {
        return (string) get_the_title( $referrer );
    }
    return trim( (string) get_post_meta( (int) $cleaner_id, '_gb_referred_by_text', true ) );
}

/** The cleaners a cleaner has recommended (ids), from their link: everyone who signed up, or only those now live. */
function gb_referrals_made_by( $cleaner_id, $live_only = false ) {
    return get_posts( array(
        'post_type'      => 'gb_cleaner',
        'post_status'    => $live_only ? 'publish' : array( 'publish', 'pending', 'draft' ),
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => array( array( 'key' => '_gb_referred_by_cleaner', 'value' => (int) $cleaner_id ) ),
    ) );
}

/* --------------------------------------------------------------------------
 * The DBS refund
 * ------------------------------------------------------------------------ */

/**
 * When the cleaner's first paid job started (timestamp), or 0. A job counts
 * once it is paid or confirmed, has not been cancelled or abandoned, and its
 * start time has passed: "verified and begins work".
 */
function gb_cleaner_first_paid_job( $cleaner_id ) {
    $ids = get_posts( array(
        'post_type'      => 'gb_booking',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => array( array( 'key' => '_gb_booking_cleaner_id', 'value' => (int) $cleaner_id ) ),
    ) );
    $now   = current_time( 'timestamp' );
    $first = 0;
    foreach ( $ids as $bid ) {
        $flow = (string) get_post_meta( $bid, '_gb_booking_status', true );
        $paid = (string) get_post_meta( $bid, '_gb_payment_status', true ) === 'paid';
        if ( in_array( $flow, array( 'cancelled', 'abandoned' ), true ) || ! ( $paid || $flow === 'confirmed' ) ) {
            continue;
        }
        $start = strtotime( get_post_meta( $bid, '_gb_booking_date', true ) . ' ' . ( get_post_meta( $bid, '_gb_booking_time', true ) ?: '00:00' ) );
        if ( $start && $start <= $now && ( ! $first || $start < $first ) ) {
            $first = $start;
        }
    }
    return $first;
}

/** True once a recommended cleaner is live, fully verified and has done a paid job. */
function gb_referral_qualified( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    $verified   = get_post_status( $cleaner_id ) === 'publish'
        && ( ! function_exists( 'gb_cleaner_is_fully_verified' ) || gb_cleaner_is_fully_verified( $cleaner_id ) );
    return $verified && gb_cleaner_first_paid_job( $cleaner_id ) > 0;
}

/**
 * The DBS refund that recommending this cleaner earns the person who
 * recommended them. Asked of the RECOMMENDED cleaner; the money goes to
 * the recommender.
 *   ''          not recommended by anyone
 *   'waiting'   not yet verified, live and worked
 *   'due'       pay the recommender's DBS fee now
 *   'refunded'  paid, for this recommendation
 *   'already'   the recommender's DBS fee was already paid back for an
 *               earlier recommendation (once per recommender)
 */
function gb_dbs_refund_state( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    if ( ! gb_cleaner_is_referred( $cleaner_id ) ) {
        return '';
    }
    if ( (string) get_post_meta( $cleaner_id, '_gb_dbs_refunded', true ) !== '' ) {
        return 'refunded';
    }
    $referrer = (int) get_post_meta( $cleaner_id, '_gb_referred_by_cleaner', true );
    if ( $referrer && (string) get_post_meta( $referrer, '_gb_own_dbs_refunded', true ) !== '' ) {
        return 'already';
    }
    return gb_referral_qualified( $cleaner_id ) ? 'due' : 'waiting';
}

/** The recommender's own DBS refund, asked of the recommender: '', 'due' or 'refunded'. */
function gb_referrer_refund_state( $referrer_id ) {
    $referrer_id = (int) $referrer_id;
    if ( (string) get_post_meta( $referrer_id, '_gb_own_dbs_refunded', true ) !== '' ) {
        return 'refunded';
    }
    foreach ( gb_referrals_made_by( $referrer_id, true ) as $id ) {
        if ( gb_dbs_refund_state( $id ) === 'due' ) {
            return 'due';
        }
    }
    return '';
}

/**
 * The team has paid the refund this recommendation earned. Recorded on the
 * recommended cleaner (which recommendation it was for) and, for a link
 * referral, on the recommender (so it is paid once).
 */
function gb_mark_dbs_refunded( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    if ( gb_dbs_refund_state( $cleaner_id ) !== 'due' ) {
        return false;
    }
    $now = current_time( 'mysql' );
    update_post_meta( $cleaner_id, '_gb_dbs_refunded', $now );
    update_post_meta( $cleaner_id, '_gb_dbs_refunded_by', get_current_user_id() );
    $referrer = (int) get_post_meta( $cleaner_id, '_gb_referred_by_cleaner', true );
    if ( $referrer ) {
        update_post_meta( $referrer, '_gb_own_dbs_refunded', $now );
        update_post_meta( $referrer, '_gb_own_dbs_refund_for', $cleaner_id );
    }
    if ( function_exists( 'gb_vetting_log' ) ) {
        gb_vetting_log( $referrer ? $referrer : $cleaner_id, 'dbs_refunded', array( 'for_recommending' => get_the_title( $cleaner_id ) ) );
    }
    return true;
}

/** Needs you: every recommender whose DBS refund is now due. */
function gb_referral_todo_items() {
    $items = array();
    $ids   = get_posts( array(
        'post_type'      => 'gb_cleaner',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_query'     => array(
            'relation' => 'OR',
            array( 'key' => '_gb_referred_by_cleaner', 'compare' => 'EXISTS' ),
            array( 'key' => '_gb_referred_by_text', 'compare' => 'EXISTS' ),
        ),
    ) );
    $seen = array();
    foreach ( $ids as $id ) {
        if ( gb_dbs_refund_state( $id ) !== 'due' ) {
            continue;
        }
        $referrer = (int) get_post_meta( $id, '_gb_referred_by_cleaner', true );
        // One refund per recommender, however many of their recommendations qualify.
        if ( $referrer && isset( $seen[ $referrer ] ) ) {
            continue;
        }
        $seen[ $referrer ] = true;
        $first    = date_i18n( 'j F', gb_cleaner_first_paid_job( $id ) );
        $items[]  = array(
            // The refund is the recommender's, so they are who the item is about.
            'who'      => $referrer ? get_the_title( $referrer ) : '"' . gb_referral_source_label( $id ) . '"',
            // A typed name has not been checked by anyone, so say so: a link
            // proves the recommendation, a name needs a quick word first.
            'what'     => $referrer
                ? 'Recommended ' . get_the_title( $id ) . ', who is verified and did their first job on ' . $first . '. Refund ' . ( function_exists( 'gb_vetting_first_name' ) ? gb_vetting_first_name( $referrer ) : get_the_title( $referrer ) ) . '\'s DBS fee.'
                : get_the_title( $id ) . ' typed this name as who recommended them (not from a link), and is verified with their first job done on ' . $first . '. Find that cleaner, then refund their DBS fee.',
            'url'      => function_exists( 'gb_vetting_manager_url' ) ? gb_vetting_manager_url( $referrer ? $referrer : $id, 'billing' ) : home_url( '/manager-dashboard/?tab=cleaners&action=edit&id=' . ( $referrer ? $referrer : $id ) ),
            'button'   => 'Open',
            'group'    => 'refunds',
            'refund'   => $id,
            'revision' => array( 'refund', $id ),
        );
    }
    return $items;
}

/* --------------------------------------------------------------------------
 * Saying thank you
 * ------------------------------------------------------------------------ */

/** The first time a recommended cleaner goes live, thank whoever recommended them. */
function gb_referral_on_live( $new_status, $old_status, $post ) {
    if ( ! $post || $post->post_type !== 'gb_cleaner' || $new_status !== 'publish' || $old_status === 'publish' ) {
        return;
    }
    $referrer = (int) get_post_meta( $post->ID, '_gb_referred_by_cleaner', true );
    if ( ! $referrer || get_post_meta( $post->ID, '_gb_referrer_thanked', true ) ) {
        return;
    }
    $user = get_userdata( (int) get_post_field( 'post_author', $referrer ) );
    if ( ! $user || ! is_email( $user->user_email ) || ! function_exists( 'gb_vetting_send' ) ) {
        return;
    }
    gb_referral_send_thanks( $user->user_email, $post->ID, $referrer );
    update_post_meta( $post->ID, '_gb_referrer_thanked', current_time( 'mysql' ) );
}
add_action( 'transition_post_status', 'gb_referral_on_live', 30, 3 );

/** The thank-you to the cleaner who made the recommendation. */
function gb_referral_send_thanks( $to, $referred_id, $referrer ) {
    $post      = get_post( $referred_id );
    $new_first = function_exists( 'gb_vetting_first_name' ) ? gb_vetting_first_name( $post->ID ) : get_the_title( $post->ID );
    return gb_vetting_send( $to, $new_first . ' has joined The Green Broom', array(
        'Hi ' . ( function_exists( 'gb_vetting_first_name' ) ? gb_vetting_first_name( $referrer ) : '' ) . ',',
        '',
        $new_first . ', who you recommended, has been verified and is now live on The Green Broom. Thank you for helping us grow a team of cleaners customers can trust.',
        '',
        (string) get_post_meta( $referrer, '_gb_own_dbs_refunded', true ) === ''
            ? 'As a thank you, once ' . $new_first . ' has done their first job we will refund the cost of your DBS certificate. We will be in touch to arrange it.'
            : 'You have already had your DBS refunded for an earlier recommendation, so this one is a big thank you from us.',
        '',
        'Know anyone else? Share your link:',
        gb_referral_link( $referrer ),
        '',
        'The Green Broom',
    ) );
}
