<?php
/**
 * Public chat endpoints: /wp-json/svchat/v1/message and /lead.
 *
 * @package WP_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', function() {
	register_rest_route( 'svchat/v1', '/message', array(
		'methods'             => 'POST',
		'callback'            => 'svchat_rest_message',
		'permission_callback' => '__return_true',
	) );
	register_rest_route( 'svchat/v1', '/lead', array(
		'methods'             => 'POST',
		'callback'            => 'svchat_rest_lead',
		'permission_callback' => '__return_true',
	) );
} );

function svchat_valid_token( $token ) {
	return is_string( $token ) && preg_match( '/^[a-f0-9]{32}$/', $token );
}

function svchat_rate_ok() {
	$max = intval( svchat_settings()['rate_limit'] );
	$key = 'svchat_rl_' . md5( svchat_ip() );
	$n   = intval( get_transient( $key ) );
	if ( $n >= $max ) {
		return false;
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	return true;
}

function svchat_rest_message( WP_REST_Request $req ) {
	$s = svchat_settings();
	if ( empty( $s['enabled'] ) ) {
		return new WP_REST_Response( array( 'error' => 'disabled' ), 403 );
	}
	if ( '' !== (string) $req->get_param( 'hp' ) ) {
		return rest_ensure_response( array( 'reply' => $s['fallback'], 'source' => 'fallback' ) ); // Bot trap.
	}
	$token = (string) $req->get_param( 'token' );
	if ( ! svchat_valid_token( $token ) ) {
		return new WP_REST_Response( array( 'error' => 'bad_token' ), 400 );
	}
	if ( ! svchat_rate_ok() ) {
		return new WP_REST_Response( array( 'reply' => __( 'You have sent a lot of messages. Please wait a little, or contact us using the buttons below.', 'wp-ai-chat' ), 'source' => 'limit' ), 429 );
	}
	$message = trim( sanitize_textarea_field( (string) $req->get_param( 'message' ) ) );
	$max     = intval( $s['max_length'] );
	$message = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, $max ) : substr( $message, 0, $max );
	if ( '' === $message ) {
		return new WP_REST_Response( array( 'error' => 'empty' ), 400 );
	}

	$conv = svchat_conversation( $token, (string) $req->get_param( 'page' ) );
	if ( ! $conv ) {
		return new WP_REST_Response( array( 'error' => 'storage' ), 500 );
	}
	if ( 'required' === $s['lead_mode'] && ! intval( $conv['is_lead'] ) ) {
		return new WP_REST_Response( array( 'error' => 'need_lead' ), 403 );
	}

	$history = svchat_recent_turns( intval( $conv['id'] ), intval( $s['history_turns'] ) );
	svchat_add_message( intval( $conv['id'] ), 'user', $message );

	$reply  = '';
	$source = '';

	// 1. A clearly matching FAQ answers instantly (no AI cost).
	$faq = svchat_match_faq( $message, 0.8 );
	if ( $faq ) {
		$reply  = $faq['a'];
		$source = 'faq';
	}

	// 2. Otherwise ask the AI.
	if ( '' === $reply && 'none' !== $s['provider'] ) {
		$turns   = $history;
		$turns[] = array( 'role' => 'user', 'text' => $message );
		$ai      = svchat_ai_reply( svchat_system_prompt( $message ), $turns );
		if ( ! is_wp_error( $ai ) ) {
			$reply  = $ai;
			$source = 'ai';
		} else {
			update_option( 'svchat_last_error', array( 'time' => current_time( 'mysql' ), 'message' => $ai->get_error_message() ), false );
		}
	}

	// 3. A looser FAQ match, then the fallback message.
	if ( '' === $reply ) {
		$faq = svchat_match_faq( $message, 0.45 );
		if ( $faq ) {
			$reply  = $faq['a'];
			$source = 'faq';
		} else {
			$reply  = $s['fallback'];
			$source = 'fallback';
		}
	}

	$reply = apply_filters( 'svchat_reply', $reply, $message, $source );
	svchat_add_message( intval( $conv['id'] ), 'assistant', $reply, $source );

	return rest_ensure_response( array(
		'reply'       => $reply,
		'source'      => $source,
		'showContact' => 'fallback' === $source,
	) );
}

function svchat_rest_lead( WP_REST_Request $req ) {
	$s     = svchat_settings();
	$token = (string) $req->get_param( 'token' );
	if ( ! svchat_valid_token( $token ) || '' !== (string) $req->get_param( 'hp' ) ) {
		return new WP_REST_Response( array( 'error' => 'bad_request' ), 400 );
	}
	if ( ! svchat_rate_ok() ) {
		return new WP_REST_Response( array( 'error' => 'limit' ), 429 );
	}
	$name  = sanitize_text_field( (string) $req->get_param( 'name' ) );
	$email = sanitize_email( (string) $req->get_param( 'email' ) );
	$phone = preg_replace( '/[^0-9+ ()-]/', '', (string) $req->get_param( 'phone' ) );
	$need  = (array) $s['lead_fields'];
	if ( in_array( 'email', $need, true ) && ! is_email( $email ) ) {
		return new WP_REST_Response( array( 'error' => __( 'Please enter a valid email address.', 'wp-ai-chat' ) ), 400 );
	}
	if ( in_array( 'name', $need, true ) && '' === $name ) {
		return new WP_REST_Response( array( 'error' => __( 'Please enter your name.', 'wp-ai-chat' ) ), 400 );
	}
	if ( in_array( 'phone', $need, true ) && strlen( preg_replace( '/\D/', '', $phone ) ) < 6 ) {
		return new WP_REST_Response( array( 'error' => __( 'Please enter a valid phone number.', 'wp-ai-chat' ) ), 400 );
	}

	global $wpdb;
	$conv     = svchat_conversation( $token, (string) $req->get_param( 'page' ) );
	$was_lead = intval( $conv['is_lead'] );
	$wpdb->update( svchat_table( 'conversations' ), array(
		'name'    => $name,
		'email'   => $email,
		'phone'   => $phone,
		'is_lead' => 1,
	), array( 'id' => $conv['id'] ) );

	if ( ! $was_lead && is_email( $s['lead_notify'] ) ) {
		$lines = array_filter( array(
			$name ? 'Name: ' . $name : '',
			$email ? 'Email: ' . $email : '',
			$phone ? 'Phone: ' . $phone : '',
			'Page: ' . ( $conv['page_url'] ?: home_url() ),
			'Conversation: ' . admin_url( 'admin.php?page=svchat-conversations&view=' . intval( $conv['id'] ) ),
		) );
		wp_mail(
			$s['lead_notify'],
			sprintf( '[%s] New chat lead: %s', wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), $name ?: $email ),
			implode( "\n", $lines ),
			$email ? array( 'Reply-To: ' . ( $name ? $name . ' <' . $email . '>' : $email ) ) : array()
		);
	}
	do_action( 'svchat_new_lead', $name, $email, $phone, $conv );
	return rest_ensure_response( array( 'ok' => true ) );
}
