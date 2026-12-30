<?php
/**
 * Hooks into forms.
 *
 * @package Mailvetted
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the check to each enabled form plugin.
 */
final class Mailvetted_Integrations {

	/**
	 * Form integrations: key => label. Only enabled ones are hooked.
	 *
	 * @return array<string,string>
	 */
	public static function all() {
		return array(
			'register'    => __( 'WordPress registration', 'mailvetted' ),
			'woocommerce' => __( 'WooCommerce checkout and account registration', 'mailvetted' ),
			'cf7'         => __( 'Contact Form 7', 'mailvetted' ),
			'wpforms'     => __( 'WPForms', 'mailvetted' ),
			'gravity'     => __( 'Gravity Forms', 'mailvetted' ),
			'elementor'   => __( 'Elementor Pro forms', 'mailvetted' ),
			'comments'    => __( 'Comments (visitors who are not logged in)', 'mailvetted' ),
		);
	}

	/**
	 * Whether the plugin behind an integration is installed and active.
	 *
	 * @param string $key Integration key.
	 * @return bool
	 */
	public static function available( $key ) {
		switch ( $key ) {
			case 'woocommerce':
				return class_exists( 'WooCommerce' );
			case 'cf7':
				return defined( 'WPCF7_VERSION' );
			case 'wpforms':
				return function_exists( 'wpforms' );
			case 'gravity':
				return class_exists( 'GFForms' );
			case 'elementor':
				return defined( 'ELEMENTOR_PRO_VERSION' );
			default:
				return true;
		}
	}

	/**
	 * Hook the enabled integrations.
	 */
	public static function register() {
		$on = (array) Mailvetted_Settings::get( 'integrations' );
		if ( in_array( 'register', $on, true ) ) {
			add_filter( 'registration_errors', array( __CLASS__, 'registration' ), 20, 3 );
		}
		if ( in_array( 'woocommerce', $on, true ) ) {
			add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'woo_checkout' ), 20, 2 );
			add_filter( 'woocommerce_registration_errors', array( __CLASS__, 'registration' ), 20, 3 );
		}
		if ( in_array( 'cf7', $on, true ) ) {
			add_filter( 'wpcf7_validate_email', array( __CLASS__, 'cf7' ), 20, 2 );
			add_filter( 'wpcf7_validate_email*', array( __CLASS__, 'cf7' ), 20, 2 );
		}
		if ( in_array( 'wpforms', $on, true ) ) {
			add_action( 'wpforms_process_validate_email', array( __CLASS__, 'wpforms' ), 20, 3 );
		}
		if ( in_array( 'gravity', $on, true ) ) {
			add_filter( 'gform_field_validation', array( __CLASS__, 'gravity' ), 20, 4 );
		}
		if ( in_array( 'elementor', $on, true ) ) {
			add_action( 'elementor_pro/forms/validation/email', array( __CLASS__, 'elementor' ), 20, 3 );
		}
		if ( in_array( 'comments', $on, true ) ) {
			add_filter( 'pre_comment_approved', array( __CLASS__, 'comment' ), 20, 2 );
		}
	}

	/**
	 * WordPress and WooCommerce registration.
	 *
	 * @param WP_Error $errors Errors so far.
	 * @param string   $login  Username.
	 * @param string   $email  Email.
	 * @return WP_Error
	 */
	public static function registration( $errors, $login, $email ) {
		if ( is_wp_error( $errors ) && ! $errors->has_errors() ) {
			$source = 'woocommerce_registration_errors' === current_filter() ? 'woocommerce' : 'register';
			$msg    = Mailvetted_Checker::error_for( $email, $source );
			if ( $msg ) {
				$errors->add( 'mailvetted', $msg );
			}
		}
		return $errors;
	}

	/**
	 * WooCommerce checkout.
	 *
	 * @param array    $data   Posted checkout data.
	 * @param WP_Error $errors Errors.
	 */
	public static function woo_checkout( $data, $errors ) {
		if ( empty( $data['billing_email'] ) || ( is_wp_error( $errors ) && $errors->has_errors() ) ) {
			return;
		}
		$msg = Mailvetted_Checker::error_for( $data['billing_email'], 'woocommerce' );
		if ( $msg ) {
			$errors->add( 'validation', $msg, array( 'id' => 'billing_email' ) );
		}
	}

	/**
	 * Contact Form 7 email fields.
	 *
	 * @param WPCF7_Validation $result Validation result.
	 * @param WPCF7_FormTag    $tag    Field.
	 * @return WPCF7_Validation
	 */
	public static function cf7( $result, $tag ) {
		$name = isset( $tag->name ) ? (string) $tag->name : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Contact Form 7 verifies the submission itself.
		$value = isset( $_POST[ $name ] ) ? sanitize_email( wp_unslash( $_POST[ $name ] ) ) : '';
		if ( '' !== $value && $result->is_valid( $name ) ) {
			$msg = Mailvetted_Checker::error_for( $value, 'cf7' );
			if ( $msg ) {
				$result->invalidate( $tag, $msg );
			}
		}
		return $result;
	}

	/**
	 * WPForms email fields.
	 *
	 * @param int          $field_id     Field id.
	 * @param string|array $field_submit Value (array when the confirmation field is on).
	 * @param array        $form_data    Form.
	 */
	public static function wpforms( $field_id, $field_submit, $form_data ) {
		$value   = is_array( $field_submit ) ? (string) reset( $field_submit ) : (string) $field_submit;
		$form    = isset( $form_data['id'] ) ? (int) $form_data['id'] : 0;
		$process = wpforms()->obj( 'process' );
		if ( '' === trim( $value ) || ! $process || ! empty( $process->errors[ $form ][ $field_id ] ) ) {
			return;
		}
		$msg = Mailvetted_Checker::error_for( $value, 'wpforms' );
		if ( $msg ) {
			$process->errors[ $form ][ $field_id ] = $msg;
		}
	}

	/**
	 * Gravity Forms email fields.
	 *
	 * @param array        $result Validation result.
	 * @param string|array $value  Value (array when the confirmation field is on).
	 * @param array        $form   Form.
	 * @param object       $field  Field.
	 * @return array
	 */
	public static function gravity( $result, $value, $form, $field ) {
		if ( empty( $result['is_valid'] ) || ! is_object( $field ) || 'email' !== $field->type ) {
			return $result;
		}
		$email = is_array( $value ) ? (string) reset( $value ) : (string) $value;
		$msg   = '' !== trim( $email ) ? Mailvetted_Checker::error_for( $email, 'gravity' ) : null;
		if ( $msg ) {
			$result['is_valid'] = false;
			$result['message']  = $msg;
		}
		return $result;
	}

	/**
	 * Elementor Pro forms.
	 *
	 * @param array  $field        Field.
	 * @param object $record       Form record.
	 * @param object $ajax_handler Handler.
	 */
	public static function elementor( $field, $record, $ajax_handler ) {
		$value = isset( $field['value'] ) ? (string) $field['value'] : '';
		if ( '' === trim( $value ) ) {
			return;
		}
		$msg = Mailvetted_Checker::error_for( $value, 'elementor' );
		if ( $msg ) {
			$ajax_handler->add_error( $field['id'], $msg );
		}
	}

	/**
	 * Comments from visitors.
	 *
	 * @param int|string|WP_Error $approved    Current decision.
	 * @param array               $commentdata Comment.
	 * @return int|string|WP_Error
	 */
	public static function comment( $approved, $commentdata ) {
		if ( is_wp_error( $approved ) || 'spam' === $approved || 'trash' === $approved || is_user_logged_in() ) {
			return $approved;
		}
		$email = isset( $commentdata['comment_author_email'] ) ? (string) $commentdata['comment_author_email'] : '';
		$msg   = '' !== $email ? Mailvetted_Checker::error_for( $email, 'comments' ) : null;
		return $msg ? new WP_Error( 'mailvetted', $msg, 400 ) : $approved;
	}
}
