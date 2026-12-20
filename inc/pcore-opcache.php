<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'PSM_OPcache_Dashboard' ) ) {
	final class PSM_OPcache_Dashboard {
		private const MENU_SLUG = 'psm-opcache';
		private const NONCE_ACT = 'psm_opcache_reset';

		public static function init(): void {
			add_action( 'admin_menu', [ self::class, 'register_menu' ], 20 );
			add_action( 'admin_post_' . self::NONCE_ACT, [ self::class, 'handle_reset' ] );
		}

		public static function register_menu(): void {
			add_submenu_page(
				'pcore-dashboard',
				__( 'OPcache', 'psm-core' ),
				__( 'OPcache', 'psm-core' ),
				'manage_options',
				self::MENU_SLUG,
				[ self::class, 'render_page' ]
			);
		}

		public static function handle_reset(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'You do not have permission to reset OPcache.', 'psm-core' ) );
			}
			check_admin_referer( self::NONCE_ACT );

			$ok = function_exists( 'opcache_reset' ) ? opcache_reset() : false;
			wp_safe_redirect(
				add_query_arg(
					[
						'page'  => self::MENU_SLUG,
						'reset' => $ok ? '1' : '0',
					],
					admin_url( 'admin.php' )
				)
			);
			exit;
		}

		private static function format_bytes( float|int $bytes ): string {
			$units = [ 'B', 'KB', 'MB', 'GB' ];
			$i     = 0;
			$val   = (float) $bytes;
			while ( $val >= 1024 && $i < count( $units ) - 1 ) {
				$val /= 1024;
				$i++;
			}
			return number_format_i18n( $val, $i === 0 ? 0 : 1 ) . ' ' . $units[ $i ];
		}

		public static function render_page(): void {
			if ( ! current_user_can( 'manage_options' ) ) {
				return;
			}

			$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
			$available  = function_exists( 'opcache_get_status' ) && function_exists( 'opcache_get_configuration' );
			$status     = $available ? opcache_get_status( $active_tab === 'scripts' ) : false;
			$config     = $available ? opcache_get_configuration() : false;
			$reset_flag = isset( $_GET['reset'] ) ? sanitize_key( wp_unslash( $_GET['reset'] ) ) : '';
			?>
			<style>
				.psm-oc { max-width: 1180px; margin: 16px 0; color: var(--psm-text, #c9d1d9); }
				.psm-oc-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
				.psm-oc-head h1 { margin: 0; color: var(--psm-text-strong, #f0f4f8); font-size: 22px; }
				.psm-oc-tabs { display: flex; gap: 6px; border-bottom: 1px solid var(--psm-border, #232a3a); margin-bottom: 20px; }
				.psm-oc-tabs a { padding: 8px 14px; text-decoration: none; color: var(--psm-text, #b0bac9); border-bottom: 2px solid transparent; font-weight: 500; }
				.psm-oc-tabs a.is-active, .psm-oc-tabs a:hover { color: var(--psm-accent, #5b8cff); border-bottom-color: var(--psm-accent, #5b8cff); }
				.psm-oc-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 14px; margin-bottom: 20px; }
				.psm-oc-card { background: var(--psm-bg-chrome, #111622); border: 1px solid var(--psm-border, #232a3a); border-radius: 8px; padding: 16px; }
				.psm-oc-label { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; opacity: .75; margin-bottom: 6px; }
				.psm-oc-value { font-size: 24px; font-weight: 600; color: var(--psm-text-strong, #f0f4f8); }
				.psm-oc-sub { font-size: 12px; opacity: .75; margin-top: 4px; }
				.psm-oc-bar { height: 8px; border-radius: 999px; background: rgba(255,255,255,.08); overflow: hidden; margin-top: 10px; }
				.psm-oc-bar > span { display: block; height: 100%; background: var(--psm-accent, #5b8cff); border-radius: 999px; }
				.psm-oc-table { width: 100%; border-collapse: collapse; background: var(--psm-bg-chrome, #111622); border: 1px solid var(--psm-border, #232a3a); border-radius: 8px; overflow: hidden; }
				.psm-oc-table th, .psm-oc-table td { padding: 10px 12px; text-align: left; border-bottom: 1px solid var(--psm-border, #232a3a); font-size: 13px; }
				.psm-oc-table th { color: var(--psm-text-strong, #f0f4f8); background: rgba(255,255,255,.03); }
				.psm-oc-filter { width: 100%; max-width: 360px; margin-bottom: 12px; }
				.psm-oc-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; word-break: break-all; }
			</style>
			<div class="wrap psm-oc">
				<div class="psm-oc-head">
					<h1><?php esc_html_e( 'OPcache Dashboard', 'psm-core' ); ?></h1>
					<?php if ( $available && $status ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ACT ); ?>">
							<?php wp_nonce_field( self::NONCE_ACT ); ?>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Reset OPcache', 'psm-core' ); ?></button>
						</form>
					<?php endif; ?>
				</div>

				<?php if ( $reset_flag === '1' ) : ?>
					<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'OPcache has been cleared.', 'psm-core' ); ?></p></div>
				<?php elseif ( $reset_flag === '0' ) : ?>
					<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Failed to reset OPcache.', 'psm-core' ); ?></p></div>
				<?php endif; ?>

				<?php if ( ! $available || ! is_array( $status ) ) : ?>
					<div class="notice notice-warning"><p><?php esc_html_e( 'OPcache is not enabled or unavailable in this PHP runtime.', 'psm-core' ); ?></p></div>
				</div>
				<?php return; endif; ?>

				<nav class="psm-oc-tabs" aria-label="<?php esc_attr_e( 'OPcache sections', 'psm-core' ); ?>">
					<?php
					$tabs = [
						'overview' => __( 'Overview', 'psm-core' ),
						'scripts'  => __( 'Cached Scripts', 'psm-core' ),
						'config'   => __( 'Configuration', 'psm-core' ),
					];
					foreach ( $tabs as $slug => $label ) :
						$url = add_query_arg( [ 'page' => self::MENU_SLUG, 'tab' => $slug ], admin_url( 'admin.php' ) );
						?>
						<a href="<?php echo esc_url( $url ); ?>" class="<?php echo $active_tab === $slug ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>

				<?php if ( $active_tab === 'overview' ) :
					$mem         = $status['memory_usage'] ?? [];
					$strings     = $status['interned_strings_usage'] ?? [];
					$stats       = $status['opcache_statistics'] ?? [];
					$mem_used    = (float) ( $mem['used_memory'] ?? 0 );
					$mem_total   = max( 1.0, $mem_used + (float) ( $mem['free_memory'] ?? 0 ) + (float) ( $mem['wasted_memory'] ?? 0 ) );
					$mem_pct     = min( 100, round( ( $mem_used / $mem_total ) * 100, 1 ) );
					$str_used    = (float) ( $strings['used_memory'] ?? 0 );
					$str_total   = max( 1.0, (float) ( $strings['buffer_size'] ?? 1 ) );
					$str_pct     = min( 100, round( ( $str_used / $str_total ) * 100, 1 ) );
					$hit_rate    = round( (float) ( $stats['opcache_hit_rate'] ?? 0 ), 2 );
					$max_scripts = (int) ( $config['directives']['opcache.max_accelerated_files'] ?? 0 );
					$num_scripts = (int) ( $stats['num_cached_scripts'] ?? 0 );
					?>
					<div class="psm-oc-grid">
						<div class="psm-oc-card">
							<div class="psm-oc-label"><?php esc_html_e( 'Hit Rate', 'psm-core' ); ?></div>
							<div class="psm-oc-value"><?php echo esc_html( $hit_rate . '%' ); ?></div>
							<div class="psm-oc-sub"><?php echo esc_html( number_format_i18n( $stats['hits'] ?? 0 ) . ' hits / ' . number_format_i18n( $stats['misses'] ?? 0 ) . ' misses' ); ?></div>
							<div class="psm-oc-bar"><span style="width:<?php echo esc_attr( (string) min( 100, $hit_rate ) ); ?>%"></span></div>
						</div>
						<div class="psm-oc-card">
							<div class="psm-oc-label"><?php esc_html_e( 'Memory Usage', 'psm-core' ); ?></div>
							<div class="psm-oc-value"><?php echo esc_html( $mem_pct . '%' ); ?></div>
							<div class="psm-oc-sub"><?php echo esc_html( self::format_bytes( $mem_used ) . ' / ' . self::format_bytes( $mem_total ) ); ?></div>
							<div class="psm-oc-bar"><span style="width:<?php echo esc_attr( (string) $mem_pct ); ?>%"></span></div>
						</div>
						<div class="psm-oc-card">
							<div class="psm-oc-label"><?php esc_html_e( 'Interned Strings', 'psm-core' ); ?></div>
							<div class="psm-oc-value"><?php echo esc_html( $str_pct . '%' ); ?></div>
							<div class="psm-oc-sub"><?php echo esc_html( self::format_bytes( $str_used ) . ' / ' . self::format_bytes( $str_total ) ); ?></div>
							<div class="psm-oc-bar"><span style="width:<?php echo esc_attr( (string) $str_pct ); ?>%"></span></div>
						</div>
						<div class="psm-oc-card">
							<div class="psm-oc-label"><?php esc_html_e( 'Cached Scripts', 'psm-core' ); ?></div>
							<div class="psm-oc-value"><?php echo esc_html( number_format_i18n( $num_scripts ) ); ?></div>
							<div class="psm-oc-sub"><?php echo esc_html( 'Max: ' . number_format_i18n( $max_scripts ) . ' · PHP ' . PHP_VERSION ); ?></div>
						</div>
					</div>
				<?php elseif ( $active_tab === 'scripts' ) :
					$scripts = is_array( $status['scripts'] ?? null ) ? $status['scripts'] : [];
					uasort( $scripts, static fn( $a, $b ) => ( $b['hits'] ?? 0 ) <=> ( $a['hits'] ?? 0 ) );
					$scripts = array_slice( $scripts, 0, 500, true );
					?>
					<input type="search" class="psm-oc-filter" id="psm-oc-script-filter" placeholder="<?php esc_attr_e( 'Filter scripts…', 'psm-core' ); ?>">
					<table class="psm-oc-table" id="psm-oc-scripts-table">
						<thead><tr><th><?php esc_html_e( 'Script', 'psm-core' ); ?></th><th><?php esc_html_e( 'Hits', 'psm-core' ); ?></th><th><?php esc_html_e( 'Memory', 'psm-core' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $scripts as $path => $info ) : ?>
							<tr>
								<td class="psm-oc-mono"><?php echo esc_html( (string) $path ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $info['hits'] ?? 0 ) ); ?></td>
								<td><?php echo esc_html( self::format_bytes( $info['memory_consumption'] ?? 0 ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<script>
						(function(){
							var input = document.getElementById('psm-oc-script-filter');
							var rows = document.querySelectorAll('#psm-oc-scripts-table tbody tr');
							if (!input) return;
							input.addEventListener('input', function(){
								var q = input.value.toLowerCase().trim();
								rows.forEach(function(tr){
									tr.style.display = !q || tr.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
								});
							});
						})();
					</script>
				<?php elseif ( $active_tab === 'config' ) :
					$directives = is_array( $config['directives'] ?? null ) ? $config['directives'] : [];
					?>
					<table class="psm-oc-table">
						<thead><tr><th><?php esc_html_e( 'Directive', 'psm-core' ); ?></th><th><?php esc_html_e( 'Value', 'psm-core' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( $directives as $key => $val ) : ?>
							<tr>
								<td class="psm-oc-mono"><?php echo esc_html( (string) $key ); ?></td>
								<td class="psm-oc-mono"><?php echo esc_html( is_bool( $val ) ? ( $val ? 'true' : 'false' ) : (string) $val ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	PSM_OPcache_Dashboard::init();
}
