<?php
/**
 * Plugin Name: OrbiCode Social Publisher
 * Plugin URI: https://github.com/wwwbiidsite-source/orbicode-social-publisher
 * Description: Публікація блогу та послуг у Facebook, Instagram і LinkedIn без ШІ.
 * Version: 0.3.0
 * Requires at least: 6.2
 * Requires PHP: 8.1
 * Author: OrbiCode
 * Author URI: https://orbicode.org/
 * License: GPL-3.0-or-later
 * Update URI: https://github.com/wwwbiidsite-source/orbicode-social-publisher
 */
if (!defined('ABSPATH')) exit;
define('OCSP_VERSION', '0.3.0');
define('OCSP_FILE', __FILE__);
require __DIR__ . '/includes/core.php';
require __DIR__ . '/includes/cover.php';
require __DIR__ . '/includes/linkedin.php';
require __DIR__ . '/includes/api.php';
require __DIR__ . '/includes/meta-connect.php';
require __DIR__ . '/includes/admin.php';
register_activation_hook(__FILE__, 'ocsp_install');
register_deactivation_hook(__FILE__, 'ocsp_deactivate');
add_filter('cron_schedules', 'ocsp_schedules');
add_action('init','ocsp_migrate', 8);
add_action('init','ocsp_boot_schedule');
add_action('ocsp_dispatch_tick','ocsp_dispatch');
add_action('ocsp_dispatch_now','ocsp_dispatch');
add_action('admin_menu', 'ocsp_menu');
add_action('admin_post_ocsp_action', 'ocsp_admin_action');
add_action('admin_post_ocsp_li_callback','ocsp_li_callback');
add_action('admin_post_ocsp_meta_callback', 'ocsp_meta_callback');
add_filter('update_plugins_github.com', 'ocsp_update', 10, 3);

