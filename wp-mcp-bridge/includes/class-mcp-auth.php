<?php

namespace MCP_WP_Bridge;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MCP_Auth {
	const HEADER = 'HTTP_X_MCP_TOKEN';

	public static function validate_request( \WP_REST_Request $request ) {
		$stored = get_option( 'mcp_bridge_token' );
		if ( empty( $stored ) ) {
			return false; // Token zorunlu
		}
		$provided = self::get_token_from_request( $request );
		if ( ! $provided || ! hash_equals( $stored, $provided ) ) {
			return false;
		}
		// MFA etkinse OTP kontrolü
		if ( MCP_MFA::is_enabled() ) {
			$otp = $request->get_header( 'X-MCP-OTP' );
			if ( empty( $otp ) || ! MCP_MFA::verify_otp( $otp ) ) {
				return false;
			}
		}
		return true;
	}

	public static function get_token_from_request( \WP_REST_Request $request ) {
		$token = $request->get_header( 'X-MCP-Token' );
		if ( $token ) {
			return $token;
		}
		return isset( $_SERVER[ self::HEADER ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ self::HEADER ] ) ) : '';
	}
}

