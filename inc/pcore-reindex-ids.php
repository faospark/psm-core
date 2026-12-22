<?php
/**
 * PSM Core - Safe Incremental Post & Page ID Re-indexer
 *
 * Re-indexes only `post` and `page` IDs into the lowest available unused IDs,
 * leaving `attachment`, `nav_menu_item`, `revision`, and other post types untouched
 * so embedded media (wp-image-*, galleries, ACF/SCF fields, icons) never break.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const PCORE_REINDEX_LOG_OPTION      = 'pcore_reindex_log';
const PCORE_REINDEX_ATT_LOG_OPTION  = 'pcore_reindex_att_log';
const PCORE_REINDEX_MISC_LOG_OPTION = 'pcore_reindex_misc_log';

/**
 * Register submenu under Quick Actions.
 */
add_action( 'admin_menu', function (): void {
	add_submenu_page(
		'pcore-dashboard',
		__( 'Reindex Post & Page IDs', 'psm-core' ),
		__( 'Reindex IDs', 'psm-core' ),
		'manage_options',
		'pcore-reindex-ids',
		'pcore_reindex_render_page'
	);
}, 25 );

/**
 * Build a collision-free dry-run plan for `post` and `page` IDs.
 *
 * Targets the lowest unused IDs starting from 1, skipping every ID currently
 * occupied by any other post type (attachments, menus, revisions, SCF, etc.)
 * as well as posts/pages that are already at or below their target slot.
 *
 * @return array{
 *     total_targets: int,
 *     total_moves: int,
 *     moves: array<int, array{old_id: int, new_id: int, post_type: string, post_title: string, post_status: string, meta_rows: int, term_rows: int, comment_rows: int, child_rows: int}>,
 *     content_link_hits: array<int, array{post_id: int, post_title: string, matches: string}>
 * }
 */
function pcore_reindex_build_plan(): array {
	global $wpdb;

	// All IDs currently occupied by non-target post types (never moved).
	$locked_rows = $wpdb->get_col(
		"SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ('post', 'page') ORDER BY ID ASC"
	);
	$locked = array_fill_keys( array_map( 'intval', (array) $locked_rows ), true );

	// All target post/page rows ordered by current ID.
	$targets = $wpdb->get_results(
		"SELECT ID, post_type, post_title, post_status FROM {$wpdb->posts}
		 WHERE post_type IN ('post', 'page')
		 ORDER BY ID ASC"
	);

	// Track IDs currently held by target rows too so we only pick strictly free IDs.
	$occupied = $locked;
	foreach ( (array) $targets as $row ) {
		$occupied[ (int) $row->ID ] = true;
	}

	$moves    = [];
	$next_id  = 1;
	$target_n = count( (array) $targets );

	foreach ( (array) $targets as $row ) {
		$old_id = (int) $row->ID;

		// Find the lowest strictly unused ID lower than old_id.
		while ( isset( $occupied[ $next_id ] ) && $next_id < $old_id ) {
			$next_id++;
		}

		if ( $next_id >= $old_id ) {
			continue;
		}

		$new_id = $next_id;
		// Reserve new_id and free old_id conceptually for later rows in this plan.
		$occupied[ $new_id ] = true;
		$next_id++;

		$meta_rows    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id = %d", $old_id ) );
		$term_rows    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE object_id = %d", $old_id ) );
		$comment_rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_post_ID = %d", $old_id ) );
		$child_rows   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_parent = %d", $old_id ) );

		$moves[] = [
			'old_id'       => $old_id,
			'new_id'       => $new_id,
			'post_type'    => (string) $row->post_type,
			'post_title'   => (string) ( $row->post_title ?: __( '(no title)', 'psm-core' ) ),
			'post_status'  => (string) $row->post_status,
			'meta_rows'    => $meta_rows,
			'term_rows'    => $term_rows,
			'comment_rows' => $comment_rows,
			'child_rows'   => $child_rows,
		];
	}

	// Scan post_content for hardcoded ?p=ID or ?page_id=ID query links.
	$link_rows = $wpdb->get_results(
		"SELECT ID, post_title, post_content FROM {$wpdb->posts}
		 WHERE post_type IN ('post', 'page')
		   AND (post_content LIKE '%?p=%' OR post_content LIKE '%page_id=%')
		 LIMIT 50"
	);
	$content_link_hits = [];
	foreach ( (array) $link_rows as $lr ) {
		if ( preg_match_all( '/\?(?:p|page_id)=\d+/', (string) $lr->post_content, $m ) ) {
			$content_link_hits[] = [
				'post_id'    => (int) $lr->ID,
				'post_title' => (string) ( $lr->post_title ?: __( '(no title)', 'psm-core' ) ),
				'matches'    => implode( ', ', array_unique( $m[0] ) ),
			];
		}
	}

	return [
		'total_targets'     => $target_n,
		'total_moves'       => count( $moves ),
		'moves'             => $moves,
		'content_link_hits' => $content_link_hits,
	];
}

/**
 * Safely move a single post/page ID from $old_id to a verified-unused $new_id.
 *
 * @return array{ok: bool, old_id: int, new_id: int, message: string}
 */
function pcore_reindex_move_single( int $old_id, int $new_id ): array {
	global $wpdb;

	if ( $old_id <= 0 || $new_id <= 0 || $old_id === $new_id ) {
		return [
			'ok'      => false,
			'old_id'  => $old_id,
			'new_id'  => $new_id,
			'message' => __( 'Invalid ID pair.', 'psm-core' ),
		];
	}

	$row = $wpdb->get_row(
		$wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE ID = %d", $old_id )
	);
	if ( ! $row || ! in_array( (string) $row->post_type, [ 'post', 'page' ], true ) ) {
		return [
			'ok'      => false,
			'old_id'  => $old_id,
			'new_id'  => $new_id,
			'message' => sprintf( __( 'Source ID %d is not a post or page.', 'psm-core' ), $old_id ),
		];
	}

	$exists = (int) $wpdb->get_var(
		$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID = %d", $new_id )
	);
	if ( $exists > 0 ) {
		return [
			'ok'      => false,
			'old_id'  => $old_id,
			'new_id'  => $new_id,
			'message' => sprintf( __( 'Target ID %d is already occupied — skipped.', 'psm-core' ), $new_id ),
		];
	}

	$wpdb->query( 'START TRANSACTION' );

	$ok = true;
	$ok = $ok && ( false !== $wpdb->update( $wpdb->posts, [ 'ID' => $new_id ], [ 'ID' => $old_id ], [ '%d' ], [ '%d' ] ) );
	$ok = $ok && ( false !== $wpdb->update( $wpdb->posts, [ 'post_parent' => $new_id ], [ 'post_parent' => $old_id ], [ '%d' ], [ '%d' ] ) );
	$ok = $ok && ( false !== $wpdb->update( $wpdb->postmeta, [ 'post_id' => $new_id ], [ 'post_id' => $old_id ], [ '%d' ], [ '%d' ] ) );
	$ok = $ok && ( false !== $wpdb->update( $wpdb->term_relationships, [ 'object_id' => $new_id ], [ 'object_id' => $old_id ], [ '%d' ], [ '%d' ] ) );
	$ok = $ok && ( false !== $wpdb->update( $wpdb->comments, [ 'comment_post_ID' => $new_id ], [ 'comment_post_ID' => $old_id ], [ '%d' ], [ '%d' ] ) );

	// Update nav menu item references pointing to this post/page.
	if ( $ok ) {
		$menu_items = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm1.post_id
				 FROM {$wpdb->postmeta} pm1
				 INNER JOIN {$wpdb->postmeta} pm2
				   ON pm1.post_id = pm2.post_id
				 WHERE pm1.meta_key = '_menu_item_object_id'
				   AND pm1.meta_value = %s
				   AND pm2.meta_key = '_menu_item_object'
				   AND pm2.meta_value IN ('post', 'page')",
				(string) $old_id
			)
		);
		foreach ( (array) $menu_items as $menu_post_id ) {
			$res = $wpdb->update(
				$wpdb->postmeta,
				[ 'meta_value' => (string) $new_id ],
				[ 'post_id' => (int) $menu_post_id, 'meta_key' => '_menu_item_object_id' ],
				[ '%s' ],
				[ '%d', '%s' ]
			);
			if ( false === $res ) {
				$ok = false;
				break;
			}
		}
	}

	if ( ! $ok ) {
		$wpdb->query( 'ROLLBACK' );
		return [
			'ok'      => false,
			'old_id'  => $old_id,
			'new_id'  => $new_id,
			'message' => sprintf( __( 'Database error moving %1$d → %2$d; rolled back.', 'psm-core' ), $old_id, $new_id ),
		];
	}

	$wpdb->query( 'COMMIT' );

	// Update core page options if they pointed to old_id.
	foreach ( [ 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy' ] as $opt ) {
		if ( (int) get_option( $opt, 0 ) === $old_id ) {
			update_option( $opt, $new_id );
		}
	}

	clean_post_cache( $old_id );
	clean_post_cache( $new_id );

	return [
		'ok'      => true,
		'old_id'  => $old_id,
		'new_id'  => $new_id,
		'message' => sprintf( __( 'Moved %1$d → %2$d', 'psm-core' ), $old_id, $new_id ),
	];
}

/**
 * AJAX: Return dry-run plan.
 */
add_action( 'wp_ajax_pcore_reindex_scan', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}
	wp_send_json_success( pcore_reindex_build_plan() );
} );

/**
 * AJAX: Execute a small batch of planned ID moves.
 */
add_action( 'wp_ajax_pcore_reindex_batch', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}

	if ( empty( $_POST['backup_confirmed'] ) || '1' !== $_POST['backup_confirmed'] ) {
		wp_send_json_error( [ 'message' => __( 'Please confirm you have a database backup first.', 'psm-core' ) ], 400 );
	}

	$raw_pairs = isset( $_POST['pairs'] ) ? wp_unslash( $_POST['pairs'] ) : '';
	$pairs     = json_decode( (string) $raw_pairs, true );
	if ( ! is_array( $pairs ) || empty( $pairs ) ) {
		wp_send_json_error( [ 'message' => __( 'No ID pairs provided.', 'psm-core' ) ], 400 );
	}

	$results = [];
	$log     = get_option( PCORE_REINDEX_LOG_OPTION, [] );
	if ( ! is_array( $log ) ) {
		$log = [];
	}

	foreach ( array_slice( $pairs, 0, 20 ) as $pair ) {
		$old_id = isset( $pair['old_id'] ) ? absint( $pair['old_id'] ) : 0;
		$new_id = isset( $pair['new_id'] ) ? absint( $pair['new_id'] ) : 0;
		$res    = pcore_reindex_move_single( $old_id, $new_id );
		$results[] = $res;
		if ( $res['ok'] ) {
			$log[ (string) $old_id ] = $new_id;
		}
	}

	update_option( PCORE_REINDEX_LOG_OPTION, $log, false );
	wp_send_json_success( [ 'results' => $results, 'logged_total' => count( $log ) ] );
} );

/**
 * Return protected backup directory path inside uploads.
 */
function pcore_reindex_backup_dir(): string {
	$uploads = wp_upload_dir();
	$dir     = trailingslashit( $uploads['basedir'] ) . 'pcore-reindex-backups';

	if ( ! is_dir( $dir ) ) {
		wp_mkdir_p( $dir );
		file_put_contents( trailingslashit( $dir ) . '.htaccess', "Deny from all\n" );
		file_put_contents( trailingslashit( $dir ) . 'index.php', "<?php // Silence is golden.\n" );
	}

	return $dir;
}

/**
 * AJAX: Save a pre-reindex JSON backup snapshot (ID map, options, menu item refs).
 */
add_action( 'wp_ajax_pcore_reindex_backup', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}

	global $wpdb;
	$plan = pcore_reindex_build_plan();

	$snapshot = [
		'created_at' => gmdate( 'c' ),
		'site_url'   => home_url( '/' ),
		'options'    => [
			'page_on_front'              => (int) get_option( 'page_on_front', 0 ),
			'page_for_posts'             => (int) get_option( 'page_for_posts', 0 ),
			'wp_page_for_privacy_policy' => (int) get_option( 'wp_page_for_privacy_policy', 0 ),
		],
		'menu_refs'  => $wpdb->get_results(
			"SELECT pm1.post_id, pm1.meta_value AS object_id, pm2.meta_value AS object_type
			 FROM {$wpdb->postmeta} pm1
			 INNER JOIN {$wpdb->postmeta} pm2 ON pm1.post_id = pm2.post_id
			 WHERE pm1.meta_key = '_menu_item_object_id'
			   AND pm2.meta_key = '_menu_item_object'
			   AND pm2.meta_value IN ('post', 'page')",
			ARRAY_A
		),
		'moves'      => $plan['moves'],
	];

	$dir      = pcore_reindex_backup_dir();
	$filename = 'reindex-backup-' . gmdate( 'Ymd-His' ) . '.json';
	$path     = trailingslashit( $dir ) . $filename;
	$written  = file_put_contents( $path, wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );

	if ( false === $written ) {
		wp_send_json_error( [ 'message' => __( 'Failed to write backup file.', 'psm-core' ) ], 500 );
	}

	update_option( 'pcore_reindex_last_backup', $filename, false );

	wp_send_json_success( [
		'filename' => $filename,
		'moves'    => count( $plan['moves'] ),
		'size'     => size_format( (int) $written ),
	] );
} );

/**
 * AJAX: Roll back moves stored in pcore_reindex_log in reverse order.
 */
add_action( 'wp_ajax_pcore_reindex_rollback', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}

	$log = get_option( PCORE_REINDEX_LOG_OPTION, [] );
	if ( ! is_array( $log ) || empty( $log ) ) {
		wp_send_json_error( [ 'message' => __( 'No logged moves found to restore.', 'psm-core' ) ], 400 );
	}

	// Process in reverse order so new_id -> old_id unwinds cleanly.
	$pairs     = array_reverse( $log, true );
	$batch     = array_slice( $pairs, 0, 20, true );
	$restored  = 0;
	$errors    = [];

	foreach ( $batch as $old_id_str => $new_id ) {
		$orig_id = absint( $old_id_str );
		$curr_id = absint( $new_id );
		$res     = pcore_reindex_move_single( $curr_id, $orig_id );
		if ( $res['ok'] ) {
			unset( $log[ $old_id_str ] );
			$restored++;
		} else {
			$errors[] = $res['message'];
		}
	}

	update_option( PCORE_REINDEX_LOG_OPTION, $log, false );
	wp_cache_flush();

	wp_send_json_success( [
		'restored'  => $restored,
		'remaining' => count( $log ),
		'errors'    => $errors,
	] );
} );

/**
 * AJAX: Permanently delete all rows of a single allowlisted junk post type via wp_delete_post().
 */
add_action( 'wp_ajax_pcore_reindex_cleanup', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}

	$allowed = [ 'activity', 'customize_changeset', 'revision', 'oembed_cache', 'bp-email', 'buddypress', 'seedprod' ];
	$type    = isset( $_POST['post_type'] ) ? sanitize_key( (string) wp_unslash( $_POST['post_type'] ) ) : '';
	if ( ! in_array( $type, $allowed, true ) ) {
		wp_send_json_error( [ 'message' => __( 'That post type is not eligible for cleanup.', 'psm-core' ) ], 400 );
	}

	global $wpdb;
	$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $type ) );
	$deleted = 0;

	foreach ( (array) $ids as $id ) {
		if ( wp_delete_post( (int) $id, true ) ) {
			$deleted++;
		}
	}

	wp_cache_flush();
	wp_send_json_success( [ 'post_type' => $type, 'deleted' => $deleted ] );
} );

/**
 * AJAX: Read-only scan of every place attachment IDs are referenced.
 */
add_action( 'wp_ajax_pcore_reindex_scan_attachments', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}

	global $wpdb;

	$att_stats = $wpdb->get_row(
		"SELECT COUNT(*) AS total,
		        SUM(CASE WHEN post_parent > 0 THEN 1 ELSE 0 END) AS attached,
		        SUM(CASE WHEN post_parent = 0 THEN 1 ELSE 0 END) AS unattached,
		        MIN(ID) AS min_id,
		        MAX(ID) AS max_id
		 FROM {$wpdb->posts}
		 WHERE post_type = 'attachment'"
	);

	$thumb_rows = (int) $wpdb->get_var(
		"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value != '' AND meta_value != '0'"
	);

	$site_icon   = (int) get_option( 'site_icon', 0 );
	$custom_logo = (int) get_theme_mod( 'custom_logo', 0 );

	$content_rows = $wpdb->get_results(
		"SELECT ID, post_content FROM {$wpdb->posts}
		 WHERE post_type IN ('post', 'page')
		   AND (
		     post_content LIKE '%wp-image-%'
		     OR post_content LIKE '%\"id\":%'
		     OR post_content LIKE '%\"ids\":[%'
		     OR post_content LIKE '%[gallery%'
		   )"
	);

	$wp_image_posts = 0;
	$wp_image_refs  = 0;
	$block_posts    = 0;
	$block_refs     = 0;
	$gallery_posts  = 0;
	$gallery_refs   = 0;

	foreach ( (array) $content_rows as $r ) {
		$c = (string) $r->post_content;

		if ( preg_match_all( '/\bwp-image-(\d+)\b/', $c, $m ) ) {
			$wp_image_posts++;
			$wp_image_refs += count( $m[1] );
		}
		if ( preg_match_all( '/<!--\s*wp:(?:image|gallery|cover|media-text|file|video|audio)\b[^>]*?"ids?":(\[[^\]]*\]|\d+)/', $c, $m ) ) {
			$block_posts++;
			$block_refs += count( $m[1] );
		}
		if ( preg_match_all( '/\[gallery\b[^\]]*\bids="([0-9,\s]+)"/', $c, $m ) ) {
			$gallery_posts++;
			foreach ( $m[1] as $csv ) {
				$gallery_refs += count( array_filter( array_map( 'trim', explode( ',', $csv ) ) ) );
			}
		}
	}

	// Count custom postmeta rows matching existing attachment IDs directly (excluding known core keys).
	$meta_key_rows = $wpdb->get_results(
		"SELECT pm.meta_key, COUNT(*) AS cnt
		 FROM {$wpdb->postmeta} pm
		 INNER JOIN {$wpdb->posts} p ON p.ID = CAST(pm.meta_value AS UNSIGNED)
		 WHERE p.post_type = 'attachment'
		   AND pm.meta_value REGEXP '^[0-9]+$'
		   AND pm.meta_key NOT IN ('_thumbnail_id', '_wp_attachment_metadata', '_wp_attached_file', '_edit_last', '_edit_lock', '_menu_item_object_id')
		 GROUP BY pm.meta_key
		 ORDER BY cnt DESC"
	);
	$acf_like_meta = 0;
	$meta_keys     = [];
	foreach ( (array) $meta_key_rows as $mk ) {
		$cnt           = (int) $mk->cnt;
		$acf_like_meta += $cnt;
		$meta_keys[]   = [
			'key'   => (string) $mk->meta_key,
			'count' => $cnt,
		];
	}

	wp_send_json_success( [
		'total'          => (int) ( $att_stats->total ?? 0 ),
		'attached'       => (int) ( $att_stats->attached ?? 0 ),
		'unattached'     => (int) ( $att_stats->unattached ?? 0 ),
		'min_id'         => (int) ( $att_stats->min_id ?? 0 ),
		'max_id'         => (int) ( $att_stats->max_id ?? 0 ),
		'thumbnail_rows' => $thumb_rows,
		'site_icon'      => $site_icon,
		'custom_logo'    => $custom_logo,
		'wp_image_posts' => $wp_image_posts,
		'wp_image_refs'  => $wp_image_refs,
		'block_posts'    => $block_posts,
		'block_refs'     => $block_refs,
		'gallery_posts'  => $gallery_posts,
		'gallery_refs'   => $gallery_refs,
		'custom_meta'    => $acf_like_meta,
		'meta_keys'      => $meta_keys,
	] );
} );

/**
 * Build a collision-free dry-run plan for `attachment` IDs.
 *
 * @return array{total_targets: int, total_moves: int, moves: array<int, array{old_id: int, new_id: int}>}
 */
function pcore_reindex_build_att_plan(): array {
	global $wpdb;

	$locked_rows = $wpdb->get_col(
		"SELECT ID FROM {$wpdb->posts} WHERE post_type != 'attachment' ORDER BY ID ASC"
	);
	$occupied = array_fill_keys( array_map( 'intval', (array) $locked_rows ), true );

	$targets = $wpdb->get_col(
		"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' ORDER BY ID ASC"
	);
	foreach ( (array) $targets as $id ) {
		$occupied[ (int) $id ] = true;
	}

	$moves   = [];
	$next_id = 1;

	foreach ( (array) $targets as $raw_id ) {
		$old_id = (int) $raw_id;
		while ( isset( $occupied[ $next_id ] ) && $next_id < $old_id ) {
			$next_id++;
		}
		if ( $next_id >= $old_id ) {
			continue;
		}

		$new_id              = $next_id;
		$occupied[ $new_id ] = true;
		$next_id++;

		$moves[] = [
			'old_id' => $old_id,
			'new_id' => $new_id,
		];
	}

	return [
		'total_targets' => count( (array) $targets ),
		'total_moves'   => count( $moves ),
		'moves'         => $moves,
	];
}

/**
 * Transactionally move a single attachment row ID from $old_id to a verified-unused $new_id.
 *
 * @return array{ok: bool, old_id: int, new_id: int, message: string}
 */
function pcore_reindex_move_single_att( int $old_id, int $new_id ): array {
	global $wpdb;

	if ( $old_id <= 0 || $new_id <= 0 || $old_id === $new_id ) {
		return [ 'ok' => false, 'old_id' => $old_id, 'new_id' => $new_id, 'message' => __( 'Invalid ID pair.', 'psm-core' ) ];
	}

	$row = $wpdb->get_row( $wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE ID = %d", $old_id ) );
	if ( ! $row || 'attachment' !== (string) $row->post_type ) {
		return [ 'ok' => false, 'old_id' => $old_id, 'new_id' => $new_id, 'message' => sprintf( __( 'Source ID %d is not an attachment.', 'psm-core' ), $old_id ) ];
	}

	$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID = %d", $new_id ) );
	if ( $exists > 0 ) {
		return [ 'ok' => false, 'old_id' => $old_id, 'new_id' => $new_id, 'message' => sprintf( __( 'Target ID %d is already occupied.', 'psm-core' ), $new_id ) ];
	}

	$wpdb->query( 'START TRANSACTION' );

	$ok = true;
	$ok = $ok && ( false !== $wpdb->update( $wpdb->posts, [ 'ID' => $new_id ], [ 'ID' => $old_id ], [ '%d' ], [ '%d' ] ) );
	$ok = $ok && ( false !== $wpdb->update( $wpdb->posts, [ 'post_parent' => $new_id ], [ 'post_parent' => $old_id ], [ '%d' ], [ '%d' ] ) );
	$ok = $ok && ( false !== $wpdb->update( $wpdb->postmeta, [ 'post_id' => $new_id ], [ 'post_id' => $old_id ], [ '%d' ], [ '%d' ] ) );
	$ok = $ok && ( false !== $wpdb->update( $wpdb->term_relationships, [ 'object_id' => $new_id ], [ 'object_id' => $old_id ], [ '%d' ], [ '%d' ] ) );
	$ok = $ok && ( false !== $wpdb->update( $wpdb->comments, [ 'comment_post_ID' => $new_id ], [ 'comment_post_ID' => $old_id ], [ '%d' ], [ '%d' ] ) );

	if ( ! $ok ) {
		$wpdb->query( 'ROLLBACK' );
		return [ 'ok' => false, 'old_id' => $old_id, 'new_id' => $new_id, 'message' => sprintf( __( 'DB error moving attachment %1$d → %2$d; rolled back.', 'psm-core' ), $old_id, $new_id ) ];
	}

	$wpdb->query( 'COMMIT' );
	clean_post_cache( $old_id );
	clean_post_cache( $new_id );

	return [ 'ok' => true, 'old_id' => $old_id, 'new_id' => $new_id, 'message' => sprintf( __( 'Moved attachment %1$d → %2$d', 'psm-core' ), $old_id, $new_id ) ];
}

/**
 * AJAX: Build attachment dry-run plan.
 */
add_action( 'wp_ajax_pcore_reindex_att_plan', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}
	wp_send_json_success( pcore_reindex_build_att_plan() );
} );

/**
 * AJAX: Move a batch of attachment IDs (up to 20).
 */
add_action( 'wp_ajax_pcore_reindex_att_batch', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}
	if ( empty( $_POST['backup_confirmed'] ) || '1' !== $_POST['backup_confirmed'] ) {
		wp_send_json_error( [ 'message' => __( 'Please confirm you have a database backup first.', 'psm-core' ) ], 400 );
	}

	$pairs = json_decode( (string) ( isset( $_POST['pairs'] ) ? wp_unslash( $_POST['pairs'] ) : '' ), true );
	if ( ! is_array( $pairs ) || empty( $pairs ) ) {
		wp_send_json_error( [ 'message' => __( 'No ID pairs provided.', 'psm-core' ) ], 400 );
	}

	$log = get_option( PCORE_REINDEX_ATT_LOG_OPTION, [] );
	if ( ! is_array( $log ) ) {
		$log = [];
	}

	$results = [];
	foreach ( array_slice( $pairs, 0, 20 ) as $pair ) {
		$old_id = isset( $pair['old_id'] ) ? absint( $pair['old_id'] ) : 0;
		$new_id = isset( $pair['new_id'] ) ? absint( $pair['new_id'] ) : 0;
		$res    = pcore_reindex_move_single_att( $old_id, $new_id );
		$results[] = $res;
		if ( $res['ok'] ) {
			$log[ (string) $old_id ] = $new_id;
		}
	}

	update_option( PCORE_REINDEX_ATT_LOG_OPTION, $log, false );
	wp_send_json_success( [ 'results' => $results, 'logged_total' => count( $log ) ] );
} );

/**
 * AJAX: Single-pass update of all allowlisted attachment references from pcore_reindex_att_log.
 */
add_action( 'wp_ajax_pcore_reindex_att_remap', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}

	$map = get_option( PCORE_REINDEX_ATT_LOG_OPTION, [] );
	if ( ! is_array( $map ) || empty( $map ) ) {
		wp_send_json_error( [ 'message' => __( 'No attachment move log found.', 'psm-core' ) ], 400 );
	}

	global $wpdb;

	$updated_meta    = 0;
	$updated_options = 0;
	$updated_posts   = 0;

	// 1. Core options: site_icon & custom_logo theme mod.
	$site_icon = (string) get_option( 'site_icon', '0' );
	if ( isset( $map[ $site_icon ] ) ) {
		update_option( 'site_icon', (int) $map[ $site_icon ] );
		$updated_options++;
	}
	$custom_logo = (string) get_theme_mod( 'custom_logo', 0 );
	if ( isset( $map[ $custom_logo ] ) ) {
		set_theme_mod( 'custom_logo', (int) $map[ $custom_logo ] );
		$updated_options++;
	}

	// 2. Allowlisted postmeta keys ONLY (single-pass read + update by meta_id).
	$meta_rows = $wpdb->get_results(
		"SELECT meta_id, meta_value FROM {$wpdb->postmeta}
		 WHERE meta_key IN ('_thumbnail_id', '_yoast_wpseo_opengraph-image-id', '_yoast_wpseo_twitter-image-id')
		   AND meta_value REGEXP '^[0-9]+$'"
	);
	foreach ( (array) $meta_rows as $mr ) {
		$val = (string) $mr->meta_value;
		if ( isset( $map[ $val ] ) ) {
			$wpdb->update(
				$wpdb->postmeta,
				[ 'meta_value' => (string) $map[ $val ] ],
				[ 'meta_id' => (int) $mr->meta_id ],
				[ '%s' ],
				[ '%d' ]
			);
			$updated_meta++;
		}
	}

	// 3. Single-pass post_content remap for wp-image-ID and [gallery ids="..."].
	$content_rows = $wpdb->get_results(
		"SELECT ID, post_content FROM {$wpdb->posts}
		 WHERE post_type IN ('post', 'page')
		   AND (post_content LIKE '%wp-image-%' OR post_content LIKE '%[gallery%')"
	);
	foreach ( (array) $content_rows as $cr ) {
		$orig = (string) $cr->post_content;
		$new  = preg_replace_callback(
			'/\bwp-image-(\d+)\b/',
			static function ( array $m ) use ( $map ): string {
				return isset( $map[ $m[1] ] ) ? 'wp-image-' . $map[ $m[1] ] : $m[0];
			},
			$orig
		);
		$new  = preg_replace_callback(
			'/(\[gallery\b[^\]]*\bids=")([0-9,\s]+)(")/',
			static function ( array $m ) use ( $map ): string {
				$ids = array_map(
					static function ( string $raw ) use ( $map ): string {
						$id = trim( $raw );
						return isset( $map[ $id ] ) ? (string) $map[ $id ] : $id;
					},
					explode( ',', $m[2] )
				);
				return $m[1] . implode( ',', $ids ) . $m[3];
			},
			(string) $new
		);

		if ( $new !== $orig ) {
			$wpdb->update( $wpdb->posts, [ 'post_content' => $new ], [ 'ID' => (int) $cr->ID ], [ '%s' ], [ '%d' ] );
			clean_post_cache( (int) $cr->ID );
			$updated_posts++;
		}
	}

	wp_cache_flush();

	wp_send_json_success( [
		'updated_options' => $updated_options,
		'updated_meta'    => $updated_meta,
		'updated_posts'   => $updated_posts,
	] );
} );

/**
 * AJAX: Safely reindex remaining config/menu post types in one transactional pass.
 * Handles _menu_item_menu_item_parent and custom_css_post_id theme mod.
 */
add_action( 'wp_ajax_pcore_reindex_misc', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}
	if ( empty( $_POST['backup_confirmed'] ) || '1' !== $_POST['backup_confirmed'] ) {
		wp_send_json_error( [ 'message' => __( 'Please confirm you have a database backup first.', 'psm-core' ) ], 400 );
	}

	global $wpdb;
	$allowed_types = [ 'nav_menu_item', 'simple_link', 'custom_css', 'wp_global_styles', 'wp_navigation' ];
	$placeholders  = implode( ',', array_fill( 0, count( $allowed_types ), '%s' ) );

	$locked_rows = $wpdb->get_col(
		$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ({$placeholders}) ORDER BY ID ASC", ...$allowed_types )
	);
	$occupied = array_fill_keys( array_map( 'intval', (array) $locked_rows ), true );

	$targets = $wpdb->get_results(
		$wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE post_type IN ({$placeholders}) ORDER BY ID ASC", ...$allowed_types )
	);
	foreach ( (array) $targets as $row ) {
		$occupied[ (int) $row->ID ] = true;
	}

	$moves   = [];
	$next_id = 1;
	foreach ( (array) $targets as $row ) {
		$old_id = (int) $row->ID;
		while ( isset( $occupied[ $next_id ] ) && $next_id < $old_id ) {
			$next_id++;
		}
		if ( $next_id >= $old_id ) {
			continue;
		}
		$new_id              = $next_id;
		$occupied[ $new_id ] = true;
		$next_id++;
		$moves[ (string) $old_id ] = $new_id;
	}

	if ( empty( $moves ) ) {
		wp_send_json_success( [
			'moved'                => 0,
			'menu_parents_updated' => 0,
			'theme_mods_updated'   => 0,
			'new_max_id'           => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
		] );
	}

	$moved = 0;
	$log   = get_option( PCORE_REINDEX_MISC_LOG_OPTION, [] );
	if ( ! is_array( $log ) ) {
		$log = [];
	}

	foreach ( $moves as $old_id_str => $new_id ) {
		$old_id = (int) $old_id_str;
		$wpdb->query( 'START TRANSACTION' );
		$ok = true;
		$ok = $ok && ( false !== $wpdb->update( $wpdb->posts, [ 'ID' => $new_id ], [ 'ID' => $old_id ], [ '%d' ], [ '%d' ] ) );
		$ok = $ok && ( false !== $wpdb->update( $wpdb->posts, [ 'post_parent' => $new_id ], [ 'post_parent' => $old_id ], [ '%d' ], [ '%d' ] ) );
		$ok = $ok && ( false !== $wpdb->update( $wpdb->postmeta, [ 'post_id' => $new_id ], [ 'post_id' => $old_id ], [ '%d' ], [ '%d' ] ) );
		$ok = $ok && ( false !== $wpdb->update( $wpdb->term_relationships, [ 'object_id' => $new_id ], [ 'object_id' => $old_id ], [ '%d' ], [ '%d' ] ) );
		$ok = $ok && ( false !== $wpdb->update( $wpdb->comments, [ 'comment_post_ID' => $new_id ], [ 'comment_post_ID' => $old_id ], [ '%d' ], [ '%d' ] ) );

		if ( ! $ok ) {
			$wpdb->query( 'ROLLBACK' );
			continue;
		}
		$wpdb->query( 'COMMIT' );
		$log[ (string) $old_id ] = $new_id;
		$moved++;
		clean_post_cache( $old_id );
		clean_post_cache( $new_id );
	}

	// Single-pass update of _menu_item_menu_item_parent meta values.
	$menu_parents_updated = 0;
	$parent_rows          = $wpdb->get_results(
		"SELECT meta_id, meta_value FROM {$wpdb->postmeta}
		 WHERE meta_key = '_menu_item_menu_item_parent'
		   AND meta_value != '' AND meta_value != '0'"
	);
	foreach ( (array) $parent_rows as $pr ) {
		$val = (string) $pr->meta_value;
		if ( isset( $moves[ $val ] ) ) {
			$wpdb->update(
				$wpdb->postmeta,
				[ 'meta_value' => (string) $moves[ $val ] ],
				[ 'meta_id' => (int) $pr->meta_id ],
				[ '%s' ],
				[ '%d' ]
			);
			$menu_parents_updated++;
		}
	}

	// Update custom_css_post_id theme mod if moved.
	$theme_mods_updated = 0;
	$css_post_id        = (string) get_theme_mod( 'custom_css_post_id', 0 );
	if ( isset( $moves[ $css_post_id ] ) ) {
		set_theme_mod( 'custom_css_post_id', (int) $moves[ $css_post_id ] );
		$theme_mods_updated++;
	}

	update_option( PCORE_REINDEX_MISC_LOG_OPTION, $log, false );
	wp_cache_flush();

	wp_send_json_success( [
		'moved'                => $moved,
		'menu_parents_updated' => $menu_parents_updated,
		'theme_mods_updated'   => $theme_mods_updated,
		'new_max_id'           => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
	] );
} );

/**
 * AJAX: Reset AUTO_INCREMENT on wp_posts to MAX(ID) + 1 and flush caches.
 */
add_action( 'wp_ajax_pcore_reindex_finalize', function (): void {
	check_ajax_referer( 'pcore_reindex_nonce', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( [ 'message' => __( 'Permission denied.', 'psm-core' ) ], 403 );
	}

	global $wpdb;
	$max_id = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
	$next   = max( 1, $max_id + 1 );
	$wpdb->query( "ALTER TABLE {$wpdb->posts} AUTO_INCREMENT = {$next}" );
	wp_cache_flush();

	wp_send_json_success( [ 'next_id' => $next ] );
} );

/**
 * Render Quick Actions -> Reindex IDs page using the standard flat <div class="wrap">.
 */
function pcore_reindex_render_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	global $wpdb;
	$nonce      = wp_create_nonce( 'pcore_reindex_nonce' );
	$ajax_url   = admin_url( 'admin-ajax.php' );
	$logged     = get_option( PCORE_REINDEX_LOG_OPTION, [] );
	$logged_cnt = is_array( $logged ) ? count( $logged ) : 0;
	$breakdown  = $wpdb->get_results(
		"SELECT post_type, COUNT(*) AS cnt, MIN(ID) AS min_id, MAX(ID) AS max_id
		 FROM {$wpdb->posts}
		 GROUP BY post_type
		 ORDER BY max_id DESC"
	);
	$stat_total = 0;
	$stat_max   = 0;
	$stat_pp    = 0;
	$stat_att   = 0;
	foreach ( (array) $breakdown as $b ) {
		$cnt        = (int) $b->cnt;
		$max_id     = (int) $b->max_id;
		$pt         = (string) $b->post_type;
		$stat_total += $cnt;
		if ( $max_id > $stat_max ) {
			$stat_max = $max_id;
		}
		if ( $pt === 'post' || $pt === 'page' ) {
			$stat_pp += $cnt;
		} elseif ( $pt === 'attachment' ) {
			$stat_att += $cnt;
		}
	}
	?>
	<style>
		.pcore-reindex { max-width: 1120px; margin: 16px 0 32px; color: var(--psm-text, #c9d1d9); }
		.pcore-reindex-head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
		.pcore-reindex-head h1 { margin: 0 0 6px; padding: 0; font-size: 22px; font-weight: 600; color: var(--psm-text-strong, #f0f4f8); line-height: 1.3; }
		.pcore-reindex-sub { margin: 0; max-width: 72ch; font-size: 13px; color: var(--psm-text-muted, #9eb0bc); }
		.pcore-reindex h2 { margin: 24px 0 10px; font-size: 15px; font-weight: 600; color: var(--psm-text-strong, #f0f4f8); }
		.pcore-reindex h3 { margin: 16px 0 8px; font-size: 13px; font-weight: 600; color: var(--psm-text, #c9d1d9); }

		.pcore-reindex-guide {
			padding: 14px 18px; margin-bottom: 16px;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-left: 3px solid var(--psm-accent, #38bdf8);
			border-radius: 8px;
			font-size: 13px; line-height: 1.5;
		}
		.pcore-reindex-guide h2 { margin: 0 0 8px; font-size: 14px; font-weight: 600; color: var(--psm-text-strong, #f0f4f8); }
		.pcore-reindex-guide ol { margin: 0 0 8px 18px; padding: 0; }
		.pcore-reindex-guide li { margin: 0 0 4px; color: var(--psm-text, #c9d1d9); }
		.pcore-reindex-guide p { margin: 0; font-size: 12px; color: var(--psm-text-muted, #9eb0bc); }

		.pcore-reindex-confirm {
			display: flex; flex-wrap: wrap; align-items: center; gap: 10px;
			padding: 12px 16px; margin-bottom: 16px;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-left: 3px solid var(--psm-warning, #ffb300);
			border-radius: 8px;
		}
		.pcore-reindex-confirm label { display: flex; align-items: center; gap: 8px; font-weight: 600; font-size: 13px; color: var(--psm-text-strong, #f0f4f8); cursor: pointer; }
		.pcore-reindex-confirm input[type="checkbox"] { margin: 0; }

		.pcore-reindex-stats {
			display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
			gap: 12px; margin: 0 0 20px;
		}
		.pcore-reindex-stat {
			padding: 14px 16px;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-radius: 8px;
		}
		.pcore-reindex-stat-label { font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--psm-text-muted, #9eb0bc); margin-bottom: 4px; }
		.pcore-reindex-stat-value { font-size: 22px; font-weight: 700; line-height: 1.2; color: var(--psm-text-strong, #f0f4f8); font-variant-numeric: tabular-nums; }

		.pcore-reindex table.widefat {
			width: 100%; border-radius: 8px; overflow: hidden;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			box-shadow: none;
		}
		.pcore-reindex table.widefat thead th {
			padding: 10px 14px; font-size: 12px; font-weight: 600;
			text-transform: uppercase; letter-spacing: .03em;
			color: var(--psm-text-muted, #9eb0bc);
			background: var(--psm-bg-elevated, #1d2530);
			border-bottom: 1px solid var(--psm-border, #242e3b);
		}
		.pcore-reindex table.widefat tbody td {
			padding: 12px 14px; vertical-align: middle; font-size: 13px;
			color: var(--psm-text, #c9d1d9);
			border-bottom: 1px solid var(--psm-border, #242e3b);
		}
		.pcore-reindex table.widefat tbody tr:last-child td { border-bottom: 0; }
		.pcore-reindex .is-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
		.pcore-reindex .is-center { text-align: center; white-space: nowrap; }

		.pcore-step-badge {
			display: inline-block; padding: 3px 8px; border-radius: 999px;
			font-size: 11px; font-weight: 700; letter-spacing: .03em; white-space: nowrap;
			background: var(--psm-bg-elevated, #1d2530);
			color: var(--psm-accent, #38bdf8);
		}
		.pcore-step-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
		.pcore-batch-field {
			display: inline-flex; align-items: center; gap: 6px;
			font-size: 12px; font-weight: 600; color: var(--psm-text-muted, #9eb0bc);
			white-space: nowrap;
		}
		.pcore-batch-field input.small-text { width: 58px; min-height: 30px; padding: 0 8px; text-align: center; margin: 0; }
		.pcore-protected-pill {
			display: inline-block; padding: 2px 8px; border-radius: 999px;
			font-size: 11px; font-weight: 600;
			background: var(--psm-bg-elevated, #1d2530);
			color: var(--psm-text-muted, #9eb0bc);
		}

		.pcore-reindex-status-bar {
			display: flex; flex-direction: column; gap: 6px;
			padding: 12px 16px; margin: 16px 0;
			background: var(--psm-bg-surface, #171d26);
			border: 1px solid var(--psm-border, #242e3b);
			border-radius: 8px;
		}
		.pcore-reindex-status-bar progress { width: 100%; height: 10px; border-radius: 999px; overflow: hidden; }
		.pcore-reindex-status-bar #pcoreReindexStatus { font-weight: 600; font-size: 13px; margin: 0; color: var(--psm-text-strong, #f0f4f8); }
		.pcore-reindex-status-bar #pcoreReindexStatus:empty { display: none; }
		.pcore-reindex-status-bar .description { margin: 0; font-size: 12px; color: var(--psm-text-muted, #9eb0bc); }
		#pcoreReindexResults { overflow-x: auto; }
	</style>

	<div class="wrap pcore-reindex">
		<div class="pcore-reindex-head">
			<div>
				<h1><?php esc_html_e( 'Reindex Post & Page IDs', 'psm-core' ); ?></h1>
				<p class="pcore-reindex-sub">
					<?php esc_html_e( 'Safely collapses gaps in post and page IDs using unused slots. Attachments, menus, revisions, and other post types are never moved so embedded images, galleries, and custom fields remain intact.', 'psm-core' ); ?>
				</p>
			</div>
			<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=pcore-dashboard' ) ); ?>">
				&larr; <?php esc_html_e( 'Back to Quick Actions', 'psm-core' ); ?>
			</a>
		</div>

		<div class="pcore-reindex-guide">
			<h2><?php esc_html_e( 'How to use this tool (follow in order)', 'psm-core' ); ?></h2>
			<ol>
				<li><strong><?php esc_html_e( 'Step 1 — Backup:', 'psm-core' ); ?></strong> <?php esc_html_e( 'Click "Backup Now" to save a JSON snapshot. This automatically unlocks Steps 2–4. Also make a full database backup before changing a live site.', 'psm-core' ); ?></li>
				<li><strong><?php esc_html_e( 'Step 2 — Posts & Pages:', 'psm-core' ); ?></strong> <?php esc_html_e( 'Click "Dry-Run Scan" to preview planned ID changes, then click "Run Reindex". Use "Pause" anytime or "Rollback (20)" to undo recent moves.', 'psm-core' ); ?></li>
				<li><strong><?php esc_html_e( 'Step 3 — Attachments (optional):', 'psm-core' ); ?></strong> <?php esc_html_e( 'Click "Scan References" to inspect media ID usage, then "Reindex Attachments" to move and remap them.', 'psm-core' ); ?></li>
				<li><strong><?php esc_html_e( 'Step 4 — Config & Menus (optional):', 'psm-core' ); ?></strong> <?php esc_html_e( 'Click "Reindex Config & Menus" to compact menu items, custom CSS, global styles, and navigation IDs.', 'psm-core' ); ?></li>
				<li><strong><?php esc_html_e( 'Step 5 — Finish:', 'psm-core' ); ?></strong> <?php esc_html_e( 'Click "Reset AUTO_INCREMENT" so new posts start at MAX(ID) + 1 and caches are flushed.', 'psm-core' ); ?></li>
			</ol>
			<p><?php esc_html_e( 'Tip: Check the ID Breakdown table below first — removing unused junk rows (like revisions or activity) before Step 2 frees up lower ID slots.', 'psm-core' ); ?></p>
		</div>

		<div class="pcore-reindex-confirm">
			<label for="pcoreReindexBackupConfirm">
				<input type="checkbox" id="pcoreReindexBackupConfirm">
				<?php esc_html_e( 'I have a fresh database backup (required to run steps 2–4)', 'psm-core' ); ?>
			</label>
		</div>

		<div class="pcore-reindex-stats">
			<div class="pcore-reindex-stat">
				<div class="pcore-reindex-stat-label"><?php esc_html_e( 'Total Rows', 'psm-core' ); ?></div>
				<div class="pcore-reindex-stat-value"><?php echo esc_html( number_format_i18n( $stat_total ) ); ?></div>
			</div>
			<div class="pcore-reindex-stat">
				<div class="pcore-reindex-stat-label"><?php esc_html_e( 'Highest ID (MAX)', 'psm-core' ); ?></div>
				<div class="pcore-reindex-stat-value"><?php echo esc_html( number_format_i18n( $stat_max ) ); ?></div>
			</div>
			<div class="pcore-reindex-stat">
				<div class="pcore-reindex-stat-label"><?php esc_html_e( 'Posts & Pages', 'psm-core' ); ?></div>
				<div class="pcore-reindex-stat-value"><?php echo esc_html( number_format_i18n( $stat_pp ) ); ?></div>
			</div>
			<div class="pcore-reindex-stat">
				<div class="pcore-reindex-stat-label"><?php esc_html_e( 'Attachments', 'psm-core' ); ?></div>
				<div class="pcore-reindex-stat-value"><?php echo esc_html( number_format_i18n( $stat_att ) ); ?></div>
			</div>
			<div class="pcore-reindex-stat">
				<div class="pcore-reindex-stat-label"><?php esc_html_e( 'Logged Moves', 'psm-core' ); ?></div>
				<div class="pcore-reindex-stat-value"><?php echo esc_html( number_format_i18n( $logged_cnt ) ); ?></div>
			</div>
		</div>

		<table class="widefat striped">
			<thead>
				<tr>
					<th style="width:92px;"><?php esc_html_e( 'Step', 'psm-core' ); ?></th>
					<th><?php esc_html_e( 'What it does', 'psm-core' ); ?></th>
					<th style="width:520px;"><?php esc_html_e( 'Action', 'psm-core' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><span class="pcore-step-badge"><?php esc_html_e( 'Step 1', 'psm-core' ); ?></span></td>
					<td><?php esc_html_e( 'Save a protected JSON snapshot before making any changes.', 'psm-core' ); ?></td>
					<td>
						<div class="pcore-step-actions">
							<button type="button" class="button" id="pcoreReindexBackupBtn">
								<?php esc_html_e( 'Backup Now', 'psm-core' ); ?>
							</button>
						</div>
					</td>
				</tr>
				<tr>
					<td><span class="pcore-step-badge"><?php esc_html_e( 'Step 2', 'psm-core' ); ?></span></td>
					<td><?php esc_html_e( 'Preview and move post & page IDs into the lowest unused slots.', 'psm-core' ); ?></td>
					<td>
						<div class="pcore-step-actions">
							<button type="button" class="button button-primary" id="pcoreReindexScanBtn">
								<?php esc_html_e( 'Dry-Run Scan', 'psm-core' ); ?>
							</button>
							<label class="pcore-batch-field" for="pcoreReindexBatchSize">
								<?php esc_html_e( 'Batch', 'psm-core' ); ?>
								<input type="number" id="pcoreReindexBatchSize" value="5" min="1" max="20" class="small-text">
							</label>
							<button type="button" class="button button-primary" id="pcoreReindexRunBtn" disabled>
								<?php esc_html_e( 'Run Reindex', 'psm-core' ); ?>
							</button>
							<button type="button" class="button" id="pcoreReindexStopBtn" disabled>
								<?php esc_html_e( 'Pause', 'psm-core' ); ?>
							</button>
							<button type="button" class="button" id="pcoreReindexRollbackBtn" <?php disabled( 0 === $logged_cnt ); ?>>
								<?php esc_html_e( 'Rollback (20)', 'psm-core' ); ?>
							</button>
						</div>
					</td>
				</tr>
				<tr>
					<td><span class="pcore-step-badge"><?php esc_html_e( 'Step 3', 'psm-core' ); ?></span></td>
					<td><?php esc_html_e( 'Move attachment IDs and remap thumbnails, Yoast OG, site_icon, wp-image-*, and galleries.', 'psm-core' ); ?></td>
					<td>
						<div class="pcore-step-actions">
							<button type="button" class="button" id="pcoreReindexScanAttBtn">
								<?php esc_html_e( 'Scan References', 'psm-core' ); ?>
							</button>
							<button type="button" class="button button-primary" id="pcoreReindexAttRunBtn" disabled>
								<?php esc_html_e( 'Reindex Attachments', 'psm-core' ); ?>
							</button>
						</div>
					</td>
				</tr>
				<tr>
					<td><span class="pcore-step-badge"><?php esc_html_e( 'Step 4', 'psm-core' ); ?></span></td>
					<td><?php esc_html_e( 'Move nav_menu_item, simple_link, custom_css, wp_global_styles, and wp_navigation.', 'psm-core' ); ?></td>
					<td>
						<div class="pcore-step-actions">
							<button type="button" class="button button-primary" id="pcoreReindexMiscBtn" disabled>
								<?php esc_html_e( 'Reindex Config & Menus', 'psm-core' ); ?>
							</button>
						</div>
					</td>
				</tr>
				<tr>
					<td><span class="pcore-step-badge"><?php esc_html_e( 'Step 5', 'psm-core' ); ?></span></td>
					<td><?php esc_html_e( 'Set wp_posts AUTO_INCREMENT to MAX(ID) + 1 and flush caches.', 'psm-core' ); ?></td>
					<td>
						<div class="pcore-step-actions">
							<button type="button" class="button" id="pcoreReindexFinalizeBtn">
								<?php esc_html_e( 'Reset AUTO_INCREMENT', 'psm-core' ); ?>
							</button>
						</div>
					</td>
				</tr>
			</tbody>
		</table>

		<div class="pcore-reindex-status-bar">
			<progress id="pcoreReindexProgress" value="0" max="100" hidden></progress>
			<p id="pcoreReindexStatus" role="status" aria-live="polite"></p>
			<p class="description">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: count of logged reindexed IDs */
						__( 'Audit log entries stored in option %s: %d', 'psm-core' ),
						PCORE_REINDEX_LOG_OPTION,
						$logged_cnt
					)
				);
				?>
			</p>
		</div>

		<div id="pcoreReindexWarnings" hidden></div>
		<div id="pcoreReindexAttReport" hidden></div>

		<?php if ( ! empty( $breakdown ) ) :
			$cleanup_allowed = [ 'activity', 'customize_changeset', 'revision', 'oembed_cache', 'bp-email', 'buddypress', 'seedprod' ];
			?>
			<h2><?php esc_html_e( 'ID Breakdown by Post Type (Read-Only)', 'psm-core' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Post Type', 'psm-core' ); ?></th>
						<th class="is-num"><?php esc_html_e( 'Count', 'psm-core' ); ?></th>
						<th class="is-num"><?php esc_html_e( 'Min ID', 'psm-core' ); ?></th>
						<th class="is-num"><?php esc_html_e( 'Max ID', 'psm-core' ); ?></th>
						<th class="is-center" style="width:140px;"><?php esc_html_e( 'Cleanup', 'psm-core' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $breakdown as $b ) :
						$pt = (string) $b->post_type;
						?>
						<tr>
							<td><code><?php echo esc_html( $pt ); ?></code></td>
							<td class="is-num"><?php echo esc_html( number_format_i18n( (int) $b->cnt ) ); ?></td>
							<td class="is-num"><?php echo esc_html( number_format_i18n( (int) $b->min_id ) ); ?></td>
							<td class="is-num"><?php echo esc_html( number_format_i18n( (int) $b->max_id ) ); ?></td>
							<td class="is-center">
								<?php if ( in_array( $pt, $cleanup_allowed, true ) ) : ?>
									<button type="button" class="button button-small pcore-cleanup-btn" data-type="<?php echo esc_attr( $pt ); ?>" data-count="<?php echo esc_attr( (string) (int) $b->cnt ); ?>">
										<?php esc_html_e( 'Delete All', 'psm-core' ); ?>
									</button>
								<?php else : ?>
									<span class="pcore-protected-pill"><?php esc_html_e( 'Protected', 'psm-core' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<div id="pcoreReindexResults" hidden>
			<h2><?php esc_html_e( 'Planned Changes', 'psm-core' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Old ID', 'psm-core' ); ?></th>
						<th><?php esc_html_e( 'New ID', 'psm-core' ); ?></th>
						<th><?php esc_html_e( 'Type', 'psm-core' ); ?></th>
						<th><?php esc_html_e( 'Status', 'psm-core' ); ?></th>
						<th><?php esc_html_e( 'Title', 'psm-core' ); ?></th>
						<th><?php esc_html_e( 'Meta', 'psm-core' ); ?></th>
						<th><?php esc_html_e( 'Terms', 'psm-core' ); ?></th>
						<th><?php esc_html_e( 'Comments', 'psm-core' ); ?></th>
						<th><?php esc_html_e( 'Children', 'psm-core' ); ?></th>
						<th><?php esc_html_e( 'State', 'psm-core' ); ?></th>
					</tr>
				</thead>
				<tbody id="pcoreReindexTbody"></tbody>
			</table>
		</div>
	</div>

	<script>
	(function () {
		const ajaxUrl = <?php echo wp_json_encode( $ajax_url ); ?>;
		const nonce   = <?php echo wp_json_encode( $nonce ); ?>;

		const backupBtn   = document.getElementById('pcoreReindexBackupBtn');
		const scanBtn     = document.getElementById('pcoreReindexScanBtn');
		const runBtn      = document.getElementById('pcoreReindexRunBtn');
		const stopBtn     = document.getElementById('pcoreReindexStopBtn');
		const rollbackBtn = document.getElementById('pcoreReindexRollbackBtn');
		const finalizeBtn = document.getElementById('pcoreReindexFinalizeBtn');
		const scanAttBtn  = document.getElementById('pcoreReindexScanAttBtn');
		const runAttBtn   = document.getElementById('pcoreReindexAttRunBtn');
		const miscBtn     = document.getElementById('pcoreReindexMiscBtn');
		const attReportEl = document.getElementById('pcoreReindexAttReport');
		const backupChk   = document.getElementById('pcoreReindexBackupConfirm');
		const batchInput  = document.getElementById('pcoreReindexBatchSize');
		const progressEl  = document.getElementById('pcoreReindexProgress');
		const statusEl    = document.getElementById('pcoreReindexStatus');
		const warningsEl  = document.getElementById('pcoreReindexWarnings');
		const resultsEl   = document.getElementById('pcoreReindexResults');
		const tbody       = document.getElementById('pcoreReindexTbody');

		let plan    = [];
		let cursor  = 0;
		let running = false;
		let paused  = false;

		function updateRunEnabled() {
			runBtn.disabled = running || !backupChk.checked || cursor >= plan.length;
			if (runAttBtn) runAttBtn.disabled = running || !backupChk.checked;
			if (miscBtn) miscBtn.disabled = running || !backupChk.checked;
		}

		function setStatus(msg) {
			statusEl.textContent = msg;
		}

		function postAction(action, extra) {
			const body = new URLSearchParams(Object.assign({ action, nonce }, extra || {}));
			return fetch(ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			}).then(function (r) { return r.json(); });
		}

		backupChk.addEventListener('change', updateRunEnabled);

		backupBtn.addEventListener('click', function () {
			backupBtn.disabled = true;
			setStatus('Creating protected backup snapshot...');
			postAction('pcore_reindex_backup').then(function (res) {
				backupBtn.disabled = false;
				if (!res || !res.success) {
					setStatus((res && res.data && res.data.message) || 'Backup failed.');
					return;
				}
				backupChk.checked = true;
				updateRunEnabled();
				setStatus('Backup saved: ' + res.data.filename + ' (' + res.data.size + ', ' + res.data.moves + ' planned moves). Safe to scan & reindex.');
			}).catch(function () {
				backupBtn.disabled = false;
				setStatus('Network error during backup.');
			});
		});

		rollbackBtn.addEventListener('click', function () {
			if (!confirm('Restore the last batch of up to 20 reindexed IDs back to their original IDs?')) return;
			rollbackBtn.disabled = true;
			setStatus('Rolling back logged IDs...');
			postAction('pcore_reindex_rollback').then(function (res) {
				if (!res || !res.success) {
					rollbackBtn.disabled = false;
					setStatus((res && res.data && res.data.message) || 'Rollback failed.');
					return;
				}
				rollbackBtn.disabled = res.data.remaining === 0;
				const errText = (res.data.errors && res.data.errors.length) ? (' Errors: ' + res.data.errors.join('; ')) : '';
				setStatus('Restored ' + res.data.restored + ' ID(s). Remaining in log: ' + res.data.remaining + '.' + errText);
			}).catch(function () {
				rollbackBtn.disabled = false;
				setStatus('Network error during rollback.');
			});
		});

		scanBtn.addEventListener('click', function () {
			setStatus('Scanning posts and pages...');
			scanBtn.disabled = true;
			postAction('pcore_reindex_scan').then(function (res) {
				scanBtn.disabled = false;
				if (!res || !res.success) {
					setStatus((res && res.data && res.data.message) || 'Scan failed.');
					return;
				}

				const data = res.data;
				plan = data.moves || [];
				cursor = 0;

				tbody.textContent = '';
				plan.forEach(function (m, idx) {
					const tr = document.createElement('tr');
					tr.dataset.idx = String(idx);
					const cells = [
						m.old_id,
						m.new_id,
						m.post_type,
						m.post_status,
						m.post_title,
						m.meta_rows,
						m.term_rows,
						m.comment_rows,
						m.child_rows,
						'Pending'
					];
					cells.forEach(function (val) {
						const td = document.createElement('td');
						td.textContent = String(val);
						tr.appendChild(td);
					});
					tbody.appendChild(tr);
				});

				resultsEl.hidden = plan.length === 0;

				warningsEl.textContent = '';
				const hits = data.content_link_hits || [];
				if (hits.length > 0) {
					warningsEl.hidden = false;
					const box = document.createElement('div');
					box.className = 'notice notice-warning';
					const p = document.createElement('p');
					p.textContent = 'Found ' + hits.length + ' post(s)/page(s) containing hardcoded ?p= or ?page_id= links. Review those after reindexing.';
					box.appendChild(p);
					warningsEl.appendChild(box);
				} else {
					warningsEl.hidden = true;
				}

				progressEl.hidden = plan.length === 0;
				progressEl.max = Math.max(1, plan.length);
				progressEl.value = 0;

				setStatus('Found ' + data.total_targets + ' post/page items; ' + plan.length + ' can move to lower unused IDs.');
				updateRunEnabled();
			}).catch(function () {
				scanBtn.disabled = false;
				setStatus('Network error during scan.');
			});
		});

		function runNextBatch() {
			if (paused || cursor >= plan.length) {
				running = false;
				stopBtn.disabled = true;
				updateRunEnabled();
				if (cursor >= plan.length && plan.length > 0) {
					setStatus('Done! Processed ' + cursor + ' of ' + plan.length + ' items. Click "Reset AUTO_INCREMENT" to finish.');
				} else if (paused) {
					setStatus('Paused at ' + cursor + ' of ' + plan.length + '.');
				}
				return;
			}

			const size = Math.max(1, Math.min(20, parseInt(batchInput.value, 10) || 5));
			const slice = plan.slice(cursor, cursor + size);
			const pairs = slice.map(function (m) {
				return { old_id: m.old_id, new_id: m.new_id };
			});

			postAction('pcore_reindex_batch', {
				backup_confirmed: backupChk.checked ? '1' : '0',
				pairs: JSON.stringify(pairs)
			}).then(function (res) {
				if (!res || !res.success) {
					running = false;
					stopBtn.disabled = true;
					updateRunEnabled();
					setStatus((res && res.data && res.data.message) || 'Batch failed.');
					return;
				}

				const results = res.data.results || [];
				results.forEach(function (r, offset) {
					const row = tbody.querySelector('tr[data-idx="' + (cursor + offset) + '"]');
					if (row && row.lastElementChild) {
						row.lastElementChild.textContent = r.ok ? 'Done' : ('Error: ' + r.message);
					}
				});

				cursor += slice.length;
				progressEl.value = cursor;
				rollbackBtn.disabled = (res.data.logged_total || 0) === 0;
				setStatus('Processed ' + cursor + ' of ' + plan.length + ' (logged total: ' + res.data.logged_total + ')...');
				setTimeout(runNextBatch, 250);
			}).catch(function () {
				running = false;
				stopBtn.disabled = true;
				updateRunEnabled();
				setStatus('Network error during batch.');
			});
		}

		runBtn.addEventListener('click', function () {
			if (!backupChk.checked || cursor >= plan.length) return;
			running = true;
			paused = false;
			stopBtn.disabled = false;
			updateRunEnabled();
			setStatus('Starting batch execution...');
			runNextBatch();
		});

		stopBtn.addEventListener('click', function () {
			paused = true;
			stopBtn.disabled = true;
		});

		finalizeBtn.addEventListener('click', function () {
			setStatus('Resetting AUTO_INCREMENT...');
			postAction('pcore_reindex_finalize').then(function (res) {
				if (res && res.success) {
					setStatus('AUTO_INCREMENT reset. Next new ID will be ' + res.data.next_id + '.');
				} else {
					setStatus((res && res.data && res.data.message) || 'Failed to reset AUTO_INCREMENT.');
				}
			});
		});

		scanAttBtn.addEventListener('click', function () {
			scanAttBtn.disabled = true;
			setStatus('Scanning attachment references (read-only)...');
			postAction('pcore_reindex_scan_attachments').then(function (res) {
				scanAttBtn.disabled = false;
				if (!res || !res.success) {
					setStatus((res && res.data && res.data.message) || 'Attachment scan failed.');
					return;
				}
				const d = res.data;
				attReportEl.hidden = false;
				attReportEl.textContent = '';

				const h2 = document.createElement('h2');
				h2.textContent = 'Attachment Reference Scan (Read-Only)';
				attReportEl.appendChild(h2);

				const tbl = document.createElement('table');
				tbl.className = 'widefat striped';
				tbl.style.marginBottom = '18px';

				const tbodyAtt = document.createElement('tbody');
				const rows = [
					['Total attachments', d.total + ' (attached: ' + d.attached + ', unattached: ' + d.unattached + ')'],
					['Attachment ID range', d.min_id + ' – ' + d.max_id],
					['Featured images (_thumbnail_id)', d.thumbnail_rows + ' row(s)'],
					['site_icon option', d.site_icon ? ('ID ' + d.site_icon) : 'Not set'],
					['custom_logo theme mod', d.custom_logo ? ('ID ' + d.custom_logo) : 'Not set'],
					['wp-image-* in post_content', d.wp_image_refs + ' ref(s) across ' + d.wp_image_posts + ' post(s)/page(s)'],
					['Gutenberg media blocks', d.block_refs + ' ref(s) across ' + d.block_posts + ' post(s)/page(s)'],
					['[gallery ids="..."] shortcodes', d.gallery_refs + ' ref(s) across ' + d.gallery_posts + ' post(s)/page(s)'],
					['Other numeric postmeta matching attachment IDs', d.custom_meta + ' row(s)'],
				];
				rows.forEach(function (pair) {
					const tr = document.createElement('tr');
					const td1 = document.createElement('td');
					td1.textContent = pair[0];
					const td2 = document.createElement('td');
					td2.textContent = pair[1];
					tr.appendChild(td1);
					tr.appendChild(td2);
					tbodyAtt.appendChild(tr);
				});
				tbl.appendChild(tbodyAtt);
				attReportEl.appendChild(tbl);

				if (d.meta_keys && d.meta_keys.length) {
					const h3 = document.createElement('h3');
					h3.textContent = 'Distinct Numeric postmeta Keys Matching Attachment IDs';
					attReportEl.appendChild(h3);

					const mkTbl = document.createElement('table');
					mkTbl.className = 'widefat striped';
					mkTbl.style.marginBottom = '18px';
					const mkBody = document.createElement('tbody');
					d.meta_keys.forEach(function (mk) {
						const tr = document.createElement('tr');
						const td1 = document.createElement('td');
						const code = document.createElement('code');
						code.textContent = mk.key;
						td1.appendChild(code);
						const td2 = document.createElement('td');
						td2.textContent = mk.count + ' row(s)';
						tr.appendChild(td1);
						tr.appendChild(td2);
						mkBody.appendChild(tr);
					});
					mkTbl.appendChild(mkBody);
					attReportEl.appendChild(mkTbl);
				}

				setStatus('Attachment reference scan complete (no changes made).');
			}).catch(function () {
				scanAttBtn.disabled = false;
				setStatus('Network error during attachment scan.');
			});
		});

		runAttBtn.addEventListener('click', function () {
			if (!backupChk.checked) return;
			if (!confirm('Reindex all attachment IDs and single-pass remap _thumbnail_id, _yoast_wpseo_opengraph-image-id, site_icon, wp-image-*, and [gallery ids]?')) return;

			running = true;
			paused = false;
			stopBtn.disabled = false;
			updateRunEnabled();
			setStatus('Building attachment move plan...');

			postAction('pcore_reindex_att_plan').then(function (res) {
				if (!res || !res.success) {
					running = false;
					stopBtn.disabled = true;
					updateRunEnabled();
					setStatus((res && res.data && res.data.message) || 'Attachment plan failed.');
					return;
				}
				const attPlan = res.data.moves || [];
				if (!attPlan.length) {
					setStatus('No attachment moves needed. Running reference remap check...');
					return postAction('pcore_reindex_att_remap').then(function (rr) {
						running = false;
						stopBtn.disabled = true;
						updateRunEnabled();
						if (rr && rr.success) {
							setStatus('Remap complete: ' + rr.data.updated_options + ' option(s), ' + rr.data.updated_meta + ' meta row(s), ' + rr.data.updated_posts + ' post(s).');
						} else {
							setStatus((rr && rr.data && rr.data.message) || 'No attachment moves needed.');
						}
					});
				}

				progressEl.hidden = false;
				progressEl.max = attPlan.length;
				progressEl.value = 0;
				let attCursor = 0;

				function nextAttBatch() {
					if (paused || attCursor >= attPlan.length) {
						if (attCursor >= attPlan.length) {
							setStatus('All ' + attPlan.length + ' attachment rows moved. Running single-pass reference remap...');
							postAction('pcore_reindex_att_remap').then(function (rr) {
								running = false;
								stopBtn.disabled = true;
								updateRunEnabled();
								if (rr && rr.success) {
									setStatus('Done! Moved ' + attPlan.length + ' attachments. Remapped ' + rr.data.updated_options + ' option(s), ' + rr.data.updated_meta + ' meta row(s), ' + rr.data.updated_posts + ' post(s). Click "Reset AUTO_INCREMENT".');
								} else {
									setStatus((rr && rr.data && rr.data.message) || 'Remap failed.');
								}
							});
						} else {
							running = false;
							stopBtn.disabled = true;
							updateRunEnabled();
							setStatus('Paused attachment reindex at ' + attCursor + ' of ' + attPlan.length + '.');
						}
						return;
					}

					const slice = attPlan.slice(attCursor, attCursor + 20);
					postAction('pcore_reindex_att_batch', {
						backup_confirmed: '1',
						pairs: JSON.stringify(slice)
					}).then(function (br) {
						if (!br || !br.success) {
							running = false;
							stopBtn.disabled = true;
							updateRunEnabled();
							setStatus((br && br.data && br.data.message) || 'Attachment batch failed.');
							return;
						}
						attCursor += slice.length;
						progressEl.value = attCursor;
						setStatus('Moved ' + attCursor + ' of ' + attPlan.length + ' attachments...');
						setTimeout(nextAttBatch, 150);
					}).catch(function () {
						running = false;
						stopBtn.disabled = true;
						updateRunEnabled();
						setStatus('Network error during attachment batch.');
					});
				}

				nextAttBatch();
			}).catch(function () {
				running = false;
				stopBtn.disabled = true;
				updateRunEnabled();
				setStatus('Network error building attachment plan.');
			});
		});

		miscBtn.addEventListener('click', function () {
			if (!backupChk.checked) return;
			if (!confirm('Reindex nav_menu_item, simple_link, custom_css, wp_global_styles, and wp_navigation into the lowest unused IDs?')) return;
			running = true;
			updateRunEnabled();
			setStatus('Reindexing config and menu IDs...');
			postAction('pcore_reindex_misc', { backup_confirmed: '1' }).then(function (res) {
				running = false;
				updateRunEnabled();
				if (res && res.success) {
					setStatus('Done! Moved ' + res.data.moved + ' item(s). Updated ' + res.data.menu_parents_updated + ' menu parent ref(s) and ' + res.data.theme_mods_updated + ' theme mod(s). New MAX(ID): ' + res.data.new_max_id + '. Now click "5. Reset AUTO_INCREMENT".');
				} else {
					setStatus((res && res.data && res.data.message) || 'Config/menu reindex failed.');
				}
			}).catch(function () {
				running = false;
				updateRunEnabled();
				setStatus('Network error during config/menu reindex.');
			});
		});

		document.querySelectorAll('.pcore-cleanup-btn').forEach(function (btn) {
			btn.addEventListener('click', function () {
				const type = btn.dataset.type;
				const count = btn.dataset.count;
				if (!confirm('Permanently delete all ' + count + ' "' + type + '" rows and their metadata?')) return;
				btn.disabled = true;
				setStatus('Deleting ' + type + '...');
				postAction('pcore_reindex_cleanup', { post_type: type }).then(function (res) {
					if (res && res.success) {
						const tr = btn.closest('tr');
						if (tr) tr.remove();
						setStatus('Deleted ' + res.data.deleted + ' "' + res.data.post_type + '" row(s).');
					} else {
						btn.disabled = false;
						setStatus((res && res.data && res.data.message) || 'Cleanup failed.');
					}
				}).catch(function () {
					btn.disabled = false;
					setStatus('Network error during cleanup.');
				});
			});
		});
	})();
	</script>
	<?php
}
