<?php
/**
 * Bloque nativo de Gutenberg `videosyt/gallery` con vista previa en vivo (ServerSideRender).
 *
 * @package VideosYT\Blocks
 */

declare(strict_types=1);

namespace VideosYT\Blocks;

use VideosYT\Core\GalleryRepository;
use VideosYT\Frontend\GalleryRenderer;

defined( 'ABSPATH' ) || exit;

/**
 * Class GalleryBlock
 */
final class GalleryBlock {

	private GalleryRepository $repository;
	private GalleryRenderer $renderer;

	/**
	 * Constructor.
	 *
	 * @param GalleryRepository $repository Repositorio de galerías.
	 * @param GalleryRenderer   $renderer   Renderizador de galerías.
	 */
	public function __construct( GalleryRepository $repository, GalleryRenderer $renderer ) {
		$this->repository = $repository;
		$this->renderer   = $renderer;
	}

	/**
	 * Registra el bloque Gutenberg en el hook `init`.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_block' ) );
	}

	/**
	 * Registra script del editor y definición dinámica del bloque `videosyt/gallery`.
	 *
	 * @return void
	 */
	public function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'videosyt-block-editor',
			VIDEOSYT_PLUGIN_URL . 'assets/admin/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render' ),
			VIDEOSYT_VERSION,
			true
		);

		$options = array(
			array(
				'value' => 0,
				'label' => esc_html__( '— Selecciona una galería VideosYT —', 'videosyt' ),
			),
		);

		foreach ( $this->repository->find_all() as $gallery ) {
			$options[] = array(
				'value' => (int) $gallery['id'],
				'label' => sprintf( '#%d — %s', (int) $gallery['id'], (string) $gallery['name'] ),
			);
		}

		wp_localize_script(
			'videosyt-block-editor',
			'VideosYTBlockData',
			array(
				'galleries'  => $options,
				'builderUrl' => admin_url( 'admin.php?page=videosyt' ),
				'i18n'       => array(
					'title'       => esc_html__( 'VideosYT — Galería YouTube', 'videosyt' ),
					'description' => esc_html__( 'Inserta una galería de YouTube con vista previa en vivo y Facade Player.', 'videosyt' ),
					'selectLabel' => esc_html__( 'Galería a mostrar', 'videosyt' ),
					'manageLink'  => esc_html__( 'Administrar galerías en VideosYT', 'videosyt' ),
					'emptyHint'   => esc_html__( 'Selecciona una galería VideosYT en el panel lateral para ver la vista previa en vivo.', 'videosyt' ),
				),
			)
		);

		register_block_type(
			'videosyt/gallery',
			array(
				'editor_script'   => 'videosyt-block-editor',
				'editor_style'    => 'videosyt-public',
				'attributes'      => array(
					'galleryId' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'render_callback' => array( $this, 'render_callback' ),
			)
		);
	}

	/**
	 * Callback de renderizado servidor para el bloque Gutenberg.
	 *
	 * @param array<string, mixed> $attributes Atributos del bloque.
	 * @return string
	 */
	public function render_callback( array $attributes ): string {
		$gallery_id = isset( $attributes['galleryId'] ) ? absint( $attributes['galleryId'] ) : 0;
		if ( $gallery_id <= 0 ) {
			return '<div class="vyt-notice">' . esc_html__( 'Selecciona una galería VideosYT en los ajustes del bloque.', 'videosyt' ) . '</div>';
		}

		return $this->renderer->render( $gallery_id );
	}
}
