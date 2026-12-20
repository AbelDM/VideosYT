<?php
/**
 * Repositorio CRUD seguro para la tabla de galerías de VideosYT.
 *
 * @package VideosYT\Core
 */

declare(strict_types=1);

namespace VideosYT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class GalleryRepository
 */
final class GalleryRepository {

	/**
	 * Devuelve el nombre completo de la tabla de galerías.
	 *
	 * @return string
	 */
	public function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'videosyt_galleries';
	}

	/**
	 * Devuelve todas las galerías ordenadas de más reciente a más antigua.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function find_all(): array {
		global $wpdb;

		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC", ARRAY_A );

		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( $this, 'hydrate_row' ), $rows );
	}

	/**
	 * Busca una galería por su ID numérico.
	 *
	 * @param int $id ID de la galería.
	 * @return array<string, mixed>|null
	 */
	public function find_by_id( int $id ): ?array {
		global $wpdb;

		if ( $id <= 0 ) {
			return null;
		}

		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return is_array( $row ) ? $this->hydrate_row( $row ) : null;
	}

	/**
	 * Busca una galería por su slug único.
	 *
	 * @param string $slug Slug de la galería.
	 * @return array<string, mixed>|null
	 */
	public function find_by_slug( string $slug ): ?array {
		global $wpdb;

		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}

		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s LIMIT 1", $slug ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		return is_array( $row ) ? $this->hydrate_row( $row ) : null;
	}

	/**
	 * Inserta o actualiza una galería y devuelve su ID.
	 *
	 * @param array<string, mixed> $data Datos ya sanitizados de la galería.
	 * @return int ID guardado (0 si falla).
	 */
	public function save( array $data ): int {
		global $wpdb;

		$id            = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
		$name          = (string) ( $data['name'] ?? '' );
		$slug          = $this->generate_unique_slug( (string) ( $data['slug'] ?? $name ), $id );
		$sources_json  = wp_json_encode( $data['sources'] ?? array(), JSON_UNESCAPED_UNICODE );
		$settings_json = wp_json_encode( $data['settings'] ?? array(), JSON_UNESCAPED_UNICODE );
		$sync_interval = (string) ( $data['sync_interval'] ?? 'videosyt_6hours' );
		$now           = gmdate( 'Y-m-d H:i:s' );

		if ( false === $sources_json ) {
			$sources_json = '[]';
		}
		if ( false === $settings_json ) {
			$settings_json = '{}';
		}

		$table = $this->table_name();

		if ( $id > 0 && null !== $this->find_by_id( $id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$updated = $wpdb->update(
				$table,
				array(
					'name'          => $name,
					'slug'          => $slug,
					'sources_json'  => $sources_json,
					'settings_json' => $settings_json,
					'sync_interval' => $sync_interval,
					'updated_at'    => $now,
				),
				array( 'id' => $id ),
				array( '%s', '%s', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);

			return false !== $updated ? $id : 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table,
			array(
				'name'          => $name,
				'slug'          => $slug,
				'sources_json'  => $sources_json,
				'settings_json' => $settings_json,
				'sync_interval' => $sync_interval,
				'created_at'    => $now,
				'updated_at'    => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $inserted ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Elimina una galería por ID.
	 *
	 * @param int $id ID de la galería.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		global $wpdb;

		if ( $id <= 0 ) {
			return false;
		}

		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Actualiza la marca temporal de última sincronización en UTC.
	 *
	 * @param int $id ID de la galería.
	 * @return void
	 */
	public function touch_last_synced( int $id ): void {
		global $wpdb;

		if ( $id <= 0 ) {
			return;
		}

		$table = $this->table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array( 'last_synced_at' => gmdate( 'Y-m-d H:i:s' ) ),
			array( 'id' => $id ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Devuelve la configuración por defecto para una galería nueva.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_settings(): array {
		return array(
			'shorts_filter'           => 'all',
			'max_results'             => 24,
			'show_all_channel_videos' => false,
			'hide_single_tab'         => true,
			'header'             => array(
				'layout'           => 'classic',
				'logo_url'         => '',
				'banner_url'       => '',
				'channel_name'     => '',
				'description'      => '',
				'channel_url'      => '',
				'show_subscribe'   => true,
				'subscribers_text' => '',
			),
			'layout'             => array(
				'card_style'      => 'classic',
				'direction'       => 'vertical',
				'cols_desktop'    => 3,
				'cols_tablet'     => 2,
				'cols_mobile'     => 1,
				'rows'            => 3,
				'gutter'          => 20,
				'navigation'      => 'load_more',
				'enable_search'   => true,
				'show_duration'   => true,
				'show_date'       => true,
				'show_views'      => true,
				'show_excerpt'    => false,
				'slider_arrows'   => true,
				'slider_dots'     => true,
				'slider_autoplay' => false,
				'slider_speed'    => 5,
				'slider_loop'     => true,
			),
			'player'             => array(
				'mode'             => 'popup',
				'autoplay'         => true,
				'privacy_enhanced' => true,
				'popup_elements'   => array(
					'title'          => true,
					'description'    => true,
					'views'          => true,
					'likes'          => true,
					'dislikes_ratio' => true,
					'published_at'   => true,
					'duration'       => true,
					'channel'        => true,
					'subscribe'      => true,
					'youtube_link'   => true,
					'comments'       => true,
					'share'          => true,
				),
			),
			'styling'            => array(
				'skin'             => 'light',
				'bg_color'         => '',
				'header_bg'        => '',
				'header_text'      => '',
				'accent_color'     => '',
				'tab_bg'           => '',
				'tab_text'         => '',
				'card_bg'          => '',
				'card_text'        => '',
				'popup_bg'         => '',
				'popup_text'       => '',
				'border_radius'    => 12,
			),
			'typography'         => array(
				'channel_title' => array(
					'font'   => 'inherit',
					'color'  => '',
					'size'   => 20,
					'weight' => '700',
				),
				'video_title'   => array(
					'font'   => 'inherit',
					'color'  => '',
					'size'   => 15,
					'weight' => '600',
				),
				'popup_title'   => array(
					'font'   => 'inherit',
					'color'  => '',
					'size'   => 20,
					'weight' => '700',
				),
			),
			'seo'                => array(
				'enable_schema' => true,
			),
		);
	}

	/**
	 * Hidrata una fila SQL decodificando JSON de fuentes y ajustes con defaults.
	 *
	 * @param array<string, mixed> $row Fila cruda de MySQL.
	 * @return array<string, mixed>
	 */
	private function hydrate_row( array $row ): array {
		$sources  = json_decode( (string) ( $row['sources_json'] ?? '[]' ), true );
		$settings = json_decode( (string) ( $row['settings_json'] ?? '{}' ), true );

		if ( ! is_array( $sources ) ) {
			$sources = array();
		}
		if ( ! is_array( $settings ) ) {
			$settings = array();
		}

		$merged_settings = self::deep_merge( self::default_settings(), $settings );

		return array(
			'id'             => (int) $row['id'],
			'name'           => (string) $row['name'],
			'slug'           => (string) $row['slug'],
			'sources'        => $sources,
			'settings'       => $merged_settings,
			'sync_interval'  => (string) ( $row['sync_interval'] ?? 'videosyt_6hours' ),
			'last_synced_at' => $row['last_synced_at'] ? (string) $row['last_synced_at'] : null,
			'created_at'     => (string) $row['created_at'],
			'updated_at'     => (string) $row['updated_at'],
		);
	}

	/**
	 * Genera un slug único evitando colisiones en la tabla.
	 *
	 * @param string $raw_slug   Slug base.
	 * @param int    $exclude_id ID a excluir en actualizaciones.
	 * @return string
	 */
	private function generate_unique_slug( string $raw_slug, int $exclude_id = 0 ): string {
		global $wpdb;

		$base = sanitize_title( $raw_slug );
		if ( '' === $base ) {
			$base = 'galeria-youtube';
		}

		$table     = $this->table_name();
		$candidate = $base;
		$suffix    = 2;

		while ( true ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$existing_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE slug = %s AND id != %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$candidate,
					$exclude_id
				)
			);

			if ( 0 === $existing_id ) {
				return $candidate;
			}

			$candidate = $base . '-' . $suffix;
			++$suffix;
		}
	}

	/**
	 * Fusiona recursivamente defaults con ajustes guardados.
	 *
	 * @param array<string, mixed> $defaults Valores por defecto.
	 * @param array<string, mixed> $values   Valores guardados.
	 * @return array<string, mixed>
	 */
	private static function deep_merge( array $defaults, array $values ): array {
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) && isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) ) {
				$defaults[ $key ] = self::deep_merge( $defaults[ $key ], $value );
			} elseif ( array_key_exists( $key, $defaults ) ) {
				$defaults[ $key ] = $value;
			}
		}
		return $defaults;
	}
}
