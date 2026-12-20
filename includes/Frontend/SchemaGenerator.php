<?php
/**
 * Generador automático de datos estructurados JSON-LD (VideoObject Schema) para SEO.
 *
 * @package VideosYT\Frontend
 */

declare(strict_types=1);

namespace VideosYT\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Class SchemaGenerator
 */
final class SchemaGenerator {

	/**
	 * Construye el bloque `<script type="application/ld+json">` con VideoObject Schema.
	 *
	 * @param array<int, array<string, mixed>> $videos           Lista de videos visibles en la galería.
	 * @param bool                             $privacy_enhanced Usar dominio youtube-nocookie.com.
	 * @return string HTML del script JSON-LD o cadena vacía si no hay videos.
	 */
	public function render( array $videos, bool $privacy_enhanced = true ): string {
		if ( empty( $videos ) ) {
			return '';
		}

		$embed_host = $privacy_enhanced ? 'https://www.youtube-nocookie.com/embed/' : 'https://www.youtube.com/embed/';
		$elements   = array();
		$position   = 1;

		foreach ( array_slice( $videos, 0, 20 ) as $video ) {
			$vid = (string) ( $video['id'] ?? '' );
			if ( '' === $vid ) {
				continue;
			}

			$item = array(
				'@type'        => 'VideoObject',
				'name'         => (string) ( $video['title'] ?? '' ),
				'description'  => mb_substr( (string) ( $video['description'] ?? $video['title'] ?? '' ), 0, 500 ),
				'thumbnailUrl' => array(
					(string) ( $video['thumbnail_hd'] ?? $video['thumbnail'] ?? '' ),
				),
				'uploadDate'   => (string) ( $video['published_at'] ?? '' ),
				'duration'     => (string) ( $video['duration_iso'] ?? 'PT0S' ),
				'contentUrl'   => (string) ( $video['youtube_url'] ?? 'https://www.youtube.com/watch?v=' . $vid ),
				'embedUrl'     => $embed_host . $vid,
			);

			if ( ! empty( $video['views'] ) ) {
				$item['interactionStatistic'] = array(
					'@type'                => 'InteractionCounter',
					'interactionType'      => array( '@type' => 'WatchAction' ),
					'userInteractionCount' => (int) $video['views'],
				);
			}

			$elements[] = array(
				'@type'    => 'ListItem',
				'position' => $position,
				'item'     => $item,
			);
			++$position;
		}

		if ( empty( $elements ) ) {
			return '';
		}

		$schema = array(
			'@context'        => 'https://schema.org',
			'@type'           => 'ItemList',
			'itemListElement' => $elements,
		);

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( false === $json ) {
			return '';
		}

		return '<script type="application/ld+json">' . $json . '</script>';
	}
}
