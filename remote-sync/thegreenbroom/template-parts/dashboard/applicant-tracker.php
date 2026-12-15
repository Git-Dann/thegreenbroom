<?php
/**
 * Manager OS > Cleaners > Applications: everybody who has started applying,
 * where each of them is up to, and how many people are stopped at each step.
 *
 * Built from the same four steps the cleaner sees (inc/application-steps.php),
 * so "Step 2" here is exactly the card they are looking at. Included from
 * tab-cleaners.php when ?view=applications.
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$gb_rows   = function_exists( 'gb_applicant_tracker_rows' ) ? gb_applicant_tracker_rows() : array();
$gb_funnel = gb_applicant_funnel( $gb_rows );
$gb_stuck  = count( array_filter( $gb_rows, static function ( $r ) { return $r['stuck']; } ) );
$gb_show   = isset( $_GET['show'] ) && in_array( $_GET['show'], array( 'stuck', 'sent' ), true ) ? sanitize_key( wp_unslash( $_GET['show'] ) ) : 'all';

// Stuck first, then the most recently active.
usort( $gb_rows, static function ( $a, $b ) {
    return array( (int) $b['stuck'], $b['last_active'] ) <=> array( (int) $a['stuck'], $a['last_active'] );
} );
if ( $gb_show === 'stuck' ) {
    $gb_rows = array_values( array_filter( $gb_rows, static function ( $r ) { return $r['stuck']; } ) );
} elseif ( $gb_show === 'sent' ) {
    $gb_rows = array_values( array_filter( $gb_rows, static function ( $r ) { return $r['submitted']; } ) );
}

$gb_tiles = array(
    'email'      => 'Confirming email',
    'about'      => 'Step 1: About you',
    'documents'  => 'Step 2: Photo ID and DBS',
    'references' => 'Step 3: References',
    'terms'      => 'Step 4: Sign and send',
    'ready'      => 'Ready, not sent',
    'submitted'  => 'Sent to you',
);
$gb_url = static function ( $show ) {
    return esc_url( add_query_arg( array( 'tab' => 'cleaners', 'view' => 'applications', 'show' => $show === 'all' ? false : $show ), home_url( '/manager-dashboard/' ) ) );
};
?>
<style>
    .gb-funnel { display: grid; grid-template-columns: repeat(auto-fit, minmax(118px, 1fr)); gap: 12px; margin-bottom: 20px; }
    .gb-funnel-tile { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px 18px; }
    .gb-funnel-tile strong { display: block; font-size: 26px; font-weight: 800; color: #1b5e20; line-height: 1; }
    .gb-funnel-tile span { display: block; margin-top: 6px; font-size: 12px; color: #64748b; font-weight: 600; }
    .gb-funnel-tile.is-high { border-color: #f59e0b; background: #fffbeb; }
    .gb-funnel-tile.is-high strong { color: #92400e; }
    .gb-app-dots { display: inline-flex; gap: 4px; vertical-align: middle; margin-right: 8px; }
    .gb-app-dot { width: 10px; height: 10px; border-radius: 50%; background: #e2e8f0; }
    .gb-app-dot.is-done { background: #2e7d32; }
    .gb-app-dot.is-waiting { background: #7dd3fc; }
    .gb-app-sub { display: block; margin-top: 3px; font-size: 12px; color: #64748b; }
    .gb-app-idle-warn { color: #92400e; font-weight: 700; }
    .gb-app-note { margin: 0 0 16px; font-size: 13px; color: #64748b; }
</style>

<p class="gb-app-note">Everyone who has started applying in the last few months, in the same four steps they see. Anyone idle for <?php echo (int) gb_applicant_stuck_after_days(); ?> days or more is marked stuck and also appears in Needs you, so you can give them a friendly call.</p>

<div class="gb-funnel" aria-label="Where applicants are now">
    <?php
    $gb_max = max( 1, max( $gb_funnel ) );
    foreach ( $gb_tiles as $gb_k => $gb_label ) :
        $gb_n = (int) ( $gb_funnel[ $gb_k ] ?? 0 );
        ?>
        <div class="gb-funnel-tile<?php echo $gb_k !== 'submitted' && $gb_n > 0 && $gb_n === $gb_max ? ' is-high' : ''; ?>">
            <strong><?php echo $gb_n; ?></strong>
            <span><?php echo esc_html( $gb_label ); ?></span>
        </div>
    <?php endforeach; ?>
</div>

<div class="gb-filter-bar" style="margin-bottom:16px;">
    <a href="<?php echo $gb_url( 'all' ); ?>" class="btn-os <?php echo $gb_show === 'all' ? 'active' : ''; ?>">Everyone</a>
    <a href="<?php echo $gb_url( 'stuck' ); ?>" class="btn-os <?php echo $gb_show === 'stuck' ? 'active' : ''; ?>">Stuck (<?php echo (int) $gb_stuck; ?>)</a>
    <a href="<?php echo $gb_url( 'sent' ); ?>" class="btn-os <?php echo $gb_show === 'sent' ? 'active' : ''; ?>">Sent to you (<?php echo (int) $gb_funnel['submitted']; ?>)</a>
</div>

<div class="gb-os-card" style="padding:0; overflow:hidden;">
    <div class="gb-table-scroll">
    <table class="gb-table-os gb-applicant-table gb-table-cards">
        <thead>
            <tr>
                <th>Applicant</th>
                <th>Progress</th>
                <th>Where they are</th>
                <th>Last active</th>
                <th>Signed up</th>
                <th style="text-align:right;">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ( ! $gb_rows ) : ?>
                <tr><td colspan="6" class="gb-table-empty"><?php echo $gb_show === 'stuck' ? 'Nobody is stuck right now.' : 'No applications in progress.'; ?></td></tr>
            <?php endif; ?>
            <?php foreach ( $gb_rows as $gb_r ) : ?>
                <tr id="applicant-<?php echo (int) $gb_r['id']; ?>">
                    <td class="gb-cell-main">
                        <strong style="color:#1b5e20; font-size:14px;"><?php echo esc_html( $gb_r['name'] ); ?></strong>
                        <span class="gb-app-sub">
                            <?php echo esc_html( implode( ' · ', array_filter( array( $gb_r['email'], $gb_r['area'], $gb_r['paused'] ? 'Outside our areas' : '' ) ) ) ); ?>
                            <?php if ( $gb_r['referred_by'] !== '' ) : ?><br>Recommended by <?php echo esc_html( $gb_r['referred_by'] ); ?><?php endif; ?>
                        </span>
                    </td>
                    <td data-label="Progress" style="white-space:nowrap;">
                        <span class="gb-app-dots" aria-hidden="true">
                            <?php foreach ( $gb_r['steps'] as $gb_st ) : ?>
                                <span class="gb-app-dot is-<?php echo esc_attr( $gb_st['state'] ); ?>" title="<?php echo esc_attr( $gb_st['label'] ); ?>"></span>
                            <?php endforeach; ?>
                        </span>
                        <?php echo (int) $gb_r['done']; ?> of 4
                    </td>
                    <td data-label="Step">
                        <span class="<?php echo $gb_r['submitted'] ? 'pill-active' : 'pill-trial'; ?>"><?php echo esc_html( $gb_r['stage_label'] ); ?></span>
                        <?php if ( $gb_r['dbs_waiting'] ) : ?><span class="gb-app-sub">DBS on its way</span><?php endif; ?>
                    </td>
                    <td data-label="Last active" style="white-space:nowrap;">
                        <span class="<?php echo $gb_r['stuck'] ? 'gb-app-idle-warn' : ''; ?>"><?php echo $gb_r['idle_days'] < 1 ? 'Today' : ( $gb_r['idle_days'] === 1 ? 'Yesterday' : (int) $gb_r['idle_days'] . ' days ago' ); ?></span>
                        <?php if ( $gb_r['stuck'] ) : ?><span class="gb-app-sub">Stuck</span><?php endif; ?>
                    </td>
                    <td data-label="Signed up" class="gb-cell-hide" style="white-space:nowrap;"><?php echo esc_html( gb_os_date( $gb_r['joined'] ) ); ?></td>
                    <td class="gb-cell-actions" style="text-align:right;">
                        <div class="gb-fleet-actions" style="display:flex; justify-content:flex-end; gap:8px;">
                            <?php if ( $gb_r['phone'] !== '' ) : ?>
                                <a class="gb-row-btn" href="<?php echo esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $gb_r['phone'] ) ); ?>" title="<?php echo esc_attr( $gb_r['phone'] ); ?>">Call</a>
                            <?php endif; ?>
                            <?php if ( $gb_r['email'] !== '' ) : ?>
                                <a class="gb-row-btn" href="<?php echo esc_url( 'mailto:' . $gb_r['email'] ); ?>">Email</a>
                            <?php endif; ?>
                            <a class="gb-row-btn" href="<?php echo esc_url( gb_vetting_manager_url( $gb_r['id'], 'verification' ) ); ?>">Open</a>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
