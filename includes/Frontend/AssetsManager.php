<?php
/**
 * Gestor de carga condicional de assets en el frontend (sin jQuery).
 *
 * Los archivos CSS y JS se registran en `wp_enqueue_scripts` pero solo se encolan
 * cuando realmente se renderiza un shortcode o bloque de VideosYT en la página.
 *
 * @package VideosYT\Frontend
 */

declare(strict_types=1);

namespace VideosYT\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class AssetsManager
 */
final class AssetsManager {

	/**
	 * Bandera para evitar localización duplicada.
	 *
	 * @var bool
	 */
	private bool $enqueued = false;

	/**
	 * Registra los hooks de registro de assets.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'enqueue_block_assets', array( $this, 'register_assets' ) );
	}

	/**
	 * Registra el CSS y JS ligero del frontend (sin dependencias de jQuery).
	 *
	 * @return void
	 */
	public function register_assets(): void {
		wp_register_style(
			'videosyt-public',
			VIDEOSYT_PLUGIN_URL . 'assets/public/videosyt.css',
			array(),
			VIDEOSYT_VERSION
		);

		wp_register_script(
			'videosyt-public',
			VIDEOSYT_PLUGIN_URL . 'assets/public/videosyt.js',
			array(),
			VIDEOSYT_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Encola los assets bajo demanda al renderizar una galería.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! wp_style_is( 'videosyt-public', 'registered' ) ) {
			$this->register_assets();
		}

		wp_enqueue_style( 'videosyt-public' );
		wp_enqueue_script( 'videosyt-public' );

		if ( ! $this->enqueued ) {
			$this->enqueued = true;

			wp_localize_script(
				'videosyt-public',
				'VideosYTPublic',
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( 'videosyt_public_nonce' ),
					'i18n'    => array(
						'views'           => esc_html__( 'vistas', 'videosyt' ),
						'likes'           => esc_html__( 'Me gusta', 'videosyt' ),
						'approval'        => esc_html__( 'aprobación', 'videosyt' ),
						'subscribe'       => esc_html__( 'Suscribirse', 'videosyt' ),
						'watchOnYoutube'  => esc_html__( 'Ver en YouTube', 'videosyt' ),
						'comments'        => esc_html__( 'Comentarios', 'videosyt' ),
						'loadingComments' => esc_html__( 'Cargando comentarios...', 'videosyt' ),
						'noComments'      => esc_html__( 'No hay comentarios disponibles para este video.', 'videosyt' ),
						'share'           => esc_html__( 'Compartir', 'videosyt' ),
						'copyLink'        => esc_html__( 'Copiar enlace', 'videosyt' ),
						'copied'          => esc_html__( '¡Copiado!', 'videosyt' ),
						'close'           => esc_html__( 'Cerrar reproductor', 'videosyt' ),
						'noResults'       => esc_html__( 'No se encontraron videos que coincidan con tu búsqueda.', 'videosyt' ),
						'loadMore'        => esc_html__( 'Cargar más videos', 'videosyt' ),
						'prev'            => esc_html__( 'Anterior', 'videosyt' ),
						'next'            => esc_html__( 'Siguiente', 'videosyt' ),
					),
				)
			);
		}
	}
}
