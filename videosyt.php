<?php
/**
 * Plugin Name:       VideosYT
 * Plugin URI:        https://github.com/AbelDM/VideosYT
 * Description:       Galerías avanzadas de YouTube 100% nativas para WordPress con grupos de fuentes, filtro de Shorts, reproductor ligero (Facade Player), Lightbox personalizable, VideoObject Schema y cifrado AES-256 de API Key.
 * Version:           1.0.1
 * Requires at least: 6.2
 * Requires PHP:      8.1
 * Author:            Abel Daza (+51 994447715)
 * Author URI:        https://github.com/AbelDM
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       videosyt
 * Domain Path:       /languages
 * Update URI:        https://github.com/AbelDM/wp-plugins-updates
 *
 * @package VideosYT
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

define( 'VIDEOSYT_VERSION', '1.0.1' );
define( 'VIDEOSYT_DB_VERSION', '1.0.0' );
define( 'VIDEOSYT_PLUGIN_FILE', __FILE__ );
define( 'VIDEOSYT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'VIDEOSYT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'VIDEOSYT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'VIDEOSYT_MIN_PHP_VERSION', '8.1' );
define( 'VIDEOSYT_MIN_WP_VERSION', '6.2' );
define( 'VIDEOSYT_UPDATE_MANIFEST_URL', 'https://raw.githubusercontent.com/AbelDM/wp-plugins-updates/main/videosyt/info.json' );

/**
 * Comprueba los requisitos mínimos de PHP y WordPress antes de cargar el plugin.
 *
 * @return bool
 */
function videosyt_check_requirements(): bool {
	global $wp_version;

	$php_ok = version_compare( PHP_VERSION, VIDEOSYT_MIN_PHP_VERSION, '>=' );
	$wp_ok  = version_compare( (string) $wp_version, VIDEOSYT_MIN_WP_VERSION, '>=' );

	if ( $php_ok && $wp_ok ) {
		return true;
	}

	add_action(
		'admin_notices',
		static function () use ( $php_ok, $wp_ok ): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			$errors = array();
			if ( ! $php_ok ) {
				$errors[] = sprintf(
					/* translators: 1: Required PHP version, 2: Current PHP version. */
					esc_html__( 'VideosYT requiere PHP %1$s o superior. Versión actual: %2$s.', 'videosyt' ),
					esc_html( VIDEOSYT_MIN_PHP_VERSION ),
					esc_html( PHP_VERSION )
				);
			}
			if ( ! $wp_ok ) {
				global $wp_version;
				$errors[] = sprintf(
					/* translators: 1: Required WordPress version, 2: Current WordPress version. */
					esc_html__( 'VideosYT requiere WordPress %1$s o superior. Versión actual: %2$s.', 'videosyt' ),
					esc_html( VIDEOSYT_MIN_WP_VERSION ),
					esc_html( (string) $wp_version )
				);
			}

			printf(
				'<div class="notice notice-error"><p><strong>%s</strong></p><ul><li>%s</li></ul></div>',
				esc_html__( 'VideosYT no pudo inicializarse:', 'videosyt' ),
				implode( '</li><li>', $errors ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}
	);

	return false;
}

if ( ! videosyt_check_requirements() ) {
	return;
}

/**
 * Autoloader PSR-4 (Composer con respaldo nativo SPL para instalaciones ZIP sin vendor/).
 */
$videosyt_composer_autoload = VIDEOSYT_PLUGIN_DIR . 'vendor/autoload.php';
if ( is_readable( $videosyt_composer_autoload ) ) {
	require_once $videosyt_composer_autoload;
} else {
	spl_autoload_register(
		static function ( string $class ): void {
			$prefix = 'VideosYT\\';
			if ( ! str_starts_with( $class, $prefix ) ) {
				return;
			}

			$relative_class = substr( $class, strlen( $prefix ) );
			$file           = VIDEOSYT_PLUGIN_DIR . 'includes/' . str_replace( '\\', '/', $relative_class ) . '.php';

			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	);
}

register_activation_hook( __FILE__, array( \VideosYT\Core\Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \VideosYT\Core\Deactivator::class, 'deactivate' ) );

/**
 * Devuelve la instancia singleton principal de VideosYT.
 *
 * @return \VideosYT\Core\Plugin
 */
function videosyt(): \VideosYT\Core\Plugin {
	return \VideosYT\Core\Plugin::instance();
}

add_action(
	'plugins_loaded',
	static function (): void {
		load_plugin_textdomain(
			'videosyt',
			false,
			dirname( VIDEOSYT_PLUGIN_BASENAME ) . '/languages'
		);

		videosyt()->boot();
	}
);
