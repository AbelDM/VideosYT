<?php
/**
 * Motor de renderizado HTML del frontend para VideosYT.
 *
 * Implementa Facade Player (0 iframes en carga inicial), cabecera configurable,
 * pestañas de grupos, búsqueda en vivo, grid/carrusel responsive y variables CSS dinámicas.
 *
 * @package VideosYT\Frontend
 */

declare(strict_types=1);

namespace VideosYT\Frontend;

use VideosYT\Api\YouTubeClient;
use VideosYT\Core\GalleryRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class GalleryRenderer
 */
final class GalleryRenderer {

	private GalleryRepository $repository;
	private YouTubeClient $youtube;
	private AssetsManager $assets;
	private SchemaGenerator $schema;

	/**
	 * Constructor.
	 *
	 * @param GalleryRepository $repository Repositorio de galerías.
	 * @param YouTubeClient     $youtube    Cliente YouTube API.
	 * @param AssetsManager     $assets     Gestor de assets condicionales.
	 * @param SchemaGenerator   $schema     Generador VideoObject Schema.
	 */
	public function __construct(
		GalleryRepository $repository,
		YouTubeClient $youtube,
		AssetsManager $assets,
		SchemaGenerator $schema
	) {
		$this->repository = $repository;
		$this->youtube    = $youtube;
		$this->assets     = $assets;
		$this->schema     = $schema;
	}

	/**
	 * Renderiza una galería por ID o slug.
	 *
	 * @param int    $id   ID de la galería.
	 * @param string $slug Slug opcional de la galería.
	 * @return string HTML listo para imprimir.
	 */
	public function render( int $id = 0, string $slug = '' ): string {
		$gallery = $id > 0
			? $this->repository->find_by_id( $id )
			: ( '' !== $slug ? $this->repository->find_by_slug( $slug ) : null );

		if ( null === $gallery ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<div class="vyt-notice vyt-notice--error">' . esc_html__( 'VideosYT: Galería no encontrada. Verifica el ID del shortcode.', 'videosyt' ) . '</div>';
			}
			return '';
		}

		// Carga condicional de CSS y JS únicamente cuando existe una galería en pantalla.
		$this->assets->enqueue();

		$feed = $this->youtube->sync_gallery( $gallery, false );
		if ( is_wp_error( $feed ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<div class="vyt-notice vyt-notice--error"><strong>VideosYT:</strong> ' . esc_html( $feed->get_error_message() ) . '</div>';
			}
			return '';
		}

		$settings     = $gallery['settings'];
		$groups       = isset( $feed['groups'] ) && is_array( $feed['groups'] ) ? $feed['groups'] : array();
		$channel_meta = isset( $feed['channel_meta'] ) && is_array( $feed['channel_meta'] ) ? $feed['channel_meta'] : array();

		$styling    = $settings['styling'];
		$typography = isset( $settings['typography'] ) && is_array( $settings['typography'] ) ? $settings['typography'] : array();
		$layout     = $settings['layout'];
		$header     = $settings['header'];
		$player     = $settings['player'];
		$seo        = $settings['seo'];

		$global_settings  = get_option( 'videosyt_global_settings', array() );
		$privacy_enhanced = ! empty( $player['privacy_enhanced'] )
			|| ( is_array( $global_settings ) && ! empty( $global_settings['privacy_enhanced'] ) );
		$schema_allowed   = ! empty( $seo['enable_schema'] )
			&& ( ! is_array( $global_settings ) || ! isset( $global_settings['enable_schema_global'] ) || ! empty( $global_settings['enable_schema_global'] ) );

		$instance_id = 'vyt-gallery-' . (int) $gallery['id'] . '-' . wp_rand( 100, 9999 );
		$inline_vars = $this->build_css_variables( $styling, $layout, $typography );

		$classes = array(
			'vyt-gallery',
			'vyt-skin--' . sanitize_html_class( (string) $styling['skin'] ),
			'vyt-card-style--' . sanitize_html_class( (string) $layout['card_style'] ),
			'vyt-dir--' . sanitize_html_class( (string) $layout['direction'] ),
		);

		$all_videos = array();
		foreach ( $groups as $grp ) {
			foreach ( (array) ( $grp['videos'] ?? array() ) as $v ) {
				$all_videos[] = $v;
			}
		}

		$client_payload = array(
			'galleryId'       => (int) $gallery['id'],
			'groups'          => $groups,
			'channelMeta'     => $channel_meta,
			'layout'          => $layout,
			'player'          => array(
				'mode'            => (string) $player['mode'],
				'autoplay'        => ! empty( $player['autoplay'] ),
				'privacyEnhanced' => $privacy_enhanced,
				'popupElements'   => $player['popup_elements'],
			),
			'hideSingleTab'   => ! empty( $settings['hide_single_tab'] ),
		);

		$json_payload = wp_json_encode( $client_payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );

		ob_start();
		?>
		<section
			id="<?php echo esc_attr( $instance_id ); ?>"
			class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
			style="<?php echo esc_attr( $inline_vars ); ?>"
			data-vyt-gallery="<?php echo esc_attr( (string) $gallery['id'] ); ?>"
			aria-label="<?php echo esc_attr( (string) $gallery['name'] ); ?>"
		>
			<?php
			if ( 'hidden' !== (string) $header['layout'] ) {
				$fallback_channel_id = (string) ( $all_videos[0]['channel_id'] ?? '' );
				$this->render_header( $header, $channel_meta, $fallback_channel_id, $styling, $typography );
			}
			?>

			<?php
			$show_tabs   = count( $groups ) > 1 || empty( $settings['hide_single_tab'] );
			$show_search = ! empty( $layout['enable_search'] );
			if ( ( $show_tabs && ! empty( $groups ) ) || $show_search ) :
				?>
				<div class="vyt-toolbar">
					<?php if ( $show_tabs && ! empty( $groups ) ) : ?>
						<div class="vyt-tabs" role="tablist">
							<?php foreach ( $groups as $idx => $grp ) : ?>
								<button
									type="button"
									class="vyt-tab<?php echo 0 === $idx ? ' is-active' : ''; ?>"
									role="tab"
									aria-selected="<?php echo 0 === $idx ? 'true' : 'false'; ?>"
									data-vyt-group="<?php echo esc_attr( (string) $grp['id'] ); ?>"
								>
									<?php echo esc_html( (string) $grp['title'] ); ?>
									<span class="vyt-tab-count"><?php echo esc_html( (string) count( (array) ( $grp['videos'] ?? array() ) ) ); ?></span>
								</button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

					<?php if ( $show_search ) : ?>
						<div class="vyt-search-wrap">
							<input
								type="search"
								class="vyt-search-input"
								placeholder="<?php esc_attr_e( 'Buscar videos...', 'videosyt' ); ?>"
								aria-label="<?php esc_attr_e( 'Buscar videos en la galería', 'videosyt' ); ?>"
							/>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="vyt-viewport-wrap">
				<?php if ( 'horizontal' === (string) $layout['direction'] && ! empty( $layout['slider_arrows'] ) ) : ?>
					<button type="button" class="vyt-carousel-arrow vyt-carousel-prev" aria-label="<?php esc_attr_e( 'Anterior', 'videosyt' ); ?>">&#8249;</button>
				<?php endif; ?>

				<div class="vyt-grid" data-vyt-grid>
					<?php
					// Renderizado inicial SSR del primer grupo para LCP óptimo y SEO sin esperar JS.
					$initial_group = $groups[0]['videos'] ?? array();
					$per_page      = max( 1, (int) $layout['cols_desktop'] * (int) $layout['rows'] );
					$initial_slice = 'horizontal' === (string) $layout['direction']
						? $initial_group
						: array_slice( $initial_group, 0, $per_page );

					foreach ( $initial_slice as $video ) {
						$this->render_video_card( $video, $layout );
					}
					?>
				</div>

				<?php if ( 'horizontal' === (string) $layout['direction'] && ! empty( $layout['slider_arrows'] ) ) : ?>
					<button type="button" class="vyt-carousel-arrow vyt-carousel-next" aria-label="<?php esc_attr_e( 'Siguiente', 'videosyt' ); ?>">&#8250;</button>
				<?php endif; ?>
			</div>

			<?php if ( 'horizontal' === (string) $layout['direction'] && ! empty( $layout['slider_dots'] ) ) : ?>
				<div class="vyt-slider-dots" data-vyt-dots></div>
			<?php endif; ?>

			<div class="vyt-nav-bar" data-vyt-nav></div>

			<script type="application/json" class="vyt-gallery-data"><?php echo $json_payload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></script>
		</section>
		<?php
		if ( $schema_allowed ) {
			echo $this->schema->render( $all_videos, $privacy_enhanced ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		return (string) ob_get_clean();
	}

	/**
	 * Renderiza la cabecera configurable (Classic, Accent o Minimal).
	 *
	 * @param array<string, mixed> $header              Ajustes de cabecera.
	 * @param array<string, mixed> $channel_meta        Metadatos detectados del canal.
	 * @param string               $fallback_channel_id ID de canal de respaldo desde el primer video.
	 * @param array<string, mixed> $styling             Ajustes de color.
	 * @param array<string, mixed> $typography          Ajustes de tipografía.
	 * @return void
	 */
	private function render_header(
		array $header,
		array $channel_meta,
		string $fallback_channel_id = '',
		array $styling = array(),
		array $typography = array()
	): void {
		$layout_type = (string) ( $header['layout'] ?? 'classic' );
		$name        = '' !== (string) $header['channel_name'] ? (string) $header['channel_name'] : (string) ( $channel_meta['title'] ?? '' );
		$desc        = '' !== (string) $header['description'] ? (string) $header['description'] : (string) ( $channel_meta['description'] ?? '' );
		$logo        = '' !== (string) $header['logo_url'] ? (string) $header['logo_url'] : (string) ( $channel_meta['avatar'] ?? '' );
		$banner      = '' !== (string) $header['banner_url'] ? (string) $header['banner_url'] : (string) ( $channel_meta['banner'] ?? '' );
		$channel_id  = (string) ( $channel_meta['channel_id'] ?? $fallback_channel_id );
		$channel_url = '' !== (string) $header['channel_url']
			? (string) $header['channel_url']
			: ( ! empty( $channel_meta['url'] )
				? (string) $channel_meta['url']
				: ( '' !== $channel_id ? 'https://www.youtube.com/channel/' . rawurlencode( $channel_id ) : '' ) );
		$sub_url     = '' !== $channel_url ? add_query_arg( 'sub_confirmation', '1', $channel_url ) : '';
		$subs_count  = ! empty( $channel_meta['subscribers'] ) ? number_format_i18n( (int) $channel_meta['subscribers'] ) . ' ' . esc_html__( 'suscriptores', 'videosyt' ) : '';
		$subs_text   = '' !== (string) $header['subscribers_text'] ? (string) $header['subscribers_text'] : $subs_count;

		if ( '' === $name && '' === $logo && '' === $banner ) {
			return;
		}

		$ch_typo     = isset( $typography['channel_title'] ) && is_array( $typography['channel_title'] ) ? $typography['channel_title'] : array();
		$title_color = ! empty( $ch_typo['color'] ) ? (string) $ch_typo['color'] : ( ! empty( $styling['header_text'] ) ? (string) $styling['header_text'] : '' );
		$title_style = '' !== $title_color ? 'color:' . $title_color . ';' : '';
		?>
		<header class="vyt-header vyt-header--<?php echo esc_attr( sanitize_html_class( $layout_type ) ); ?>">
			<?php if ( 'classic' === $layout_type && '' !== $banner ) : ?>
				<div class="vyt-header-banner">
					<img src="<?php echo esc_url( $banner ); ?>" alt="<?php echo esc_attr( $name ); ?>" loading="lazy" decoding="async" />
				</div>
			<?php endif; ?>

			<div class="vyt-header-body">
				<?php if ( '' !== $logo ) : ?>
					<img class="vyt-header-avatar" src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $name ); ?>" width="64" height="64" loading="lazy" decoding="async" />
				<?php endif; ?>

				<div class="vyt-header-info">
					<?php if ( '' !== $name ) : ?>
						<h3 class="vyt-header-title"<?php echo '' !== $title_style ? ' style="' . esc_attr( $title_style ) . '"' : ''; ?>><?php echo esc_html( $name ); ?></h3>
					<?php endif; ?>

					<?php if ( '' !== $subs_text ) : ?>
						<div class="vyt-header-subs"><?php echo esc_html( $subs_text ); ?></div>
					<?php endif; ?>

					<?php if ( '' !== $desc && 'minimal' !== $layout_type ) : ?>
						<p class="vyt-header-desc"><?php echo esc_html( wp_trim_words( $desc, 26 ) ); ?></p>
					<?php endif; ?>
				</div>

				<?php if ( ! empty( $header['show_subscribe'] ) && ( '' !== $channel_id || '' !== $sub_url ) ) : ?>
					<div class="vyt-sub-widget" data-channel-id="<?php echo esc_attr( $channel_id ); ?>" data-sub-url="<?php echo esc_url( $sub_url ); ?>">
						<?php if ( '' !== $channel_id ) : ?>
							<div class="g-ytsubscribe" data-channelid="<?php echo esc_attr( $channel_id ); ?>" data-layout="default" data-count="default"></div>
						<?php endif; ?>
						<?php if ( '' !== $sub_url ) : ?>
							<a class="vyt-subscribe-btn yt-uix-button-subscribe-branded" href="<?php echo esc_url( $sub_url ); ?>" target="_blank" rel="noopener noreferrer">
								<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="currentColor" d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.5 12 3.5 12 3.5s-7.5 0-9.4.6A3 3 0 0 0 .5 6.2 31.4 31.4 0 0 0 0 12a31.4 31.4 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.1c1.9.6 9.4.6 9.4.6s7.5 0 9.4-.6a3 3 0 0 0 2.1-2.1A31.4 31.4 0 0 0 24 12a31.4 31.4 0 0 0-.5-5.8zM9.6 15.6V8.4l6.3 3.6-6.3 3.6z"/></svg>
								<span><?php esc_html_e( 'Suscribirse', 'videosyt' ); ?></span>
							</a>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</header>
		<?php
	}

	/**
	 * Renderiza una tarjeta de video con Facade Player (solo imagen optimizada + botón play SVG).
	 *
	 * @param array<string, mixed> $video  Datos del video.
	 * @param array<string, mixed> $layout Ajustes de layout.
	 * @return void
	 */
	private function render_video_card( array $video, array $layout ): void {
		$vid       = (string) ( $video['id'] ?? '' );
		$title     = (string) ( $video['title'] ?? '' );
		$thumb     = (string) ( $video['thumbnail'] ?? '' );
		$duration  = (string) ( $video['duration_label'] ?? '' );
		$views     = (int) ( $video['views'] ?? 0 );
		$published = (string) ( $video['published_at'] ?? '' );
		$date_str  = '' !== $published ? date_i18n( get_option( 'date_format' ), strtotime( $published ) ) : '';
		?>
		<article class="vyt-card" data-video-id="<?php echo esc_attr( $vid ); ?>">
			<div class="vyt-thumb-wrap" role="button" tabindex="0" aria-label="<?php echo esc_attr( $title ); ?>">
				<img
					class="vyt-thumb"
					src="<?php echo esc_url( $thumb ); ?>"
					alt="<?php echo esc_attr( $title ); ?>"
					loading="lazy"
					decoding="async"
				/>
				<span class="vyt-play-btn" aria-hidden="true">
					<svg viewBox="0 0 68 48" width="56" height="40"><path class="vyt-play-bg" d="M66.52 7.74c-.78-2.93-2.49-5.41-5.42-6.19C55.79.13 34 0 34 0S12.21.13 6.9 1.55C3.97 2.33 2.27 4.81 1.48 7.74.06 13.05 0 24 0 24s.06 10.95 1.48 16.26c.78 2.93 2.49 5.41 5.42 6.19C12.21 47.87 34 48 34 48s21.79-.13 27.1-1.55c2.93-.78 4.64-3.26 5.42-6.19C67.94 34.95 68 24 68 24s-.06-10.95-1.48-16.26z" fill="#ff0000"/><path d="M45 24L27 14v20" fill="#fff"/></svg>
				</span>
				<?php if ( ! empty( $layout['show_duration'] ) && '' !== $duration ) : ?>
					<span class="vyt-duration"><?php echo esc_html( $duration ); ?></span>
				<?php endif; ?>
			</div>

			<div class="vyt-card-body">
				<h4 class="vyt-card-title"><?php echo esc_html( $title ); ?></h4>

				<?php if ( ! empty( $layout['show_views'] ) || ! empty( $layout['show_date'] ) ) : ?>
					<div class="vyt-card-meta">
						<?php if ( ! empty( $layout['show_views'] ) ) : ?>
							<span><?php echo esc_html( number_format_i18n( $views ) . ' ' . __( 'vistas', 'videosyt' ) ); ?></span>
						<?php endif; ?>
						<?php if ( ! empty( $layout['show_date'] ) && '' !== $date_str ) : ?>
							<span><?php echo esc_html( $date_str ); ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $layout['show_excerpt'] ) && ! empty( $video['description'] ) ) : ?>
					<p class="vyt-card-excerpt"><?php echo esc_html( wp_trim_words( (string) $video['description'], 18 ) ); ?></p>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}

	/**
	 * Construye las variables CSS personalizadas (Custom Properties) para la galería y tipografía.
	 *
	 * @param array<string, mixed> $styling    Ajustes de color y bordes.
	 * @param array<string, mixed> $layout     Ajustes de columnas y espaciado.
	 * @param array<string, mixed> $typography Ajustes de fuentes, tamaños, grosores y colores.
	 * @return string
	 */
	private function build_css_variables( array $styling, array $layout, array $typography = array() ): string {
		$vars = array(
			'--vyt-cols-desktop' => (string) (int) $layout['cols_desktop'],
			'--vyt-cols-tablet'  => (string) (int) $layout['cols_tablet'],
			'--vyt-cols-mobile'  => (string) (int) $layout['cols_mobile'],
			'--vyt-gutter'       => (int) $layout['gutter'] . 'px',
			'--vyt-radius'       => (int) ( $styling['border_radius'] ?? 12 ) . 'px',
		);

		$color_map = array(
			'bg_color'     => '--vyt-bg',
			'header_bg'    => '--vyt-header-bg',
			'header_text'  => '--vyt-header-text',
			'accent_color' => '--vyt-accent',
			'tab_bg'       => '--vyt-tab-bg',
			'tab_text'     => '--vyt-tab-text',
			'card_bg'      => '--vyt-card-bg',
			'card_text'    => '--vyt-card-text',
			'popup_bg'     => '--vyt-popup-bg',
			'popup_text'   => '--vyt-popup-text',
		);

		foreach ( $color_map as $key => $css_var ) {
			if ( ! empty( $styling[ $key ] ) ) {
				$vars[ $css_var ] = (string) $styling[ $key ];
			}
		}

		$typo_map = array(
			'channel_title' => 'ch-title',
			'video_title'   => 'vid-title',
			'popup_title'   => 'popup-title',
		);

		foreach ( $typo_map as $key => $prefix ) {
			$t = isset( $typography[ $key ] ) && is_array( $typography[ $key ] ) ? $typography[ $key ] : array();
			if ( ! empty( $t['font'] ) && 'inherit' !== $t['font'] ) {
				$vars[ "--vyt-{$prefix}-font" ] = (string) $t['font'];
			}
			if ( ! empty( $t['color'] ) ) {
				$vars[ "--vyt-{$prefix}-color" ] = (string) $t['color'];
			}
			if ( ! empty( $t['size'] ) ) {
				$vars[ "--vyt-{$prefix}-size" ] = (int) $t['size'] . 'px';
			}
			if ( ! empty( $t['weight'] ) ) {
				$vars[ "--vyt-{$prefix}-weight" ] = (string) $t['weight'];
			}
		}

		$pairs = array();
		foreach ( $vars as $prop => $val ) {
			$pairs[] = $prop . ':' . $val;
		}

		return implode( ';', $pairs );
	}
}
