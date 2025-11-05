<?php

namespace MCP_WP_Bridge_Tests;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use MCP_WP_Bridge\MCP_REST_Controller;
use MCP_WP_Bridge\MCP_Utils;

class RestControllerTest extends TestCase {
	protected function setUp(): void {
		Monkey\setUp();
	}
	protected function tearDown(): void {
		Monkey\tearDown();
	}

	public function test_check_auth_read_rate_limited_returns_wp_error() {
		\Brain\Monkey\Functions\when( 'get_option' )->alias( function( $key ){ return 'tok'; } );
		\Brain\Monkey\Functions\when( 'is_user_logged_in' )->justReturn( true );
		\Brain\Monkey\Functions\when( 'current_user_can' )->justReturn( true );
		
		// Simulate rate limit maxed: set_transient/get_transient
		$bucket = [];
		\Brain\Monkey\Functions\when( 'get_transient' )->alias( function( $k ) use (&$bucket){ return $bucket[$k] ?? 60; } );
		\Brain\Monkey\Functions\when( 'set_transient' )->alias( function( $k,$v,$e ) use (&$bucket){ $bucket[$k]=$v; return true; } );
		\Brain\Monkey\Functions\when( 'error_log' )->justReturn( true );
		\Brain\Monkey\Functions\when( 'do_action' )->justReturn( null );

		$request = new class {
			public function get_header($h){ return $h==='X-MCP-Token' ? 'tok' : null; }
			public function get_route(){ return '/mcp/v1/site'; }
		};
		$resp = MCP_REST_Controller::check_auth_read( $request );
		self::assertInstanceOf( \WP_Error::class, $resp );
	}
}
