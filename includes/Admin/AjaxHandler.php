<?php
/**
 * Controlador AJAX seguro para administración y carga de comentarios en el frontend.
 *
 * Todas las acciones de administración exigen nonce + capability `manage_options`.
 * Las acciones públicas exigen nonce + RateLimiter.
 *
 * @package VideosYT\Admin
 */

declare(strict_types=1);

namespace VideosYT\Admin;

use VideosYT\Api\CacheManager;
use VideosYT\Api\YouTubeClient;
use VideosYT\Core\GalleryRepository;
use VideosYT\Security\ApiKeyCrypto;
use VideosYT\Security\RateLimiter;
use VideosYT\Security\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Class AjaxHandler
 */
final class AjaxHandler {

	private GalleryRepository $repository;
	private YouTubeClient $youtube;
	private ApiKeyCrypto $crypto;
	private Sanitizer $sanitizer;
	private RateLimiter $rate_limiter;
	private CacheManager $cache;

	/**
	 * Constructor.
	 *
	 * @param GalleryRepository $repository   Repositorio de galerías.
	 * @param YouTubeClient     $youtube      Cliente YouTube API.
	 * @param ApiKeyCrypto      $crypto       Cifrado API Key.
	 * @param Sanitizer         $sanitizer    Sanitizador.
	 * @param RateLimiter       $rate_limiter Limitador de tasa.
	 * @param CacheManager      $cache        Gestor de caché.
	 */
	public function __construct(
		GalleryRepository $repository,
		YouTubeClient $youtube,
		ApiKeyCrypto $crypto,
		Sanitizer $sanitizer,
		RateLimiter $rate_limiter,
		CacheManager $cache
	) {
		$this->repository   = $repository;
		$this->youtube      = $youtube;
		$this->crypto       = $crypto;
		$this->sanitizer    = $sanitizer;
		$this->rate_limiter = $rate_limiter;
		$this->cache        = $cache;
	}

	/**
	 * Registra los endpoints wp_ajax y wp_ajax_nopriv.
	 *
	 * @return void
	 */
	public function register(): void {
		// Endpoints exclusivos de administradores.
		add_action( 'wp_ajax_videosyt_save_gallery', array( $this, 'save_gallery' ) );
		add_action( 'wp_ajax_videosyt_delete_gallery', array( $this, 'delete_gallery' ) );
		add_action( 'wp_ajax_videosyt_duplicate_gallery', array( $this, 'duplicate_gallery' ) );
		add_action( 'wp_ajax_videosyt_sync_gallery', array( $this, 'sync_gallery' ) );
		add_action( 'wp_ajax_videosyt_save_settings', array( $this, 'save_settings' ) );
		add_action( 'wp_ajax_videosyt_test_api_key', array( $this, 'test_api_key' ) );
		add_action( 'wp_ajax_videosyt_purge_cache', array( $this, 'purge_cache' ) );
		add_action( 'wp_ajax_videosyt_preview_sources', array( $this, 'preview_sources' ) );

		// Endpoint público protegido para cargar comentarios bajo demanda en el Lightbox.
		add_action( 'wp_ajax_videosyt_get_comments', array( $this, 'get_comments' ) );
		add_action( 'wp_ajax_nopriv_videosyt_get_comments', array( $this, 'get_comments' ) );
	}

	/**
	 * Guarda o actualiza una galería y purga su caché previa.
	 *
	 * @return void
	 */
	public function save_gallery(): void {
		$this->authorize_admin();

		$raw_json = isset( $_POST['payload'] ) ? wp_unslash( (string) $_POST['payload'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$decoded  = json_decode( $raw_json, true );

		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Payload JSON inválido.', 'videosyt' ) ), 400 );
		}

		$clean = $this->sanitizer->sanitize_gallery( $decoded );
		$id    = $this->repository->save( $clean );

		if ( $id <= 0 ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No se pudo guardar la galería en la base de datos.', 'videosyt' ) ), 500 );
		}

		$this->cache->purge_gallery( $id );

		$saved = $this->repository->find_by_id( $id );
		if ( is_array( $saved ) && $this->crypto->has_api_key() && ! empty( $saved['sources'] ) ) {
			$sync = $this->youtube->sync_gallery( $saved, true );
			if ( ! is_wp_error( $sync ) ) {
				$this->repository->touch_last_synced( $id );
			}
		}

		wp_send_json_success(
			array(
				'id'        => $id,
				'shortcode' => sprintf( '[videosyt id="%d"]', $id ),
				'edit_url'  => admin_url( 'admin.php?page=videosyt&edit=' . $id ),
				'message'   => esc_html__( 'Galería guardada correctamente.', 'videosyt' ),
			)
		);
	}

	/**
	 * Elimina una galería y su caché asociada.
	 *
	 * @return void
	 */
	public function delete_gallery(): void {
		$this->authorize_admin();

		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $id <= 0 || ! $this->repository->delete( $id ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No se pudo eliminar la galería.', 'videosyt' ) ), 400 );
		}

		$this->cache->purge_gallery( $id );
		wp_send_json_success( array( 'message' => esc_html__( 'Galería eliminada.', 'videosyt' ) ) );
	}

	/**
	 * Duplica una galería existente.
	 *
	 * @return void
	 */
	public function duplicate_gallery(): void {
		$this->authorize_admin();

		$id       = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$original = $this->repository->find_by_id( $id );
		if ( null === $original ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Galería no encontrada.', 'videosyt' ) ), 404 );
		}

		$copy = array(
			'id'            => 0,
			'name'          => $original['name'] . ' ' . esc_html__( '(Copia)', 'videosyt' ),
			'slug'          => $original['slug'] . '-copia',
			'sources'       => $original['sources'],
			'settings'      => $original['settings'],
			'sync_interval' => $original['sync_interval'],
		);

		$new_id = $this->repository->save( $copy );
		if ( $new_id <= 0 ) {
			wp_send_json_error( array( 'message' => esc_html__( 'No se pudo duplicar la galería.', 'videosyt' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'id'      => $new_id,
				'message' => esc_html__( 'Galería duplicada correctamente.', 'videosyt' ),
			)
		);
	}

	/**
	 * Fuerza la sincronización inmediata de una galería contra YouTube Data API v3.
	 *
	 * @return void
	 */
	public function sync_gallery(): void {
		$this->authorize_admin();

		$id      = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$gallery = $this->repository->find_by_id( $id );

		if ( null === $gallery ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Galería no encontrada.', 'videosyt' ) ), 404 );
		}

		$result = $this->youtube->sync_gallery( $gallery, true );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		$this->repository->touch_last_synced( $id );
		$count = 0;
		foreach ( (array) ( $result['groups'] ?? array() ) as $grp ) {
			$count += count( (array) ( $grp['videos'] ?? array() ) );
		}

		wp_send_json_success(
			array(
				'synced_at' => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
				'count'     => $count,
				'message'   => sprintf(
					/* translators: %d: Number of synchronized videos. */
					esc_html__( 'Sincronización completada: %d videos actualizados.', 'videosyt' ),
					$count
				),
			)
		);
	}

	/**
	 * Guarda los ajustes globales y cifra la nueva API Key si se proporcionó.
	 *
	 * @return void
	 */
	public function save_settings(): void {
		$this->authorize_admin();

		$raw_json = isset( $_POST['payload'] ) ? wp_unslash( (string) $_POST['payload'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$decoded  = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Datos inválidos.', 'videosyt' ) ), 400 );
		}

		$new_key = isset( $decoded['api_key'] ) ? trim( sanitize_text_field( (string) $decoded['api_key'] ) ) : '';
		if ( '' !== $new_key ) {
			if ( ! $this->crypto->save_api_key( $new_key ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Error al cifrar la API Key (verifica extensión OpenSSL).', 'videosyt' ) ), 500 );
			}
		}

		$clean_settings = $this->sanitizer->sanitize_global_settings( $decoded );
		update_option( 'videosyt_global_settings', $clean_settings, false );

		wp_send_json_success(
			array(
				'masked_key' => $this->crypto->get_masked_key(),
				'message'    => esc_html__( 'Ajustes guardados y API Key cifrada con éxito.', 'videosyt' ),
			)
		);
	}

	/**
	 * Prueba la validez de la API Key contra YouTube Data API v3.
	 *
	 * @return void
	 */
	public function test_api_key(): void {
		$this->authorize_admin();

		$candidate = isset( $_POST['api_key'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['api_key'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$result    = $this->youtube->test_connection( '' !== $candidate ? $candidate : null );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( array( 'message' => esc_html__( '¡Conexión exitosa con YouTube Data API v3!', 'videosyt' ) ) );
	}

	/**
	 * Vacía toda la caché local de videos y comentarios.
	 *
	 * @return void
	 */
	public function purge_cache(): void {
		$this->authorize_admin();

		$deleted = $this->cache->purge_all();
		wp_send_json_success(
			array(
				'deleted' => $deleted,
				'message' => esc_html__( 'Caché vaciada correctamente.', 'videosyt' ),
			)
		);
	}

	/**
	 * Resuelve fuentes en vivo para la Vista Previa del constructor al pegar URLs de YouTube.
	 *
	 * @return void
	 */
	public function preview_sources(): void {
		$this->authorize_admin();

		$raw_json = isset( $_POST['payload'] ) ? wp_unslash( (string) $_POST['payload'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$decoded  = json_decode( $raw_json, true );
		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Payload inválido.', 'videosyt' ) ), 400 );
		}

		$sources       = $this->sanitizer->sanitize_sources( is_array( $decoded['sources'] ?? null ) ? $decoded['sources'] : array() );
		$shorts_filter = $this->sanitizer->whitelist( (string) ( $decoded['shorts_filter'] ?? 'all' ), Sanitizer::SHORTS_FILTERS, 'all' );

		if ( empty( $sources ) ) {
			wp_send_json_success(
				array(
					'channel_meta'   => array(),
					'groups'         => array(),
					'detected_kinds' => array(),
					'total_videos'   => 0,
				)
			);
		}

		$result = $this->youtube->preview_sources( $sources, $shorts_filter, 12 );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Endpoint público con Rate Limiting para obtener comentarios cacheados de un video en el Popup.
	 *
	 * @return void
	 */
	public function get_comments(): void {
		check_ajax_referer( 'videosyt_public_nonce', 'nonce' );

		if ( ! $this->rate_limiter->allow( 'comments' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Demasiadas peticiones. Inténtalo de nuevo en unos segundos.', 'videosyt' ) ), 429 );
		}

		$video_id = isset( $_POST['video_id'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['video_id'] ) ) : '';
		$comments = $this->youtube->get_video_comments( $video_id );

		if ( is_wp_error( $comments ) ) {
			wp_send_json_error( array( 'message' => $comments->get_error_message() ), 400 );
		}

		wp_send_json_success( array( 'comments' => $comments ) );
	}

	/**
	 * Valida nonce y permisos de administrador.
	 *
	 * @return void
	 */
	private function authorize_admin(): void {
		check_ajax_referer( 'videosyt_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Permisos insuficientes.', 'videosyt' ) ), 403 );
		}
	}
}
