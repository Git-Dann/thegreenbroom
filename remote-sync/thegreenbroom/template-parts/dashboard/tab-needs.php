<?php
/**
 * Needs you, as a page (sidebar item, and the phone bell away from the
 * Dashboard). The same list as the Dashboard's slide-out panel
 * (inc/manager-ui.php), with every item shown rather than three per section.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
$gb_todo = isset( $gb_todo ) && is_array( $gb_todo ) ? $gb_todo : ( function_exists( 'gb_manager_todo_items' ) ? gb_manager_todo_items() : array() );
$gb_count = count( $gb_todo );
gb_os_header_open( 'Needs you', array(
    'eyebrow' => 'Today',
    'sub'     => $gb_count ? $gb_count . ( $gb_count === 1 ? ' thing is' : ' things are' ) . ' waiting on the team.' : 'Nothing is waiting on you right now.',
) );
?>
</div>
<div class="gb-os-card gb-needs-page">
    <div class="gb-os-body">
        <?php if ( function_exists( 'gb_render_manager_todo_list' ) ) { gb_render_manager_todo_list( $gb_todo, true ); } ?>
    </div>
</div>
