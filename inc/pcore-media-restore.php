<?php
/**
 * Media Restore — scan uploads folder and re-register missing images in the Media Library.
 *
 * @package psm-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'pcore_media_restore_register_menu' );
add_action( 'wp_ajax_pcore_media_restore_scan_year', 'pcore_media_restore_ajax_scan_year' );
add_action( 'wp_ajax_pcore_media_restore_batch_import', 'pcore_media_restore_ajax_batch_import' );
add_action( 'wp_ajax_pcore_media_restore_batch_delete_webp', 'pcore_media_restore_ajax_batch_delete_webp' );
add_action( 'wp_ajax_pcore_media_restore_batch_delete_junk', 'pcore_media_restore_ajax_batch_delete_junk' );
add_action( 'wp_ajax_pcore_media_restore_batch_delete_duplicates', 'pcore_media_restore_ajax_batch_delete_duplicates' );

function pcore_media_restore_ajax_scan_year(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
	check_ajax_referer( 'pcore_media_scan_action', 'nonce' );

	$year = isset( $_POST['year'] ) ? sanitize_text_field( wp_unslash( $_POST['year'] ) ) : '';
	if ( ! preg_match( '/^\d{4}$/', $year ) ) {
		wp_send_json_error( array( 'message' => 'Invalid year.' ), 400 );
	}

	$row = array(
		'year'       => $year,
		'missing'    => count( pcore_media_restore_scan( $year ) ),
		'webp'       => count( pcore_media_restore_scan_dup_webp( $year ) ),
		'junk'       => count( pcore_media_restore_scan_junk( $year ) ),
		'duplicates' => count( pcore_media_restore_scan_possible_duplicates( $year ) ),
	);

	$summary          = get_transient( 'pcore_media_scan_summary' );
	$summary          = is_array( $summary ) ? $summary : array();
	$summary[ $year ] = $row;
	krsort( $summary );
	set_transient( 'pcore_media_scan_summary', $summary, 15 * MINUTE_IN_SECONDS );
	set_transient( 'pcore_media_scan_timestamp', time(), 15 * MINUTE_IN_SECONDS );

	wp_send_json_success( $row );
}

function pcore_media_restore_ajax_batch_import(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
	check_ajax_referer( 'pcore_media_restore_action', 'nonce' );

	$files = isset( $_POST['files'] ) && is_array( $_POST['files'] ) ? $_POST['files'] : array();
	$res   = pcore_media_restore_import_files( $files );
	wp_send_json_success( $res );
}

function pcore_media_restore_ajax_batch_delete_webp(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
	check_ajax_referer( 'pcore_dup_webp_action', 'nonce' );

	$files = isset( $_POST['files'] ) && is_array( $_POST['files'] ) ? $_POST['files'] : array();
	$res   = pcore_media_restore_delete_webp( $files );
	wp_send_json_success( $res );
}

function pcore_media_restore_ajax_batch_delete_junk(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
	check_ajax_referer( 'pcore_junk_action', 'nonce' );

	$files = isset( $_POST['files'] ) && is_array( $_POST['files'] ) ? $_POST['files'] : array();
	$res   = pcore_media_restore_delete_junk( $files );
	wp_send_json_success( $res );
}

function pcore_media_restore_ajax_batch_delete_duplicates(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
	check_ajax_referer( 'pcore_dups_action', 'nonce' );

	$ids = isset( $_POST['files'] ) && is_array( $_POST['files'] ) ? $_POST['files'] : array();
	$res = pcore_media_restore_delete_duplicates( $ids );
	delete_transient( 'pcore_media_scan_summary' );
	wp_send_json_success( $res );
}

function pcore_media_restore_register_menu(): void {
	add_submenu_page(
		'pcore-dashboard',
		__( 'Fix Media', 'psm-core' ),
		__( 'Fix Media', 'psm-core' ),
		'manage_options',
		'pcore-media-restore',
		'pcore_media_restore_render_page'
	);
}

/**
 * Scan uploads directory for image files missing from wp_postmeta (_wp_attached_file).
 *
 * @param string $subdir Optional relative subfolder (e.g. "2020/07").
 * @return array<int, array<string, mixed>>
 */
function pcore_media_restore_scan( string $subdir = '' ): array {
	global $wpdb;

	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );
	$baseurl    = untrailingslashit( $upload_dir['baseurl'] );

	$target = $basedir;
	$subdir = trim( str_replace( '\\', '/', $subdir ), '/' );
	if ( '' !== $subdir ) {
		if ( str_contains( $subdir, '..' ) ) {
			return array();
		}
		$candidate = realpath( $basedir . '/' . $subdir );
		if ( false === $candidate ) {
			return array();
		}
		$candidate = wp_normalize_path( $candidate );
		if ( ! str_starts_with( $candidate, $basedir . '/' ) && $candidate !== $basedir ) {
			return array();
		}
		$target = $candidate;
	}

	if ( ! is_dir( $target ) ) {
		return array();
	}

	$existing_rows = $wpdb->get_results(
		"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_wp_attached_file', '_wp_attachment_metadata')"
	);
	$by_post = array();
	foreach ( $existing_rows as $row ) {
		$by_post[ (int) $row->post_id ][ (string) $row->meta_key ] = (string) $row->meta_value;
	}

	$existing       = array();
	$basedir_prefix = trailingslashit( $basedir );
	foreach ( $by_post as $meta_map ) {
		$dir = '';
		if ( ! empty( $meta_map['_wp_attached_file'] ) ) {
			$rel = wp_normalize_path( $meta_map['_wp_attached_file'] );
			if ( str_starts_with( $rel, $basedir_prefix ) ) {
				$rel = substr( $rel, strlen( $basedir_prefix ) );
			}
			$rel = ltrim( $rel, '/' );
			if ( '' !== $rel ) {
				$existing[ $rel ] = true;
				$d                = dirname( $rel );
				$dir              = '.' === $d ? '' : $d;
			}
		}

		if ( ! empty( $meta_map['_wp_attachment_metadata'] ) ) {
			$meta = maybe_unserialize( $meta_map['_wp_attachment_metadata'] );
			if ( is_array( $meta ) ) {
				if ( ! empty( $meta['file'] ) ) {
					$mf = wp_normalize_path( (string) $meta['file'] );
					if ( str_starts_with( $mf, $basedir_prefix ) ) {
						$mf = substr( $mf, strlen( $basedir_prefix ) );
					}
					$mf = ltrim( $mf, '/' );
					if ( '' !== $mf ) {
						$existing[ $mf ] = true;
						if ( '' === $dir ) {
							$d   = dirname( $mf );
							$dir = '.' === $d ? '' : $d;
						}
					}
				}
				if ( ! empty( $meta['original_image'] ) ) {
					$orig = ltrim( wp_normalize_path( (string) $meta['original_image'] ), '/' );
					$existing[ ( '' !== $dir ? $dir . '/' : '' ) . $orig ] = true;
				}
				if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
					foreach ( $meta['sizes'] as $size_data ) {
						if ( is_array( $size_data ) && ! empty( $size_data['file'] ) ) {
							$sf = ltrim( wp_normalize_path( (string) $size_data['file'] ), '/' );
							$existing[ ( '' !== $dir ? $dir . '/' : '' ) . $sf ] = true;
						}
					}
				}
			}
		}
	}

	$allowed_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'svg' );
	$missing      = array();

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $iterator as $file ) {
		if ( ! $file->isFile() ) {
			continue;
		}
		$ext = strtolower( $file->getExtension() );
		if ( ! in_array( $ext, $allowed_exts, true ) ) {
			continue;
		}
		$filename = $file->getFilename();
		// Skip WordPress-generated resized thumbnails like foo-150x150.png and .bk. backup images
		if ( preg_match( '/-\d+x\d+\.(jpe?g|png|gif|webp|avif)$/i', $filename ) || preg_match( '/\.bk\./i', $filename ) ) {
			continue;
		}

		$full_path = wp_normalize_path( $file->getPathname() );
		$rel_path  = ltrim( substr( $full_path, strlen( $basedir ) ), '/' );

		// Only scan real YYYY/ upload folders — never import from backup/, cache/, or plugin folders.
		if ( ! preg_match( '#^\d{4}/#', $rel_path ) ) {
			continue;
		}

		if ( isset( $existing[ $rel_path ] ) ) {
			continue;
		}

		$missing[] = array(
			'rel_path' => $rel_path,
			'url'      => $baseurl . '/' . str_replace( '%2F', '/', rawurlencode( $rel_path ) ),
			'size'     => $file->getSize(),
			'mtime'    => $file->getMTime(),
			'ext'      => strtoupper( $ext ),
		);
	}

	usort(
		$missing,
		static function ( array $a, array $b ): int {
			return strcmp( $a['rel_path'], $b['rel_path'] );
		}
	);

	return $missing;
}

/**
 * Scan selected folder for .webp files that have a matching non-webp sibling in the same directory.
 * Matches both "image.webp" (sibling "image.jpg|png|...") and "image.jpg.webp" (sibling "image.jpg").
 *
 * @param string $subdir Relative subfolder (e.g. "2020").
 * @return array<int, array<string, mixed>>
 */
function pcore_media_restore_scan_dup_webp( string $subdir = '' ): array {
	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );

	$target = $basedir;
	$subdir = trim( str_replace( '\\', '/', $subdir ), '/' );
	if ( '' !== $subdir ) {
		if ( str_contains( $subdir, '..' ) ) {
			return array();
		}
		$candidate = realpath( $basedir . '/' . $subdir );
		if ( false === $candidate ) {
			return array();
		}
		$candidate = wp_normalize_path( $candidate );
		if ( ! str_starts_with( $candidate, $basedir . '/' ) && $candidate !== $basedir ) {
			return array();
		}
		$target = $candidate;
	}

	if ( ! is_dir( $target ) ) {
		return array();
	}

	$sibling_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'avif' );
	$duplicates   = array();

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $iterator as $file ) {
		if ( ! $file->isFile() ) {
			continue;
		}
		if ( 'webp' !== strtolower( $file->getExtension() ) ) {
			continue;
		}

		$full_path = wp_normalize_path( $file->getPathname() );
		$dir       = dirname( $full_path );
		$filename  = $file->getFilename();
		$stem      = substr( $filename, 0, -5 ); // strip ".webp"

		$matched_sibling = '';
		// Case 1: "image.jpg.webp" -> sibling "image.jpg"
		if ( file_exists( $dir . '/' . $stem ) && is_file( $dir . '/' . $stem ) ) {
			$matched_sibling = $stem;
		} else {
			// Case 2: "image.webp" -> sibling "image.jpg|png|..."
			foreach ( $sibling_exts as $ext ) {
				if ( file_exists( $dir . '/' . $stem . '.' . $ext ) ) {
					$matched_sibling = $stem . '.' . $ext;
					break;
				}
				$upper = strtoupper( $ext );
				if ( file_exists( $dir . '/' . $stem . '.' . $upper ) ) {
					$matched_sibling = $stem . '.' . $upper;
					break;
				}
			}
		}

		if ( '' === $matched_sibling ) {
			continue;
		}

		$rel_path     = ltrim( substr( $full_path, strlen( $basedir ) ), '/' );
		$duplicates[] = array(
			'rel_path' => $rel_path,
			'sibling'  => $matched_sibling,
			'size'     => $file->getSize(),
		);
	}

	usort(
		$duplicates,
		static function ( array $a, array $b ): int {
			return strcmp( $a['rel_path'], $b['rel_path'] );
		}
	);

	return $duplicates;
}

/**
 * Safely delete selected duplicate .webp files (only if a non-webp sibling exists).
 *
 * @param array<int, string> $rel_paths Relative paths under uploads basedir.
 * @return array{deleted:int, skipped:int, errors:array<int, string>}
 */
function pcore_media_restore_delete_webp( array $rel_paths ): array {
	$upload_dir   = wp_upload_dir();
	$basedir      = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );
	$sibling_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'avif' );

	$result = array(
		'deleted' => 0,
		'skipped' => 0,
		'errors'  => array(),
	);

	foreach ( $rel_paths as $raw_rel ) {
		$rel_path = ltrim( str_replace( '\\', '/', sanitize_text_field( wp_unslash( $raw_rel ) ) ), '/' );
		if ( '' === $rel_path || str_contains( $rel_path, '..' ) ) {
			$result['skipped']++;
			continue;
		}

		$full_path = realpath( $basedir . '/' . $rel_path );
		if ( false === $full_path ) {
			$result['errors'][] = sprintf( 'Missing on disk: %s', $rel_path );
			continue;
		}
		$full_path = wp_normalize_path( $full_path );
		if ( ! str_starts_with( $full_path, $basedir . '/' ) ) {
			$result['skipped']++;
			continue;
		}
		if ( 'webp' !== strtolower( pathinfo( $full_path, PATHINFO_EXTENSION ) ) ) {
			$result['skipped']++;
			continue;
		}

		$dir  = dirname( $full_path );
		$stem = substr( basename( $full_path ), 0, -5 );

		$has_sibling = file_exists( $dir . '/' . $stem ) && is_file( $dir . '/' . $stem );
		if ( ! $has_sibling ) {
			foreach ( $sibling_exts as $ext ) {
				if ( file_exists( $dir . '/' . $stem . '.' . $ext ) || file_exists( $dir . '/' . $stem . '.' . strtoupper( $ext ) ) ) {
					$has_sibling = true;
					break;
				}
			}
		}

		if ( ! $has_sibling ) {
			$result['skipped']++;
			continue;
		}

		wp_delete_file( $full_path );
		if ( file_exists( $full_path ) ) {
			$result['errors'][] = sprintf( 'Could not delete: %s', $rel_path );
		} else {
			$result['deleted']++;
		}
	}

	return $result;
}

/**
 * Find already-imported Media Library attachments whose post_date (YYYY-MM) does not match their YYYY/MM/ folder.
 *
 * @param string $scope Optional "YYYY" or "YYYY/MM" filter; empty string scans all attachments.
 * @return array{mismatched: array<int, array<string, mixed>>, matched: int}
 */
function pcore_media_restore_find_mismatched_dates( string $scope = '' ): array {
	global $wpdb;

	$mismatched = array();
	$matched    = 0;

	if ( '' !== $scope ) {
		if ( ! preg_match( '/^\d{4}(?:\/\d{2})?$/', $scope ) ) {
			return array(
				'mismatched' => array(),
				'matched'    => 0,
			);
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_date, pm.meta_value AS rel_path
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_attached_file'
				 WHERE p.post_type = 'attachment' AND pm.meta_value LIKE %s",
				'%' . $wpdb->esc_like( $scope . '/' ) . '%'
			)
		);
	} else {
		$rows = $wpdb->get_results(
			"SELECT p.ID, p.post_date, pm.meta_value AS rel_path
			 FROM {$wpdb->posts} p
			 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_attached_file'
			 WHERE p.post_type = 'attachment'"
		);
	}

	foreach ( $rows as $row ) {
		$raw_path = wp_normalize_path( (string) $row->rel_path );
		$rel_path = ltrim( $raw_path, '/' );

		if ( ! preg_match( '#(?:^|/)(\d{4})/(\d{2})/#', $rel_path, $dm ) ) {
			continue;
		}

		$folder_year  = (int) $dm[1];
		$folder_month = max( 1, min( 12, (int) $dm[2] ) );
		$target_ym    = sprintf( '%04d-%02d', $folder_year, $folder_month );

		if ( substr( (string) $row->post_date, 0, 7 ) === $target_ym ) {
			$matched++;
			continue;
		}

		$mismatched[] = array(
			'ID'        => (int) $row->ID,
			'post_date' => (string) $row->post_date,
			'raw_path'  => $raw_path,
			'rel_path'  => $rel_path,
			'target_ym' => $target_ym,
		);
	}

	return array(
		'mismatched' => $mismatched,
		'matched'    => $matched,
	);
}

/**
 * Scan uploads directory for unwanted or safe-to-delete files (junk, empty, unexpected executables/archives).
 *
 * @param string $subdir Optional relative subfolder (e.g. "2020").
 * @return array<int, array<string, mixed>>
 */
function pcore_media_restore_scan_junk( string $subdir = '' ): array {
	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );

	$target = $basedir;
	$subdir = trim( str_replace( '\\', '/', $subdir ), '/' );
	if ( '' !== $subdir ) {
		if ( str_contains( $subdir, '..' ) ) {
			return array();
		}
		$candidate = realpath( $basedir . '/' . $subdir );
		if ( false === $candidate ) {
			return array();
		}
		$candidate = wp_normalize_path( $candidate );
		if ( ! str_starts_with( $candidate, $basedir . '/' ) && $candidate !== $basedir ) {
			return array();
		}
		$target = $candidate;
	}

	if ( ! is_dir( $target ) ) {
		return array();
	}

	$junk_names = array( '.ds_store', 'thumbs.db', 'desktop.ini', 'error_log', 'debug.log' );
	$junk_exts  = array( 'tmp', 'bak', 'orig', 'swp', 'old', 'log' );
	$unexp_exts = array( 'php', 'phtml', 'php5', 'phar', 'exe', 'sh', 'bat', 'cmd', 'sql', 'zip', 'tar', 'gz', 'rar', '7z' );
	$found      = array();

	$iterator = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $target, FilesystemIterator::SKIP_DOTS )
	);

	foreach ( $iterator as $file ) {
		if ( ! $file->isFile() ) {
			continue;
		}
		$filename = $file->getFilename();
		$lower    = strtolower( $filename );
		$ext      = strtolower( $file->getExtension() );
		$size     = $file->getSize();

		$reason = '';
		if ( preg_match( '/\.bk\./i', $filename ) ) {
			$orig_name = (string) preg_replace( '/\.bk\./i', '.', $filename, 1 );
			$orig_path = dirname( $file->getPathname() ) . '/' . $orig_name;
			$reason    = ( $orig_name !== $filename && file_exists( $orig_path ) && is_file( $orig_path ) )
				? 'BACKUP (safe)'
				: 'BACKUP (no original)';
		} elseif ( in_array( $lower, $junk_names, true ) || str_starts_with( $filename, '._' ) || in_array( $ext, $junk_exts, true ) ) {
			$reason = 'JUNK';
		} elseif ( 0 === $size ) {
			$reason = 'EMPTY';
		} elseif ( in_array( $ext, $unexp_exts, true ) ) {
			$reason = 'UNEXPECTED';
		}

		if ( '' === $reason ) {
			continue;
		}

		$full_path = wp_normalize_path( $file->getPathname() );
		$rel_path  = ltrim( substr( $full_path, strlen( $basedir ) ), '/' );

		$found[] = array(
			'rel_path' => $rel_path,
			'reason'   => $reason,
			'size'     => $size,
			'mtime'    => $file->getMTime(),
		);
	}

	usort(
		$found,
		static function ( array $a, array $b ): int {
			return strcmp( $a['rel_path'], $b['rel_path'] );
		}
	);

	return $found;
}

/**
 * Scan Media Library attachments for possible duplicates (-N suffix) and
 * resized thumbnails (-WxH) registered as standalone attachments.
 *
 * @param string $subdir Optional "YYYY" or "YYYY/MM" filter.
 * @return array<int, array<string, mixed>>
 */
function pcore_media_restore_scan_possible_duplicates( string $subdir = '' ): array {
	global $wpdb;

	$subdir = trim( str_replace( '\\', '/', $subdir ), '/' );
	if ( '' !== $subdir && ! preg_match( '/^\d{4}(?:\/\d{2})?$/', $subdir ) ) {
		return array();
	}

	$upload_dir     = wp_upload_dir();
	$basedir        = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );
	$baseurl        = untrailingslashit( $upload_dir['baseurl'] );
	$basedir_prefix = trailingslashit( $basedir );

	$rows = $wpdb->get_results(
		"SELECT p.ID, p.post_title, pm.meta_value AS rel_path
		 FROM {$wpdb->posts} p
		 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_attached_file'
		 WHERE p.post_type = 'attachment'"
	);

	if ( empty( $rows ) ) {
		return array();
	}

	$by_rel_path = array();
	$items       = array();

	foreach ( $rows as $row ) {
		$rel = wp_normalize_path( (string) $row->rel_path );
		if ( str_starts_with( $rel, $basedir_prefix ) ) {
			$rel = substr( $rel, strlen( $basedir_prefix ) );
		}
		$rel = ltrim( $rel, '/' );
		if ( '' === $rel ) {
			continue;
		}
		$key = strtolower( $rel );
		if ( ! isset( $by_rel_path[ $key ] ) ) {
			$by_rel_path[ $key ] = (int) $row->ID;
		}
		$items[] = array(
			'ID'       => (int) $row->ID,
			'title'    => (string) $row->post_title,
			'rel_path' => $rel,
		);
	}

	$image_exts = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'avif', 'svg' );
	$scope_re   = '' !== $subdir ? '#^' . preg_quote( $subdir, '#' ) . '/#' : '';
	$found      = array();

	foreach ( $items as $item ) {
		$rel = $item['rel_path'];
		if ( '' !== $scope_re && ! preg_match( $scope_re, $rel ) ) {
			continue;
		}

		$dir      = dirname( $rel );
		$dir      = '.' === $dir ? '' : $dir;
		$filename = basename( $rel );
		$ext      = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, $image_exts, true ) ) {
			continue;
		}

		$reason       = '';
		$orig_rel     = '';
		$orig_id      = 0;
		$has_original = false;

		// Case 1: WordPress resized thumbnail (e.g. photo-300x200.jpg) stored as the attachment itself.
		if ( preg_match( '/^(.+)-(\d+x\d+)\.(jpe?g|png|gif|webp|avif)$/i', $filename, $m ) ) {
			$candidate_rel = ( '' !== $dir ? $dir . '/' : '' ) . $m[1] . '.' . $m[3];
			$orig_key      = strtolower( $candidate_rel );

			if ( isset( $by_rel_path[ $orig_key ] ) ) {
				$orig_rel     = $candidate_rel;
				$orig_id      = $by_rel_path[ $orig_key ];
				$has_original = true;
			} elseif ( is_file( $basedir . '/' . $candidate_rel ) ) {
				$orig_rel     = $candidate_rel;
				$has_original = true;
			}

			$reason = $has_original ? 'THUMBNAIL AS IMAGE' : 'THUMBNAIL (no original)';
		} elseif ( preg_match( '/^(.+)-(\d+)\.([a-z0-9]+)$/i', $filename, $m ) ) {
			// Case 2: Duplicate suffix (e.g. photo-1.jpg, photo-2.png) with a matching base file.
			$candidate_rel = ( '' !== $dir ? $dir . '/' : '' ) . $m[1] . '.' . $m[3];
			$orig_key      = strtolower( $candidate_rel );

			if ( isset( $by_rel_path[ $orig_key ] ) ) {
				$orig_rel     = $candidate_rel;
				$orig_id      = $by_rel_path[ $orig_key ];
				$has_original = true;
			} elseif ( is_file( $basedir . '/' . $candidate_rel ) ) {
				$orig_rel     = $candidate_rel;
				$has_original = true;
			}

			if ( $has_original ) {
				$reason = 'DUPLICATE (-N)';
			}
		}

		if ( '' === $reason ) {
			continue;
		}

		$full_path = $basedir . '/' . $rel;
		$size      = is_file( $full_path ) ? (int) filesize( $full_path ) : 0;
		$dims      = is_file( $full_path ) && 'svg' !== $ext ? @getimagesize( $full_path ) : false;

		$orig_url    = '';
		$orig_size   = 0;
		$orig_width  = 0;
		$orig_height = 0;
		if ( '' !== $orig_rel ) {
			$orig_url  = $baseurl . '/' . str_replace( '%2F', '/', rawurlencode( $orig_rel ) );
			$orig_full = $basedir . '/' . $orig_rel;
			if ( is_file( $orig_full ) ) {
				$orig_size = (int) filesize( $orig_full );
				$orig_ext  = strtolower( pathinfo( $orig_full, PATHINFO_EXTENSION ) );
				$orig_dims = 'svg' !== $orig_ext ? @getimagesize( $orig_full ) : false;
				if ( is_array( $orig_dims ) ) {
					$orig_width  = (int) $orig_dims[0];
					$orig_height = (int) $orig_dims[1];
				}
			}
		}

		$found[] = array(
			'ID'              => $item['ID'],
			'title'           => $item['title'],
			'rel_path'        => $rel,
			'url'             => $baseurl . '/' . str_replace( '%2F', '/', rawurlencode( $rel ) ),
			'width'           => is_array( $dims ) ? (int) $dims[0] : 0,
			'height'          => is_array( $dims ) ? (int) $dims[1] : 0,
			'reason'          => $reason,
			'original'        => $orig_rel,
			'original_id'     => $orig_id,
			'original_url'    => $orig_url,
			'original_size'   => $orig_size,
			'original_width'  => $orig_width,
			'original_height' => $orig_height,
			'has_original'    => $has_original,
			'size'            => $size,
		);
	}

	usort(
		$found,
		static function ( array $a, array $b ): int {
			return strcmp( $a['rel_path'], $b['rel_path'] );
		}
	);

	return $found;
}

/**
 * Safely delete selected duplicate/thumbnail attachment IDs (only if an original exists).
 *
 * @param array<int, mixed> $raw_ids Attachment post IDs.
 * @return array{deleted:int, skipped:int, errors:array<int, string>}
 */
function pcore_media_restore_delete_duplicates( array $raw_ids ): array {
	global $wpdb;

	$upload_dir     = wp_upload_dir();
	$basedir        = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );
	$basedir_prefix = trailingslashit( $basedir );

	$result = array(
		'deleted' => 0,
		'skipped' => 0,
		'errors'  => array(),
	);

	foreach ( $raw_ids as $raw_id ) {
		$attach_id = absint( $raw_id );
		if ( ! $attach_id || 'attachment' !== get_post_type( $attach_id ) ) {
			$result['skipped']++;
			continue;
		}

		$rel = wp_normalize_path( (string) get_post_meta( $attach_id, '_wp_attached_file', true ) );
		if ( str_starts_with( $rel, $basedir_prefix ) ) {
			$rel = substr( $rel, strlen( $basedir_prefix ) );
		}
		$rel = ltrim( $rel, '/' );
		if ( '' === $rel ) {
			$result['skipped']++;
			continue;
		}

		$dir      = dirname( $rel );
		$dir      = '.' === $dir ? '' : $dir;
		$filename = basename( $rel );

		$candidate_rel = '';
		if ( preg_match( '/^(.+)-(\d+x\d+)\.(jpe?g|png|gif|webp|avif)$/i', $filename, $m ) ) {
			$candidate_rel = ( '' !== $dir ? $dir . '/' : '' ) . $m[1] . '.' . $m[3];
		} elseif ( preg_match( '/^(.+)-(\d+)\.([a-z0-9]+)$/i', $filename, $m ) ) {
			$candidate_rel = ( '' !== $dir ? $dir . '/' : '' ) . $m[1] . '.' . $m[3];
		}

		if ( '' === $candidate_rel ) {
			$result['skipped']++;
			continue;
		}

		$has_orig = is_file( $basedir . '/' . $candidate_rel );
		if ( ! $has_orig ) {
			$orig_id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1",
					$candidate_rel
				)
			);
			$has_orig = (bool) $orig_id;
		}

		if ( ! $has_orig ) {
			$result['skipped']++;
			continue;
		}

		$deleted = wp_delete_attachment( $attach_id, true );
		if ( false === $deleted || null === $deleted ) {
			$result['errors'][] = sprintf( 'Could not delete attachment #%d (%s)', $attach_id, $rel );
		} else {
			$result['deleted']++;
		}
	}

	return $result;
}

/**
 * Safely delete selected junk/unwanted files inside uploads basedir.
 *
 * @param array<int, string> $rel_paths Relative paths under uploads basedir.
 * @return array{deleted:int, skipped:int, errors:array<int, string>}
 */
function pcore_media_restore_delete_junk( array $rel_paths ): array {
	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );

	$result = array(
		'deleted' => 0,
		'skipped' => 0,
		'errors'  => array(),
	);

	foreach ( $rel_paths as $raw_rel ) {
		$rel_path = ltrim( str_replace( '\\', '/', sanitize_text_field( wp_unslash( $raw_rel ) ) ), '/' );
		if ( '' === $rel_path || str_contains( $rel_path, '..' ) ) {
			$result['skipped']++;
			continue;
		}

		$full_path = realpath( $basedir . '/' . $rel_path );
		if ( false === $full_path || ! is_file( $full_path ) ) {
			$result['errors'][] = sprintf( 'Missing on disk: %s', $rel_path );
			continue;
		}
		$full_path = wp_normalize_path( $full_path );
		if ( ! str_starts_with( $full_path, $basedir . '/' ) ) {
			$result['skipped']++;
			continue;
		}

		// Safety guard: never delete a *.bk.* backup if its original sibling is missing
		$bn = basename( $full_path );
		if ( preg_match( '/\.bk\./i', $bn ) ) {
			$orig_name = (string) preg_replace( '/\.bk\./i', '.', $bn, 1 );
			$orig_path = dirname( $full_path ) . '/' . $orig_name;
			if ( $orig_name === $bn || ! file_exists( $orig_path ) || ! is_file( $orig_path ) ) {
				$result['skipped']++;
				continue;
			}
		}

		wp_delete_file( $full_path );
		if ( file_exists( $full_path ) ) {
			$result['errors'][] = sprintf( 'Could not delete: %s', $rel_path );
		} else {
			$result['deleted']++;
		}
	}

	return $result;
}

/**
 * Fix post_date / post_date_gmt on existing attachments whose date (YYYY-MM) doesn't match their upload folder.
 *
 * @param string $scope Optional "YYYY" or "YYYY/MM" filter; empty string fixes all attachments.
 * @return array{updated:int, skipped:int}
 */
function pcore_media_restore_fix_dates( string $scope = '' ): array {
	global $wpdb;

	$found  = pcore_media_restore_find_mismatched_dates( $scope );
	$result = array(
		'updated' => 0,
		'skipped' => $found['matched'],
	);

	if ( empty( $found['mismatched'] ) ) {
		return $result;
	}

	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );

	foreach ( $found['mismatched'] as $item ) {
		$full_path = file_exists( $item['raw_path'] ) ? $item['raw_path'] : ( $basedir . '/' . $item['rel_path'] );
		$mtime     = file_exists( $full_path ) ? filemtime( $full_path ) : false;

		if ( $mtime && gmdate( 'Y-m', $mtime ) === $item['target_ym'] ) {
			$post_date_gmt = gmdate( 'Y-m-d H:i:s', $mtime );
		} else {
			$post_date_gmt = sprintf( '%s-01 00:00:00', $item['target_ym'] );
		}

		$post_date = get_date_from_gmt( $post_date_gmt );

		$updated = $wpdb->update(
			$wpdb->posts,
			array(
				'post_date'         => $post_date,
				'post_date_gmt'     => $post_date_gmt,
				'post_modified'     => $post_date,
				'post_modified_gmt' => $post_date_gmt,
			),
			array( 'ID' => (int) $item['ID'] ),
			array( '%s', '%s', '%s', '%s' ),
			array( '%d' )
		);

		if ( false !== $updated ) {
			clean_post_cache( (int) $item['ID'] );
			$result['updated']++;
		}
	}

	return $result;
}

/**
 * Fix post_date / post_date_gmt on all existing attachments across all years whose date doesn't match their upload folder.
 *
 * @return array{updated:int, skipped:int}
 */
function pcore_media_restore_fix_all_dates(): array {
	return pcore_media_restore_fix_dates( '' );
}

/**
 * List available YYYY year subdirectories in uploads for quick filtering.
 *
 * @return array<int, string>
 */
function pcore_media_restore_list_folders(): array {
	$upload_dir = wp_upload_dir();
	$basedir    = $upload_dir['basedir'];
	$folders    = array();

	if ( ! is_dir( $basedir ) ) {
		return $folders;
	}

	foreach ( glob( $basedir . '/[0-9][0-9][0-9][0-9]', GLOB_ONLYDIR ) ?: array() as $dir ) {
		$folders[] = ltrim( str_replace( wp_normalize_path( $basedir ), '', wp_normalize_path( $dir ) ), '/' );
	}

	rsort( $folders );
	return $folders;
}

/**
 * Import selected relative paths into the WordPress Media Library in-place.
 *
 * @param array<int, string> $rel_paths Relative paths under uploads basedir.
 * @return array{imported:int, skipped:int, errors:array<int, string>}
 */
function pcore_media_restore_import_files( array $rel_paths ): array {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';

	$upload_dir = wp_upload_dir();
	$basedir    = wp_normalize_path( realpath( $upload_dir['basedir'] ) ?: $upload_dir['basedir'] );
	$baseurl    = untrailingslashit( $upload_dir['baseurl'] );

	$result = array(
		'imported' => 0,
		'skipped'  => 0,
		'errors'   => array(),
	);

	foreach ( $rel_paths as $raw_rel ) {
		$rel_path = ltrim( str_replace( '\\', '/', sanitize_text_field( wp_unslash( $raw_rel ) ) ), '/' );
		if ( '' === $rel_path || str_contains( $rel_path, '..' ) ) {
			$result['skipped']++;
			continue;
		}

		$full_path = realpath( $basedir . '/' . $rel_path );
		if ( false === $full_path ) {
			$result['errors'][] = sprintf( 'Missing on disk: %s', $rel_path );
			continue;
		}
		$full_path = wp_normalize_path( $full_path );
		if ( ! str_starts_with( $full_path, $basedir . '/' ) ) {
			$result['skipped']++;
			continue;
		}

		$filetype = wp_check_filetype( basename( $full_path ) );
		if ( empty( $filetype['type'] ) ) {
			$result['skipped']++;
			continue;
		}

		$title = preg_replace( '/\.[^.]+$/', '', basename( $full_path ) );
		$title = ucwords( str_replace( array( '-', '_' ), ' ', (string) $title ) );

		$mtime = filemtime( $full_path );
		if ( preg_match( '#^(\d{4})/(\d{2})/#', $rel_path, $dm ) ) {
			$folder_year  = (int) $dm[1];
			$folder_month = max( 1, min( 12, (int) $dm[2] ) );
			$target_ym    = sprintf( '%04d-%02d', $folder_year, $folder_month );
			if ( $mtime && gmdate( 'Y-m', $mtime ) === $target_ym ) {
				$post_date_gmt = gmdate( 'Y-m-d H:i:s', $mtime );
			} else {
				$post_date_gmt = sprintf( '%s-01 00:00:00', $target_ym );
			}
		} else {
			$post_date_gmt = gmdate( 'Y-m-d H:i:s', $mtime ?: time() );
		}
		$post_date = get_date_from_gmt( $post_date_gmt );

		$attachment = array(
			'guid'           => $baseurl . '/' . $rel_path,
			'post_mime_type' => $filetype['type'],
			'post_title'     => $title,
			'post_content'   => '',
			'post_status'    => 'inherit',
			'post_date'      => $post_date,
			'post_date_gmt'  => $post_date_gmt,
		);

		$attach_id = wp_insert_attachment( $attachment, $full_path );
		if ( is_wp_error( $attach_id ) || ! $attach_id ) {
			$result['errors'][] = sprintf( 'Failed to insert: %s', $rel_path );
			continue;
		}

		update_attached_file( $attach_id, $rel_path );

		if ( 'image/svg+xml' !== $filetype['type'] ) {
			$meta = wp_generate_attachment_metadata( $attach_id, $full_path );
			if ( is_array( $meta ) && ! empty( $meta ) ) {
				wp_update_attachment_metadata( $attach_id, $meta );
			}
		}

		$result['imported']++;
	}

	return $result;
}

function pcore_media_restore_render_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have permission to access this page.', 'psm-core' ) );
	}

	$has_folder_param = isset( $_GET['folder'] );
	$selected_folder  = $has_folder_param ? sanitize_text_field( wp_unslash( $_GET['folder'] ) ) : '';
	if ( str_contains( $selected_folder, '..' ) ) {
		$selected_folder = '';
	}

	$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
	if ( ! in_array( $active_tab, array( 'overview', 'missing', 'webp', 'junk', 'duplicates' ), true ) ) {
		$active_tab = 'overview';
	}

	$notice      = null;
	$webp_notice = null;
	$date_notice = null;
	$junk_notice = null;
	$dups_notice = null;
	$folders     = pcore_media_restore_list_folders();

	if ( isset( $_POST['pcore_fix_all_dates_submit'] ) ) {
		check_admin_referer( 'pcore_fix_dates_action', 'pcore_fix_dates_nonce' );
		$date_notice = pcore_media_restore_fix_all_dates();
	} elseif ( isset( $_POST['pcore_fix_dates_submit'] ) ) {
		check_admin_referer( 'pcore_fix_dates_action', 'pcore_fix_dates_nonce' );
		$date_notice = pcore_media_restore_fix_dates( $selected_folder );
	} elseif ( isset( $_POST['pcore_media_restore_import_all'] ) ) {
		check_admin_referer( 'pcore_media_restore_action', 'pcore_media_restore_nonce' );
		$all_missing = pcore_media_restore_scan( $selected_folder );
		$all_paths   = array_column( $all_missing, 'rel_path' );
		$notice      = pcore_media_restore_import_files( $all_paths );
		delete_transient( 'pcore_media_scan_summary' );
	} elseif ( isset( $_POST['pcore_media_restore_submit'] ) ) {
		check_admin_referer( 'pcore_media_restore_action', 'pcore_media_restore_nonce' );
		$files  = isset( $_POST['files'] ) && is_array( $_POST['files'] ) ? $_POST['files'] : array();
		$notice = pcore_media_restore_import_files( $files );
		delete_transient( 'pcore_media_scan_summary' );
	}
	if ( isset( $_POST['pcore_dup_webp_delete_all'] ) ) {
		check_admin_referer( 'pcore_dup_webp_action', 'pcore_dup_webp_nonce' );
		$all_dup_webp = pcore_media_restore_scan_dup_webp( '' );
		$webp_notice  = pcore_media_restore_delete_webp( array_column( $all_dup_webp, 'rel_path' ) );
		delete_transient( 'pcore_media_scan_summary' );
	} elseif ( isset( $_POST['pcore_dup_webp_delete'] ) ) {
		check_admin_referer( 'pcore_dup_webp_action', 'pcore_dup_webp_nonce' );
		$webp_files  = isset( $_POST['webp_files'] ) && is_array( $_POST['webp_files'] ) ? $_POST['webp_files'] : array();
		$webp_notice = pcore_media_restore_delete_webp( $webp_files );
		delete_transient( 'pcore_media_scan_summary' );
	}
	if ( isset( $_POST['pcore_junk_delete'] ) ) {
		check_admin_referer( 'pcore_junk_action', 'pcore_junk_nonce' );
		$junk_files  = isset( $_POST['junk_files'] ) && is_array( $_POST['junk_files'] ) ? $_POST['junk_files'] : array();
		$junk_notice = pcore_media_restore_delete_junk( $junk_files );
		delete_transient( 'pcore_media_scan_summary' );
	}
	if ( isset( $_POST['pcore_dups_delete'] ) ) {
		check_admin_referer( 'pcore_dups_action', 'pcore_dups_nonce' );
		$dup_ids     = isset( $_POST['dup_ids'] ) && is_array( $_POST['dup_ids'] ) ? $_POST['dup_ids'] : array();
		$dups_notice = pcore_media_restore_delete_duplicates( $dup_ids );
		delete_transient( 'pcore_media_scan_summary' );
	}

	// Read cached full scan summary instead of re-walking the disk 3x on every click.
	$cached_summary = get_transient( 'pcore_media_scan_summary' );
	$has_scan       = is_array( $cached_summary ) && ! empty( $cached_summary );
	$scan_time      = (int) get_transient( 'pcore_media_scan_timestamp' );
	$year_summary   = $has_scan ? array_values( $cached_summary ) : array();

	$all_mismatched   = pcore_media_restore_find_mismatched_dates( '' );
	$mismatched_count = count( $all_mismatched['mismatched'] );

	// Only run detailed disk scan for the active tab (never falsely show 0 before a scan runs).
	$missing       = array();
	$dup_webp      = array();
	$junk_list     = array();
	$possible_dups = array();
	if ( 'missing' === $active_tab && ( $has_folder_param || $has_scan ) ) {
		$missing = pcore_media_restore_scan( $selected_folder );
	} elseif ( 'webp' === $active_tab && ( $has_folder_param || $has_scan ) ) {
		$dup_webp = pcore_media_restore_scan_dup_webp( $selected_folder );
	} elseif ( 'junk' === $active_tab && ( $has_folder_param || $has_scan ) ) {
		$junk_list = pcore_media_restore_scan_junk( $selected_folder );
	} elseif ( 'duplicates' === $active_tab && ( $has_folder_param || $has_scan ) ) {
		$possible_dups = pcore_media_restore_scan_possible_duplicates( $selected_folder );
	}

	// Derive KPI display counts honestly: "—" until scanned.
	$sum_missing = $has_scan ? array_sum( array_column( $year_summary, 'missing' ) ) : null;
	$sum_webp    = $has_scan ? array_sum( array_column( $year_summary, 'webp' ) ) : null;
	$sum_junk    = $has_scan ? array_sum( array_column( $year_summary, 'junk' ) ) : null;
	$sum_dups    = $has_scan ? array_sum( array_column( $year_summary, 'duplicates' ) ) : null;

	$missing_display = 'missing' === $active_tab && ( $has_folder_param || $has_scan )
		? (string) count( $missing )
		: ( null !== $sum_missing ? (string) $sum_missing : '—' );
	$webp_display    = 'webp' === $active_tab && ( $has_folder_param || $has_scan )
		? (string) count( $dup_webp )
		: ( null !== $sum_webp ? (string) $sum_webp : '—' );
	$junk_display    = 'junk' === $active_tab && ( $has_folder_param || $has_scan )
		? (string) count( $junk_list )
		: ( null !== $sum_junk ? (string) $sum_junk : '—' );
	$dups_display    = 'duplicates' === $active_tab && ( $has_folder_param || $has_scan )
		? (string) count( $possible_dups )
		: ( null !== $sum_dups ? (string) $sum_dups : '—' );

	$all_dup_count = null !== $sum_webp ? (int) $sum_webp : 0;

	$scope_label = '' === $selected_folder ? __( 'All Years', 'psm-core' ) : $selected_folder;
	$base_args   = array( 'page' => 'pcore-media-restore' );
	if ( $has_folder_param ) {
		$base_args['folder'] = $selected_folder;
	}
	$tab_url = static function ( string $tab ) use ( $base_args ): string {
		return add_query_arg( array_merge( $base_args, array( 'tab' => $tab ) ), admin_url( 'admin.php' ) );
	};
	$scan_nonce = wp_create_nonce( 'pcore_media_scan_action' );
	?>
	<div class="wrap pcore-fix-media">
		<div style="display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:1rem;">
			<div>
				<h1 style="display:flex;align-items:center;gap:8px;margin:0;">
					<span class="dashicons dashicons-images-alt2" style="font-size:26px;width:26px;height:26px;" aria-hidden="true"></span>
					<?php esc_html_e( 'Fix Media', 'psm-core' ); ?>
					<span class="pcore-pill"><?php echo esc_html( $has_scan ? $scope_label : __( 'Not scanned yet', 'psm-core' ) ); ?></span>
				</h1>
				<p style="margin:4px 0 0;opacity:0.75;">
					<?php
					if ( $has_scan && $scan_time ) {
						printf(
							esc_html__( 'Last full scan: %s. Click Scan All Folders anytime to refresh.', 'psm-core' ),
							esc_html( human_time_diff( $scan_time ) . ' ago' )
						);
					} else {
						esc_html_e( 'Run a scan first so counts reflect what is actually on disk.', 'psm-core' );
					}
					?>
				</p>
			</div>

			<div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
				<button type="button" class="button button-primary" id="pcoreScanAllBtn">
					<?php esc_html_e( 'Scan All Folders', 'psm-core' ); ?>
				</button>
				<form method="get" style="display:flex;align-items:center;gap:6px;margin:0;">
					<input type="hidden" name="page" value="pcore-media-restore">
					<input type="hidden" name="tab" value="<?php echo esc_attr( $active_tab ); ?>">
					<label for="pcore-folder-filter" class="screen-reader-text"><?php esc_html_e( 'Year', 'psm-core' ); ?></label>
					<select id="pcore-folder-filter" name="folder">
						<option value=""><?php esc_html_e( 'All years', 'psm-core' ); ?></option>
						<?php foreach ( $folders as $folder ) : ?>
							<option value="<?php echo esc_attr( $folder ); ?>" <?php selected( $selected_folder, $folder ); ?>>
								<?php echo esc_html( $folder ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( __( 'Filter', 'psm-core' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		</div>

		<!-- Shared Native Batch Progress Bar -->
		<div id="pcoreMediaProgressWrap" style="margin:0 0 1.25rem;padding:12px 16px;background:var(--psm-bg-surface,#fff);border:1px solid var(--psm-border,#ccd0d4);border-radius:10px;" hidden>
			<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:6px;">
				<strong id="pcoreMediaStatus" role="status" aria-live="polite"><?php esc_html_e( 'Working...', 'psm-core' ); ?></strong>
				<button type="button" class="button button-small" id="pcoreMediaStopBtn"><?php esc_html_e( 'Stop', 'psm-core' ); ?></button>
			</div>
			<progress id="pcoreMediaProgress" value="0" max="100" style="width:100%;height:18px;"></progress>
			<div id="pcoreMediaLog" style="max-height:140px;overflow:auto;margin-top:8px;font-family:monospace;font-size:12px;opacity:0.85;"></div>
		</div>

		<!-- KPI Summary Cards -->
		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin:0 0 1.25rem;">
			<a href="<?php echo esc_url( $tab_url( 'missing' ) ); ?>" style="display:block;padding:14px 16px;text-decoration:none;background:var(--psm-bg-surface,#fff);border:1px solid var(--psm-border,#dcdcde);border-radius:10px;border-top:3px solid #38bdf8;">
				<div style="font-size:26px;font-weight:700;line-height:1.1;color:var(--psm-text-strong,#1d2327);"><?php echo esc_html( $missing_display ); ?></div>
				<div style="font-size:12px;text-transform:uppercase;letter-spacing:0.04em;opacity:0.7;margin-top:4px;color:var(--psm-text,#50575e);"><?php esc_html_e( 'Missing Images', 'psm-core' ); ?></div>
			</a>
			<a href="<?php echo esc_url( $tab_url( 'overview' ) ); ?>" style="display:block;padding:14px 16px;text-decoration:none;background:var(--psm-bg-surface,#fff);border:1px solid var(--psm-border,#dcdcde);border-radius:10px;border-top:3px solid #fbbf24;">
				<div style="font-size:26px;font-weight:700;line-height:1.1;color:var(--psm-text-strong,#1d2327);"><?php echo esc_html( $mismatched_count ); ?></div>
				<div style="font-size:12px;text-transform:uppercase;letter-spacing:0.04em;opacity:0.7;margin-top:4px;color:var(--psm-text,#50575e);"><?php esc_html_e( 'Mismatched Dates', 'psm-core' ); ?></div>
			</a>
			<a href="<?php echo esc_url( $tab_url( 'webp' ) ); ?>" style="display:block;padding:14px 16px;text-decoration:none;background:var(--psm-bg-surface,#fff);border:1px solid var(--psm-border,#dcdcde);border-radius:10px;border-top:3px solid #a78bfa;">
				<div style="font-size:26px;font-weight:700;line-height:1.1;color:var(--psm-text-strong,#1d2327);"><?php echo esc_html( $webp_display ); ?></div>
				<div style="font-size:12px;text-transform:uppercase;letter-spacing:0.04em;opacity:0.7;margin-top:4px;color:var(--psm-text,#50575e);"><?php esc_html_e( 'Duplicate WebP', 'psm-core' ); ?></div>
			</a>
			<a href="<?php echo esc_url( $tab_url( 'junk' ) ); ?>" style="display:block;padding:14px 16px;text-decoration:none;background:var(--psm-bg-surface,#fff);border:1px solid var(--psm-border,#dcdcde);border-radius:10px;border-top:3px solid #f87171;">
				<div style="font-size:26px;font-weight:700;line-height:1.1;color:var(--psm-text-strong,#1d2327);"><?php echo esc_html( $junk_display ); ?></div>
				<div style="font-size:12px;text-transform:uppercase;letter-spacing:0.04em;opacity:0.7;margin-top:4px;color:var(--psm-text,#50575e);"><?php esc_html_e( 'Junk & Backups', 'psm-core' ); ?></div>
			</a>
			<a href="<?php echo esc_url( $tab_url( 'duplicates' ) ); ?>" style="display:block;padding:14px 16px;text-decoration:none;background:var(--psm-bg-surface,#fff);border:1px solid var(--psm-border,#dcdcde);border-radius:10px;border-top:3px solid #fb923c;">
				<div style="font-size:26px;font-weight:700;line-height:1.1;color:var(--psm-text-strong,#1d2327);"><?php echo esc_html( $dups_display ); ?></div>
				<div style="font-size:12px;text-transform:uppercase;letter-spacing:0.04em;opacity:0.7;margin-top:4px;color:var(--psm-text,#50575e);"><?php esc_html_e( 'Possible Duplicates', 'psm-core' ); ?></div>
			</a>
		</div>

		<!-- Notices -->
		<?php if ( null !== $notice ) : ?>
			<div class="notice notice-<?php echo empty( $notice['errors'] ) ? 'success' : 'warning'; ?> is-dismissible">
				<p><?php printf( esc_html__( 'Imported: %1$d | Skipped: %2$d | Errors: %3$d', 'psm-core' ), absint( $notice['imported'] ), absint( $notice['skipped'] ), absint( count( $notice['errors'] ) ) ); ?></p>
			</div>
		<?php endif; ?>
		<?php if ( null !== $date_notice ) : ?>
			<div class="notice notice-success is-dismissible">
				<p><?php printf( esc_html__( 'Dates fixed: %1$d | Already matched folder date (skipped): %2$d', 'psm-core' ), absint( $date_notice['updated'] ), absint( $date_notice['skipped'] ) ); ?></p>
			</div>
		<?php endif; ?>
		<?php if ( null !== $webp_notice ) : ?>
			<div class="notice notice-<?php echo empty( $webp_notice['errors'] ) ? 'success' : 'warning'; ?> is-dismissible">
				<p><?php printf( esc_html__( 'WebP deleted: %1$d | Skipped: %2$d | Errors: %3$d', 'psm-core' ), absint( $webp_notice['deleted'] ), absint( $webp_notice['skipped'] ), absint( count( $webp_notice['errors'] ) ) ); ?></p>
			</div>
		<?php endif; ?>
		<?php if ( null !== $junk_notice ) : ?>
			<div class="notice notice-<?php echo empty( $junk_notice['errors'] ) ? 'success' : 'warning'; ?> is-dismissible">
				<p><?php printf( esc_html__( 'Files deleted: %1$d | Skipped: %2$d | Errors: %3$d', 'psm-core' ), absint( $junk_notice['deleted'] ), absint( $junk_notice['skipped'] ), absint( count( $junk_notice['errors'] ) ) ); ?></p>
			</div>
		<?php endif; ?>
		<?php if ( null !== $dups_notice ) : ?>
			<div class="notice notice-<?php echo empty( $dups_notice['errors'] ) ? 'success' : 'warning'; ?> is-dismissible">
				<p><?php printf( esc_html__( 'Duplicates deleted: %1$d | Skipped: %2$d | Errors: %3$d', 'psm-core' ), absint( $dups_notice['deleted'] ), absint( $dups_notice['skipped'] ), absint( count( $dups_notice['errors'] ) ) ); ?></p>
			</div>
		<?php endif; ?>

		<!-- WordPress Native Tabs -->
		<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Fix Media Sections', 'psm-core' ); ?>" style="margin-bottom:1.25rem;">
			<a href="<?php echo esc_url( $tab_url( 'overview' ) ); ?>" class="nav-tab <?php echo 'overview' === $active_tab ? 'nav-tab-active' : ''; ?>"<?php echo 'overview' === $active_tab ? ' aria-current="page"' : ''; ?>>
				<?php esc_html_e( 'Overview', 'psm-core' ); ?>
			</a>
			<a href="<?php echo esc_url( $tab_url( 'missing' ) ); ?>" class="nav-tab <?php echo 'missing' === $active_tab ? 'nav-tab-active' : ''; ?>"<?php echo 'missing' === $active_tab ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( sprintf( __( 'Missing Images (%s)', 'psm-core' ), $missing_display ) ); ?>
			</a>
			<a href="<?php echo esc_url( $tab_url( 'webp' ) ); ?>" class="nav-tab <?php echo 'webp' === $active_tab ? 'nav-tab-active' : ''; ?>"<?php echo 'webp' === $active_tab ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( sprintf( __( 'Duplicate WebP (%s)', 'psm-core' ), $webp_display ) ); ?>
			</a>
			<a href="<?php echo esc_url( $tab_url( 'junk' ) ); ?>" class="nav-tab <?php echo 'junk' === $active_tab ? 'nav-tab-active' : ''; ?>"<?php echo 'junk' === $active_tab ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( sprintf( __( 'Junk & Backups (%s)', 'psm-core' ), $junk_display ) ); ?>
			</a>
			<a href="<?php echo esc_url( $tab_url( 'duplicates' ) ); ?>" class="nav-tab <?php echo 'duplicates' === $active_tab ? 'nav-tab-active' : ''; ?>"<?php echo 'duplicates' === $active_tab ? ' aria-current="page"' : ''; ?>>
				<?php echo esc_html( sprintf( __( 'Possible Duplicates (%s)', 'psm-core' ), $dups_display ) ); ?>
			</a>
		</nav>

		<?php if ( 'overview' === $active_tab ) : ?>
			<?php if ( ! $has_scan ) : ?>
				<div style="padding:24px;margin-bottom:1.25rem;background:var(--psm-bg-surface,#fff);border:1px solid var(--psm-border,#dcdcde);border-radius:10px;">
					<h2 style="margin:0 0 8px;"><?php esc_html_e( 'Start Here: Scan All Upload Folders', 'psm-core' ); ?></h2>
					<p style="margin:0 0 16px;opacity:0.8;max-width:680px;">
						<?php esc_html_e( 'Nothing has been scanned yet. Click Scan All Folders to check every year folder one by one (with a live progress bar) for missing Media Library entries, duplicate .webp copies, .bk. backups, and junk files.', 'psm-core' ); ?>
					</p>
					<button type="button" class="button button-primary button-hero" id="pcoreScanAllHeroBtn">
						<?php esc_html_e( 'Scan All Folders', 'psm-core' ); ?>
					</button>
					<p style="margin:12px 0 0;opacity:0.65;font-size:12px;">
						<?php echo esc_html( sprintf( __( 'Found %d year folders on disk: %s', 'psm-core' ), count( $folders ), implode( ', ', $folders ) ) ); ?>
					</p>
				</div>
			<?php endif; ?>

			<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:16px 20px;margin-bottom:1.25rem;background:var(--psm-bg-surface,#fff);border:1px solid var(--psm-border,#dcdcde);border-radius:10px;">
				<div>
					<strong style="font-size:15px;"><?php esc_html_e( 'Sync Attachment Dates', 'psm-core' ); ?></strong>
					<div style="opacity:0.75;margin-top:2px;"><?php esc_html_e( 'Checks every attachment already in the Media Library and updates any whose post date (YYYY-MM) does not match its upload folder.', 'psm-core' ); ?></div>
				</div>
				<form method="post" style="display:flex;align-items:center;gap:8px;margin:0;flex-wrap:wrap;">
					<?php wp_nonce_field( 'pcore_fix_dates_action', 'pcore_fix_dates_nonce' ); ?>
					<?php if ( '' !== $selected_folder ) : ?>
						<?php submit_button( sprintf( __( 'Fix Dates for %s', 'psm-core' ), $selected_folder ), 'secondary', 'pcore_fix_dates_submit', false ); ?>
					<?php endif; ?>
					<?php submit_button( __( 'Fix All Dates (All Years)', 'psm-core' ), 'primary', 'pcore_fix_all_dates_submit', false ); ?>
				</form>
			</div>

			<?php if ( $has_scan && ! empty( $year_summary ) ) : ?>
				<table class="widefat striped Pcore-table">
					<thead>
						<tr>
							<th style="width:100px;"><?php esc_html_e( 'Year', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Missing Images', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Duplicate WebP', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Junk & Backups', 'psm-core' ); ?></th>
							<th><?php esc_html_e( 'Possible Duplicates', 'psm-core' ); ?></th>
							<th style="width:140px;"><?php esc_html_e( 'Action', 'psm-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $year_summary as $ys ) : ?>
							<?php
							$ys_dups    = isset( $ys['duplicates'] ) ? (int) $ys['duplicates'] : 0;
							$has_issues = ( $ys['missing'] + $ys['webp'] + $ys['junk'] + $ys_dups ) > 0;
							$fix_tab    = $ys['missing'] > 0 ? 'missing' : ( $ys['webp'] > 0 ? 'webp' : ( $ys['junk'] > 0 ? 'junk' : ( $ys_dups > 0 ? 'duplicates' : 'overview' ) ) );
							?>
							<tr>
								<td><strong><?php echo esc_html( $ys['year'] ); ?></strong></td>
								<td><span class="pcore-pill"><?php echo esc_html( $ys['missing'] ); ?></span></td>
								<td><span class="pcore-pill"><?php echo esc_html( $ys['webp'] ); ?></span></td>
								<td><span class="pcore-pill"><?php echo esc_html( $ys['junk'] ); ?></span></td>
								<td><span class="pcore-pill"><?php echo esc_html( $ys_dups ); ?></span></td>
								<td>
									<a class="button button-small <?php echo $has_issues ? 'button-primary' : 'button-secondary'; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => 'pcore-media-restore', 'folder' => $ys['year'], 'tab' => $fix_tab ), admin_url( 'admin.php' ) ) ); ?>">
										<?php echo esc_html( $has_issues ? __( 'Fix Year', 'psm-core' ) : __( 'Clean', 'psm-core' ) ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

		<?php elseif ( 'missing' === $active_tab ) : ?>
			<p style="margin-top:0;opacity:0.8;"><?php esc_html_e( 'Lists original images on disk that are not yet registered in the WordPress Media Library. Skips .webp, .avif, resized thumbnails (-WxH), *.bk.* backups, and originals already referenced by -scaled metadata. Importing registers them in-place with their original folder date—nothing is copied or moved.', 'psm-core' ); ?></p>
			<?php if ( ! $has_folder_param && ! $has_scan ) : ?>
				<div class="pcore-empty"><p><?php esc_html_e( 'Click Scan All Folders above to check for missing images.', 'psm-core' ); ?></p></div>
			<?php elseif ( empty( $missing ) ) : ?>
				<div class="pcore-empty">
					<p><?php echo esc_html( sprintf( __( 'No missing images found for %s. Everything on disk is already registered in the Media Library.', 'psm-core' ), $scope_label ) ); ?></p>
				</div>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'pcore_media_restore_action', 'pcore_media_restore_nonce' ); ?>
					<p style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-top:0;">
						<?php submit_button( __( 'Import Selected', 'psm-core' ), 'primary', 'pcore_media_restore_submit', false ); ?>
						<?php submit_button( sprintf( __( 'Import All (%s)', 'psm-core' ), $scope_label ), 'secondary', 'pcore_media_restore_import_all', false ); ?>
						<label><input type="checkbox" data-select-all=".pcore-file-cb:not(:disabled)"> <?php esc_html_e( 'Select all', 'psm-core' ); ?></label>
					</p>
					<table class="widefat striped Pcore-table">
						<thead>
							<tr>
								<th style="width:36px;"></th>
								<th style="width:72px;"><?php esc_html_e( 'Preview', 'psm-core' ); ?></th>
								<th><?php esc_html_e( 'Relative Path', 'psm-core' ); ?></th>
								<th style="width:72px;"><?php esc_html_e( 'Type', 'psm-core' ); ?></th>
								<th style="width:100px;"><?php esc_html_e( 'Size', 'psm-core' ); ?></th>
								<th style="width:150px;"><?php esc_html_e( 'Modified', 'psm-core' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $missing as $item ) : ?>
								<tr>
									<td><input type="checkbox" class="pcore-file-cb" name="files[]" value="<?php echo esc_attr( $item['rel_path'] ); ?>"></td>
									<td><img src="<?php echo esc_url( $item['url'] ); ?>" alt="" style="width:48px;height:48px;object-fit:cover;border-radius:6px;" loading="lazy"></td>
									<td><a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( $item['rel_path'] ); ?></code></a></td>
									<td><span class="pcore-badge"><?php echo esc_html( $item['ext'] ); ?></span></td>
									<td><?php echo esc_html( size_format( $item['size'] ) ); ?></td>
									<td><?php echo esc_html( gmdate( 'Y-m-d H:i', $item['mtime'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</form>
			<?php endif; ?>

		<?php elseif ( 'webp' === $active_tab ) : ?>
			<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:1rem;">
				<p style="margin:0;opacity:0.8;max-width:720px;"><?php esc_html_e( 'Lists .webp files that have a matching non-WebP original (.jpg, .jpeg, .png, .gif, .avif) in the same folder. Deleting these removes only the redundant .webp copy and keeps your original image untouched.', 'psm-core' ); ?></p>
				<?php if ( $all_dup_count > 0 ) : ?>
					<form method="post" style="margin:0;">
						<?php wp_nonce_field( 'pcore_dup_webp_action', 'pcore_dup_webp_nonce' ); ?>
						<?php submit_button( sprintf( __( 'Delete All Duplicate WebP (All Years: %d)', 'psm-core' ), $all_dup_count ), 'delete', 'pcore_dup_webp_delete_all', false ); ?>
					</form>
				<?php endif; ?>
			</div>

			<?php if ( ! $has_folder_param && ! $has_scan ) : ?>
				<div class="pcore-empty"><p><?php esc_html_e( 'Click Scan All Folders above to check for duplicate .webp files.', 'psm-core' ); ?></p></div>
			<?php elseif ( empty( $dup_webp ) ) : ?>
				<div class="pcore-empty">
					<p><?php echo esc_html( sprintf( __( 'No duplicate .webp files found for %s.', 'psm-core' ), $scope_label ) ); ?></p>
				</div>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'pcore_dup_webp_action', 'pcore_dup_webp_nonce' ); ?>
					<p style="display:flex;align-items:center;gap:12px;margin-top:0;">
						<?php submit_button( __( 'Delete Selected Duplicate WebP', 'psm-core' ), 'delete', 'pcore_dup_webp_delete', false ); ?>
						<label><input type="checkbox" data-select-all=".pcore-webp-cb:not(:disabled)"> <?php esc_html_e( 'Select all', 'psm-core' ); ?></label>
					</p>
					<table class="widefat striped Pcore-table">
						<thead>
							<tr>
								<th style="width:36px;"></th>
								<th><?php esc_html_e( 'WebP File (to delete)', 'psm-core' ); ?></th>
								<th><?php esc_html_e( 'Original Kept', 'psm-core' ); ?></th>
								<th style="width:100px;"><?php esc_html_e( 'Size', 'psm-core' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $dup_webp as $item ) : ?>
								<tr>
									<td><input type="checkbox" class="pcore-webp-cb" name="webp_files[]" value="<?php echo esc_attr( $item['rel_path'] ); ?>"></td>
									<td><code><?php echo esc_html( $item['rel_path'] ); ?></code></td>
									<td><code><?php echo esc_html( $item['sibling'] ); ?></code></td>
									<td><?php echo esc_html( size_format( $item['size'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</form>
			<?php endif; ?>

		<?php elseif ( 'junk' === $active_tab ) : ?>
			<p style="margin-top:0;opacity:0.8;"><?php esc_html_e( 'Lists *.bk.* optimizer backups, OS/editor junk (.DS_Store, Thumbs.db, .tmp, .bak, .log), empty 0-byte files, and unexpected executables or archives. Backups marked "BACKUP (no original)" are locked so you cannot accidentally delete an orphaned backup.', 'psm-core' ); ?></p>

			<?php if ( ! $has_folder_param && ! $has_scan ) : ?>
				<div class="pcore-empty"><p><?php esc_html_e( 'Click Scan All Folders above to check for junk and backup files.', 'psm-core' ); ?></p></div>
			<?php elseif ( empty( $junk_list ) ) : ?>
				<div class="pcore-empty">
					<p><?php echo esc_html( sprintf( __( 'No junk or backup files found for %s.', 'psm-core' ), $scope_label ) ); ?></p>
				</div>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'pcore_junk_action', 'pcore_junk_nonce' ); ?>
					<p style="display:flex;align-items:center;gap:12px;margin-top:0;">
						<?php submit_button( __( 'Delete Selected Files', 'psm-core' ), 'delete', 'pcore_junk_delete', false ); ?>
						<label><input type="checkbox" data-select-all=".pcore-junk-cb:not(:disabled)"> <?php esc_html_e( 'Select all safe', 'psm-core' ); ?></label>
					</p>
					<table class="widefat striped Pcore-table">
						<thead>
							<tr>
								<th style="width:36px;"></th>
								<th><?php esc_html_e( 'File Path', 'psm-core' ); ?></th>
								<th style="width:180px;"><?php esc_html_e( 'Reason', 'psm-core' ); ?></th>
								<th style="width:100px;"><?php esc_html_e( 'Size', 'psm-core' ); ?></th>
								<th style="width:150px;"><?php esc_html_e( 'Modified', 'psm-core' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $junk_list as $item ) : ?>
								<?php $is_locked = 'BACKUP (no original)' === $item['reason']; ?>
								<tr>
									<td>
										<input
											type="checkbox"
											class="pcore-junk-cb"
											name="junk_files[]"
											value="<?php echo esc_attr( $item['rel_path'] ); ?>"
											<?php disabled( $is_locked ); ?>
											<?php echo $is_locked ? ' title="' . esc_attr__( 'Protected: no matching non-backup original exists in this folder.', 'psm-core' ) . '"' : ''; ?>
										>
									</td>
									<td><code><?php echo esc_html( $item['rel_path'] ); ?></code></td>
									<td><span class="pcore-badge"><?php echo esc_html( $item['reason'] ); ?></span></td>
									<td><?php echo esc_html( size_format( $item['size'] ) ); ?></td>
									<td><?php echo esc_html( gmdate( 'Y-m-d H:i', $item['mtime'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</form>
			<?php endif; ?>
		<?php elseif ( 'duplicates' === $active_tab ) : ?>
			<p style="margin-top:0;opacity:0.8;"><?php esc_html_e( 'Compare flagged attachments (-1/-2 duplicates or -WxH thumbnails registered as standalone images) side by side against their possible original. Leave items unchecked to keep them, or select and delete the redundant copies. Items marked "THUMBNAIL (no original)" are locked so you cannot delete the only copy.', 'psm-core' ); ?></p>

			<?php if ( ! $has_folder_param && ! $has_scan ) : ?>
				<div class="pcore-empty"><p><?php esc_html_e( 'Click Scan All Folders above to check for possible duplicates.', 'psm-core' ); ?></p></div>
			<?php elseif ( empty( $possible_dups ) ) : ?>
				<div class="pcore-empty">
					<p><?php echo esc_html( sprintf( __( 'No possible duplicates or thumbnails-as-images found for %s.', 'psm-core' ), $scope_label ) ); ?></p>
				</div>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'pcore_dups_action', 'pcore_dups_nonce' ); ?>
					<p style="display:flex;align-items:center;gap:12px;margin-top:0;">
						<?php submit_button( __( 'Delete Selected Duplicates', 'psm-core' ), 'delete', 'pcore_dups_delete', false ); ?>
						<label><input type="checkbox" data-select-all=".pcore-dups-cb:not(:disabled)"> <?php esc_html_e( 'Select all safe', 'psm-core' ); ?></label>
					</p>
					<table class="widefat striped Pcore-table">
						<thead>
							<tr>
								<th style="width:36px;"></th>
								<th><?php esc_html_e( 'Possible Duplicate / Thumbnail', 'psm-core' ); ?></th>
								<th style="width:170px;"><?php esc_html_e( 'Reason', 'psm-core' ); ?></th>
								<th><?php esc_html_e( 'Possible Original (Kept)', 'psm-core' ); ?></th>
								<th style="width:90px;"><?php esc_html_e( 'Action', 'psm-core' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $possible_dups as $item ) : ?>
								<?php
								$is_locked = empty( $item['has_original'] );
								$dup_dims  = ( $item['width'] > 0 && $item['height'] > 0 ) ? sprintf( '%d×%d', $item['width'], $item['height'] ) : '';
								$orig_dims = ( $item['original_width'] > 0 && $item['original_height'] > 0 ) ? sprintf( '%d×%d', $item['original_width'], $item['original_height'] ) : '';
								?>
								<tr>
									<td>
										<input
											type="checkbox"
											class="pcore-dups-cb"
											name="dup_ids[]"
											value="<?php echo esc_attr( (string) $item['ID'] ); ?>"
											<?php disabled( $is_locked ); ?>
											<?php echo $is_locked ? ' title="' . esc_attr__( 'Protected: no matching original exists in this folder.', 'psm-core' ) . '"' : ''; ?>
										>
									</td>
									<td>
										<div style="display:flex;align-items:center;gap:10px;">
											<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener noreferrer" style="flex-shrink:0;">
												<img src="<?php echo esc_url( $item['url'] ); ?>" alt="" style="width:72px;height:72px;object-fit:cover;border-radius:6px;display:block;" loading="lazy">
											</a>
											<div style="min-width:0;">
												<a href="<?php echo esc_url( $item['url'] ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( $item['rel_path'] ); ?></code></a>
												<div style="font-size:12px;opacity:0.75;margin-top:2px;">
													<?php
													$meta_parts = array( sprintf( '#%d %s', $item['ID'], $item['title'] ) );
													if ( '' !== $dup_dims ) {
														$meta_parts[] = $dup_dims;
													}
													if ( $item['size'] > 0 ) {
														$meta_parts[] = size_format( $item['size'] );
													}
													echo esc_html( implode( ' · ', $meta_parts ) );
													?>
												</div>
											</div>
										</div>
									</td>
									<td><span class="pcore-badge"><?php echo esc_html( $item['reason'] ); ?></span></td>
									<td>
										<?php if ( '' !== $item['original'] ) : ?>
											<div style="display:flex;align-items:center;gap:10px;">
												<?php if ( '' !== $item['original_url'] ) : ?>
													<a href="<?php echo esc_url( $item['original_url'] ); ?>" target="_blank" rel="noopener noreferrer" style="flex-shrink:0;">
														<img src="<?php echo esc_url( $item['original_url'] ); ?>" alt="" style="width:72px;height:72px;object-fit:cover;border-radius:6px;display:block;" loading="lazy">
													</a>
												<?php endif; ?>
												<div style="min-width:0;">
													<a href="<?php echo esc_url( $item['original_url'] ); ?>" target="_blank" rel="noopener noreferrer"><code><?php echo esc_html( $item['original'] ); ?></code></a>
													<div style="font-size:12px;opacity:0.75;margin-top:2px;">
														<?php
														$orig_parts = array();
														if ( ! empty( $item['original_id'] ) ) {
															$orig_edit = get_edit_post_link( (int) $item['original_id'] );
															if ( $orig_edit ) {
																echo '<a href="' . esc_url( $orig_edit ) . '">' . esc_html( sprintf( '#%d', $item['original_id'] ) ) . '</a>';
															} else {
																echo esc_html( sprintf( '#%d', $item['original_id'] ) );
															}
														} else {
															echo esc_html__( 'On disk only', 'psm-core' );
														}
														if ( '' !== $orig_dims ) {
															$orig_parts[] = $orig_dims;
														}
														if ( $item['original_size'] > 0 ) {
															$orig_parts[] = size_format( $item['original_size'] );
														}
														if ( ! empty( $orig_parts ) ) {
															echo esc_html( ' · ' . implode( ' · ', $orig_parts ) );
														}
														?>
													</div>
												</div>
											</div>
										<?php else : ?>
											<span style="opacity:0.6;"><?php esc_html_e( 'No original found', 'psm-core' ); ?></span>
										<?php endif; ?>
									</td>
									<td>
										<?php $edit_link = get_edit_post_link( (int) $item['ID'] ); ?>
										<?php if ( $edit_link ) : ?>
											<a class="button button-small" href="<?php echo esc_url( $edit_link ); ?>"><?php esc_html_e( 'Inspect', 'psm-core' ); ?></a>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</form>
			<?php endif; ?>
		<?php endif; ?>
	</div>
	<script>
		(function () {
			var wrap = document.getElementById('pcoreMediaProgressWrap');
			var bar = document.getElementById('pcoreMediaProgress');
			var statusEl = document.getElementById('pcoreMediaStatus');
			var logEl = document.getElementById('pcoreMediaLog');
			var stopBtn = document.getElementById('pcoreMediaStopBtn');
			var stopped = false;
			var allYears = <?php echo wp_json_encode( array_values( $folders ) ); ?>;
			var scanNonce = <?php echo wp_json_encode( $scan_nonce ); ?>;

			if (!wrap || !bar || !statusEl || !logEl) return;

			if (stopBtn) {
				stopBtn.addEventListener('click', function () {
					stopped = true;
					statusEl.textContent = 'Stopping after current step...';
				});
			}

			function appendLog(text) {
				var line = document.createElement('div');
				line.textContent = text;
				logEl.appendChild(line);
				logEl.scrollTop = logEl.scrollHeight;
			}

			// Single delegated Select All handler for all tabs
			document.addEventListener('change', function (e) {
				var target = e.target;
				if (!target || !target.matches('[data-select-all]')) return;
				var sel = target.getAttribute('data-select-all');
				document.querySelectorAll(sel).forEach(function (cb) { cb.checked = target.checked; });
			});

			// Scan All Folders year-by-year with live progress bar
			async function runFullScan() {
				if (!allYears.length) {
					alert('No year folders found in uploads.');
					return;
				}
				stopped = false;
				wrap.hidden = false;
				logEl.textContent = '';
				bar.value = 0;
				bar.max = allYears.length;

				for (var i = 0; i < allYears.length; i++) {
					if (stopped) {
						statusEl.textContent = 'Scan stopped at ' + i + ' / ' + allYears.length + ' folders.';
						return;
					}
					var yr = allYears[i];
					statusEl.textContent = 'Scanning ' + yr + ' (' + (i + 1) + ' / ' + allYears.length + ')...';

					var body = new URLSearchParams();
					body.append('action', 'pcore_media_restore_scan_year');
					body.append('nonce', scanNonce);
					body.append('year', yr);

					try {
						var resp = await fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body });
						var json = await resp.json();
						if (json && json.success && json.data) {
							appendLog(yr + ': ' + json.data.missing + ' missing, ' + json.data.webp + ' dup webp, ' + json.data.junk + ' junk/backups, ' + (json.data.duplicates || 0) + ' possible dups');
						} else {
							appendLog('ERROR scanning ' + yr);
						}
					} catch (err) {
						appendLog('ERROR: Network failure on ' + yr);
					}
					bar.value = i + 1;
				}

				statusEl.textContent = 'Scan complete! Loading summary...';
				window.location.href = <?php echo wp_json_encode( add_query_arg( array( 'page' => 'pcore-media-restore', 'tab' => 'overview' ), admin_url( 'admin.php' ) ) ); ?>;
			}

			['pcoreScanAllBtn', 'pcoreScanAllHeroBtn'].forEach(function (id) {
				var el = document.getElementById(id);
				if (el) el.addEventListener('click', runFullScan);
			});

			async function runBatches(action, nonce, files, label) {
				if (!files.length) {
					alert('No files selected.');
					return;
				}
				stopped = false;
				wrap.hidden = false;
				logEl.textContent = '';
				bar.value = 0;
				bar.max = files.length;

				var done = 0;
				var ok = 0;
				var skip = 0;
				var errs = 0;
				var batchSize = action === 'pcore_media_restore_batch_import' ? 3 : 10;

				for (var i = 0; i < files.length; i += batchSize) {
					if (stopped) {
						statusEl.textContent = 'Stopped at ' + done + ' / ' + files.length + '.';
						return;
					}
					var chunk = files.slice(i, i + batchSize);
					statusEl.textContent = label + ': ' + done + ' / ' + files.length + '...';

					var body = new URLSearchParams();
					body.append('action', action);
					body.append('nonce', nonce);
					chunk.forEach(function (f) { body.append('files[]', f); });

					try {
						var resp = await fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: body });
						var json = await resp.json();
						if (json && json.success && json.data) {
							ok += (json.data.imported || json.data.deleted || 0);
							skip += (json.data.skipped || 0);
							if (Array.isArray(json.data.errors) && json.data.errors.length) {
								errs += json.data.errors.length;
								json.data.errors.forEach(function (e) { appendLog('ERROR: ' + e); });
							} else {
								chunk.forEach(function (f) { appendLog('OK: ' + f); });
							}
						} else {
							errs += chunk.length;
							appendLog('ERROR: Batch failed for ' + chunk.join(', '));
						}
					} catch (e) {
						errs += chunk.length;
						appendLog('ERROR: Network failure');
					}

					done += chunk.length;
					bar.value = done;
				}

				statusEl.textContent = 'Done! ' + ok + ' processed, ' + skip + ' skipped, ' + errs + ' errors. Refreshing...';
				setTimeout(function () { window.location.reload(); }, 900);
			}

			function bindForm(submitName, action, nonceName, checkboxClass, label, useAll) {
				var btn = document.querySelector('input[name="' + submitName + '"], button[name="' + submitName + '"]');
				if (!btn) return;
				btn.addEventListener('click', function (e) {
					var form = btn.closest('form');
					if (!form) return;
					var nonceEl = form.querySelector('input[name="' + nonceName + '"]');
					if (!nonceEl) return;
					var selector = useAll ? '.' + checkboxClass + ':not(:disabled)' : '.' + checkboxClass + ':checked:not(:disabled)';
					var files = Array.prototype.map.call(document.querySelectorAll(selector), function (cb) { return cb.value; });
					if (!files.length) return;
					e.preventDefault();
					runBatches(action, nonceEl.value, files, label);
				});
			}

			bindForm('pcore_media_restore_submit', 'pcore_media_restore_batch_import', 'pcore_media_restore_nonce', 'pcore-file-cb', 'Importing', false);
			bindForm('pcore_media_restore_import_all', 'pcore_media_restore_batch_import', 'pcore_media_restore_nonce', 'pcore-file-cb', 'Importing all', true);
			bindForm('pcore_dup_webp_delete', 'pcore_media_restore_batch_delete_webp', 'pcore_dup_webp_nonce', 'pcore-webp-cb', 'Deleting WebP', false);
			bindForm('pcore_junk_delete', 'pcore_media_restore_batch_delete_junk', 'pcore_junk_nonce', 'pcore-junk-cb', 'Deleting junk', false);
			bindForm('pcore_dups_delete', 'pcore_media_restore_batch_delete_duplicates', 'pcore_dups_nonce', 'pcore-dups-cb', 'Deleting duplicates', false);
		})();
	</script>
	<?php
}
