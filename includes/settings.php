<?php
/**
 * Settings: defaults, reading, sanitising, secret encryption.
 *
 * @package WP_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function svchat_defaults() {
	return array(
		// General.
		'enabled'          => 1,
		'bot_name'         => 'Assistant',
		'bot_subtitle'     => 'Usually replies instantly',
		'avatar'           => '',
		'welcome'          => "Hi! 👋 How can I help you today?",
		'quick_replies'    => "What do you offer?\nHow much does it cost?\nHow can I contact you?",
		'placeholder'      => 'Type your message…',
		'fallback'         => "Sorry, I couldn't find an answer to that. You can reach our team using the buttons below.",
		'language'         => 'auto',

		// AI.
		'provider'         => 'none',
		'api_key'          => '',
		'model'            => '',
		'temperature'      => 0.4,
		'max_tokens'       => 500,
		'history_turns'    => 6,
		'personality'      => "You are a friendly, professional assistant for this website. Answer briefly and clearly. Only use the business information, FAQs and site content you are given. If you don't know, say so and suggest contacting the team. Never invent prices, dates or policies.",

		// Knowledge.
		'business_info'    => '',
		'faqs'             => array(),
		'site_search'      => 1,
		'search_types'     => array( 'page', 'post' ),
		'search_limit'     => 3,

		// Appearance.
		'color_primary'    => '#1f3a8a',
		'color_on_primary' => '#ffffff',
		'color_accent'     => '#c9a24a',
		'position'         => 'right',
		'offset_x'         => 20,
		'offset_y'         => 20,
		'launcher_icon'    => 'chat',
		'launcher_image'   => '',
		'launcher_label'   => '',
		'launcher_size'    => 56,
		'panel_width'      => 380,
		'radius'           => 18,
		'font'             => 'inherit',
		'theme_mode'       => 'light',
		'show_branding'    => 0,

		// Contact buttons.
		'whatsapp'         => '',
		'whatsapp_text'    => 'Hi! I have a question.',
		'messenger'        => '',
		'telegram'         => '',
		'phone'            => '',
		'email'            => '',
		'contact_layout'   => 'stack',
		'contact_in_chat'  => 1,

		// Leads.
		'lead_mode'        => 'off',
		'lead_title'       => 'Before we start, how can we reach you?',
		'lead_fields'      => array( 'name', 'email' ),
		'lead_notify'      => get_option( 'admin_email' ),
		'privacy_text'     => 'By chatting you agree that we store this conversation to help you.',

		// Display rules.
		'show_on'          => 'all',
		'page_ids'         => '',
		'exclude_urls'     => '',
		'devices'          => 'all',
		'hide_roles'       => array(),
		'auto_open'        => 0,
		'auto_open_delay'  => 8,

		// Logs & limits.
		'log_enabled'      => 1,
		'log_days'         => 90,
		'rate_limit'       => 30,
		'max_length'       => 500,
	);
}

function svchat_settings() {
	static $cache = null;
	if ( null === $cache ) {
		$cache = wp_parse_args( (array) get_option( SVCHAT_OPTION, array() ), svchat_defaults() );
	}
	return $cache;
}

/* ---------- Secret encryption (API key) ---------- */

function svchat_crypto_key() {
	$salt = ( defined( 'AUTH_KEY' ) ? AUTH_KEY : '' ) . ( defined( 'SECURE_AUTH_SALT' ) ? SECURE_AUTH_SALT : '' );
	return hash( 'sha256', 'svchat|' . ( $salt ?: wp_salt( 'auth' ) ), true );
}

function svchat_encrypt( $plain ) {
	if ( '' === (string) $plain ) {
		return '';
	}
	if ( ! function_exists( 'openssl_encrypt' ) ) {
		return 'b64:' . base64_encode( $plain );
	}
	$iv  = random_bytes( 16 );
	$enc = openssl_encrypt( $plain, 'aes-256-cbc', svchat_crypto_key(), OPENSSL_RAW_DATA, $iv );
	$mac = hash_hmac( 'sha256', $iv . $enc, svchat_crypto_key(), true );
	return 'v1:' . base64_encode( $iv . $mac . $enc );
}

function svchat_decrypt( $stored ) {
	$stored = (string) $stored;
	if ( '' === $stored ) {
		return '';
	}
	if ( 0 === strpos( $stored, 'b64:' ) ) {
		return (string) base64_decode( substr( $stored, 4 ) );
	}
	if ( 0 !== strpos( $stored, 'v1:' ) || ! function_exists( 'openssl_decrypt' ) ) {
		return '';
	}
	$raw = base64_decode( substr( $stored, 3 ) );
	if ( strlen( $raw ) < 49 ) {
		return '';
	}
	$iv  = substr( $raw, 0, 16 );
	$mac = substr( $raw, 16, 32 );
	$enc = substr( $raw, 48 );
	if ( ! hash_equals( $mac, hash_hmac( 'sha256', $iv . $enc, svchat_crypto_key(), true ) ) ) {
		return '';
	}
	$plain = openssl_decrypt( $enc, 'aes-256-cbc', svchat_crypto_key(), OPENSSL_RAW_DATA, $iv );
	return false === $plain ? '' : $plain;
}

/** API key: wp-config constant wins (SVCHAT_API_KEY), otherwise the encrypted saved one. */
function svchat_api_key() {
	if ( defined( 'SVCHAT_API_KEY' ) && SVCHAT_API_KEY ) {
		return (string) SVCHAT_API_KEY;
	}
	return svchat_decrypt( svchat_settings()['api_key'] );
}

/* ---------- Sanitising a submitted settings form ---------- */

function svchat_sanitize_settings( $in, $old ) {
	$d   = svchat_defaults();
	$out = $old;

	$text = array( 'bot_name', 'bot_subtitle', 'placeholder', 'language', 'model', 'launcher_label', 'lead_title', 'whatsapp_text', 'font' );
	foreach ( $text as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$out[ $k ] = sanitize_text_field( $in[ $k ] );
		}
	}
	$areas = array( 'welcome', 'quick_replies', 'fallback', 'personality', 'business_info', 'privacy_text', 'exclude_urls' );
	foreach ( $areas as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$out[ $k ] = sanitize_textarea_field( $in[ $k ] );
		}
	}
	$urls = array( 'avatar', 'launcher_image', 'messenger', 'telegram' );
	foreach ( $urls as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$out[ $k ] = esc_url_raw( trim( $in[ $k ] ) );
		}
	}
	$colors = array( 'color_primary', 'color_on_primary', 'color_accent' );
	foreach ( $colors as $k ) {
		if ( isset( $in[ $k ] ) ) {
			$out[ $k ] = sanitize_hex_color( $in[ $k ] ) ?: $d[ $k ];
		}
	}
	$ints = array(
		'offset_x' => array( 0, 200 ), 'offset_y' => array( 0, 300 ), 'launcher_size' => array( 40, 90 ),
		'panel_width' => array( 300, 520 ), 'radius' => array( 0, 32 ), 'max_tokens' => array( 50, 4000 ),
		'history_turns' => array( 0, 20 ), 'search_limit' => array( 0, 8 ), 'auto_open_delay' => array( 1, 120 ),
		'log_days' => array( 0, 3650 ), 'rate_limit' => array( 5, 500 ), 'max_length' => array( 50, 2000 ),
	);
	foreach ( $ints as $k => $r ) {
		if ( isset( $in[ $k ] ) ) {
			$out[ $k ] = max( $r[0], min( $r[1], intval( $in[ $k ] ) ) );
		}
	}
	if ( isset( $in['temperature'] ) ) {
		$out['temperature'] = max( 0, min( 1, round( floatval( $in['temperature'] ), 2 ) ) );
	}
	$choices = array(
		'provider'       => array( 'none', 'openai', 'gemini', 'anthropic' ),
		'position'       => array( 'right', 'left' ),
		'launcher_icon'  => array( 'chat', 'sparkles', 'help', 'headset', 'image' ),
		'theme_mode'     => array( 'light', 'dark' ),
		'contact_layout' => array( 'stack', 'menu', 'none' ),
		'lead_mode'      => array( 'off', 'optional', 'required' ),
		'show_on'        => array( 'all', 'only', 'except' ),
		'devices'        => array( 'all', 'desktop', 'mobile' ),
	);
	foreach ( $choices as $k => $allowed ) {
		if ( isset( $in[ $k ] ) && in_array( $in[ $k ], $allowed, true ) ) {
			$out[ $k ] = $in[ $k ];
		}
	}
	$checks = array( 'enabled', 'site_search', 'show_branding', 'contact_in_chat', 'auto_open', 'log_enabled' );
	if ( ! empty( $in['_section_checks'] ) ) {
		foreach ( explode( ',', $in['_section_checks'] ) as $k ) {
			if ( in_array( $k, $checks, true ) ) {
				$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
			}
		}
	}
	if ( isset( $in['whatsapp'] ) ) {
		$out['whatsapp'] = preg_replace( '/[^0-9]/', '', $in['whatsapp'] );
	}
	if ( isset( $in['phone'] ) ) {
		$out['phone'] = preg_replace( '/[^0-9+]/', '', $in['phone'] );
	}
	if ( isset( $in['email'] ) ) {
		$out['email'] = sanitize_email( $in['email'] );
	}
	if ( isset( $in['lead_notify'] ) ) {
		$out['lead_notify'] = sanitize_email( $in['lead_notify'] );
	}
	if ( isset( $in['page_ids'] ) ) {
		$out['page_ids'] = implode( ',', array_filter( array_map( 'intval', preg_split( '/[\s,]+/', $in['page_ids'] ) ) ) );
	}
	if ( isset( $in['_has_search_types'] ) ) {
		$out['search_types'] = array_values( array_filter( array_map( 'sanitize_key', (array) ( $in['search_types'] ?? array() ) ), 'post_type_exists' ) );
	}
	if ( isset( $in['_has_lead_fields'] ) ) {
		$out['lead_fields'] = array_values( array_intersect( array( 'name', 'email', 'phone' ), (array) ( $in['lead_fields'] ?? array() ) ) );
	}
	if ( isset( $in['_has_hide_roles'] ) ) {
		$out['hide_roles'] = array_values( array_map( 'sanitize_key', (array) ( $in['hide_roles'] ?? array() ) ) );
	}
	if ( isset( $in['faq_q'] ) ) {
		$faqs = array();
		foreach ( (array) $in['faq_q'] as $i => $q ) {
			$q = sanitize_text_field( $q );
			$a = sanitize_textarea_field( $in['faq_a'][ $i ] ?? '' );
			if ( '' !== $q && '' !== $a ) {
				$faqs[] = array( 'q' => $q, 'a' => $a );
			}
		}
		$out['faqs'] = array_slice( $faqs, 0, 100 );
	}
	// API key: blank keeps the saved one; the clear box removes it.
	if ( ! empty( $in['api_key_clear'] ) ) {
		$out['api_key'] = '';
	} elseif ( isset( $in['api_key'] ) && '' !== trim( $in['api_key'] ) ) {
		$out['api_key'] = svchat_encrypt( trim( $in['api_key'] ) );
	}
	return $out;
}
