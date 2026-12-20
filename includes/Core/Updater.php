<?php
/**
 * Sistema de actualizaciones automáticas nativo desde GitHub (wp-plugins-updates).
 *
 * Incluye acción "Buscar actualizaciones" en Plugins e ícono SVG del plugin.
 *
 * @package VideosYT\Core
 */

declare(strict_types=1);

namespace VideosYT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Updater
 */
final class Updater {

	/**
	 * Clave del transient para cachear el manifiesto remoto.
	 */
	private const CACHE_KEY = 'videosyt_update_manifest_cache';

	/**
	 * TTL de la caché del manifiesto (6 horas).
	 */
	private const CACHE_TTL = 21600;

	/**
	 * Hosts HTTPS permitidos para prevenir SSRF.
	 *
	 * @var string[]
	 */
	private const ALLOWED_HOSTS = array(
		'raw.githubusercontent.com',
		'github.com',
		'objects.githubusercontent.com',
		'codeload.github.com',
	);

	/**
	 * Basename del plugin (videosyt/videosyt.php).
	 *
	 * @var string
	 */
	private string $plugin_basename;

	/**
	 * Slug del plugin (videosyt).
	 *
	 * @var string
	 */
	private string $plugin_slug;

	/**
	 * Versión instalada actualmente.
	 *
	 * @var string
	 */
	private string $current_version;

	/**
	 * URL HTTPS del manifiesto JSON remoto.
	 *
	 * @var string
	 */
	private string $manifest_url;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_basename Basename del plugin.
	 * @param string $current_version Versión actual instalada.
	 * @param string $manifest_url    URL del manifiesto JSON remoto.
	 */
	public function __construct(
		string $plugin_basename,
		string $current_version,
		string $manifest_url
	) {
		$this->plugin_basename = $plugin_basename;
		$this->plugin_slug     = dirname( $plugin_basename );
		$this->current_version = $current_version;
		$this->manifest_url    = $manifest_url;
	}

	/**
	 * Registra los hooks de actualización automática y comprobación manual.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( $this, 'purge_cache_after_upgrade' ), 10, 2 );

		if ( is_admin() ) {
			add_filter( 'plugin_action_links_' . $this->plugin_basename, array( $this, 'add_check_updates_link' ), 20 );
			add_action( 'admin_init', array( $this, 'handle_manual_update_check' ) );
			add_action( 'admin_notices', array( $this, 'render_manual_check_notice' ) );
		}
	}

	/**
	 * Añade el enlace "Buscar actualizaciones" en la lista de plugins.
	 *
	 * @param string[] $links Enlaces actuales.
	 * @return string[]
	 */
	public function add_check_updates_link( array $links ): array {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return $links;
		}

		$check_url = wp_nonce_url(
			admin_url( 'plugins.php?videosyt_check_updates=1' ),
			'videosyt_check_updates'
		);

		$links[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $check_url ),
			esc_html__( 'Buscar actualizaciones', 'videosyt' )
		);

		return $links;
	}

	/**
	 * Procesa la comprobación manual disparada desde la pantalla de Plugins.
	 *
	 * @return void
	 */
	public function handle_manual_update_check(): void {
		if ( empty( $_GET['videosyt_check_updates'] ) ) {
			return;
		}

		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'No tienes permisos para buscar actualizaciones.', 'videosyt' ) );
		}

		check_admin_referer( 'videosyt_check_updates' );

		delete_transient( self::CACHE_KEY );
		delete_site_transient( 'update_plugins' );

		$remote         = $this->fetch_manifest( true );
		$remote_version = is_array( $remote ) ? sanitize_text_field( (string) ( $remote['version'] ?? '' ) ) : '';
		$has_update     = '' !== $remote_version && version_compare( $this->current_version, $remote_version, '<' );

		wp_update_plugins();

		$redirect_url = add_query_arg(
			array(
				'videosyt_update_checked' => $has_update ? 'available' : 'latest',
				'videosyt_remote_ver'     => rawurlencode( $remote_version ),
			),
			admin_url( 'plugins.php' )
		);

		wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Muestra un aviso en el escritorio tras pulsar "Buscar actualizaciones".
	 *
	 * @return void
	 */
	public function render_manual_check_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['videosyt_update_checked'] ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$status = sanitize_key( wp_unslash( (string) $_GET['videosyt_update_checked'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$remote_ver = isset( $_GET['videosyt_remote_ver'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['videosyt_remote_ver'] ) ) : '';

		if ( 'available' === $status && '' !== $remote_ver ) {
			printf(
				'<div class="notice notice-info is-dismissible"><p><strong>VideosYT:</strong> %s</p></div>',
				sprintf(
					/* translators: %s: Remote plugin version. */
					esc_html__( 'Hay una nueva versión disponible (%s). Ya puedes actualizar desde esta lista.', 'videosyt' ),
					esc_html( $remote_ver )
				)
			);
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p><strong>VideosYT:</strong> %s</p></div>',
			sprintf(
				/* translators: %s: Current plugin version. */
				esc_html__( 'Tienes instalada la última versión disponible (%s).', 'videosyt' ),
				esc_html( $this->current_version )
			)
		);
	}

	/**
	 * Inyecta la actualización disponible y el ícono en el transient de WordPress.
	 *
	 * @param mixed $transient Transient `update_plugins`.
	 * @return mixed
	 */
	public function check_for_update( mixed $transient ): mixed {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$remote = $this->fetch_manifest();
		if ( null === $remote ) {
			return $transient;
		}

		$remote_version = sanitize_text_field( (string) ( $remote['version'] ?? '' ) );
		$download_url   = esc_url_raw( (string) ( $remote['download_url'] ?? '' ) );

		if ( '' === $remote_version || ! $this->is_allowed_url( $download_url ) ) {
			return $transient;
		}

		$requires_wp  = sanitize_text_field( (string) ( $remote['requires'] ?? VIDEOSYT_MIN_WP_VERSION ) );
		$requires_php = sanitize_text_field( (string) ( $remote['requires_php'] ?? VIDEOSYT_MIN_PHP_VERSION ) );
		$tested_wp    = sanitize_text_field( (string) ( $remote['tested'] ?? '' ) );

		global $wp_version;
		$compatible = version_compare( (string) $wp_version, $requires_wp, '>=' )
			&& version_compare( PHP_VERSION, $requires_php, '>=' );

		$icon_url = VIDEOSYT_PLUGIN_URL . 'assets/images/plugin-icon.svg';
		if ( isset( $remote['icons']['svg'] ) && $this->is_allowed_url( (string) $remote['icons']['svg'] ) ) {
			$icon_url = esc_url_raw( (string) $remote['icons']['svg'] );
		}

		$update_obj = (object) array(
			'id'            => $this->plugin_basename,
			'slug'          => $this->plugin_slug,
			'plugin'        => $this->plugin_basename,
			'new_version'   => $remote_version,
			'url'           => esc_url_raw( (string) ( $remote['homepage'] ?? 'https://github.com/AbelDM/VideosYT' ) ),
			'package'       => $download_url,
			'tested'        => $tested_wp,
			'requires_php'  => $requires_php,
			'requires'      => $requires_wp,
			'icons'         => array(
				'svg'     => $icon_url,
				'default' => $icon_url,
			),
			'compatibility' => new \stdClass(),
		);

		if ( $compatible && version_compare( $this->current_version, $remote_version, '<' ) ) {
			$transient->response[ $this->plugin_basename ] = $update_obj;
			unset( $transient->no_update[ $this->plugin_basename ] );
		} else {
			$transient->no_update[ $this->plugin_basename ] = $update_obj;
		}

		return $transient;
	}

	/**
	 * Devuelve metadatos para el modal "Ver detalles de la versión".
	 *
	 * @param mixed  $result Resultado previo.
	 * @param string $action Acción solicitada.
	 * @param object $args   Argumentos.
	 * @return mixed
	 */
	public function plugin_info( mixed $result, string $action, object $args ): mixed {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( ! isset( $args->slug ) || $args->slug !== $this->plugin_slug ) {
			return $result;
		}

		$remote = $this->fetch_manifest();
		if ( null === $remote ) {
			return $result;
		}

		$download_url = esc_url_raw( (string) ( $remote['download_url'] ?? '' ) );
		if ( ! $this->is_allowed_url( $download_url ) ) {
			return $result;
		}

		$sections = array();
		if ( isset( $remote['sections'] ) && is_array( $remote['sections'] ) ) {
			foreach ( $remote['sections'] as $key => $content ) {
				$sections[ sanitize_key( (string) $key ) ] = wp_kses_post( (string) $content );
			}
		}

		$icon_url = VIDEOSYT_PLUGIN_URL . 'assets/images/plugin-icon.svg';
		if ( isset( $remote['icons']['svg'] ) && $this->is_allowed_url( (string) $remote['icons']['svg'] ) ) {
			$icon_url = esc_url_raw( (string) $remote['icons']['svg'] );
		}

		$info                = new \stdClass();
		$info->name          = sanitize_text_field( (string) ( $remote['name'] ?? 'VideosYT' ) );
		$info->slug          = $this->plugin_slug;
		$info->version       = sanitize_text_field( (string) ( $remote['version'] ?? $this->current_version ) );
		$info->author        = wp_kses_post( (string) ( $remote['author'] ?? '<a href="https://github.com/AbelDM">AbelDM</a>' ) );
		$info->homepage      = esc_url_raw( (string) ( $remote['homepage'] ?? 'https://github.com/AbelDM/VideosYT' ) );
		$info->requires      = sanitize_text_field( (string) ( $remote['requires'] ?? VIDEOSYT_MIN_WP_VERSION ) );
		$info->tested        = sanitize_text_field( (string) ( $remote['tested'] ?? '' ) );
		$info->requires_php  = sanitize_text_field( (string) ( $remote['requires_php'] ?? VIDEOSYT_MIN_PHP_VERSION ) );
		$info->last_updated  = sanitize_text_field( (string) ( $remote['last_updated'] ?? '' ) );
		$info->download_link = $download_url;
		$info->icons         = array(
			'svg'     => $icon_url,
			'default' => $icon_url,
		);
		$info->sections      = $sections;

		return $info;
	}

	/**
	 * Purga la caché del manifiesto tras actualizar el plugin.
	 *
	 * @param \WP_Upgrader         $upgrader Upgrader de WordPress.
	 * @param array<string, mixed> $options  Opciones de actualización.
	 * @return void
	 */
	public function purge_cache_after_upgrade( \WP_Upgrader $upgrader, array $options ): void {
		if ( 'update' !== ( $options['action'] ?? '' ) || 'plugin' !== ( $options['type'] ?? '' ) ) {
			return;
		}

		$plugins = $options['plugins'] ?? array();
		if ( is_array( $plugins ) && in_array( $this->plugin_basename, $plugins, true ) ) {
			delete_transient( self::CACHE_KEY );
		}
	}

	/**
	 * Obtiene y cachea el manifiesto JSON remoto.
	 *
	 * @param bool $force_refresh Omitir caché local.
	 * @return array<string, mixed>|null
	 */
	private function fetch_manifest( bool $force_refresh = false ): ?array {
		if ( ! $this->is_allowed_url( $this->manifest_url ) ) {
			return null;
		}

		if ( ! $force_refresh ) {
			$cached = get_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$response = wp_safe_remote_get(
			$this->manifest_url,
			array(
				'timeout'            => 10,
				'redirection'        => 2,
				'sslverify'          => true,
				'reject_unsafe_urls' => true,
				'headers'            => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || empty( $data['version'] ) ) {
			return null;
		}

		set_transient( self::CACHE_KEY, $data, self::CACHE_TTL );

		return $data;
	}

	/**
	 * Valida esquema HTTPS y host permitido de GitHub.
	 *
	 * @param string $url URL a validar.
	 * @return bool
	 */
	private function is_allowed_url( string $url ): bool {
		if ( '' === $url ) {
			return false;
		}

		$parsed = wp_parse_url( $url );
		if ( ! is_array( $parsed ) ) {
			return false;
		}

		$scheme = strtolower( (string) ( $parsed['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parsed['host'] ?? '' ) );

		return 'https' === $scheme && in_array( $host, self::ALLOWED_HOSTS, true );
	}
}
