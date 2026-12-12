<?php
/**
 * Stripe secret key storage.
 *
 * @since 2.6.0.11
 *
 * @package Bookit\Gateways\StripeConnect\Secret_Keys
 */

namespace Bookit\Gateways\StripeConnect\Secret_Keys;

use Bookit\Classes\Admin\SettingsController;
use Bookit\Gateways\StripeConnect\Merchant;
use Bookit\Utilities\Encryption;

/**
 * Encrypts the Stripe Connect tokens and the legacy Stripe secret key when they are saved, encrypts the ones
 * saved by earlier versions, and decrypts them for use.
 *
 * With encryption disabled, they are saved decrypted instead, and the ones already encrypted are saved again
 * decrypted.
 *
 * @since 2.6.0.11
 */
final class Storage {
	/**
	 * Stripe Connect modes that hold their own tokens.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string[]
	 */
	private const MODES = [
		'live',
		'sandbox',
	];

	/**
	 * Stripe Connect fields that hold a token.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string[]
	 */
	private const TOKEN_FIELDS = [
		'access_token',
		'refresh_token',
	];

	/**
	 * Context of the legacy Stripe secret key.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string
	 */
	private const SECRET_KEY_CONTEXT = 'stripe_secret_key';

	/**
	 * Constant that disables encryption when it is defined as true.
	 *
	 * Encryption can then be turned off before a rollback to an earlier version or a change of the salts, so
	 * the stored keys stay readable and Stripe stays connected. Keys that are encrypted are saved again
	 * decrypted on the next admin request, while their encryption key is still available. Removing the
	 * constant encrypts them again the same way.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string
	 */
	private const DISABLE_CONSTANT = 'BOOKIT_DISABLE_ENCRYPTION';

	/**
	 * Stripe Connect merchant.
	 *
	 * @since 2.6.0.11
	 *
	 * @var Merchant
	 */
	private Merchant $merchant;

	/**
	 * Constructor.
	 *
	 * @since 2.6.0.11
	 *
	 * @param Merchant $merchant Stripe Connect merchant.
	 */
	public function __construct( Merchant $merchant ) {
		$this->merchant = $merchant;
	}

	/**
	 * Saves the Stripe Connect signup data and the BookIt settings again when they hold a key stored without
	 * encryption, so the key is stored encrypted, or, with encryption disabled, when they hold an encrypted
	 * key, so the key is stored decrypted. A key that cannot be decrypted is kept as it is stored.
	 *
	 * It runs on admin requests only, so a front-end, REST or cron request never writes the options. Until the
	 * first admin request, a key is read as it is stored.
	 *
	 * @since 2.6.0.11
	 *
	 * @return void
	 */
	public function encrypt_stored_values(): void {
		$signup_data_key = $this->merchant->get_signup_data_key();
		$signup_data     = get_option( $signup_data_key );

		if ( $this->signup_data_needs_saving( $signup_data ) ) {
			update_option( $signup_data_key, $signup_data );
		}

		$settings = $this->get_stored_settings();

		if ( $this->needs_saving( $settings['payments']['stripe']['secret_key'] ?? null, self::SECRET_KEY_CONTEXT ) ) {
			$this->update_stored_settings( $settings );
		}
	}

	/**
	 * Returns the Stripe Connect signup data with each token encrypted, or decrypted with encryption disabled.
	 *
	 * A token that is empty or already in that form is left as it is. A token that cannot be encrypted or
	 * decrypted is left as it is too.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed $data Stripe Connect signup data.
	 *
	 * @return mixed
	 */
	public function encrypt_signup_data( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		foreach ( self::MODES as $mode ) {
			if ( ! is_object( $data[ $mode ] ?? null ) ) {
				continue;
			}

			$data[ $mode ] = clone $data[ $mode ];

			foreach ( self::TOKEN_FIELDS as $field ) {
				$data[ $mode ]->{$field} = $this->encrypt_value( $data[ $mode ]->{$field} ?? null, $this->get_token_context( $mode, $field ) );
			}
		}

		return $data;
	}

	/**
	 * Returns the stored access token of a Stripe Connect mode, decrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @param string $value Stored access token.
	 * @param string $mode  Stripe Connect mode, live or sandbox.
	 *
	 * @return string
	 */
	public function decrypt_access_token( string $value, string $mode ): string {
		return $this->decrypt_value( $value, $this->get_token_context( $mode, 'access_token' ) );
	}

	/**
	 * Returns whether the stored access token of a Stripe Connect mode is encrypted but cannot be decrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed  $data Stripe Connect signup data.
	 * @param string $mode Stripe Connect mode, live or sandbox.
	 *
	 * @return bool
	 */
	public function has_unreadable_access_token( $data, string $mode ): bool {
		if (
			! is_array( $data )
			|| ! is_object( $data[ $mode ] ?? null )
		) {
			return false;
		}

		return $this->is_unreadable( $data[ $mode ]->access_token ?? null, $this->get_token_context( $mode, 'access_token' ) );
	}

	/**
	 * Returns the BookIt settings with the legacy Stripe secret key encrypted, or decrypted with encryption
	 * disabled.
	 *
	 * An empty key does not replace a stored key that cannot be decrypted, since reading that key gives an
	 * empty string: the stored key is kept, so it is readable again once its encryption key is back.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed $settings BookIt settings.
	 *
	 * @return mixed
	 */
	public function encrypt_settings( $settings ) {
		if ( ! isset( $settings['payments']['stripe']['secret_key'] ) ) {
			return $settings;
		}

		if ( '' === $settings['payments']['stripe']['secret_key'] ) {
			$stored = $this->get_stored_settings()['payments']['stripe']['secret_key'] ?? null;

			if ( $this->is_unreadable( $stored, self::SECRET_KEY_CONTEXT ) ) {
				$settings['payments']['stripe']['secret_key'] = $stored;
			}

			return $settings;
		}

		$settings['payments']['stripe']['secret_key'] = $this->encrypt_value( $settings['payments']['stripe']['secret_key'], self::SECRET_KEY_CONTEXT );

		return $settings;
	}

	/**
	 * Returns the BookIt settings with the legacy Stripe secret key decrypted.
	 *
	 * A key that cannot be decrypted is returned as an empty string, so the gateway reads as not set up.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed $settings BookIt settings.
	 *
	 * @return mixed
	 */
	public function decrypt_settings( $settings ) {
		if (
			! isset( $settings['payments']['stripe']['secret_key'] )
			|| ! is_string( $settings['payments']['stripe']['secret_key'] )
		) {
			return $settings;
		}

		$settings['payments']['stripe']['secret_key'] = $this->decrypt_value( $settings['payments']['stripe']['secret_key'], self::SECRET_KEY_CONTEXT );

		return $settings;
	}

	/**
	 * Returns whether the legacy Stripe gateway is enabled and its stored secret key is encrypted but cannot be
	 * decrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @return bool
	 */
	public function has_unreadable_secret_key(): bool {
		$settings = $this->get_stored_settings();

		return ! empty( $settings['payments']['stripe']['enabled'] )
			&& $this->is_unreadable( $settings['payments']['stripe']['secret_key'] ?? null, self::SECRET_KEY_CONTEXT );
	}

	/**
	 * Returns the BookIt settings as stored, with the legacy Stripe secret key not decrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @return mixed
	 */
	private function get_stored_settings() {
		$filter = 'option_' . SettingsController::$settings_key;

		remove_filter( $filter, [ $this, 'decrypt_settings' ] );
		$settings = get_option( SettingsController::$settings_key );
		add_filter( $filter, [ $this, 'decrypt_settings' ] );

		return $settings;
	}

	/**
	 * Saves the BookIt settings as given, compared with the stored settings rather than with the decrypted
	 * ones, so settings that differ only in how the key is stored are saved.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed $settings BookIt settings.
	 *
	 * @return void
	 */
	private function update_stored_settings( $settings ): void {
		$filter = 'option_' . SettingsController::$settings_key;

		remove_filter( $filter, [ $this, 'decrypt_settings' ] );
		update_option( SettingsController::$settings_key, $settings );
		add_filter( $filter, [ $this, 'decrypt_settings' ] );
	}

	/**
	 * Returns whether any Stripe Connect token needs saving again.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed $data Stripe Connect signup data.
	 *
	 * @return bool
	 */
	private function signup_data_needs_saving( $data ): bool {
		if ( ! is_array( $data ) ) {
			return false;
		}

		foreach ( self::MODES as $mode ) {
			if ( ! is_object( $data[ $mode ] ?? null ) ) {
				continue;
			}

			foreach ( self::TOKEN_FIELDS as $field ) {
				if ( $this->needs_saving( $data[ $mode ]->{$field} ?? null, $this->get_token_context( $mode, $field ) ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Returns whether a stored value needs saving again: stored without encryption, or, with encryption
	 * disabled, encrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed  $value   Stored value.
	 * @param string $context Name of where the value is stored.
	 *
	 * @return bool
	 */
	private function needs_saving( $value, string $context ): bool {
		if ( $this->is_encryption_disabled() ) {
			return is_string( $value )
				&& ( new Encryption( $value, $context ) )->is_encrypted();
		}

		return $this->is_plaintext( $value, $context );
	}

	/**
	 * Returns whether encryption is disabled by the constant.
	 *
	 * @since 2.6.0.11
	 *
	 * @return bool
	 */
	private function is_encryption_disabled(): bool {
		return defined( self::DISABLE_CONSTANT ) && constant( self::DISABLE_CONSTANT );
	}

	/**
	 * Returns the context of a Stripe Connect token.
	 *
	 * @since 2.6.0.11
	 *
	 * @param string $mode  Stripe Connect mode.
	 * @param string $field Token field.
	 *
	 * @return string
	 */
	private function get_token_context( string $mode, string $field ): string {
		return "stripe_connect_{$mode}_{$field}";
	}

	/**
	 * Returns a value to store encrypted, or decrypted with encryption disabled. It is returned as it is when it
	 * is not a string, is already in that form, or cannot be encrypted or decrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed  $value   Value to store.
	 * @param string $context Name of where the value is stored.
	 *
	 * @return mixed
	 */
	private function encrypt_value( $value, string $context ) {
		if ( $this->is_encryption_disabled() ) {
			return is_string( $value )
				? ( ( new Encryption( $value, $context ) )->decrypt() ?? $value )
				: $value;
		}

		if ( ! $this->is_plaintext( $value, $context ) ) {
			return $value;
		}

		return ( new Encryption( $value, $context ) )->encrypt() ?? $value;
	}

	/**
	 * Returns a stored value decrypted: as it is when it is not encrypted, empty when it cannot be decrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @param string $value   Stored value.
	 * @param string $context Name of where the value is stored.
	 *
	 * @return string
	 */
	private function decrypt_value( string $value, string $context ): string {
		$encryption = new Encryption( $value, $context );

		if ( ! $encryption->is_encrypted() ) {
			return $value;
		}

		return $encryption->decrypt() ?? '';
	}

	/**
	 * Returns whether a stored value is a non-empty value without encryption.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed  $value   Stored value.
	 * @param string $context Name of where the value is stored.
	 *
	 * @return bool
	 */
	private function is_plaintext( $value, string $context ): bool {
		return is_string( $value )
			&& '' !== $value
			&& ! ( new Encryption( $value, $context ) )->is_encrypted();
	}

	/**
	 * Returns whether a stored value is encrypted but cannot be decrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @param mixed  $value   Stored value.
	 * @param string $context Name of where the value is stored.
	 *
	 * @return bool
	 */
	private function is_unreadable( $value, string $context ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}

		$encryption = new Encryption( $value, $context );

		return $encryption->is_encrypted()
			&& null === $encryption->decrypt();
	}
}
