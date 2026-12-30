<?php
/**
 * Decides whether an address is accepted.
 *
 * @package Mailvetted
 */

defined( 'ABSPATH' ) || exit;

/**
 * Verifies an address (once per day per address) and turns the result into an error message or null.
 */
final class Mailvetted_Checker {

	/**
	 * Returns an error message for a rejected address, or null when it is accepted.
	 *
	 * @param string $email  The address.
	 * @param string $source Which form asked (for the statistics).
	 * @return string|null
	 */
	public static function error_for( $email, $source = '' ) {
		$email = trim( (string) $email );
		if ( '' === $email || '' === Mailvetted_Settings::get( 'api_key' ) ) {
			return null;
		}
		// Let site owners skip addresses (for example their own domain).
		if ( apply_filters( 'mailvetted_skip', false, $email, $source ) ) {
			return null;
		}
		$result = self::verify( $email );
		if ( null === $result ) {
			return null; // The API couldn't answer: never block a real user because of us.
		}
		$reason = self::rejection( $result );
		if ( null === $reason ) {
			return null;
		}
		self::count( $source );
		$message = self::message( $reason, isset( $result['did_you_mean'] ) ? (string) $result['did_you_mean'] : '' );
		return (string) apply_filters( 'mailvetted_error_message', $message, $reason, $result, $source );
	}

	/**
	 * Verify with a one-day cache. Null when the API couldn't answer.
	 *
	 * @param string $email Address.
	 * @return array|null
	 */
	public static function verify( $email ) {
		$cache_key = 'mailvetted_' . substr( hash( 'sha256', strtolower( $email ) ), 0, 32 );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$res = Mailvetted_Api::get( '/api/v1/verify', array( 'email' => $email ), (int) Mailvetted_Settings::get( 'timeout' ) );
		if ( is_wp_error( $res ) ) {
			return self::unavailable( $email );
		}
		if ( 422 === $res['status'] ) {
			return array(
				'email'  => $email,
				'state'  => 'undeliverable',
				'reason' => 'invalid_format',
			);
		}
		if ( 200 !== $res['status'] || empty( $res['body']['state'] ) ) {
			return self::unavailable( $email );
		}
		$result = $res['body'];
		if ( 'unknown' !== $result['state'] ) {
			set_transient( $cache_key, $result, DAY_IN_SECONDS );
		}
		return $result;
	}

	/**
	 * What to do when the API can't answer.
	 *
	 * @param string $email Address.
	 * @return array|null
	 */
	private static function unavailable( $email ) {
		if ( Mailvetted_Settings::get( 'fail_open' ) ) {
			return null;
		}
		return array(
			'email' => $email,
			'state' => 'unknown',
		);
	}

	/**
	 * Which reason rejects this result, if any.
	 *
	 * @param array $r API result.
	 * @return string|null
	 */
	public static function rejection( array $r ) {
		$state  = isset( $r['state'] ) ? $r['state'] : 'unknown';
		$reason = isset( $r['reason'] ) ? $r['reason'] : '';
		// The API reports disposable and role addresses as "undeliverable" without asking the mail server,
		// so they follow their own settings instead of being treated as non-existent.
		if ( ! empty( $r['disposable'] ) || 'disposable' === $reason ) {
			return Mailvetted_Settings::get( 'block_disposable' ) ? 'disposable' : null;
		}
		if ( ! empty( $r['role'] ) || 'role_based' === $reason ) {
			return Mailvetted_Settings::get( 'block_role' ) ? 'role' : null;
		}
		if ( 'undeliverable' === $state ) {
			$category = isset( $r['category'] ) ? $r['category'] : '';
			return in_array( $category, array( 'do_not_mail', 'spam_trap', 'abuse' ), true ) ? 'blocked' : 'undeliverable';
		}
		$catch_all = ! empty( $r['accept_all'] ) || ( isset( $r['category'] ) && 'catch_all' === $r['category'] );
		if ( $catch_all && Mailvetted_Settings::get( 'block_catch_all' ) ) {
			return 'catch_all';
		}
		if ( 'risky' === $state && Mailvetted_Settings::get( 'block_risky' ) ) {
			return 'risky';
		}
		if ( 'unknown' === $state && Mailvetted_Settings::get( 'block_unknown' ) ) {
			return 'unknown';
		}
		return null;
	}

	/**
	 * The message shown under the field.
	 *
	 * @param string $reason     Rejection reason.
	 * @param string $suggestion Typo suggestion from the API.
	 * @return string
	 */
	public static function message( $reason, $suggestion = '' ) {
		if ( '' !== $suggestion ) {
			/* translators: %s: the corrected email address */
			return sprintf( __( 'Did you mean %s?', 'mailvetted' ), $suggestion );
		}
		$messages = array(
			'undeliverable' => __( 'This email address does not exist. Please check it.', 'mailvetted' ),
			'disposable'    => __( 'Please use a permanent email address, not a disposable one.', 'mailvetted' ),
			'role'          => __( 'Please use a personal address, not a shared one like info@.', 'mailvetted' ),
			'catch_all'     => __( 'We could not confirm this email address. Please use another one.', 'mailvetted' ),
			'risky'         => __( 'This email address looks risky. Please use another one.', 'mailvetted' ),
			'blocked'       => __( 'This email address cannot be used here. Please use another one.', 'mailvetted' ),
			'unknown'       => __( 'We could not verify this email address right now. Please try again.', 'mailvetted' ),
		);
		return isset( $messages[ $reason ] ) ? $messages[ $reason ] : $messages['undeliverable'];
	}

	/**
	 * Count a blocked address for the settings page (per day, last 30 days, no addresses stored).
	 *
	 * @param string $source Form type.
	 */
	private static function count( $source ) {
		$stats = get_option( 'mailvetted_stats', array() );
		$stats = is_array( $stats ) ? $stats : array();
		$day   = gmdate( 'Y-m-d' );
		$src   = sanitize_key( $source ? $source : 'other' );
		if ( ! isset( $stats[ $day ] ) || ! is_array( $stats[ $day ] ) ) {
			$stats[ $day ] = array();
		}
		$stats[ $day ][ $src ] = ( isset( $stats[ $day ][ $src ] ) ? (int) $stats[ $day ][ $src ] : 0 ) + 1;
		$cutoff                = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		foreach ( array_keys( $stats ) as $d ) {
			if ( $d < $cutoff ) {
				unset( $stats[ $d ] );
			}
		}
		update_option( 'mailvetted_stats', $stats, false );
	}
}
