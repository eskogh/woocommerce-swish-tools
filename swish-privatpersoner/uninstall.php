<?php
/**
 * Uninstall cleanup for Swish Privatpersoner
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

$upload = wp_upload_dir();
if ( empty( $upload['error'] ) ) {
    $dir = trailingslashit( $upload['basedir'] ) . 'swish-qr';
    if ( is_dir( $dir ) ) {
        // Recursively delete the swish-qr folder
        require_once ABSPATH . 'wp-admin/includes/file.php';
        global $wp_filesystem;
        WP_Filesystem();
        if ( $wp_filesystem ) {
            $wp_filesystem->rmdir( $dir, true );
        } else {
            // Fallback: best-effort removal
            $files = @scandir( $dir );
            if ( is_array( $files ) ) {
                foreach ( $files as $f ) {
                    if ( $f === '.' || $f === '..' ) continue;
                    @unlink( $dir . DIRECTORY_SEPARATOR . $f );
                }
            }
            @rmdir( $dir );
        }
    }
}
