<?php
/**
 * Plugin Name:       WP AI Chat
 * Description:       A fully customisable AI chat assistant for any WordPress site. Works with OpenAI, Google Gemini or Anthropic Claude (or FAQ-only with no AI), answers from your own business info, FAQs and site content, captures leads, adds WhatsApp / Messenger / Telegram / phone / email buttons, and keeps a conversation log.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Md Abdullah
 * License:           GPL-2.0-or-later
 * Text Domain:       wp-ai-chat
 *
 * @package WP_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SVCHAT_VERSION', '1.0.0' );
define( 'SVCHAT_FILE', __FILE__ );
define( 'SVCHAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'SVCHAT_URL', plugin_dir_url( __FILE__ ) );
define( 'SVCHAT_OPTION', 'svchat_settings' );

require_once SVCHAT_DIR . 'includes/settings.php';
require_once SVCHAT_DIR . 'includes/knowledge.php';
require_once SVCHAT_DIR . 'includes/providers.php';
require_once SVCHAT_DIR . 'includes/logs.php';
require_once SVCHAT_DIR . 'includes/rest.php';
require_once SVCHAT_DIR . 'includes/frontend.php';
if ( is_admin() ) {
	require_once SVCHAT_DIR . 'includes/admin.php';
}

register_activation_hook( __FILE__, 'svchat_activate' );

function svchat_activate() {
	svchat_install_tables();
	if ( false === get_option( SVCHAT_OPTION ) ) {
		$defaults = svchat_defaults();
		// Sensible starting text from the site itself.
		$defaults['bot_name']      = get_bloginfo( 'name' ) ? sprintf( '%s Assistant', get_bloginfo( 'name' ) ) : 'Assistant';
		$defaults['business_info'] = get_bloginfo( 'description' );
		add_option( SVCHAT_OPTION, $defaults, '', false );
	}
}

/** Other plugins/themes can check this to hide their own chat widget. */
function svchat_is_active() {
	$s = svchat_settings();
	return ! empty( $s['enabled'] );
}
