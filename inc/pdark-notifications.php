<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detached Admin Notification Drawer & Bell Button
 * Captures WordPress admin_notices / all_admin_notices / network_admin_notices /
 * user_admin_notices at the PHP layer so notices NEVER enter document flow
 * (zero CLS / zero page shift), rendering them in a separate top-layer z-index
 * Popover drawer toggled from the admin bar.
 */

$GLOBALS['pcore_captured_notices'] = '';
$GLOBALS['pcore_notice_buffering'] = false;

function pcore_notices_capture_start() {
	if ( empty( $GLOBALS['pcore_notice_buffering'] ) ) {
		$GLOBALS['pcore_notice_buffering'] = true;
		ob_start();
	}
}

function pcore_notices_capture_end() {
	if ( ! empty( $GLOBALS['pcore_notice_buffering'] ) ) {
		$GLOBALS['pcore_notice_buffering'] = false;
		$chunk = trim( (string) ob_get_clean() );
		if ( $chunk !== '' ) {
			$GLOBALS['pcore_captured_notices'] .= "\n" . $chunk;
		}
	}
}

foreach ( [ 'admin_notices', 'all_admin_notices', 'network_admin_notices', 'user_admin_notices' ] as $pcore_notice_hook ) {
	add_action( $pcore_notice_hook, 'pcore_notices_capture_start', -99999 );
	add_action( $pcore_notice_hook, 'pcore_notices_capture_end', 99999 );
}

/**
 * Track which plugin(s) or theme were just activated/deactivated so the
 * WordPress confirmation notice names them explicitly.
 */
function pcore_record_plugin_action( $plugin, $action ) {
	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		return;
	}

	if ( ! function_exists( 'get_plugin_data' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	$plugin_file = WP_PLUGIN_DIR . '/' . ltrim( (string) $plugin, '/' );
	$plugin_name = '';
	if ( is_readable( $plugin_file ) ) {
		$data        = get_plugin_data( $plugin_file, false, false );
		$plugin_name = ! empty( $data['Name'] ) ? (string) $data['Name'] : '';
	}
	if ( $plugin_name === '' ) {
		$dir         = dirname( (string) $plugin );
		$plugin_name = ( $dir && $dir !== '.' ) ? $dir : basename( (string) $plugin, '.php' );
	}

	$key     = 'psm_last_activation_' . $user_id;
	$payload = get_transient( $key );
	if ( ! is_array( $payload ) || ( $payload['type'] ?? '' ) !== 'plugin' || ( $payload['action'] ?? '' ) !== $action ) {
		$payload = [
			'type'   => 'plugin',
			'action' => $action,
			'names'  => [],
		];
	}

	if ( ! in_array( $plugin_name, $payload['names'], true ) ) {
		$payload['names'][] = $plugin_name;
	}

	set_transient( $key, $payload, 60 );
}

add_action( 'activated_plugin', function ( $plugin ) {
	pcore_record_plugin_action( $plugin, 'activated' );
}, 10, 1 );

add_action( 'deactivated_plugin', function ( $plugin ) {
	pcore_record_plugin_action( $plugin, 'deactivated' );
}, 10, 1 );

add_action( 'switch_theme', function ( $new_name, $new_theme = null ) {
	$user_id = get_current_user_id();
	if ( ! $user_id ) {
		return;
	}

	$theme_name = ( $new_theme instanceof WP_Theme ) ? $new_theme->get( 'Name' ) : (string) $new_name;
	if ( $theme_name === '' ) {
		$theme_name = wp_get_theme()->get( 'Name' );
	}

	set_transient(
		'psm_last_activation_' . $user_id,
		[
			'type'   => 'theme',
			'action' => 'activated',
			'names'  => [ $theme_name ],
		],
		60
	);
}, 10, 2 );

add_filter( 'wp_admin_notice_markup', function ( $markup, $message ) {
	if ( ! is_admin() || ! is_string( $markup ) || ! is_string( $message ) ) {
		return $markup;
	}

	$user_id = get_current_user_id();
	$key     = $user_id ? 'psm_last_activation_' . $user_id : '';
	$payload = $key ? get_transient( $key ) : false;

	$plugin_map = [
		__( 'Plugin activated.' )             => 'activated',
		__( 'Selected plugins activated.' )   => 'activated',
		__( 'Plugin deactivated.' )           => 'deactivated',
		__( 'Selected plugins deactivated.' ) => 'deactivated',
	];

	if ( isset( $plugin_map[ $message ] ) && is_array( $payload ) && ( $payload['type'] ?? '' ) === 'plugin' && ( $payload['action'] ?? '' ) === $plugin_map[ $message ] && ! empty( $payload['names'] ) ) {
		delete_transient( $key );
		$names = array_map( 'esc_html', $payload['names'] );
		$label = count( $names ) > 1
			? ( $payload['action'] === 'activated' ? __( 'Plugins activated:', 'psm-core' ) : __( 'Plugins deactivated:', 'psm-core' ) )
			: ( $payload['action'] === 'activated' ? __( 'Plugin activated:', 'psm-core' ) : __( 'Plugin deactivated:', 'psm-core' ) );
		$replacement = esc_html( $label ) . ' <strong>' . implode( ', ', $names ) . '</strong>.';
		return str_replace( $message, $replacement, $markup );
	}

	$theme_phrases = [
		__( 'New theme activated.' ),
		__( 'Settings saved and theme activated.' ),
	];

	foreach ( $theme_phrases as $phrase ) {
		if ( strpos( $message, $phrase ) !== false ) {
			$theme_name = '';
			if ( is_array( $payload ) && ( $payload['type'] ?? '' ) === 'theme' && ! empty( $payload['names'][0] ) ) {
				$theme_name = (string) $payload['names'][0];
				delete_transient( $key );
			} else {
				$theme_name = (string) wp_get_theme()->get( 'Name' );
			}
			if ( $theme_name !== '' ) {
				$prefix      = ( $phrase === __( 'Settings saved and theme activated.' ) )
					? __( 'Settings saved and theme activated:', 'psm-core' )
					: __( 'Theme activated:', 'psm-core' );
				$replacement = esc_html( $prefix ) . ' <strong>' . esc_html( $theme_name ) . '</strong>.';
				return str_replace( $phrase, $replacement, $markup );
			}
		}
	}

	return $markup;
}, 10, 2 );

add_action( 'admin_bar_menu', 'pcore_add_notifications_bar_item', 9990 );
function pcore_add_notifications_bar_item( $wp_admin_bar ) {
	if ( ! is_admin() ) {
		return;
	}

	$wp_admin_bar->add_node( [
		'id'     => 'psm-notifications',
		'parent' => 'top-secondary',
		'title'  => '<button type="button" id="psm-notice-toggle" class="psm-notice-toggle" popovertarget="psm-notice-drawer" aria-label="' . esc_attr__( 'Admin Notifications', 'psm-core' ) . '"><span class="ab-icon dashicons dashicons-bell" aria-hidden="true"></span><span id="psm-notice-count" class="psm-notice-count" hidden>0</span></button>',
		'href'   => false,
		'meta'   => [
			'class' => 'psm-notifications-node',
		],
	] );
}

add_action( 'admin_footer', 'pcore_render_notifications_drawer', 5 );
function pcore_render_notifications_drawer() {
	// Safety flush in case a hook exited early
	pcore_notices_capture_end();
	$captured = trim( (string) ( $GLOBALS['pcore_captured_notices'] ?? '' ) );
	?>
	<div id="psm-notice-drawer" class="psm-notice-drawer" popover="auto" role="region" aria-label="<?php esc_attr_e( 'Admin Notifications', 'psm-core' ); ?>">
		<div class="psm-notice-drawer-header">
			<h2><?php esc_html_e( 'Notifications', 'psm-core' ); ?></h2>
			<button type="button" class="psm-notice-drawer-close" popovertarget="psm-notice-drawer" popovertargetaction="hide" aria-label="<?php esc_attr_e( 'Close notifications', 'psm-core' ); ?>">&times;</button>
		</div>
		<div id="psm-notice-drawer-body" class="psm-notice-drawer-body">
			<?php
			if ( $captured !== '' ) {
				echo $captured; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- raw WP/plugin admin_notices HTML
			}
			?>
			<p id="psm-notice-empty" class="psm-notice-empty"<?php echo $captured !== '' ? ' hidden' : ''; ?>><?php esc_html_e( 'No active notifications.', 'psm-core' ); ?></p>
		</div>
	</div>
	<div id="psm-toast-stack" class="psm-toast-stack" aria-live="polite"></div>
	<?php
}
