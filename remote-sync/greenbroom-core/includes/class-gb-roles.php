<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class GB_Roles {

    public function __construct() {
        add_action( 'init', array( $this, 'register_roles' ) );

        add_filter( 'manage_users_columns', array( $this, 'add_sub_column' ) );
        add_filter( 'manage_users_custom_column', array( $this, 'show_sub_column_content' ), 10, 3 );

        add_action( 'wp_ajax_gb_toggle_sub', array( $this, 'ajax_toggle_subscription' ) );

        add_action( 'gb_daily_expiry_check', array( $this, 'check_expiries' ) );
        add_action( 'gb_subscription_expired', array( $this, 'send_expiry_email' ) );
    }

    public static function activate() {
        if ( ! wp_next_scheduled( 'gb_daily_expiry_check' ) ) {
            wp_schedule_event( time(), 'daily', 'gb_daily_expiry_check' );
        }
    }

    public static function deactivate() {
        wp_clear_scheduled_hook( 'gb_daily_expiry_check' );
    }

    public function register_roles() {
        add_role( 'gb_client', 'Client', array( 'read' => true ) );
        add_role( 'gb_cleaner', 'Cleaner', array( 'read' => true ) ); // No media library: see the theme's inc/roles.php.
    }

    /**
     * Gating Logic: Can user view contacts?
     */
    public static function can_view_contact_details( $user_id ) {
        if ( user_can( $user_id, 'administrator' ) ) return true;
        
        $status = get_user_meta( $user_id, 'gb_subscription_status', true );
        return $status === 'active';
    }

    // --- Admin UI --- //

    public function add_sub_column( $columns ) {
        $columns['gb_sub_status'] = 'Subscription';
        return $columns;
    }

    public function show_sub_column_content( $value, $column_name, $user_id ) {
        if ( 'gb_sub_status' === $column_name ) {
            $status = get_user_meta( $user_id, 'gb_subscription_status', true ) ?: 'inactive';
            $color = ( $status === 'active' ) ? 'green' : 'red';
            $btn_text = ( $status === 'active' ) ? 'Deactivate' : 'Activate';
            
            return sprintf(
                '<span style="color:%s; font-weight:bold;">%s</span><br><button class="button button-small gb-toggle-sub" data-uid="%d" data-status="%s">%s</button>',
                $color, ucfirst($status), $user_id, $status, $btn_text
            );
        }
        return $value;
    }

    public function ajax_toggle_subscription() {
        check_ajax_referer( 'gb_admin_nonce', 'nonce' );
        if ( ! current_user_can( 'edit_users' ) ) wp_send_json_error();

        $user_id = intval( $_POST['user_id'] );
        $current_status = sanitize_text_field( $_POST['status'] );
        $new_status = ( $current_status === 'active' ) ? 'inactive' : 'active';

        update_user_meta( $user_id, 'gb_subscription_status', $new_status );
        
        if ( $new_status === 'active' ) {
            update_user_meta( $user_id, 'gb_subscription_expiry', wp_date( 'Y-m-d', strtotime( '+30 days' ) ) );
        }

        wp_send_json_success( array( 'new_status' => $new_status ) );
    }

    public function send_expiry_email( $user_id ) {
        $user = get_userdata( $user_id );
        if ( ! $user ) {
            return;
        }

        $subject = 'Your Green Broom subscription has expired';
        $message = "Hi {$user->display_name},\n\nYour subscription has expired and your listing is no longer visible to clients.\n\nTo reactivate, please contact us at " . get_option( 'admin_email' ) . ".\n\nThe Green Broom";
        $params = [
            'first_name'  => function_exists( 'gb_brevo_first_name' )
                ? gb_brevo_first_name( $user->first_name ?: $user->display_name )
                : $user->display_name,
            'support_url' => home_url( '/contact-support' ),
        ];

        if ( function_exists( 'gb_send_brevo_template_email' ) && function_exists( 'gb_get_brevo_template_id' ) ) {
            gb_send_brevo_template_email(
                $user->user_email,
                $subject,
                $message,
                [],
                gb_get_brevo_template_id( 'subscription_expired' ),
                $params
            );
        } else {
            wp_mail( $user->user_email, $subject, $message );
        }
    }

    // --- Cron Logic --- //

    public function check_expiries() {
        $args = array(
            'meta_key' => 'gb_subscription_status',
            'meta_value' => 'active'
        );
        $users = get_users( $args );

        foreach ( $users as $user ) {
            $expiry = get_user_meta( $user->ID, 'gb_subscription_expiry', true );
            if ( $expiry && strtotime( $expiry ) < time() ) {
                // Expire User
                update_user_meta( $user->ID, 'gb_subscription_status', 'inactive' );
                
                // Fire Hook for Email
                do_action( 'gb_subscription_expired', $user->ID );
            }
        }
    }
}
