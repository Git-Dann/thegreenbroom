<?php
/** Missing own profile: never create a listing or borrow another user's profile. */
$user = wp_get_current_user();
$is_manager = current_user_can('manage_options') || in_array('gb_manager', (array) $user->roles, true);
$is_cleaner = in_array('gb_cleaner', (array) $user->roles, true);
?>
<main class="gb-container" style="padding:60px 20px; min-height:45vh;">
    <section style="max-width:640px; margin:auto; padding:28px; background:#fff; border:1px solid #e2e8f0; border-radius:12px;">
        <h1 style="font-size:26px; margin-top:0;"><?php echo $is_manager ? 'You are signed in as a manager' : 'No cleaner profile linked'; ?></h1>
        <p style="line-height:1.7; color:#475569;">
            <?php if ($is_manager): ?>
                This page is for a cleaner’s own account. Your manager account does not have a cleaner profile.
                Open Manager to choose a professional and edit their profile.
            <?php elseif ($is_cleaner): ?>
                We could not find a cleaner profile linked to your account. Contact the team so we can check your setup.
                If you registered with another email address, sign in with that account.
            <?php else: ?>
                This account does not have a cleaner profile. To offer cleaning services, start your cleaner registration.
            <?php endif; ?>
        </p>
        <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:24px;">
            <?php if ($is_manager): ?>
                <a class="gb-btn gb-btn-primary" href="<?php echo esc_url(function_exists('gb_get_post_login_redirect_url') ? gb_get_post_login_redirect_url($user) : home_url('/manager-dashboard/')); ?>">Open Manager</a>
            <?php elseif (!$is_cleaner): ?>
                <a class="gb-btn gb-btn-primary" href="<?php echo esc_url(home_url('/join/')); ?>">Become a cleaner</a>
            <?php endif; ?>
            <a class="gb-btn gb-btn-secondary" href="<?php echo esc_url(home_url('/contact-support/')); ?>">Contact support</a>
        </div>
    </section>
</main>
