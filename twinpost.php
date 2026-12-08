<?php
/**
 * Plugin Name:       Twinpost – Duplicate Posts, Pages & CPTs
 * Description:       Duplicate posts, pages, and custom post types in one click, in bulk, or from the editor — with full control over status, author, date, title, metadata, and terms.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            jahidcse
 * Author URI:        https://profiles.wordpress.org/jahidcse/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       twinpost
 *
 * @package Twinpost
 */

defined( 'ABSPATH' ) || exit;

define( 'TWINPOST_VERSION', '1.0.0' );
define( 'TWINPOST_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-settings.php';
require_once __DIR__ . '/includes/class-duplicator.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-editor.php';

add_action(
	'init',
	static function () {
		if ( ! is_user_logged_in() ) {
			return;
		}

		$settings   = new \Twinpost\Settings();
		$duplicator = new \Twinpost\Duplicator( $settings );

		new \Twinpost\Editor( $duplicator );

		if ( is_admin() ) {
			new \Twinpost\Admin( $settings, $duplicator );
		}
	}
);
