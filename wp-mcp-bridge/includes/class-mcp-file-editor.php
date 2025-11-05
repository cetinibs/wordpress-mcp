<?php

namespace MCP_WP_Bridge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MCP_File_Editor {
	public static function read_file( $abs_path ) {
		if ( ! file_exists( $abs_path ) ) {
			return MCP_Utils::error( 'Dosya bulunamadı', 404 );
		}
		if ( ! is_readable( $abs_path ) ) {
			return MCP_Utils::error( 'Dosya okunamıyor', 403 );
		}
		$content = file_get_contents( $abs_path );
		return MCP_Utils::json_response( [ 'path' => $abs_path, 'content' => $content ] );
	}

	public static function write_file( $abs_path, $content ) {
		global $wp_filesystem;
		require_once ABSPATH . 'wp-admin/includes/file.php';
		WP_Filesystem();
		if ( ! $wp_filesystem ) {
			return MCP_Utils::error( 'WP_Filesystem başlatılamadı', 500 );
		}
		$dir = dirname( $abs_path );
		if ( ! $wp_filesystem->is_dir( $dir ) ) {
			return MCP_Utils::error( 'Dizin bulunamadı', 404 );
		}
		$ok = $wp_filesystem->put_contents( $abs_path, $content, FS_CHMOD_FILE );
		if ( ! $ok ) {
			return MCP_Utils::error( 'Dosya yazılamadı', 500 );
		}
		return MCP_Utils::json_response( [ 'path' => $abs_path, 'written' => true ] );
	}

	public static function list_files( $base_path, $extensions = [] ) {
		$results = [];
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base_path, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			/** @var \SplFileInfo $file */
			if ( $file->isFile() ) {
				$ext = strtolower( $file->getExtension() );
				if ( empty( $extensions ) || in_array( $ext, $extensions, true ) ) {
					$results[] = $file->getPathname();
				}
			}
		}
		return MCP_Utils::json_response( [ 'base' => $base_path, 'files' => $results ] );
	}
}
