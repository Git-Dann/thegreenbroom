<?php
/**
 * When a cleaner is free, as a grid of days against parts of the day.
 *
 * This is a claim about a typical week, not a calendar of real dates, and the
 * wording on the profile says so. Nothing here books anything: a customer still
 * messages the cleaner to agree a time. The shape is deliberately small enough
 * that a cleaner will actually keep it up to date.
 *
 * The slot keys are stored as an array under _gb_availability_slots. Every read
 * and every write passes through the whitelist below, so a stale or hand-edited
 * key can never reach the page.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function gb_availability_days() {
    return array(
        'mon' => 'Mon',
        'tue' => 'Tue',
        'wed' => 'Wed',
        'thu' => 'Thu',
        'fri' => 'Fri',
        'sat' => 'Sat',
        'sun' => 'Sun',
    );
}

function gb_availability_periods() {
    return array(
        'morning'   => array( 'label' => 'Morning',   'hint' => '8am to 12pm' ),
        'afternoon' => array( 'label' => 'Afternoon', 'hint' => '12pm to 5pm' ),
        'evening'   => array( 'label' => 'Evening',   'hint' => '5pm to 9pm' ),
    );
}

/**
 * Every slot key that is allowed to exist, as a flat list.
 */
function gb_availability_slot_keys() {
    $keys = array();

    foreach ( array_keys( gb_availability_days() ) as $day ) {
        foreach ( array_keys( gb_availability_periods() ) as $period ) {
            $keys[] = $day . '_' . $period;
        }
    }

    return $keys;
}

function gb_get_availability_slots( $cleaner_id ) {
    $stored = get_post_meta( (int) $cleaner_id, '_gb_availability_slots', true );

    if ( ! is_array( $stored ) ) {
        return array();
    }

    return array_values( array_intersect( gb_availability_slot_keys(), $stored ) );
}

/**
 * Save a submitted set of slots.
 *
 * An empty submission clears the grid, which is the whole point: a cleaner who
 * is no longer free on Saturdays has to be able to say so. The caller is
 * responsible for only invoking this when the form that owns the grid was
 * actually submitted, so an unrelated save cannot wipe it.
 */
function gb_save_availability_slots( $cleaner_id, $submitted ) {
    $submitted = is_array( $submitted ) ? $submitted : array();
    $submitted = array_map( 'sanitize_key', wp_unslash( $submitted ) );
    $clean     = array_values( array_intersect( gb_availability_slot_keys(), $submitted ) );

    if ( empty( $clean ) ) {
        delete_post_meta( (int) $cleaner_id, '_gb_availability_slots' );
        return array();
    }

    update_post_meta( (int) $cleaner_id, '_gb_availability_slots', $clean );

    return $clean;
}

/**
 * The tick-box grid, shared by the cleaner's own edit screen and the manager's.
 *
 * The field name has no leading underscore on purpose: the manager dashboard's
 * global meta saver only picks up keys starting with _gb_, and it would never
 * see an all-unticked grid at all, since unchecked boxes submit nothing. Both
 * callers handle this field explicitly instead.
 */
function gb_render_availability_editor( $cleaner_id, $field_name = 'gb_availability_slots' ) {
    $selected = gb_get_availability_slots( $cleaner_id );
    $days     = gb_availability_days();
    $periods  = gb_availability_periods();
    ?>
    <div class="gb-avail-editor">
        <table class="gb-avail-table">
            <thead>
                <tr>
                    <th scope="col"><span class="screen-reader-text">Part of day</span></th>
                    <?php foreach ( $days as $day_key => $day_label ) : ?>
                        <th scope="col"><?php echo esc_html( $day_label ); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $periods as $period_key => $period ) : ?>
                    <tr>
                        <th scope="row">
                            <?php echo esc_html( $period['label'] ); ?>
                            <small><?php echo esc_html( $period['hint'] ); ?></small>
                        </th>
                        <?php foreach ( $days as $day_key => $day_label ) :
                            $slot = $day_key . '_' . $period_key;
                            $id   = 'gb-avail-' . (int) $cleaner_id . '-' . $slot;
                            ?>
                            <td>
                                <input type="checkbox"
                                       id="<?php echo esc_attr( $id ); ?>"
                                       name="<?php echo esc_attr( $field_name ); ?>[]"
                                       value="<?php echo esc_attr( $slot ); ?>"
                                       <?php checked( in_array( $slot, $selected, true ) ); ?>>
                                <label for="<?php echo esc_attr( $id ); ?>">
                                    <span class="screen-reader-text"><?php echo esc_html( $day_label . ' ' . $period['label'] ); ?></span>
                                </label>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="gb-avail-note">Tick the parts of the week you are usually free. This is a guide for customers, not a booking calendar &mdash; they still message you to agree a time.</p>
    </div>
    <?php
}

/**
 * The read-only grid for the public profile. Prints nothing when the cleaner
 * has not filled it in, rather than an empty week that reads as "never free".
 */
function gb_render_availability_summary( $cleaner_id ) {
    $selected = gb_get_availability_slots( $cleaner_id );

    if ( empty( $selected ) ) {
        return;
    }

    $days    = gb_availability_days();
    $periods = gb_availability_periods();
    ?>
    <div class="gb-avail-view">
        <table class="gb-avail-table gb-avail-table-view">
            <caption class="screen-reader-text">Parts of the week this cleaner is usually available</caption>
            <thead>
                <tr>
                    <th scope="col"><span class="screen-reader-text">Part of day</span></th>
                    <?php foreach ( $days as $day_key => $day_label ) : ?>
                        <th scope="col"><?php echo esc_html( $day_label ); ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $periods as $period_key => $period ) : ?>
                    <tr>
                        <th scope="row"><?php echo esc_html( $period['label'] ); ?></th>
                        <?php foreach ( $days as $day_key => $day_label ) :
                            $slot = $day_key . '_' . $period_key;
                            $free = in_array( $slot, $selected, true );
                            ?>
                            <td class="<?php echo $free ? 'is-free' : 'is-busy'; ?>">
                                <span aria-hidden="true"><?php echo $free ? '&#10003;' : '&ndash;'; ?></span>
                                <span class="screen-reader-text"><?php echo esc_html( $day_label . ' ' . $period['label'] . ': ' . ( $free ? 'usually available' : 'not usually available' ) ); ?></span>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <p class="gb-avail-note">A guide to a typical week. Message <?php echo esc_html( get_the_title( $cleaner_id ) ); ?> to agree an actual time.</p>
    </div>
    <?php
}

/* --------------------------------------------------------------------------
 * WORKING SCHEDULE
 *
 * The cleaner's Schedule page (days on or off, and their hours) is the one
 * place availability is set. Saving it also fills in the morning, afternoon
 * and evening grid above, which is what the public profile shows, so the two
 * can no longer disagree. Before this the Schedule page saved hours that
 * nothing on the site ever read.
 * ------------------------------------------------------------------------ */

function gb_schedule_days() {
    return array(
        'monday'    => 'Monday',
        'tuesday'   => 'Tuesday',
        'wednesday' => 'Wednesday',
        'thursday'  => 'Thursday',
        'friday'    => 'Friday',
        'saturday'  => 'Saturday',
        'sunday'    => 'Sunday',
    );
}

/** Hours each part of the day covers, matching the hints on the grid. */
function gb_availability_period_hours() {
    return array(
        'morning'   => array( '08:00', '12:00' ),
        'afternoon' => array( '12:00', '17:00' ),
        'evening'   => array( '17:00', '21:00' ),
    );
}

function gb_schedule_time_ok( $t ) {
    return is_string( $t ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $t );
}

/** Clean a submitted schedule: every day present, times as HH:MM. */
function gb_sanitize_schedule( $posted ) {
    $posted = is_array( $posted ) ? $posted : array();
    $days   = array();
    foreach ( gb_schedule_days() as $key => $label ) {
        $row   = isset( $posted[ $key ] ) && is_array( $posted[ $key ] ) ? $posted[ $key ] : array();
        $start = isset( $row['start'] ) ? sanitize_text_field( wp_unslash( $row['start'] ) ) : '09:00';
        $end   = isset( $row['end'] ) ? sanitize_text_field( wp_unslash( $row['end'] ) ) : '17:00';
        $start = gb_schedule_time_ok( $start ) ? $start : '09:00';
        $end   = gb_schedule_time_ok( $end ) ? $end : '17:00';
        if ( strcmp( $end, $start ) <= 0 ) {
            // Finish before start: keep the day but correct the hours rather than lose it.
            $end = $start < '20:00' ? sprintf( '%02d:00', (int) substr( $start, 0, 2 ) + 1 ) : '23:59';
        }
        $days[ $key ] = array( 'enabled' => empty( $row['enabled'] ) ? 0 : 1, 'start' => $start, 'end' => $end );
    }
    return $days;
}

/** Which parts of the day a set of working hours touches. */
function gb_schedule_to_slots( $days ) {
    $slots = array();
    foreach ( $days as $key => $row ) {
        if ( empty( $row['enabled'] ) ) {
            continue;
        }
        foreach ( gb_availability_period_hours() as $period => $span ) {
            if ( strcmp( $row['start'], $span[1] ) < 0 && strcmp( $row['end'], $span[0] ) > 0 ) {
                $slots[] = substr( $key, 0, 3 ) . '_' . $period;
            }
        }
    }
    return $slots;
}

/**
 * The schedule to show or edit. 'saved' is false until the cleaner (or the
 * team) has saved one; until then it is worked out from the old grid if that
 * was filled in, or starts as weekdays 9 to 5.
 */
function gb_get_cleaner_schedule( $cleaner_id ) {
    $stored = get_post_meta( (int) $cleaner_id, '_gb_cleaner_schedule', true );
    if ( is_array( $stored ) && $stored ) {
        return array( 'saved' => true, 'days' => gb_sanitize_schedule( $stored ) );
    }

    $slots = gb_get_availability_slots( $cleaner_id );
    $hours = gb_availability_period_hours();
    $days  = array();
    foreach ( gb_schedule_days() as $key => $label ) {
        if ( $slots ) {
            $start = '';
            $end   = '';
            foreach ( $hours as $period => $span ) {
                if ( in_array( substr( $key, 0, 3 ) . '_' . $period, $slots, true ) ) {
                    $start = $start === '' ? $span[0] : $start;
                    $end   = $span[1];
                }
            }
            $days[ $key ] = $start === ''
                ? array( 'enabled' => 0, 'start' => '09:00', 'end' => '17:00' )
                : array( 'enabled' => 1, 'start' => $start, 'end' => $end );
        } else {
            $weekend      = in_array( $key, array( 'saturday', 'sunday' ), true );
            $days[ $key ] = array( 'enabled' => $weekend ? 0 : 1, 'start' => '09:00', 'end' => '17:00' );
        }
    }
    return array( 'saved' => false, 'days' => $days );
}

/** Save the schedule and bring the public grid into line with it. */
function gb_save_cleaner_schedule( $cleaner_id, $posted ) {
    $days = gb_sanitize_schedule( $posted );
    update_post_meta( (int) $cleaner_id, '_gb_cleaner_schedule', $days );
    gb_save_availability_slots( $cleaner_id, gb_schedule_to_slots( $days ) );
    return $days;
}

/**
 * A time as the site writes it everywhere a customer reads one: 4pm, 4:30pm.
 * The same style as a cleaner's working hours, so the booking form, emails
 * and My account all agree.
 */
function gb_clock( $ts ) {
    return $ts ? str_replace( ':00', '', date( 'g:ia', (int) $ts ) ) : '';
}

function gb_format_schedule_time( $t ) {
    $ts = strtotime( '2000-01-01 ' . $t );
    return $ts ? str_replace( ':00', '', date( 'g:ia', $ts ) ) : $t;
}

/**
 * The hours in a line of plain English, with days that share the same hours
 * run together: "Mon to Fri 9am to 5pm, Sat 10am to 2pm". Empty when no
 * schedule has been saved or no day is switched on.
 */
function gb_schedule_summary( $cleaner_id ) {
    $schedule = gb_get_cleaner_schedule( $cleaner_id );
    if ( ! $schedule['saved'] ) {
        return '';
    }
    $short  = array_combine( array_keys( gb_schedule_days() ), array_values( gb_availability_days() ) );
    $groups = array();
    $prev   = null;
    foreach ( $schedule['days'] as $key => $row ) {
        $hours = $row['enabled'] ? $row['start'] . '-' . $row['end'] : null;
        if ( $hours !== null && $prev !== null && $groups && end( $groups )['hours'] === $hours && end( $groups )['last'] === $prev ) {
            $groups[ count( $groups ) - 1 ]['last'] = $key;
        } elseif ( $hours !== null ) {
            $groups[] = array( 'first' => $key, 'last' => $key, 'hours' => $hours, 'row' => $row );
        }
        $prev = $key;
    }
    $parts = array();
    foreach ( $groups as $g ) {
        $label   = $g['first'] === $g['last'] ? $short[ $g['first'] ] : $short[ $g['first'] ] . ' to ' . $short[ $g['last'] ];
        $parts[] = $label . ' ' . gb_format_schedule_time( $g['row']['start'] ) . ' to ' . gb_format_schedule_time( $g['row']['end'] );
    }
    return implode( ', ', $parts );
}

/**
 * The day-by-day editor: an on/off switch and the hours for each day. Used
 * on the cleaner's Schedule page and on the cleaner's page in Manager OS.
 */
function gb_render_schedule_editor( $cleaner_id, $field_name = 'availability' ) {
    $schedule = gb_get_cleaner_schedule( $cleaner_id );
    foreach ( gb_schedule_days() as $key => $label ) :
        $row  = $schedule['days'][ $key ];
        $name = $field_name . '[' . $key . ']';
        ?>
        <div class="gb-day-row">
            <label class="gb-day-toggle">
                <input type="checkbox" class="gb-switch-input" data-gb-day name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $row['enabled'], 1 ); ?>>
                <span class="gb-switch" aria-hidden="true"></span>
                <?php echo esc_html( $label ); ?>
            </label>
            <div class="gb-day-times <?php echo $row['enabled'] ? '' : 'is-off'; ?>">
                <input type="time" class="gb-input gb-input-sm" aria-label="<?php echo esc_attr( $label ); ?> start" name="<?php echo esc_attr( $name ); ?>[start]" value="<?php echo esc_attr( $row['start'] ); ?>">
                <span>to</span>
                <input type="time" class="gb-input gb-input-sm" aria-label="<?php echo esc_attr( $label ); ?> finish" name="<?php echo esc_attr( $name ); ?>[end]" value="<?php echo esc_attr( $row['end'] ); ?>">
            </div>
        </div>
        <?php
    endforeach;
    static $script_done = false;
    if ( ! $script_done ) :
        $script_done = true;
        ?>
        <script>
        document.addEventListener('change', function (e) {
            if (!e.target.matches || !e.target.matches('[data-gb-day]')) { return; }
            var times = e.target.closest('.gb-day-row').querySelector('.gb-day-times');
            if (times) { times.classList.toggle('is-off', !e.target.checked); }
        });
        </script>
        <?php
    endif;
}

/**
 * One-off: schedules saved before the Schedule page was linked up. Where a
 * cleaner saved hours but never ticked the old grid, their profile showed no
 * availability at all; fill the grid in from their hours. Where both exist,
 * the grid the customers have been seeing is left alone until they next save.
 */
function gb_sync_saved_schedules() {
    if ( get_option( 'gb_schedules_synced_v1' ) ) {
        return;
    }
    $ids = get_posts( array(
        'post_type'      => 'gb_cleaner',
        'post_status'    => array( 'publish', 'pending', 'draft' ),
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'meta_key'       => '_gb_cleaner_schedule',
    ) );
    foreach ( $ids as $id ) {
        $saved = get_post_meta( $id, '_gb_cleaner_schedule', true );
        if ( is_array( $saved ) && $saved && ! gb_get_availability_slots( $id ) ) {
            gb_save_availability_slots( $id, gb_schedule_to_slots( gb_sanitize_schedule( $saved ) ) );
        }
    }
    update_option( 'gb_schedules_synced_v1', 1, false );
}

/**
 * Does a booking fit the cleaner's working week? '' when it does (or when the
 * cleaner has not saved a schedule), otherwise a sentence for the customer.
 * The booking page used to accept any day and any end time, so a Sunday
 * evening booking could be paid for with someone who works Monday to Friday.
 */
function gb_booking_schedule_problem( $cleaner_id, $date, $time, $hours ) {
    $schedule = gb_get_cleaner_schedule( $cleaner_id );
    $ts       = strtotime( $date . ' ' . $time );
    if ( ! $schedule['saved'] || ! $ts ) {
        return '';
    }
    $name  = get_the_title( $cleaner_id );
    $key   = strtolower( date( 'l', $ts ) );
    $row   = isset( $schedule['days'][ $key ] ) ? $schedule['days'][ $key ] : array( 'enabled' => 0 );
    $hours_line = gb_schedule_summary( $cleaner_id );
    if ( empty( $row['enabled'] ) ) {
        return sprintf( '%s does not work on %ss. Their hours are %s.', $name, ucfirst( $key ), $hours_line );
    }
    $start = strtotime( $date . ' ' . $row['start'] );
    $end   = strtotime( $date . ' ' . $row['end'] );
    if ( $ts < $start || $ts + (int) $hours * HOUR_IN_SECONDS > $end ) {
        return sprintf(
            '%s works %s to %s on %ss, so the clean needs to start at %s or later and finish by %s.',
            $name,
            gb_format_schedule_time( $row['start'] ),
            gb_format_schedule_time( $row['end'] ),
            ucfirst( $key ),
            gb_format_schedule_time( $row['start'] ),
            gb_format_schedule_time( $row['end'] )
        );
    }
    return '';
}

/** The working week as day => [start, end] for the booking page's script. */
function gb_booking_schedule_for_script( $cleaner_id ) {
    $schedule = gb_get_cleaner_schedule( $cleaner_id );
    if ( ! $schedule['saved'] ) {
        return null;
    }
    $out = array();
    foreach ( $schedule['days'] as $key => $row ) {
        $out[ $key ] = ! empty( $row['enabled'] ) ? array( $row['start'], $row['end'] ) : null;
    }
    return $out;
}
