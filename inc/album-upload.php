<?php
/**
 * Photos added through the "Album photos" box: fix the rotation, save as WebP, at
 * most 2048px wide, quality 80, and keep no large original.
 *
 * This runs only for an upload that carries the box's own nonce. Every other
 * upload to the media library is left as it is. If the server cannot convert a
 * photo, the upload is kept and the box shows a message. HEIC is refused with a
 * clear message, because the live server cannot read it.
 *
 * Client-side media processing (the editor since WordPress 7.1, the media window in 7.2) would make JPEG sub-sizes in
 * the browser. album-admin.js keeps the box's window on the classic upload, and
 * met_hello_child_album_ensure_webp() repairs any photo that still ends with JPEG
 * files, at the last step of the upload. See D53.
 *
 * Quality 80 is applied with the wp_editor_set_quality filter, because
 * WP_Image_Editor::save() sets the quality again when the type changes. The filter
 * stays on until the sub-sizes are made, then is removed. Camera data (EXIF, XMP,
 * GPS) is removed from the photo and its sub-sizes; the color profile is kept.
 * See D52.
 *
 * @package MetHelloElementorChild
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Longest side of a photo added through the box, in pixels.
 */
define( 'MET_HELLO_CHILD_ALBUM_MAX_SIDE', 2048 );

/**
 * WebP quality of a photo added through the box.
 */
define( 'MET_HELLO_CHILD_ALBUM_QUALITY', 80 );

/**
 * Whether the current upload came from the Album photos box.
 *
 * @return bool
 */
function met_hello_child_album_upload_active() {
	static $active = null;

	if ( null === $active ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- this is the nonce check.
		$nonce  = isset( $_REQUEST['met_album_upload'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['met_album_upload'] ) ) : '';
		$active = '' !== $nonce && wp_verify_nonce( $nonce, 'met_hello_child_album_upload' ) && current_user_can( 'upload_files' );
	}

	return (bool) $active;
}

/**
 * What happened to the photo being uploaded: '', 'webp' or 'failed'.
 *
 * @param string|null $set New value, or null to read.
 * @return string
 */
function met_hello_child_album_upload_result( $set = null ) {
	static $result = '';

	if ( null !== $set ) {
		$result = $set;
	}

	return $result;
}

/**
 * Quality for every WebP written while a box upload is processed.
 *
 * @param int $quality Default quality.
 * @return int
 */
function met_hello_child_album_quality( $quality ) {
	return MET_HELLO_CHILD_ALBUM_QUALITY;
}

/**
 * Remove the EXIF and XMP chunks from a WebP file. The image data, the color
 * profile (ICCP) and the animation data stay as they are. A WebP without the
 * extended header carries no metadata and is left alone.
 *
 * @param string $path Absolute file path.
 * @return bool True when the file has no EXIF or XMP afterwards.
 */
function met_hello_child_strip_webp_metadata( $path ) {
	if ( ! is_readable( $path ) || ! is_writable( $path ) ) {
		return false;
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
	$data = file_get_contents( $path );
	if ( false === $data || strlen( $data ) < 20 || 'RIFF' !== substr( $data, 0, 4 ) || 'WEBP' !== substr( $data, 8, 4 ) ) {
		return false;
	}

	$out     = '';
	$pos     = 12;
	$length  = strlen( $data );
	$changed = false;

	while ( $pos + 8 <= $length ) {
		$id   = substr( $data, $pos, 4 );
		$size = unpack( 'V', substr( $data, $pos + 4, 4 ) );
		$size = $size[1];
		$end  = $pos + 8 + $size + ( $size & 1 );
		if ( $end > $length + 1 ) {
			return false; // Damaged: do not touch it.
		}

		$chunk = substr( $data, $pos, $end - $pos );
		if ( 'EXIF' === $id || 'XMP ' === $id ) {
			$changed = true;
		} else {
			if ( 'VP8X' === $id && $size >= 10 ) {
				// Clear the "has EXIF" (0x08) and "has XMP" (0x04) flags.
				$flags = ord( $chunk[8] ) & ~0x0C;
				$chunk = substr( $chunk, 0, 8 ) . chr( $flags ) . substr( $chunk, 9 );
			}
			$out .= $chunk;
		}
		$pos = $end;
	}

	if ( ! $changed ) {
		return true;
	}

	$result = 'RIFF' . pack( 'V', 4 + strlen( $out ) ) . 'WEBP' . $out;

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a local file.
	return false !== file_put_contents( $path, $result );
}

/**
 * After the sub-sizes are made: remove camera data from the photo and its
 * sub-sizes, and take the quality filter off.
 *
 * @param array $metadata      Attachment metadata.
 * @param int   $attachment_id Attachment ID.
 * @return array
 */
function met_hello_child_album_after_metadata( $metadata, $attachment_id ) {
	remove_filter( 'wp_editor_set_quality', 'met_hello_child_album_quality', 99 );
	remove_filter( 'wp_generate_attachment_metadata', 'met_hello_child_album_after_metadata', 99 );

	if ( '1' !== (string) get_post_meta( $attachment_id, '_met_album_webp', true ) || empty( $metadata['file'] ) ) {
		return $metadata;
	}

	met_hello_child_album_strip_all( $attachment_id, $metadata );

	return $metadata;
}

/**
 * Whether a photo from the box has a file that is not WebP: the attached file, or
 * any sub-size. Such a photo went through the browser pipeline of WordPress
 * (client-side media processing), which makes JPEG copies.
 *
 * @param int        $attachment_id Attachment ID.
 * @param array|null $metadata      Metadata to judge. Default: the stored metadata.
 * @return bool
 */
function met_hello_child_album_needs_repair( $attachment_id, $metadata = null ) {
	if ( '1' !== (string) get_post_meta( $attachment_id, '_met_album_webp', true ) ) {
		return false;
	}

	$file = get_attached_file( $attachment_id );
	if ( ! $file || ! is_file( $file ) ) {
		return false;
	}

	$is_webp = static function ( $name ) {
		return 'webp' === strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) );
	};

	if ( ! $is_webp( $file ) ) {
		return true;
	}

	$metadata = is_array( $metadata ) ? $metadata : wp_get_attachment_metadata( $attachment_id );
	if ( is_array( $metadata ) && ! empty( $metadata['sizes'] ) ) {
		foreach ( $metadata['sizes'] as $size ) {
			if ( ! empty( $size['file'] ) && ! $is_webp( $size['file'] ) ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Put a box photo right again after the browser pipeline wrote JPEG files: the
 * attached file becomes the WebP, the JPEG copies are deleted, and all sub-sizes
 * are made again as WebP at quality 80 without camera data.
 *
 * @param int        $attachment_id Attachment ID.
 * @param array|null $metadata      Metadata sent by the pipeline. Default: stored.
 * @return array|false New metadata, or false when the photo could not be repaired.
 */
function met_hello_child_album_repair( $attachment_id, $metadata = null ) {
	$metadata = is_array( $metadata ) ? $metadata : wp_get_attachment_metadata( $attachment_id );
	$metadata = is_array( $metadata ) ? $metadata : array();
	$main     = get_attached_file( $attachment_id );
	if ( ! $main || ! is_file( $main ) ) {
		return false;
	}
	$dir = trailingslashit( dirname( $main ) );

	// The WebP the box made on upload is kept as original_image. Use it when it is there.
	$webp = '';
	if ( ! empty( $metadata['original_image'] ) && 'webp' === strtolower( pathinfo( $metadata['original_image'], PATHINFO_EXTENSION ) ) && is_file( $dir . $metadata['original_image'] ) ) {
		$webp = $dir . $metadata['original_image'];
	} elseif ( 'webp' === strtolower( pathinfo( $main, PATHINFO_EXTENSION ) ) ) {
		$webp = $main;
	} else {
		add_filter( 'wp_editor_set_quality', 'met_hello_child_album_quality', 99 );
		$made = met_hello_child_album_make_webp( $main, false );
		remove_filter( 'wp_editor_set_quality', 'met_hello_child_album_quality', 99 );
		if ( false === $made ) {
			return false;
		}
		$webp = $made;
	}

	// Delete every JPEG or PNG file of this photo, but never the WebP in use.
	$delete = array( $main );
	if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
		foreach ( $metadata['sizes'] as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$delete[] = $dir . $size['file'];
			}
		}
	}
	foreach ( array_unique( $delete ) as $path ) {
		if ( $path !== $webp && 'webp' !== strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}
	// Old WebP sub-sizes are made again below, so they are removed first.
	if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
		foreach ( $metadata['sizes'] as $size ) {
			if ( ! empty( $size['file'] ) && is_file( $dir . $size['file'] ) && $dir . $size['file'] !== $webp ) {
				wp_delete_file( $dir . $size['file'] );
			}
		}
	}

	update_attached_file( $attachment_id, $webp );
	wp_update_post(
		array(
			'ID'             => $attachment_id,
			'post_mime_type' => 'image/webp',
		)
	);

	add_filter( 'wp_editor_set_quality', 'met_hello_child_album_quality', 99 );
	if ( ! function_exists( 'wp_create_image_subsizes' ) ) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
	$fresh = wp_create_image_subsizes( $webp, $attachment_id );
	remove_filter( 'wp_editor_set_quality', 'met_hello_child_album_quality', 99 );

	if ( empty( $fresh['file'] ) ) {
		return false;
	}
	unset( $fresh['original_image'] );

	met_hello_child_album_strip_all( $attachment_id, $fresh );
	wp_update_attachment_metadata( $attachment_id, $fresh );

	return $fresh;
}

/**
 * Remove camera data from the photo and its sub-sizes.
 *
 * @param int   $attachment_id Attachment ID.
 * @param array $metadata      Attachment metadata.
 */
function met_hello_child_album_strip_all( $attachment_id, $metadata ) {
	$file = get_attached_file( $attachment_id );
	if ( ! $file ) {
		return;
	}
	$dir = trailingslashit( dirname( $file ) );
	met_hello_child_strip_webp_metadata( $file );
	if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
		foreach ( $metadata['sizes'] as $size ) {
			if ( ! empty( $size['file'] ) && 'webp' === strtolower( pathinfo( $size['file'], PATHINFO_EXTENSION ) ) ) {
				met_hello_child_strip_webp_metadata( $dir . $size['file'] );
			}
		}
	}
}

/**
 * The last step of client-side processing (the finalize request) runs this filter.
 * A photo from the box that ended up with JPEG files is put right here, so the
 * browser pipeline can never leave a JPEG behind.
 *
 * @param array $metadata      Attachment metadata.
 * @param int   $attachment_id Attachment ID.
 * @return array
 */
function met_hello_child_album_ensure_webp( $metadata, $attachment_id ) {
	if ( ! met_hello_child_album_needs_repair( $attachment_id, $metadata ) ) {
		return $metadata;
	}

	$fixed = met_hello_child_album_repair( $attachment_id, $metadata );
	if ( false === $fixed ) {
		update_post_meta( $attachment_id, '_met_album_convert_failed', '1' );

		return $metadata;
	}

	delete_post_meta( $attachment_id, '_met_album_convert_failed' );

	return $fixed;
}
add_filter( 'wp_generate_attachment_metadata', 'met_hello_child_album_ensure_webp', 100, 2 );

/**
 * Refuse HEIC and non-photo files sent through the box, with a clear message.
 *
 * @param array $file One $_FILES entry.
 * @return array
 */
function met_hello_child_album_upload_prefilter( $file ) {
	if ( ! met_hello_child_album_upload_active() ) {
		return $file;
	}

	$name = isset( $file['name'] ) ? (string) $file['name'] : '';
	$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
	$type = isset( $file['type'] ) ? strtolower( (string) $file['type'] ) : '';

	if ( in_array( $ext, array( 'heic', 'heif' ), true ) || in_array( $type, array( 'image/heic', 'image/heif' ), true ) ) {
		$file['error'] = __( 'HEIC photos cannot be used here. Please save the photo as JPG and add it again.', 'met-hello-child' );

		return $file;
	}

	$check = wp_check_filetype( $name );
	if ( empty( $check['type'] ) || 0 !== strpos( $check['type'], 'image/' ) ) {
		$file['error'] = __( 'Only photos can be added to an album. Please choose a JPG, PNG or WebP file.', 'met-hello-child' );
	}

	return $file;
}
add_filter( 'wp_handle_upload_prefilter', 'met_hello_child_album_upload_prefilter' );

/**
 * Make a WebP copy of a photo: rotation fixed, at most 2048px, quality 80, camera
 * data removed. The source file is deleted when the copy worked.
 *
 * @param string $source        Absolute path of the JPEG, PNG or WebP photo.
 * @param bool   $delete_source Delete the source after a good copy.
 * @return string|false Path of the WebP file, or false when it could not be made.
 */
function met_hello_child_album_make_webp( $source, $delete_source = true ) {
	if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		return false;
	}

	$editor = wp_get_image_editor( $source );
	if ( is_wp_error( $editor ) ) {
		return false;
	}

	// Fix the rotation from the camera, then resize only when it is bigger.
	if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
		$editor->maybe_exif_rotate();
	}

	$size = $editor->get_size();
	if ( ! empty( $size['width'] ) && max( $size['width'], $size['height'] ) > MET_HELLO_CHILD_ALBUM_MAX_SIDE ) {
		$resized = $editor->resize( MET_HELLO_CHILD_ALBUM_MAX_SIDE, MET_HELLO_CHILD_ALBUM_MAX_SIDE, false );
		if ( is_wp_error( $resized ) ) {
			return false;
		}
	}

	// Drop camera data now (Imagick keeps the color profile). The result is checked
	// again after the save.
	if ( $editor instanceof WP_Image_Editor_Imagick && method_exists( $editor, 'strip_meta' ) ) {
		try {
			$strip = new ReflectionMethod( $editor, 'strip_meta' );
			if ( PHP_VERSION_ID < 80100 ) {
				$strip->setAccessible( true ); // Needed before PHP 8.1, deprecated in 8.5.
			}
			$strip->invoke( $editor );
		} catch ( Exception $e ) {
			unset( $e ); // The chunk check below still removes it.
		}
	}

	$editor->set_quality( MET_HELLO_CHILD_ALBUM_QUALITY );

	$dir   = dirname( $source );
	$base  = preg_replace( '~-scaled$~', '', pathinfo( $source, PATHINFO_FILENAME ) );
	$name  = wp_unique_filename( $dir, $base . '.webp' );
	$saved = $editor->save( trailingslashit( $dir ) . $name, 'image/webp' );
	if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
		return false;
	}

	met_hello_child_strip_webp_metadata( $saved['path'] );

	if ( $delete_source && $saved['path'] !== $source && file_exists( $source ) ) {
		wp_delete_file( $source );
	}

	return $saved['path'];
}

/**
 * Convert the uploaded photo.
 *
 * @param array $upload Result of the upload: file, url and type, or error.
 * @return array The same array, pointing at the WebP file when it worked.
 */
function met_hello_child_album_convert_upload( $upload ) {
	met_hello_child_album_upload_result( '' );

	if ( ! met_hello_child_album_upload_active() || ! empty( $upload['error'] ) || empty( $upload['file'] ) || empty( $upload['type'] ) ) {
		return $upload;
	}
	if ( ! in_array( $upload['type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
		return $upload; // A GIF or another type: kept as it is.
	}

	// Quality 80 for this photo and its sub-sizes. Removed again in
	// met_hello_child_album_after_metadata().
	add_filter( 'wp_editor_set_quality', 'met_hello_child_album_quality', 99 );
	add_filter( 'wp_generate_attachment_metadata', 'met_hello_child_album_after_metadata', 99, 2 );

	$source = $upload['file'];
	$webp   = met_hello_child_album_make_webp( $source );
	if ( false === $webp ) {
		met_hello_child_album_upload_result( 'failed' );

		return $upload;
	}

	met_hello_child_album_upload_result( 'webp' );

	$upload['file'] = $webp;
	$upload['type'] = 'image/webp';
	if ( ! empty( $upload['url'] ) ) {
		$upload['url'] = str_replace( wp_basename( $source ), wp_basename( $webp ), $upload['url'] );
	}

	return $upload;
}
add_filter( 'wp_handle_upload', 'met_hello_child_album_convert_upload' );
add_filter( 'wp_handle_sideload', 'met_hello_child_album_convert_upload' );

/**
 * Remember on the new attachment what happened to it.
 *
 * @param int $attachment_id Attachment ID.
 */
function met_hello_child_album_mark_upload( $attachment_id ) {
	$result = met_hello_child_album_upload_result();
	if ( 'webp' === $result ) {
		update_post_meta( $attachment_id, '_met_album_webp', '1' );
	} elseif ( 'failed' === $result ) {
		update_post_meta( $attachment_id, '_met_album_convert_failed', '1' );
	}
	met_hello_child_album_upload_result( '' );
}
add_action( 'add_attachment', 'met_hello_child_album_mark_upload' );

/**
 * Give the media modal the "could not convert" flag.
 *
 * @param array   $response   Attachment data for JS.
 * @param WP_Post $attachment Attachment.
 * @return array
 */
function met_hello_child_album_attachment_js( $response, $attachment ) {
	// A box photo with JPEG files: repair it now. If that fails, the box says so.
	if ( met_hello_child_album_needs_repair( $attachment->ID ) ) {
		if ( false !== met_hello_child_album_repair( $attachment->ID ) ) {
			delete_post_meta( $attachment->ID, '_met_album_convert_failed' );
			$fresh = wp_prepare_attachment_for_js( $attachment->ID );
			if ( is_array( $fresh ) ) {
				$response = $fresh;
			}
		} else {
			update_post_meta( $attachment->ID, '_met_album_convert_failed', '1' );
		}
	}

	if ( '1' === (string) get_post_meta( $attachment->ID, '_met_album_convert_failed', true ) ) {
		$response['metAlbumFailed'] = true;
	}

	return $response;
}
add_filter( 'wp_prepare_attachment_for_js', 'met_hello_child_album_attachment_js', 10, 2 );
