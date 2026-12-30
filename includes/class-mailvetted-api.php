<?php
/**
 * Talks to the Mailvetted API.
 *
 * @package Mailvetted
 */

defined( 'ABSPATH' ) || exit;

/**
 * Minimal API client on top of the WordPress HTTP API.
 */
final class Mailvetted_Api {

	/**
	 * API base URL. Can be changed with the mailvetted_api_base filter (for testing).
	 *
	 * @return string
	 */
	private static function base() {
		return untrailingslashit( (string) apply_filters( 'mailvetted_api_base', 'https://mailvetted.com' ) );
	}

	/**
	 * GET an API endpoint.
	 *
	 * @param string $path    Path such as /api/v1/verify.
	 * @param array  $query   Query arguments.
	 * @param int    $timeout Seconds.
	 * @return array{status:int, body:array}|WP_Error
	 */
	public static function get( $path, array $query = array(), $timeout = 10 ) {
		$key = Mailvetted_Settings::get( 'api_key' );
		if ( '' === $key ) {
			return new WP_Error( 'mailvetted_no_key', __( 'No API key is set.', 'mailvetted' ) );
		}
		$url      = add_query_arg( array_map( 'rawurlencode', $query ), self::base() . $path );
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => max( 2, (int) $timeout ),
				'headers' => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
					'X-Client'      => 'mailvetted-wordpress/' . MAILVETTED_VERSION,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => is_array( $body ) ? $body : array(),
		);
	}
}
