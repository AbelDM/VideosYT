<?php
/**
 * Gestor de tareas WP-Cron para sincronización automática de galerías en segundo plano.
 *
 * @package VideosYT\Core
 */

declare(strict_types=1);

namespace VideosYT\Core;

use VideosYT\Api\YouTubeClient;

defined( 'ABSPATH' ) || exit;

/**
 * Class Cron
 */
final class Cron {

	/**
	 * Nombre del hook WP-Cron.
	 */
	public const HOOK = 'videosyt_cron_sync_galleries';

	/**
	 * Mapa de intervalos permitidos a segundos.
	 *
	 * @var array<string, int>
	 */
	public const INTERVAL_SECONDS = array(
		'hourly'          => 3600,
		'videosyt_6hours' => 21600,
		'twicedaily'      => 43200,
		'daily'           => 86400,
	);

	/**
	 * Repositorio de galerías.
	 *
	 * @var GalleryRepository
	 */
	private GalleryRepository $repository;

	/**
	 * Cliente YouTube API.
	 *
	 * @var YouTubeClient
	 */
	private YouTubeClient $youtube_client;

	/**
	 * Constructor.
	 *
	 * @param GalleryRepository $repository     Repositorio de galerías.
	 * @param YouTubeClient     $youtube_client Cliente de YouTube API.
	 */
	public function __construct( GalleryRepository $repository, YouTubeClient $youtube_client ) {
		$this->repository     = $repository;
		$this->youtube_client = $youtube_client;
	}

	/**
	 * Registra los hooks de cron e intervalos personalizados.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'cron_schedules', array( $this, 'register_schedules' ) );
		add_action( self::HOOK, array( $this, 'run_scheduled_sync' ) );

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	/**
	 * Añade el intervalo de 6 horas a WP-Cron.
	 *
	 * @param array<string, array<string, mixed>> $schedules Intervalos registrados.
	 * @return array<string, array<string, mixed>>
	 */
	public function register_schedules( array $schedules ): array {
		if ( ! isset( $schedules['videosyt_6hours'] ) ) {
			$schedules['videosyt_6hours'] = array(
				'interval' => 6 * HOUR_IN_SECONDS,
				'display'  => esc_html__( 'Cada 6 horas (VideosYT)', 'videosyt' ),
			);
		}
		return $schedules;
	}

	/**
	 * Programa el evento maestro horario que evalúa cada galería según su frecuencia.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::HOOK );
		}
	}

	/**
	 * Elimina el evento programado al desactivar el plugin.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Sincroniza todas las galerías cuya ventana de actualización haya vencido.
	 *
	 * @return void
	 */
	public function run_scheduled_sync(): void {
		$galleries = $this->repository->find_all();
		if ( empty( $galleries ) ) {
			return;
		}

		$now = time();

		foreach ( $galleries as $gallery ) {
			$interval_key = (string) ( $gallery['sync_interval'] ?? 'videosyt_6hours' );
			if ( 'manual' === $interval_key ) {
				continue;
			}

			$seconds = self::INTERVAL_SECONDS[ $interval_key ] ?? 21600;
			$last    = ! empty( $gallery['last_synced_at'] ) ? strtotime( (string) $gallery['last_synced_at'] . ' UTC' ) : 0;

			if ( ( $now - $last ) >= $seconds ) {
				$result = $this->youtube_client->sync_gallery( $gallery, true );
				if ( ! is_wp_error( $result ) ) {
					$this->repository->touch_last_synced( (int) $gallery['id'] );
				}
			}
		}
	}
}
