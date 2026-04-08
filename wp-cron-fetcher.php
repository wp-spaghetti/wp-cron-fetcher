<?php

declare(strict_types=1);

/*
 * This file is part of the WP Cron Fetcher WordPress plugin.
 *
 * (ɔ) Frugan <dev@frugan.it>
 *
 * This source file is subject to the GNU GPLv3 or later license that is bundled
 * with this source code in the file LICENSE.
 */

use WpSpaghetti\WPCF\Deps\WpSpaghetti\WpLogger\Logger;
use WpSpaghetti\WPCF\Plugin;
use WpSpaghetti\WpEnv\Environment;

/*
 * Plugin Name: WP Cron Fetcher
 * Plugin URI: https://github.com/wp-spaghetti/wp-cron-fetcher
 * Description: Generic WordPress plugin to fetch, cache and display remote content via WP-Cron.
 * Version: 0.2.0
 * Text Domain: wp-cron-fetcher
 * Requires at least: 6.0
 * Tested up to: 6.9
 * Requires PHP: 8.1
 * Author: Frugan
 * Author URI: https://github.com/wp-spaghetti
 * License: GPLv3 or later
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 * Donate link: https://buymeacoff.ee/frugan
 */

if (!defined('WPINC')) {
    exit;
}

require __DIR__.'/vendor-deps/scoper-autoload.php';

require __DIR__.'/vendor/autoload.php';

define('WPSPAGHETTI_WPCF_FILE', __FILE__);
define('WPSPAGHETTI_WPCF_BASENAME', plugin_basename(__FILE__));
define('WPSPAGHETTI_WPCF_NAME', dirname(WPSPAGHETTI_WPCF_BASENAME));
define('WPSPAGHETTI_WPCF_UNDERNAME', str_replace('-', '_', WPSPAGHETTI_WPCF_NAME));
define('WPSPAGHETTI_WPCF_URL', plugin_dir_url(__FILE__));
define('WPSPAGHETTI_WPCF_PATH', plugin_dir_path(__FILE__));

$logger = new Logger([
    'component_name' => WPSPAGHETTI_WPCF_NAME,
    'min_level' => Environment::isDebug() ? 'debug' : 'info',
]);

$plugin = new Plugin($logger);

register_activation_hook(__FILE__, $plugin->onActivation(...));
register_deactivation_hook(__FILE__, $plugin->onDeactivation(...));

$plugin->run();
