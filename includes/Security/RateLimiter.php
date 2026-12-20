<?php
/**
 * Limitador de tasa (Rate Limiter) basado en Transients para proteger endpoints AJAX públicos y cuota API.
 *
 * @package VideosYT\Security
 */

declare(strict_types=1);

namespace VideosYT\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class RateLimiter
 */
final class RateLimiter {

	/**
	 * Verifica y registra una petición del cliente actual para un ámbito concreto.
	 *
	 * @param string $scope Ámbito del endpoint (ej. 'comments', 'gallery').
	 * @return bool True si la petición está permitida, false si excede el límite.
	 */
	public function allow( string $scope = 'public' ): bool {
		$settings   = get_option( 'videosyt_global_settings', array() );
		$max_reqs   = is_array( $settings ) ? max( 10, absint( $settings['rate_limit_requests'] ?? 45 ) ) : 45;
		$window_sec = is_array( $settings ) ? max( 10, absint( $settings['rate_limit_window'] ?? 60 ) ) : 60;

		$ip_hash = hash( 'sha256', $this->client_ip() . '|' . $scope );
		$key     = 'videosyt_rl_' . substr( $ip_hash, 0, 24 );

		$count = (int) get_transient( $key );
		if ( $count >= $max_reqs ) {
			return false;
		}

		set_transient( $key, $count + 1, $window_sec );
		return true;
	}

	/**
	 * Obtiene una dirección IP de cliente segura para hash (sin confiar ciegamente en cabeceras falsificables).
	 *
	 * @return string
	 */
	private function client_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
		return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';
	}
}
