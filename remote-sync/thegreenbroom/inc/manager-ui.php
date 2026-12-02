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
