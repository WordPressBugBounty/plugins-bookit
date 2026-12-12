<?php
/**
 * Stripe secret keys provider.
 *
 * @since 2.6.0.11
 *
 * @package Bookit\Gateways\StripeConnect\Secret_Keys
 */

namespace Bookit\Gateways\StripeConnect\Secret_Keys;

use Bookit\Classes\Admin\SettingsController;
use Bookit\Contracts\Service_Provider;
use Bookit\Gateways\StripeConnect\Merchant;

/**
 * Service provider for the encryption of the stored Stripe keys.
 *
 * @since 2.6.0.11
 */
class Provider extends Service_Provider {
	/**
	 * Registers the service provider.
	 *
	 * @since 2.6.0.11
	 *
	 * @return void
	 */
	public function register(): void {
		$this->container->singleton( Storage::class );

		$this->hooks();
	}

	/**
	 * Registers WordPress hooks.
	 *
	 * @since 2.6.0.11
	 *
	 * @return void
	 */
	private function hooks(): void {
		$storage = $this->container->make( Storage::class );

		add_filter(
			'pre_update_option_' . $this->container->make( Merchant::class )->get_signup_data_key(),
			[ $storage, 'encrypt_signup_data' ]
		);
		add_filter( 'pre_update_option_' . SettingsController::$settings_key, [ $storage, 'encrypt_settings' ] );
		add_filter( 'option_' . SettingsController::$settings_key, [ $storage, 'decrypt_settings' ] );

		add_action( 'admin_init', [ $storage, 'encrypt_stored_values' ] );
		add_action( 'admin_notices', $this->container->callback( Unreadable_Notice::class, 'render' ) );
	}
}
