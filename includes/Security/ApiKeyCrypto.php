<?php
/**
 * Cifrado AES-256-CBC + HMAC-SHA256 (Encrypt-then-MAC) para proteger la YouTube Data API Key.
 *
 * Nunca expone la clave en el HTML ni en respuestas AJAX del frontend.
 *
 * @package VideosYT\Security
 */

declare(strict_types=1);

namespace VideosYT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class ApiKeyCrypto
 */
final class ApiKeyCrypto {

	/**
	 * Opción de WordPress donde se almacena el texto cifrado.
	 */
	public const OPTION_KEY = 'videosyt_api_key_encrypted';

	/**
	 * Algoritmo simétrico OpenSSL.
	 */
	private const CIPHER = 'aes-256-cbc';

	/**
	 * Versión del formato de sobre cifrado.
	 */
	private const FORMAT_PREFIX = 'v1:';

	/**
	 * Cifra y guarda la YouTube Data API Key en la base de datos.
	 *
	 * @param string $plain_key Clave en texto plano.
	 * @return bool
	 */
	public function save_api_key( string $plain_key ): bool {
		$plain_key = trim( $plain_key );
		if ( '' === $plain_key ) {
			delete_option( self::OPTION_KEY );
			return true;
		}

		$encrypted = $this->encrypt( $plain_key );
		if ( '' === $encrypted ) {
			return false;
		}

		update_option( self::OPTION_KEY, $encrypted, false );
		return true;
	}

	/**
	 * Recupera y descifra la YouTube Data API Key para uso exclusivo en servidor.
	 *
	 * @return string Clave descifrada o cadena vacía si no existe o falla integridad.
	 */
	public function get_api_key(): string {
		$stored = get_option( self::OPTION_KEY, '' );
		if ( ! is_string( $stored ) || '' === $stored ) {
			return '';
		}

		return $this->decrypt( $stored );
	}

	/**
	 * Indica si existe una API Key cifrada y válida almacenada.
	 *
	 * @return bool
	 */
	public function has_api_key(): bool {
		return '' !== $this->get_api_key();
	}

	/**
	 * Devuelve una versión enmascarada segura para mostrar en el panel de administración.
	 *
	 * @return string
	 */
	public function get_masked_key(): string {
		$key = $this->get_api_key();
		$len = strlen( $key );
		if ( 0 === $len ) {
			return '';
		}

		if ( $len <= 8 ) {
			return str_repeat( '•', $len );
		}

		return substr( $key, 0, 4 ) . str_repeat( '•', min( 20, $len - 8 ) ) . substr( $key, -4 );
	}

	/**
	 * Cifra una cadena usando AES-256-CBC con IV aleatorio y MAC HMAC-SHA256.
	 *
	 * @param string $plaintext Texto plano.
	 * @return string Sobre cifrado en Base64 con prefijo de versión.
	 */
	public function encrypt( string $plaintext ): string {
		if ( ! function_exists( 'openssl_encrypt' ) ) {
			return '';
		}

		$iv_length = openssl_cipher_iv_length( self::CIPHER );
		if ( false === $iv_length || $iv_length <= 0 ) {
			return '';
		}

		try {
			$iv = random_bytes( $iv_length );
		} catch ( \Throwable ) {
			return '';
		}

		$enc_key    = $this->derive_key( 'enc' );
		$mac_key    = $this->derive_key( 'mac' );
		$ciphertext = openssl_encrypt( $plaintext, self::CIPHER, $enc_key, OPENSSL_RAW_DATA, $iv );

		if ( false === $ciphertext ) {
			return '';
		}

		$mac = hash_hmac( 'sha256', $iv . $ciphertext, $mac_key, true );

		return self::FORMAT_PREFIX . base64_encode( $iv . $mac . $ciphertext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Verifica la integridad HMAC y descifra el sobre AES-256-CBC.
	 *
	 * @param string $payload Sobre cifrado.
	 * @return string Texto plano o cadena vacía si fue alterado o corrupto.
	 */
	public function decrypt( string $payload ): string {
		if ( ! function_exists( 'openssl_decrypt' ) || ! str_starts_with( $payload, self::FORMAT_PREFIX ) ) {
			return '';
		}

		$raw = base64_decode( substr( $payload, strlen( self::FORMAT_PREFIX ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw ) {
			return '';
		}

		$iv_length = openssl_cipher_iv_length( self::CIPHER );
		$mac_len   = 32; // SHA-256 binario.

		if ( false === $iv_length || strlen( $raw ) <= ( $iv_length + $mac_len ) ) {
			return '';
		}

		$iv         = substr( $raw, 0, $iv_length );
		$mac        = substr( $raw, $iv_length, $mac_len );
		$ciphertext = substr( $raw, $iv_length + $mac_len );

		$mac_key      = $this->derive_key( 'mac' );
		$expected_mac = hash_hmac( 'sha256', $iv . $ciphertext, $mac_key, true );

		if ( ! hash_equals( $expected_mac, $mac ) ) {
			return '';
		}

		$enc_key   = $this->derive_key( 'enc' );
		$plaintext = openssl_decrypt( $ciphertext, self::CIPHER, $enc_key, OPENSSL_RAW_DATA, $iv );

		return false !== $plaintext ? $plaintext : '';
	}

	/**
	 * Deriva claves independientes (cifrado / MAC) a partir de las sales de WordPress.
	 *
	 * @param string $context Propósito ('enc' o 'mac').
	 * @return string Clave binaria de 32 bytes.
	 */
	private function derive_key( string $context ): string {
		$auth_key        = defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '';
		$secure_auth_key = defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '';
		$auth_salt       = defined( 'AUTH_SALT' ) ? (string) AUTH_SALT : '';

		$material = $auth_key . '|' . $secure_auth_key . '|' . $auth_salt . '|videosyt|' . $context;

		return hash( 'sha256', $material, true );
	}
}
