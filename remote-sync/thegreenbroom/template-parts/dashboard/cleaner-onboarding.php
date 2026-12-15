<?php
$gb_owner = get_user_by('id', (int)get_post_field('post_author', $pid));
$gb_stage = gb_onboarding_stage($pid);
$gb_events = $gb_owner ? get_user_meta($gb_owner->ID, 'gb_onboarding_events', true) : [];
$gb_events = is_array($gb_events) ? $gb_events : [];
uasort($gb_events, function($a,$b) { return ($b['at'] ?? 0) <=> ($a['at'] ?? 0); });
$gb_email_flag = $gb_owner ? get_user_meta($gb_owner->ID, 'gb_email_verified', true) : '';
$gb_email_at = $gb_owner ? get_user_meta($gb_owner->ID, 'gb_email_verified_at', true) : '';
$gb_email_sent = $gb_owner ? get_user_meta($gb_owner->ID, 'gb_email_verification_last_sent_at', true) : '';
$gb_email_error = $gb_owner ? get_user_meta($gb_owner->ID, 'gb_email_verification_last_error', true) : '';
?>
<div class="gb-os-card">
    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Onboarding progress</div></div></div>
    <div class="gb-os-body" style="font-size:13px; line-height:1.6;">
        <strong style="color:#166534;"><?php echo esc_html($gb_stage['label']); ?></strong>
        <p style="margin:8px 0 16px; color:#64748b;"><?php echo esc_html($gb_stage['detail']); ?></p>
        <?php if ($gb_owner): ?>
            <dl style="display:grid; grid-template-columns:130px minmax(0,1fr); gap:8px; margin:0;">
                <dt>Registered</dt><dd style="margin:0;"><?php echo esc_html(get_date_from_gmt($gb_owner->user_registered, 'j M Y, H:i')); ?></dd>
                <dt>Email</dt><dd style="margin:0; overflow-wrap:anywhere;"><?php echo esc_html($gb_owner->user_email); ?></dd>
                <dt>Email verification</dt><dd style="margin:0;"><?php echo esc_html($gb_email_flag === '1' ? 'Verified' . ($gb_email_at ? ' · ' . $gb_email_at : '') : ($gb_email_flag === '0' ? 'Not verified' : 'No historical result recorded')); ?></dd>
                <dt>Last email attempt</dt><dd style="margin:0;"><?php echo esc_html($gb_email_sent ?: 'Not recorded'); ?></dd>
            </dl>
            <?php if ($gb_email_error): ?><p style="color:#b91c1c;">Last send error: <?php echo esc_html($gb_email_error); ?></p><?php endif; ?>
            <p><a href="<?php echo esc_url(add_query_arg(['tab'=>'settings', 'section'=>'email-log', 'mail_recipient'=>$gb_owner->user_email], home_url('/manager-dashboard/'))); ?>">View email delivery history →</a></p>
        <?php endif; ?>
        <details>
            <summary style="cursor:pointer; font-weight:700;">Recorded activity<?php echo $gb_events ? ' (' . count($gb_events) . ')' : ''; ?></summary>
            <p style="font-size:12px; color:#64748b;">Activity recording starts with this update. No earlier visits can be reconstructed. Inactivity does not tell us why someone stopped. Times use the site timezone.</p>
            <?php if (!$gb_events): ?><p>No page activity recorded yet.</p><?php endif; ?>
            <?php foreach ($gb_events as $gb_key=>$gb_event): ?>
                <div style="padding:10px 0; border-top:1px solid #e2e8f0;">
                    <strong><?php echo esc_html(gb_onboarding_event_labels()[$gb_key] ?? $gb_key); ?></strong>
                    <div style="color:#64748b;">Last: <?php echo esc_html(wp_date('j M Y, g:ia', (int)$gb_event['at'])); ?><?php if (($gb_event['first'] ?? $gb_event['at']) !== $gb_event['at']): ?> · First: <?php echo esc_html(wp_date('j M Y, g:ia', (int)$gb_event['first'])); ?><?php endif; ?></div>
                    <?php if (!empty($gb_event['detail'])): ?><div><?php echo esc_html($gb_event['detail']); ?></div><?php endif; ?>
                </div>
            <?php endforeach; ?>
        </details>
    </div>
</div>
