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
				.psm-oc { max-width: 1120px; margin: 16px 0 32px; color: var(--psm-text, #c9d1d9); }
				.psm-oc-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
				.psm-oc-head h1 { margin: 0 0 6px; padding: 0; color: var(--psm-text-strong, #f0f4f8); font-size: 22px; font-weight: 600; line-height: 1.3; }
				.psm-oc-subhead { margin: 0; max-width: 72ch; font-size: 13px; color: var(--psm-text-muted, #9eb0bc); }
				.psm-oc-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
				.psm-oc-tabs {
					display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; margin-bottom: 20px;
					background: var(--psm-bg-surface, #171d26);
					border: 1px solid var(--psm-border, #242e3b);
					border-radius: 8px;
				}
				.psm-oc-tabs a {
					padding: 7px 14px; border-radius: 6px; text-decoration: none;
					color: var(--psm-text-muted, #9eb0bc); font-size: 13px; font-weight: 600;
					transition: background-color 0.15s ease, color 0.15s ease;
				}
				.psm-oc-tabs a:hover { color: var(--psm-text-strong, #f0f4f8); background: var(--psm-bg-elevated, #1d2530); }
				.psm-oc-tabs a.is-active { color: var(--psm-text-strong, #f0f4f8); background: var(--psm-bg-elevated, #1d2530); box-shadow: inset 0 -2px 0 var(--psm-accent, #38bdf8); }

				.psm-oc-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px; margin-bottom: 20px; }
				.psm-oc-card {
					padding: 16px 18px;
					background: var(--psm-bg-surface, #171d26);
					border: 1px solid var(--psm-border, #242e3b);
					border-radius: 8px;
					display: flex; flex-direction: column; gap: 4px;
				}
				.psm-oc-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--psm-text-muted, #9eb0bc); }
				.psm-oc-value { font-size: 26px; font-weight: 700; line-height: 1.2; color: var(--psm-text-strong, #f0f4f8); font-variant-numeric: tabular-nums; }
				.psm-oc-sub { font-size: 12px; color: var(--psm-text-muted, #9eb0bc); font-variant-numeric: tabular-nums; }
				.psm-oc-bar { height: 7px; border-radius: 999px; background: rgba(255,255,255,.08); overflow: hidden; margin-top: 8px; }
				.psm-oc-bar > span { display: block; height: 100%; background: var(--psm-accent, #38bdf8); border-radius: 999px; }
				.psm-oc-bar > span.is-warn { background: var(--psm-warning, #ffb300); }

				.psm-oc-section-title { margin: 20px 0 10px; font-size: 14px; font-weight: 600; color: var(--psm-text-strong, #f0f4f8); }
				.psm-oc-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; }
				.psm-oc-count { font-size: 12px; color: var(--psm-text-muted, #9eb0bc); font-variant-numeric: tabular-nums; }
				.psm-oc-filter {
					width: 100%; max-width: 360px; padding: 6px 12px;
					background: var(--psm-bg-surface, #171d26);
					border: 1px solid var(--psm-border, #242e3b);
					border-radius: 6px; color: var(--psm-text-strong, #f0f4f8);
				}

				.psm-oc-table-wrap { overflow-x: auto; border: 1px solid var(--psm-border, #242e3b); border-radius: 8px; background: var(--psm-bg-surface, #171d26); }
				.psm-oc-table { width: 100%; border-collapse: collapse; }
				.psm-oc-table th, .psm-oc-table td { padding: 10px 14px; text-align: left; border-bottom: 1px solid var(--psm-border, #242e3b); font-size: 13px; vertical-align: middle; }
				.psm-oc-table th {
					font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em;
					color: var(--psm-text-muted, #9eb0bc);
					background: var(--psm-bg-elevated, #1d2530);
				}
				.psm-oc-table tbody tr:last-child td { border-bottom: 0; }
				.psm-oc-table tbody tr:nth-child(even) { background: rgba(255,255,255,.018); }
				.psm-oc-table tbody tr:hover { background: var(--psm-bg-elevated, #1d2530); }
				.psm-oc-table .is-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
				.psm-oc-mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; word-break: break-all; }
				.psm-oc-pill {
					display: inline-block; padding: 2px 8px; border-radius: 999px;
					font-size: 11px; font-weight: 600;
					background: var(--psm-bg-elevated, #1d2530);
					color: var(--psm-accent, #38bdf8);
				}
				.psm-oc-pill.is-off { color: var(--psm-text-muted, #9eb0bc); }
			</style>
			<div class="wrap psm-oc">
				<div class="psm-oc-head">
					<div>
						<h1><?php esc_html_e( 'OPcache Dashboard', 'psm-core' ); ?></h1>
						<p class="psm-oc-subhead"><?php esc_html_e( 'Monitor PHP bytecode cache efficiency, memory usage, cached scripts, and runtime directives.', 'psm-core' ); ?></p>
					</div>
					<div class="psm-oc-actions">
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pcore-dashboard' ) ); ?>">
							&larr; <?php esc_html_e( 'Back to Quick Actions', 'psm-core' ); ?>
						</a>
						<?php if ( $available && $status ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
								<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ACT ); ?>">
								<?php wp_nonce_field( self::NONCE_ACT ); ?>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Reset OPcache', 'psm-core' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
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
							<div class="psm-oc-bar"><span class="<?php echo $mem_pct >= 85 ? 'is-warn' : ''; ?>" style="width:<?php echo esc_attr( (string) $mem_pct ); ?>%"></span></div>
						</div>
						<div class="psm-oc-card">
							<div class="psm-oc-label"><?php esc_html_e( 'Interned Strings', 'psm-core' ); ?></div>
							<div class="psm-oc-value"><?php echo esc_html( $str_pct . '%' ); ?></div>
							<div class="psm-oc-sub"><?php echo esc_html( self::format_bytes( $str_used ) . ' / ' . self::format_bytes( $str_total ) ); ?></div>
							<div class="psm-oc-bar"><span class="<?php echo $str_pct >= 85 ? 'is-warn' : ''; ?>" style="width:<?php echo esc_attr( (string) $str_pct ); ?>%"></span></div>
						</div>
						<div class="psm-oc-card">
							<div class="psm-oc-label"><?php esc_html_e( 'Cached Scripts', 'psm-core' ); ?></div>
							<div class="psm-oc-value"><?php echo esc_html( number_format_i18n( $num_scripts ) ); ?></div>
							<div class="psm-oc-sub"><?php echo esc_html( 'Max: ' . number_format_i18n( $max_scripts ) . ' · PHP ' . PHP_VERSION ); ?></div>
						</div>
					</div>

					<h2 class="psm-oc-section-title"><?php esc_html_e( 'Runtime Summary', 'psm-core' ); ?></h2>
					<div class="psm-oc-table-wrap">
						<table class="psm-oc-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Metric', 'psm-core' ); ?></th>
									<th class="is-num"><?php esc_html_e( 'Value', 'psm-core' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<tr>
									<td><?php esc_html_e( 'Wasted Memory', 'psm-core' ); ?></td>
									<td class="is-num"><?php echo esc_html( self::format_bytes( $mem['wasted_memory'] ?? 0 ) . ' (' . round( (float) ( $mem['current_wasted_percentage'] ?? 0 ), 2 ) . '%)' ); ?></td>
								</tr>
								<tr>
									<td><?php esc_html_e( 'Free Memory', 'psm-core' ); ?></td>
									<td class="is-num"><?php echo esc_html( self::format_bytes( $mem['free_memory'] ?? 0 ) ); ?></td>
								</tr>
								<tr>
									<td><?php esc_html_e( 'OOM / Hash / Manual Restarts', 'psm-core' ); ?></td>
									<td class="is-num"><?php echo esc_html( number_format_i18n( $stats['oom_restarts'] ?? 0 ) . ' / ' . number_format_i18n( $stats['hash_restarts'] ?? 0 ) . ' / ' . number_format_i18n( $stats['manual_restarts'] ?? 0 ) ); ?></td>
								</tr>
								<tr>
									<td><?php esc_html_e( 'Cache Full', 'psm-core' ); ?></td>
									<td class="is-num">
										<?php $is_full = ! empty( $status['cache_full'] ); ?>
										<span class="psm-oc-pill <?php echo $is_full ? '' : 'is-off'; ?>"><?php echo esc_html( $is_full ? 'Yes' : 'No' ); ?></span>
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				<?php elseif ( $active_tab === 'scripts' ) :
					$scripts = is_array( $status['scripts'] ?? null ) ? $status['scripts'] : [];
					$total_scripts = count( $scripts );
					uasort( $scripts, static fn( $a, $b ) => ( $b['hits'] ?? 0 ) <=> ( $a['hits'] ?? 0 ) );
					$scripts = array_slice( $scripts, 0, 500, true );
					?>
					<div class="psm-oc-toolbar">
						<input type="search" class="psm-oc-filter" id="psm-oc-script-filter" placeholder="<?php esc_attr_e( 'Filter scripts…', 'psm-core' ); ?>">
						<span class="psm-oc-count" id="psm-oc-script-count">
							<?php echo esc_html( sprintf( __( 'Showing top %1$s of %2$s scripts', 'psm-core' ), number_format_i18n( count( $scripts ) ), number_format_i18n( $total_scripts ) ) ); ?>
						</span>
					</div>
					<div class="psm-oc-table-wrap">
						<table class="psm-oc-table" id="psm-oc-scripts-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Script', 'psm-core' ); ?></th>
									<th class="is-num"><?php esc_html_e( 'Hits', 'psm-core' ); ?></th>
									<th class="is-num"><?php esc_html_e( 'Memory', 'psm-core' ); ?></th>
								</tr>
							</thead>
							<tbody>
							<?php foreach ( $scripts as $path => $info ) : ?>
								<tr>
									<td class="psm-oc-mono"><?php echo esc_html( (string) $path ); ?></td>
									<td class="is-num"><?php echo esc_html( number_format_i18n( $info['hits'] ?? 0 ) ); ?></td>
									<td class="is-num"><?php echo esc_html( self::format_bytes( $info['memory_consumption'] ?? 0 ) ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<script>
						(function(){
							var input = document.getElementById('psm-oc-script-filter');
							var rows = document.querySelectorAll('#psm-oc-scripts-table tbody tr');
							var count = document.getElementById('psm-oc-script-count');
							var totalLabel = count ? count.textContent : '';
							if (!input) return;
							input.addEventListener('input', function(){
								var q = input.value.toLowerCase().trim();
								var shown = 0;
								rows.forEach(function(tr){
									var match = !q || tr.textContent.toLowerCase().indexOf(q) !== -1;
									tr.style.display = match ? '' : 'none';
									if (match) shown++;
								});
								if (count) {
									count.textContent = q ? (shown + ' matching script(s)') : totalLabel;
								}
							});
						})();
					</script>
				<?php elseif ( $active_tab === 'config' ) :
					$directives = is_array( $config['directives'] ?? null ) ? $config['directives'] : [];
					?>
					<div class="psm-oc-table-wrap">
						<table class="psm-oc-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Directive', 'psm-core' ); ?></th>
									<th class="is-num"><?php esc_html_e( 'Value', 'psm-core' ); ?></th>
								</tr>
							</thead>
							<tbody>
							<?php foreach ( $directives as $key => $val ) : ?>
								<tr>
									<td class="psm-oc-mono"><?php echo esc_html( (string) $key ); ?></td>
									<td class="is-num psm-oc-mono">
										<?php if ( is_bool( $val ) ) : ?>
											<span class="psm-oc-pill <?php echo $val ? '' : 'is-off'; ?>"><?php echo esc_html( $val ? 'true' : 'false' ); ?></span>
										<?php else : ?>
											<?php echo esc_html( (string) $val ); ?>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
			<?php
		}
	}

	PSM_OPcache_Dashboard::init();
}
