<?php
/**
 * Activador del plugin VideosYT: crea tablas SQL con dbDelta() y programa WP-Cron.
 *
 * @package VideosYT\Core
 */

declare(strict_types=1);

namespace VideosYT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Activator
 */
final class Activator {

	/**
	 * Ejecuta la instalación inicial o actualización de esquema al activar el plugin.
	 *
	 * @return void
	 */
	public static function activate(): void {
		self::create_tables();
		self::init_default_options();
		Cron::schedule();
		update_option( 'videosyt_db_version', VIDEOSYT_DB_VERSION, false );
	}

	/**
	 * Crea o actualiza las tablas personalizadas usando dbDelta().
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$galleries_table = $wpdb->prefix . 'videosyt_galleries';
		$cache_table     = $wpdb->prefix . 'videosyt_cache';

		$sql_galleries = "CREATE TABLE {$galleries_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			sources_json longtext NOT NULL,
			settings_json longtext NOT NULL,
			sync_interval varchar(32) NOT NULL DEFAULT 'videosyt_6hours',
			last_synced_at datetime NULL DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY sync_interval (sync_interval)
		) {$charset_collate};";

		$sql_cache = "CREATE TABLE {$cache_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			cache_key varchar(191) NOT NULL,
			gallery_id bigint(20) unsigned NOT NULL DEFAULT 0,
			payload longtext NOT NULL,
			expires_at datetime NOT NULL,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY cache_key (cache_key),
			KEY gallery_id (gallery_id),
			KEY expires_at (expires_at)
		) {$charset_collate};";

		dbDelta( $sql_galleries );
		dbDelta( $sql_cache );
	}

	/**
	 * Inicializa las opciones globales por defecto si no existen.
	 *
	 * @return void
	 */
	private static function init_default_options(): void {
		$defaults = array(
			'privacy_enhanced'         => true,
			'default_cache_ttl'        => 21600,
			'enable_schema_global'     => true,
			'rate_limit_requests'      => 45,
			'rate_limit_window'        => 60,
			'delete_data_on_uninstall' => false,
		);

		$existing = get_option( 'videosyt_global_settings', null );
		if ( ! is_array( $existing ) ) {
			add_option( 'videosyt_global_settings', $defaults, '', false );
		}
	}
}
