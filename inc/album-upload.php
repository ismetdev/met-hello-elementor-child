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

	$dir = trailingslashit( dirname( get_attached_file( $attachment_id ) ) );
	met_hello_child_strip_webp_metadata( get_attached_file( $attachment_id ) );
	if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
		foreach ( $metadata['sizes'] as $size ) {
			if ( ! empty( $size['file'] ) ) {
				met_hello_child_strip_webp_metadata( $dir . $size['file'] );
			}
		}
	}

	return $metadata;
}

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
	$fail   = static function () {
		met_hello_child_album_upload_result( 'failed' );
	};

	if ( ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
		$fail();

		return $upload;
	}

	$editor = wp_get_image_editor( $source );
	if ( is_wp_error( $editor ) ) {
		$fail();

		return $upload;
	}

	// Fix the rotation from the camera, then resize only when it is bigger.
	if ( method_exists( $editor, 'maybe_exif_rotate' ) ) {
		$editor->maybe_exif_rotate();
	}

	$size = $editor->get_size();
	if ( ! empty( $size['width'] ) && max( $size['width'], $size['height'] ) > MET_HELLO_CHILD_ALBUM_MAX_SIDE ) {
		$resized = $editor->resize( MET_HELLO_CHILD_ALBUM_MAX_SIDE, MET_HELLO_CHILD_ALBUM_MAX_SIDE, false );
		if ( is_wp_error( $resized ) ) {
			$fail();

			return $upload;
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
	$base  = pathinfo( $source, PATHINFO_FILENAME );
	$name  = wp_unique_filename( $dir, $base . '.webp' );
	$saved = $editor->save( trailingslashit( $dir ) . $name, 'image/webp' );
	if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! file_exists( $saved['path'] ) ) {
		$fail();

		return $upload;
	}

	met_hello_child_strip_webp_metadata( $saved['path'] );

	if ( $saved['path'] !== $source && file_exists( $source ) ) {
		wp_delete_file( $source );
	}

	met_hello_child_album_upload_result( 'webp' );

	$upload['file'] = $saved['path'];
	$upload['type'] = 'image/webp';
	if ( ! empty( $upload['url'] ) ) {
		$upload['url'] = str_replace( wp_basename( $source ), wp_basename( $saved['path'] ), $upload['url'] );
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
	if ( '1' === (string) get_post_meta( $attachment->ID, '_met_album_convert_failed', true ) ) {
		$response['metAlbumFailed'] = true;
	}

	return $response;
}
add_filter( 'wp_prepare_attachment_for_js', 'met_hello_child_album_attachment_js', 10, 2 );
