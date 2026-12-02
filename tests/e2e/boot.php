<?php
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);
ini_set('display_errors', '0'); ini_set('log_errors', '1'); ini_set('error_log', (getenv('GB_E2E_DIR') ?: sys_get_temp_dir() . '/gb-e2e') . '/php-errors.log');
require __DIR__ . '/fakewp.php';
require __DIR__ . '/stubs.php';
require __DIR__ . '/../../remote-sync/greenbroom-core/greenbroom-core.php';
do_action('plugins_loaded');
require $GLOBALS['THEME'] . '/functions.php';
do_action('after_setup_theme');
do_action('init');
do_action('wp_loaded');
