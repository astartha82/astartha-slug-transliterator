<?php
/**
 * Plugin Name:  Astartha Universal Slug Transliterator
 * Description:  Converts non-Latin post and taxonomy slugs into clean ASCII. Supports all Unicode languages — Cyrillic, Arabic, Chinese, Japanese, Korean, Greek, Hebrew, and more — with no limits on post count.
 * Version:      2.0.0
 * Author:       Lilith Zakharyan
 * License:      GPL-2.0-or-later
 * License URI:  https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:  astartha-slug-transliterator
 * Requires at least: 5.6
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'AUST_VERSION', '2.0.0' );
define( 'AUST_DIR',     plugin_dir_path( __FILE__ ) );
define( 'AUST_URL',     plugin_dir_url( __FILE__ ) );

require_once AUST_DIR . 'includes/class-transliterator.php';

// Hook into slug sanitization so all new posts/terms get transliterated automatically.
add_filter( 'sanitize_title', [ 'AUST_Transliterator', 'transliterate' ], 0, 1 );

if ( is_admin() ) {
	require_once AUST_DIR . 'includes/class-admin.php';
	new AUST_Admin();
}
