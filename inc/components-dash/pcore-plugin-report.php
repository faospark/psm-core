<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! current_user_can( 'manage_options' ) ) {
	wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'psm-core' ) );
}

if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

global $wpdb, $wp_version;

$all_plugins      = get_plugins();
$active_list      = (array) get_option( 'active_plugins', [] );
$network_active   = is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', [] ) ) : [];
$active_files     = array_values( array_unique( array_merge( $active_list, $network_active ) ) );
$update_transient = get_site_transient( 'update_plugins' );
$plugin_updates   = ( is_object( $update_transient ) && isset( $update_transient->response ) && is_array( $update_transient->response ) )
	? $update_transient->response
	: [];

$active_plugins = [];
foreach ( $active_files as $plugin_file ) {
	if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
		continue;
	}
	$data            = $all_plugins[ $plugin_file ];
	$update_version  = isset( $plugin_updates[ $plugin_file ]->new_version ) ? (string) $plugin_updates[ $plugin_file ]->new_version : '';
	$active_plugins[] = [
		'file'        => $plugin_file,
		'slug'        => dirname( $plugin_file ) !== '.' ? dirname( $plugin_file ) : basename( $plugin_file, '.php' ),
		'name'        => wp_strip_all_tags( (string) ( $data['Name'] ?? $plugin_file ) ),
		'version'     => (string) ( $data['Version'] ?? '' ),
		'author'      => wp_strip_all_tags( (string) ( $data['Author'] ?? '' ) ),
		'description' => wp_strip_all_tags( (string) ( $data['Description'] ?? '' ) ),
		'plugin_uri'  => (string) ( $data['PluginURI'] ?? '' ),
		'network'     => in_array( $plugin_file, $network_active, true ),
		'update'      => $update_version,
	];
}

usort(
	$active_plugins,
	static function ( array $a, array $b ): int {
		return strcasecmp( $a['name'], $b['name'] );
	}
);

$mu_plugins_raw = get_mu_plugins();
$mu_plugins     = [];
foreach ( $mu_plugins_raw as $file => $data ) {
	$mu_plugins[] = [
		'file'        => $file,
		'name'        => wp_strip_all_tags( (string) ( $data['Name'] ?? $file ) ),
		'version'     => (string) ( $data['Version'] ?? '' ),
		'author'      => wp_strip_all_tags( (string) ( $data['Author'] ?? '' ) ),
		'description' => wp_strip_all_tags( (string) ( $data['Description'] ?? '' ) ),
	];
}

$dropins_raw = get_dropins();
$dropins     = [];
foreach ( $dropins_raw as $file => $data ) {
	$dropins[] = [
		'file'        => $file,
		'name'        => wp_strip_all_tags( (string) ( $data['Name'] ?? $file ) ),
		'version'     => (string) ( $data['Version'] ?? '' ),
		'description' => wp_strip_all_tags( (string) ( $data['Description'] ?? '' ) ),
	];
}

$redundant_plugins_map = [
	'classic-widgets'  => __( 'Replaced by Classic Widgets filter in psm-core (inc/pcore-enhancements.php).', 'psm-core' ),
	'duplicate-page'   => __( 'Replaced by built-in Duplicate Post/Page action in psm-core (inc/pcore-enhancements.php).', 'psm-core' ),
	'disable-comments' => __( 'Replaced by built-in Disable Comments module in psm-core (inc/pcore-disable-comments.php).', 'psm-core' ),
	'psm-opcache'      => __( 'Replaced by built-in OPcache Dashboard in psm-core (inc/pcore-opcache.php).', 'psm-core' ),
	'opcache'          => __( 'Replaced by built-in OPcache Dashboard in psm-core (inc/pcore-opcache.php).', 'psm-core' ),
	'psm-dark'         => __( 'Merged into psm-core (dark admin theme, custom login, and Quick Actions dashboard).', 'psm-core' ),
	'psm-classi-dark'  => __( 'Merged into psm-core (dark admin theme, custom login, and Quick Actions dashboard).', 'psm-core' ),
	'psm-dark-lgacy'   => __( 'Merged into psm-core (dark admin theme, custom login, and Quick Actions dashboard).', 'psm-core' ),
	'psm-dash-lgacy'             => __( 'Merged into psm-core (Quick Actions dashboard).', 'psm-core' ),
	'super-progressive-web-apps' => __( 'Replaced by built-in Progressive Web App module in psm-core (inc/pcore-pwa.php).', 'psm-core' ),
];

$redundant_active = [];
foreach ( $active_plugins as $plugin ) {
	$slug_lower = strtolower( $plugin['slug'] );
	if ( isset( $redundant_plugins_map[ $slug_lower ] ) ) {
		$redundant_active[] = array_merge(
			$plugin,
			[ 'reason' => $redundant_plugins_map[ $slug_lower ] ]
		);
	}
}

$theme       = wp_get_theme();
$parent      = $theme->parent();
$mysql_ver   = $wpdb ? (string) $wpdb->get_var( 'SELECT VERSION()' ) : '';
$generated   = gmdate( 'Y-m-d H:i:s' ) . ' UTC';
$site_name   = get_bloginfo( 'name' );
$site_url    = home_url( '/' );
$env_summary = [
	'site_name'      => $site_name,
	'site_url'       => $site_url,
	'generated_at'   => $generated,
	'wordpress'      => $wp_version,
	'php'            => PHP_VERSION,
	'mysql'          => $mysql_ver,
	'multisite'      => is_multisite(),
	'wp_debug'       => defined( 'WP_DEBUG' ) && WP_DEBUG,
	'theme'          => [
		'name'    => $theme->get( 'Name' ),
		'version' => $theme->get( 'Version' ),
		'parent'  => $parent ? $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ) : null,
	],
	'active_plugins'    => $active_plugins,
	'redundant_plugins' => $redundant_active,
	'mu_plugins'        => $mu_plugins,
	'dropins'           => $dropins,
];

$md_lines = [
	'# WordPress Active Plugins Report',
	'',
	'- **Site:** ' . $site_name . ' (' . $site_url . ')',
	'- **Generated:** ' . $generated,
	'- **WordPress:** ' . $wp_version,
	'- **PHP:** ' . PHP_VERSION,
	'- **MySQL:** ' . $mysql_ver,
	'- **Theme:** ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) . ( $parent ? ' (Child of ' . $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ) . ')' : '' ),
	'- **Active Plugins:** ' . count( $active_plugins ),
	'- **MU-Plugins:** ' . count( $mu_plugins ),
	'- **Drop-ins:** ' . count( $dropins ),
	'- **WP_DEBUG:** ' . ( ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? 'ON' : 'OFF' ),
	'',
	'## Active Plugins (' . count( $active_plugins ) . ')',
	'',
	'| Plugin | Version | File | Author | Update | Description |',
	'| --- | --- | --- | --- | --- | --- |',
];

$escape_md = static function ( string $text ): string {
	$text = str_replace( [ "\r\n", "\r", "\n" ], ' ', trim( $text ) );
	return str_replace( '|', '\\|', $text );
};

foreach ( $active_plugins as $plugin ) {
	$update_label = $plugin['update'] !== '' ? 'Update: ' . $plugin['update'] : 'Up to date';
	$md_lines[]   = sprintf(
		'| %s | %s | `%s` | %s | %s | %s |',
		$escape_md( $plugin['name'] ),
		$escape_md( $plugin['version'] ),
		$escape_md( $plugin['file'] ),
		$escape_md( $plugin['author'] ),
		$escape_md( $update_label ),
		$escape_md( $plugin['description'] )
	);
}

if ( ! empty( $mu_plugins ) ) {
	$md_lines[] = '';
	$md_lines[] = '## MU-Plugins (' . count( $mu_plugins ) . ')';
	$md_lines[] = '';
	$md_lines[] = '| Plugin | Version | File | Author |';
	$md_lines[] = '| --- | --- | --- | --- |';
	foreach ( $mu_plugins as $plugin ) {
		$md_lines[] = sprintf(
			'| %s | %s | `%s` | %s |',
			$escape_md( $plugin['name'] ),
			$escape_md( $plugin['version'] ),
			$escape_md( $plugin['file'] ),
			$escape_md( $plugin['author'] )
		);
	}
}

if ( ! empty( $dropins ) ) {
	$md_lines[] = '';
	$md_lines[] = '## Drop-ins (' . count( $dropins ) . ')';
	$md_lines[] = '';
	$md_lines[] = '| File | Name | Version |';
	$md_lines[] = '| --- | --- | --- |';
	foreach ( $dropins as $dropin ) {
		$md_lines[] = sprintf(
			'| `%s` | %s | %s |',
			$escape_md( $dropin['file'] ),
			$escape_md( $dropin['name'] ),
			$escape_md( $dropin['version'] )
		);
	}
}

$markdown_report = implode( "\n", $md_lines ) . "\n";
$json_report     = wp_json_encode( $env_summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
?>

<div class="wrap pcore-plugin-report">
	<h1 style="margin:0 0 14px;"><?php esc_html_e( 'Active Plugins Report', 'psm-core' ); ?></h1>
	<div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:18px;">
		<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pcore-dashboard' ) ); ?>">
			&larr; <?php esc_html_e( 'Back to Quick Actions', 'psm-core' ); ?>
		</a>
		<button type="button" class="button button-primary" id="pcoreCopyMd">
			<?php esc_html_e( 'Copy as Markdown', 'psm-core' ); ?>
		</button>
		<button type="button" class="button" id="pcoreCopyJson">
			<?php esc_html_e( 'Copy as JSON', 'psm-core' ); ?>
		</button>
		<button type="button" class="button" id="pcoreDownloadMd">
			<?php esc_html_e( 'Download .md', 'psm-core' ); ?>
		</button>
		<button type="button" class="button" id="pcoreDownloadJson">
			<?php esc_html_e( 'Download .json', 'psm-core' ); ?>
		</button>
		<span id="pcoreReportStatus" role="status" aria-live="polite" style="font-weight:600;"></span>
	</div>

	<section class="pcore-side-card" style="margin-bottom:18px;">
		<h3><?php esc_html_e( 'Environment Summary', 'psm-core' ); ?></h3>
		<table class="widefat Pcore-table">
			<tbody>
				<tr>
					<td><?php esc_html_e( 'Site', 'psm-core' ); ?></td>
					<td><?php echo esc_html( $site_name ); ?> (<code><?php echo esc_html( $site_url ); ?></code>)</td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'WordPress / PHP / MySQL', 'psm-core' ); ?></td>
					<td>WP v<?php echo esc_html( $wp_version ); ?> &middot; PHP v<?php echo esc_html( PHP_VERSION ); ?> &middot; MySQL v<?php echo esc_html( $mysql_ver ); ?></td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Active Theme', 'psm-core' ); ?></td>
					<td>
						<?php echo esc_html( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ); ?>
						<?php if ( $parent ) : ?>
							(<?php echo esc_html( sprintf( __( 'Child of %s %s', 'psm-core' ), $parent->get( 'Name' ), $parent->get( 'Version' ) ) ); ?>)
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td><?php esc_html_e( 'Counts', 'psm-core' ); ?></td>
					<td>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: active plugins count, 2: mu-plugins count, 3: drop-ins count */
								__( '%1$d active plugins · %2$d MU-plugins · %3$d drop-ins', 'psm-core' ),
								count( $active_plugins ),
								count( $mu_plugins ),
								count( $dropins )
							)
						);
						?>
					</td>
				</tr>
			</tbody>
		</table>
	</section>

	<?php if ( ! empty( $redundant_active ) ) : ?>
	<section class="pcore-side-card" style="margin-bottom:18px;border-left:4px solid #f59e0b;background:rgba(245,158,11,0.08);">
		<h3 style="color:#fbbf24;margin-top:0;">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of redundant active plugins */
					__( 'Warning: Redundant Plugins Active (%d)', 'psm-core' ),
					count( $redundant_active )
				)
			);
			?>
		</h3>
		<p style="margin-top:0;">
			<?php esc_html_e( 'These active plugins duplicate functionality already built into PSM Core and can be deactivated.', 'psm-core' ); ?>
		</p>
		<table class="widefat striped Pcore-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Plugin', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'File', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Reason', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Action', 'psm-core' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $redundant_active as $plugin ) : ?>
					<?php
					$deactivate_url = wp_nonce_url(
						add_query_arg(
							[
								'action' => 'deactivate',
								'plugin' => $plugin['file'],
							],
							admin_url( 'plugins.php' )
						),
						'deactivate-plugin_' . $plugin['file']
					);
					?>
					<tr>
						<td><strong><?php echo esc_html( $plugin['name'] ); ?></strong></td>
						<td><code><?php echo esc_html( $plugin['file'] ); ?></code></td>
						<td><?php echo esc_html( $plugin['reason'] ); ?></td>
						<td>
							<a class="button button-small" href="<?php echo esc_url( $deactivate_url ); ?>">
								<?php esc_html_e( 'Deactivate', 'psm-core' ); ?>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
	<?php endif; ?>

	<section class="pcore-side-card" style="margin-bottom:18px;">
		<h3><?php echo esc_html( sprintf( __( 'Active Plugins (%d)', 'psm-core' ), count( $active_plugins ) ) ); ?></h3>
		<table class="widefat striped Pcore-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Plugin', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Version', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'File', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Author', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Update', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Description', 'psm-core' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $active_plugins as $plugin ) : ?>
				<tr>
					<td>
						<strong><?php echo esc_html( $plugin['name'] ); ?></strong>
						<?php if ( $plugin['network'] ) : ?>
							<span class="pcore-pill"><?php esc_html_e( 'Network', 'psm-core' ); ?></span>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $plugin['version'] ); ?></td>
					<td><code><?php echo esc_html( $plugin['file'] ); ?></code></td>
					<td><?php echo esc_html( $plugin['author'] ); ?></td>
					<td>
						<?php if ( $plugin['update'] !== '' ) : ?>
							<span class="pcore-pill is-draft"><?php echo esc_html( $plugin['update'] ); ?></span>
						<?php else : ?>
							<?php esc_html_e( 'Up to date', 'psm-core' ); ?>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( $plugin['description'] ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>

	<?php if ( ! empty( $mu_plugins ) ) : ?>
	<section class="pcore-side-card" style="margin-bottom:18px;">
		<h3><?php echo esc_html( sprintf( __( 'MU-Plugins (%d)', 'psm-core' ), count( $mu_plugins ) ) ); ?></h3>
		<table class="widefat striped Pcore-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Plugin', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Version', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'File', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Author', 'psm-core' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $mu_plugins as $plugin ) : ?>
				<tr>
					<td><strong><?php echo esc_html( $plugin['name'] ); ?></strong></td>
					<td><?php echo esc_html( $plugin['version'] ); ?></td>
					<td><code><?php echo esc_html( $plugin['file'] ); ?></code></td>
					<td><?php echo esc_html( $plugin['author'] ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
	<?php endif; ?>

	<?php if ( ! empty( $dropins ) ) : ?>
	<section class="pcore-side-card">
		<h3><?php echo esc_html( sprintf( __( 'Drop-ins (%d)', 'psm-core' ), count( $dropins ) ) ); ?></h3>
		<table class="widefat striped Pcore-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'File', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Name', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'Version', 'psm-core' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $dropins as $dropin ) : ?>
				<tr>
					<td><code><?php echo esc_html( $dropin['file'] ); ?></code></td>
					<td><?php echo esc_html( $dropin['name'] ); ?></td>
					<td><?php echo esc_html( $dropin['version'] ); ?></td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
	<?php endif; ?>

	<textarea id="pcoreMarkdownSource" class="screen-reader-text" readonly hidden><?php echo esc_textarea( $markdown_report ); ?></textarea>
	<textarea id="pcoreJsonSource" class="screen-reader-text" readonly hidden><?php echo esc_textarea( $json_report ); ?></textarea>
</div>

<script>
(function () {
	const statusEl = document.getElementById('pcoreReportStatus');
	const mdEl = document.getElementById('pcoreMarkdownSource');
	const jsonEl = document.getElementById('pcoreJsonSource');

	function setStatus(msg) {
		if (!statusEl) return;
		statusEl.textContent = msg;
		window.clearTimeout(setStatus._t);
		setStatus._t = window.setTimeout(function () { statusEl.textContent = ''; }, 3000);
	}

	function copyText(text, label) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(function () {
				setStatus(label + ' copied!');
			}).catch(function () {
				setStatus('Copy failed.');
			});
			return;
		}
		const ta = document.createElement('textarea');
		ta.value = text;
		document.body.appendChild(ta);
		ta.select();
		try {
			document.execCommand('copy');
			setStatus(label + ' copied!');
		} catch (e) {
			setStatus('Copy failed.');
		}
		document.body.removeChild(ta);
	}

	function downloadFile(content, filename, type) {
		const blob = new Blob([content], { type: type });
		const url = URL.createObjectURL(blob);
		const a = document.createElement('a');
		a.href = url;
		a.download = filename;
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		URL.revokeObjectURL(url);
		setStatus('Downloaded ' + filename);
	}

	document.getElementById('pcoreCopyMd')?.addEventListener('click', function () {
		copyText(mdEl.value, 'Markdown');
	});
	document.getElementById('pcoreCopyJson')?.addEventListener('click', function () {
		copyText(jsonEl.value, 'JSON');
	});
	document.getElementById('pcoreDownloadMd')?.addEventListener('click', function () {
		downloadFile(mdEl.value, 'wp-active-plugins-report.md', 'text/markdown;charset=utf-8');
	});
	document.getElementById('pcoreDownloadJson')?.addEventListener('click', function () {
		downloadFile(jsonEl.value, 'wp-active-plugins-report.json', 'application/json;charset=utf-8');
	});
})();
</script>
