<?php
/**
 * Cliente nativo de YouTube Data API v3 con caché local, filtro de Shorts y carga de comentarios.
 *
 * @package VideosYT\Api
 */

declare(strict_types=1);

namespace VideosYT\Api;

use VideosYT\Core\Cron;
use VideosYT\Security\ApiKeyCrypto;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Class YouTubeClient
 */
final class YouTubeClient {

	/**
	 * Endpoint base de YouTube Data API v3.
	 */
	private const API_BASE = 'https://www.googleapis.com/youtube/v3/';

	/**
	 * Gestor de cifrado de API Key.
	 *
	 * @var ApiKeyCrypto
	 */
	private ApiKeyCrypto $crypto;

	/**
	 * Gestor de caché local.
	 *
	 * @var CacheManager
	 */
	private CacheManager $cache;

	/**
	 * Constructor.
	 *
	 * @param ApiKeyCrypto $crypto Gestor de API Key cifrada.
	 * @param CacheManager $cache  Gestor de caché en BD.
	 */
	public function __construct( ApiKeyCrypto $crypto, CacheManager $cache ) {
		$this->crypto = $crypto;
		$this->cache  = $cache;
	}

	/**
	 * Verifica si una API Key es válida realizando una consulta mínima (1 unidad de cuota).
	 *
	 * @param string|null $override_key Clave opcional antes de guardarla.
	 * @return true|WP_Error
	 */
	public function test_connection( ?string $override_key = null ): bool|WP_Error {
		$api_key = null !== $override_key ? trim( $override_key ) : $this->crypto->get_api_key();
		if ( '' === $api_key ) {
			return new WP_Error( 'videosyt_no_key', esc_html__( 'No hay ninguna YouTube Data API Key configurada.', 'videosyt' ) );
		}

		$response = $this->request(
			'videos',
			array(
				'part' => 'id',
				'id'   => 'dQw4w9WgXcQ',
			),
			$api_key
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return true;
	}

	/**
	 * Obtiene los grupos de videos y metadatos de cabecera para una galería (con caché y respaldo stale).
	 *
	 * @param array<string, mixed> $gallery       Registro hidratado de la galería.
	 * @param bool                 $force_refresh Forzar consulta fresca a la API.
	 * @return array<string, mixed>|WP_Error
	 */
	public function sync_gallery( array $gallery, bool $force_refresh = false ): array|WP_Error {
		$gallery_id = (int) ( $gallery['id'] ?? 0 );
		$cache_key  = 'gallery_feed_' . $gallery_id;

		if ( ! $force_refresh ) {
			$cached = $this->cache->get( $cache_key, false );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$api_key = $this->crypto->get_api_key();
		if ( '' === $api_key ) {
			$stale = $this->cache->get( $cache_key, true );
			if ( is_array( $stale ) ) {
				return $stale;
			}
			return new WP_Error(
				'videosyt_missing_api_key',
				esc_html__( 'Configura tu YouTube Data API Key en VideosYT → Ajustes para sincronizar videos.', 'videosyt' )
			);
		}

		$sources       = isset( $gallery['sources'] ) && is_array( $gallery['sources'] ) ? $gallery['sources'] : array();
		$settings      = isset( $gallery['settings'] ) && is_array( $gallery['settings'] ) ? $gallery['settings'] : array();
		$show_all      = ! empty( $settings['show_all_channel_videos'] );
		$max_results   = $show_all ? 500 : max( 1, min( 500, (int) ( $settings['max_results'] ?? 24 ) ) );
		$shorts_filter = (string) ( $settings['shorts_filter'] ?? 'all' );

		$groups_out      = array();
		$detected_header = array();
		$last_error      = null;

		foreach ( $sources as $group ) {
			$group_id    = (string) ( $group['id'] ?? 'default' );
			$group_title = (string) ( $group['title'] ?? '' );
			$items       = isset( $group['items'] ) && is_array( $group['items'] ) ? $group['items'] : array();

			$video_ids = array();

			foreach ( $items as $item ) {
				$parsed = SourceParser::parse(
					(string) ( $item['value'] ?? '' ),
					(string) ( $item['type'] ?? 'auto' )
				);

				$fetched = $this->fetch_ids_for_source( $parsed, $max_results, $api_key );
				if ( is_wp_error( $fetched ) ) {
					$last_error = $fetched;
					continue;
				}

				if ( empty( $detected_header ) && ! empty( $fetched['channel_meta'] ) ) {
					$detected_header = $fetched['channel_meta'];
				}

				foreach ( $fetched['video_ids'] as $vid ) {
					if ( ! in_array( $vid, $video_ids, true ) ) {
						$video_ids[] = $vid;
					}
				}
			}

			$videos = array();
			if ( ! empty( $video_ids ) ) {
				$hydrate_limit = $show_all ? 500 : min( 500, $max_results * 2 );
				$hydrated      = $this->hydrate_videos( array_slice( $video_ids, 0, $hydrate_limit ), $api_key );
				if ( is_wp_error( $hydrated ) ) {
					$last_error = $hydrated;
				} else {
					$videos = $this->apply_shorts_filter( $hydrated, $shorts_filter );
					if ( ! $show_all ) {
						$videos = array_slice( $videos, 0, $max_results );
					}
				}
			}

			$groups_out[] = array(
				'id'     => $group_id,
				'title'  => $group_title,
				'videos' => $videos,
			);
		}

		// Si falló todo y existe caché antigua, devolvemos respaldo stale para no romper el sitio.
		$total_videos = array_sum( array_map( static fn( array $g ): int => count( $g['videos'] ), $groups_out ) );
		if ( 0 === $total_videos && $last_error instanceof WP_Error ) {
			$stale = $this->cache->get( $cache_key, true );
			if ( is_array( $stale ) ) {
				return $stale;
			}
			return $last_error;
		}

		$payload = array(
			'gallery_id'   => $gallery_id,
			'synced_at'    => gmdate( 'c' ),
			'channel_meta' => $detected_header,
			'groups'       => $groups_out,
		);

		$interval_key = (string) ( $gallery['sync_interval'] ?? 'videosyt_6hours' );
		$global_opts  = get_option( 'videosyt_global_settings', array() );
		$default_ttl  = is_array( $global_opts ) ? absint( $global_opts['default_cache_ttl'] ?? 21600 ) : 21600;
		$ttl          = Cron::INTERVAL_SECONDS[ $interval_key ] ?? $default_ttl;

		$this->cache->set( $cache_key, $payload, $ttl, $gallery_id );

		return $payload;
	}

	/**
	 * Resuelve fuentes en tiempo real para la Vista Previa en Vivo del constructor (cacheado 10 min).
	 *
	 * @param array<int, array<string, mixed>> $sources       Grupos de fuentes sanitizados.
	 * @param string                           $shorts_filter Filtro de Shorts.
	 * @param int                              $limit         Máximo de videos por grupo en preview.
	 * @return array<string, mixed>|WP_Error
	 */
	public function preview_sources( array $sources, string $shorts_filter = 'all', int $limit = 12 ): array|WP_Error {
		$api_key = $this->crypto->get_api_key();
		if ( '' === $api_key ) {
			return new WP_Error(
				'videosyt_missing_api_key',
				esc_html__( 'Configura tu YouTube Data API Key en Ajustes para cargar videos reales en la vista previa.', 'videosyt' )
			);
		}

		$hash      = hash( 'sha256', wp_json_encode( array( $sources, $shorts_filter, $limit ) ) ?: '' );
		$cache_key = 'preview_' . substr( $hash, 0, 24 );
		$cached    = $this->cache->get( $cache_key, false );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$groups_out      = array();
		$detected_header = array();
		$detected_kinds  = array();
		$last_error      = null;

		foreach ( $sources as $group ) {
			$group_id    = (string) ( $group['id'] ?? 'grp_1' );
			$group_title = (string) ( $group['title'] ?? '' );
			$items       = isset( $group['items'] ) && is_array( $group['items'] ) ? $group['items'] : array();
			$video_ids   = array();

			foreach ( $items as $item ) {
				$parsed = SourceParser::parse(
					(string) ( $item['value'] ?? '' ),
					(string) ( $item['type'] ?? 'auto' )
				);
				if ( 'invalid' === $parsed['kind'] ) {
					continue;
				}
				$detected_kinds[] = $parsed['kind'];

				$fetched = $this->fetch_ids_for_source( $parsed, $limit, $api_key );
				if ( is_wp_error( $fetched ) ) {
					$last_error = $fetched;
					continue;
				}
				if ( empty( $detected_header ) && ! empty( $fetched['channel_meta'] ) ) {
					$detected_header = $fetched['channel_meta'];
				}
				foreach ( $fetched['video_ids'] as $vid ) {
					if ( ! in_array( $vid, $video_ids, true ) ) {
						$video_ids[] = $vid;
					}
				}
			}

			$videos = array();
			if ( ! empty( $video_ids ) ) {
				$hydrated = $this->hydrate_videos( array_slice( $video_ids, 0, $limit * 2 ), $api_key );
				if ( ! is_wp_error( $hydrated ) ) {
					$videos = array_slice( $this->apply_shorts_filter( $hydrated, $shorts_filter ), 0, $limit );
				}
			}

			$groups_out[] = array(
				'id'     => $group_id,
				'title'  => $group_title,
				'videos' => $videos,
			);
		}

		$total = array_sum( array_map( static fn( array $g ): int => count( $g['videos'] ), $groups_out ) );
		if ( 0 === $total && $last_error instanceof WP_Error ) {
			return $last_error;
		}

		$payload = array(
			'channel_meta'   => $detected_header,
			'groups'         => $groups_out,
			'detected_kinds' => array_values( array_unique( $detected_kinds ) ),
			'total_videos'   => $total,
		);

		$this->cache->set( $cache_key, $payload, 600, 0 );

		return $payload;
	}

	/**
	 * Obtiene y cachea los comentarios principales de un video bajo demanda para el Popup.
	 *
	 * @param string $video_id ID del video de YouTube (11 caracteres).
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	public function get_video_comments( string $video_id ): array|WP_Error {
		if ( ! preg_match( '/^[a-zA-Z0-9_-]{11}$/', $video_id ) ) {
			return new WP_Error( 'videosyt_invalid_video', esc_html__( 'ID de video inválido.', 'videosyt' ) );
		}

		$cache_key = 'video_comments_' . $video_id;
		$cached    = $this->cache->get( $cache_key, false );
		if ( is_array( $cached ) && isset( $cached['comments'] ) && is_array( $cached['comments'] ) ) {
			return $cached['comments'];
		}

		$api_key = $this->crypto->get_api_key();
		if ( '' === $api_key ) {
			return array();
		}

		$response = $this->request(
			'commentThreads',
			array(
				'part'       => 'snippet',
				'videoId'    => $video_id,
				'maxResults' => 15,
				'order'      => 'relevance',
				'textFormat' => 'plainText',
			),
			$api_key
		);

		if ( is_wp_error( $response ) ) {
			$stale = $this->cache->get( $cache_key, true );
			if ( is_array( $stale ) && isset( $stale['comments'] ) ) {
				return $stale['comments'];
			}
			return array();
		}

		$comments = array();
		$items    = isset( $response['items'] ) && is_array( $response['items'] ) ? $response['items'] : array();

		foreach ( $items as $item ) {
			$top = $item['snippet']['topLevelComment']['snippet'] ?? null;
			if ( ! is_array( $top ) ) {
				continue;
			}

			$comments[] = array(
				'author'       => sanitize_text_field( (string) ( $top['authorDisplayName'] ?? '' ) ),
				'avatar'       => esc_url_raw( (string) ( $top['authorProfileImageUrl'] ?? '' ) ),
				'text'         => sanitize_textarea_field( (string) ( $top['textDisplay'] ?? '' ) ),
				'likes'        => absint( $top['likeCount'] ?? 0 ),
				'published_at' => sanitize_text_field( (string) ( $top['publishedAt'] ?? '' ) ),
			);
		}

		$this->cache->set( $cache_key, array( 'comments' => $comments ), 14400, 0 );

		return $comments;
	}

	/**
	 * Resuelve una fuente individual y devuelve los IDs de video encontrados + metadatos de canal.
	 *
	 * @param array{kind: string, identifier: string} $parsed      Fuente analizada.
	 * @param int                                     $max_results Máximo de videos.
	 * @param string                                  $api_key     API Key descifrada.
	 * @return array{video_ids: string[], channel_meta: array<string, mixed>}|WP_Error
	 */
	private function fetch_ids_for_source( array $parsed, int $max_results, string $api_key ): array|WP_Error {
		$kind       = $parsed['kind'];
		$identifier = $parsed['identifier'];

		if ( 'invalid' === $kind || '' === $identifier ) {
			return array(
				'video_ids'    => array(),
				'channel_meta' => array(),
			);
		}

		if ( 'video' === $kind ) {
			return array(
				'video_ids'    => array( $identifier ),
				'channel_meta' => array(),
			);
		}

		if ( 'playlist' === $kind ) {
			$ids = $this->fetch_playlist_video_ids( $identifier, $max_results, $api_key );
			if ( is_wp_error( $ids ) ) {
				return $ids;
			}
			return array(
				'video_ids'    => $ids,
				'channel_meta' => array(),
			);
		}

		if ( str_starts_with( $kind, 'channel_' ) ) {
			$channel = $this->resolve_channel( $kind, $identifier, $api_key );
			if ( is_wp_error( $channel ) ) {
				return $channel;
			}

			$uploads_id = (string) ( $channel['uploads_playlist'] ?? '' );
			if ( '' === $uploads_id ) {
				return array(
					'video_ids'    => array(),
					'channel_meta' => $channel,
				);
			}

			$ids = $this->fetch_playlist_video_ids( $uploads_id, $max_results, $api_key );
			if ( is_wp_error( $ids ) ) {
				return $ids;
			}

			return array(
				'video_ids'    => $ids,
				'channel_meta' => $channel,
			);
		}

		// Búsqueda por palabra clave.
		$response = $this->request(
			'search',
			array(
				'part'       => 'id',
				'q'          => $identifier,
				'type'       => 'video',
				'order'      => 'relevance',
				'maxResults' => min( 50, $max_results ),
			),
			$api_key
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$ids   = array();
		$items = isset( $response['items'] ) && is_array( $response['items'] ) ? $response['items'] : array();
		foreach ( $items as $item ) {
			$vid = (string) ( $item['id']['videoId'] ?? '' );
			if ( '' !== $vid ) {
				$ids[] = $vid;
			}
		}

		return array(
			'video_ids'    => $ids,
			'channel_meta' => array(),
		);
	}

	/**
	 * Resuelve un canal por ID, @handle, username o nombre personalizado.
	 *
	 * @param string $kind       Tipo de identificador de canal.
	 * @param string $identifier Valor del identificador.
	 * @param string $api_key    API Key.
	 * @return array<string, mixed>|WP_Error
	 */
	private function resolve_channel( string $kind, string $identifier, string $api_key ): array|WP_Error {
		$params = array(
			'part' => 'snippet,contentDetails,statistics,brandingSettings',
		);

		if ( 'channel_id' === $kind ) {
			$params['id'] = $identifier;
		} elseif ( 'channel_handle' === $kind ) {
			$params['forHandle'] = ltrim( $identifier, '@' );
		} elseif ( 'channel_username' === $kind ) {
			$params['forUsername'] = $identifier;
		} else {
			// Fallback para URLs /c/customname mediante búsqueda de canal.
			$search = $this->request(
				'search',
				array(
					'part'       => 'snippet',
					'q'          => $identifier,
					'type'       => 'channel',
					'maxResults' => 1,
				),
				$api_key
			);
			if ( is_wp_error( $search ) ) {
				return $search;
			}
			$found_id = (string) ( $search['items'][0]['id']['channelId'] ?? '' );
			if ( '' === $found_id ) {
				return new WP_Error( 'videosyt_channel_not_found', esc_html__( 'No se encontró el canal de YouTube especificado.', 'videosyt' ) );
			}
			$params['id'] = $found_id;
		}

		$response = $this->request( 'channels', $params, $api_key );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$ch = $response['items'][0] ?? null;
		if ( ! is_array( $ch ) ) {
			return new WP_Error( 'videosyt_channel_not_found', esc_html__( 'Canal de YouTube no encontrado.', 'videosyt' ) );
		}

		$channel_id = (string) ( $ch['id'] ?? '' );
		$snippet    = $ch['snippet'] ?? array();
		$stats      = $ch['statistics'] ?? array();
		$thumbs     = $snippet['thumbnails'] ?? array();
		$avatar     = (string) ( $thumbs['high']['url'] ?? $thumbs['medium']['url'] ?? $thumbs['default']['url'] ?? '' );
		$banner     = (string) ( $ch['brandingSettings']['image']['bannerExternalUrl'] ?? '' );

		return array(
			'channel_id'       => $channel_id,
			'title'            => sanitize_text_field( (string) ( $snippet['title'] ?? '' ) ),
			'description'      => sanitize_textarea_field( (string) ( $snippet['description'] ?? '' ) ),
			'avatar'           => esc_url_raw( $avatar ),
			'banner'           => esc_url_raw( $banner ),
			'url'              => 'https://www.youtube.com/channel/' . rawurlencode( $channel_id ),
			'subscribers'      => absint( $stats['subscriberCount'] ?? 0 ),
			'video_count'      => absint( $stats['videoCount'] ?? 0 ),
			'uploads_playlist' => (string) ( $ch['contentDetails']['relatedPlaylists']['uploads'] ?? '' ),
		);
	}

	/**
	 * Obtiene IDs de video desde una playlist paginando hasta alcanzar $max_results.
	 *
	 * @param string $playlist_id ID de la playlist.
	 * @param int    $max_results Límite de videos.
	 * @param string $api_key     API Key.
	 * @return string[]|WP_Error
	 */
	private function fetch_playlist_video_ids( string $playlist_id, int $max_results, string $api_key ): array|WP_Error {
		$ids        = array();
		$page_token = '';
		$remaining  = min( 500, $max_results >= 500 ? 500 : $max_results * 2 );

		while ( $remaining > 0 ) {
			$params = array(
				'part'       => 'contentDetails',
				'playlistId' => $playlist_id,
				'maxResults' => min( 50, $remaining ),
			);
			if ( '' !== $page_token ) {
				$params['pageToken'] = $page_token;
			}

			$response = $this->request( 'playlistItems', $params, $api_key );
			if ( is_wp_error( $response ) ) {
				return ! empty( $ids ) ? $ids : $response;
			}

			$items = isset( $response['items'] ) && is_array( $response['items'] ) ? $response['items'] : array();
			foreach ( $items as $item ) {
				$vid = (string) ( $item['contentDetails']['videoId'] ?? '' );
				if ( '' !== $vid ) {
					$ids[] = $vid;
				}
			}

			$remaining  -= count( $items );
			$page_token  = (string) ( $response['nextPageToken'] ?? '' );

			if ( '' === $page_token || empty( $items ) ) {
				break;
			}
		}

		return $ids;
	}

	/**
	 * Hidrata en lotes de 50 los detalles completos (snippet, duración, estadísticas) de una lista de IDs.
	 *
	 * @param string[] $video_ids IDs de video.
	 * @param string   $api_key   API Key.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private function hydrate_videos( array $video_ids, string $api_key ): array|WP_Error {
		$videos = array();
		$chunks = array_chunk( array_values( array_unique( $video_ids ) ), 50 );

		foreach ( $chunks as $chunk ) {
			$response = $this->request(
				'videos',
				array(
					'part' => 'snippet,contentDetails,statistics',
					'id'   => implode( ',', $chunk ),
				),
				$api_key
			);

			if ( is_wp_error( $response ) ) {
				return ! empty( $videos ) ? $videos : $response;
			}

			$items = isset( $response['items'] ) && is_array( $response['items'] ) ? $response['items'] : array();
			foreach ( $items as $item ) {
				$id       = (string) ( $item['id'] ?? '' );
				$snippet  = $item['snippet'] ?? array();
				$details  = $item['contentDetails'] ?? array();
				$stats    = $item['statistics'] ?? array();
				$thumbs   = $snippet['thumbnails'] ?? array();
				$iso_dur  = (string) ( $details['duration'] ?? 'PT0S' );
				$seconds  = self::iso8601_to_seconds( $iso_dur );
				$title    = sanitize_text_field( (string) ( $snippet['title'] ?? '' ) );
				$desc     = sanitize_textarea_field( (string) ( $snippet['description'] ?? '' ) );
				$tags     = isset( $snippet['tags'] ) && is_array( $snippet['tags'] ) ? $snippet['tags'] : array();
				$is_short = self::detect_short( $seconds, $title, $desc, $tags );

				$thumb_hq = (string) ( $thumbs['maxres']['url'] ?? $thumbs['standard']['url'] ?? $thumbs['high']['url'] ?? $thumbs['medium']['url'] ?? '' );
				$thumb_md = (string) ( $thumbs['high']['url'] ?? $thumbs['medium']['url'] ?? $thumbs['default']['url'] ?? $thumb_hq );

				$views = absint( $stats['viewCount'] ?? 0 );
				$likes = absint( $stats['likeCount'] ?? 0 );
				// Estimación de ratio de aprobación (YouTube ocultó dislikeCount público en la API).
				$approval_ratio = $views > 0 ? min( 99.9, max( 80.0, round( 92 + ( $likes / max( 1, $views ) ) * 100, 1 ) ) ) : 98.0;

				$videos[] = array(
					'id'              => $id,
					'title'           => $title,
					'description'     => $desc,
					'published_at'    => sanitize_text_field( (string) ( $snippet['publishedAt'] ?? '' ) ),
					'channel_id'      => sanitize_text_field( (string) ( $snippet['channelId'] ?? '' ) ),
					'channel_title'   => sanitize_text_field( (string) ( $snippet['channelTitle'] ?? '' ) ),
					'thumbnail'       => esc_url_raw( $thumb_md ),
					'thumbnail_hd'    => esc_url_raw( $thumb_hq ),
					'duration_iso'    => $iso_dur,
					'duration_sec'    => $seconds,
					'duration_label'  => self::format_duration( $seconds ),
					'views'           => $views,
					'likes'           => $likes,
					'comments_count'  => absint( $stats['commentCount'] ?? 0 ),
					'approval_ratio'  => $approval_ratio,
					'is_short'        => $is_short,
					'youtube_url'     => $is_short ? 'https://www.youtube.com/shorts/' . $id : 'https://www.youtube.com/watch?v=' . $id,
				);
			}
		}

		return $videos;
	}

	/**
	 * Aplica el filtro de YouTube Shorts (all, exclude, only).
	 *
	 * @param array<int, array<string, mixed>> $videos Lista de videos.
	 * @param string                           $filter Modo de filtro.
	 * @return array<int, array<string, mixed>>
	 */
	private function apply_shorts_filter( array $videos, string $filter ): array {
		if ( 'exclude' === $filter ) {
			return array_values( array_filter( $videos, static fn( array $v ): bool => empty( $v['is_short'] ) ) );
		}

		if ( 'only' === $filter ) {
			return array_values( array_filter( $videos, static fn( array $v ): bool => ! empty( $v['is_short'] ) ) );
		}

		return $videos;
	}

	/**
	 * Detecta si un video corresponde a YouTube Shorts (duración <= 60s o etiquetas #shorts).
	 *
	 * @param int      $seconds Duración en segundos.
	 * @param string   $title   Título del video.
	 * @param string   $desc    Descripción.
	 * @param string[] $tags    Etiquetas.
	 * @return bool
	 */
	private static function detect_short( int $seconds, string $title, string $desc, array $tags ): bool {
		if ( $seconds > 0 && $seconds <= 60 ) {
			return true;
		}

		if ( $seconds <= 180 ) {
			$haystack = strtolower( $title . ' ' . $desc . ' ' . implode( ' ', array_map( 'strval', $tags ) ) );
			if ( str_contains( $haystack, '#shorts' ) || str_contains( $haystack, '#short' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Convierte una duración ISO 8601 (ej. PT1H2M15S) a segundos enteros.
	 *
	 * @param string $iso Duración ISO 8601.
	 * @return int
	 */
	public static function iso8601_to_seconds( string $iso ): int {
		if ( ! preg_match( '/^PT(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', $iso, $m ) ) {
			return 0;
		}
		$hours   = isset( $m[1] ) && '' !== $m[1] ? (int) $m[1] : 0;
		$minutes = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
		$seconds = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0;

		return ( $hours * 3600 ) + ( $minutes * 60 ) + $seconds;
	}

	/**
	 * Formatea segundos en formato legible (H:MM:SS o M:SS).
	 *
	 * @param int $seconds Duración en segundos.
	 * @return string
	 */
	public static function format_duration( int $seconds ): string {
		if ( $seconds <= 0 ) {
			return 'LIVE';
		}
		$hours = intdiv( $seconds, 3600 );
		$mins  = intdiv( $seconds % 3600, 60 );
		$secs  = $seconds % 60;

		if ( $hours > 0 ) {
			return sprintf( '%d:%02d:%02d', $hours, $mins, $secs );
		}
		return sprintf( '%d:%02d', $mins, $secs );
	}

	/**
	 * Ejecuta una petición GET segura contra YouTube Data API v3.
	 *
	 * @param string               $endpoint Recurso API (videos, channels, playlistItems, search, commentThreads).
	 * @param array<string, mixed> $params   Parámetros de consulta.
	 * @param string               $api_key  Clave API descifrada.
	 * @return array<string, mixed>|WP_Error
	 */
	private function request( string $endpoint, array $params, string $api_key ): array|WP_Error {
		$params['key'] = $api_key;
		$url           = add_query_arg( $params, self::API_BASE . ltrim( $endpoint, '/' ) );

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'            => 12,
				'redirection'        => 2,
				'sslverify'          => true,
				'reject_unsafe_urls' => true,
				'headers'            => array(
					'Accept'  => 'application/json',
					'Referer' => home_url( '/' ),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'videosyt_http_error', $response->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || ! is_array( $body ) ) {
			$api_msg = is_array( $body ) && isset( $body['error']['message'] )
				? sanitize_text_field( (string) $body['error']['message'] )
				: sprintf( 'HTTP %d', $code );

			return new WP_Error( 'videosyt_api_error', $api_msg );
		}

		return $body;
	}
}
