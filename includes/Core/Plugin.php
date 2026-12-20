<?php
/**
 * Orquestador principal (Singleton) del plugin VideosYT.
 *
 * @package VideosYT\Core
 */

declare(strict_types=1);

namespace VideosYT\Core;

use VideosYT\Admin\AdminController;
use VideosYT\Admin\AjaxHandler;
use VideosYT\Api\CacheManager;
use VideosYT\Api\YouTubeClient;
use VideosYT\Blocks\GalleryBlock;
use VideosYT\Frontend\AssetsManager;
use VideosYT\Frontend\GalleryRenderer;
use VideosYT\Frontend\SchemaGenerator;
use VideosYT\Frontend\Shortcode;
use VideosYT\Security\ApiKeyCrypto;
use VideosYT\Security\RateLimiter;
use VideosYT\Security\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Instancia única.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Bandera de inicialización.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Servicios principales.
	 */
	private GalleryRepository $repository;
	private ApiKeyCrypto $crypto;
	private Sanitizer $sanitizer;
	private RateLimiter $rate_limiter;
	private CacheManager $cache;
	private YouTubeClient $youtube;
	private AssetsManager $assets;
	private SchemaGenerator $schema;
	private GalleryRenderer $renderer;

	/**
	 * Devuelve la instancia singleton.
	 *
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor privado.
	 */
	private function __construct() {
		$this->repository   = new GalleryRepository();
		$this->crypto       = new ApiKeyCrypto();
		$this->sanitizer    = new Sanitizer();
		$this->rate_limiter = new RateLimiter();
		$this->cache        = new CacheManager();
		$this->youtube      = new YouTubeClient( $this->crypto, $this->cache );
		$this->assets       = new AssetsManager();
		$this->schema       = new SchemaGenerator();
		$this->renderer     = new GalleryRenderer( $this->repository, $this->youtube, $this->assets, $this->schema );
	}

	/**
	 * Arranca todos los subsistemas del plugin.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		if ( get_option( 'videosyt_db_version', '' ) !== VIDEOSYT_DB_VERSION ) {
			Activator::create_tables();
			update_option( 'videosyt_db_version', VIDEOSYT_DB_VERSION, false );
		}

		$this->assets->register();

		( new Shortcode( $this->renderer ) )->register();
		( new GalleryBlock( $this->repository, $this->renderer ) )->register();
		( new Cron( $this->repository, $this->youtube ) )->register();
		( new AjaxHandler( $this->repository, $this->youtube, $this->crypto, $this->sanitizer, $this->rate_limiter, $this->cache ) )->register();
		( new Updater( VIDEOSYT_PLUGIN_BASENAME, VIDEOSYT_VERSION, VIDEOSYT_UPDATE_MANIFEST_URL ) )->register();

		if ( is_admin() ) {
			( new AdminController( $this->repository, $this->crypto, $this->sanitizer, $this->cache ) )->register();
		}
	}

	/**
	 * Acceso al renderizador (útil para integraciones de terceros o plantillas PHP).
	 *
	 * @return GalleryRenderer
	 */
	public function renderer(): GalleryRenderer {
		return $this->renderer;
	}
}
