<?php
/**
 * The customer membership panel, as the homepage and Find a Cleaner show it.
 *
 * gb_render_pricing_panel() (inc/pricing-panels.php) prints a buy button for
 * each plan when membership can be bought, and otherwise falls back to
 * "Create an account now", linking to /register. For a visitor that fallback
 * is right. For somebody already signed in it was a loop: /register sends a
 * signed-in person straight back to My account, which sent them here again.
 *
 * So for a signed-in visitor, and only when the panel has fallen back, the
 * create-account button and its small print ("Create an account now and we
 * will be in touch...") are swapped for an honest line saying they are
 * already set and membership is not on sale online yet. Visitors, and anyone
 * who can buy, see the panel exactly as before.
 *
 * Used by front-page.php and page-cleaner-listings.php only.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'gb_render_pricing_panel' ) ) {
    return;
}

if ( ! is_user_logged_in() || ! function_exists( 'gb_pricing_field' ) ) {
    gb_render_pricing_panel( 'customer' );
    return;
}

ob_start();
gb_render_pricing_panel( 'customer' );
$gb_cpp_html = (string) ob_get_clean();

// Exactly the fallback link the panel prints when no plan can be bought.
$gb_cpp_fallback = '<a class="gb-btn gb-btn-primary gb-pricing-btn" href="' . esc_url( gb_pricing_field( '_gb_price_cust_link' ) ) . '">' . esc_html( gb_pricing_field( '_gb_price_cust_btn' ) ) . '</a>';

if ( strpos( $gb_cpp_html, $gb_cpp_fallback ) !== false ) {
    $gb_cpp_notice = '<p class="gb-membership-notice gb-membership-notice-info" role="status">'
        . 'You already have an account, so there is nothing more to do for now. '
        . 'Membership is not on sale online yet, and we will be in touch before anything is charged.'
        . '</p>';

    $gb_cpp_html = str_replace( $gb_cpp_fallback, $gb_cpp_notice, $gb_cpp_html );

    // The pre-launch small print tells them to create an account; drop it.
    $gb_cpp_foot = trim( (string) gb_pricing_field( '_gb_price_cust_foot' ) );
    if ( $gb_cpp_foot !== '' ) {
        $gb_cpp_html = str_replace( '<p class="gb-pricing-foot">' . esc_html( $gb_cpp_foot ) . '</p>', '', $gb_cpp_html );
    }
}

echo $gb_cpp_html; // phpcs:ignore WordPress.Security.EscapeOutput -- built by gb_render_pricing_panel(), escaped there.
