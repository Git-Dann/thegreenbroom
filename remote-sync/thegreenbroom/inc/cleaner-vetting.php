<?php
/**
 * Cleaner vetting, from application to staying live.
 *
 * What a cleaner needs before they can go live, the emails along the way, and
 * the tidying up afterwards. The rules (set to common UK practice, and all
 * editable under Settings > Cleaners > Safeguarding):
 *
 *   - A Basic DBS certificate issued within the last 12 months, renewed every
 *     12 months. Its certificate number and issue date are recorded at
 *     approval, because the file itself is destroyed then.
 *   - Two references from different people, neither of them the cleaner, with
 *     an email and a phone number each. The team sends each referee a short
 *     form from Manager OS; nothing goes to a referee automatically.
 *   - The cleaner confirms they are 18 or over and have the right to work in
 *     the UK (their photo ID is checked against both).
 *   - An hourly rate between 13 and 35 pounds.
 *   - Going live needs all three checks ticked by the team, the DBS details
 *     recorded, and a profile customers can find: about me, at least one
 *     service, a rate and a working week.
 *
 * Applications that are declined, or left untouched for 6 months, have their
 * ID and DBS files deleted: a DBS certificate is criminal record data, and
 * nothing justifies keeping it for someone who never joined.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* --------------------------------------------------------------------------
 * Settings
 * ------------------------------------------------------------------------ */

function gb_vetting_setting( $key, $default ) {
    $id    = (int) get_option( 'page_on_front' );
    $value = $id ? get_post_meta( $id, $key, true ) : '';
    return ( $value === '' || $value === false || $value === null ) ? $default : $value;
}

function gb_dbs_max_age_months() {
    return max( 0, (int) gb_vetting_setting( '_gb_dbs_max_age_months', 12 ) );
}

function gb_dbs_renewal_months() {
    return max( 0, (int) gb_vetting_setting( '_gb_dbs_renewal_months', 12 ) );
}

function gb_document_purge_months() {
    return max( 1, (int) gb_vetting_setting( '_gb_document_purge_months', 6 ) );
}

function gb_rate_min() {
    return (float) gb_vetting_setting( '_gb_rate_min', 13 );
}

function gb_rate_max() {
    return (float) gb_vetting_setting( '_gb_rate_max', 35 );
}

function gb_vetting_team_email() {
    $id = (int) get_option( 'page_on_front' );
    $to = $id ? sanitize_email( (string) get_post_meta( $id, '_gb_application_alert_email', true ) ) : '';
    if ( ! is_email( $to ) && function_exists( 'gb_get_support_email' ) ) {
        $to = gb_get_support_email();
    }
    return $to;
}

function gb_vetting_send( $to, $subject, array $lines ) {
    // The email self-test sends samples of the real emails to one address
    // (inc/email-selftest.php): nothing reaches the cleaner or the team.
    if ( ! empty( $GLOBALS['gb_email_sample_to'] ) ) {
        $to      = $GLOBALS['gb_email_sample_to'];
        $subject = '[Sample] ' . $subject;
    }
    if ( ! is_email( $to ) ) {
        return false;
    }
    $body = implode( "\n", $lines );
    if ( function_exists( 'gb_send_brevo_template_email' ) ) {
        $sent = gb_send_brevo_template_email( $to, $subject, $body );
        if ( ! $sent && function_exists( 'gb_outbox_last_status' ) && gb_outbox_last_status() === 'retrying' ) {
            return true; // Queued; the outbox will deliver it.
        }
        return (bool) $sent;
    }
    return wp_mail( $to, $subject, $body );
}

function gb_vetting_log( $cleaner_id, $event, $detail = array() ) {
    if ( class_exists( 'GB_Verification_Log' ) ) {
        GB_Verification_Log::record( $cleaner_id, $event, $detail );
    }
}

function gb_vetting_cleaner_user( $cleaner_id ) {
    return get_user_by( 'id', (int) get_post_field( 'post_author', (int) $cleaner_id ) );
}

function gb_vetting_first_name( $cleaner_id ) {
    $user = gb_vetting_cleaner_user( $cleaner_id );
    $name = $user ? ( $user->first_name ?: $user->display_name ) : get_the_title( $cleaner_id );
    return function_exists( 'gb_first_name_only' ) ? gb_first_name_only( $name ) : $name;
}

function gb_vetting_manager_url( $cleaner_id, $tab = '' ) {
    $url = add_query_arg( array( 'tab' => 'cleaners', 'action' => 'edit', 'id' => (int) $cleaner_id ), home_url( '/manager-dashboard/' ) );
    return $tab !== '' ? $url . '#' . $tab : $url;
}

/* --------------------------------------------------------------------------
 * Validation helpers
 * ------------------------------------------------------------------------ */

/** A UK phone number: 07..., 01..., 02..., 03... or +44, 10 or 11 digits. */
function gb_valid_uk_phone( $phone ) {
    $digits = preg_replace( '/[^0-9+]/', '', (string) $phone );
    if ( strpos( $digits, '+44' ) === 0 ) {
        $digits = '0' . substr( $digits, 3 );
    } elseif ( strpos( $digits, '0044' ) === 0 ) {
        $digits = '0' . substr( $digits, 4 );
    }
    return (bool) preg_match( '/^0[1-37]\d{8,9}$/', $digits );
}

/** Why a DBS issue date cannot be accepted, or '' if it can. */
function gb_dbs_date_problem( $date ) {
    $date = trim( (string) $date );
    if ( $date === '' ) {
        return 'the date your DBS certificate was issued';
    }
    $ts = strtotime( $date . ' 00:00:00' );
    if ( ! $ts || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
        return 'a valid DBS issue date';
    }
    if ( $ts > current_time( 'timestamp' ) ) {
        return 'a DBS issue date that is not in the future';
    }
    $max = gb_dbs_max_age_months();
    if ( $max > 0 && $ts < strtotime( '-' . $max . ' months', current_time( 'timestamp' ) ) ) {
        return 'a DBS certificate issued in the last ' . $max . ' months (yours is older, so please request a new Basic DBS)';
    }
    return '';
}

/** When a live cleaner's DBS is due for renewal (timestamp), or 0. */
function gb_dbs_renewal_due( $cleaner_id ) {
    $date = (string) get_post_meta( (int) $cleaner_id, '_gb_dbs_issue_date', true );
    $ts   = $date !== '' ? strtotime( $date . ' 00:00:00' ) : 0;
    $n    = gb_dbs_renewal_months();
    return ( $ts && $n > 0 ) ? strtotime( '+' . $n . ' months', $ts ) : 0;
}

/** Problems with the two references taken together. */
function gb_reference_problems( $cleaner_id ) {
    $problems = array();
    $user     = gb_vetting_cleaner_user( $cleaner_id );
    $own      = $user ? strtolower( $user->user_email ) : '';
    $r        = array();
    foreach ( array( '1', '2' ) as $n ) {
        $r[ $n ] = array(
            'name'  => strtolower( trim( (string) get_post_meta( $cleaner_id, "_gb_ref{$n}_name", true ) ) ),
            'email' => strtolower( trim( (string) get_post_meta( $cleaner_id, "_gb_ref{$n}_email", true ) ) ),
            'phone' => (string) get_post_meta( $cleaner_id, "_gb_ref{$n}_phone", true ),
        );
        if ( $r[ $n ]['email'] !== '' && $r[ $n ]['email'] === $own ) {
            $problems[] = "Reference {$n} (that is your own email address; give your referee's)";
        }
        if ( $r[ $n ]['phone'] === '' || ! gb_valid_uk_phone( $r[ $n ]['phone'] ) ) {
            $problems[] = "Reference {$n} (a UK phone number for them)";
        }
    }
    if ( $r['1']['email'] !== '' && $r['1']['email'] === $r['2']['email'] ) {
        $problems[] = 'Two different referees (both references have the same email address)';
    } elseif ( $r['1']['name'] !== '' && $r['1']['name'] === $r['2']['name'] ) {
        $problems[] = 'Two different referees (both references have the same name)';
    }
    return $problems;
}

/**
 * Extra things a cleaner must provide before they can submit, added to
 * gb_cleaner_verification_missing( $id, 'submission' ).
 */
function gb_vetting_submission_missing( $cleaner_id ) {
    $missing = array();
    $phone   = (string) get_post_meta( $cleaner_id, '_gb_cleaner_phone', true );
    if ( $phone !== '' && ! gb_valid_uk_phone( $phone ) ) {
        $missing[] = 'A UK phone number for you';
    }
    // No date to check while the certificate is still on its way.
    $dbs = function_exists( 'gb_dbs_on_its_way' ) && gb_dbs_on_its_way( $cleaner_id ) ? '' : gb_dbs_date_problem( get_post_meta( $cleaner_id, '_gb_dbs_issue_date', true ) );
    if ( $dbs !== '' ) {
        $missing[] = ucfirst( $dbs );
    }
    foreach ( gb_reference_problems( $cleaner_id ) as $p ) {
        $missing[] = $p;
    }
    if ( get_post_meta( $cleaner_id, '_gb_confirm_age', true ) === '' ) {
        $missing[] = 'Confirmation that you are 18 or over';
    }
    if ( get_post_meta( $cleaner_id, '_gb_confirm_rtw', true ) === '' ) {
        $missing[] = 'Confirmation that you have the right to work in the UK';
    }
    return $missing;
}

/* --------------------------------------------------------------------------
 * Profile completeness and the About me text
 * ------------------------------------------------------------------------ */

/** What a profile needs before customers see it. */
function gb_profile_gaps( $cleaner_id, $overrides = array() ) {
    $gaps = array();
    $bio  = array_key_exists( 'bio', $overrides ) ? $overrides['bio'] : get_post_field( 'post_content', $cleaner_id );
    $rate = array_key_exists( 'rate', $overrides ) ? $overrides['rate'] : get_post_meta( $cleaner_id, 'hourly_rate', true );
    if ( trim( wp_strip_all_tags( (string) $bio ) ) === '' ) {
        $gaps[] = 'About me';
    }
    $services = array_key_exists( 'services', $overrides ) ? $overrides['services'] : get_post_meta( $cleaner_id, 'gb_services', true );
    if ( ! is_array( $services ) || ! $services ) {
        $gaps[] = 'At least one service';
    }
    if ( gb_rate_problem( $rate ) !== '' ) {
        $gaps[] = 'An hourly rate';
    }
    if ( function_exists( 'gb_get_cleaner_schedule' ) ) {
        $schedule = gb_get_cleaner_schedule( $cleaner_id );
        if ( empty( $schedule['saved'] ) && empty( $overrides['schedule'] ) ) {
            $gaps[] = 'Working week (Schedule)';
        }
    }
    return $gaps;
}

/** Why an hourly rate cannot be accepted, or ''. */
function gb_rate_problem( $rate ) {
    $rate = trim( (string) $rate );
    if ( $rate === '' || ! is_numeric( $rate ) ) {
        return 'Please enter your hourly rate in pounds.';
    }
    $min = gb_rate_min();
    $max = gb_rate_max();
    if ( (float) $rate < $min || (float) $rate > $max ) {
        return sprintf( 'Hourly rates on The Green Broom are between £%s and £%s.', rtrim( rtrim( number_format( $min, 2 ), '0' ), '.' ), rtrim( rtrim( number_format( $max, 2 ), '0' ), '.' ) );
    }
    return '';
}

/**
 * Contact details in About me. Customers pay a membership to reach cleaners
 * and book through the site, so a phone number, email address or link in a
 * profile is a way round both. Returns what was found ('' if nothing).
 */
function gb_bio_contact_problem( $text ) {
    $text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
    if ( preg_match( '/[A-Z0-9._%+\-]+\s*(@|\(at\)|\[at\])\s*[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text ) ) {
        return 'an email address';
    }
    $squashed = preg_replace( '/[\s\-().]/', '', $text );
    if ( preg_match( '/(\+44|0044|0)7\d{9}|0[1-3]\d{8,9}/', $squashed ) ) {
        return 'a phone number';
    }
    if ( preg_match( '#(https?://|www\.)\S+|\b[a-z0-9\-]+\.(co\.uk|com|uk|net|org|io)\b#i', $text ) ) {
        return 'a website link';
    }
    if ( preg_match( '/\b(whats\s?app|instagram|facebook|tiktok|snapchat|insta)\b/i', $text ) ) {
        return 'a social media or messaging account';
    }
    return '';
}

/* --------------------------------------------------------------------------
 * Approval
 * ------------------------------------------------------------------------ */

/**
 * Everything stopping the team putting a cleaner live. Before, going live
 * only needed the files to be on file, the quick Approve link counted ID and
 * DBS as checked without anyone ticking them, and going live deleted the
 * files - so a cleaner could be live, unchecked, with the evidence gone.
 */
function gb_cleaner_approval_blockers( $cleaner_id, $overrides = array() ) {
    $cleaner_id = (int) $cleaner_id;
    $blockers   = function_exists( 'gb_cleaner_verification_missing' ) ? gb_cleaner_verification_missing( $cleaner_id ) : array();

    foreach ( array( '_gb_check_id' => 'Identity check ticked', '_gb_check_dbs' => 'DBS check ticked', '_gb_check_refs' => 'References check ticked (both referees contacted)' ) as $key => $label ) {
        if ( get_post_meta( $cleaner_id, $key, true ) !== '1' ) {
            $blockers[] = $label;
        }
    }
    if ( trim( (string) get_post_meta( $cleaner_id, '_gb_dbs_cert_number', true ) ) === '' ) {
        $blockers[] = 'DBS certificate number recorded';
    }
    $dbs = gb_dbs_date_problem( get_post_meta( $cleaner_id, '_gb_dbs_issue_date', true ) );
    if ( $dbs !== '' ) {
        $blockers[] = 'DBS issue date: ' . $dbs;
    }
    foreach ( gb_profile_gaps( $cleaner_id, $overrides ) as $gap ) {
        $blockers[] = 'Profile: ' . $gap;
    }
    if ( function_exists( 'gb_dbs_on_its_way' ) && gb_dbs_on_its_way( $cleaner_id ) ) {
        $blockers = array_map( static function ( $b ) {
            return $b === 'DBS Certificate' ? 'DBS certificate (the cleaner is getting one; we email you when it arrives)' : $b;
        }, $blockers );
    }
    return array_values( array_unique( $blockers ) );
}

/** Called just before the documents are destroyed at approval. */
function gb_record_dbs_details_at_approval( $cleaner_id ) {
    gb_vetting_log( $cleaner_id, 'certificate_recorded', array(
        'certificate_number' => (string) get_post_meta( $cleaner_id, '_gb_dbs_cert_number', true ),
        'issued'             => (string) get_post_meta( $cleaner_id, '_gb_dbs_issue_date', true ),
        'age_confirmed'      => get_post_meta( $cleaner_id, '_gb_confirm_age', true ) !== '' ? 'Yes' : 'Not asked',
        'right_to_work'      => get_post_meta( $cleaner_id, '_gb_confirm_rtw', true ) !== '' ? 'Yes' : 'Not asked',
    ) );
}

/* --------------------------------------------------------------------------
 * Declining an application
 * ------------------------------------------------------------------------ */

function gb_cleaner_is_declined( $cleaner_id ) {
    return (string) get_post_meta( (int) $cleaner_id, '_gb_declined_at', true ) !== '';
}

function gb_decline_cleaner( $cleaner_id, $reason ) {
    $cleaner_id = (int) $cleaner_id;
    $reason     = sanitize_textarea_field( (string) $reason );
    update_post_meta( $cleaner_id, '_gb_declined_at', current_time( 'mysql' ) );
    update_post_meta( $cleaner_id, '_gb_decline_reason', $reason );
    // The documents go, so the checks made on them go too: if the application
    // is ever reopened, new documents have to be looked at afresh.
    foreach ( array( '_gb_check_id', '_gb_check_dbs', '_gb_check_refs' ) as $gb_key ) {
        update_post_meta( $cleaner_id, $gb_key, '0' );
    }
    delete_post_meta( $cleaner_id, '_gb_dbs_cert_number' );
    wp_update_post( array( 'ID' => $cleaner_id, 'post_status' => 'draft' ) );
    if ( function_exists( 'gb_sync_cleaner_verification_state' ) ) {
        gb_sync_cleaner_verification_state( $cleaner_id, 'draft' );
    }
    gb_vetting_log( $cleaner_id, 'application_declined', array( 'reason' => $reason ) );
    if ( function_exists( 'gb_purge_cleaner_verification_documents' ) ) {
        gb_purge_cleaner_verification_documents( $cleaner_id );
    }

    $user = gb_vetting_cleaner_user( $cleaner_id );
    if ( $user ) {
        $lines = array(
            'Hi ' . gb_vetting_first_name( $cleaner_id ) . ',',
            '',
            'Thank you for applying to clean with The Green Broom. We have looked at your application carefully and are not able to accept it at the moment.',
        );
        if ( $reason !== '' ) {
            $lines[] = '';
            $lines[] = $reason;
        }
        $lines = array_merge( $lines, array(
            '',
            'Your ID and DBS certificate have been deleted from our systems.',
            '',
            'If you have any questions, just reply to this email.',
            '',
            'The Green Broom',
        ) );
        gb_vetting_send( $user->user_email, 'Your application to The Green Broom', $lines );
    }
}

function gb_reopen_cleaner( $cleaner_id ) {
    delete_post_meta( (int) $cleaner_id, '_gb_declined_at' );
    delete_post_meta( (int) $cleaner_id, '_gb_decline_reason' );
    gb_vetting_log( $cleaner_id, 'application_reopened' );
}

/* --------------------------------------------------------------------------
 * References
 * ------------------------------------------------------------------------ */

function gb_reference_request_url( $token ) {
    return add_query_arg( 'gb_reference', rawurlencode( $token ), home_url( '/' ) );
}

/**
 * Email the referees a short form. Only ever sent by the team, from Manager
 * OS. Returns how many were sent.
 */
function gb_send_reference_requests( $cleaner_id, $which = array( '1', '2' ) ) {
    $cleaner_id = (int) $cleaner_id;
    $cleaner    = get_the_title( $cleaner_id );
    $sent       = 0;
    foreach ( (array) $which as $n ) {
        $n     = $n === '2' ? '2' : '1';
        $email = sanitize_email( (string) get_post_meta( $cleaner_id, "_gb_ref{$n}_email", true ) );
        $name  = (string) get_post_meta( $cleaner_id, "_gb_ref{$n}_name", true );
        if ( ! is_email( $email ) ) {
            continue;
        }
        $token = (string) get_post_meta( $cleaner_id, "_gb_ref{$n}_token", true );
        if ( $token === '' ) {
            $token = wp_generate_password( 32, false, false );
            update_post_meta( $cleaner_id, "_gb_ref{$n}_token", $token );
        }
        $first = $name !== '' ? strtok( $name, ' ' ) : 'there';
        $ok    = gb_vetting_send( $email, 'Reference for ' . $cleaner . ' — The Green Broom', array(
            'Hi ' . $first . ',',
            '',
            $cleaner . ' has applied to work as a self-employed cleaner through The Green Broom, a local cleaning service in Merseyside, and gave your name as a character reference.',
            '',
            'Could you spare two minutes to answer five short questions? Your answers go only to our team and are not shown to ' . $cleaner . '.',
            '',
            gb_reference_request_url( $token ),
            '',
            'If you do not know this person, or did not expect this email, please let us know by replying.',
            '',
            'Thank you,',
            'The Green Broom',
        ) );
        if ( $ok ) {
            $sent++;
            update_post_meta( $cleaner_id, "_gb_ref{$n}_requested", current_time( 'mysql' ) );
            gb_vetting_log( $cleaner_id, 'reference_requested', array( 'reference' => $n ) );
        }
    }
    return $sent;
}

/**
 * The cleaner changed a referee's details: the form already sent (and any
 * reply) belonged to the old person, so it is withdrawn. A new form is sent
 * from Manager OS when the team is ready.
 */
function gb_reference_details_changed( $cleaner_id, $n ) {
    $had = get_post_meta( $cleaner_id, "_gb_ref{$n}_token", true ) !== '' || get_post_meta( $cleaner_id, "_gb_ref{$n}_response", true );
    foreach ( array( 'token', 'requested', 'response' ) as $k ) {
        delete_post_meta( $cleaner_id, "_gb_ref{$n}_{$k}" );
    }
    if ( $had ) {
        gb_vetting_log( $cleaner_id, 'reference_changed', array( 'reference' => $n ) );
        if ( get_post_meta( $cleaner_id, '_gb_check_refs', true ) === '1' ) {
            update_post_meta( $cleaner_id, '_gb_check_refs', '0' );
        }
    }
}

function gb_reference_from_token( $token ) {
    $token = is_string( $token ) ? preg_replace( '/[^A-Za-z0-9]/', '', $token ) : '';
    if ( strlen( $token ) < 20 ) {
        return null;
    }
    foreach ( array( '1', '2' ) as $n ) {
        $ids = get_posts( array(
            'post_type'      => 'gb_cleaner',
            'post_status'    => array( 'publish', 'pending', 'draft' ),
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'meta_key'       => "_gb_ref{$n}_token",
            'meta_value'     => $token,
        ) );
        if ( $ids ) {
            return array( 'id' => (int) $ids[0], 'n' => $n );
        }
    }
    return null;
}

function gb_reference_questions() {
    return array(
        'known_for' => 'How long have you known them?',
        'capacity'  => 'How do you know them?',
        'reliable'  => 'Are they honest and reliable?',
        'trust'     => 'Would you trust them to clean your own home, with you out?',
        'concerns'  => 'Anything we should know? (optional)',
    );
}

/** The public reference form, at /?gb_reference=TOKEN. */
function gb_reference_form_route() {
    if ( empty( $_GET['gb_reference'] ) ) {
        return;
    }
    $ref = gb_reference_from_token( wp_unslash( $_GET['gb_reference'] ) );
    nocache_headers();
    $state   = 'form';
    $errors  = array();
    $answers = array();

    if ( ! $ref ) {
        $state = 'invalid';
    } else {
        $existing = get_post_meta( $ref['id'], "_gb_ref{$ref['n']}_response", true );
        if ( is_array( $existing ) && $existing ) {
            $state = 'done';
        } elseif ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_POST['gb_reference_submit'] ) ) {
            foreach ( array_keys( gb_reference_questions() ) as $q ) {
                $answers[ $q ] = isset( $_POST[ $q ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $q ] ) ) : '';
            }
            $answers['related'] = isset( $_POST['related'] ) ? sanitize_key( wp_unslash( $_POST['related'] ) ) : '';
            foreach ( array( 'known_for', 'capacity', 'reliable', 'trust' ) as $q ) {
                if ( $answers[ $q ] === '' ) {
                    $errors[] = $q;
                }
            }
            if ( $answers['related'] === '' ) {
                $errors[] = 'related';
            }
            if ( ! $errors ) {
                $answers['at'] = current_time( 'mysql' );
                update_post_meta( $ref['id'], "_gb_ref{$ref['n']}_response", $answers );
                gb_vetting_log( $ref['id'], 'reference_received', array(
                    'reference' => $ref['n'],
                    'reliable'  => $answers['reliable'],
                    'trust'     => $answers['trust'],
                    'related'   => $answers['related'],
                ) );
                $flag = ( $answers['reliable'] !== 'yes' || $answers['trust'] !== 'yes' || $answers['related'] !== 'no' || trim( $answers['concerns'] ) !== '' );
                gb_vetting_send( gb_vetting_team_email(), ( $flag ? 'Reference needs a look: ' : 'Reference received: ' ) . get_the_title( $ref['id'] ), array(
                    'Reference ' . $ref['n'] . ' for ' . get_the_title( $ref['id'] ) . ' has replied.',
                    '',
                    'Honest and reliable: ' . ucfirst( $answers['reliable'] ),
                    'Would trust them in their home: ' . ucfirst( $answers['trust'] ),
                    'Related to them: ' . ucfirst( $answers['related'] ),
                    $answers['concerns'] !== '' ? 'Anything to know: ' . $answers['concerns'] : 'Anything to know: nothing',
                    '',
                    'Read it and tick the references check in Manager OS:',
                    gb_vetting_manager_url( $ref['id'], 'verification' ),
                ) );
                $state = 'thanks';
            }
        }
    }

    $cleaner = $ref ? get_the_title( $ref['id'] ) : '';
    get_header();
    ?>
    <div class="gb-page-wrapper gb-subpage">
        <div class="gb-hero-sm">
            <div class="gb-container">
                <h1><?php echo $state === 'form' ? 'Reference for ' . esc_html( $cleaner ) : 'Character reference'; ?></h1>
                <p>The Green Broom checks every cleaner before they can work in anyone's home.</p>
            </div>
        </div>
        <div class="gb-container gb-subpage-body">
            <div class="gb-card" style="max-width:760px;">
                <?php if ( $state === 'invalid' ) : ?>
                    <p style="margin:0;">This link is not valid. It may have been copied incompletely. Please reply to the email we sent you and we will help.</p>
                <?php elseif ( $state === 'done' || $state === 'thanks' ) : ?>
                    <h2 class="gb-card-title" style="margin-bottom:6px;">Thank you</h2>
                    <p class="gb-hint" style="margin:0;">We have your reference for <?php echo esc_html( $cleaner ); ?>. There is nothing else you need to do.</p>
                <?php else : ?>
                    <?php if ( $errors ) : ?>
                        <div class="gb-membership-notice gb-membership-notice-error" role="alert">Please answer every question marked as needed.</div>
                    <?php endif; ?>
                    <form method="post">
                        <input type="hidden" name="gb_reference_submit" value="1">
                        <div class="gb-grid-2" style="gap:0 20px;">
                            <div class="gb-form-group">
                                <label class="gb-label" for="gb-r-known"><?php echo esc_html( gb_reference_questions()['known_for'] ); ?></label>
                                <input class="gb-input" id="gb-r-known" name="known_for" maxlength="100" required placeholder="e.g. 4 years" value="<?php echo esc_attr( $answers['known_for'] ?? '' ); ?>">
                            </div>
                            <div class="gb-form-group">
                                <label class="gb-label" for="gb-r-cap"><?php echo esc_html( gb_reference_questions()['capacity'] ); ?></label>
                                <input class="gb-input" id="gb-r-cap" name="capacity" maxlength="150" required placeholder="e.g. They cleaned for me, neighbour" value="<?php echo esc_attr( $answers['capacity'] ?? '' ); ?>">
                            </div>
                        </div>
                        <?php foreach ( array( 'reliable', 'trust' ) as $q ) : ?>
                            <fieldset class="gb-form-group" style="border:0; padding:0; margin:0 0 20px;">
                                <legend class="gb-label"><?php echo esc_html( gb_reference_questions()[ $q ] ); ?></legend>
                                <div class="gb-option-grid" style="grid-template-columns:repeat(3,minmax(0,1fr)); margin:0;">
                                    <?php foreach ( array( 'yes' => 'Yes', 'unsure' => 'Not sure', 'no' => 'No' ) as $v => $l ) : ?>
                                        <label class="gb-option"><input type="radio" name="<?php echo esc_attr( $q ); ?>" value="<?php echo esc_attr( $v ); ?>" required <?php checked( ( $answers[ $q ] ?? '' ), $v ); ?>> <span><?php echo esc_html( $l ); ?></span></label>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>
                        <?php endforeach; ?>
                        <fieldset class="gb-form-group" style="border:0; padding:0; margin:0 0 20px;">
                            <legend class="gb-label">Are you related to <?php echo esc_html( $cleaner ); ?>?</legend>
                            <div class="gb-option-grid" style="grid-template-columns:repeat(2,minmax(0,1fr)); margin:0;">
                                <?php foreach ( array( 'no' => 'No', 'yes' => 'Yes' ) as $v => $l ) : ?>
                                    <label class="gb-option"><input type="radio" name="related" value="<?php echo esc_attr( $v ); ?>" required <?php checked( ( $answers['related'] ?? '' ), $v ); ?>> <span><?php echo esc_html( $l ); ?></span></label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <div class="gb-form-group">
                            <label class="gb-label" for="gb-r-concerns"><?php echo esc_html( gb_reference_questions()['concerns'] ); ?></label>
                            <textarea class="gb-textarea" id="gb-r-concerns" name="concerns" maxlength="2000" style="min-height:100px;"><?php echo esc_textarea( $answers['concerns'] ?? '' ); ?></textarea>
                        </div>
                        <p class="gb-hint">Your answers go only to The Green Broom team. They are not shared with <?php echo esc_html( $cleaner ); ?>.</p>
                        <div class="gb-form-actions">
                            <button type="submit" class="gb-btn gb-btn-primary">Send reference</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    get_footer();
    exit;
}
add_action( 'template_redirect', 'gb_reference_form_route', 1 );

/* --------------------------------------------------------------------------
 * Application submitted, and going live
 * ------------------------------------------------------------------------ */

/** The cleaner pressed Submit and everything was there. */
function gb_on_application_submitted( $cleaner_id ) {
    $cleaner_id = (int) $cleaner_id;
    $user       = gb_vetting_cleaner_user( $cleaner_id );
    $dbs_later  = function_exists( 'gb_dbs_on_its_way' ) && gb_dbs_on_its_way( $cleaner_id );
    if ( get_post_meta( $cleaner_id, '_gb_submitted_at', true ) === '' ) {
        update_post_meta( $cleaner_id, '_gb_submitted_at', current_time( 'mysql' ) );
    }
    if ( $user && $dbs_later ) {
        gb_vetting_send( $user->user_email, 'We have your application', array(
            'Hi ' . gb_vetting_first_name( $cleaner_id ) . ',',
            '',
            'Thank you, your application to The Green Broom is in.',
            '',
            'What happens next:',
            '- We check your photo ID.',
            '- We contact your two referees.',
            '- When your DBS certificate arrives, add it here and we will check it straight away:',
            gb_application_step_url( 'documents' ),
            '',
            'You can go live as soon as we have seen your DBS. While you wait, it is worth finishing your profile so it is ready for customers: a friendly photo, a few lines about you, your services and your working week.',
            home_url( '/edit-profile/' ),
            '',
            'The Green Broom',
        ) );
        $user = null;
    }
    if ( $user ) {
        gb_vetting_send( $user->user_email, 'We have your application', array(
            'Hi ' . gb_vetting_first_name( $cleaner_id ) . ',',
            '',
            'Thank you, your application to The Green Broom is in. You do not need to send anything again.',
            '',
            'What happens next:',
            '- We check your ID and DBS certificate.',
            '- We contact your two referees.',
            '- We email you as soon as your profile is live, usually within a few working days.',
            '',
            'While you wait, it is worth finishing your profile so it is ready for customers: a friendly photo, a few lines about you, your services and your working week.',
            home_url( '/edit-profile/' ),
            '',
            'The Green Broom',
        ) );
    }

    $area = (string) get_post_meta( $cleaner_id, '_gb_application_service_area', true );
    gb_vetting_send( gb_vetting_team_email(), 'Application ready to review: ' . get_the_title( $cleaner_id ), $dbs_later ? array(
        get_the_title( $cleaner_id ) . ' has sent their application' . ( $area !== '' ? ' (' . $area . ')' : '' ) . '. Their DBS certificate is on its way; everything else is in.',
        '',
        'To do in Manager OS now:',
        '1. Check their photo ID, and that they look 18 or over.',
        '2. Press "Email both referees" and wait for their replies.',
        '',
        'We will email you when their DBS arrives, so you can check it and set them live.',
        '',
        gb_vetting_manager_url( $cleaner_id, 'verification' ),
    ) : array(
        get_the_title( $cleaner_id ) . ' has submitted their application' . ( $area !== '' ? ' (' . $area . ')' : '' ) . '. Everything they need to give us is in.',
        '',
        'To do in Manager OS:',
        '1. Check their photo ID, and that they look 18 or over.',
        '2. Check their DBS certificate, and record its number and issue date.',
        '3. Press "Email both referees" and wait for their replies.',
        '4. Tick the three checks and set them live (or decline with a reason).',
        '',
        gb_vetting_manager_url( $cleaner_id, 'verification' ),
    ) );
    gb_vetting_log( $cleaner_id, 'application_submitted' );
}

/** Profile set live: tell the cleaner, once. */
function gb_on_cleaner_status_change( $new_status, $old_status, $post ) {
    if ( ! $post || $post->post_type !== 'gb_cleaner' || $new_status !== 'publish' || $old_status === 'publish' ) {
        return;
    }
    // First time live only: a cleaner put back after a pause has been live
    // before (they already have a verified date) and is not "welcomed" again.
    if ( get_post_meta( $post->ID, '_gb_live_email_sent', true ) || get_post_meta( $post->ID, '_gb_verified_date', true ) ) {
        return;
    }
    $user = gb_vetting_cleaner_user( $post->ID );
    if ( ! $user ) {
        return;
    }
    $needs_payouts = function_exists( 'gb_cleaner_booking_block_reason' ) && in_array( gb_cleaner_booking_block_reason( $post->ID ), array( 'not_connected', 'onboarding_incomplete' ), true );
    $lines         = array(
        'Hi ' . gb_vetting_first_name( $post->ID ) . ',',
        '',
        'Good news: you have passed our checks and your profile is now live on The Green Broom. Customers in your area can find you.',
        '',
    );
    if ( $needs_payouts ) {
        $lines[] = 'One last step before anyone can book you: set up your payouts, so we can pay you. It takes a few minutes and is done securely with Stripe.';
        $lines[] = home_url( '/settings/' );
    } else {
        $lines[] = 'See your dashboard:';
        $lines[] = home_url( '/cleaner-dashboard/' );
    }
    $due = gb_dbs_renewal_due( $post->ID );
    if ( $due && $due - current_time( 'timestamp' ) < 75 * DAY_IN_SECONDS ) {
        $lines[] = '';
        $lines[] = 'One thing to plan for: we ask for a new Basic DBS certificate each year, and yours will be due on ' . date_i18n( 'j F Y', $due ) . '. We will remind you nearer the time.';
    }
    $lines = array_merge( $lines, array( '', 'Welcome aboard,', 'The Green Broom' ) );
    if ( gb_vetting_send( $user->user_email, 'You are live on The Green Broom', $lines ) ) {
        update_post_meta( $post->ID, '_gb_live_email_sent', current_time( 'mysql' ) );
    }
}
add_action( 'transition_post_status', 'gb_on_cleaner_status_change', 20, 3 );

/** The team changed the photo or the cleaner did: tell the team, so a photo never goes up unseen. */
function gb_notify_team_of_new_photo( $cleaner_id ) {
    // Listed on the dashboard's Needs you today card until someone looks.
    update_post_meta( (int) $cleaner_id, '_gb_photo_new', current_time( 'mysql' ) );
    gb_vetting_send( gb_vetting_team_email(), 'New profile photo: ' . get_the_title( $cleaner_id ), array(
        get_the_title( $cleaner_id ) . ( get_post_status( $cleaner_id ) === 'publish' ? ' has added a new profile photo. It is already showing on their public profile.' : ' (an applicant, not live yet) has added a profile photo.' ),
        '',
        'If it is not suitable (not a clear photo of their face, or anything inappropriate), remove it here:',
        gb_vetting_manager_url( $cleaner_id, 'profile' ),
    ) );
}

/* --------------------------------------------------------------------------
 * Daily: reminders, renewals and clearing out old documents
 * ------------------------------------------------------------------------ */

function gb_vetting_schedule_daily() {
    if ( ! wp_next_scheduled( 'gb_vetting_daily' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'gb_vetting_daily' );
    }
}
add_action( 'init', 'gb_vetting_schedule_daily' );

/** When the cleaner last did anything (timestamp). */
function gb_cleaner_last_activity( $cleaner_id ) {
    $times = array( (int) strtotime( (string) get_post_field( 'post_modified', $cleaner_id ) ) );
    $user  = gb_vetting_cleaner_user( $cleaner_id );
    if ( $user ) {
        $events = get_user_meta( $user->ID, 'gb_onboarding_events', true );
        foreach ( is_array( $events ) ? $events : array() as $e ) {
            $times[] = isset( $e['at'] ) ? (int) $e['at'] : 0;
        }
        $times[] = (int) strtotime( $user->user_registered );
    }
    return max( $times );
}

function gb_vetting_daily() {
    $now = current_time( 'timestamp' );

    // 1. Untouched for months: delete their ID and DBS. Every unfinished
    // application, paused or not, however many there are, and sent ones
    // nobody has touched in that time either (UK GDPR: not kept forever).
    $all_drafts = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => array( 'draft', 'pending', 'trash' ), 'posts_per_page' => -1, 'fields' => 'ids' ) );
    foreach ( $all_drafts as $id ) {
        if ( $now - gb_cleaner_last_activity( $id ) > gb_document_purge_months() * 30 * DAY_IN_SECONDS ) {
            $docs = function_exists( 'gb_get_cleaner_verification_documents' ) ? gb_get_cleaner_verification_documents( $id ) : array();
            if ( ! empty( $docs ) ) {
                gb_vetting_log( $id, 'documents_expired', array( 'reason' => 'Application inactive for ' . gb_document_purge_months() . ' months' ) );
                gb_purge_cleaner_verification_documents( $id );
            }
        }
    }

    // 2. Applications started but not submitted: nudge at 2, 7 and 14 days.
    $drafts = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => 'draft', 'posts_per_page' => 300, 'fields' => 'ids' ) );
    foreach ( $drafts as $id ) {
        if ( gb_cleaner_is_declined( $id ) || ( function_exists( 'gb_cleaner_pilot_paused' ) && gb_cleaner_pilot_paused( $id ) ) ) {
            continue;
        }
        $user = gb_vetting_cleaner_user( $id );
        if ( ! $user ) {
            continue;
        }
        $age = $now - (int) strtotime( $user->user_registered );
        // Recent sign-ups only: someone who registered months ago and never
        // came back is not reminded out of the blue.
        $nudge = $age < 60 * DAY_IN_SECONDS;
        foreach ( array( 14, 7, 2 ) as $day ) {
            if ( $nudge && $age >= $day * DAY_IN_SECONDS ) {
                if ( ! get_post_meta( $id, '_gb_nudge_' . $day, true ) ) {
                    gb_send_application_nudge( $id, $day );
                    foreach ( array( 2, 7, 14 ) as $d ) {
                        if ( $d <= $day ) {
                            update_post_meta( $id, '_gb_nudge_' . $d, current_time( 'mysql' ) );
                        }
                    }
                }
                break;
            }
        }
    }

    // 3. Live cleaners: payouts not set up, and DBS renewals.
    $live = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids' ) );
    foreach ( $live as $id ) {
        $user = gb_vetting_cleaner_user( $id );
        if ( ! $user ) {
            continue;
        }
        $since  = (int) strtotime( (string) get_post_meta( $id, '_gb_verified_date', true ) );
        $reason = function_exists( 'gb_cleaner_booking_block_reason' ) ? gb_cleaner_booking_block_reason( $id ) : true;
        if ( $since && in_array( $reason, array( 'not_connected', 'onboarding_incomplete' ), true ) ) {
            foreach ( array( 7, 2 ) as $day ) {
                if ( $now - $since >= $day * DAY_IN_SECONDS ) {
                    if ( ! get_post_meta( $id, '_gb_payout_nudge_' . $day, true ) ) {
                        gb_vetting_send( $user->user_email, 'Customers cannot book you yet', array(
                            'Hi ' . gb_vetting_first_name( $id ) . ',',
                            '',
                            'Your profile is live, but the Book Now button stays hidden until your payouts are set up, because we would have no way to pay you.',
                            '',
                            'It takes a few minutes and is done securely with Stripe, who handle the payments. We never see your bank details.',
                            home_url( '/settings/' ),
                            '',
                            'The Green Broom',
                        ) );
                        update_post_meta( $id, '_gb_payout_nudge_' . $day, current_time( 'mysql' ) );
                        if ( $day === 7 ) {
                            update_post_meta( $id, '_gb_payout_nudge_2', current_time( 'mysql' ) );
                        }
                    }
                    break;
                }
            }
        }

        $due = gb_dbs_renewal_due( $id );
        if ( $due ) {
            $stamp = gmdate( 'Y-m-d', $due );
            if ( $now >= $due - 30 * DAY_IN_SECONDS && get_post_meta( $id, '_gb_dbs_renewal_notice', true ) !== $stamp ) {
                gb_vetting_send( $user->user_email, 'Time to renew your DBS certificate', array(
                    'Hi ' . gb_vetting_first_name( $id ) . ',',
                    '',
                    'We ask every Green Broom cleaner for a Basic DBS certificate each year, and yours is due on ' . date_i18n( 'j F Y', $due ) . '.',
                    '',
                    'You can request a new one online from GOV.UK: https://www.gov.uk/request-copy-criminal-record',
                    'When it arrives, upload it on your Get verified page and enter its issue date:',
                    home_url( '/verify-profile/' ),
                    '',
                    'The Green Broom',
                ) );
                gb_vetting_send( gb_vetting_team_email(), 'DBS renewal due: ' . get_the_title( $id ), array(
                    get_the_title( $id ) . '\'s DBS certificate is due for renewal on ' . date_i18n( 'j F Y', $due ) . '. We have emailed them.',
                    '',
                    gb_vetting_manager_url( $id, 'verification' ),
                ) );
                update_post_meta( $id, '_gb_dbs_renewal_notice', $stamp );
            }
        }
    }

    // 4. Declined applications: make sure nothing is left on file.
    $declined = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => array( 'draft', 'pending' ), 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => '_gb_declined_at' ) );
    foreach ( $declined as $id ) {
        $docs = function_exists( 'gb_get_cleaner_verification_documents' ) ? gb_get_cleaner_verification_documents( $id ) : array();
        if ( ! empty( $docs ) ) {
            gb_purge_cleaner_verification_documents( $id );
        }
    }

    // 5. The waiting list: forget people after a year.
    $list = gb_waitlist_get();
    $keep = array_filter( $list, function ( $e ) use ( $now ) {
        return ( $now - (int) strtotime( $e['at'] ) ) < YEAR_IN_SECONDS;
    } );
    if ( count( $keep ) !== count( $list ) ) {
        update_option( 'gb_cleaner_waitlist', array_values( $keep ), false );
    }
}
add_action( 'gb_vetting_daily', 'gb_vetting_daily' );

/*
 * A cleaner deleted in Manager OS (moved to the bin) or deleted for good:
 * their ID and DBS go with them. Once the bin is emptied nothing could find
 * the files again, so they would otherwise sit in the private store forever.
 */
function gb_purge_documents_on_delete( $post_id ) {
    if ( get_post_type( $post_id ) !== 'gb_cleaner' || ! function_exists( 'gb_purge_cleaner_verification_documents' ) ) {
        return;
    }
    $docs = function_exists( 'gb_get_cleaner_verification_documents' ) ? gb_get_cleaner_verification_documents( $post_id ) : array();
    if ( ! empty( $docs ) ) {
        gb_vetting_log( $post_id, 'documents_deleted', array( 'reason' => 'Cleaner deleted' ) );
        gb_purge_cleaner_verification_documents( $post_id );
    }
}
add_action( 'wp_trash_post', 'gb_purge_documents_on_delete' );
add_action( 'before_delete_post', 'gb_purge_documents_on_delete' );

function gb_send_application_nudge( $cleaner_id, $day ) {
    $user = gb_vetting_cleaner_user( $cleaner_id );
    if ( ! $user ) {
        return false;
    }
    /*
     * Built from the same four steps as the form, so the email says exactly
     * how close they are ("2 steps to go") and what is left in each step,
     * and links straight to the first unfinished one.
     */
    $steps = function_exists( 'gb_application_steps' ) ? gb_application_steps( $cleaner_id ) : array();
    $left  = array_filter( $steps, static function ( $s ) {
        return ! $s['done'];
    } );
    $count = count( $left );
    $first = $left ? reset( $left ) : null;

    if ( $day >= 14 ) {
        $subject = 'Still want to clean with The Green Broom?';
    } elseif ( $count === 1 ) {
        $subject = 'Just one step left on your application';
    } elseif ( $count > 1 ) {
        $subject = 'You are ' . $count . ' steps away from joining The Green Broom';
    } else {
        $subject = 'Your application is ready to send';
    }

    $lines = array(
        'Hi ' . gb_vetting_first_name( $cleaner_id ) . ',',
        '',
        $day >= 14
            ? 'We noticed your application has not been sent yet. If you still want to join, everything you have added so far is saved.'
            : 'Thanks for starting your application to clean with The Green Broom. Everything you have added so far is saved.',
        '',
    );
    if ( $count ) {
        $lines[] = $count === 1 ? 'You have one step left:' : 'You have ' . $count . ' steps left:';
        $n = 0;
        foreach ( $steps as $key => $step ) {
            $n++;
            if ( $step['done'] ) {
                continue;
            }
            $lines[] = '';
            $lines[] = 'Step ' . $n . ': ' . $step['label'];
            foreach ( array_slice( $step['gaps'], 0, 4 ) as $gap ) {
                $lines[] = '- ' . $gap;
            }
        }
        $lines[] = '';
    } else {
        $lines[] = 'Everything is in. Just open your application and press "Send my application".';
        $lines[] = '';
    }
    // Only when it is the DBS that is holding them up.
    $dbs_gap = false;
    foreach ( isset( $left['documents'] ) ? $left['documents']['gaps'] : array() as $gap ) {
        $dbs_gap = $dbs_gap || stripos( $gap, 'DBS' ) !== false;
    }
    if ( $dbs_gap ) {
        $lines[] = 'Waiting for your DBS certificate? You do not need it yet. In step 2, choose "I am getting one" and send your application now. We will check everything else while you wait.';
        $lines[] = '';
    }
    $lines = array_merge( $lines, array(
        'Carry on where you left off:',
        gb_application_step_url( $left ? (string) current( array_keys( $left ) ) : '' ),
        '',
        'Stuck on anything? Just reply to this email and we will help.',
        '',
        'The Green Broom',
    ) );
    return gb_vetting_send( $user->user_email, $subject, $lines );
}

/* --------------------------------------------------------------------------
 * Waiting list for cleaners outside the areas we cover
 * ------------------------------------------------------------------------ */

function gb_waitlist_get() {
    $list = get_option( 'gb_cleaner_waitlist', array() );
    return is_array( $list ) ? $list : array();
}

function gb_waitlist_add( $name, $email, $area ) {
    $email = sanitize_email( $email );
    if ( ! is_email( $email ) ) {
        return false;
    }
    $list = array_values( array_filter( gb_waitlist_get(), function ( $e ) use ( $email ) {
        return strtolower( $e['email'] ) !== strtolower( $email );
    } ) );
    if ( count( $list ) >= 500 ) {
        return false; // A full list is a sign of abuse, not 500 real cleaners.
    }
    $list[] = array(
        'name'  => sanitize_text_field( $name ),
        'email' => $email,
        'area'  => sanitize_text_field( $area ),
        'at'    => current_time( 'mysql' ),
        'invited' => '',
    );
    update_option( 'gb_cleaner_waitlist', $list, false );
    gb_vetting_send( gb_vetting_team_email(), 'Cleaner waiting list: ' . sanitize_text_field( $area ), array(
        sanitize_text_field( $name ) . ' wants to clean with The Green Broom in ' . sanitize_text_field( $area ) . ', which is outside the areas you are recruiting in.',
        '',
        'They are on the waiting list in Manager OS (Cleaners). When you add their area under Settings > Website > Contact & social (Cleaner recruitment areas), they are emailed an invitation automatically.',
    ) );
    return true;
}

function gb_waitlist_invite( $email ) {
    $list = gb_waitlist_get();
    foreach ( $list as $i => $e ) {
        if ( strtolower( $e['email'] ) !== strtolower( $email ) || $e['invited'] !== '' ) {
            continue;
        }
        $first = strtok( $e['name'], ' ' ) ?: 'there';
        $ok    = gb_vetting_send( $e['email'], 'We are now taking cleaners in ' . $e['area'], array(
            'Hi ' . $first . ',',
            '',
            'You asked us to let you know when The Green Broom starts taking cleaners in ' . $e['area'] . '. We are now, and you can apply here:',
            add_query_arg( 'type', 'cleaner', home_url( '/register/' ) ),
            '',
            'The Green Broom',
        ) );
        if ( $ok ) {
            $list[ $i ]['invited'] = current_time( 'mysql' );
        }
    }
    update_option( 'gb_cleaner_waitlist', $list, false );
}

/** New recruitment areas were saved: invite anyone waiting for one of them. */
function gb_waitlist_on_areas_saved( $areas ) {
    foreach ( gb_waitlist_get() as $e ) {
        if ( $e['invited'] !== '' ) {
            continue;
        }
        foreach ( (array) $areas as $area ) {
            $a = strtolower( trim( $area ) );
            $w = strtolower( trim( $e['area'] ) );
            if ( $a !== '' && ( $a === $w || strpos( $w, $a ) !== false || strpos( $a, $w ) !== false ) ) {
                gb_waitlist_invite( $e['email'] );
                break;
            }
        }
    }
}
