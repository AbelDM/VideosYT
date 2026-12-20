<?php
/**
 * Shortcode nativo `[videosyt id="1"]` compatible con Elementor, Divi, WPBakery y editores clásicos.
 *
 * @package VideosYT\Frontend
 */

declare(strict_types=1);

namespace VideosYT\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class Shortcode
 */
final class Shortcode {

	private GalleryRenderer $renderer;

	/**
	 * Constructor.
	 *
	 * @param GalleryRenderer $renderer Renderizador de galerías.
	 */
	public function __construct( GalleryRenderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Registra el shortcode `[videosyt]`.
	 *
	 * @return void
	 */
	public function register(): void {
		add_shortcode( 'videosyt', array( $this, 'handle' ) );
	}

	/**
	 * Procesa el shortcode `[videosyt id="1"]` o `[videosyt slug="mi-galeria"]`.
	 *
	 * @param array<string, mixed>|string $atts Atributos del shortcode.
	 * @return string
	 */
	public function handle( array|string $atts ): string {
		$atts = shortcode_atts(
			array(
				'id'   => 0,
				'slug' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'videosyt'
		);

		return $this->renderer->render(
			absint( $atts['id'] ),
			sanitize_title( (string) $atts['slug'] )
		);
	}
}
