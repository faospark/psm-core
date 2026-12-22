<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Live KPI metrics
$pcore_post_counts   = wp_count_posts( 'post' );
$pcore_page_counts   = wp_count_posts( 'page' );
$pcore_media_counts  = wp_count_posts( 'attachment' );
$pcore_published     = isset( $pcore_post_counts->publish ) ? (int) $pcore_post_counts->publish : 0;
$pcore_pages_count   = isset( $pcore_page_counts->publish ) ? (int) $pcore_page_counts->publish : 0;
$pcore_media_count   = isset( $pcore_media_counts->inherit ) ? (int) $pcore_media_counts->inherit : 0;
$pcore_active_plugs  = count( (array) get_option( 'active_plugins', [] ) );
$pcore_update_data   = wp_get_update_data();
$pcore_updates_total = isset( $pcore_update_data['counts']['total'] ) ? (int) $pcore_update_data['counts']['total'] : 0;
$pcore_wp_debug_on   = defined( 'WP_DEBUG' ) && WP_DEBUG;

// Recent edits (last 5 modified posts or pages)
$pcore_recent_edits = get_posts( [
	'post_type'      => [ 'post', 'page' ],
	'post_status'    => [ 'publish', 'draft', 'pending', 'future' ],
	'posts_per_page' => 5,
	'orderby'        => 'modified',
	'order'          => 'DESC',
	'no_found_rows'  => true,
] );

// Server metrics
global $wpdb, $wp_version;
$pcore_mysql_ver  = $wpdb ? $wpdb->get_var( 'SELECT VERSION()' ) : '';
$pcore_mem_used   = size_format( memory_get_usage( true ) );
$pcore_mem_limit  = ini_get( 'memory_limit' );
$pcore_max_upload = size_format( wp_max_upload_size() );
$pcore_opcache    = __( 'Disabled', 'psm-core' );
if ( function_exists( 'opcache_get_status' ) ) {
	$oc_status = @opcache_get_status( false );
	if ( is_array( $oc_status ) && ! empty( $oc_status['opcache_enabled'] ) ) {
		$hit_rate      = isset( $oc_status['opcache_statistics']['opcache_hit_rate'] )
			? round( (float) $oc_status['opcache_statistics']['opcache_hit_rate'], 1 ) . '% hit'
			: __( 'Enabled', 'psm-core' );
		$pcore_opcache = $hit_rate;
	}
}

// Primary Actions
$front_page_id   = (int) get_option( 'page_on_front' );
$front_page_link = $front_page_id ? get_edit_post_link( $front_page_id, 'raw' ) : '';

$primary_links = [];
if ( $front_page_link ) {
	$primary_links[] = [ 'href' => $front_page_link, 'icon' => 'fa-desktop', 'label' => __( 'Front Page', 'psm-core' ), 'color' => '#38bdf8' ];
}
$primary_links = array_merge( $primary_links, [
	[ 'href' => '#', 'icon' => 'fa-plus', 'label' => __( 'New Content', 'psm-core' ), 'id' => 'pcoreNewContentBtn', 'is_button' => true, 'color' => '#34d399' ],
	[ 'href' => admin_url( 'edit.php?post_type=page' ), 'icon' => 'fa-copy', 'label' => __( 'Pages', 'psm-core' ), 'color' => '#60a5fa' ],
	[ 'href' => admin_url( 'edit.php' ), 'icon' => 'fa-thumbtack', 'label' => __( 'Posts', 'psm-core' ), 'color' => '#818cf8' ],
	[ 'href' => admin_url( 'upload.php' ), 'icon' => 'fa-images', 'label' => __( 'Media', 'psm-core' ), 'color' => '#a78bfa' ],
	[ 'href' => admin_url( 'customize.php' ), 'icon' => 'fa-paint-brush', 'label' => __( 'Customize', 'psm-core' ), 'color' => '#f472b6' ],
	[ 'href' => admin_url( 'nav-menus.php' ), 'icon' => 'fa-sort-amount-down', 'label' => __( 'Menus', 'psm-core' ), 'color' => '#e879f9' ],
	[ 'href' => admin_url( 'widgets.php' ), 'icon' => 'fa-th-list', 'label' => __( 'Widgets', 'psm-core' ), 'color' => '#c084fc' ],
	[ 'href' => admin_url( 'plugins.php' ), 'icon' => 'fa-plug', 'label' => __( 'Plugins', 'psm-core' ), 'color' => '#fbbf24' ],
	[ 'href' => admin_url( 'admin.php?page=pcore-plugin-report' ), 'icon' => 'fa-robot', 'label' => __( 'Plugin Report', 'psm-core' ), 'color' => '#38bdf8' ],
	[ 'href' => admin_url( 'admin.php?page=pcore-relative-url-scanner' ), 'icon' => 'fa-link', 'label' => __( 'Relative URLs', 'psm-core' ), 'color' => '#2dd4bf' ],
	[ 'href' => admin_url( 'admin.php?page=psm-search' ), 'icon' => 'fa-search', 'label' => __( 'Search Index', 'psm-core' ), 'color' => '#38bdf8' ],
	[ 'href' => admin_url( 'admin.php?page=psm-opcache' ), 'icon' => 'fa-circle-notch', 'label' => __( 'OPcache', 'psm-core' ), 'color' => '#4ade80' ],
	[ 'href' => admin_url( 'admin.php?page=pcore-icons' ), 'icon' => 'fa-icons', 'label' => __( 'SVG Icons', 'psm-core' ), 'color' => '#f472b6' ],
	[ 'href' => admin_url( 'admin.php?page=psm-pwa' ), 'icon' => 'fa-mobile-alt', 'label' => __( 'PWA', 'psm-core' ), 'color' => '#2dd4bf' ],
	[ 'href' => admin_url( 'admin.php?page=pcore-reindex-ids' ), 'icon' => 'fa-sort-numeric-down', 'label' => __( 'Reindex IDs', 'psm-core' ), 'color' => '#fbbf24' ],
	[ 'href' => admin_url( 'upload.php?page=pcore-media-restore' ), 'icon' => 'fa-images', 'label' => __( 'Restore Media', 'psm-core' ), 'color' => '#38bdf8' ],
	[ 'href' => admin_url( 'admin.php?page=pcore-about' ), 'icon' => 'fa-info-circle', 'label' => __( 'About', 'psm-core' ), 'color' => '#94a3b8' ],
	[ 'href' => admin_url( 'themes.php' ), 'icon' => 'fa-clone', 'label' => __( 'Themes', 'psm-core' ), 'color' => '#fb7185' ],
	[ 'href' => admin_url( 'users.php' ), 'icon' => 'fa-users', 'label' => __( 'Users', 'psm-core' ), 'color' => '#2dd4bf' ],
	[ 'href' => admin_url( 'site-health.php' ), 'icon' => 'fa-briefcase-medical', 'label' => __( 'Site Health', 'psm-core' ), 'color' => '#4ade80' ],
	[ 'href' => home_url( '/' ), 'icon' => 'fa-tablet-alt', 'label' => __( 'View Site', 'psm-core' ), 'color' => '#38bdf8' ],
	[ 'href' => admin_url( 'update-core.php' ), 'icon' => 'fa-sync', 'label' => __( 'Updates', 'psm-core' ), 'badge' => $pcore_updates_total, 'color' => '#fb923c' ],
	[ 'href' => admin_url( 'options-general.php' ), 'icon' => 'fa-sliders-h', 'label' => __( 'Settings', 'psm-core' ), 'color' => '#94a3b8' ],
	[ 'href' => admin_url( 'options-permalink.php' ), 'icon' => 'fa-directions', 'label' => __( 'Permalinks', 'psm-core' ), 'color' => '#a78bfa' ],
	[ 'href' => admin_url( 'tools.php' ), 'icon' => 'fa-wrench', 'label' => __( 'Tools', 'psm-core' ), 'color' => '#94a3b8' ],
] );

// Conditional plugin actions
$more_links = [];
if ( function_exists( 'wp_user_activity_meta_caps' ) ) {
	$more_links[] = [ 'href' => admin_url( 'edit.php?post_type=activity' ), 'icon' => 'fa-tasks', 'label' => __( 'Activity', 'psm-core' ), 'color' => '#60a5fa' ];
}
if ( defined( 'SIMPLE_LINKS_VERSION' ) ) {
	$more_links[] = [ 'href' => admin_url( 'edit.php?post_type=simple_link' ), 'icon' => 'fa-link', 'label' => __( 'Links', 'psm-core' ), 'color' => '#38bdf8' ];
}
if ( defined( 'TRIBE_EVENTS_FILE' ) ) {
	$more_links[] = [ 'href' => admin_url( 'edit.php?post_type=tribe_events' ), 'icon' => 'fa-calendar-alt', 'label' => __( 'Events', 'psm-core' ), 'color' => '#f472b6' ];
}
if ( class_exists( 'OPcache_dashboard' ) ) {
	$more_links[] = [ 'href' => admin_url( 'admin.php?page=opcache' ), 'icon' => 'fa-circle-notch', 'label' => __( 'OPcache', 'psm-core' ), 'color' => '#4ade80' ];
}
if ( defined( 'W3TC' ) ) {
	$more_links[] = [ 'href' => admin_url( 'admin.php?page=w3tc_dashboard' ), 'icon' => 'fa-stopwatch', 'label' => __( 'Performance', 'psm-core' ), 'color' => '#fbbf24' ];
}
if ( defined( 'CE_CACHE_DIR' ) ) {
	$more_links[] = [ 'href' => admin_url( 'options-general.php?page=cache-enabler' ), 'icon' => 'fa-meteor', 'label' => __( 'Cache Enabler', 'psm-core' ), 'color' => '#fb923c' ];
}
if ( defined( 'AUTOPTIMIZE_PLUGIN_DIR' ) ) {
	$more_links[] = [ 'href' => admin_url( 'options-general.php?page=autoptimize' ), 'icon' => 'fa-dot-circle', 'label' => __( 'Autoptimize', 'psm-core' ), 'color' => '#22c55e' ];
}
if ( function_exists( 'serverinfo_textdomain' ) ) {
	$more_links[] = [ 'href' => admin_url( 'index.php?page=wp-serverinfo%2Fwp-serverinfo.php' ), 'icon' => 'fa-server', 'label' => __( 'Server', 'psm-core' ), 'color' => '#94a3b8' ];
}
if ( class_exists( 'PluginOrganizer' ) ) {
	$more_links[] = [ 'href' => admin_url( 'admin.php?page=Plugin_Organizer' ), 'icon' => 'fa-puzzle-piece', 'label' => __( 'Plugin Organizer', 'psm-core' ), 'color' => '#c084fc' ];
}
if ( defined( 'WPSEO_FILE' ) ) {
	$more_links[] = [ 'href' => admin_url( 'admin.php?page=wpseo_dashboard' ), 'icon' => 'fa-yoast', 'label' => __( 'Yoast', 'psm-core' ), 'color' => '#a4286a' ];
}
if ( class_exists( 'GAINWP_Manager' ) ) {
	$more_links[] = [ 'href' => admin_url( 'admin.php?page=gainwp_settings' ), 'icon' => 'fa-chart-area', 'label' => __( 'GAinWP', 'psm-core' ), 'color' => '#fbbf24' ];
}
if ( defined( 'WP_SWEEP_VERSION' ) ) {
	$more_links[] = [ 'href' => admin_url( 'tools.php?page=wp-sweep' ), 'icon' => 'fa-broom', 'label' => __( 'Sweep', 'psm-core' ), 'color' => '#fbbf24' ];
}
if ( function_exists( 'acm_check_old_plugins' ) ) {
	$more_links[] = [ 'href' => admin_url( 'tools.php?page=advanced-cron-manager' ), 'icon' => 'fa-cogs', 'label' => __( 'Cron Manager', 'psm-core' ), 'color' => '#94a3b8' ];
}
if ( defined( 'WORDFENCE_VERSION' ) ) {
	$wf_url       = is_multisite() && current_user_can( 'manage_network_options' ) ? network_admin_url( 'admin.php?page=Wordfence' ) : admin_url( 'admin.php?page=Wordfence' );
	$more_links[] = [ 'href' => $wf_url, 'icon' => 'fa-shield-alt', 'label' => __( 'Wordfence', 'psm-core' ), 'color' => '#38bdf8' ];
}
if ( defined( 'SUPERPWA_VERSION' ) ) {
	$more_links[] = [ 'href' => admin_url( 'admin.php?page=superpwa' ), 'icon' => 'fa-mobile-alt', 'label' => __( 'PWA', 'psm-core' ) ];
}
if ( defined( 'BP_REQUIRED_PHP_VERSION' ) && current_user_can( 'manage_network_options' ) ) {
	$more_links[] = [ 'href' => network_admin_url( 'settings.php?page=bp-components' ), 'icon' => 'fa-user-friends', 'label' => __( 'BuddyPress', 'psm-core' ), 'color' => '#389ef5' ];
}
if ( class_exists( 'bbPress' ) ) {
	$more_links[] = [ 'href' => admin_url( 'edit.php?post_type=forum' ), 'icon' => 'fa-comments', 'label' => __( 'Forums', 'psm-core' ), 'color' => '#389ef5' ];
}
if ( class_exists( 'ACF' ) || function_exists( 'acf' ) ) {
	$more_links[] = [ 'href' => admin_url( 'edit.php?post_type=acf-field-group' ), 'icon' => 'fa-th-large', 'label' => __( 'SCF', 'psm-core' ), 'color' => '#34d399' ];
}
if ( class_exists( 'Jetpack' ) ) {
	$more_links[] = [ 'href' => admin_url( 'admin.php?page=jetpack#/dashboard' ), 'icon' => 'fa-fighter-jet', 'label' => __( 'Jetpack', 'psm-core' ), 'color' => '#4abf27' ];
}
if ( class_exists( 'Fragen\\Singleton' ) && current_user_can( 'manage_network_options' ) ) {
	$more_links[] = [ 'href' => network_admin_url( 'settings.php?page=github-updater' ), 'icon' => 'fa-github-alt', 'label' => __( 'Git Updater', 'psm-core' ), 'color' => '#389ef5' ];
}
if ( defined( 'PSM_GHU_VERSION' ) && current_user_can( 'manage_options' ) ) {
	$more_links[] = [ 'href' => admin_url( 'options-general.php?page=psm-github-updater' ), 'icon' => 'fa-github', 'label' => __( 'GitHub Updater', 'psm-core' ), 'color' => '#38bdf8' ];
}
if ( defined( 'CLOUDFLARE_PLUGIN_DIR' ) && current_user_can( 'manage_options' ) ) {
	$more_links[] = [ 'href' => admin_url( 'options-general.php?page=cloudflare' ), 'icon' => 'fa-cloud', 'label' => __( 'Cloudflare', 'psm-core' ), 'color' => '#f28021' ];
}

$dev_links = [
	[ 'href' => 'https://developer.wordpress.org/reference/', 'icon' => 'fa-code', 'label' => __( 'Code', 'psm-core' ), 'color' => '#f28021' ],
	[ 'href' => 'https://wordpress.org/', 'icon' => 'fa-wordpress', 'label' => __( 'WordPress', 'psm-core' ), 'color' => '#21759b' ],
	[ 'href' => 'https://www.w3schools.com/html/default.asp', 'icon' => 'fa-html5', 'label' => __( 'HTML5', 'psm-core' ), 'color' => '#f1652a' ],
	[ 'href' => 'https://www.w3schools.com/css/default.asp', 'icon' => 'fa-css3', 'label' => __( 'CSS3', 'psm-core' ), 'color' => '#34a9dc' ],
	[ 'href' => 'https://www.w3schools.com/js/default.asp', 'icon' => 'fa-js', 'label' => __( 'JavaScript', 'psm-core' ), 'color' => '#f0dc4f' ],
	[ 'href' => 'https://www.w3schools.com/php/default.asp', 'icon' => 'fa-php', 'label' => __( 'PHP', 'psm-core' ), 'color' => '#777bb3' ],
];

$third_party_links = [
	[ 'href' => 'https://www.cloudflare.com', 'icon' => 'fa-cloud', 'label' => __( 'Cloudflare', 'psm-core' ), 'color' => '#f28021' ],
	[ 'href' => 'https://admin.google.com', 'icon' => 'fa-google', 'label' => __( 'Workspace', 'psm-core' ), 'color' => '#4285f4' ],
	[ 'href' => 'https://business.facebook.com/', 'icon' => 'fa-facebook', 'label' => __( 'Meta Business', 'psm-core' ), 'color' => '#1877f2' ],
];

$render_tile = static function ( array $link, bool $external = false ): void {
	$color_attr  = ! empty( $link['color'] ) ? ' style="--tile-color:' . esc_attr( $link['color'] ) . ';"' : '';
	$target_attr = $external ? ' target="_blank" rel="noopener noreferrer"' : '';
	$badge_html  = ! empty( $link['badge'] ) ? '<span class="pcore-badge">' . (int) $link['badge'] . '</span>' : '';

	if ( ! empty( $link['is_button'] ) ) {
		printf(
			'<button type="button" id="%s" class="square bw rev"%s>%s<span class="icon-sym"><i class="fa %s" aria-hidden="true"></i><small class="font-sm pull-up">%s</small></span></button>',
			esc_attr( $link['id'] ),
			$color_attr,
			$badge_html,
			esc_attr( $link['icon'] ),
			esc_html( $link['label'] )
		);
		return;
	}

	printf(
		'<a href="%s" class="square bw rev"%s%s>%s<span class="icon-sym"><i class="fa %s" aria-hidden="true"></i><small class="font-sm pull-up">%s</small></span></a>',
		esc_url( $link['href'] ),
		$color_attr,
		$target_attr,
		$badge_html,
		esc_attr( $link['icon'] ),
		esc_html( $link['label'] )
	);
};
?>

<div id="PcoreTiles" class="gmain">
	<div class="pcore-kpi-strip" aria-label="<?php esc_attr_e( 'Site overview', 'psm-core' ); ?>">
		<a class="pcore-kpi" style="--kpi-color:#818cf8;" href="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
			<span class="pcore-kpi-value"><?php echo esc_html( number_format_i18n( $pcore_published ) ); ?></span>
			<span class="pcore-kpi-label"><?php esc_html_e( 'Posts', 'psm-core' ); ?></span>
		</a>
		<a class="pcore-kpi" style="--kpi-color:#60a5fa;" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>">
			<span class="pcore-kpi-value"><?php echo esc_html( number_format_i18n( $pcore_pages_count ) ); ?></span>
			<span class="pcore-kpi-label"><?php esc_html_e( 'Pages', 'psm-core' ); ?></span>
		</a>
		<a class="pcore-kpi" style="--kpi-color:#a78bfa;" href="<?php echo esc_url( admin_url( 'upload.php' ) ); ?>">
			<span class="pcore-kpi-value"><?php echo esc_html( number_format_i18n( $pcore_media_count ) ); ?></span>
			<span class="pcore-kpi-label"><?php esc_html_e( 'Media', 'psm-core' ); ?></span>
		</a>
		<a class="pcore-kpi" style="--kpi-color:#fbbf24;" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>">
			<span class="pcore-kpi-value"><?php echo esc_html( number_format_i18n( $pcore_active_plugs ) ); ?></span>
			<span class="pcore-kpi-label"><?php esc_html_e( 'Active Plugins', 'psm-core' ); ?></span>
		</a>
		<a class="pcore-kpi <?php echo $pcore_updates_total > 0 ? 'is-warning' : ''; ?>" style="--kpi-color:#34d399;" href="<?php echo esc_url( admin_url( 'update-core.php' ) ); ?>">
			<span class="pcore-kpi-value"><?php echo esc_html( number_format_i18n( $pcore_updates_total ) ); ?></span>
			<span class="pcore-kpi-label"><?php esc_html_e( 'Updates', 'psm-core' ); ?></span>
		</a>
		<?php if ( $pcore_wp_debug_on ) : ?>
			<div class="pcore-kpi is-danger" title="<?php esc_attr_e( 'WP_DEBUG is enabled in wp-config.php', 'psm-core' ); ?>">
				<span class="pcore-kpi-value">ON</span>
				<span class="pcore-kpi-label">WP_DEBUG</span>
			</div>
		<?php endif; ?>
	</div>

	<div class="pcore-search-wrap">
		<label for="PcoreFilter" class="screen-reader-text"><?php esc_html_e( 'Filter Quick Actions', 'psm-core' ); ?></label>
		<i class="fa fa-filter pcore-search-icon" aria-hidden="true"></i>
		<input type="search" id="PcoreFilter" placeholder="<?php esc_attr_e( 'Filter actions… (press /)', 'psm-core' ); ?>" autocomplete="off">
	</div>

	<section class="pcore-section">
		<h3><?php esc_html_e( 'Actions', 'psm-core' ); ?></h3>
		<div class="grid gtile">
			<?php foreach ( $primary_links as $link ) { $render_tile( $link ); } ?>
		</div>
	</section>

	<?php if ( ! empty( $more_links ) ) : ?>
	<section class="pcore-section">
		<h3><?php esc_html_e( 'More Actions', 'psm-core' ); ?></h3>
		<div class="grid gtile">
			<?php foreach ( $more_links as $link ) { $render_tile( $link ); } ?>
		</div>
	</section>
	<?php endif; ?>

	<section class="pcore-section">
		<h3><?php esc_html_e( 'Services', 'psm-core' ); ?></h3>
		<div class="grid gtile">
			<?php foreach ( $third_party_links as $link ) { $render_tile( $link, true ); } ?>
		</div>
	</section>

	<section class="pcore-section">
		<h3><?php esc_html_e( 'Develop and Learn', 'psm-core' ); ?></h3>
		<div class="grid gtile">
			<?php foreach ( $dev_links as $link ) { $render_tile( $link, true ); } ?>
		</div>
	</section>

	<p id="pcoreNoResults" class="pcore-empty" hidden><?php esc_html_e( 'No matching actions found.', 'psm-core' ); ?></p>

	<dialog id="pcoreNewContentDialog" class="pcore-dialog" closedby="any" aria-labelledby="pcoreNewContentTitle">
		<div class="pcore-dialog-header">
			<h2 id="pcoreNewContentTitle"><?php esc_html_e( 'New Content', 'psm-core' ); ?></h2>
			<form method="dialog">
				<button type="submit" class="pcore-dialog-close" aria-label="<?php esc_attr_e( 'Close dialog', 'psm-core' ); ?>">&times;</button>
			</form>
		</div>
		<div class="pcore-dialog-body">
			<div class="grid gtile">
				<?php
				$new_content_links = [
					[ 'href' => admin_url( 'post-new.php?post_type=page' ), 'icon' => 'fa-copy', 'label' => __( 'Add Page', 'psm-core' ) ],
					[ 'href' => admin_url( 'post-new.php' ), 'icon' => 'fa-thumbtack', 'label' => __( 'Add Post', 'psm-core' ) ],
					[ 'href' => admin_url( 'media-new.php' ), 'icon' => 'fa-images', 'label' => __( 'Add Media', 'psm-core' ) ],
				];
				foreach ( $new_content_links as $link ) {
					$render_tile( $link );
				}
				?>
			</div>
		</div>
	</dialog>
</div>

<aside id="dash-side" class="gside">
	<?php if ( ! empty( $pcore_recent_edits ) ) : ?>
	<section class="pcore-side-card">
		<h3><?php esc_html_e( 'Recent Edits', 'psm-core' ); ?></h3>
		<ul class="pcore-recent-list">
			<?php foreach ( $pcore_recent_edits as $item ) :
				$edit_url = get_edit_post_link( $item->ID );
				if ( ! $edit_url ) {
					continue;
				}
				$title    = get_the_title( $item->ID ) ?: __( '(no title)', 'psm-core' );
				$mod_time = strtotime( $item->post_modified_gmt . ' UTC' );
				$ago      = $mod_time ? human_time_diff( $mod_time, time() ) . ' ' . __( 'ago', 'psm-core' ) : '';
			?>
			<li>
				<a href="<?php echo esc_url( $edit_url ); ?>">
					<span class="pcore-recent-title"><?php echo esc_html( $title ); ?></span>
					<span class="pcore-recent-meta">
						<span class="pcore-pill"><?php echo esc_html( $item->post_type ); ?></span>
						<?php if ( $item->post_status !== 'publish' ) : ?>
							<span class="pcore-pill is-draft"><?php echo esc_html( $item->post_status ); ?></span>
						<?php endif; ?>
						<?php if ( $ago ) : ?>
							<time><?php echo esc_html( $ago ); ?></time>
						<?php endif; ?>
					</span>
				</a>
			</li>
			<?php endforeach; ?>
		</ul>
	</section>
	<?php endif; ?>

	<section class="pcore-side-card">
		<h3><?php esc_html_e( 'Server', 'psm-core' ); ?></h3>
		<table class="widefat Pcore-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Name', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Value', 'psm-core' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><?php esc_html_e( 'WordPress', 'psm-core' ); ?></td>
					<td>v<?php echo esc_html( $wp_version ); ?></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'PHP', 'psm-core' ); ?></td>
					<td>v<?php echo esc_html( PHP_VERSION ); ?></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'MySQL', 'psm-core' ); ?></td>
					<td>v<?php echo esc_html( $pcore_mysql_ver ); ?></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Memory', 'psm-core' ); ?></td>
					<td><?php echo esc_html( $pcore_mem_used . ' / ' . $pcore_mem_limit ); ?></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Max Upload', 'psm-core' ); ?></td>
					<td><?php echo esc_html( $pcore_max_upload ); ?></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'OPcache', 'psm-core' ); ?></td>
					<td><?php echo esc_html( $pcore_opcache ); ?></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'OS', 'psm-core' ); ?></td>
					<td><?php echo esc_html( PHP_OS ); ?></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Server', 'psm-core' ); ?></td>
					<td><?php echo esc_html( $_SERVER['SERVER_SOFTWARE'] ?? '' ); ?></td>
				</tr>
			</tbody>
		</table>
	</section>
</aside>
