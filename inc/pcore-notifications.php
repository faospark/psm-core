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
			// Pass through full interactive plugin UIs (e.g. Google Site Kit setup/reconnect screens).
			if ( strpos( $chunk, 'js-googlesitekit-' ) !== false || strpos( $chunk, 'googlesitekit-plugin' ) !== false ) {
				echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				return;
			}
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

/**
 * Rolling 30-entry per-user notification log (stored in user_meta: psm_notification_log).
 */
function pcore_log_captured_notices( string $html ): void {
	$user_id = get_current_user_id();
	if ( ! $user_id || $html === '' ) {
		return;
	}

	$log = get_user_meta( $user_id, 'psm_notification_log', true );
	if ( ! is_array( $log ) ) {
		$log = [];
	}

	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$page   = $screen ? (string) $screen->id : '';

	$entries = [];
	if ( class_exists( 'DOMDocument' ) ) {
		$prev = libxml_use_internal_errors( true );
		$dom  = new DOMDocument();
		$dom->loadHTML( '<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		$xpath = new DOMXPath( $dom );
		$nodes = $xpath->query( '//div[contains(concat(" ", normalize-space(@class), " "), " notice ") or contains(concat(" ", normalize-space(@class), " "), " updated ") or contains(concat(" ", normalize-space(@class), " "), " error ")]' );
		if ( $nodes && $nodes->length > 0 ) {
			foreach ( $nodes as $node ) {
				$class = (string) $node->getAttribute( 'class' );
				$text  = trim( preg_replace( '/\s+/', ' ', (string) $node->textContent ) );
				if ( $text === '' ) {
					continue;
				}
				$type = 'info';
				if ( strpos( $class, 'notice-error' ) !== false || preg_match( '/\berror\b/', $class ) ) {
					$type = 'error';
				} elseif ( strpos( $class, 'notice-warning' ) !== false ) {
					$type = 'warning';
				} elseif ( strpos( $class, 'notice-success' ) !== false || strpos( $class, 'updated' ) !== false ) {
					$type = 'success';
				}
				$entries[] = [
					'time'    => time(),
					'type'    => $type,
					'message' => mb_substr( $text, 0, 300 ),
					'page'    => $page,
				];
			}
		}
	}

	if ( empty( $entries ) ) {
		$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) ) );
		if ( $text !== '' ) {
			$entries[] = [
				'time'    => time(),
				'type'    => 'info',
				'message' => mb_substr( $text, 0, 300 ),
				'page'    => $page,
			];
		}
	}

	$changed = false;
	foreach ( array_reverse( $entries ) as $entry ) {
		$latest = $log[0] ?? null;
		if ( is_array( $latest ) && ( $latest['message'] ?? '' ) === $entry['message'] ) {
			continue;
		}
		array_unshift( $log, $entry );
		$changed = true;
	}

	if ( $changed ) {
		$log = array_slice( $log, 0, 30 );
		update_user_meta( $user_id, 'psm_notification_log', $log );
	}
}

add_action( 'admin_post_psm_clear_notification_log', 'pcore_clear_notification_log' );
function pcore_clear_notification_log(): void {
	if ( ! is_user_logged_in() ) {
		wp_die( esc_html__( 'Unauthorized.', 'psm-core' ) );
	}
	check_admin_referer( 'psm_clear_notification_log_action', 'psm_clear_log_nonce' );
	delete_user_meta( get_current_user_id(), 'psm_notification_log' );

	$redirect = wp_get_referer();
	wp_safe_redirect( $redirect ? $redirect : admin_url() );
	exit;
}

add_action( 'wp_ajax_psm_log_notification', 'pcore_ajax_log_notification' );
function pcore_ajax_log_notification(): void {
	if ( ! is_user_logged_in() ) {
		wp_send_json_error( 'unauthorized', 403 );
	}
	check_ajax_referer( 'psm_log_notification_action', 'nonce' );

	$message = isset( $_POST['message'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['message'] ) ) ) : '';
	if ( $message === '' ) {
		wp_send_json_error( 'empty', 400 );
	}

	$type = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'info';
	if ( ! in_array( $type, [ 'error', 'warning', 'success', 'info' ], true ) ) {
		$type = 'info';
	}

	$page = isset( $_POST['page'] ) ? sanitize_text_field( wp_unslash( $_POST['page'] ) ) : '';

	$user_id = get_current_user_id();
	$log     = get_user_meta( $user_id, 'psm_notification_log', true );
	if ( ! is_array( $log ) ) {
		$log = [];
	}

	$latest = $log[0] ?? null;
	if ( ! is_array( $latest ) || ( $latest['message'] ?? '' ) !== $message ) {
		array_unshift(
			$log,
			[
				'time'    => time(),
				'type'    => $type,
				'message' => mb_substr( $message, 0, 300 ),
				'page'    => $page,
			]
		);
		$log = array_slice( $log, 0, 30 );
		update_user_meta( $user_id, 'psm_notification_log', $log );
	}

	wp_send_json_success( [ 'count' => count( $log ) ] );
}

add_action( 'admin_footer', 'pcore_render_notifications_drawer', 5 );
function pcore_render_notifications_drawer() {
	// Safety flush in case a hook exited early
	pcore_notices_capture_end();
	$captured = trim( (string) ( $GLOBALS['pcore_captured_notices'] ?? '' ) );
	if ( $captured !== '' ) {
		pcore_log_captured_notices( $captured );
	}
	$user_id = get_current_user_id();
	$log     = $user_id ? get_user_meta( $user_id, 'psm_notification_log', true ) : [];
	if ( ! is_array( $log ) ) {
		$log = [];
	}
	?>
	<div id="psm-notice-drawer" class="psm-notice-drawer" popover="auto" role="region" aria-label="<?php esc_attr_e( 'Admin Notifications', 'psm-core' ); ?>" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-log-nonce="<?php echo esc_attr( wp_create_nonce( 'psm_log_notification_action' ) ); ?>">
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

			<div class="psm-notice-history" style="margin-top: 16px; padding-top: 12px; border-top: 1px solid rgba(255,255,255,0.12);">
				<div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:8px;">
					<h3 style="margin:0; font-size:12px; text-transform:uppercase; opacity:0.8;"><?php echo esc_html( sprintf( __( 'Recent Activity (%d/30)', 'psm-core' ), count( $log ) ) ); ?></h3>
					<?php if ( ! empty( $log ) ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
							<input type="hidden" name="action" value="psm_clear_notification_log" />
							<?php wp_nonce_field( 'psm_clear_notification_log_action', 'psm_clear_log_nonce' ); ?>
							<button type="submit" class="button-link" style="font-size:11px; color:#f87171;"><?php esc_html_e( 'Clear Log', 'psm-core' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
				<?php if ( empty( $log ) ) : ?>
					<p style="font-size:12px; opacity:0.6; margin:0;"><?php esc_html_e( 'No logged notifications yet.', 'psm-core' ); ?></p>
				<?php else : ?>
					<ul style="margin:0; padding:0; list-style:none;">
						<?php foreach ( $log as $entry ) : ?>
							<li style="font-size:12px; padding:6px 0; border-bottom:1px solid rgba(255,255,255,0.06);">
								<div style="display:flex; justify-content:space-between; gap:8px; opacity:0.65; font-size:11px; margin-bottom:2px;">
									<span><?php echo esc_html( strtoupper( (string) ( $entry['type'] ?? 'info' ) ) ); ?></span>
									<span><?php echo esc_html( wp_date( 'M j, g:i a', (int) ( $entry['time'] ?? time() ) ) ); ?></span>
								</div>
								<div><?php echo esc_html( (string) ( $entry['message'] ?? '' ) ); ?></div>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<div id="psm-toast-stack" class="psm-toast-stack" aria-live="polite"></div>
	<?php
}
