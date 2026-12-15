<?php
/**
 * The cleaner application, as four steps.
 *
 * Applications were being started and not finished, and nobody could see
 * where people stopped: the form was one long page and the only thing the
 * team saw was "started" until every item was in. This file is the single
 * description of the journey that every screen now shares, so the cleaner's
 * form, their dashboard, the reminder emails, the Manager OS tracker and the
 * Needs you panel all agree on what "step 2" means and whether it is done.
 *
 *   1. About you          phone number, 18 or over, right to work
 *   2. Photo ID and DBS   photo ID, plus a DBS certificate or "on its way"
 *   3. References         two referees who are not relatives
 *   4. Sign and send      the Terms of Association, then submit
 *
 * Creating the account (and confirming the email address) comes before step
 * one and is tracked separately.
 *
 * It also holds the "DBS on its way" rule. Very few cleaners have a Basic DBS
 * from the last 12 months, and getting one takes days, so asking for it before
 * anything else could be sent was where most applications died. A cleaner can
 * now say they are getting one and send everything else; the team checks the
 * rest meanwhile. Going live still needs the certificate itself: that check
 * (gb_cleaner_approval_blockers, the 'approval' context) is untouched.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** The four steps: key => label, short label for the step bar, anchor, rough time to do it. */
function gb_application_step_defs() {
    return array(
        'about'      => array( 'label' => 'About you', 'short' => 'About you', 'anchor' => 'gb-step-about', 'minutes' => 1, 'help' => 'Your phone number, and two quick confirmations.' ),
        'documents'  => array( 'label' => 'Photo ID and DBS', 'short' => 'ID and DBS', 'anchor' => 'gb-step-documents', 'minutes' => 3, 'help' => 'A photo of your passport or driving licence, and your DBS certificate if you have one.' ),
        'references' => array( 'label' => 'References', 'short' => 'References', 'anchor' => 'gb-step-references', 'minutes' => 3, 'help' => 'Two people who can vouch for you. Not relatives.' ),
        'terms'      => array( 'label' => 'Sign and send', 'short' => 'Sign', 'anchor' => 'gb-step-terms', 'minutes' => 1, 'help' => 'Read and sign the Terms of Association, then send your application.' ),
    );
}

/**
 * The address of one step of the application form (one step per screen),
 * or of the form itself, which opens on the right step by itself.
 */
function gb_application_step_url( $key = '' ) {
    $url = home_url( '/verify-profile/' );
    return isset( gb_application_step_defs()[ $key ] ) ? add_query_arg( 'step', $key, $url ) : $url;
}

/* --------------------------------------------------------------------------
 * DBS on its way
 * ------------------------------------------------------------------------ */

/** Does the cleaner have a DBS certificate file on record? */
function gb_cleaner_has_dbs_file( $cleaner_id ) {
    if ( class_exists( 'GB_Uploads' ) && method_exists( 'GB_Uploads', 'get_cleaner_verification_document' ) ) {
        return ! empty( GB_Uploads::get_cleaner_verification_document( (int) $cleaner_id, 'doc_dbs' ) );
    }
    return (bool) get_post_meta( (int) $cleaner_id, '_gb_doc_dbs', true );
}

/**
 * True while the cleaner has said they are getting a DBS and has not yet
 * uploaded one. Once a certificate is on file this is false whatever the
 * flag says, so the uploaded certificate is always the one that is checked.
 */
function gb_dbs_on_its_way( $cleaner_id ) {
    return (string) get_post_meta( (int) $cleaner_id, '_gb_dbs_pending', true ) !== ''
        && ! gb_cleaner_has_dbs_file( $cleaner_id );
}

/** When they said it was on its way (timestamp), or 0. */
function gb_dbs_on_its_way_since( $cleaner_id ) {
    $at = (string) get_post_meta( (int) $cleaner_id, '_gb_dbs_pending', true );
    return $at !== '' ? (int) strtotime( $at ) : 0;
}

/* --------------------------------------------------------------------------
 * Where an applicant is up to
 * ------------------------------------------------------------------------ */

/** Which step a "still required" line from gb_cleaner_verification_missing() belongs to. */
function gb_application_gap_step( $gap ) {
    $gap = (string) $gap;
    if ( stripos( $gap, 'Signed Terms' ) === 0 ) {
        return 'terms';
    }
    if ( stripos( $gap, 'Reference' ) === 0 || stripos( $gap, 'Two different referees' ) === 0 ) {
        return 'references';
    }
    if ( stripos( $gap, 'Government ID' ) === 0 || stripos( $gap, 'DBS' ) !== false ) {
        return 'documents';
    }
    // Phone number, a UK phone number, 18 or over, right to work.
    return 'about';
}

/**
 * The four steps for one applicant, in order:
 * key => label, anchor, minutes, help, done, state (done|waiting|todo), gaps.
 * "waiting" is step 2 when everything is in except a DBS that is on its way.
 */
function gb_application_steps( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    $missing    = function_exists( 'gb_cleaner_verification_missing' ) ? gb_cleaner_verification_missing( $cleaner_id, 'submission' ) : array();
    $steps      = array();
    foreach ( gb_application_step_defs() as $key => $def ) {
        $steps[ $key ] = $def + array( 'gaps' => array() );
    }
    foreach ( $missing as $gap ) {
        $steps[ gb_application_gap_step( $gap ) ]['gaps'][] = $gap;
    }
    $waiting = gb_dbs_on_its_way( $cleaner_id );
    foreach ( $steps as $key => &$step ) {
        $step['done']  = empty( $step['gaps'] );
        $step['state'] = $step['done'] ? ( $key === 'documents' && $waiting ? 'waiting' : 'done' ) : 'todo';
    }
    unset( $step );
    return $steps;
}

/** The first step still to do, or '' when everything is in. */
function gb_application_next_step( $cleaner_id ) {
    foreach ( gb_application_steps( $cleaner_id ) as $key => $step ) {
        if ( ! $step['done'] ) {
            return $key;
        }
    }
    return '';
}

/** Steps done, out of four. */
function gb_application_steps_done( $cleaner_id ) {
    return count( array_filter( gb_application_steps( $cleaner_id ), static function ( $s ) {
        return $s['done'];
    } ) );
}

/**
 * Everything the tracker needs about one applicant (a draft or submitted
 * gb_cleaner), or null for anyone who is not an applicant.
 */
function gb_applicant_progress( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    $status     = get_post_status( $cleaner_id );
    if ( get_post_type( $cleaner_id ) !== 'gb_cleaner' || ! in_array( $status, array( 'draft', 'pending' ), true ) ) {
        return null;
    }
    $uid  = (int) get_post_field( 'post_author', $cleaner_id );
    $user = $uid ? get_userdata( $uid ) : false;

    $email_ok  = ! ( function_exists( 'gb_is_email_verification_enabled' ) && gb_is_email_verification_enabled() && get_user_meta( $uid, 'gb_email_verified', true ) === '0' );
    $steps     = gb_application_steps( $cleaner_id );
    $submitted = $status === 'pending';
    $declined  = function_exists( 'gb_cleaner_is_declined' ) && gb_cleaner_is_declined( $cleaner_id );
    $paused    = function_exists( 'gb_cleaner_pilot_paused' ) && gb_cleaner_pilot_paused( $cleaner_id );

    // Where they are: the first thing not done, in the order they meet it.
    if ( $declined ) {
        $stage = 'declined';
    } elseif ( $submitted ) {
        $stage = 'submitted';
    } elseif ( ! $email_ok ) {
        $stage = 'email';
    } else {
        $stage = '';
        foreach ( $steps as $key => $step ) {
            if ( ! $step['done'] ) {
                $stage = $key;
                break;
            }
        }
        $stage = $stage === '' ? 'ready' : $stage;
    }

    $last   = function_exists( 'gb_cleaner_last_activity' ) ? gb_cleaner_last_activity( $cleaner_id ) : (int) strtotime( (string) get_post_field( 'post_modified', $cleaner_id ) );
    $joined = $user ? (int) strtotime( $user->user_registered ) : (int) strtotime( (string) get_post_field( 'post_date', $cleaner_id ) );
    $now    = current_time( 'timestamp' );
    $idle   = max( 0, $now - $last );

    return array(
        'id'          => $cleaner_id,
        'name'        => get_post_field( 'post_title', $cleaner_id ),
        'email'       => $user ? $user->user_email : '',
        'phone'       => (string) get_post_meta( $cleaner_id, '_gb_cleaner_phone', true ),
        'area'        => (string) get_post_meta( $cleaner_id, '_gb_application_service_area', true ),
        'joined'      => $joined,
        'last_active' => $last,
        'idle_days'   => (int) floor( $idle / DAY_IN_SECONDS ),
        'email_ok'    => $email_ok,
        'steps'       => $steps,
        'done'        => count( array_filter( $steps, static function ( $s ) { return $s['done']; } ) ),
        'stage'       => $stage,
        'stage_label' => gb_applicant_stage_label( $stage ),
        'dbs_waiting' => gb_dbs_on_its_way( $cleaner_id ),
        'submitted'   => $submitted,
        'declined'    => $declined,
        'paused'      => $paused,
        'referred_by' => function_exists( 'gb_referral_source_label' ) ? gb_referral_source_label( $cleaner_id ) : '',
        'stuck'       => ! $submitted && ! $declined && ! $paused && $idle >= gb_applicant_stuck_after_days() * DAY_IN_SECONDS
                         && ( $now - $joined ) <= 60 * DAY_IN_SECONDS,
    );
}

/** In plain words, where an applicant has got to. */
function gb_applicant_stage_label( $stage ) {
    $labels = array(
        'email'      => 'Confirming their email',
        'about'      => 'Step 1: About you',
        'documents'  => 'Step 2: Photo ID and DBS',
        'references' => 'Step 3: References',
        'terms'      => 'Step 4: Sign and send',
        'ready'      => 'Ready to send',
        'submitted'  => 'Sent to you',
        'declined'   => 'Declined',
    );
    return isset( $labels[ $stage ] ) ? $labels[ $stage ] : $stage;
}

/** How long without any activity before an unfinished application counts as stuck. */
function gb_applicant_stuck_after_days() {
    return (int) apply_filters( 'gb_applicant_stuck_after_days', 3 );
}

/**
 * Every current applicant, newest first: all submitted applications, and
 * drafts started in the last four months (older ones are abandoned; their
 * documents are deleted on schedule anyway). Worked out once per page load,
 * because Needs you, the tab count and the tracker all ask.
 */
function gb_applicant_tracker_rows( $include_declined = false ) {
    $cache = &gb_applicant_tracker_cache();
    $flag = $include_declined ? 1 : 0;
    if ( isset( $cache[ $flag ] ) ) {
        return $cache[ $flag ];
    }
    $base = array( 'post_type' => 'gb_cleaner', 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' );
    $ids  = array_unique( array_merge(
        get_posts( $base + array( 'post_status' => 'pending' ) ),
        get_posts( $base + array( 'post_status' => 'draft', 'date_query' => array( array( 'after' => gmdate( 'Y-m-d', current_time( 'timestamp' ) - 120 * DAY_IN_SECONDS ) ) ) ) )
    ) );
    $rows = array();
    foreach ( $ids as $id ) {
        $row = gb_applicant_progress( $id );
        if ( $row && ( $include_declined || ! $row['declined'] ) ) {
            $rows[] = $row;
        }
    }
    usort( $rows, static function ( $a, $b ) {
        return $b['joined'] <=> $a['joined'];
    } );
    return $cache[ $flag ] = $rows;
}

/** The rows worked out so far this page load (gb_applicant_tracker_flush() empties it). */
function &gb_applicant_tracker_cache() {
    static $cache = array();
    return $cache;
}

/** Forget the rows, after something has changed. */
function gb_applicant_tracker_flush() {
    $cache = &gb_applicant_tracker_cache();
    $cache = array();
}

/**
 * How many applicants are at each stage right now, in journey order, plus
 * how many have gone live in total. The numbers for "where do people stop".
 */
function gb_applicant_funnel( array $rows ) {
    $order  = array( 'email', 'about', 'documents', 'references', 'terms', 'ready', 'submitted' );
    $counts = array_fill_keys( $order, 0 );
    foreach ( $rows as $row ) {
        if ( isset( $counts[ $row['stage'] ] ) ) {
            $counts[ $row['stage'] ]++;
        }
    }
    return $counts;
}

/* --------------------------------------------------------------------------
 * When the DBS turns up, and reminders while it is on its way
 * ------------------------------------------------------------------------ */

/** The cleaner uploaded the DBS the team was waiting for: tell the team. */
function gb_on_dbs_arrived( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    if ( function_exists( 'gb_vetting_send' ) ) {
        gb_vetting_send( gb_vetting_team_email(), 'DBS certificate received: ' . get_the_title( $cleaner_id ), array(
            get_the_title( $cleaner_id ) . ' has uploaded the DBS certificate their application was waiting for.',
            '',
            'Check it, record the certificate number and issue date, and tick the DBS check:',
            gb_vetting_manager_url( $cleaner_id, 'verification' ),
        ) );
    }
    if ( function_exists( 'gb_vetting_log' ) ) {
        gb_vetting_log( $cleaner_id, 'dbs_arrived' );
    }
}

/**
 * Daily: a friendly "has your DBS arrived?" to anyone who sent their
 * application without it, 10 and 21 days after they said it was on its way.
 * Each one is sent once.
 */
function gb_dbs_on_its_way_reminders() {
    $now = current_time( 'timestamp' );
    $ids = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => 'pending', 'posts_per_page' => -1, 'fields' => 'ids' ) );
    foreach ( $ids as $id ) {
        if ( ! gb_dbs_on_its_way( $id ) || ( function_exists( 'gb_cleaner_is_declined' ) && gb_cleaner_is_declined( $id ) ) ) {
            continue;
        }
        $since = gb_dbs_on_its_way_since( $id );
        foreach ( array( 21, 10 ) as $day ) {
            if ( $since && $now - $since >= $day * DAY_IN_SECONDS ) {
                if ( ! get_post_meta( $id, '_gb_dbs_nudge_' . $day, true ) ) {
                    gb_send_dbs_reminder( $id, $day );
                    foreach ( array( 10, 21 ) as $d ) {
                        if ( $d <= $day ) {
                            update_post_meta( $id, '_gb_dbs_nudge_' . $d, current_time( 'mysql' ) );
                        }
                    }
                }
                break;
            }
        }
    }
}
add_action( 'gb_vetting_daily', 'gb_dbs_on_its_way_reminders', 20 );

function gb_send_dbs_reminder( $cleaner_id, $day ) {
    $user = function_exists( 'gb_vetting_cleaner_user' ) ? gb_vetting_cleaner_user( $cleaner_id ) : null;
    if ( ! $user || ! function_exists( 'gb_vetting_send' ) ) {
        return false;
    }
    return gb_vetting_send( $user->user_email, $day >= 21 ? 'Still waiting for your DBS?' : 'Has your DBS arrived?', array(
        'Hi ' . gb_vetting_first_name( $cleaner_id ) . ',',
        '',
        'Your application to clean with The Green Broom is with our team, and your DBS certificate is the last thing we need.',
        '',
        'When it arrives, take a clear photo of it and add it here, with the date it was issued:',
        gb_application_step_url( 'documents' ),
        '',
        $day >= 21
            ? 'Not applied yet? It takes about 10 minutes on GOV.UK: https://www.gov.uk/request-copy-criminal-record'
            : 'Certificates usually arrive within about two weeks of applying on GOV.UK.',
        '',
        'Questions? Just reply to this email.',
        '',
        'The Green Broom',
    ) );
}

/* --------------------------------------------------------------------------
 * Needs you: applicants who have stopped
 * ------------------------------------------------------------------------ */

/**
 * Anyone who started an application in the last 60 days and has done nothing
 * for 3 days or more, with where they stopped and their phone number, so the
 * team can give them a friendly call. New activity changes the item, so a
 * dismissed one comes back if they stop again.
 */
function gb_applicant_stuck_todo_items() {
    $items = array();
    foreach ( gb_applicant_tracker_rows() as $row ) {
        if ( ! $row['stuck'] ) {
            continue;
        }
        $where = $row['stage'] === 'email' ? 'Has not confirmed their email' : 'Stopped at ' . $row['stage_label'];
        $items[] = array(
            'who'      => $row['name'],
            'what'     => $where . ', ' . ( $row['idle_days'] === 1 ? '1 day' : $row['idle_days'] . ' days' ) . ' ago.' . ( $row['phone'] !== '' ? ' ' . $row['phone'] : '' ),
            'url'      => function_exists( 'gb_vetting_manager_url' ) ? gb_vetting_manager_url( $row['id'], 'verification' ) : home_url( '/manager-dashboard/?tab=cleaners&action=edit&id=' . $row['id'] ),
            'button'   => 'Open',
            'group'    => 'stuck',
            'phone'    => $row['phone'],
            'email'    => $row['email'],
            'revision' => array( $row['stage'], $row['last_active'] ),
            'volatile' => array( 'what' ),
        );
    }
    return $items;
}
