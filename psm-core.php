<?php

/**
 * Plugin Name: PSM Core
 * Plugin URI: https://www.psm.org.ph
 * Description: Core functionality, optimizations, dark admin theme, custom login, and quick-actions dashboard for WordPress.
 * Version: 2026.12.33
 * Requires at least: 6.0
 * Requires PHP: 8.1
 * Author: Kenneth Guinto (faospark)
 * Author URI: https://github.com/faospark
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: psm-core
 * GitHub Plugin URI: faospark/psm-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin directory
define('PCORE_DIR', plugin_dir_path(__FILE__));
define('PCORE_URL', plugin_dir_url(__FILE__));
require_once PCORE_DIR . '/inc/pcore-cleanmarkup.php';
require_once PCORE_DIR . '/inc/pcore-enhancements.php';
require_once PCORE_DIR . '/inc/pcore-javascript.php';
require_once PCORE_DIR . '/inc/pcore-menuedits.php';
require_once PCORE_DIR . '/inc/pcore-relativeurls.php';
require_once PCORE_DIR . '/inc/pcore-removestrings.php';
require_once PCORE_DIR . '/inc/pcore-shortcodes.php';
require_once PCORE_DIR . '/inc/pcore-plugin-helpers.php';
require_once PCORE_DIR . '/inc/pcore-instant-filter.php';
require_once PCORE_DIR . '/inc/pcore-widget-conditions.php';
require_once PCORE_DIR . '/inc/pcore-disable-comments.php';
// Dark admin theme, login page, and Quick Actions dashboard (merged from psm-dark)
require_once PCORE_DIR . '/inc/pcore-inlinecsshead.php';
require_once PCORE_DIR . '/inc/pcore-setup-logic.php';
require_once PCORE_DIR . '/inc/pcore-custom-login.php';
require_once PCORE_DIR . '/inc/pcore-dashboard.php';
require_once PCORE_DIR . '/inc/pcore-notifications.php';
require_once PCORE_DIR . '/inc/pcore-opcache.php';
require_once PCORE_DIR . '/inc/components-dash/pcore-icons-showcase.php';
require_once PCORE_DIR . '/inc/pcore-search-admin.php';
require_once PCORE_DIR . '/inc/pcore-pwa.php';
require_once PCORE_DIR . '/inc/pcore-reindex-ids.php';
require_once PCORE_DIR . '/inc/pcore-media-restore.php';
require_once PCORE_DIR . '/inc/pcore-about.php';