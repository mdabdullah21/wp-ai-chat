<?php
/**
 * Deleting the plugin removes its settings and all saved conversations.
 *
 * @package WP_AI_Chat
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}svchat_messages" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}svchat_conversations" );
delete_option( 'svchat_settings' );
delete_option( 'svchat_db_version' );
delete_option( 'svchat_last_error' );
wp_clear_scheduled_hook( 'svchat_cleanup' );
