<?php
/**
 * Plugin Name:       Mailvetted – Email Verification for Forms
 * Plugin URI:        https://mailvetted.com/?utm_source=wordpress&utm_medium=plugin
 * Description:       Stops fake, mistyped and disposable email addresses at signup, checkout and contact forms. Works with WordPress registration, WooCommerce, Contact Form 7, WPForms, Gravity Forms and Elementor Forms.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Mailvetted
 * Author URI:        https://mailvetted.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mailvetted
 *
 * @package Mailvetted
 */

defined( 'ABSPATH' ) || exit;

define( 'MAILVETTED_VERSION', '1.0.0' );
define( 'MAILVETTED_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-mailvetted-api.php';
require_once __DIR__ . '/includes/class-mailvetted-checker.php';
require_once __DIR__ . '/includes/class-mailvetted-integrations.php';
require_once __DIR__ . '/includes/class-mailvetted-settings.php';

add_action(
	'plugins_loaded',
	static function () {
		Mailvetted_Integrations::register();
		if ( is_admin() ) {
			Mailvetted_Settings::register();
		}
	}
);
