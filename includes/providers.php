<?php
/**
 * AI providers: OpenAI, Google Gemini, Anthropic Claude.
 * Each takes the system prompt + a list of turns [ ['role'=>'user'|'assistant','text'=>…] ]
 * and returns reply text or a WP_Error.
 *
 * @package WP_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function svchat_providers() {
	return array(
		'none'      => array( 'label' => __( 'No AI — answer from FAQs only (free)', 'wp-ai-chat' ), 'model' => '', 'keys' => '' ),
		'openai'    => array( 'label' => 'OpenAI (ChatGPT)', 'model' => 'gpt-4o-mini', 'keys' => 'https://platform.openai.com/api-keys' ),
		'gemini'    => array( 'label' => 'Google Gemini', 'model' => 'gemini-2.5-flash', 'keys' => 'https://aistudio.google.com/app/apikey' ),
		'anthropic' => array( 'label' => 'Anthropic Claude', 'model' => 'claude-haiku-5-5', 'keys' => 'https://console.anthropic.com/settings/keys' ),
	);
}

function svchat_model() {
	$s = svchat_settings();
	if ( '' !== trim( (string) $s['model'] ) ) {
		return trim( $s['model'] );
	}
	$p = svchat_providers();
	return $p[ $s['provider'] ]['model'] ?? '';
}

function svchat_ai_reply( $system, $turns ) {
	$s   = svchat_settings();
	$key = svchat_api_key();
	if ( 'none' === $s['provider'] ) {
		return new WP_Error( 'no_ai', 'AI is off.' );
	}
	if ( '' === $key ) {
		return new WP_Error( 'no_key', 'No API key set.' );
	}
	switch ( $s['provider'] ) {
		case 'openai':
			return svchat_call_openai( $key, $system, $turns, $s );
		case 'gemini':
			return svchat_call_gemini( $key, $system, $turns, $s );
		case 'anthropic':
			return svchat_call_anthropic( $key, $system, $turns, $s );
	}
	return new WP_Error( 'bad_provider', 'Unknown provider.' );
}

function svchat_http_json( $url, $headers, $body ) {
	$res = wp_remote_post( $url, array(
		'headers' => array_merge( array( 'Content-Type' => 'application/json' ), $headers ),
		'body'    => wp_json_encode( $body ),
		'timeout' => 30,
	) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = wp_remote_retrieve_response_code( $res );
	$json = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code < 200 || $code >= 300 ) {
		$msg = $json['error']['message'] ?? ( is_string( $json['error'] ?? null ) ? $json['error'] : 'HTTP ' . $code );
		return new WP_Error( 'api_error', $msg, array( 'status' => $code ) );
	}
	return is_array( $json ) ? $json : new WP_Error( 'api_error', 'Empty response.' );
}

function svchat_call_openai( $key, $system, $turns, $s ) {
	$messages = array( array( 'role' => 'system', 'content' => $system ) );
	foreach ( $turns as $t ) {
		$messages[] = array( 'role' => 'assistant' === $t['role'] ? 'assistant' : 'user', 'content' => $t['text'] );
	}
	$json = svchat_http_json(
		apply_filters( 'svchat_openai_endpoint', 'https://api.openai.com/v1/chat/completions' ),
		array( 'Authorization' => 'Bearer ' . $key ),
		array(
			'model'       => svchat_model(),
			'messages'    => $messages,
			'temperature' => floatval( $s['temperature'] ),
			'max_tokens'  => intval( $s['max_tokens'] ),
		)
	);
	if ( is_wp_error( $json ) ) {
		return $json;
	}
	$text = $json['choices'][0]['message']['content'] ?? '';
	return '' !== trim( $text ) ? trim( $text ) : new WP_Error( 'api_empty', 'No answer returned.' );
}

function svchat_call_gemini( $key, $system, $turns, $s ) {
	$contents = array();
	foreach ( $turns as $t ) {
		$contents[] = array(
			'role'  => 'assistant' === $t['role'] ? 'model' : 'user',
			'parts' => array( array( 'text' => $t['text'] ) ),
		);
	}
	$json = svchat_http_json(
		'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( svchat_model() ) . ':generateContent',
		array( 'x-goog-api-key' => $key ),
		array(
			'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
			'contents'          => $contents,
			'generationConfig'  => array(
				'temperature'     => floatval( $s['temperature'] ),
				'maxOutputTokens' => intval( $s['max_tokens'] ),
			),
		)
	);
	if ( is_wp_error( $json ) ) {
		return $json;
	}
	$text = '';
	foreach ( (array) ( $json['candidates'][0]['content']['parts'] ?? array() ) as $part ) {
		$text .= $part['text'] ?? '';
	}
	return '' !== trim( $text ) ? trim( $text ) : new WP_Error( 'api_empty', 'No answer returned.' );
}

function svchat_call_anthropic( $key, $system, $turns, $s ) {
	$messages = array();
	foreach ( $turns as $t ) {
		$role = 'assistant' === $t['role'] ? 'assistant' : 'user';
		// The API needs alternating roles starting with "user": merge repeats.
		if ( $messages && end( $messages )['role'] === $role ) {
			$messages[ count( $messages ) - 1 ]['content'] .= "\n\n" . $t['text'];
		} else {
			$messages[] = array( 'role' => $role, 'content' => $t['text'] );
		}
	}
	while ( $messages && 'user' !== $messages[0]['role'] ) {
		array_shift( $messages );
	}
	$json = svchat_http_json(
		'https://api.anthropic.com/v1/messages',
		array( 'x-api-key' => $key, 'anthropic-version' => '2023-06-01' ),
		array(
			'model'       => svchat_model(),
			'system'      => $system,
			'messages'    => $messages,
			'max_tokens'  => intval( $s['max_tokens'] ),
			'temperature' => floatval( $s['temperature'] ),
		)
	);
	if ( is_wp_error( $json ) ) {
		return $json;
	}
	$text = '';
	foreach ( (array) ( $json['content'] ?? array() ) as $block ) {
		if ( 'text' === ( $block['type'] ?? '' ) ) {
			$text .= $block['text'];
		}
	}
	return '' !== trim( $text ) ? trim( $text ) : new WP_Error( 'api_empty', 'No answer returned.' );
}
