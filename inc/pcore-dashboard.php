<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created by PhpStorm.
 * User: faoro
 * Date: 4/14/2018
 * Time: 10:29 PM
 */

/**
 * @link https://gist.github.com/wpscholar/4744033
 * This plugin offers a starting point for replacing the WordPress dashboard.  If you are familiar with object oriented
 * programming, just subclass and overwrite the set_title() and page_content() methods. Otherwise, just alter the
 * set_title() and page_content() functions as needed.
 *
 * Customize which users are redirected to the custom dashboard by changing the capability property.
 *
 * If you don't want this plugin to be deactivated, just drop this file in the mu-plugins folder in the wp-content
 * directory.  If you don't have an mu-plugins folder, just create one.
 */



function Pcore_admin_menu()
{
	add_menu_page(
		__('Quick Actions', 'psm-core'),
		__('Quick Actions', 'psm-core'),
		'manage_options',
		'pcore-dashboard',
		'pcore_admin_page_contents',
		'dashicons-schedule',
		1
	);

	add_submenu_page(
		'pcore-dashboard',
		__('Active Plugins Report', 'psm-core'),
		__('Plugin Report', 'psm-core'),
		'manage_options',
		'pcore-plugin-report',
		'pcore_plugin_report_page_contents'
	);
}

function pcore_plugin_report_page_contents()
{
	require_once __DIR__ . '/components-dash/pcore-plugin-report.php';
}


add_action('admin_menu', 'Pcore_admin_menu');

/**
 * Land on Quick Actions (pcore-dashboard) on login for users who can access it,
 * while keeping the original WordPress Dashboard (/wp-admin/index.php) intact.
 */
add_filter('login_redirect', 'pcore_login_redirect_to_dashboard', 10, 3);
function pcore_login_redirect_to_dashboard($redirect_to, $requested_redirect_to, $user)
{
	if ($user instanceof WP_User && user_can($user, 'manage_options')) {
		return admin_url('admin.php?page=pcore-dashboard');
	}

	return $redirect_to;
}

function pcore_admin_page_contents() {

?>

<div class="Pcore-title"> <?php bloginfo( 'name' ); ?> Dashboard</div>
		<div class="wrap">
			<h2 class="screen-reader-text">Quick Actions</h2>
			<div class="container-fluid col-g-fix">
				<div class="welcome-panel-column-container grid glay ggap">
					<?php require_once 'components-dash/pcore-w-actions.php' ?>
				</div>
			</div>
		</div>
<?php

}
//add_action( 'admin_enqueue_scripts', 'load_my_plugin_scripts' );