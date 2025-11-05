<?php

namespace MCP_WP_Bridge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MCP_Utils {
	public static function json_response( $data, $status = 200 ) {
		return new \WP_REST_Response( $data, $status );
	}

	public static function error( $message, $status = 400, $code = 'mcp_error' ) {
		return new \WP_Error( $code, $message, [ 'status' => $status ] );
	}

	public static function current_user_can_or( $capability, $fallback_cap = 'manage_options' ) {
		return current_user_can( $capability ) || current_user_can( $fallback_cap );
	}

	public static function sanitize_relaxed_html( $html ) {
		global $allowedposttags;
		return wp_kses( $html, $allowedposttags );
	}

	public static function get_site_info() {
		$cache_key = 'mcp_site_info';
		$cached = get_transient( $cache_key );
		if ( $cached ) { return $cached; }
		$data = [
			'site_url' => site_url(),
			'home_url' => home_url(),
			'wp_version' => get_bloginfo( 'version' ),
			'php_version' => phpversion(),
			'language' => get_bloginfo( 'language' ),
		];
		set_transient( $cache_key, $data, 300 );
		return $data;
	}

	public static function client_fingerprint( \WP_REST_Request $request ): string {
		$ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
		$token = $request->get_header( 'X-MCP-Token' ) ?: '';
		return hash( 'sha256', $ip . '|' . $token );
	}

	public static function rate_limit_check( string $key, ?int $max = null, ?int $windowSecs = null ): bool {
		$max = $max ?? (int) get_option( 'mcp_bridge_rate_max', 60 );
		$windowSecs = $windowSecs ?? (int) get_option( 'mcp_bridge_rate_window', 300 );
		$now = time();
		$bucketKey = 'mcp_rl_' . md5( $key . '|' . floor( $now / $windowSecs ) );
		$count = (int) get_transient( $bucketKey );
		if ( $count >= $max ) {
			return false;
		}
		set_transient( $bucketKey, $count + 1, $windowSecs );
		return true;
	}

	public static function log_event( string $event, array $context = [] ): void {
		if ( ! get_option( 'mcp_bridge_logging_enabled', false ) ) { return; }
		$line = sprintf( '[MCP] %s %s', $event, wp_json_encode( $context ) );
		error_log( $line );
		do_action( 'mcp_bridge_event', $event, $context );
	}
}
