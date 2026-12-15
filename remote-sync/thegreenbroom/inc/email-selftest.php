<?php
/**
 * Email self-test, run from GitHub Actions (.github/workflows/email-selftest.yml).
 *
 * Sends real test emails to an address of your choosing through the real
 * chain, and answers with exactly what happened on each route, so a send can
 * be proved end to end without anybody logging in to the dashboard.
 *
 * How it is locked. The workflow signs in to the server over SSH - the same
 * credentials a deploy uses - and leaves a one-time random token in a PHP file
 * in the theme. It then posts that token here. The token is read and the file
 * deleted before anything is compared, so each token works once at most; a
 * token older than ten minutes is refused; and being a PHP file that only
 * returns a value, it prints nothing if fetched over the web. Without SSH
 * access to the server, there is no way to make this send anything.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function gb_email_selftest_token_file() {
    return get_template_directory() . '/.gb-selftest-token.php';
}

add_action( 'init', function () {
    if ( empty( $_GET['gb_email_selftest'] ) ) {
        return;
    }

    nocache_headers();
    gb_email_selftest_handle();
}, 2 );

function gb_email_selftest_respond( $code, array $body ) {
    status_header( $code );
    header( 'Content-Type: application/json; charset=utf-8' );
    echo wp_json_encode( $body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
    exit;
}

function gb_email_selftest_handle() {
    if ( $_SERVER['REQUEST_METHOD'] !== 'POST' ) {
        gb_email_selftest_respond( 405, array( 'error' => 'POST only.' ) );
    }

    $file = gb_email_selftest_token_file();

    if ( ! is_readable( $file ) ) {
        gb_email_selftest_respond( 403, array( 'error' => 'No test has been set up on the server.' ) );
    }

    // Single use once it matches. A wrong guess must not delete it: anybody
    // could otherwise break a test that is running by posting rubbish.
    $age  = time() - (int) filemtime( $file );
    // The file is rewritten for every token, but PHP's opcode cache can hand
    // back the copy it compiled last time; a second test inside the cache's
    // window then reads the previous, already-spent token.
    if ( function_exists( 'opcache_invalidate' ) ) {
        opcache_invalidate( $file, true );
    }
    $data = include $file;

    $given = isset( $_POST['token'] ) ? (string) wp_unslash( $_POST['token'] ) : '';

    if ( ! is_array( $data ) || empty( $data['token'] ) || $age > 10 * MINUTE_IN_SECONDS || ! hash_equals( (string) $data['token'], $given ) ) {
        if ( $age > 10 * MINUTE_IN_SECONDS ) {
            @unlink( $file );
        }
        gb_email_selftest_respond( 403, array( 'error' => 'Token refused.' ) );
    }

    @unlink( $file );

    $to = isset( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
    if ( ! is_email( $to ) ) {
        gb_email_selftest_respond( 400, array( 'error' => 'Give a valid address to send to.' ) );
    }

    $report = array(
        'site'   => home_url( '/' ),
        'at'     => gmdate( 'c' ),
        'to'     => $to,
        'health' => gb_outbox_health_check(),
        'tests'  => array(),
    );

    if ( gb_backup_smtp_configured() && empty( $report['health']['backup']['ok'] ) ) {
        $report['backup_diagnosis'] = gb_backup_smtp_diagnose();
    }

    $stamp = wp_date( 'j M Y, H:i' );

    /*
     * 1. The normal route, exactly as a real email would take it: Brevo with
     *    a real branded template first, then whatever the chain falls to.
     */
    unset( $GLOBALS['gb_brevo_failed_this_request'] );
    $sent = gb_send_brevo_template_email(
        $to,
        'The Green Broom email test (1 of 2): normal route, ' . $stamp,
        "This is a test from The Green Broom website, sent the way every real email is sent.\n\nIf it arrived, email is working.",
        array(),
        gb_get_brevo_template_id( 'support_reply' ),
        array(
            'first_name'    => 'there',
            'reply_message' => "This is a test from The Green Broom website, sent at {$stamp} the way every real email is sent: Brevo first, then the backup mailbox, then the web server.\n\nIf you are reading this, email is working.",
            'inbox_url'     => home_url( '/contact-support/' ),
        )
    );
    $report['tests']['normal_route'] = gb_email_selftest_row( $sent );

    /*
     * 2. The backup mailbox on its own, skipping Brevo and with no rescue by
     *    the web server, to prove the backup before the day it is needed.
     */
    if ( gb_backup_smtp_configured() ) {
        $GLOBALS['gb_outbox_backup_only'] = true;
        $GLOBALS['gb_outbox_kind']        = 'test';
        $sent = wp_mail(
            $to,
            'The Green Broom email test (2 of 2): backup mailbox, ' . $stamp,
            "This test skipped Brevo and went through the backup mailbox on its own.\n\nIf it arrived, the backup route is working, and email will still go out if Brevo ever refuses.",
            array( 'Content-Type: text/plain; charset=UTF-8' )
        );
        unset( $GLOBALS['gb_outbox_backup_only'] );
        $report['tests']['backup_mailbox'] = gb_email_selftest_row( $sent );
    } else {
        $report['tests']['backup_mailbox'] = array( 'skipped' => 'The backup mailbox is not set up yet (Settings -> Email & delivery).' );
    }

    /*
     * 3. Samples of the cleaner journey emails, built by the real code from
     *    a real applicant's details, every one sent to the test address
     *    instead (gb_vetting_send) with "[Sample]" in the subject. Nothing is
     *    saved and nobody else is emailed.
     */
    $report['samples'] = gb_email_selftest_samples( $to );

    gb_email_selftest_respond( 200, $report );
}

function gb_email_selftest_samples( $to ) {
    $out = array();
    $GLOBALS['gb_email_sample_to'] = $to;
    $pick = static function ( $status ) {
        $ids = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => $status, 'posts_per_page' => 20, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) );
        foreach ( $ids as $id ) {
            if ( ! function_exists( 'gb_cleaner_is_declined' ) || ! gb_cleaner_is_declined( $id ) ) {
                return (int) $id;
            }
        }
        return 0;
    };
    $draft   = $pick( 'draft' );
    $anyone  = $draft ? $draft : $pick( array( 'pending', 'publish' ) );
    $live    = get_posts( array( 'post_type' => 'gb_cleaner', 'post_status' => 'publish', 'posts_per_page' => 2, 'fields' => 'ids' ) );

    if ( $draft && function_exists( 'gb_send_application_nudge' ) ) {
        $out['application_reminder_day_2'] = (bool) gb_send_application_nudge( $draft, 2 );
    }
    if ( $anyone && function_exists( 'gb_send_dbs_reminder' ) ) {
        $out['dbs_reminder_day_10'] = (bool) gb_send_dbs_reminder( $anyone, 10 );
        $out['dbs_reminder_day_21'] = (bool) gb_send_dbs_reminder( $anyone, 21 );
    }
    if ( count( $live ) >= 1 && function_exists( 'gb_referral_send_thanks' ) ) {
        $referrer = (int) $live[0];
        $referred = isset( $live[1] ) ? (int) $live[1] : ( $anyone ? $anyone : $referrer );
        $out['referral_thank_you'] = (bool) gb_referral_send_thanks( $to, $referred, $referrer );
    }
    unset( $GLOBALS['gb_email_sample_to'] );
    return $out ? $out : array( 'skipped' => 'No cleaners on the site to build samples from.' );
}

function gb_email_selftest_row( $sent ) {
    $row = ! empty( $GLOBALS['gb_outbox_last_id'] ) ? gb_outbox_get( (int) $GLOBALS['gb_outbox_last_id'] ) : null;

    return array(
        'handed_over' => (bool) $sent,
        'status'      => $row ? $row->status : 'not logged',
        'sent_by'     => $row && $row->status === 'sent' ? gb_outbox_route_label( $row->route ) : '',
        'message_id'  => $row && isset( $row->message_id ) ? $row->message_id : '',
        'trail'       => $row ? trim( (string) $row->last_error ) : '',
    );
}
