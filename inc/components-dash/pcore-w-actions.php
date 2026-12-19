<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Created by PhpStorm.
 * User: faoro
 * Date: 4/15/2018
 * Time: 10:17 AM
 *
 * @param string $class
 */



function DCore_tile_class($class = '')
{
	$coreactionclasss = ' square bw rev lozad animated fadeIn dflex flex-column flex-align-center align-items-center justify-content-center';
	echo esc_html($class) . esc_html($coreactionclasss);
}
?>

<div id="PcoreTiles" class="gmain  ">
	<div class="dflex">
		<div class="col-lg-11 col-g-fix d-lg-none"><label for="PcoreFilter"></label><input type="text" id="PcoreFilter" onkeyup="PcoreFilter()" placeholder="Search for Tiles ..." style="padding: .8rem; margin-bottom: 1rem " class="col-12"></div>
		<div class="col-1 "></div>
	</div>
	<h3 style="margin-top: 0"><?php _e('Actions'); ?> </h3>
	<div class="dflex">
		<div class="grid gtile" style="width: 100%;">
			<?php
			$links = [
				['href' => get_edit_post_link(get_option('page_on_front')), 'icon' => 'fa-desktop', 'label' => __('Front Page')],
				['href' => 'javascript:void(0);', 'icon' => 'fa-plus', 'label' => __('New Content'), 'id' => 'myBtn'],
				['href' => admin_url('edit.php?post_type=page'), 'icon' => 'fa-copy', 'label' => __('Pages')],
				['href' => admin_url('edit.php'), 'icon' => 'fa-thumbtack', 'label' => __('Posts')],
				['href' => admin_url('upload.php'), 'icon' => 'fa-images', 'label' => __('Media')],
				['href' => admin_url('customize.php'), 'icon' => 'fa-paint-brush', 'label' => __('Customize')],
				['href' => admin_url('nav-menus.php'), 'icon' => 'fa-sort-amount-down', 'label' => __('Menus')],
				['href' => admin_url('widgets.php'), 'icon' => 'fa-th-list', 'label' => __('Widgets')],
				['href' => admin_url('plugins.php'), 'icon' => 'fa-plug', 'label' => __('Plugins')],
				['href' => admin_url('themes.php'), 'icon' => 'fa-clone', 'label' => __('Themes')],
				['href' => admin_url('users.php'), 'icon' => 'fa-users', 'label' => __('Users')],
				['href' => admin_url('site-health.php'), 'icon' => 'fa-briefcase-medical', 'label' => __('Site Health')],
				['href' => home_url('/'), 'icon' => 'fa-tablet-alt', 'label' => __('View Site')],
				['href' => admin_url('update-core.php'), 'icon' => 'fa-sync', 'label' => __('Updates')],
				['href' => admin_url('options-general.php'), 'icon' => 'fa-sliders-h', 'label' => __('Settings')],
				['href' => admin_url('tools.php'), 'icon' => 'fa-wrench', 'label' => __('Tools')],
			];

			foreach ($links as $link) {
				$id = isset($link['id']) ? 'id="' . $link['id'] . '"' : '';
				printf('<a %s href="%s" class="square bw rev"><span class="icon-sym"><i class="fa %s"></i><small class="font-sm pull-up">%s</small></span></a>', $id, $link['href'], $link['icon'], $link['label']);
			}
			?>

		</div>
		<!-- The Modal -->
		<div id="myModal" class="modal">
			<!-- Modal content -->
			<div class="modal-content col-12 col-lg-8">
				<div class="modal-header">
					<span class="close">&times;</span>
					<h2>New Content</h2>
				</div>
				<div class="modal-body">
					<div class="grid gtile">
						<?php
						$links = [
							['href' => admin_url('post-new.php?post_type=page'), 'icon' => 'fa-copy', 'label' => __('Add Pages')],
							['href' => admin_url('post-new.php'), 'icon' => 'fa-thumbtack', 'label' => __('Add Post')],
							['href' => admin_url('media-new.php'), 'icon' => 'fa-images', 'label' => __('Add Media')],
						];

						foreach ($links as $link) {
							printf('<a href="%s" class="square bw"><span class="icon-sym"><i class="fa %s"></i><small class="font-sm pull-up">%s</small></span></a>', $link['href'], $link['icon'], $link['label']);
						}
						?>
					</div>
				</div>
				<div class="modal-footer">
					<h3> </h3>
				</div>
			</div>

		</div>
	</div>



	<h3><?php _e('More Actions'); ?></h3>
	<div class="dflex">
		<div class="grid gtile " style="width: 100%;">
			<?php if (function_exists('wp_user_activity_meta_caps')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-tasks"></i><small class="font-sm pull-up">' . __('Activity') . '</small></span></a>', admin_url('edit.php?post_type=activity')); ?>
			<?php endif; ?>
			<?php if (defined('SIMPLE_LINKS_VERSION')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-link"></i><small class="font-sm pull-up">' . __('Links') . '</small></span></a>', admin_url('edit.php?post_type=simple_link')); ?>
			<?php endif; ?>
			<?php if (defined('TRIBE_EVENTS_FILE')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-calendar-alt"></i><small class="font-sm pull-up">' . __('Events') . '</small></span></a>', admin_url('edit.php?post_type=tribe_events')); ?>
			<?php endif; ?>
			<?php if (class_exists('OPcache_dashboard')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-circle-notch"></i><small class="font-sm pull-up">' . __('Opcache') . '</small></span></a>', admin_url('admin.php?page=opcache')); ?>
			<?php endif; ?>
			<?php if (defined('W3TC')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-stopwatch"></i><small class="font-sm pull-up">' . __('Performance') . '</small></span></a>', admin_url('admin.php?page=w3tc_dashboard')); ?>
			<?php endif; ?>
			<?php if (defined('CE_CACHE_DIR')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-meteor"></i><small class="font-sm pull-up">' . __('Cache Enabler') . '</small></span></a>', admin_url('options-general.php?page=cache-enabler')); ?>
			<?php endif; ?>
			<?php if (defined('AUTOPTIMIZE_PLUGIN_DIR')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-dot-circle"></i><small class="font-sm pull-up">' . __('Autoptimize') . '</small></span></a>', admin_url('options-general.php?page=autoptimize')); ?>
			<?php endif; ?>
			<?php if (function_exists('serverinfo_textdomain')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-server"></i><small class="font-sm pull-up">' . __('Server') . '</small></span></a>', admin_url('index.php?page=wp-serverinfo%2Fwp-serverinfo.php')); ?>
			<?php endif; ?>
			<?php if (class_exists('PluginOrganizer')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-puzzle-piece"></i><small class="font-sm pull-up">' . __('Plugin Organizer') . '</small></span></a>', admin_url('admin.php?page=Plugin_Organizer')); ?>
			<?php endif; ?>
			<?php if (defined('WPSEO_FILE')) : ?>
				<?php printf('<a href="%s" class="square bw rev" style="color: #a4286a !important;"><span class="icon-sym"><i class="fa fa-yoast"></i><small class="font-sm pull-up">' . __('Yoast') . '</small></span></a>', admin_url('admin.php?page=wpseo_dashboard')); ?>
			<?php endif; ?>
			<?php if (class_exists('GAINWP_Manager')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-chart-area"></i><small class="font-sm pull-up">' . __('GAinWP') . '</small></span></a>', admin_url('admin.php?page=gainwp_settings')); ?>
			<?php endif; ?>
			<?php if (defined('WP_SWEEP_VERSION')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-broom"></i><small class="font-sm pull-up">' . __('Sweep') . '</small></span></a>', admin_url('tools.php?page=wp-sweep%2Fadmin.php')); ?>
			<?php endif; ?>
			<?php if (function_exists('acm_check_old_plugins')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-cogs"></i><small class="font-sm pull-up">' . __('Cron Manager') . '</small></span></a>', admin_url('tools.php?page=advanced-cron-manager')); ?>
			<?php endif; ?>
			<?php if (defined('WORDFENCE_VERSION') && current_user_can('manage_network_options')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-shield-alt"></i><small class="font-sm pull-up">' . __('Wordfence') . '</small></span></a>', network_admin_url('admin.php?page=Wordfence')); ?>
			<?php endif; ?>
			<?php if (defined('SUPERPWA_VERSION')) : ?>
				<?php printf('<a href="%s" class="square bw rev"><span class="icon-sym"><i class="fa fa-mobile-alt"></i><small class="font-sm pull-up">' . __('PWA') . '</small></span></a>', admin_url('admin.php?page=superpwa')); ?>
			<?php endif; ?>
			<?php if (defined('BP_REQUIRED_PHP_VERSION') && current_user_can('manage_network_options')) : ?>
				<?php printf('<a href="%s" class="square bw rev" style="color:#389ef5 !important;"><span class="icon-sym"><i class="fa fa-user-friends"></i><small class="font-sm pull-up">' . __('Buddypress') . '</small></span></a>', network_admin_url('settings.php?page=bp-components')); ?>
			<?php endif; ?>
			<?php if (class_exists('bbPress') && current_user_can('manage_network_options')) : ?>
				<?php printf('<a href="%s" class="square bw rev" style="color:#389ef5 !important;"><span class="icon-sym"><i class="fa fa-comments"></i><small class="font-sm pull-up">' . __('bbPress') . '</small></span></a>', admin_url('options-general.php?page=bbpress')); ?>
			<?php endif; ?>
			<?php if (class_exists('Jetpack')) : ?>
				<?php printf('<a href="%s" class="square bw rev" style="color:#4abf27 !important;"><span class="icon-sym"><i class="fa fa-fighter-jet"></i><small class="font-sm pull-up">' . __('Jetpack') . '</small></span></a>', admin_url('admin.php?page=jetpack#/dashboard')); ?>
			<?php endif; ?>
			<?php if (class_exists('Fragen\\Singleton') && current_user_can('manage_network_options')) : ?>
				<?php printf('<a href="%s" class="square bw rev" style="color:#389ef5 !important;"><span class="icon-sym"><i class="fa fa-github-alt"></i><small class="font-sm pull-up">' . __('Github Updater') . '</small></span></a>', network_admin_url('settings.php?page=github-updater')); ?>
			<?php endif; ?>
		</div>
	</div>
	<h3><?php _e('Develop and Learn'); ?></h3>
	<div class="grid gtile ">
	<?php
$links = [
    ['href' => 'https://developer.wordpress.org/reference/', 'icon' => 'fa-code', 'label' => __('Code'), 'color' => '#f28021'],
    ['href' => 'https://wordpress.org/', 'icon' => 'fa-wordpress', 'label' => __('WordPress'), 'color' => '#21759b'],
    ['href' => 'https://www.w3schools.com/html/default.asp', 'icon' => 'fa-html5', 'label' => __('HTML5'), 'color' => '#f1652a'],
    ['href' => 'https://www.w3schools.com/css/default.asp', 'icon' => 'fa-css3', 'label' => __('CSS3'), 'color' => '#34a9dc'],
    ['href' => 'https://www.w3schools.com/html/default.asp', 'icon' => 'fa-js', 'label' => __('JavaScript'), 'color' => '#f0dc4f'],
    ['href' => 'https://www.w3schools.com/php/default.asp', 'icon' => 'fa-php', 'label' => __('PHP'), 'color' => '#777bb3'],
];

foreach ($links as $link) {
    printf(
        '<a href="%s" class="square bw rev" style="color:%s !important;"><span class="icon-sym"><i class="fa %s"></i><small class="font-sm pull-up">%s</small></span></a>',
        esc_url($link['href']),
        esc_attr($link['color']),
        esc_attr($link['icon']),
        esc_html($link['label'])
    );
}
?>

	</div>

</div>

<div id="dash-side" class="gside ">
	<div class="dflex d-lg-flex d-none" style="margin-top: 2.5rem">
		<div class="col-2 col-g-fix dflex align-items-center justify-content-center n-dark"><span class="icon-sym"><i class="fa fa-filter"></i></span></div>
		<div class="col-10 col-g-fix"><label for="PcoreFilter3"></label><input type="text" id="PcoreFilter3" onkeyup="PcoreFilter3()" placeholder="Search for Tiles ..." style="padding: .8rem; margin: 0 " class="col-12"></div>
	</div>

	<h3><?php _e('Server'); ?></h3>
	<table class="widefat Pcore-table lozad fadeIn animated">
		<thead class="Pcore-dark">
			<tr class="Pcore-dark">
				<th><?php _e('Name', 'tardigrade'); ?></th>
				<th><?php _e('Value', 'tardigrade'); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td><?php _e('OS', 'tardigrade'); ?></td>
				<td><?php echo esc_html(PHP_OS); ?></td>
			</tr>
			<tr class="alternate" style="background-color: rgb(14, 19, 20);">
				<td><?php _e('Server', 'tardigrade'); ?></td>
				<td><?php echo esc_html($_SERVER['SERVER_SOFTWARE'] ?? ''); ?></td>
			</tr>
			<tr>
				<td>PHP</td>
				<td>v<?php echo esc_html(PHP_VERSION); ?></td>
			</tr>
			<tr class="alternate" style="background-color: rgb(14, 19, 20);">
				<td>MYSQL</td>
				<td>v<?php
					if (!function_exists('dash_mysql_version')) {
						function dash_mysql_version() {
							global $wpdb;
							return $wpdb->get_var('SELECT VERSION() AS version');
						}
					}
					echo esc_html(dash_mysql_version());
				?></td>
			</tr>
		</tbody>
	</table>

	<h3><?php _e('Third Party'); ?></h3>
	<div class="grid gtile ">
		<?php printf('<a href="%s" class="square bw rev" style="color:#f28021 !important;"><span class="icon-sym"><i class="fa fa-cloud"></i><small class="font-sm pull-up">' . __('Cloudflare') . '</small></span></a>', esc_url('https://www.cloudflare.com')); ?>
		<?php printf('<a href="%s" class="square bw rev" style="color:#4285f4 !important;"><span class="icon-sym"><i class="fa fa-google"></i><small class="font-sm pull-up">' . __('G-Suite') . '</small></span></a>', esc_url('https://gsuite.google.com')); ?>
		<div style="visibility: hidden"></div>
	</div>

</div>
<?php

?>