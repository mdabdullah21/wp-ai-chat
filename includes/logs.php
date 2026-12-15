<?php
/**
 * Conversation storage: tables, saving, clean-up.
 *
 * @package WP_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function svchat_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'svchat_' . $name;
}

function svchat_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta( 'CREATE TABLE ' . svchat_table( 'conversations' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		token char(32) NOT NULL,
		name varchar(190) DEFAULT '',
		email varchar(190) DEFAULT '',
		phone varchar(60) DEFAULT '',
		page_url varchar(500) DEFAULT '',
		user_id bigint(20) unsigned DEFAULT 0,
		ip_hash char(64) DEFAULT '',
		messages int(10) unsigned NOT NULL DEFAULT 0,
		is_lead tinyint(1) NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY token (token),
		KEY updated_at (updated_at)
	) $c;" );
	dbDelta( 'CREATE TABLE ' . svchat_table( 'messages' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		conversation_id bigint(20) unsigned NOT NULL,
		role varchar(12) NOT NULL,
		content text NOT NULL,
		source varchar(20) DEFAULT '',
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY conversation_id (conversation_id)
	) $c;" );
	update_option( 'svchat_db_version', SVCHAT_VERSION, false );
}

add_action( 'plugins_loaded', function() {
	if ( get_option( 'svchat_db_version' ) !== SVCHAT_VERSION ) {
		svchat_install_tables();
	}
} );

/** Find or create the conversation for a browser token. Returns row array. */
function svchat_conversation( $token, $page_url = '' ) {
	global $wpdb;
	$t   = svchat_table( 'conversations' );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE token = %s", $token ), ARRAY_A );
	if ( $row ) {
		return $row;
	}
	$now = current_time( 'mysql' );
	$wpdb->insert( $t, array(
		'token'      => $token,
		'page_url'   => esc_url_raw( $page_url ),
		'user_id'    => get_current_user_id(),
		'ip_hash'    => hash( 'sha256', svchat_ip() . wp_salt( 'nonce' ) ),
		'created_at' => $now,
		'updated_at' => $now,
	) );
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE token = %s", $token ), ARRAY_A );
}

function svchat_add_message( $conversation_id, $role, $content, $source = '' ) {
	global $wpdb;
	if ( empty( svchat_settings()['log_enabled'] ) ) {
		return;
	}
	$wpdb->insert( svchat_table( 'messages' ), array(
		'conversation_id' => $conversation_id,
		'role'            => $role,
		'content'         => $content,
		'source'          => $source,
		'created_at'      => current_time( 'mysql' ),
	) );
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . svchat_table( 'conversations' ) . ' SET messages = messages + 1, updated_at = %s WHERE id = %d', current_time( 'mysql' ), $conversation_id ) );
}

/** Last turns of a conversation, oldest first, for the AI's memory. */
function svchat_recent_turns( $conversation_id, $limit ) {
	global $wpdb;
	if ( $limit < 1 ) {
		return array();
	}
	$rows = $wpdb->get_results( $wpdb->prepare(
		'SELECT role, content FROM ' . svchat_table( 'messages' ) . " WHERE conversation_id = %d AND role IN ('user','assistant') ORDER BY id DESC LIMIT %d",
		$conversation_id,
		$limit * 2
	), ARRAY_A );
	$turns = array();
	foreach ( array_reverse( (array) $rows ) as $r ) {
		$turns[] = array( 'role' => $r['role'], 'text' => $r['content'] );
	}
	return $turns;
}

function svchat_ip() {
	$ip = $_SERVER['REMOTE_ADDR'] ?? '';
	if ( defined( 'SVCHAT_TRUST_PROXY' ) && SVCHAT_TRUST_PROXY && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
		$ip = trim( explode( ',', $_SERVER['HTTP_X_FORWARDED_FOR'] )[0] );
	}
	return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '0.0.0.0';
}

/* ---------- Daily clean-up of old conversations ---------- */

add_action( 'init', function() {
	if ( ! wp_next_scheduled( 'svchat_cleanup' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'svchat_cleanup' );
	}
} );

add_action( 'svchat_cleanup', function() {
	global $wpdb;
	$days = intval( svchat_settings()['log_days'] );
	if ( $days < 1 ) {
		return;
	}
	$cut = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $days * DAY_IN_SECONDS );
	$c   = svchat_table( 'conversations' );
	$m   = svchat_table( 'messages' );
	$wpdb->query( $wpdb->prepare( "DELETE m FROM $m m JOIN $c c ON c.id = m.conversation_id WHERE c.updated_at < %s", $cut ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM $c WHERE updated_at < %s", $cut ) );
} );

register_deactivation_hook( SVCHAT_FILE, function() {
	wp_clear_scheduled_hook( 'svchat_cleanup' );
} );
