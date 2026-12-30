<?php
/**
 * Settings page (Settings > Mailvetted).
 *
 * @package Mailvetted
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stores the options and draws the admin page.
 */
final class Mailvetted_Settings {

	const OPTION = 'mailvetted_settings';
	const PAGE   = 'mailvetted';

	/**
	 * Defaults. Everything except comments is on, so a new install protects the common forms right away.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'api_key'          => '',
			'integrations'     => array( 'register', 'woocommerce', 'cf7', 'wpforms', 'gravity', 'elementor' ),
			'block_disposable' => true,
			'block_role'       => false,
			'block_catch_all'  => false,
			'block_risky'      => false,
			'block_unknown'    => false,
			'fail_open'        => true,
			'timeout'          => 8,
		);
	}

	/**
	 * One option value.
	 *
	 * @param string $key Option key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$saved = get_option( self::OPTION, array() );
		$all   = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		if ( 'api_key' === $key && defined( 'MAILVETTED_API_KEY' ) ) {
			return (string) MAILVETTED_API_KEY; // wp-config.php wins, so the key needn't live in the database.
		}
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Admin hooks.
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_action( 'admin_post_mailvetted_test', array( __CLASS__, 'test_address' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( MAILVETTED_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
	}

	/**
	 * Settings > Mailvetted.
	 */
	public static function menu() {
		add_options_page( __( 'Mailvetted', 'mailvetted' ), __( 'Mailvetted', 'mailvetted' ), 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * "Settings" link on the plugins list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'mailvetted' ) . '</a>' );
		return $links;
	}

	/**
	 * Remind the admin to add a key (only on the dashboard and plugins screens).
	 */
	public static function setup_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! current_user_can( 'manage_options' ) || '' !== self::get( 'api_key' ) || ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		printf(
			'<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Mailvetted is installed but not checking emails yet.', 'mailvetted' ),
			esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ),
			esc_html__( 'Add your API key', 'mailvetted' )
		);
	}

	/**
	 * Register the option.
	 */
	public static function settings() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * Clean the posted settings.
	 *
	 * @param mixed $input Posted values.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = get_option( self::OPTION, array() );
		$old   = is_array( $old ) ? $old : array();
		$out   = self::defaults();

		// The key field shows a mask; an unchanged mask keeps the saved key.
		$key = isset( $input['api_key'] ) ? trim( sanitize_text_field( $input['api_key'] ) ) : '';
		if ( false !== strpos( $key, '•' ) ) {
			$key = isset( $old['api_key'] ) ? $old['api_key'] : '';
		}
		if ( '' !== $key && ! preg_match( '/^ev_(live|test)_[A-Za-z0-9_-]{8,}$/', $key ) ) {
			add_settings_error( self::OPTION, 'mailvetted_key', __( 'That does not look like a Mailvetted API key (ev_live_... or ev_test_...).', 'mailvetted' ) );
			$key = isset( $old['api_key'] ) ? $old['api_key'] : '';
		}
		$out['api_key'] = $key;

		$valid               = array_keys( Mailvetted_Integrations::all() );
		$chosen              = isset( $input['integrations'] ) ? array_map( 'sanitize_key', (array) $input['integrations'] ) : array();
		$out['integrations'] = array_values( array_intersect( $valid, $chosen ) );
		foreach ( array( 'block_disposable', 'block_role', 'block_catch_all', 'block_risky', 'block_unknown', 'fail_open' ) as $flag ) {
			$out[ $flag ] = ! empty( $input[ $flag ] );
		}
		$out['timeout'] = min( 25, max( 2, isset( $input['timeout'] ) ? absint( $input['timeout'] ) : 8 ) );
		delete_transient( 'mailvetted_account' );
		return $out;
	}

	/**
	 * Key shown masked in the form.
	 *
	 * @return string
	 */
	private static function masked_key() {
		$key = self::get( 'api_key' );
		return '' === $key ? '' : substr( $key, 0, 8 ) . str_repeat( '•', 12 ) . substr( $key, -4 );
	}

	/**
	 * Account status, cached for 10 minutes.
	 *
	 * @return array|WP_Error|null
	 */
	private static function account() {
		if ( '' === self::get( 'api_key' ) ) {
			return null;
		}
		$cached = get_transient( 'mailvetted_account' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$res = Mailvetted_Api::get( '/api/v1/account', array(), 8 );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( 200 !== $res['status'] ) {
			$msg = isset( $res['body']['error']['message'] ) ? $res['body']['error']['message'] : 'HTTP ' . $res['status'];
			return new WP_Error( 'mailvetted_account', $msg );
		}
		set_transient( 'mailvetted_account', $res['body'], 10 * MINUTE_IN_SECONDS );
		return $res['body'];
	}

	/**
	 * "Test an address" form handler.
	 */
	public static function test_address() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'mailvetted' ) );
		}
		check_admin_referer( 'mailvetted_test' );
		$email  = isset( $_POST['mailvetted_email'] ) ? sanitize_text_field( wp_unslash( $_POST['mailvetted_email'] ) ) : '';
		$result = '' !== $email ? Mailvetted_Checker::verify( $email ) : null;
		$out    = array(
			'email'  => $email,
			'result' => $result,
			'error'  => null === $result ? __( 'No answer from the API (check the key, credits and connection). Forms accept the address in this case.', 'mailvetted' ) : null,
		);
		if ( is_array( $result ) ) {
			$reason        = Mailvetted_Checker::rejection( $result );
			$out['reason'] = $reason;
			$out['shown']  = $reason ? Mailvetted_Checker::message( $reason, isset( $result['did_you_mean'] ) ? (string) $result['did_you_mean'] : '' ) : '';
		}
		set_transient( 'mailvetted_test_' . get_current_user_id(), $out, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE . '#mailvetted-test' ) );
		exit;
	}

	/**
	 * Suggested text for the site's privacy policy.
	 */
	public static function privacy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'Mailvetted', 'mailvetted' ),
			wp_kses_post(
				'<p>' . __( 'When you enter your email address in a form on this site (registration, checkout, contact or comment forms), the address is sent to Mailvetted (mailvetted.com) to check that it can receive mail. The result is kept on this site for up to one day so the same address is not checked twice. See the Mailvetted privacy policy: https://mailvetted.com/privacy', 'mailvetted' ) . '</p>'
			)
		);
	}

	/**
	 * Blocked addresses per form over the last N days.
	 *
	 * @param int $days Days.
	 * @return array{total:int, by:array<string,int>}
	 */
	private static function stats( $days ) {
		$stats  = get_option( 'mailvetted_stats', array() );
		$cutoff = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$by     = array();
		foreach ( (array) $stats as $day => $sources ) {
			if ( $day < $cutoff ) {
				continue;
			}
			foreach ( (array) $sources as $src => $n ) {
				$by[ $src ] = ( isset( $by[ $src ] ) ? $by[ $src ] : 0 ) + (int) $n;
			}
		}
		arsort( $by );
		return array(
			'total' => array_sum( $by ),
			'by'    => $by,
		);
	}

	/**
	 * Draw the settings page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$name    = self::OPTION;
		$account = self::account();
		$test    = get_transient( 'mailvetted_test_' . get_current_user_id() );
		$s30     = self::stats( 30 );
		$s7      = self::stats( 7 );
		$labels  = Mailvetted_Integrations::all();
		$utm     = '?utm_source=wordpress&utm_medium=plugin';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Mailvetted: email verification for forms', 'mailvetted' ); ?></h1>

			<?php if ( '' === self::get( 'api_key' ) ) : ?>
				<div class="notice notice-info inline"><p>
					<?php esc_html_e( 'Create a free account to get an API key: you get 100 free checks, and a test key (ev_test_...) that never uses credits.', 'mailvetted' ); ?>
					<a class="button button-primary" href="<?php echo esc_url( 'https://mailvetted.com/register' . $utm ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get a free API key', 'mailvetted' ); ?></a>
				</p></div>
			<?php elseif ( is_wp_error( $account ) ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( sprintf( /* translators: %s: error message */ __( 'The API key does not work: %s', 'mailvetted' ), $account->get_error_message() ) ); ?></p></div>
			<?php elseif ( is_array( $account ) ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					if ( ! empty( $account['test_key'] ) ) {
						esc_html_e( 'Connected with a test key: forms get sample results and no credits are used. Switch to a live key when you are ready.', 'mailvetted' );
					} else {
						echo esc_html( sprintf( /* translators: %s: number of credits */ __( 'Connected. Credits left: %s', 'mailvetted' ), number_format_i18n( isset( $account['available_credits'] ) ? (float) $account['available_credits'] : 0 ) ) );
						echo ' <a href="' . esc_url( 'https://mailvetted.com/pricing' . $utm ) . '" target="_blank" rel="noopener">' . esc_html__( 'Buy credits', 'mailvetted' ) . '</a>';
					}
					?>
				</p></div>
			<?php endif; ?>

			<?php if ( $s30['total'] > 0 ) : ?>
				<div class="card" style="max-width:none">
					<h2><?php echo esc_html( sprintf( /* translators: 1: blocked in 30 days, 2: blocked in 7 days */ __( '%1$s bad addresses stopped in the last 30 days (%2$s this week)', 'mailvetted' ), number_format_i18n( $s30['total'] ), number_format_i18n( $s7['total'] ) ) ); ?></h2>
					<p>
					<?php
					$parts = array();
					foreach ( $s30['by'] as $src => $n ) {
						$parts[] = ( isset( $labels[ $src ] ) ? $labels[ $src ] : $src ) . ': ' . number_format_i18n( $n );
					}
					echo esc_html( implode( ' · ', $parts ) );
					?>
					</p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="mailvetted-key"><?php esc_html_e( 'API key', 'mailvetted' ); ?></label></th>
						<td>
							<?php if ( defined( 'MAILVETTED_API_KEY' ) ) : ?>
								<code><?php echo esc_html( self::masked_key() ); ?></code>
								<p class="description"><?php esc_html_e( 'Set in wp-config.php (MAILVETTED_API_KEY).', 'mailvetted' ); ?></p>
								<input type="hidden" name="<?php echo esc_attr( $name ); ?>[api_key]" value="">
							<?php else : ?>
								<input id="mailvetted-key" class="regular-text code" type="text" autocomplete="off" spellcheck="false" name="<?php echo esc_attr( $name ); ?>[api_key]" value="<?php echo esc_attr( self::masked_key() ); ?>" placeholder="ev_live_...">
								<p class="description">
									<?php esc_html_e( 'From your Mailvetted account, under Account > API.', 'mailvetted' ); ?>
									<?php esc_html_e( 'You can also define MAILVETTED_API_KEY in wp-config.php.', 'mailvetted' ); ?>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Check these forms', 'mailvetted' ); ?></th>
						<td><fieldset>
							<?php foreach ( $labels as $key => $label ) : ?>
								<label style="display:block;margin-bottom:6px">
									<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[integrations][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) self::get( 'integrations' ), true ) ); ?>>
									<?php echo esc_html( $label ); ?>
									<?php if ( ! Mailvetted_Integrations::available( $key ) ) : ?>
										<span class="description">(<?php esc_html_e( 'not installed', 'mailvetted' ); ?>)</span>
									<?php endif; ?>
								</label>
							<?php endforeach; ?>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Reject', 'mailvetted' ); ?></th>
						<td><fieldset>
							<label style="display:block;margin-bottom:6px"><input type="checkbox" checked disabled> <?php esc_html_e( 'Addresses that do not exist (always)', 'mailvetted' ); ?></label>
							<?php
							$flags = array(
								'block_disposable' => __( 'Disposable inboxes (mailinator and thousands more)', 'mailvetted' ),
								'block_role'       => __( 'Shared addresses like info@ or sales@', 'mailvetted' ),
								'block_catch_all'  => __( 'Catch-all domains (the mailbox cannot be confirmed)', 'mailvetted' ),
								'block_risky'      => __( 'Risky addresses (full mailbox and other risk signals)', 'mailvetted' ),
								'block_unknown'    => __( 'Addresses whose mail server did not answer', 'mailvetted' ),
							);
							foreach ( $flags as $flag => $label ) :
								?>
								<label style="display:block;margin-bottom:6px"><input type="checkbox" name="<?php echo esc_attr( $name . '[' . $flag . ']' ); ?>" value="1" <?php checked( (bool) self::get( $flag ) ); ?>> <?php echo esc_html( $label ); ?></label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'Typos of popular providers (gmial.com) are rejected with a "Did you mean ...?" hint.', 'mailvetted' ); ?></p>
						</fieldset></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'If the check cannot run', 'mailvetted' ); ?></th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[fail_open]" value="1" <?php checked( (bool) self::get( 'fail_open' ) ); ?>> <?php esc_html_e( 'Accept the address (recommended: a timeout or empty balance never blocks a real visitor)', 'mailvetted' ); ?></label>
							<p><label><?php esc_html_e( 'Wait at most', 'mailvetted' ); ?> <input type="number" min="2" max="25" class="small-text" name="<?php echo esc_attr( $name ); ?>[timeout]" value="<?php echo esc_attr( (string) self::get( 'timeout' ) ); ?>"> <?php esc_html_e( 'seconds', 'mailvetted' ); ?></label></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2 id="mailvetted-test"><?php esc_html_e( 'Try an address', 'mailvetted' ); ?></h2>
			<p><?php esc_html_e( 'See what your forms would do with an address. With a live key this uses one credit (unknown results are free).', 'mailvetted' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'mailvetted_test' ); ?>
				<input type="hidden" name="action" value="mailvetted_test">
				<input type="email" class="regular-text" name="mailvetted_email" required placeholder="jane@example.com" value="<?php echo esc_attr( is_array( $test ) ? $test['email'] : '' ); ?>">
				<?php submit_button( __( 'Check', 'mailvetted' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php if ( is_array( $test ) ) : ?>
				<?php delete_transient( 'mailvetted_test_' . get_current_user_id() ); ?>
				<?php if ( $test['error'] ) : ?>
					<p><?php echo esc_html( $test['error'] ); ?></p>
				<?php else : ?>
					<table class="widefat striped" style="max-width:640px;margin-top:12px"><tbody>
						<tr><th><?php esc_html_e( 'Result', 'mailvetted' ); ?></th><td><code><?php echo esc_html( $test['result']['state'] . ( isset( $test['result']['reason'] ) ? ' / ' . $test['result']['reason'] : '' ) ); ?></code></td></tr>
						<tr><th><?php esc_html_e( 'Your forms', 'mailvetted' ); ?></th><td><?php echo $test['reason'] ? '❌ ' . esc_html__( 'Rejected with:', 'mailvetted' ) . ' <em>' . esc_html( $test['shown'] ) . '</em>' : '✅ ' . esc_html__( 'Accepted', 'mailvetted' ); ?></td></tr>
					</tbody></table>
				<?php endif; ?>
			<?php endif; ?>

			<p style="margin-top:28px;color:#646970">
				<?php esc_html_e( 'Need to clean an existing list, or check deliverability and DMARC?', 'mailvetted' ); ?>
				<a href="<?php echo esc_url( 'https://mailvetted.com/' . $utm ); ?>" target="_blank" rel="noopener">mailvetted.com</a>
			</p>
		</div>
		<?php
	}
}
