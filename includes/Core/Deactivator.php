<?php
/**
 * Desactivador del plugin VideosYT: limpia eventos programados de WP-Cron.
 *
 * @package VideosYT\Core
 */

declare(strict_types=1);

namespace VideosYT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Deactivator
 */
final class Deactivator {

	/**
	 * Ejecuta tareas limpias al desactivar el plugin.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		Cron::unschedule();
	}
}
