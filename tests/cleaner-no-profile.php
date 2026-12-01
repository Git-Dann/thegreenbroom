<?php
function wp_get_current_user() { return (object) ['roles'=>$GLOBALS['roles']]; }
function current_user_can($cap) { return in_array('administrator', $GLOBALS['roles'], true); }
function home_url($path) { return 'https://example.test'.$path; }
function esc_url($url) { return $url; }
function gb_get_post_login_redirect_url($user) { return home_url('/manager-dashboard/'); }
foreach (['administrator'=>'Open Manager', 'gb_manager'=>'Open Manager', 'gb_cleaner'=>'check your setup', 'subscriber'=>'Become a cleaner'] as $role=>$expected) {
    $GLOBALS['roles']=[$role];
    ob_start(); include __DIR__.'/../remote-sync/thegreenbroom/template-parts/cleaner-no-profile.php'; $html=ob_get_clean();
    if (strpos($html,$expected)===false) { throw new Exception('Missing recovery action for '.$role); }
    if ($role==='gb_cleaner' && strpos($html,'Become a cleaner')!==false) { throw new Exception('Existing cleaner sent to register again'); }
}
echo "Missing-profile role recovery checks passed.\n";
