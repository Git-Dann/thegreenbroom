<?php
/** Shared catalogue: publishing/hiding in Manager OS updates both entry points. */
$gb_discovery_services = get_posts(['post_type'=>'gb_service', 'post_status'=>'publish', 'posts_per_page'=>-1, 'orderby'=>'title', 'order'=>'ASC']);
if (!$gb_discovery_services) { return; }
$gb_recruiting = !empty($args['recruiting']);
?>
<section class="gb-service-discovery" aria-label="Cleaning services">
    <style>
        .gb-service-discovery { padding:32px 20px; background:#f0fdf4; border-bottom:1px solid #dcfce7; text-align:center; }
        .gb-service-discovery h2 { margin:0 0 8px; font-size:24px; color:#14532d; }
        .gb-service-discovery p { margin:0 auto 18px; max-width:720px; color:#475569; line-height:1.6; }
        .gb-service-discovery ul { display:flex; flex-wrap:wrap; justify-content:center; gap:10px; padding:0; margin:0 auto; max-width:1120px; list-style:none; }
        .gb-service-discovery a, .gb-service-discovery span { display:block; padding:10px 16px; background:#fff; border:1px solid #bbf7d0; border-radius:8px; color:#166534; font-size:14px; font-weight:600; text-decoration:none; }
        .gb-service-discovery a:hover { border-color:#166534; }
        .gb-service-discovery a:focus-visible { outline:2px solid #166534; outline-offset:3px; }
    </style>
    <h2><?php echo $gb_recruiting ? 'Specialist cleaners are welcome' : 'Find the cleaning service you need'; ?></h2>
    <p><?php echo $gb_recruiting ? 'Offer carpet cleaning or another specialist service? Choose the services you provide when you set up your profile.' : 'Explore services and check which professionals offer them in your area. Availability depends on local listings.'; ?></p>
    <ul>
        <?php foreach ($gb_discovery_services as $gb_service): ?>
            <li><?php if ($gb_recruiting): ?><span><?php echo esc_html($gb_service->post_title); ?></span><?php else: ?><a href="<?php echo esc_url(add_query_arg('service', $gb_service->post_name, home_url('/cleaner-listings/'))); ?>"><?php echo esc_html($gb_service->post_title); ?></a><?php endif; ?></li>
        <?php endforeach; ?>
    </ul>
</section>
