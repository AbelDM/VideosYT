<?php
/**
 * Limpieza opcional al desinstalar VideosYT desde el panel de WordPress.
 *
 * Solo elimina tablas y opciones si el administrador activó explícitamente
 * la opción "Eliminar datos al desinstalar" en Ajustes de VideosYT.
 *
 * @package VideosYT
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$videosyt_settings = get_option( 'videosyt_global_settings', array() );
$videosyt_cleanup  = is_array( $videosyt_settings ) && ! empty( $videosyt_settings['delete_data_on_uninstall'] );

if ( ! $videosyt_cleanup ) {
	return;
}

global $wpdb;

$galleries_table = $wpdb->prefix . 'videosyt_galleries';
$cache_table     = $wpdb->prefix . 'videosyt_cache';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$galleries_table}" );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$cache_table}" );

delete_option( 'videosyt_global_settings' );
delete_option( 'videosyt_api_key_encrypted' );
delete_option( 'videosyt_db_version' );
delete_transient( 'videosyt_update_manifest_cache' );

wp_clear_scheduled_hook( 'videosyt_cron_sync_galleries' );
