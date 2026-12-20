<?php
/**
 * Sanitización estricta y validación por listas blancas (OWASP) para VideosYT.
 *
 * @package VideosYT\Security
 */

declare(strict_types=1);

namespace VideosYT\Security;

use VideosYT\Core\GalleryRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Class Sanitizer
 */
final class Sanitizer {

	public const HEADER_LAYOUTS = array( 'classic', 'accent', 'minimal', 'hidden' );
	public const CARD_STYLES    = array( 'classic', 'cinema', 'horizontal' );
	public const DIRECTIONS     = array( 'vertical', 'horizontal' );
	public const NAV_MODES      = array( 'load_more', 'pagination', 'none' );
	public const PLAYER_MODES   = array( 'popup', 'inline', 'youtube' );
	public const SKINS          = array( 'light', 'dark', 'red', 'deep_blue', 'minimal' );
	public const SHORTS_FILTERS = array( 'all', 'exclude', 'only' );
	public const SYNC_INTERVALS = array( 'hourly', 'videosyt_6hours', 'twicedaily', 'daily', 'manual' );
	public const SOURCE_TYPES   = array( 'auto', 'channel', 'playlist', 'video', 'search' );
	public const FONT_WEIGHTS   = array( '400', '500', '600', '700', '800', '900' );
	public const FONT_FAMILIES  = array( 'inherit', 'system-ui', 'Inter, sans-serif', 'Roboto, sans-serif', 'Montserrat, sans-serif', 'Poppins, sans-serif', 'Georgia, serif', 'monospace' );

	/**
	 * Sanitiza el payload completo de una galería antes de persistirla en MySQL.
	 *
	 * @param array<string, mixed> $input Datos crudos del formulario/AJAX.
	 * @return array<string, mixed>
	 */
	public function sanitize_gallery( array $input ): array {
		$defaults = GalleryRepository::default_settings();

		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			$name = esc_html__( 'Nueva Galería YouTube', 'videosyt' );
		}

		$slug          = sanitize_title( (string) ( $input['slug'] ?? $name ) );
		$sync_interval = $this->whitelist( (string) ( $input['sync_interval'] ?? 'videosyt_6hours' ), self::SYNC_INTERVALS, 'videosyt_6hours' );

		$raw_sources = isset( $input['sources'] ) && is_array( $input['sources'] ) ? $input['sources'] : array();
		$sources     = $this->sanitize_sources( $raw_sources );

		$raw_settings = isset( $input['settings'] ) && is_array( $input['settings'] ) ? $input['settings'] : array();
		$settings     = $this->sanitize_settings( $raw_settings, $defaults );

		return array(
			'id'            => isset( $input['id'] ) ? absint( $input['id'] ) : 0,
			'name'          => mb_substr( $name, 0, 190 ),
			'slug'          => mb_substr( $slug, 0, 190 ),
			'sources'       => $sources,
			'settings'      => $settings,
			'sync_interval' => $sync_interval,
		);
	}

	/**
	 * Sanitiza los grupos de fuentes de YouTube.
	 *
	 * @param array<int, mixed> $raw_sources Lista cruda de grupos/fuentes.
	 * @return array<int, array<string, mixed>>
	 */
	public function sanitize_sources( array $raw_sources ): array {
		$clean = array();

		foreach ( $raw_sources as $index => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			$group_id = sanitize_key( (string) ( $group['id'] ?? 'grp_' . ( $index + 1 ) ) );
			if ( '' === $group_id ) {
				$group_id = 'grp_' . ( $index + 1 );
			}

			$title = sanitize_text_field( (string) ( $group['title'] ?? '' ) );
			if ( '' === $title ) {
				/* translators: %d: Group number. */
				$title = sprintf( esc_html__( 'Grupo %d', 'videosyt' ), $index + 1 );
			}

			$items_raw = isset( $group['items'] ) && is_array( $group['items'] ) ? $group['items'] : array();
			$items     = array();

			foreach ( $items_raw as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$type  = $this->whitelist( (string) ( $item['type'] ?? 'auto' ), self::SOURCE_TYPES, 'auto' );
				$value = trim( sanitize_text_field( (string) ( $item['value'] ?? '' ) ) );

				if ( '' === $value ) {
					continue;
				}

				if ( 'search' !== $type && str_starts_with( $value, 'http' ) ) {
					$value = esc_url_raw( $value );
				}

				$items[] = array(
					'type'  => $type,
					'value' => mb_substr( $value, 0, 500 ),
				);
			}

			if ( ! empty( $items ) ) {
				$clean[] = array(
					'id'    => $group_id,
					'title' => mb_substr( $title, 0, 120 ),
					'items' => $items,
				);
			}
		}

		return $clean;
	}

	/**
	 * Sanitiza los ajustes visuales, de reproductor, popup y SEO de una galería.
	 *
	 * @param array<string, mixed> $raw      Ajustes crudos.
	 * @param array<string, mixed> $defaults Valores por defecto.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $raw, array $defaults ): array {
		$header_in  = isset( $raw['header'] ) && is_array( $raw['header'] ) ? $raw['header'] : array();
		$layout_in  = isset( $raw['layout'] ) && is_array( $raw['layout'] ) ? $raw['layout'] : array();
		$player_in  = isset( $raw['player'] ) && is_array( $raw['player'] ) ? $raw['player'] : array();
		$popup_in   = isset( $player_in['popup_elements'] ) && is_array( $player_in['popup_elements'] ) ? $player_in['popup_elements'] : array();
		$styling_in    = isset( $raw['styling'] ) && is_array( $raw['styling'] ) ? $raw['styling'] : array();
		$typography_in = isset( $raw['typography'] ) && is_array( $raw['typography'] ) ? $raw['typography'] : array();
		$seo_in        = isset( $raw['seo'] ) && is_array( $raw['seo'] ) ? $raw['seo'] : array();

		$popup_keys     = array_keys( $defaults['player']['popup_elements'] );
		$popup_elements = array();
		foreach ( $popup_keys as $pkey ) {
			$popup_elements[ $pkey ] = ! empty( $popup_in[ $pkey ] );
		}

		return array(
			'shorts_filter'           => $this->whitelist( (string) ( $raw['shorts_filter'] ?? 'all' ), self::SHORTS_FILTERS, 'all' ),
			'max_results'             => max( 1, min( 500, absint( $raw['max_results'] ?? 24 ) ) ),
			'show_all_channel_videos' => ! empty( $raw['show_all_channel_videos'] ),
			'hide_single_tab'         => ! empty( $raw['hide_single_tab'] ),
			'header'          => array(
				'layout'           => $this->whitelist( (string) ( $header_in['layout'] ?? 'classic' ), self::HEADER_LAYOUTS, 'classic' ),
				'logo_url'         => esc_url_raw( (string) ( $header_in['logo_url'] ?? '' ) ),
				'banner_url'       => esc_url_raw( (string) ( $header_in['banner_url'] ?? '' ) ),
				'channel_name'     => mb_substr( sanitize_text_field( (string) ( $header_in['channel_name'] ?? '' ) ), 0, 140 ),
				'description'      => mb_substr( sanitize_textarea_field( (string) ( $header_in['description'] ?? '' ) ), 0, 500 ),
				'channel_url'      => esc_url_raw( (string) ( $header_in['channel_url'] ?? '' ) ),
				'show_subscribe'   => ! empty( $header_in['show_subscribe'] ),
				'subscribers_text' => mb_substr( sanitize_text_field( (string) ( $header_in['subscribers_text'] ?? '' ) ), 0, 60 ),
			),
			'layout'          => array(
				'card_style'      => $this->whitelist( (string) ( $layout_in['card_style'] ?? 'classic' ), self::CARD_STYLES, 'classic' ),
				'direction'       => $this->whitelist( (string) ( $layout_in['direction'] ?? 'vertical' ), self::DIRECTIONS, 'vertical' ),
				'cols_desktop'    => max( 1, min( 6, absint( $layout_in['cols_desktop'] ?? 3 ) ) ),
				'cols_tablet'     => max( 1, min( 4, absint( $layout_in['cols_tablet'] ?? 2 ) ) ),
				'cols_mobile'     => max( 1, min( 2, absint( $layout_in['cols_mobile'] ?? 1 ) ) ),
				'rows'            => max( 1, min( 12, absint( $layout_in['rows'] ?? 3 ) ) ),
				'gutter'          => max( 0, min( 48, absint( $layout_in['gutter'] ?? 20 ) ) ),
				'navigation'      => $this->whitelist( (string) ( $layout_in['navigation'] ?? 'load_more' ), self::NAV_MODES, 'load_more' ),
				'enable_search'   => ! empty( $layout_in['enable_search'] ),
				'show_duration'   => ! empty( $layout_in['show_duration'] ),
				'show_date'       => ! empty( $layout_in['show_date'] ),
				'show_views'      => ! empty( $layout_in['show_views'] ),
				'show_excerpt'    => ! empty( $layout_in['show_excerpt'] ),
				'slider_arrows'   => ! empty( $layout_in['slider_arrows'] ),
				'slider_dots'     => ! empty( $layout_in['slider_dots'] ),
				'slider_autoplay' => ! empty( $layout_in['slider_autoplay'] ),
				'slider_speed'    => max( 2, min( 20, absint( $layout_in['slider_speed'] ?? 5 ) ) ),
				'slider_loop'     => ! empty( $layout_in['slider_loop'] ),
			),
			'player'          => array(
				'mode'             => $this->whitelist( (string) ( $player_in['mode'] ?? 'popup' ), self::PLAYER_MODES, 'popup' ),
				'autoplay'         => ! empty( $player_in['autoplay'] ),
				'privacy_enhanced' => ! empty( $player_in['privacy_enhanced'] ),
				'popup_elements'   => $popup_elements,
			),
			'styling'         => array(
				'skin'          => $this->whitelist( (string) ( $styling_in['skin'] ?? 'light' ), self::SKINS, 'light' ),
				'bg_color'      => $this->sanitize_color_or_transparent( (string) ( $styling_in['bg_color'] ?? '' ) ),
				'header_bg'     => $this->sanitize_color_or_transparent( (string) ( $styling_in['header_bg'] ?? '' ) ),
				'header_text'   => $this->sanitize_hex( (string) ( $styling_in['header_text'] ?? '' ) ),
				'accent_color'  => $this->sanitize_hex( (string) ( $styling_in['accent_color'] ?? '' ) ),
				'tab_bg'        => $this->sanitize_color_or_transparent( (string) ( $styling_in['tab_bg'] ?? '' ) ),
				'tab_text'      => $this->sanitize_hex( (string) ( $styling_in['tab_text'] ?? '' ) ),
				'card_bg'       => $this->sanitize_color_or_transparent( (string) ( $styling_in['card_bg'] ?? '' ) ),
				'card_text'     => $this->sanitize_hex( (string) ( $styling_in['card_text'] ?? '' ) ),
				'popup_bg'      => $this->sanitize_hex( (string) ( $styling_in['popup_bg'] ?? '' ) ),
				'popup_text'    => $this->sanitize_hex( (string) ( $styling_in['popup_text'] ?? '' ) ),
				'border_radius' => max( 0, min( 32, absint( $styling_in['border_radius'] ?? 12 ) ) ),
			),
			'typography'      => array(
				'channel_title' => $this->sanitize_typo_group( $typography_in['channel_title'] ?? array(), 20, '700' ),
				'video_title'   => $this->sanitize_typo_group( $typography_in['video_title'] ?? array(), 15, '600' ),
				'popup_title'   => $this->sanitize_typo_group( $typography_in['popup_title'] ?? array(), 20, '700' ),
			),
			'seo'             => array(
				'enable_schema' => ! empty( $seo_in['enable_schema'] ),
			),
		);
	}

	/**
	 * Sanitiza los ajustes globales del plugin.
	 *
	 * @param array<string, mixed> $input Datos del formulario global.
	 * @return array<string, mixed>
	 */
	public function sanitize_global_settings( array $input ): array {
		return array(
			'privacy_enhanced'         => ! empty( $input['privacy_enhanced'] ),
			'default_cache_ttl'        => max( 300, min( 604800, absint( $input['default_cache_ttl'] ?? 21600 ) ) ),
			'enable_schema_global'     => ! empty( $input['enable_schema_global'] ),
			'rate_limit_requests'      => max( 10, min( 300, absint( $input['rate_limit_requests'] ?? 45 ) ) ),
			'rate_limit_window'        => max( 10, min( 600, absint( $input['rate_limit_window'] ?? 60 ) ) ),
			'delete_data_on_uninstall' => ! empty( $input['delete_data_on_uninstall'] ),
		);
	}

	/**
	 * Valida un color hexadecimal (#RGB o #RRGGBB) o devuelve cadena vacía.
	 *
	 * @param string $color Color de entrada.
	 * @return string
	 */
	public function sanitize_hex( string $color ): string {
		$color = trim( $color );
		if ( '' === $color ) {
			return '';
		}
		$valid = sanitize_hex_color( $color );
		return is_string( $valid ) ? $valid : '';
	}

	/**
	 * Valida un color hexadecimal o el valor literal 'transparent'.
	 *
	 * @param string $color Color de entrada.
	 * @return string
	 */
	public function sanitize_color_or_transparent( string $color ): string {
		$color = trim( strtolower( $color ) );
		if ( 'transparent' === $color ) {
			return 'transparent';
		}
		return $this->sanitize_hex( $color );
	}

	/**
	 * Valida un valor contra una lista blanca estricta.
	 *
	 * @param string   $value   Valor recibido.
	 * @param string[] $allowed Lista blanca permitida.
	 * @param string   $default Valor por defecto si no está en la lista.
	 * @return string
	 */
	public function whitelist( string $value, array $allowed, string $default ): string {
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * Sanitiza un grupo de configuración tipográfica (fuente, color, tamaño y grosor).
	 *
	 * @param mixed  $raw            Datos de entrada.
	 * @param int    $default_size   Tamaño por defecto en px.
	 * @param string $default_weight Peso tipográfico por defecto.
	 * @return array{font: string, color: string, size: int, weight: string}
	 */
	private function sanitize_typo_group( mixed $raw, int $default_size, string $default_weight ): array {
		$arr = is_array( $raw ) ? $raw : array();
		return array(
			'font'   => $this->whitelist( (string) ( $arr['font'] ?? 'inherit' ), self::FONT_FAMILIES, 'inherit' ),
			'color'  => $this->sanitize_hex( (string) ( $arr['color'] ?? '' ) ),
			'size'   => max( 11, min( 48, absint( $arr['size'] ?? $default_size ) ) ),
			'weight' => $this->whitelist( (string) ( $arr['weight'] ?? $default_weight ), self::FONT_WEIGHTS, $default_weight ),
		);
	}
}
