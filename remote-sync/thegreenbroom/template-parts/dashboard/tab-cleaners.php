<?php $action = isset($_GET['action']) ? $_GET['action'] : ''; ?>

<style>
    /* --- NEW CORE UI TOKENS (No Bloat) --- */
    .gb-os-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; margin-bottom: 24px; box-shadow: 0 1px 2px rgba(0,0,0,0.03); }
    
    /* SEAMLESS EDGE HEADERS: Border spans absolute full width */
    .gb-os-head { border-bottom: 1px solid #f1f5f9; background: #fff; }
    .gb-os-head-content { padding: 12px 20px; display: flex; align-items: center; justify-content: space-between; }
    .gb-os-title { font-weight: 800; font-size: 10px; text-transform: uppercase; color: #64748b; letter-spacing: 0.6px; display: flex; align-items: center; gap: 8px; }
    .gb-os-title .dashicons { font-size: 16px; width: 16px; height: 16px; color: #2e7d32; }

    /* UNIFIED BODY PADDING */
    .gb-os-body { padding: 20px; }
    
    /* OS INPUT SYSTEM */
    .gb-os-label { display: block; font-size: 10px; font-weight: 700; color: #94a3b8; text-transform: uppercase; margin-bottom: 8px; letter-spacing: 0.5px; }
    .gb-os-input { width: 100%; padding: 11px 14px; border: 1px solid #e2e8f0; border-radius: 8px; font-size: 13px; color: #0f172a; font-family: inherit; transition: all 0.2s; background: #fff; }
    .gb-os-input:focus { border-color: #10b981; box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.05); outline: none; }

    /* IDENTITY HERO */
    .gb-identity-block { display: flex; align-items: center; gap: 24px; padding: 24px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; margin-bottom: 24px; }
    .gb-avatar-large { width: 88px; height: 88px; border-radius: 50%; object-fit: cover; border: 1px solid #e2e8f0; background: #f8fafc; }

    /* TABLE SYNERGY */
    .gb-table-os { width: 100%; border-collapse: collapse; font-size: 13px; }
    .gb-table-os th { text-align: left; padding: 12px 20px; background: #f8fafc; color: #64748b; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 1px solid #e2e8f0; }
    .gb-table-os td { padding: 15px 20px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    
    /* PILLS & BADGES */
    .pill-active { background: #dcfce7; color: #166534; padding: 3px 8px; border-radius: 4px; font-weight: 800; font-size: 9px; text-transform: uppercase; }
    .pill-trial { background: #fffbeb; color: #92400e; padding: 3px 8px; border-radius: 4px; font-weight: 800; font-size: 9px; text-transform: uppercase; }
    .pill-verified { background: #fff; color: #2e7d32; border: 1px solid #e2e8f0; padding: 4px 10px; border-radius: 20px; font-weight: 800; font-size: 10px; display: inline-flex; align-items: center; gap: 5px; }

    /* Fleet rows keep actions on one line; narrow screens scroll the table. */
    .gb-main .gb-fleet-table th, .gb-main .gb-fleet-table td { padding: 12px 14px; }
    .gb-main .gb-fleet-table tbody tr:nth-child(even) { background: #fafcfb; }
    .gb-main .gb-fleet-table tbody tr:hover { background: #f0f7f1; }
    .gb-main .gb-fleet-table td { line-height: 1.5; white-space: nowrap; }
    .gb-main .gb-fleet-table td:nth-child(3) { min-width: 125px; }
    .gb-main .gb-fleet-table td:nth-child(4),
    .gb-main .gb-fleet-table td:nth-child(5),
    .gb-main .gb-fleet-table td:nth-child(6) { white-space: nowrap; }
    .gb-main .gb-fleet-table .pill-active, .gb-main .gb-fleet-table .pill-trial { font-size: 10px; }
    .gb-main .gb-fleet-table td:nth-child(7) { min-width: 115px; }
    .gb-fleet-detail { border: 0; background: transparent; color: inherit; font: inherit; padding: 0; cursor: help; text-align: left; }
    .gb-fleet-detail:focus-visible { outline: 2px solid #2e7d32; outline-offset: 4px; }
    .gb-fleet-tooltip { position: fixed; z-index: 1000; max-width: 300px; padding: 10px 14px; border-radius: 8px; background: #0f172a; color: #fff; font-size: 12px; line-height: 1.5; box-shadow: 0 4px 16px #0002; pointer-events: none; }
    /* Keep the actions visible inside the scrolling viewport, even when the
       other columns need more width than the card provides. */
    .gb-main .gb-fleet-table th:last-child,
    .gb-main .gb-fleet-table td:last-child {
        position: sticky; right: 0; z-index: 2; width: 1%; min-width: 190px;
        background: #fff; box-shadow: -8px 0 10px -10px #64748b;
    }
    .gb-main .gb-fleet-table th:last-child { z-index: 3; text-align: right !important; }
    .gb-main .gb-fleet-table tbody tr:nth-child(even) td:last-child { background: #fafcfb; }
    .gb-main .gb-fleet-table tbody tr:hover td:last-child { background: #f0f7f1; }
    .gb-main .gb-fleet-table td:last-child > .gb-fleet-actions { display: flex; flex-wrap: nowrap; gap: 8px; width: max-content; margin-left: auto; }
    .gb-main .gb-fleet-table .gb-fleet-actions a { flex: 0 0 auto; white-space: nowrap; }

    /* Keep profile fields roomy and verification controls together. */
    .gb-profile-editor { container-type: inline-size; }
    .gb-profile-editor .gb-os-grid { grid-template-columns: minmax(0, 3fr) minmax(320px, 2fr); }
    .gb-profile-editor .gb-os-main, .gb-profile-editor .gb-os-sidebar { min-width: 0; }
    .gb-profile-editor .gb-os-input { box-sizing: border-box; max-width: 100%; }
    .gb-profile-editor .gb-os-body { overflow-wrap: anywhere; }
    .gb-profile-editor .gb-avatar-large { flex-shrink: 0; }
    .gb-profile-editor .gb-identity-block > div:last-child { min-width: 0; }
    .gb-profile-editor .gb-edit-header { gap: 20px; flex-wrap: wrap; }
    .gb-profile-editor .gb-edit-header > div:last-child { flex-wrap: wrap; }
    .gb-profile-editor .gb-avail-editor { overflow-x: auto; }
    .gb-profile-editor .gb-avail-table { min-width: 380px; }
    .gb-profile-editor .gb-avail-table th { white-space: nowrap; }
    @container (max-width: 900px) {
        .gb-profile-editor .gb-os-grid { grid-template-columns: minmax(0, 1fr); }
    }
    @media (max-width: 560px) {
        .gb-profile-editor .gb-identity-block { align-items: flex-start; gap: 12px; padding: 16px; }
        .gb-profile-editor .gb-avatar-large { width: 56px; height: 56px; }
    }
</style>

<?php if ($action == 'edit') {
    $pid = intval($_GET['id']);
    $post = $pid ? get_post($pid) : (object)['ID'=>0, 'post_title'=>'', 'post_content'=>'', 'post_status'=>'draft'];
    
    $gb_applicant = $pid ? get_user_by('id', (int)get_post_field('post_author', $pid)) : null;
    // Core Data
    $rate = get_post_meta($pid, 'hourly_rate', true);
    $loc = gb_get_cleaner_location($pid);
    $exp = get_post_meta($pid, '_gb_experience', true);
    $avail = get_post_meta($pid, '_gb_availability', true);
    $sub_st = get_post_meta($pid, '_gb_subscription_status', true) ?: 'trial';
    $image_url = get_the_post_thumbnail_url($pid, 'medium') ?: '';
    $stripe_account_id = sanitize_text_field((string) get_post_meta($pid, '_gb_stripe_account_id', true));
    $stripe_charges_enabled = get_post_meta($pid, '_gb_stripe_charges_enabled', true) === '1';
    $stripe_payouts_enabled = get_post_meta($pid, '_gb_stripe_payouts_enabled', true) === '1';
    $stripe_details_submitted = get_post_meta($pid, '_gb_stripe_details_submitted', true) === '1';
    $stripe_requirements_due_count = (int) get_post_meta($pid, '_gb_stripe_requirements_due_count', true);
    $stripe_connect_status = get_post_meta($pid, '_gb_stripe_connect_status', true) ?: 'not_connected';
    $stripe_last_sync = get_post_meta($pid, '_gb_stripe_last_sync', true);
    $stripe_last_error = get_post_meta($pid, '_gb_stripe_last_error', true);
    $payout_interval = gb_normalize_payout_interval(get_post_meta($pid, '_gb_stripe_payout_interval', true));
    $stripe_mode = function_exists('gb_get_stripe_config') ? (gb_get_stripe_config()['mode'] ?? 'test') : 'test';
    $connect_redirect = home_url('/manager-dashboard?tab=cleaners&action=edit&id=' . $pid);
    $connect_onboard_url = wp_nonce_url(
        gb_connect_action_url('gb_connect_onboarding', $pid, $connect_redirect),
        'gb_connect_onboarding_' . $pid
    );
    $connect_login_url = wp_nonce_url(
        gb_connect_action_url('gb_connect_login_link', $pid, $connect_redirect),
        'gb_connect_login_' . $pid
    );
    $connect_sync_url = wp_nonce_url(
        gb_connect_action_url('gb_connect_sync', $pid, $connect_redirect),
        'gb_connect_sync_' . $pid
    );
    $connect_notice = isset($_GET['connect']) ? sanitize_key(wp_unslash($_GET['connect'])) : '';
    $connect_notice_msg = isset($_GET['connect_msg']) ? sanitize_text_field(wp_unslash($_GET['connect_msg'])) : '';
    $connect_status_labels = [
        'active' => 'Active',
        'pending_review' => 'Pending Review',
        'restricted' => 'Restricted',
        'needs_onboarding' => 'Needs Onboarding',
        'not_connected' => 'Not Connected',
    ];
    $connect_status_label = isset($connect_status_labels[$stripe_connect_status]) ? $connect_status_labels[$stripe_connect_status] : ucwords(str_replace('_', ' ', $stripe_connect_status));
    $verification_docs = function_exists('gb_get_cleaner_verification_documents') ? gb_get_cleaner_verification_documents($pid) : [];
?>
    <form method="post" class="gb-profile-editor">
        <input type="hidden" name="post_id" value="<?php echo $pid; ?>">
        <input type="hidden" name="gb_save_action" value="save_cleaner">
        <?php wp_nonce_field('gb_manager_action', 'gb_manager_nonce'); ?>

        <?php if ($gb_applicant): ?>
            <p><strong>Service area to review:</strong> <?php echo esc_html($loc ?: 'Not supplied'); ?>. Recruitment areas: <?php echo esc_html(implode(', ', gb_application_areas())); ?>.</p>
            <p><strong>Applicant email:</strong> <a href="<?php echo esc_url('mailto:' . $gb_applicant->user_email); ?>"><?php echo esc_html($gb_applicant->user_email); ?></a></p>
        <?php endif; ?>
        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'incomplete'): ?>
            <?php $gb_still_missing = function_exists('gb_cleaner_verification_missing') ? gb_cleaner_verification_missing($pid) : []; ?>
            <div class="gb-card" style="margin-bottom:16px; background:#fffbeb; border-color:#fde68a; color:#92400e; padding:12px 14px;">
                Saved, but <strong>not made live</strong>: this cleaner cannot go live until everything is on file.
                <?php if (!empty($gb_still_missing)): ?>
                    Still missing: <?php echo esc_html(implode(', ', $gb_still_missing)); ?>.
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($connect_notice === 'error' && $connect_notice_msg !== ''): ?>
            <div class="gb-card" style="margin-bottom:16px; background:#fef2f2; border-color:#fee2e2; color:#991b1b; padding:12px 14px;">
                Stripe Connect: <?php echo esc_html($connect_notice_msg); ?>
            </div>
        <?php elseif (in_array($connect_notice, ['returned', 'synced'], true)): ?>
            <div class="gb-card" style="margin-bottom:16px; background:#f0fdf4; border-color:#dcfce7; color:#166534; padding:12px 14px;">
                Stripe Connect <?php echo $connect_notice === 'synced' ? 'status synced.' : 'onboarding returned successfully.'; ?>
            </div>
        <?php endif; ?>
        
        <div class="gb-edit-header" style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:24px;">
            <div>
                <a href="?tab=cleaners" style="text-decoration:none; color:#2e7d32; font-weight:700; font-size:12px;">← BACK TO PROFESSIONALS</a>
                <h1 class="gb-title" style="margin:8px 0 0; font-size:28px; font-weight:800; color:#0f172a; letter-spacing:-0.8px;">Manage Profile</h1>
                <p style="margin:5px 0 0; color:#64748b; font-size:14px;">Update cleaner profile content, subscription status, and performance data.</p>
            </div>
            <div style="display:flex; gap:12px;">
                <?php
                // A new or draft profile starts on Pending, never on Live:
                // the browser picks the first option when none is selected.
                $gb_status_now = ($post && in_array($post->post_status, ['publish', 'pending', 'draft'], true)) ? $post->post_status : 'pending';
                ?>
                <select name="post_status" class="gb-os-input" style="width:170px;">
                    <option value="pending" <?php selected($gb_status_now, 'pending'); ?>>Pending Approval</option>
                    <option value="draft" <?php selected($gb_status_now, 'draft'); ?>>Draft (not applied)</option>
                    <option value="publish" <?php selected($gb_status_now, 'publish'); ?>>Verified (Live)</option>
                </select>
                <button type="submit" class="gb-header-btn" style="background:#2e7d32; color:#fff; border:none; padding:0 24px; height:42px; border-radius:8px; font-weight:700; cursor:pointer;">Save Changes</button>
            </div>
        </div>

        <div class="gb-os-grid">
            
            <div class="gb-os-main">
                <?php if ($pid) { include get_template_directory() . '/template-parts/dashboard/cleaner-onboarding.php'; } ?>
                <div class="gb-identity-block">
                    <?php if($image_url): ?><img src="<?php echo esc_url($image_url); ?>" class="gb-avatar-large"><?php else: ?><div class="gb-avatar-large" style="display:flex; align-items:center; justify-content:center;"><span class="dashicons dashicons-camera" style="font-size:28px; color:#cbd5e1;"></span></div><?php endif; ?>
                    <div style="flex-grow:1;">
                        <label class="gb-os-label">Display Name</label>
                        <input type="text" name="post_title" class="gb-os-input" style="font-size:18px; font-weight:700;" value="<?php echo esc_attr($post->post_title); ?>">
                        <?php if (!$image_url && $pid): ?>
                            <?php // Not a vetting gap, so it stays out of the Vetting column, but
                                  // listings without a photo look poor and the cleaner may need a nudge. ?>
                            <div style="margin-top:8px; font-size:12px; color:#92400e; background:#fffbeb; border:1px solid #fde68a; border-radius:6px; padding:6px 10px; display:inline-block;">
                                No profile photo yet. Their listing shows a grey placeholder until they add one from Edit Profile.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title"><span class="dashicons dashicons-editor-alignleft"></span> Experience & About</div></div></div>
                    <div class="gb-os-body">
                        <?php wp_editor($post->post_content, 'post_content', ['textarea_rows' => 8, 'media_buttons' => false]); ?>
                    </div>
                </div>

                <?php
                /*
                 * The three checks the public Green Broom Verified badge stands
                 * on. Recorded explicitly here because the badge is a promise to
                 * customers: it should reflect a decision a manager made, not
                 * something inferred from whatever files happen to be present -
                 * especially as those files are deleted on approval.
                 */
                $gb_checks = function_exists('gb_get_cleaner_checks') ? gb_get_cleaner_checks($pid) : array('id'=>false,'dbs'=>false,'refs'=>false);
                $gb_all_checks = $gb_checks['id'] && $gb_checks['dbs'] && $gb_checks['refs'];
                ?>
                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Green Broom Verified checks</div></div></div>
                    <div class="gb-os-body">
                        <p style="margin:0 0 14px; font-size:12.5px; color:#64748b;">
                            The badge shown to customers means all three of these are complete. Tick each one as you confirm it.
                            <?php if (!$gb_all_checks): ?>
                                <strong style="color:#b45309;">The badge is currently hidden on this cleaner&rsquo;s profile and listing because at least one check is outstanding.</strong>
                            <?php endif; ?>
                        </p>
                        <?php foreach ([
                            'id'   => ['_gb_check_id', 'Identity verified', 'Government issued I/D uploaded, checked and verified'],
                            'dbs'  => ['_gb_check_dbs', 'Basic DBS certificate verified', 'Basic DBS Certificate checked and verified; status periodically reviewed'],
                            'refs' => ['_gb_check_refs', '2 references verified', 'Two character references supplied, referees contacted and replies on file'],
                        ] as $gb_ck => $gb_cfg): list($gb_meta, $gb_lbl, $gb_note) = $gb_cfg; ?>
                            <label style="display:flex; gap:11px; align-items:flex-start; padding:11px 0; border-bottom:1px solid #f1f5f9;">
                                <input type="hidden" name="<?php echo esc_attr($gb_meta); ?>" value="0">
                                <input type="checkbox" name="<?php echo esc_attr($gb_meta); ?>" value="1" <?php checked($gb_checks[$gb_ck]); ?> style="margin-top:3px;">
                                <span>
                                    <span style="display:block; font-size:13px; font-weight:700; color:#0f172a;"><?php echo esc_html($gb_lbl); ?></span>
                                    <span style="display:block; font-size:11.5px; color:#64748b; margin-top:2px;"><?php echo esc_html($gb_note); ?></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                        <p style="margin:14px 0 0; font-size:11.5px; color:#94a3b8;">
                            Reference details being supplied does not mean they have been verified. Only tick references after contacting both referees and recording their replies.
                        </p>
                    </div>
                </div>

                <?php
                /*
                 * The documents are destroyed on approval, which is correct -
                 * but it left nothing to answer "on what basis was this person
                 * verified?". This is that record: what was checked, by whom,
                 * when, and the fingerprint of each document seen. No ID data.
                 */
                $gb_audit = class_exists('GB_Verification_Log') ? GB_Verification_Log::get($post->ID) : [];
                ?>
                <div class="gb-os-card">
                    <div class="gb-os-head">
                        <div class="gb-os-head-content"><div class="gb-os-title">Verification Audit Trail</div></div>
                        <?php if (!empty($gb_audit)): ?>
                            <a class="gb-btn-small-os" href="<?php echo esc_url(wp_nonce_url(add_query_arg([
                                'gb_action' => 'export_verification_log',
                                'cleaner'   => $post->ID,
                            ], home_url('/')), 'gb_export_verification_log_' . $post->ID)); ?>">Download CSV</a>
                        <?php endif; ?>
                    </div>
                    <div class="gb-os-body">
                        <p style="margin:0 0 14px; font-size:12.5px; color:#64748b;">
                            Evidence of the checks carried out, kept after the documents themselves are destroyed.
                            Each document is fingerprinted on arrival &mdash; if this cleaner ever produces the certificate again,
                            it can be matched against the one actually seen. No identity data is stored here.
                        </p>
                        <p style="margin:-6px 0 14px; font-size:11.5px; color:#94a3b8;">
                            Kept for <?php echo esc_html(function_exists('gb_get_audit_retention_years') ? gb_get_audit_retention_years() : 6); ?> years after a cleaner&rsquo;s profile is taken down, then erased automatically.
                            Change this under Settings &rarr; Data retention.
                        </p>
                        <?php if (empty($gb_audit)): ?>
                            <p style="margin:0; font-size:12.5px; color:#64748b;">Nothing recorded yet. Entries appear as documents are received and checks are ticked.</p>
                        <?php else: ?>
                            <div class="gb-table-scroll">
                                <table class="gb-booking-table">
                                    <thead><tr><th>When</th><th>Event</th><th>Details</th><th>By</th></tr></thead>
                                    <tbody>
                                    <?php foreach (array_reverse($gb_audit) as $gb_row): ?>
                                        <tr>
                                            <td style="white-space:nowrap; font-size:12px;"><?php echo esc_html(date_i18n('j M Y, H:i', strtotime($gb_row['at']))); ?></td>
                                            <td style="font-size:12px; font-weight:700; color:#0f172a;"><?php echo esc_html(GB_Verification_Log::describe($gb_row['event'])); ?></td>
                                            <td style="font-size:11.5px; color:#64748b;">
                                                <?php foreach ((array) $gb_row['detail'] as $gb_dk => $gb_dv):
                                                    if ($gb_dv === '') { continue; } ?>
                                                    <div>
                                                        <?php echo esc_html(ucfirst(str_replace('_', ' ', $gb_dk))); ?>:
                                                        <?php if ($gb_dk === 'sha256'): ?>
                                                            <code style="font-size:10.5px; word-break:break-all;"><?php echo esc_html($gb_dv); ?></code>
                                                        <?php else: ?>
                                                            <?php echo esc_html($gb_dv); ?>
                                                        <?php endif; ?>
                                                    </div>
                                                <?php endforeach; ?>
                                            </td>
                                            <td style="font-size:11.5px; color:#64748b;"><?php echo esc_html($gb_row['actor']); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Verification Documents</div></div></div>
                    <div class="gb-os-body">
                        <?php if ($post->post_status === 'publish'): ?>
                            <div style="font-size:12px; color:#166534; background:#f0fdf4; border:1px solid #dcfce7; border-radius:8px; padding:12px;">
                                This cleaner is verified. For data protection, the ID and DBS documents they uploaded for review are automatically and permanently deleted once approval is granted, so sensitive files are never kept on the platform longer than needed. The audit trail above records what was checked and when, so the decision can still be evidenced.
                            </div>
                        <?php else: ?>
                            <?php
                            /*
                             * Proof of address is no longer asked for. It is only
                             * listed when an earlier applicant already uploaded one,
                             * so the manager can still see it; it is deleted on
                             * approval with the rest and never blocks approval.
                             */
                            $gb_doc_rows = ['doc_id' => 'Government ID', 'doc_dbs' => 'DBS Certificate'];
                            if (!empty($verification_docs['doc_address'])) {
                                $gb_doc_rows['doc_address'] = 'Proof of Address (no longer required)';
                            }
                            ?>
                            <?php foreach ($gb_doc_rows as $doc_key => $doc_label): ?>
                                <?php
                                $doc = isset($verification_docs[$doc_key]) && is_array($verification_docs[$doc_key]) ? $verification_docs[$doc_key] : [];
                                $doc_url = function_exists('gb_get_cleaner_verification_document_url') ? gb_get_cleaner_verification_document_url($pid, $doc_key) : '';
                                $uploaded_at = !empty($doc['uploaded_at']) ? date_i18n('M j, Y g:i a', strtotime((string) $doc['uploaded_at'])) : '';
                                $storage_label = !empty($doc['storage']) && $doc['storage'] === 'legacy' ? 'Legacy media upload' : 'Private storage';
                                ?>
                                <div style="display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 0; border-bottom:1px solid #f1f5f9;">
                                    <div>
                                        <div style="font-weight:700; color:#0f172a;"><?php echo esc_html($doc_label); ?></div>
                                        <?php if (!empty($doc['status']) && $doc['status'] === 'available'): ?>
                                            <div style="font-size:11px; color:#64748b;">
                                                <?php echo esc_html($storage_label); ?><?php echo $uploaded_at ? ' · Uploaded ' . esc_html($uploaded_at) : ''; ?>
                                            </div>
                                        <?php else: ?>
                                            <div style="font-size:11px; color:#94a3b8;">No document on file yet.</div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($doc_url !== '' && !empty($doc['status']) && $doc['status'] === 'available'): ?>
                                        <a href="<?php echo esc_url($doc_url); ?>" target="_blank" rel="noopener" class="gb-btn-small-os" style="justify-content:center; white-space:nowrap;">View</a>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                            <div style="font-size:11px; color:#64748b; margin-top:12px;">
                                Uploaded verification files (ID and DBS) are kept in private storage — never the public media library — and are automatically and permanently deleted once the cleaner is marked verified.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php
                $v_phone      = get_post_meta($pid, '_gb_cleaner_phone', true);
                $v_ref1_name  = get_post_meta($pid, '_gb_ref1_name', true);
                $v_ref1_addr  = get_post_meta($pid, '_gb_ref1_address', true);
                $v_ref1_email = get_post_meta($pid, '_gb_ref1_email', true);
                $v_ref2_name  = get_post_meta($pid, '_gb_ref2_name', true);
                $v_ref2_addr  = get_post_meta($pid, '_gb_ref2_address', true);
                $v_ref2_email = get_post_meta($pid, '_gb_ref2_email', true);
                $v_ref1_rel   = get_post_meta($pid, '_gb_ref1_relationship', true);
                $v_ref2_rel   = get_post_meta($pid, '_gb_ref2_relationship', true);
                // '1' confirmed, '0' not confirmed, '' never asked (submitted
                // before the not-a-relative question was added).
                $v_ref1_notrel = (string) get_post_meta($pid, '_gb_ref1_not_relative', true);
                $v_ref2_notrel = (string) get_post_meta($pid, '_gb_ref2_not_relative', true);
                ?>
                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Phone &amp; Character References</div></div></div>
                    <div class="gb-os-body">
                        <div style="padding:6px 0 12px; border-bottom:1px solid #f1f5f9;">
                            <div style="font-size:11px; color:#94a3b8; text-transform:uppercase; font-weight:700;">Cleaner Phone</div>
                            <div style="font-weight:700; color:#0f172a;"><?php echo $v_phone ? esc_html($v_phone) : '<span style="color:#ef4444; font-weight:600;">Not provided</span>'; ?></div>
                        </div>
                        <p style="margin:12px 0 0; font-size:11.5px; color:#94a3b8;">
                            Referees must be verifiable and must not be relatives. Contact each one before ticking &ldquo;2 references verified&rdquo;.
                        </p>
                        <?php foreach ([
                            ['1', $v_ref1_name, $v_ref1_addr, $v_ref1_email, $v_ref1_rel, $v_ref1_notrel],
                            ['2', $v_ref2_name, $v_ref2_addr, $v_ref2_email, $v_ref2_rel, $v_ref2_notrel],
                        ] as $ref):
                            list($rn, $r_name, $r_addr, $r_email, $r_rel, $r_notrel) = $ref; ?>
                            <div style="padding:12px 0; border-bottom:1px solid #f1f5f9;">
                                <div style="font-size:11px; color:#94a3b8; text-transform:uppercase; font-weight:700; margin-bottom:6px;">Reference <?php echo esc_html($rn); ?></div>
                                <?php if ($r_name || $r_addr || $r_email): ?>
                                    <div style="font-weight:700; color:#0f172a;"><?php echo esc_html($r_name ?: '—'); ?></div>
                                    <div style="font-size:13px; color:#475569;"><?php echo esc_html($r_addr ?: '—'); ?></div>
                                    <div style="font-size:13px; color:#475569;"><?php echo esc_html($r_email ?: '—'); ?></div>
                                    <div style="font-size:13px; color:#475569; margin-top:4px;">
                                        How they know them: <?php echo $r_rel !== '' ? '<strong style="color:#0f172a;">' . esc_html($r_rel) . '</strong>' : '<span style="color:#94a3b8;">Not given</span>'; ?>
                                    </div>
                                    <div style="font-size:12px; margin-top:4px;">
                                        <?php if ($r_notrel === '1'): ?>
                                            <span style="color:#166534; font-weight:700;">✓ Cleaner confirmed this person is not a relative</span>
                                        <?php elseif ($r_notrel === '0'): ?>
                                            <span style="color:#b91c1c; font-weight:700;">Not confirmed as a non-relative</span>
                                        <?php else: ?>
                                            <span style="color:#b45309;">Submitted before we asked about relatives. Check this when you contact them.</span>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div style="color:#ef4444; font-size:13px; font-weight:600;">Not provided</div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php
                $toa_signed  = get_post_meta($pid, '_gb_toa_signed', true) === '1';
                $toa_name    = get_post_meta($pid, '_gb_toa_signed_name', true);
                $toa_title   = get_post_meta($pid, '_gb_toa_signed_title', true);
                $toa_date    = get_post_meta($pid, '_gb_toa_signed_date', true);
                ?>
                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Terms of Association</div></div></div>
                    <div class="gb-os-body">
                        <?php if ($toa_signed): ?>
                            <div style="font-weight:700; color:#166534;">✅ Signed</div>
                            <div style="font-size:13px; color:#475569; margin-top:4px;">
                                <?php echo esc_html($toa_name); ?> (<?php echo esc_html($toa_title); ?>)<?php echo $toa_date ? ' · ' . esc_html(date_i18n('j M Y', strtotime($toa_date))) : ''; ?>
                            </div>
                            <a href="<?php echo esc_url(add_query_arg('agreement_id', $pid, home_url('/manager-dashboard'))); ?>" target="_blank" rel="noopener" class="gb-btn-small-os" style="margin-top:12px; justify-content:center;">Print / Download Agreement</a>
                        <?php else: ?>
                            <div style="color:#ef4444; font-weight:600; font-size:13px;">Not signed yet</div>
                            <div style="font-size:12px; color:#94a3b8; margin-top:4px;">The cleaner must sign before they can be verified.</div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Service Details</div></div></div>
                    <div class="gb-os-body">
                        <div style="margin-bottom:15px;">
                            <label class="gb-os-label">Hourly Rate (£)</label>
                            <input type="number" name="hourly_rate" class="gb-os-input" value="<?php echo esc_attr($rate); ?>">
                        </div>
                        <div style="margin-bottom:15px;">
                            <label class="gb-os-label">Location</label>
                            <input type="text" name="_gb_location" class="gb-os-input" value="<?php echo esc_attr($loc); ?>
            <label for="gb-pilot-status">Pilot Area Decision</label>
            <select id="gb-pilot-status" name="_gb_pilot_area_status" class="gb-os-input">
                <?php foreach ([''=>'Use Service Area', 'allowed'=>'Area Confirmed — Allow Setup', 'outside'=>'Outside Pilot — Pause Setup'] as $value=>$label): ?><option value="<?php echo esc_attr($value); ?>" <?php selected(get_post_meta($pid, '_gb_pilot_area_status', true), $value); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
            </select>
">
                        </div>
                        <label class="gb-os-label">Experience</label>
                        <input type="text" name="_gb_experience" class="gb-os-input" value="<?php echo esc_attr($exp); ?>">
                    </div>
                </div>

                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Performance Stats</div></div></div>
                    <div class="gb-os-body">
                        <div style="margin-bottom:15px;">
                            <label class="gb-os-label">Availability Status</label>
                            <select name="_gb_availability" class="gb-os-input">
                                <option value="Available" <?php selected($avail, 'Available'); ?>>Available</option>
                                <option value="Booked" <?php selected($avail, 'Booked'); ?>>Fully Booked</option>
                            </select>
                        </div>
                        <?php
                        /*
                         * Rating and review count were typed in here. They fed
                         * the cleaner's own dashboard and the manager overview
                         * average, while the public profile used the real
                         * figure computed from approved reviews - so the two
                         * could say different things about the same cleaner.
                         *
                         * Both readers now use the computed figure, and the
                         * boxes are gone: there is nothing to type, and a
                         * rating nobody left is not a rating.
                         */
                        $gb_real_rating = function_exists('gb_get_cleaner_rating') ? gb_get_cleaner_rating($pid) : ['average' => 0.0, 'rated' => 0];
                        ?>
                        <div style="margin-top:15px;">
                            <label class="gb-os-label">Rating</label>
                            <p style="margin:4px 0 0; color:#94a3b8; font-size:12px; line-height:1.5;">
                                <?php if ((int) $gb_real_rating['rated'] > 0): ?>
                                    <?php echo esc_html(number_format((float) $gb_real_rating['average'], 1)); ?> from <?php echo (int) $gb_real_rating['rated']; ?> rated <?php echo esc_html(_n('review', 'reviews', (int) $gb_real_rating['rated'], 'thegreenbroom')); ?>. Counted from approved reviews &mdash; not editable.
                                <?php else: ?>
                                    No rated reviews yet. This is counted from approved reviews and cannot be typed in.
                                <?php endif; ?>
                            </p>
                        </div>
                        <?php if (function_exists('gb_render_availability_editor')): ?>
                            <div style="margin-top:20px;">
                                <label class="gb-os-label">Usual availability</label>
                                <?php gb_render_availability_editor($pid); ?>
                            </div>
                        <?php endif; ?>
                        <?php
                        /*
                         * Track record, for information only. These are counted
                         * from confirmed bookings whose date has passed, so
                         * there is nothing to type in and nothing to correct -
                         * and they stay off the public profile until they are
                         * above zero.
                         */
                        $gb_cleaner_stats = function_exists('gb_get_cleaner_stats') ? gb_get_cleaner_stats($pid) : ['completed' => 0, 'repeat' => 0];
                        ?>
                        <div style="margin-top:20px;">
                            <label class="gb-os-label">Track record</label>
                            <p style="margin:4px 0 0; color:#94a3b8; font-size:12px; line-height:1.5;">
                                <?php echo (int) $gb_cleaner_stats['completed']; ?> completed, <?php echo (int) $gb_cleaner_stats['repeat']; ?> repeat customers. Counted from confirmed bookings whose date has passed &mdash; not editable, and hidden on the public profile while they are zero.
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="gb-os-sidebar">
                <div class="gb-os-card" style="border-top: 3px solid #10b981;">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Subscription</div></div></div>
                    <div class="gb-os-body">
                        <div style="margin-bottom:15px;">
                            <label class="gb-os-label">Account Type</label>
                            <select name="_gb_subscription_status" class="gb-os-input">
                                <option value="trial" <?php selected($sub_st, 'trial'); ?>>Free Trial</option>
                                <option value="active" <?php selected($sub_st, 'active'); ?>>Active Member</option>
                                <?php // Stripe can now set this, and without the option a cancelled
                                      // cleaner would silently revert to Free Trial on the next save. ?>
                                <option value="cancelled" <?php selected($sub_st, 'cancelled'); ?>>Cancelled</option>
                            </select>
                        </div>
                        <label class="gb-os-label">Next Renewal</label>
                        <input type="date" name="_gb_sub_renewal" class="gb-os-input" value="<?php echo esc_attr(get_post_meta($pid, '_gb_sub_renewal', true)); ?>">
                    </div>
                </div>

                <?php
                /*
                 * What Stripe says about this cleaner's listing in the mode the
                 * site is in now (the Account Type above is not tied to a mode,
                 * so a test-mode "active" would still read as active once live),
                 * whether they have had the free months, and any sign that this
                 * is the same person as another cleaner account.
                 */
                if ($pid && function_exists('gb_identity_render_manager_panel')) {
                    gb_identity_render_manager_panel($pid);
                }
                ?>

                <div class="gb-os-card">
                    <div class="gb-os-head"><div class="gb-os-head-content"><div class="gb-os-title">Stripe Connect</div></div></div>
                    <div class="gb-os-body">
                        <div style="margin-bottom:12px;">
                            <label class="gb-os-label">Connect Status</label>
                            <div style="font-weight:700; color:#0f172a;"><?php echo esc_html($connect_status_label); ?></div>
                            <div style="font-size:11px; color:#64748b; margin-top:4px;">Environment: <?php echo $stripe_mode === 'live' ? 'Live' : 'Test (Sandbox)'; ?></div>
                        </div>
                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px; margin-bottom:12px; font-size:12px;">
                            <div>Charges: <strong><?php echo $stripe_charges_enabled ? 'Enabled' : 'Disabled'; ?></strong></div>
                            <div>Payouts: <strong><?php echo $stripe_payouts_enabled ? 'Enabled' : 'Disabled'; ?></strong></div>
                            <div>Details: <strong><?php echo $stripe_details_submitted ? 'Submitted' : 'Missing'; ?></strong></div>
                            <div>Requirements: <strong><?php echo (int) $stripe_requirements_due_count; ?> due</strong></div>
                        </div>

                        <div style="margin-bottom:12px;">
                            <label class="gb-os-label">Connected Account ID</label>
                            <input type="text" class="gb-os-input" value="<?php echo esc_attr($stripe_account_id ?: 'Not connected yet'); ?>" readonly>
                        </div>

                        <div style="margin-bottom:12px;">
                            <label class="gb-os-label">Payout Schedule</label>
                            <select name="_gb_stripe_payout_interval" class="gb-os-input">
                                <option value="daily" <?php selected($payout_interval, 'daily'); ?>>Daily</option>
                                <option value="manual" <?php selected($payout_interval, 'manual'); ?>>Manual</option>
                                <option value="weekly" <?php selected($payout_interval, 'weekly'); ?>>Weekly</option>
                                <option value="monthly" <?php selected($payout_interval, 'monthly'); ?>>Monthly</option>
                            </select>
                        </div>

                        <?php if ($stripe_last_sync): ?>
                            <div style="font-size:11px; color:#64748b; margin-bottom:10px;">Last synced: <?php echo esc_html(date_i18n('M j, Y g:i a', strtotime($stripe_last_sync))); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($stripe_last_error)): ?>
                            <div style="font-size:11px; color:#b91c1c; margin-bottom:10px;"><?php echo esc_html($stripe_last_error); ?></div>
                        <?php endif; ?>

                        <div style="display:grid; gap:8px;">
                            <a href="<?php echo esc_url($connect_onboard_url); ?>" class="gb-btn-small-os" style="justify-content:center;"><?php echo $stripe_account_id ? 'Continue Onboarding' : 'Start Onboarding'; ?></a>
                            <?php if ($stripe_account_id): ?>
                                <a href="<?php echo esc_url($connect_login_url); ?>" class="gb-btn-small-os" style="justify-content:center;">Open Express Dashboard</a>
                                <a href="<?php echo esc_url($connect_sync_url); ?>" class="gb-btn-small-os" style="justify-content:center;">Sync Stripe Status</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </form>

<?php } else {
    // --- LIST VIEW (Full Table Aligned) ---
?>
    <div class="gb-edit-header" style="display:flex; justify-content:space-between; align-items:flex-end; margin-bottom:24px;">
        <div>
            <h1 class="gb-title" style="font-size:28px; font-weight:800; color:#0f172a; margin:0; letter-spacing:-1px;">Fleet Management</h1>
            <p style="color: #64748b; margin-top: 6px; font-size: 15px;">Review professionals and active subscription data.</p>
        </div>
        <a href="?tab=cleaners&action=edit&id=0" class="gb-btn-primary-os" style="background:#2e7d32; color:#fff; text-decoration:none; padding:10px 20px; border-radius:8px; font-weight:700; font-size:14px;">+ Add Professional</a>
    </div>

    <div class="gb-os-card" style="padding:0; overflow:hidden;">
        <div class="gb-table-scroll">
        <table class="gb-table-os gb-fleet-table">
            <thead>
                <tr>
                    <th style="width:60px;"></th>
                    <th>Professional</th>
                    <th>Subscription</th>
                    <th>Rate</th>
                    <th>Payments</th>
                    <th>Setup stage</th>
                    <th>Vetting</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                // Paged: it used to show the 20 newest and nothing else, so any
                // cleaner past that - older applicants included - could not be
                // reached from the list at all.
                $gb_fleet_page = isset($_GET['fleet_page']) ? max(1, absint($_GET['fleet_page'])) : 1;
                $cleaners = new WP_Query(['post_type' => 'gb_cleaner', 'post_status' => ['publish', 'pending', 'draft'], 'posts_per_page' => 25, 'paged' => $gb_fleet_page]);
                if($cleaners->have_posts()): while($cleaners->have_posts()): $cleaners->the_post(); 
                    $cid = get_the_ID(); $st = get_post_status(); $rate = get_post_meta($cid, 'hourly_rate', true) ?: '25';
                    $sub = get_post_meta($cid, '_gb_subscription_status', true) ?: 'trial';
                    $thumb = get_the_post_thumbnail_url($cid, 'thumbnail');
                    $connect_status = get_post_meta($cid, '_gb_stripe_connect_status', true) ?: 'not_connected';
                    $charges_enabled = get_post_meta($cid, '_gb_stripe_charges_enabled', true) === '1';
                    $payouts_enabled = get_post_meta($cid, '_gb_stripe_payouts_enabled', true) === '1';
                    $loc = gb_get_cleaner_location($cid);
                    if ($loc === '') {
                        // A manager needs to see that this is missing, not a
                        // stand-in that reads like a real answer.
                        $loc = 'No location set';
                    }
                    $vetting_gaps = function_exists('gb_get_cleaner_vetting_gaps') ? gb_get_cleaner_vetting_gaps($cid) : [];
                ?>
                <tr>
                    <td>
                        <?php if($thumb): ?><img src="<?php echo esc_url($thumb); ?>" style="width:36px; height:36px; border-radius:50%; object-fit:cover; border:1px solid #e2e8f0;"><?php else: ?><div style="width:36px; height:36px; border-radius:50%; background:#f1f5f9; display:flex; align-items:center; justify-content:center; border:1px solid #e2e8f0;"><span class="dashicons dashicons-admin-users" style="color:#cbd5e1; font-size:18px;"></span></div><?php endif; ?>
                    </td>
                    <td>
                        <?php
                        ob_start();
                        if (function_exists('gb_identity_render_list_badges')) { gb_identity_render_list_badges($cid); }
                        $gb_identity_detail = trim(wp_strip_all_tags(ob_get_clean()));
                        $gb_profile_detail = $loc . (!$thumb ? ' · No profile photo' : '') . ($gb_identity_detail !== '' ? ' · ' . $gb_identity_detail : '');
                        ?>
                        <button type="button" class="gb-fleet-detail" data-fleet-detail="<?php echo esc_attr($gb_profile_detail); ?>" aria-label="<?php echo esc_attr(get_the_title() . ': ' . $gb_profile_detail); ?>">
                            <strong style="color:#1b5e20; font-size:14px;"><?php the_title(); ?></strong><?php if ($gb_identity_detail !== ''): ?> <span style="color:#b45309;">ⓘ</span><?php endif; ?>
                        </button>
                        <?php $gb_email_user = get_user_by('id', (int)get_post_field('post_author', $cid)); if ($gb_email_user): ?>
                            <a href="<?php echo esc_url('mailto:' . $gb_email_user->user_email); ?>" style="margin-left:8px; font-size:12px;" title="<?php echo esc_attr($gb_email_user->user_email); ?>">Email</a>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php
                        // The listing as Stripe has it in the current mode, not
                        // the hand-set Account Type, which is not tied to a mode.
                        if (function_exists('gb_identity_render_listing_pill')) {
                            gb_identity_render_listing_pill($cid);
                        } else {
                            ?><span class="<?php echo ($sub === 'active') ? 'pill-active' : 'pill-trial'; ?>"><?php echo esc_html($sub); ?></span><?php
                        }
                        ?>
                    </td>
                    <td style="font-weight:700; color:#0f172a;">£<?php echo esc_html($rate); ?>/hr</td>
                    <td>
                        <?php if ($connect_status === 'active' && $charges_enabled): ?>
                            <span class="pill-active">Ready</span>
                        <?php elseif ($connect_status === 'not_connected'): ?>
                            <span class="pill-trial" style="background:#f1f5f9; color:#64748b;">Not Connected</span>
                        <?php else: ?>
                            <span class="pill-trial"><?php echo esc_html(ucwords(str_replace('_', ' ', $connect_status))); ?></span>
                        <?php endif; ?>
                        <?php if ($charges_enabled && !$payouts_enabled): ?>
                            <span title="Payouts pending" aria-label="Payouts pending" style="color:#b45309;">ⓘ</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php $gb_stage = gb_onboarding_stage($cid); ?>
                        <button type="button" class="gb-fleet-detail pill-<?php echo esc_attr($gb_stage['tone']); ?>" data-fleet-detail="<?php echo esc_attr($gb_stage['detail']); ?>" aria-label="<?php echo esc_attr($gb_stage['label'] . '. ' . $gb_stage['detail']); ?>"><?php echo esc_html($gb_stage['label']); ?></button>
                    </td>
                    <td>
                        <?php if (empty($vetting_gaps)): ?>
                            <span class="pill-active">Complete</span>
                        <?php else: ?>
                            <button type="button" class="gb-fleet-detail gb-vetting-count" data-fleet-detail="<?php echo esc_attr('Outstanding: ' . implode(', ', $vetting_gaps)); ?>" aria-label="<?php echo esc_attr('Outstanding: ' . implode(', ', $vetting_gaps)); ?>"><?php echo count($vetting_gaps); ?> outstanding ⓘ</button>
                        <?php endif; ?>
                    </td>
                    <td style="text-align:right;">
                        <div class="gb-fleet-actions" style="display:flex; justify-content:flex-end; gap:8px;">
                            <a class="gb-row-btn" href="?tab=cleaners&action=edit&id=<?php echo $cid; ?>">Edit Profile</a>
                            <a href="<?php echo esc_url(wp_nonce_url(add_query_arg(['action' => 'delete_entity', 'id' => $cid], home_url('/manager-dashboard')), 'gb_manager_action_delete_entity_' . $cid)); ?>" class="gb-row-btn gb-row-btn-danger" onclick="return confirm('Delete this cleaner profile? It will be moved to trash.');">Delete</a>
                        </div>
                    </td>
                </tr>
                <?php endwhile; wp_reset_postdata(); endif; ?>
            </tbody>
        </table>
        <?php if ($cleaners->max_num_pages > 1): ?>
            <div style="display:flex; gap:6px; flex-wrap:wrap; padding:14px 18px; border-top:1px solid #f1f5f9;">
                <?php for ($gb_p = 1; $gb_p <= (int) $cleaners->max_num_pages; $gb_p++): ?>
                    <a href="<?php echo esc_url(add_query_arg(['tab' => 'cleaners', 'fleet_page' => $gb_p], home_url('/manager-dashboard/'))); ?>"
                       style="padding:6px 11px; border-radius:6px; font-size:13px; font-weight:700; text-decoration:none; <?php echo $gb_p === $gb_fleet_page ? 'background:#2e7d32; color:#fff;' : 'background:#f1f5f9; color:#334155;'; ?>"
                       <?php echo $gb_p === $gb_fleet_page ? 'aria-current="page"' : ''; ?>><?php echo (int) $gb_p; ?></a>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
        </div>
    </div>
<?php } ?>

<script>
(function () {
    var items = document.querySelectorAll('[data-fleet-detail]');
    if (!items.length) return;
    var tip = document.createElement('div');
    tip.className = 'gb-fleet-tooltip'; tip.id = 'gb-fleet-tooltip';
    tip.setAttribute('role', 'tooltip'); tip.hidden = true;
    document.body.appendChild(tip);
    var active;
    function hide() {
        tip.hidden = true;
        if (active) active.removeAttribute('aria-describedby');
        active = null;
    }
    function show(item) {
        hide(); active = item;
        tip.textContent = item.getAttribute('data-fleet-detail');
        tip.hidden = false; item.setAttribute('aria-describedby', tip.id);
        var rect = item.getBoundingClientRect();
        tip.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - tip.offsetWidth - 8)) + 'px';
        tip.style.top = (rect.bottom + tip.offsetHeight + 16 > window.innerHeight ? Math.max(8, rect.top - tip.offsetHeight - 8) : rect.bottom + 8) + 'px';
    }
    items.forEach(function (item) {
        item.addEventListener('mouseenter', function () { show(item); });
        item.addEventListener('mouseleave', hide);
        item.addEventListener('focus', function () { show(item); });
        item.addEventListener('blur', hide);
        item.addEventListener('click', function () { show(item); });
    });
    document.addEventListener('keydown', function (event) { if (event.key === 'Escape') hide(); });
    document.addEventListener('click', function (event) { if (active && !active.contains(event.target)) hide(); });
    window.addEventListener('scroll', hide, true);
    window.addEventListener('resize', hide);
})();
</script>
