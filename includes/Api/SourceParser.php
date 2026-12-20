<?php
/**
 * Analizador inteligente de URLs e identificadores de YouTube
 * (canales, @handles, playlists, videos individuales, Shorts y búsquedas).
 *
 * @package VideosYT\Api
 */

declare(strict_types=1);

namespace VideosYT\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Class SourceParser
 */
final class SourceParser {

	/**
	 * Analiza una fuente configurada y determina su tipo exacto y valor normalizado.
	 *
	 * @param string $value Valor introducido por el usuario.
	 * @param string $hint  Tipo sugerido ('auto', 'channel', 'playlist', 'video', 'search').
	 * @return array{kind: string, identifier: string}
	 */
	public static function parse( string $value, string $hint = 'auto' ): array {
		$value = trim( $value );
		if ( '' === $value ) {
			return array(
				'kind'       => 'invalid',
				'identifier' => '',
			);
		}

		if ( 'search' === $hint ) {
			return array(
				'kind'       => 'search',
				'identifier' => $value,
			);
		}

		// Prefijo explícito search:palabra clave.
		if ( str_starts_with( strtolower( $value ), 'search:' ) ) {
			return array(
				'kind'       => 'search',
				'identifier' => trim( substr( $value, 7 ) ),
			);
		}

		// Handle directo (@canal).
		if ( str_starts_with( $value, '@' ) && ! str_contains( $value, ' ' ) ) {
			return array(
				'kind'       => 'channel_handle',
				'identifier' => ltrim( $value, '@' ),
			);
		}

		// ID directo de canal (UC...).
		if ( preg_match( '/^UC[a-zA-Z0-9_-]{20,26}$/', $value ) ) {
			return array(
				'kind'       => 'channel_id',
				'identifier' => $value,
			);
		}

		// ID directo de playlist (PL..., UU..., LL..., OLAK...).
		if ( preg_match( '/^(PL|UU|FL|RD|OLAK5uy_)[a-zA-Z0-9_-]{10,}$/', $value ) ) {
			return array(
				'kind'       => 'playlist',
				'identifier' => $value,
			);
		}

		// ID directo de video (11 caracteres).
		if ( 'video' === $hint && preg_match( '/^[a-zA-Z0-9_-]{11}$/', $value ) ) {
			return array(
				'kind'       => 'video',
				'identifier' => $value,
			);
		}

		// Análisis de URL de YouTube.
		if ( preg_match( '#^https?://#i', $value ) ) {
			$parsed = wp_parse_url( $value );
			$host   = strtolower( (string) ( $parsed['host'] ?? '' ) );
			$path   = trim( (string) ( $parsed['path'] ?? '' ), '/' );
			$query  = array();
			if ( ! empty( $parsed['query'] ) ) {
				parse_str( (string) $parsed['query'], $query );
			}

			// URL corta youtu.be/VIDEO_ID.
			if ( str_contains( $host, 'youtu.be' ) ) {
				$segments = explode( '/', $path );
				if ( ! empty( $segments[0] ) && preg_match( '/^[a-zA-Z0-9_-]{11}$/', $segments[0] ) ) {
					return array(
						'kind'       => 'video',
						'identifier' => $segments[0],
					);
				}
			}

			// Playlist explícita (?list=...).
			if ( ! empty( $query['list'] ) && ( 'playlist' === $hint || str_starts_with( $path, 'playlist' ) || empty( $query['v'] ) ) ) {
				return array(
					'kind'       => 'playlist',
					'identifier' => sanitize_text_field( (string) $query['list'] ),
				);
			}

			// Video estándar (?v=...).
			if ( ! empty( $query['v'] ) && preg_match( '/^[a-zA-Z0-9_-]{11}$/', (string) $query['v'] ) ) {
				return array(
					'kind'       => 'video',
					'identifier' => (string) $query['v'],
				);
			}

			// /shorts/VIDEO_ID o /embed/VIDEO_ID o /live/VIDEO_ID.
			if ( preg_match( '#^(?:shorts|embed|live)/([a-zA-Z0-9_-]{11})#', $path, $matches ) ) {
				return array(
					'kind'       => 'video',
					'identifier' => $matches[1],
				);
			}

			// /channel/UC...
			if ( preg_match( '#^channel/(UC[a-zA-Z0-9_-]{20,26})#', $path, $matches ) ) {
				return array(
					'kind'       => 'channel_id',
					'identifier' => $matches[1],
				);
			}

			// /@handle
			if ( preg_match( '#^@([^/]+)#', $path, $matches ) ) {
				return array(
					'kind'       => 'channel_handle',
					'identifier' => rawurldecode( $matches[1] ),
				);
			}

			// /user/username
			if ( preg_match( '#^user/([^/]+)#', $path, $matches ) ) {
				return array(
					'kind'       => 'channel_username',
					'identifier' => rawurldecode( $matches[1] ),
				);
			}

			// /c/customname
			if ( preg_match( '#^c/([^/]+)#', $path, $matches ) ) {
				return array(
					'kind'       => 'channel_custom',
					'identifier' => rawurldecode( $matches[1] ),
				);
			}
		}

		// Por defecto: búsqueda por palabra clave.
		return array(
			'kind'       => 'search',
			'identifier' => $value,
		);
	}
}
