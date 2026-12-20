<?php
/**
 * Panel de administración de VideosYT: listado de galerías, constructor visual con vista previa
 * en vivo y página de ajustes / API Key cifrada.
 *
 * @package VideosYT\Admin
 */

declare(strict_types=1);

namespace VideosYT\Admin;

use VideosYT\Api\CacheManager;
use VideosYT\Core\GalleryRepository;
use VideosYT\Security\ApiKeyCrypto;
use VideosYT\Security\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Class AdminController
 */
final class AdminController {

	private GalleryRepository $repository;
	private ApiKeyCrypto $crypto;
	private Sanitizer $sanitizer;
	private CacheManager $cache;

	/**
	 * Constructor.
	 *
	 * @param GalleryRepository $repository Repositorio de galerías.
	 * @param ApiKeyCrypto      $crypto     Servicio de cifrado AES-256.
	 * @param Sanitizer         $sanitizer  Sanitizador.
	 * @param CacheManager      $cache      Gestor de caché.
	 */
	public function __construct(
		GalleryRepository $repository,
		ApiKeyCrypto $crypto,
		Sanitizer $sanitizer,
		CacheManager $cache
	) {
		$this->repository = $repository;
		$this->crypto     = $crypto;
		$this->sanitizer  = $sanitizer;
		$this->cache      = $cache;
	}

	/**
	 * Registra los hooks del área de administración.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . VIDEOSYT_PLUGIN_BASENAME, array( $this, 'add_settings_link' ) );
	}

	/**
	 * Añade enlace rápido "Galerías" en la pantalla de Plugins.
	 *
	 * @param string[] $links Enlaces existentes.
	 * @return string[]
	 */
	public function add_settings_link( array $links ): array {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=videosyt' ) ),
				esc_html__( 'Galerías', 'videosyt' )
			)
		);
		return $links;
	}

	/**
	 * Registra el menú principal y submenús en wp-admin.
	 *
	 * @return void
	 */
	public function register_menus(): void {
		$menu_svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"><rect x="2" y="4" width="20" height="14" rx="3.5" stroke="#a7aaad" stroke-width="1.8"/><polygon points="10,8 10,14 15.5,11" fill="#a7aaad"/><rect x="4" y="20" width="4.5" height="2" rx="1" fill="#a7aaad"/><rect x="9.75" y="20" width="4.5" height="2" rx="1" fill="#a7aaad"/><rect x="15.5" y="20" width="4.5" height="2" rx="1" fill="#a7aaad"/></svg>';
		$icon_uri = 'data:image/svg+xml;base64,' . base64_encode( $menu_svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

		add_menu_page(
			esc_html__( 'VideosYT — Galerías YouTube', 'videosyt' ),
			'VideosYT',
			'manage_options',
			'videosyt',
			array( $this, 'render_galleries_page' ),
			$icon_uri,
			58
		);

		add_submenu_page(
			'videosyt',
			esc_html__( 'Todas las galerías', 'videosyt' ),
			esc_html__( 'Galerías', 'videosyt' ),
			'manage_options',
			'videosyt',
			array( $this, 'render_galleries_page' )
		);

		add_submenu_page(
			'videosyt',
			esc_html__( 'Ajustes y API Key', 'videosyt' ),
			esc_html__( 'Ajustes y API Key', 'videosyt' ),
			'manage_options',
			'videosyt-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Encola CSS y JS del constructor únicamente en las páginas de VideosYT.
	 *
	 * @param string $hook_suffix Sufijo de la página actual.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, 'videosyt' ) ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_style(
			'videosyt-admin',
			VIDEOSYT_PLUGIN_URL . 'assets/admin/admin.css',
			array(),
			VIDEOSYT_VERSION
		);

		wp_enqueue_script(
			'videosyt-admin',
			VIDEOSYT_PLUGIN_URL . 'assets/admin/admin.js',
			array(),
			VIDEOSYT_VERSION,
			true
		);

		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$gallery = $edit_id > 0 ? $this->repository->find_by_id( $edit_id ) : null;
		$preview_feed = $edit_id > 0 ? $this->cache->get( 'gallery_feed_' . $edit_id, true ) : null;

		if ( null === $gallery ) {
			$gallery = array(
				'id'            => 0,
				'name'          => '',
				'slug'          => '',
				'sources'       => array(
					array(
						'id'    => 'grp_1',
						'title' => esc_html__( 'Videos Recientes', 'videosyt' ),
						'items' => array(
							array(
								'type'  => 'auto',
								'value' => '',
							),
						),
					),
				),
				'settings'      => GalleryRepository::default_settings(),
				'sync_interval' => 'videosyt_6hours',
			);
		}

		wp_localize_script(
			'videosyt-admin',
			'VideosYTAdmin',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'videosyt_admin_nonce' ),
				'listUrl'     => admin_url( 'admin.php?page=videosyt' ),
				'gallery'     => $gallery,
				'previewFeed' => is_array( $preview_feed ) ? $preview_feed : null,
				'hasApiKey'   => $this->crypto->has_api_key(),
				'i18n'      => array(
					'saved'          => esc_html__( 'Galería guardada correctamente.', 'videosyt' ),
					'synced'         => esc_html__( 'Sincronización completada.', 'videosyt' ),
					'deleted'        => esc_html__( 'Galería eliminada.', 'videosyt' ),
					'copied'         => esc_html__( '¡Shortcode copiado!', 'videosyt' ),
					'confirmDelete'  => esc_html__( '¿Seguro que deseas eliminar esta galería y su caché?', 'videosyt' ),
					'testingKey'     => esc_html__( 'Verificando conexión con YouTube Data API v3...', 'videosyt' ),
					'syncing'        => esc_html__( 'Sincronizando...', 'videosyt' ),
					'saving'         => esc_html__( 'Guardando...', 'videosyt' ),
					'errorGeneric'   => esc_html__( 'Ocurrió un error inesperado.', 'videosyt' ),
					'selectMedia'    => esc_html__( 'Seleccionar imagen', 'videosyt' ),
					'useImage'       => esc_html__( 'Usar esta imagen', 'videosyt' ),
					'groupLabel'     => esc_html__( 'Grupo', 'videosyt' ),
					'sourcePlaceholder' => esc_html__( 'URL de canal (@handle), playlist, video o palabra clave', 'videosyt' ),
				),
			)
		);
	}

	/**
	 * Renderiza la página principal: listado de galerías o constructor visual si se edita/crea una.
	 *
	 * @return void
	 */
	public function render_galleries_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'videosyt' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( (string) $_GET['action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$edit_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0;

		if ( 'new' === $action || $edit_id > 0 ) {
			$this->render_builder_view( $edit_id );
			return;
		}

		$galleries   = $this->repository->find_all();
		$has_api_key = $this->crypto->has_api_key();
		?>
		<div class="wrap vyt-admin-wrap">
			<div class="vyt-admin-header">
				<div class="vyt-brand-title">
					<img class="vyt-brand-icon" src="<?php echo esc_url( VIDEOSYT_PLUGIN_URL . 'assets/images/plugin-icon.svg' ); ?>" alt="VideosYT" width="44" height="44" />
					<div>
						<h1><?php esc_html_e( 'VideosYT — Galerías de YouTube', 'videosyt' ); ?> <span class="vyt-ver-pill">v<?php echo esc_html( VIDEOSYT_VERSION ); ?></span></h1>
						<p class="vyt-subtitle"><?php esc_html_e( '100% nativo en WordPress, sin cuotas mensuales ni servicios cloud de terceros.', 'videosyt' ); ?></p>
					</div>
				</div>
				<div class="vyt-header-actions">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=videosyt-settings' ) ); ?>" class="button">
						<?php esc_html_e( 'Ajustes y API Key', 'videosyt' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=videosyt&action=new' ) ); ?>" class="button button-primary">
						+ <?php esc_html_e( 'Nueva Galería', 'videosyt' ); ?>
					</a>
				</div>
			</div>

			<?php if ( ! $has_api_key ) : ?>
				<div class="notice notice-warning">
					<p>
						<strong><?php esc_html_e( 'Acción requerida:', 'videosyt' ); ?></strong>
						<?php esc_html_e( 'Aún no has configurado tu YouTube Data API Key.', 'videosyt' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=videosyt-settings' ) ); ?>">
							<?php esc_html_e( 'Configúrala ahora con cifrado AES-256 →', 'videosyt' ); ?>
						</a>
					</p>
				</div>
			<?php endif; ?>

			<div id="vyt-admin-toast" class="vyt-toast" role="status" aria-live="polite"></div>

			<?php if ( empty( $galleries ) ) : ?>
				<div class="vyt-empty-state">
					<span class="dashicons dashicons-video-alt3"></span>
					<h2><?php esc_html_e( 'Crea tu primera galería de YouTube', 'videosyt' ); ?></h2>
					<p><?php esc_html_e( 'Combina canales (@handle), playlists, videos y búsquedas en pestañas organizadas con reproductor Facade ultra rápido.', 'videosyt' ); ?></p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=videosyt&action=new' ) ); ?>" class="button button-primary button-hero">
						<?php esc_html_e( 'Crear primera galería', 'videosyt' ); ?>
					</a>
				</div>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped vyt-galleries-table">
					<thead>
						<tr>
							<th style="width:60px;"><?php esc_html_e( 'ID', 'videosyt' ); ?></th>
							<th><?php esc_html_e( 'Nombre', 'videosyt' ); ?></th>
							<th><?php esc_html_e( 'Shortcode', 'videosyt' ); ?></th>
							<th><?php esc_html_e( 'Skin / Layout', 'videosyt' ); ?></th>
							<th><?php esc_html_e( 'Sincronización', 'videosyt' ); ?></th>
							<th style="width:260px;"><?php esc_html_e( 'Acciones', 'videosyt' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $galleries as $g ) : ?>
							<tr data-gallery-row="<?php echo esc_attr( (string) $g['id'] ); ?>">
								<td><strong>#<?php echo esc_html( (string) $g['id'] ); ?></strong></td>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=videosyt&edit=' . (int) $g['id'] ) ); ?>" class="row-title">
										<?php echo esc_html( (string) $g['name'] ); ?>
									</a>
									<div class="vyt-meta-small">
										<?php
										printf(
											/* translators: %d: Number of source groups. */
											esc_html__( '%d grupo(s) de fuentes', 'videosyt' ),
											count( $g['sources'] )
										);
										?>
									</div>
								</td>
								<td>
									<code class="vyt-shortcode-code">[videosyt id="<?php echo esc_attr( (string) $g['id'] ); ?>"]</code>
									<button type="button" class="button button-small vyt-copy-shortcode" data-shortcode='[videosyt id="<?php echo esc_attr( (string) $g['id'] ); ?>"]'>
										<?php esc_html_e( 'Copiar', 'videosyt' ); ?>
									</button>
								</td>
								<td>
									<span class="vyt-badge"><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) ( $g['settings']['styling']['skin'] ?? 'light' ) ) ) ); ?></span>
									<span class="vyt-badge vyt-badge-muted"><?php echo esc_html( ucfirst( (string) ( $g['settings']['layout']['card_style'] ?? 'classic' ) ) ); ?></span>
								</td>
								<td>
									<div><?php echo esc_html( $this->interval_label( (string) $g['sync_interval'] ) ); ?></div>
									<div class="vyt-meta-small vyt-last-sync">
										<?php
										echo $g['last_synced_at']
											? esc_html( (string) $g['last_synced_at'] . ' UTC' )
											: esc_html__( 'Sin sincronizar aún', 'videosyt' );
										?>
									</div>
								</td>
								<td class="vyt-row-actions">
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=videosyt&edit=' . (int) $g['id'] ) ); ?>" class="button button-small button-primary">
										<?php esc_html_e( 'Editar', 'videosyt' ); ?>
									</a>
									<button type="button" class="button button-small vyt-sync-now" data-id="<?php echo esc_attr( (string) $g['id'] ); ?>">
										<?php esc_html_e( 'Sincronizar ahora', 'videosyt' ); ?>
									</button>
									<button type="button" class="button button-small vyt-duplicate-gallery" data-id="<?php echo esc_attr( (string) $g['id'] ); ?>">
										<?php esc_html_e( 'Duplicar', 'videosyt' ); ?>
									</button>
									<button type="button" class="button button-small button-link-delete vyt-delete-gallery" data-id="<?php echo esc_attr( (string) $g['id'] ); ?>">
										<?php esc_html_e( 'Eliminar', 'videosyt' ); ?>
									</button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<?php $this->render_author_card(); ?>
		</div>
		<?php
	}

	/**
	 * Renderiza el constructor visual de galería con pestañas y vista previa en vivo.
	 *
	 * @param int $edit_id ID de galería existente o 0 si es nueva.
	 * @return void
	 */
	private function render_builder_view( int $edit_id ): void {
		$is_edit = $edit_id > 0;
		?>
		<div class="wrap vyt-admin-wrap vyt-builder-wrap">
			<div class="vyt-admin-header vyt-builder-topbar">
				<div class="vyt-brand-title">
					<img class="vyt-brand-icon" src="<?php echo esc_url( VIDEOSYT_PLUGIN_URL . 'assets/images/plugin-icon.svg' ); ?>" alt="VideosYT" width="42" height="42" />
					<div>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=videosyt' ) ); ?>" class="vyt-back-link">
							← <?php esc_html_e( 'Volver a Galerías', 'videosyt' ); ?>
						</a>
						<h1>
							<?php
							echo $is_edit
								? esc_html__( 'Constructor de Galería YouTube', 'videosyt' )
								: esc_html__( 'Nueva Galería YouTube', 'videosyt' );
							?>
							<span class="vyt-ver-pill">v<?php echo esc_html( VIDEOSYT_VERSION ); ?></span>
						</h1>
					</div>
				</div>
				<div class="vyt-header-actions">
					<?php if ( $is_edit ) : ?>
						<button type="button" class="button vyt-btn-soft vyt-sync-now" data-id="<?php echo esc_attr( (string) $edit_id ); ?>">
							↻ <?php esc_html_e( 'Sincronizar ahora', 'videosyt' ); ?>
						</button>
					<?php endif; ?>
					<button type="button" id="vyt-save-gallery-btn" class="button button-primary button-large vyt-btn-accent">
						✓ <?php esc_html_e( 'Guardar Galería', 'videosyt' ); ?>
					</button>
				</div>
			</div>

			<div id="vyt-admin-toast" class="vyt-toast" role="status" aria-live="polite"></div>

			<div class="vyt-builder-grid">
				<!-- Panel de configuración izquierdo -->
				<div class="vyt-builder-controls">
					<div class="vyt-field-row vyt-name-bar">
						<label for="vyt-gallery-name"><?php esc_html_e( 'Nombre de la galería', 'videosyt' ); ?></label>
						<input type="text" id="vyt-gallery-name" class="regular-text" placeholder="<?php esc_attr_e( 'Ej: Canal Corporativo y Tutoriales', 'videosyt' ); ?>" />
					</div>

					<nav class="vyt-builder-tabs" role="tablist">
						<button type="button" class="vyt-tab-btn is-active" data-tab="sources">📺 <?php esc_html_e( 'Fuentes', 'videosyt' ); ?></button>
						<button type="button" class="vyt-tab-btn" data-tab="header">🏷 <?php esc_html_e( 'Cabecera', 'videosyt' ); ?></button>
						<button type="button" class="vyt-tab-btn" data-tab="layout">🎞 <?php esc_html_e( 'Layout & Slider', 'videosyt' ); ?></button>
						<button type="button" class="vyt-tab-btn" data-tab="player">▶ <?php esc_html_e( 'Reproductor', 'videosyt' ); ?></button>
						<button type="button" class="vyt-tab-btn" data-tab="styling">🎨 <?php esc_html_e( 'Diseño & Fuentes', 'videosyt' ); ?></button>
						<button type="button" class="vyt-tab-btn" data-tab="seo">⚡ <?php esc_html_e( 'SEO & Cron', 'videosyt' ); ?></button>
					</nav>

					<!-- TAB 1: FUENTES Y GRUPOS -->
					<section class="vyt-tab-panel is-active" data-panel="sources">
						<p class="description">
							<?php esc_html_e( 'Añade canales (@handle o URL), playlists, videos individuales o palabras clave. Agrupa fuentes en pestañas filtrables.', 'videosyt' ); ?>
						</p>
						<div id="vyt-groups-container"></div>
						<div id="vyt-source-preview-status" class="vyt-source-status" aria-live="polite"></div>
						<button type="button" id="vyt-add-group-btn" class="button">
							+ <?php esc_html_e( 'Añadir Grupo / Pestaña', 'videosyt' ); ?>
						</button>

						<hr />
						<div class="vyt-grid-2">
							<div class="vyt-field">
								<label for="vyt-shorts-filter"><?php esc_html_e( 'Filtro de YouTube Shorts', 'videosyt' ); ?></label>
								<select id="vyt-shorts-filter">
									<option value="all"><?php esc_html_e( 'Incluir todos (Videos + Shorts)', 'videosyt' ); ?></option>
									<option value="exclude"><?php esc_html_e( 'Excluir YouTube Shorts automáticamente', 'videosyt' ); ?></option>
									<option value="only"><?php esc_html_e( 'Mostrar solo YouTube Shorts', 'videosyt' ); ?></option>
								</select>
							</div>
							<div class="vyt-field">
								<label for="vyt-max-results"><?php esc_html_e( 'Máximo de videos por grupo', 'videosyt' ); ?></label>
								<input type="number" id="vyt-max-results" min="1" max="500" value="24" />
							</div>
						</div>
						<div class="vyt-checks-grid">
							<label class="vyt-checkbox">
								<input type="checkbox" id="vyt-show-all-channel-videos" />
								<?php esc_html_e( 'Mostrar todos los videos del canal', 'videosyt' ); ?>
							</label>
							<label class="vyt-checkbox">
								<input type="checkbox" id="vyt-hide-single-tab" />
								<?php esc_html_e( 'Ocultar barra de pestañas si solo hay 1 grupo', 'videosyt' ); ?>
							</label>
						</div>
					</section>

					<!-- TAB 2: CABECERA -->
					<section class="vyt-tab-panel" data-panel="header">
						<div class="vyt-field">
							<label for="vyt-header-layout"><?php esc_html_e( 'Diseño de Cabecera', 'videosyt' ); ?></label>
							<select id="vyt-header-layout">
								<option value="classic"><?php esc_html_e( 'Classic (Banner + Avatar + Info)', 'videosyt' ); ?></option>
								<option value="accent"><?php esc_html_e( 'Accent (Fondo de color destacado)', 'videosyt' ); ?></option>
								<option value="minimal"><?php esc_html_e( 'Minimal (Compacto en una línea)', 'videosyt' ); ?></option>
								<option value="hidden"><?php esc_html_e( 'Ocultar cabecera', 'videosyt' ); ?></option>
							</select>
						</div>
						<div class="vyt-grid-2">
							<div class="vyt-field">
								<label for="vyt-header-name"><?php esc_html_e( 'Nombre del canal (opcional, autocompletado)', 'videosyt' ); ?></label>
								<input type="text" id="vyt-header-name" />
							</div>
							<div class="vyt-field">
								<label for="vyt-header-channel-url"><?php esc_html_e( 'URL del canal para suscripción', 'videosyt' ); ?></label>
								<input type="url" id="vyt-header-channel-url" placeholder="https://www.youtube.com/@tu-canal" />
							</div>
						</div>
						<div class="vyt-field">
							<label for="vyt-header-desc"><?php esc_html_e( 'Descripción de cabecera', 'videosyt' ); ?></label>
							<textarea id="vyt-header-desc" rows="2"></textarea>
						</div>
						<div class="vyt-grid-2">
							<div class="vyt-field">
								<label for="vyt-header-logo"><?php esc_html_e( 'Logo / Avatar URL', 'videosyt' ); ?></label>
								<div class="vyt-media-input">
									<input type="url" id="vyt-header-logo" />
									<button type="button" class="button vyt-pick-media" data-target="vyt-header-logo"><?php esc_html_e( 'Subir', 'videosyt' ); ?></button>
								</div>
							</div>
							<div class="vyt-field">
								<label for="vyt-header-banner"><?php esc_html_e( 'Banner URL', 'videosyt' ); ?></label>
								<div class="vyt-media-input">
									<input type="url" id="vyt-header-banner" />
									<button type="button" class="button vyt-pick-media" data-target="vyt-header-banner"><?php esc_html_e( 'Subir', 'videosyt' ); ?></button>
								</div>
							</div>
						</div>
						<label class="vyt-checkbox">
							<input type="checkbox" id="vyt-header-subscribe" />
							<?php esc_html_e( 'Mostrar botón de Suscribirse en YouTube', 'videosyt' ); ?>
						</label>
					</section>

					<!-- TAB 3: LAYOUT Y SLIDER -->
					<section class="vyt-tab-panel" data-panel="layout">
						<div class="vyt-field">
							<label><?php esc_html_e( 'Modo de visualización', 'videosyt' ); ?></label>
							<div class="vyt-segmented-cards" id="vyt-direction-cards">
								<button type="button" class="vyt-seg-card" data-direction-val="vertical">
									<strong>⊞ <?php esc_html_e( 'Cuadrícula (Grid)', 'videosyt' ); ?></strong>
									<span><?php esc_html_e( 'Filas y columnas responsive', 'videosyt' ); ?></span>
								</button>
								<button type="button" class="vyt-seg-card" data-direction-val="horizontal">
									<strong>⇄ <?php esc_html_e( 'Slider / Carrusel', 'videosyt' ); ?></strong>
									<span><?php esc_html_e( 'Flechas, puntos, táctil y autoplay', 'videosyt' ); ?></span>
								</button>
							</div>
							<select id="vyt-direction" style="display:none;">
								<option value="vertical"><?php esc_html_e( 'Vertical (Cuadrícula)', 'videosyt' ); ?></option>
								<option value="horizontal"><?php esc_html_e( 'Horizontal (Carrusel / Slider táctil)', 'videosyt' ); ?></option>
							</select>
						</div>

						<div id="vyt-slider-options-box" class="vyt-subpanel">
							<h4>⇄ <?php esc_html_e( 'Opciones del Slider / Carrusel', 'videosyt' ); ?></h4>
							<div class="vyt-checks-grid">
								<label class="vyt-checkbox"><input type="checkbox" id="vyt-slider-arrows" /> <?php esc_html_e( 'Mostrar flechas laterales', 'videosyt' ); ?></label>
								<label class="vyt-checkbox"><input type="checkbox" id="vyt-slider-dots" /> <?php esc_html_e( 'Mostrar puntos indicadores', 'videosyt' ); ?></label>
								<label class="vyt-checkbox"><input type="checkbox" id="vyt-slider-autoplay" /> <?php esc_html_e( 'Reproducción automática (Autoplay)', 'videosyt' ); ?></label>
								<label class="vyt-checkbox"><input type="checkbox" id="vyt-slider-loop" /> <?php esc_html_e( 'Bucle infinito (Loop)', 'videosyt' ); ?></label>
							</div>
							<div class="vyt-field" style="margin-top:8px;">
								<label for="vyt-slider-speed"><?php esc_html_e( 'Intervalo de Autoplay (segundos)', 'videosyt' ); ?></label>
								<input type="number" id="vyt-slider-speed" min="2" max="20" value="5" />
							</div>
						</div>

						<div class="vyt-field">
							<label for="vyt-card-style"><?php esc_html_e( 'Layout de vista previa de video', 'videosyt' ); ?></label>
							<select id="vyt-card-style">
								<option value="classic"><?php esc_html_e( 'Classic (Cuadrícula limpia)', 'videosyt' ); ?></option>
								<option value="cinema"><?php esc_html_e( 'Cinema (Enfoque visual grande)', 'videosyt' ); ?></option>
								<option value="horizontal"><?php esc_html_e( 'Horizontal (Lista lateral)', 'videosyt' ); ?></option>
							</select>
						</div>
						<div class="vyt-grid-3">
							<div class="vyt-field">
								<label for="vyt-cols-desktop"><?php esc_html_e( 'Columnas Escritorio', 'videosyt' ); ?></label>
								<input type="number" id="vyt-cols-desktop" min="1" max="6" value="3" />
							</div>
							<div class="vyt-field">
								<label for="vyt-cols-tablet"><?php esc_html_e( 'Columnas Tablet', 'videosyt' ); ?></label>
								<input type="number" id="vyt-cols-tablet" min="1" max="4" value="2" />
							</div>
							<div class="vyt-field">
								<label for="vyt-cols-mobile"><?php esc_html_e( 'Columnas Móvil', 'videosyt' ); ?></label>
								<input type="number" id="vyt-cols-mobile" min="1" max="2" value="1" />
							</div>
						</div>
						<div class="vyt-grid-3">
							<div class="vyt-field">
								<label for="vyt-rows"><?php esc_html_e( 'Filas por página', 'videosyt' ); ?></label>
								<input type="number" id="vyt-rows" min="1" max="12" value="3" />
							</div>
							<div class="vyt-field">
								<label for="vyt-gutter"><?php esc_html_e( 'Espaciado / Gutter (px)', 'videosyt' ); ?></label>
								<input type="number" id="vyt-gutter" min="0" max="48" value="20" />
							</div>
							<div class="vyt-field">
								<label for="vyt-navigation"><?php esc_html_e( 'Navegación', 'videosyt' ); ?></label>
								<select id="vyt-navigation">
									<option value="load_more"><?php esc_html_e( 'Botón "Cargar más"', 'videosyt' ); ?></option>
									<option value="pagination"><?php esc_html_e( 'Paginación numérica', 'videosyt' ); ?></option>
									<option value="none"><?php esc_html_e( 'Sin paginación', 'videosyt' ); ?></option>
								</select>
							</div>
						</div>
						<div class="vyt-checks-grid">
							<label class="vyt-checkbox"><input type="checkbox" id="vyt-enable-search" /> <?php esc_html_e( 'Barra de búsqueda en tiempo real', 'videosyt' ); ?></label>
							<label class="vyt-checkbox"><input type="checkbox" id="vyt-show-duration" /> <?php esc_html_e( 'Mostrar duración en miniatura', 'videosyt' ); ?></label>
							<label class="vyt-checkbox"><input type="checkbox" id="vyt-show-date" /> <?php esc_html_e( 'Mostrar fecha', 'videosyt' ); ?></label>
							<label class="vyt-checkbox"><input type="checkbox" id="vyt-show-views" /> <?php esc_html_e( 'Mostrar vistas', 'videosyt' ); ?></label>
							<label class="vyt-checkbox"><input type="checkbox" id="vyt-show-excerpt" /> <?php esc_html_e( 'Mostrar extracto de descripción', 'videosyt' ); ?></label>
						</div>
					</section>

					<!-- TAB 4: REPRODUCTOR Y POPUP (12 ELEMENTOS) -->
					<section class="vyt-tab-panel" data-panel="player">
						<div class="vyt-field">
							<label for="vyt-player-mode"><?php esc_html_e( 'Modo de reproducción al hacer clic', 'videosyt' ); ?></label>
							<select id="vyt-player-mode">
								<option value="popup"><?php esc_html_e( 'Popup avanzado (Lightbox)', 'videosyt' ); ?></option>
								<option value="inline"><?php esc_html_e( 'Reproductor en línea (Inline Facade)', 'videosyt' ); ?></option>
								<option value="youtube"><?php esc_html_e( 'Abrir directamente en YouTube', 'videosyt' ); ?></option>
							</select>
						</div>
						<div class="vyt-checks-grid">
							<label class="vyt-checkbox"><input type="checkbox" id="vyt-player-autoplay" /> <?php esc_html_e( 'Reproducción automática al abrir', 'videosyt' ); ?></label>
							<label class="vyt-checkbox"><input type="checkbox" id="vyt-player-privacy" /> <?php esc_html_e( 'Modo Privacidad Mejorado GDPR (youtube-nocookie.com)', 'videosyt' ); ?></label>
						</div>

						<h4><?php esc_html_e( '12 Elementos configurables del Popup (Lightbox)', 'videosyt' ); ?></h4>
						<div class="vyt-checks-grid vyt-popup-toggles">
							<?php
							$popup_labels = array(
								'title'          => __( '1. Título del video', 'videosyt' ),
								'description'    => __( '2. Descripción completa', 'videosyt' ),
								'views'          => __( '3. Contador de vistas', 'videosyt' ),
								'likes'          => __( '4. Contador de Likes', 'videosyt' ),
								'dislikes_ratio' => __( '5. Ratio de aprobación', 'videosyt' ),
								'published_at'   => __( '6. Fecha de publicación', 'videosyt' ),
								'duration'       => __( '7. Duración', 'videosyt' ),
								'channel'        => __( '8. Nombre / avatar del canal', 'videosyt' ),
								'subscribe'      => __( '9. Botón de Suscribirse', 'videosyt' ),
								'youtube_link'   => __( '10. Enlace a YouTube', 'videosyt' ),
								'comments'       => __( '11. Comentarios de YouTube', 'videosyt' ),
								'share'          => __( '12. Botones para compartir', 'videosyt' ),
							);
							foreach ( $popup_labels as $key => $label ) :
								?>
								<label class="vyt-checkbox">
									<input type="checkbox" class="vyt-popup-el" data-popup-key="<?php echo esc_attr( $key ); ?>" />
									<?php echo esc_html( $label ); ?>
								</label>
							<?php endforeach; ?>
						</div>
					</section>

					<!-- TAB 5: SKINS Y COLORES -->
					<section class="vyt-tab-panel" data-panel="styling">
						<div class="vyt-field">
							<label><?php esc_html_e( 'Esquemas de color en 1 clic (Skins)', 'videosyt' ); ?></label>
							<div class="vyt-skin-picker">
								<?php
								$skins = array(
									'light'     => __( 'Light', 'videosyt' ),
									'dark'      => __( 'Dark', 'videosyt' ),
									'red'       => __( 'Red', 'videosyt' ),
									'deep_blue' => __( 'Deep Blue', 'videosyt' ),
									'minimal'   => __( 'Minimal', 'videosyt' ),
								);
								foreach ( $skins as $skin_key => $skin_name ) :
									?>
									<button type="button" class="vyt-skin-chip" data-skin="<?php echo esc_attr( $skin_key ); ?>">
										<span class="vyt-skin-dot vyt-skin-dot--<?php echo esc_attr( $skin_key ); ?>"></span>
										<?php echo esc_html( $skin_name ); ?>
									</button>
								<?php endforeach; ?>
							</div>
						</div>

						<h4><?php esc_html_e( 'Personalización granular de colores (opcional)', 'videosyt' ); ?></h4>
						<div class="vyt-color-grid">
							<div class="vyt-color-field">
								<label for="vyt-c-bg"><?php esc_html_e( 'Fondo', 'videosyt' ); ?></label>
								<div class="vyt-color-controls">
									<label class="vyt-transparent-toggle" title="<?php esc_attr_e( 'Fondo transparente', 'videosyt' ); ?>">
										<input type="checkbox" id="vyt-c-bg-transparent" data-transparent-for="bg_color" />
										<span><?php esc_html_e( 'Transp.', 'videosyt' ); ?></span>
									</label>
									<input type="color" id="vyt-c-bg" data-color-key="bg_color" />
								</div>
							</div>
							<div class="vyt-color-field"><label for="vyt-c-accent"><?php esc_html_e( 'Color Acento', 'videosyt' ); ?></label><input type="color" id="vyt-c-accent" data-color-key="accent_color" /></div>
							<div class="vyt-color-field">
								<label for="vyt-c-header-bg"><?php esc_html_e( 'Fondo Cabecera', 'videosyt' ); ?></label>
								<div class="vyt-color-controls">
									<label class="vyt-transparent-toggle" title="<?php esc_attr_e( 'Cabecera transparente', 'videosyt' ); ?>">
										<input type="checkbox" id="vyt-c-header-bg-transparent" data-transparent-for="header_bg" />
										<span><?php esc_html_e( 'Transp.', 'videosyt' ); ?></span>
									</label>
									<input type="color" id="vyt-c-header-bg" data-color-key="header_bg" />
								</div>
							</div>
							<div class="vyt-color-field"><label for="vyt-c-header-text"><?php esc_html_e( 'Texto Cabecera', 'videosyt' ); ?></label><input type="color" id="vyt-c-header-text" data-color-key="header_text" /></div>
							<div class="vyt-color-field"><label for="vyt-c-tab-bg"><?php esc_html_e( 'Fondo Pestañas', 'videosyt' ); ?></label><input type="color" id="vyt-c-tab-bg" data-color-key="tab_bg" /></div>
							<div class="vyt-color-field"><label for="vyt-c-tab-text"><?php esc_html_e( 'Texto Pestañas', 'videosyt' ); ?></label><input type="color" id="vyt-c-tab-text" data-color-key="tab_text" /></div>
							<div class="vyt-color-field"><label for="vyt-c-card-bg"><?php esc_html_e( 'Fondo Tarjetas', 'videosyt' ); ?></label><input type="color" id="vyt-c-card-bg" data-color-key="card_bg" /></div>
							<div class="vyt-color-field"><label for="vyt-c-card-text"><?php esc_html_e( 'Texto Tarjetas', 'videosyt' ); ?></label><input type="color" id="vyt-c-card-text" data-color-key="card_text" /></div>
							<div class="vyt-color-field"><label for="vyt-c-popup-bg"><?php esc_html_e( 'Fondo Popup', 'videosyt' ); ?></label><input type="color" id="vyt-c-popup-bg" data-color-key="popup_bg" /></div>
							<div class="vyt-color-field"><label for="vyt-c-popup-text"><?php esc_html_e( 'Texto Popup', 'videosyt' ); ?></label><input type="color" id="vyt-c-popup-text" data-color-key="popup_text" /></div>
						</div>
						<button type="button" id="vyt-reset-colors-btn" class="button button-small">
							<?php esc_html_e( 'Restablecer colores del Skin', 'videosyt' ); ?>
						</button>

						<div class="vyt-field" style="margin-top:14px;">
							<label for="vyt-border-radius"><?php esc_html_e( 'Radio de bordes (px)', 'videosyt' ); ?>: <strong id="vyt-radius-val">12px</strong></label>
							<input type="range" id="vyt-border-radius" min="0" max="28" value="12" />
						</div>

						<hr />
						<h4>Aa <?php esc_html_e( 'Tipografía (Fuente, Color, Tamaño y Grosor)', 'videosyt' ); ?></h4>
						<?php
						$typo_targets = array(
							'channel_title' => __( 'Título del Canal (Cabecera)', 'videosyt' ),
							'video_title'   => __( 'Título de Videos (Lista / Grid / Slider)', 'videosyt' ),
							'popup_title'   => __( 'Título del Video (Popup / Lightbox)', 'videosyt' ),
						);
						$font_options = array(
							'inherit'                 => __( 'Heredar del tema', 'videosyt' ),
							'system-ui'               => 'System UI',
							'Inter, sans-serif'       => 'Inter',
							'Roboto, sans-serif'      => 'Roboto',
							'Montserrat, sans-serif'  => 'Montserrat',
							'Poppins, sans-serif'     => 'Poppins',
							'Georgia, serif'          => 'Georgia Serif',
							'monospace'               => 'Monospace',
						);
						$weight_options = array(
							'400' => __( 'Normal (400)', 'videosyt' ),
							'500' => __( 'Medium (500)', 'videosyt' ),
							'600' => __( 'SemiBold (600)', 'videosyt' ),
							'700' => __( 'Bold (700)', 'videosyt' ),
							'800' => __( 'ExtraBold (800)', 'videosyt' ),
							'900' => __( 'Black (900)', 'videosyt' ),
						);
						foreach ( $typo_targets as $tkey => $tlabel ) :
							?>
							<div class="vyt-typo-card" data-typo-group="<?php echo esc_attr( $tkey ); ?>">
								<div class="vyt-typo-card-title"><?php echo esc_html( $tlabel ); ?></div>
								<div class="vyt-typo-controls">
									<div class="vyt-field">
										<label><?php esc_html_e( 'Fuente', 'videosyt' ); ?></label>
										<select data-typo-field="font">
											<?php foreach ( $font_options as $fval => $flabel ) : ?>
												<option value="<?php echo esc_attr( $fval ); ?>"><?php echo esc_html( $flabel ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
									<div class="vyt-field">
										<label><?php esc_html_e( 'Grosor', 'videosyt' ); ?></label>
										<select data-typo-field="weight">
											<?php foreach ( $weight_options as $wval => $wlabel ) : ?>
												<option value="<?php echo esc_attr( $wval ); ?>"><?php echo esc_html( $wlabel ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
									<div class="vyt-field">
										<label><?php esc_html_e( 'Tamaño (px)', 'videosyt' ); ?></label>
										<input type="number" min="11" max="48" data-typo-field="size" />
									</div>
									<div class="vyt-field">
										<label><?php esc_html_e( 'Color', 'videosyt' ); ?></label>
										<div class="vyt-typo-color-wrap">
											<input type="color" data-typo-field="color" />
											<button type="button" class="button button-small vyt-clear-typo-color" title="<?php esc_attr_e( 'Usar color del skin', 'videosyt' ); ?>">↺</button>
										</div>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</section>

					<!-- TAB 6: SEO & CRON -->
					<section class="vyt-tab-panel" data-panel="seo">
						<div class="vyt-field">
							<label for="vyt-sync-interval"><?php esc_html_e( 'Sincronización automática (WP-Cron)', 'videosyt' ); ?></label>
							<select id="vyt-sync-interval">
								<option value="hourly"><?php esc_html_e( 'Cada hora', 'videosyt' ); ?></option>
								<option value="videosyt_6hours"><?php esc_html_e( 'Cada 6 horas (Recomendado)', 'videosyt' ); ?></option>
								<option value="twicedaily"><?php esc_html_e( 'Cada 12 horas', 'videosyt' ); ?></option>
								<option value="daily"><?php esc_html_e( 'Cada 24 horas', 'videosyt' ); ?></option>
								<option value="manual"><?php esc_html_e( 'Solo manual', 'videosyt' ); ?></option>
							</select>
						</div>
						<label class="vyt-checkbox">
							<input type="checkbox" id="vyt-enable-schema" />
							<?php esc_html_e( 'Inyectar datos estructurados SEO JSON-LD (VideoObject Schema)', 'videosyt' ); ?>
						</label>
					</section>
				</div>

				<!-- Panel de vista previa en vivo -->
				<div class="vyt-builder-preview-pane">
					<div class="vyt-preview-toolbar">
						<div class="vyt-preview-toolbar-left">
							<span class="vyt-live-dot"></span>
							<strong><?php esc_html_e( 'Vista previa en vivo', 'videosyt' ); ?></strong>
						</div>
						<div class="vyt-preview-devices" role="group" aria-label="<?php esc_attr_e( 'Dispositivo de vista previa', 'videosyt' ); ?>">
							<button type="button" class="vyt-device-btn is-active" data-device="desktop">🖥 <?php esc_html_e( 'Escritorio', 'videosyt' ); ?></button>
							<button type="button" class="vyt-device-btn" data-device="tablet">📱 <?php esc_html_e( 'Tablet', 'videosyt' ); ?></button>
							<button type="button" class="vyt-device-btn" data-device="mobile">📲 <?php esc_html_e( 'Móvil', 'videosyt' ); ?></button>
							<button type="button" class="vyt-device-btn vyt-popup-preview-btn" id="vyt-preview-popup-btn">▶ <?php esc_html_e( 'Ver Popup', 'videosyt' ); ?></button>
						</div>
						<span id="vyt-live-shortcode" class="vyt-shortcode-pill">
							<?php echo $is_edit ? esc_html( '[videosyt id="' . $edit_id . '"]' ) : esc_html__( 'Guarda para obtener el shortcode', 'videosyt' ); ?>
						</span>
					</div>
					<div class="vyt-preview-canvas">
						<div id="vyt-live-preview" class="vyt-live-preview-stage is-desktop"></div>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Renderiza la pantalla de Ajustes globales y gestión cifrada de API Key.
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado.', 'videosyt' ) );
		}

		$settings   = get_option( 'videosyt_global_settings', array() );
		$settings   = is_array( $settings ) ? $settings : array();
		$masked_key = $this->crypto->get_masked_key();
		$cache_stat = $this->cache->stats();
		?>
		<div class="wrap vyt-admin-wrap">
			<div class="vyt-admin-header">
				<div class="vyt-brand-title">
					<img class="vyt-brand-icon" src="<?php echo esc_url( VIDEOSYT_PLUGIN_URL . 'assets/images/plugin-icon.svg' ); ?>" alt="VideosYT" width="44" height="44" />
					<div>
						<h1><?php esc_html_e( 'VideosYT — Ajustes Globales y Seguridad', 'videosyt' ); ?> <span class="vyt-ver-pill">v<?php echo esc_html( VIDEOSYT_VERSION ); ?></span></h1>
						<p class="vyt-subtitle"><?php esc_html_e( 'Cifrado AES-256-CBC de YouTube Data API Key, caché local, privacidad GDPR y rate limiting.', 'videosyt' ); ?></p>
					</div>
				</div>
			</div>

			<div id="vyt-admin-toast" class="vyt-toast" role="status" aria-live="polite"></div>

			<form id="vyt-settings-form" class="vyt-settings-card">
				<h2><?php esc_html_e( 'YouTube Data API v3 (Almacenamiento Cifrado AES-256-CBC)', 'videosyt' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Tu clave se cifra usando OpenSSL AES-256-CBC + HMAC-SHA256 con las sales de WordPress y nunca se envía al navegador de los visitantes.', 'videosyt' ); ?>
				</p>

				<?php if ( '' !== $masked_key ) : ?>
					<p class="vyt-key-status is-ok">
						✓ <?php esc_html_e( 'API Key cifrada activa:', 'videosyt' ); ?> <code><?php echo esc_html( $masked_key ); ?></code>
					</p>
				<?php endif; ?>

				<div class="vyt-field">
					<label for="vyt-api-key-input"><?php esc_html_e( 'Nueva YouTube Data API Key (dejar vacío para conservar la actual)', 'videosyt' ); ?></label>
					<div class="vyt-inline-input">
						<input type="password" id="vyt-api-key-input" autocomplete="new-password" class="regular-text" placeholder="AIzaSy..." />
						<button type="button" id="vyt-test-api-key" class="button">
							<?php esc_html_e( 'Probar conexión', 'videosyt' ); ?>
						</button>
					</div>
				</div>

				<hr />
				<h2><?php esc_html_e( 'Rendimiento, Caché y Privacidad', 'videosyt' ); ?></h2>

				<div class="vyt-grid-2">
					<div class="vyt-field">
						<label for="vyt-default-ttl"><?php esc_html_e( 'TTL de caché por defecto (segundos)', 'videosyt' ); ?></label>
						<input type="number" id="vyt-default-ttl" min="300" max="604800" value="<?php echo esc_attr( (string) ( $settings['default_cache_ttl'] ?? 21600 ) ); ?>" />
					</div>
					<div class="vyt-field">
						<label><?php esc_html_e( 'Estado de caché local MySQL', 'videosyt' ); ?></label>
						<div class="vyt-cache-box">
							<span>
								<?php
								printf(
									/* translators: 1: Active entries, 2: Total entries. */
									esc_html__( '%1$d activas / %2$d totales', 'videosyt' ),
									(int) $cache_stat['active'],
									(int) $cache_stat['total']
								);
								?>
							</span>
							<button type="button" id="vyt-purge-cache-btn" class="button">
								<?php esc_html_e( 'Vaciar toda la caché', 'videosyt' ); ?>
							</button>
						</div>
					</div>
				</div>

				<div class="vyt-grid-2">
					<div class="vyt-field">
						<label for="vyt-rl-requests"><?php esc_html_e( 'Rate Limit público (peticiones máx.)', 'videosyt' ); ?></label>
						<input type="number" id="vyt-rl-requests" min="10" max="300" value="<?php echo esc_attr( (string) ( $settings['rate_limit_requests'] ?? 45 ) ); ?>" />
					</div>
					<div class="vyt-field">
						<label for="vyt-rl-window"><?php esc_html_e( 'Ventana Rate Limit (segundos)', 'videosyt' ); ?></label>
						<input type="number" id="vyt-rl-window" min="10" max="600" value="<?php echo esc_attr( (string) ( $settings['rate_limit_window'] ?? 60 ) ); ?>" />
					</div>
				</div>

				<div class="vyt-checks-grid">
					<label class="vyt-checkbox">
						<input type="checkbox" id="vyt-global-privacy" <?php checked( ! empty( $settings['privacy_enhanced'] ) ); ?> />
						<?php esc_html_e( 'Usar youtube-nocookie.com por defecto (GDPR/RGPD)', 'videosyt' ); ?>
					</label>
					<label class="vyt-checkbox">
						<input type="checkbox" id="vyt-global-schema" <?php checked( ! empty( $settings['enable_schema_global'] ) ); ?> />
						<?php esc_html_e( 'Permitir inyección global de VideoObject Schema JSON-LD', 'videosyt' ); ?>
					</label>
					<label class="vyt-checkbox">
						<input type="checkbox" id="vyt-global-delete-uninstall" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?> />
						<?php esc_html_e( 'Eliminar tablas y opciones al desinstalar el plugin', 'videosyt' ); ?>
					</label>
				</div>

				<p class="submit">
					<button type="submit" id="vyt-save-settings-btn" class="button button-primary button-large">
						<?php esc_html_e( 'Guardar Ajustes', 'videosyt' ); ?>
					</button>
				</p>
			</form>

			<?php $this->render_author_card(); ?>
		</div>
		<?php
	}

	/**
	 * Renderiza la sección oficial de Autor y Soporte del plugin.
	 *
	 * @return void
	 */
	private function render_author_card(): void {
		?>
		<section class="vyt-author-card" aria-label="<?php esc_attr_e( 'Autor del plugin', 'videosyt' ); ?>">
			<div class="vyt-author-left">
				<img class="vyt-author-icon" src="<?php echo esc_url( VIDEOSYT_PLUGIN_URL . 'assets/images/plugin-icon.svg' ); ?>" alt="VideosYT" width="40" height="40" />
				<div>
					<h2 class="vyt-author-heading"><?php esc_html_e( 'Autor y Soporte', 'videosyt' ); ?></h2>
					<p class="vyt-author-meta">
						<strong>Abel Daza</strong> &middot;
						<a href="tel:+51994447715">+51 994447715</a> &middot;
						<span>VideosYT v<?php echo esc_html( VIDEOSYT_VERSION ); ?></span>
					</p>
				</div>
			</div>
			<div class="vyt-author-actions">
				<a href="https://wa.me/51994447715" target="_blank" rel="noopener noreferrer" class="button button-primary vyt-btn-accent">
					<?php esc_html_e( 'Contactar por WhatsApp (+51 994447715)', 'videosyt' ); ?>
				</a>
			</div>
		</section>
		<?php
	}

	/**
	 * Devuelve etiqueta legible para el intervalo de sincronización.
	 *
	 * @param string $interval Clave de intervalo.
	 * @return string
	 */
	private function interval_label( string $interval ): string {
		$map = array(
			'hourly'          => __( 'Cada hora', 'videosyt' ),
			'videosyt_6hours' => __( 'Cada 6 horas', 'videosyt' ),
			'twicedaily'      => __( 'Cada 12 horas', 'videosyt' ),
			'daily'           => __( 'Cada 24 horas', 'videosyt' ),
			'manual'          => __( 'Manual', 'videosyt' ),
		);
		return $map[ $interval ] ?? $interval;
	}
}
