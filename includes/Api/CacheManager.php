<?php
/**
 * Caché local en base de datos ({$wpdb->prefix}videosyt_cache) con respaldo stale
 * para proteger la cuota de YouTube Data API v3.
 *
 * @package VideosYT\Api
 */

declare(strict_types=1);

namespace VideosYT\Api;

defined( 'ABSPATH' ) || exit;

/**
 * Class CacheManager
 */
final class CacheManager {

	/**
	 * Devuelve el nombre de la tabla de caché.
	 *
	 * @return string
	 */
	public function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'videosyt_cache';
	}

	/**
	 * Lee un elemento de caché. Si $allow_stale es true, devuelve datos expirados como respaldo.
	 *
	 * @param string $cache_key   Clave única de caché.
	 * @param bool   $allow_stale Permitir lectura vencida si la API falla.
	 * @return array<string, mixed>|null
	 */
	public function get( string $cache_key, bool $allow_stale = false ): ?array {
		global $wpdb;

		$cache_key = $this->normalize_key( $cache_key );

		if ( ! $allow_stale ) {
			$mem = wp_cache_get( $cache_key, 'videosyt' );
			if ( is_array( $mem ) ) {
				return $mem;
			}
		}

		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT payload, expires_at FROM {$table} WHERE cache_key = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cache_key
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) || empty( $row['payload'] ) ) {
			return null;
		}

		$is_expired = strtotime( (string) $row['expires_at'] . ' UTC' ) < time();
		if ( $is_expired && ! $allow_stale ) {
			return null;
		}

		$decoded = json_decode( (string) $row['payload'], true );
		if ( ! is_array( $decoded ) ) {
			return null;
		}

		if ( ! $is_expired ) {
			wp_cache_set( $cache_key, $decoded, 'videosyt', 600 );
		}

		return $decoded;
	}

	/**
	 * Guarda o actualiza un registro en la tabla local de caché.
	 *
	 * @param string               $cache_key  Clave única.
	 * @param array<string, mixed> $data       Datos a serializar.
	 * @param int                  $ttl        Tiempo de vida en segundos.
	 * @param int                  $gallery_id ID de galería asociada (0 si es global).
	 * @return bool
	 */
	public function set( string $cache_key, array $data, int $ttl = 21600, int $gallery_id = 0 ): bool {
		global $wpdb;

		$cache_key = $this->normalize_key( $cache_key );
		$ttl       = max( 60, $ttl );
		$json      = wp_json_encode( $data, JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			return false;
		}

		$now        = gmdate( 'Y-m-d H:i:s' );
		$expires_at = gmdate( 'Y-m-d H:i:s', time() + $ttl );
		$table      = $this->table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} (cache_key, gallery_id, payload, expires_at, updated_at)
				VALUES (%s, %d, %s, %s, %s)
				ON DUPLICATE KEY UPDATE
					gallery_id = VALUES(gallery_id),
					payload = VALUES(payload),
					expires_at = VALUES(expires_at),
					updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cache_key,
				$gallery_id,
				$json,
				$expires_at,
				$now
			)
		);

		if ( false !== $result ) {
			wp_cache_set( $cache_key, $data, 'videosyt', min( 600, $ttl ) );
			return true;
		}

		return false;
	}

	/**
	 * Elimina todos los registros de caché asociados a una galería.
	 *
	 * @param int $gallery_id ID de la galería.
	 * @return void
	 */
	public function purge_gallery( int $gallery_id ): void {
		global $wpdb;

		if ( $gallery_id <= 0 ) {
			return;
		}

		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$keys = $wpdb->get_col(
			$wpdb->prepare( "SELECT cache_key FROM {$table} WHERE gallery_id = %d", $gallery_id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( is_array( $keys ) ) {
			foreach ( $keys as $key ) {
				wp_cache_delete( (string) $key, 'videosyt' );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'gallery_id' => $gallery_id ), array( '%d' ) );
	}

	/**
	 * Vacía toda la caché de VideosYT.
	 *
	 * @return int Número de filas eliminadas.
	 */
	public function purge_all(): int {
		global $wpdb;

		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query( "DELETE FROM {$table}" );
		wp_cache_flush_group( 'videosyt' );

		return is_int( $deleted ) ? $deleted : 0;
	}

	/**
	 * Devuelve estadísticas básicas de la caché local.
	 *
	 * @return array{total: int, active: int}
	 */
	public function stats(): array {
		global $wpdb;

		$table = $this->table_name();
		$now   = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$active = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE expires_at >= %s", $now ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		return array(
			'total'  => $total,
			'active' => $active,
		);
	}

	/**
	 * Normaliza la clave de caché a un máximo de 190 caracteres.
	 *
	 * @param string $key Clave original.
	 * @return string
	 */
	private function normalize_key( string $key ): string {
		$key = trim( $key );
		if ( strlen( $key ) <= 180 ) {
			return $key;
		}
		return 'vyt_' . hash( 'sha256', $key );
	}
}
