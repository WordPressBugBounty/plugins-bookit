<?php
/**
 * Stripe unreadable secret key notice.
 *
 * @since 2.6.0.11
 *
 * @package Bookit\Gateways\StripeConnect\Secret_Keys
 */

namespace Bookit\Gateways\StripeConnect\Secret_Keys;

use Bookit\Admin\Settings as Plugin_Settings;
use Bookit\Gateways\StripeConnect\Merchant;

/**
 * Tells admins on BookIt admin pages to connect Stripe or enter the Stripe secret key again when the stored
 * one cannot be decrypted.
 *
 * @since 2.6.0.11
 */
final class Unreadable_Notice {
	/**
	 * Secret key storage.
	 *
	 * @since 2.6.0.11
	 *
	 * @var Storage
	 */
	private Storage $storage;

	/**
	 * Stripe Connect merchant.
	 *
	 * @since 2.6.0.11
	 *
	 * @var Merchant
	 */
	private Merchant $merchant;

	/**
	 * BookIt settings page.
	 *
	 * @since 2.6.0.11
	 *
	 * @var Plugin_Settings
	 */
	private Plugin_Settings $plugin_settings;

	/**
	 * Constructor.
	 *
	 * @since 2.6.0.11
	 *
	 * @param Storage         $storage         Secret key storage.
	 * @param Merchant        $merchant        Stripe Connect merchant.
	 * @param Plugin_Settings $plugin_settings BookIt settings page.
	 */
	public function __construct( Storage $storage, Merchant $merchant, Plugin_Settings $plugin_settings ) {
		$this->storage         = $storage;
		$this->merchant        = $merchant;
		$this->plugin_settings = $plugin_settings;
	}

	/**
	 * Prints a notice for each Stripe key in use that cannot be decrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @return void
	 */
	public function render(): void {
		if (
			! current_user_can( 'manage_options' )
			|| ! $this->is_bookit_page()
		) {
			return;
		}

		$settings_url = $this->plugin_settings->get_url( [], 'payments' );

		if ( $this->storage->has_unreadable_access_token( get_option( $this->merchant->get_signup_data_key() ), $this->merchant->get_mode() ) ) {
			$this->print_notice(
				sprintf(
					// translators: %1$s: Opening link tag to the payment settings. %2$s: Closing link tag.
					__( 'BookIt cannot read the saved Stripe connection, so Stripe payments are paused. This happens when the security keys in wp-config.php change after Stripe was connected. To take payments again, open the %1$sPayments settings%2$s, disconnect Stripe, and connect Stripe again.', 'bookit' ),
					'<a href="' . esc_url( $settings_url ) . '">',
					'</a>'
				)
			);
		}

		if ( $this->storage->has_unreadable_secret_key() ) {
			$this->print_notice(
				sprintf(
					// translators: %1$s: Opening link tag to the payment settings. %2$s: Closing link tag.
					__( 'BookIt cannot read the saved Stripe secret key, so Stripe payments are paused. This happens when the security keys in wp-config.php change after the key was saved. To take payments again, open the %1$sPayments settings%2$s and enter the Stripe secret key again.', 'bookit' ),
					'<a href="' . esc_url( $settings_url ) . '">',
					'</a>'
				)
			);
		}
	}

	/**
	 * Returns whether the current admin screen is a BookIt page.
	 *
	 * @since 2.6.0.11
	 *
	 * @return bool
	 */
	private function is_bookit_page(): bool {
		$screen = get_current_screen();

		return null !== $screen
			&& false !== strpos( $screen->id, 'bookit' );
	}

	/**
	 * Prints an error notice.
	 *
	 * @since 2.6.0.11
	 *
	 * @param string $message Notice message, with its link.
	 *
	 * @return void
	 */
	private function print_notice( string $message ): void {
		printf( '<div class="notice notice-error"><p>%s</p></div>', wp_kses_post( $message ) );
	}
}
