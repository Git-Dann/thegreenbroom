<?php
/**
 * Undo reference ticks nobody actually gave (December 2026).
 *
 * Until 2 December the "2 references verified" box ticked itself whenever an
 * applicant had typed in two referee names. Saving their profile in Manager OS
 * then stored that tick as if a manager had confirmed it, which is how Aakash
 * showed as having verified references when nobody had contacted his
 * referees. PR #52 stopped new automatic ticks, but the saved ones stayed.
 *
 * A genuine tick leaves a trace: a "Check marked as passed: Two references"
 * entry in the cleaner's audit trail, made by a signed-in manager. An
 * automatic one never did, because the box already looked ticked before the
 * save. So:
 *
 *   - Applicants (not live) with a tick but no such entry have it removed,
 *     with a note in their audit trail saying why.
 *   - Live cleaners keep their tick, so nobody loses a badge overnight, but
 *     are listed for a manager to confirm. The prompt disappears for each one
 *     as soon as their profile is saved with a decision.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const GB_REFS_TO_CONFIRM_OPTION = 'gb_refs_to_confirm';

/** Whether a manager has ever recorded ticking this cleaner's references. */
function gb_refs_tick_was_recorded( $cleaner_id ) {
    $log = class_exists( 'GB_Verification_Log' ) ? GB_Verification_Log::get( $cleaner_id ) : array();
    foreach ( (array) $log as $entry ) {
        if (
            isset( $entry['event'], $entry['detail']['check'] )
            && $entry['event'] === 'check_passed'
            && $entry['detail']['check'] === 'Two references'
            && ! empty( $entry['actor_id'] )
        ) {
            return true;
        }
    }
    return false;
}

function gb_reset_inferred_reference_checks() {
    if ( get_option( 'gb_inferred_refs_reset_v1' ) ) {
        return;
    }

    $ids = get_posts( array(
        'post_type'      => 'gb_cleaner',
        'post_status'    => array( 'publish', 'pending', 'draft', 'private' ),
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_key'       => '_gb_check_refs',
        'meta_value'     => '1',
    ) );

    $to_confirm = array();
    foreach ( $ids as $id ) {
        if ( gb_refs_tick_was_recorded( $id ) ) {
            continue;
        }
        if ( get_post_status( $id ) === 'publish' ) {
            $to_confirm[ (int) $id ] = get_the_title( $id );
            continue;
        }

        update_post_meta( $id, '_gb_check_refs', '0' );
        if ( class_exists( 'GB_Verification_Log' ) ) {
            GB_Verification_Log::record( $id, 'check_cleared', array(
                'check'  => 'Two references',
                'reason' => 'Removed automatically: this tick came from referee names being filled in, not from a manager contacting the referees.',
            ) );
        }
    }

    update_option( GB_REFS_TO_CONFIRM_OPTION, $to_confirm, false );
    update_option( 'gb_inferred_refs_reset_v1', 1, false );
}

/** Live cleaners whose reference tick still needs a manager to confirm it. */
function gb_refs_to_confirm() {
    $list = get_option( GB_REFS_TO_CONFIRM_OPTION, array() );
    return is_array( $list ) ? $list : array();
}

/**
 * Saving a listed cleaner's profile is the manager's decision: drop them from
 * the list and, if the box was left ticked, record that it was confirmed.
 */
function gb_refs_confirmation_saved( $cleaner_id, $refs_ticked ) {
    $list = gb_refs_to_confirm();
    if ( ! isset( $list[ (int) $cleaner_id ] ) ) {
        return;
    }
    unset( $list[ (int) $cleaner_id ] );
    update_option( GB_REFS_TO_CONFIRM_OPTION, $list, false );

    if ( $refs_ticked && class_exists( 'GB_Verification_Log' ) ) {
        GB_Verification_Log::record( $cleaner_id, 'check_passed', array(
            'check'  => 'Two references',
            'reason' => 'Confirmed by a manager after the December 2026 review.',
        ) );
    }
}
