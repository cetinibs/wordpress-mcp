<?php

namespace MCP_WP_Bridge;

use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MCP_REST_Controller {
	const NAMESPACE = 'mcp/v1';

	public static function register() {
		add_action( 'rest_api_init', [ __CLASS__, 'register_routes' ] );
		add_action( 'switch_theme', [ __CLASS__, 'flush_theme_cache' ] );
		add_action( 'activated_plugin', [ __CLASS__, 'flush_plugin_cache' ] );
		add_action( 'deactivated_plugin', [ __CLASS__, 'flush_plugin_cache' ] );
	}

	public static function register_routes() {
		register_rest_route( self::NAMESPACE, '/site', [
			'methods'  => WP_REST_Server::READABLE,
			'callback' => [ __CLASS__, 'get_site' ],
			'permission_callback' => [ __CLASS__, 'check_auth_read' ],
		] );

		register_rest_route( self::NAMESPACE, '/posts', [
			'methods'  => WP_REST_Server::CREATABLE,
			'callback' => [ __CLASS__, 'create_post' ],
			'permission_callback' => [ __CLASS__, 'check_auth_write' ],
		] );

		register_rest_route( self::NAMESPACE, '/pages', [
			'methods'  => WP_REST_Server::CREATABLE,
			'callback' => [ __CLASS__, 'create_page' ],
			'permission_callback' => [ __CLASS__, 'check_auth_write' ],
		] );

		register_rest_route( self::NAMESPACE, '/media', [
			'methods'  => WP_REST_Server::CREATABLE,
			'callback' => [ __CLASS__, 'upload_media' ],
			'permission_callback' => [ __CLASS__, 'check_auth_write' ],
		] );

		register_rest_route( self::NAMESPACE, '/themes', [
			'methods'  => WP_REST_Server::READABLE,
			'callback' => [ __CLASS__, 'list_themes' ],
			'permission_callback' => [ __CLASS__, 'check_auth_admin' ],
		] );
		register_rest_route( self::NAMESPACE, '/themes/(?P<stylesheet>[a-zA-Z0-9_-]+)/activate', [
			'methods'  => WP_REST_Server::EDITABLE,
			'callback' => [ __CLASS__, 'activate_theme' ],
			'permission_callback' => [ __CLASS__, 'check_auth_admin' ],
		] );

		register_rest_route( self::NAMESPACE, '/plugins', [
			'methods'  => WP_REST_Server::READABLE,
			'callback' => [ __CLASS__, 'list_plugins' ],
			'permission_callback' => [ __CLASS__, 'check_auth_admin' ],
		] );
		register_rest_route( self::NAMESPACE, '/plugins/(?P<plugin>[^\/]+\/[\w\.-]+)/(?P<action>activate|deactivate)', [
			'methods'  => WP_REST_Server::EDITABLE,
			'callback' => [ __CLASS__, 'toggle_plugin' ],
			'permission_callback' => [ __CLASS__, 'check_auth_admin' ],
		] );

		register_rest_route( self::NAMESPACE, '/files', [
			'methods'  => WP_REST_Server::READABLE,
			'callback' => [ __CLASS__, 'list_files' ],
			'permission_callback' => [ __CLASS__, 'check_auth_admin' ],
		] );
		register_rest_route( self::NAMESPACE, '/file', [
			'methods'  => WP_REST_Server::READABLE,
			'callback' => [ __CLASS__, 'read_file' ],
			'permission_callback' => [ __CLASS__, 'check_auth_admin' ],
		] );
		register_rest_route( self::NAMESPACE, '/file', [
			'methods'  => WP_REST_Server::EDITABLE,
			'callback' => [ __CLASS__, 'write_file' ],
			'permission_callback' => [ __CLASS__, 'check_auth_admin' ],
		] );
	}

	public static function flush_theme_cache() { delete_transient( 'mcp_theme_list' ); }
	public static function flush_plugin_cache() { delete_transient( 'mcp_plugin_list' ); }

	private static function guard_rate_limit( \WP_REST_Request $request ): ?\WP_Error {
		$fingerprint = MCP_Utils::client_fingerprint( $request );
		$ok = MCP_Utils::rate_limit_check( $fingerprint );
		if ( ! $ok ) {
			MCP_Utils::log_event( 'rate_limited', [ 'route' => $request->get_route() ] );
			return MCP_Utils::error( 'Çok fazla istek, daha sonra deneyin', 429, 'mcp_rate_limited' );
		}
		return null;
	}

	public static function check_auth_read( $request ) {
		if ( $err = self::guard_rate_limit( $request ) ) { return $err; }
		return MCP_Auth::validate_request( $request );
	}
	public static function check_auth_write( $request ) {
		if ( $err = self::guard_rate_limit( $request ) ) { return $err; }
		return MCP_Auth::validate_request( $request ) && is_user_logged_in() && MCP_Utils::current_user_can_or( 'edit_posts' );
	}
	public static function check_auth_admin( $request ) {
		if ( $err = self::guard_rate_limit( $request ) ) { return $err; }
		return MCP_Auth::validate_request( $request ) && is_user_logged_in() && MCP_Utils::current_user_can_or( 'manage_options' );
	}

	public static function get_site( $request ) {
		MCP_Utils::log_event( 'get_site', [ 'route' => $request->get_route() ] );
		return MCP_Utils::json_response( MCP_Utils::get_site_info() );
	}

	private static function normalize_status( $status ) {
		$allowed = [ 'draft', 'publish' ];
		$status = sanitize_key( (string) $status );
		return in_array( $status, $allowed, true ) ? $status : 'draft';
	}

	public static function create_post( $request ) {
		$params = $request->get_json_params();
		$title = isset( $params['title'] ) ? sanitize_text_field( $params['title'] ) : '';
		$content = isset( $params['content'] ) ? wp_kses_post( $params['content'] ) : '';
		$status = self::normalize_status( $params['status'] ?? 'draft' );
		$slug = isset( $params['slug'] ) ? sanitize_title( $params['slug'] ) : '';
		$post_id = wp_insert_post( [
			'post_title' => $title,
			'post_content' => $content,
			'post_status' => $status,
			'post_type' => 'post',
			'post_name' => $slug,
		], true );
		if ( is_wp_error( $post_id ) ) {
			MCP_Utils::log_event( 'create_post_error', [ 'error' => $post_id->get_error_message() ] );
			return MCP_Utils::error( $post_id->get_error_message(), 400 );
		}
		MCP_Utils::log_event( 'create_post_ok', [ 'id' => $post_id ] );
		return MCP_Utils::json_response( [ 'id' => $post_id, 'link' => get_permalink( $post_id ) ], 201 );
	}

	public static function create_page( $request ) {
		$params = $request->get_json_params();
		$title = isset( $params['title'] ) ? sanitize_text_field( $params['title'] ) : '';
		$content = isset( $params['content'] ) ? wp_kses_post( $params['content'] ) : '';
		$status = self::normalize_status( $params['status'] ?? 'draft' );
		$slug = isset( $params['slug'] ) ? sanitize_title( $params['slug'] ) : '';
		$post_id = wp_insert_post( [
			'post_title' => $title,
			'post_content' => $content,
			'post_status' => $status,
			'post_type' => 'page',
			'post_name' => $slug,
		], true );
		if ( is_wp_error( $post_id ) ) {
			MCP_Utils::log_event( 'create_page_error', [ 'error' => $post_id->get_error_message() ] );
			return MCP_Utils::error( $post_id->get_error_message(), 400 );
		}
		MCP_Utils::log_event( 'create_page_ok', [ 'id' => $post_id ] );
		return MCP_Utils::json_response( [ 'id' => $post_id, 'link' => get_permalink( $post_id ) ], 201 );
	}

	public static function upload_media( $request ) {
		$params = $request->get_json_params();
		$title = isset( $params['title'] ) ? sanitize_text_field( $params['title'] ) : '';
		$filename = isset( $params['filename'] ) ? sanitize_file_name( $params['filename'] ) : 'image.jpg';
		$url = isset( $params['url'] ) ? esc_url_raw( $params['url'] ) : '';
		$base64 = isset( $params['base64'] ) ? $params['base64'] : '';

		if ( empty( $url ) && empty( $base64 ) ) {
			return MCP_Utils::error( 'url veya base64 gerekli', 400 );
		}

		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$attachment_id = 0;
		if ( $url ) {
			$tmp = download_url( $url );
			if ( is_wp_error( $tmp ) ) {
				return MCP_Utils::error( 'Görsel indirilemedi', 400 );
			}
			$file_array = [
				'name' => $filename,
				'tmp_name' => $tmp,
			];
			$attachment_id = media_handle_sideload( $file_array, 0, $title );
			@unlink( $tmp );
		} else {
			if ( strlen( $base64 ) > 7_000_000 ) {
				return MCP_Utils::error( 'Dosya çok büyük', 413 );
			}
			$decoded = base64_decode( $base64 );
			if ( false === $decoded ) {
				return MCP_Utils::error( 'Base64 çözülemedi', 400 );
			}
			$upload = wp_upload_bits( $filename, null, $decoded );
			if ( ! empty( $upload['error'] ) ) {
				return MCP_Utils::error( 'Yükleme hatası', 500 );
			}
			$filetype = wp_check_filetype( $upload['file'], null );
			$attachment_id = wp_insert_attachment( [
				'post_mime_type' => $filetype['type'],
				'post_title' => $title ? $title : sanitize_file_name( $filename ),
				'post_content' => '',
				'post_status' => 'inherit',
			], $upload['file'] );
			require_once ABSPATH . 'wp-admin/includes/image.php';
			$attach_data = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
			wp_update_attachment_metadata( $attachment_id, $attach_data );
		}

		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			return MCP_Utils::error( 'Ek oluşturulamadı', 500 );
		}

		MCP_Utils::log_event( 'upload_media_ok', [ 'id' => $attachment_id ] );
		return MCP_Utils::json_response( [
			'id' => $attachment_id,
			'url' => wp_get_attachment_url( $attachment_id ),
		], 201 );
	}

	public static function list_themes( $request ) {
		require_once ABSPATH . 'wp-includes/theme.php';
		$cached = get_transient( 'mcp_theme_list' );
		if ( $cached ) { return MCP_Utils::json_response( [ 'themes' => $cached ] ); }
		$themes = wp_get_themes();
		$current = wp_get_theme();
		$out = [];
		foreach ( $themes as $stylesheet => $theme ) {
			$out[] = [
				'stylesheet' => $stylesheet,
				'name' => $theme->get( 'Name' ),
				'active' => $current->get_stylesheet() === $stylesheet,
			];
		}
		set_transient( 'mcp_theme_list', $out, 300 );
		return MCP_Utils::json_response( [ 'themes' => $out ] );
	}

	public static function activate_theme( $request ) {
		$stylesheet = sanitize_text_field( $request['stylesheet'] );
		switch_theme( $stylesheet );
		self::flush_theme_cache();
		MCP_Utils::log_event( 'activate_theme', [ 'stylesheet' => $stylesheet ] );
		return MCP_Utils::json_response( [ 'activated' => $stylesheet ] );
	}

	public static function list_plugins( $request ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$cached = get_transient( 'mcp_plugin_list' );
		if ( $cached ) { return MCP_Utils::json_response( [ 'plugins' => $cached ] ); }
		$all = get_plugins();
		$active = get_option( 'active_plugins', [] );
		$plugins = [];
		foreach ( $all as $file => $data ) {
			$plugins[] = [
				'file' => $file,
				'name' => $data['Name'],
				'active' => in_array( $file, $active, true ),
			];
		}
		set_transient( 'mcp_plugin_list', $plugins, 300 );
		return MCP_Utils::json_response( [ 'plugins' => $plugins ] );
	}

	public static function toggle_plugin( $request ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugin = sanitize_text_field( $request['plugin'] );
		$action = sanitize_text_field( $request['action'] );
		if ( $action === 'activate' ) {
			$err = activate_plugin( $plugin );
			if ( is_wp_error( $err ) ) {
				return MCP_Utils::error( $err->get_error_message(), 400 );
			}
			self::flush_plugin_cache();
			MCP_Utils::log_event( 'activate_plugin', [ 'plugin' => $plugin ] );
			return MCP_Utils::json_response( [ 'activated' => $plugin ] );
		}
		deactivate_plugins( [ $plugin ] );
		self::flush_plugin_cache();
		MCP_Utils::log_event( 'deactivate_plugin', [ 'plugin' => $plugin ] );
		return MCP_Utils::json_response( [ 'deactivated' => $plugin ] );
	}

	public static function list_files( $request ) {
		$context = sanitize_text_field( $request->get_param( 'context' ) );
		$target = sanitize_text_field( $request->get_param( 'target' ) );
		$exts = $request->get_param( 'ext' );
		$extensions = is_array( $exts ) ? array_map( 'sanitize_text_field', $exts ) : [];

		if ( $context === 'theme' ) {
			$theme = wp_get_theme( $target );
			if ( ! $theme->exists() ) {
				return MCP_Utils::error( 'Tema bulunamadı', 404 );
			}
			$base = $theme->get_stylesheet_directory();
		} elseif ( $context === 'plugin' ) {
			$base = WP_PLUGIN_DIR . '/' . $target;
			if ( ! is_dir( $base ) ) {
				return MCP_Utils::error( 'Eklenti dizini bulunamadı', 404 );
			}
		} else {
			return MCP_Utils::error( 'Geçersiz context', 400 );
		}

		return MCP_File_Editor::list_files( $base, $extensions );
	}

	public static function read_file( $request ) {
		$path = $request->get_param( 'path' );
		$abs = self::normalize_path( $path );
		if ( ! $abs ) {
			return MCP_Utils::error( 'Geçersiz yol', 400 );
		}
		return MCP_File_Editor::read_file( $abs );
	}

	public static function write_file( $request ) {
		$params = $request->get_json_params();
		$path = isset( $params['path'] ) ? $params['path'] : '';
		$content = isset( $params['content'] ) ? $params['content'] : '';
		$abs = self::normalize_path( $path );
		if ( ! $abs ) {
			return MCP_Utils::error( 'Geçersiz yol', 400 );
		}
		return MCP_File_Editor::write_file( $abs, $content );
	}

	private static function normalize_path( $raw ) {
		$raw = wp_normalize_path( $raw );
		$allowed_roots = [
			wp_normalize_path( get_stylesheet_directory() ),
			wp_normalize_path( WP_PLUGIN_DIR ),
		];
		$abs = wp_normalize_path( $raw );
		if ( 0 !== strpos( $abs, '/' ) && ! preg_match( '#^[A-Za-z]:/#', $abs ) ) {
			$theme_try = wp_normalize_path( trailingslashit( get_stylesheet_directory() ) . ltrim( $abs, '/' ) );
			$plugin_try = wp_normalize_path( trailingslashit( WP_PLUGIN_DIR ) . ltrim( $abs, '/' ) );
			if ( file_exists( $theme_try ) ) { $abs = $theme_try; }
			elseif ( file_exists( $plugin_try ) ) { $abs = $plugin_try; }
		}
		$abs = realpath( $abs );
		if ( ! $abs ) { return null; }
		$abs = wp_normalize_path( $abs );
		foreach ( $allowed_roots as $root ) {
			if ( strpos( $abs, $root ) === 0 ) {
				return $abs;
			}
		}
		return null;
	}
}
