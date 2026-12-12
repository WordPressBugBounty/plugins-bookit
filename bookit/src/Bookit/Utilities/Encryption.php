<?php
/**
 * Encryption of stored values.
 *
 * @since 2.6.0.11
 *
 * @package Bookit\Utilities
 */

namespace Bookit\Utilities;

use Throwable;

/**
 * A value stored in the database, such as a credential, encrypted or decrypted with XChaCha20-Poly1305.
 *
 * The value is bound to the context it is stored in, such as the name of its setting, so it decrypts only
 * with that context.
 *
 * The key comes from the first of these that is set: the BOOKIT_ENCRYPTION_KEY constant, the WP_SECRETS_KEY
 * constant, the site's logged-in key and salt. Decryption tries every available key, so a value encrypted
 * with a source further down the list stays readable after a constant is defined.
 *
 * @since 2.6.0.11
 */
final class Encryption {
	/**
	 * Prefix of every encrypted value. The number is the format version.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string
	 */
	private const PREFIX = 'bookit_encrypted_v1:';

	/**
	 * Key of the hash that derives an encryption key from its source.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string
	 */
	private const KEY_DERIVATION_KEY = 'bookit-encryption-key-v1';

	/**
	 * Constants that can hold the key source, in priority order.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string[]
	 */
	private const KEY_CONSTANTS = [
		'BOOKIT_ENCRYPTION_KEY',
		'WP_SECRETS_KEY',
	];

	/**
	 * Salt scheme used when no constant holds a key source.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string
	 */
	private const SALT_SCHEME = 'logged_in';

	/**
	 * Value to encrypt, or the encrypted value to decrypt.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string
	 */
	private string $value;

	/**
	 * Name of where the value is stored.
	 *
	 * @since 2.6.0.11
	 *
	 * @var string
	 */
	private string $context;

	/**
	 * Constructor.
	 *
	 * @since 2.6.0.11
	 *
	 * @param string $value   Value to encrypt, or the encrypted value to decrypt.
	 * @param string $context Name of where the value is stored.
	 */
	public function __construct( string $value, string $context ) {
		$this->value   = $value;
		$this->context = $context;
	}

	/**
	 * Returns the value encrypted, or null when it cannot be encrypted.
	 *
	 * @since 2.6.0.11
	 *
	 * @return string|null
	 */
	public function encrypt(): ?string {
		$keys = $this->get_keys();

		if ( ! $keys ) {
			return null;
		}

		try {
			$nonce      = random_bytes( SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES );
			$ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt( $this->value, $this->context, $nonce, $keys[0] );
		} catch ( Throwable $exception ) {
			return null;
		}

		return self::PREFIX . base64_encode( $nonce . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Stores the binary ciphertext as text.
	}

	/**
	 * Returns the value decrypted, or null when it is not encrypted, was changed, or was encrypted with a key
	 * or context that is not available.
	 *
	 * @since 2.6.0.11
	 *
	 * @return string|null
	 */
	public function decrypt(): ?string {
		if ( ! $this->is_encrypted() ) {
			return null;
		}

		$decoded = base64_decode( substr( $this->value, strlen( self::PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads the ciphertext stored by encrypt().

		if (
			false === $decoded
			|| strlen( $decoded ) <= SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES
		) {
			return null;
		}

		$nonce      = substr( $decoded, 0, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES );
		$ciphertext = substr( $decoded, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES );

		foreach ( $this->get_keys() as $key ) {
			try {
				$plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt( $ciphertext, $this->context, $nonce, $key );
			} catch ( Throwable $exception ) {
				continue;
			}

			if ( is_string( $plaintext ) ) {
				return $plaintext;
			}
		}

		return null;
	}

	/**
	 * Returns whether the value has the format encrypt() returns, without checking that it decrypts.
	 *
	 * @since 2.6.0.11
	 *
	 * @return bool
	 */
	public function is_encrypted(): bool {
		return 0 === strpos( $this->value, self::PREFIX );
	}

	/**
	 * Returns the encryption keys from every available source, in priority order, without duplicates.
	 *
	 * @since 2.6.0.11
	 *
	 * @return string[]
	 */
	private function get_keys(): array {
		$sources = [];

		foreach ( self::KEY_CONSTANTS as $constant ) {
			if ( ! defined( $constant ) ) {
				continue;
			}

			$source = constant( $constant );

			if (
				is_string( $source )
				&& '' !== trim( $source )
			) {
				$sources[] = $source;
			}
		}

		$sources[] = wp_salt( self::SALT_SCHEME );

		$keys = [];

		foreach ( array_unique( $sources ) as $source ) {
			try {
				$keys[] = sodium_crypto_generichash( $source, self::KEY_DERIVATION_KEY, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES );
			} catch ( Throwable $exception ) {
				continue;
			}
		}

		return $keys;
	}
}
