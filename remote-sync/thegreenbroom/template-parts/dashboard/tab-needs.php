<?php
/**
 * Needs you, as a page (sidebar item, and the phone bell away from the
 * Dashboard). The same items as the Dashboard's slide-out panel
 * (inc/manager-ui.php), as standard tables with every action on the row.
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
<div class="gb-needs-page">
    <?php if ( function_exists( 'gb_render_manager_todo_tables' ) ) { gb_render_manager_todo_tables( $gb_todo ); } ?>
</div>
<script>
// The row ⋯ menus: one open at a time, closed by a click elsewhere or Escape.
(function () {
    var menus = document.querySelectorAll('.gb-needs-page .gb-todo-menu');
    if (!menus.length) { return; }
    menus.forEach(function (m) {
        m.addEventListener('toggle', function () {
            if (m.open) { menus.forEach(function (o) { if (o !== m) { o.open = false; } }); }
        });
    });
    document.addEventListener('click', function (e) {
        menus.forEach(function (m) { if (m.open && !m.contains(e.target)) { m.open = false; } });
    });
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') { return; }
        var open = document.querySelector('.gb-needs-page .gb-todo-menu[open]');
        if (open) { open.open = false; open.querySelector('summary').focus(); }
    });
})();
</script>
