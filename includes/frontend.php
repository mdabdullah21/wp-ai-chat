<?php
/**
 * Front end: decide where the widget shows, load it, and the [svchat_inline] shortcode.
 *
 * @package WP_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function svchat_should_show() {
	$s = svchat_settings();
	if ( empty( $s['enabled'] ) || is_admin() || wp_doing_ajax() || is_feed() || is_embed() ) {
		return false;
	}
	if ( isset( $_GET['elementor-preview'] ) || is_customize_preview() ) {
		return false;
	}
	if ( is_user_logged_in() && $s['hide_roles'] ) {
		$roles = (array) wp_get_current_user()->roles;
		if ( array_intersect( $roles, (array) $s['hide_roles'] ) ) {
			return false;
		}
	}
	$ids = array_filter( array_map( 'intval', explode( ',', (string) $s['page_ids'] ) ) );
	$cur = (int) get_queried_object_id();
	if ( 'only' === $s['show_on'] && ! in_array( $cur, $ids, true ) ) {
		return false;
	}
	if ( 'except' === $s['show_on'] && in_array( $cur, $ids, true ) ) {
		return false;
	}
	$path = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ) ?: '/';
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $s['exclude_urls'] ) as $rule ) {
		$rule = trim( $rule );
		if ( '' === $rule ) {
			continue;
		}
		$rule = wp_parse_url( $rule, PHP_URL_PATH ) ?: $rule;
		$re   = '#^' . str_replace( '\*', '.*', preg_quote( rtrim( $rule, '/' ), '#' ) ) . '/?$#i';
		if ( preg_match( $re, rtrim( $path, '/' ) . '/' ) || preg_match( $re, rtrim( $path, '/' ) ) ) {
			return false;
		}
	}
	return (bool) apply_filters( 'svchat_should_show', true );
}

function svchat_front_config( $inline = false ) {
	$s       = svchat_settings();
	$contact = array();
	if ( $s['whatsapp'] ) {
		$contact[] = array( 'type' => 'whatsapp', 'label' => 'WhatsApp', 'url' => 'https://wa.me/' . $s['whatsapp'] . ( $s['whatsapp_text'] ? '?text=' . rawurlencode( $s['whatsapp_text'] ) : '' ) );
	}
	if ( $s['messenger'] ) {
		$contact[] = array( 'type' => 'messenger', 'label' => 'Messenger', 'url' => $s['messenger'] );
	}
	if ( $s['telegram'] ) {
		$contact[] = array( 'type' => 'telegram', 'label' => 'Telegram', 'url' => $s['telegram'] );
	}
	if ( $s['phone'] ) {
		$contact[] = array( 'type' => 'phone', 'label' => __( 'Call us', 'wp-ai-chat' ), 'url' => 'tel:' . $s['phone'] );
	}
	if ( $s['email'] ) {
		$contact[] = array( 'type' => 'email', 'label' => __( 'Email', 'wp-ai-chat' ), 'url' => 'mailto:' . $s['email'] );
	}
	return array(
		'rest'          => esc_url_raw( rest_url( 'svchat/v1/' ) ),
		'inline'        => $inline,
		'botName'       => $s['bot_name'],
		'subtitle'      => $s['bot_subtitle'],
		'avatar'        => $s['avatar'],
		'welcome'       => $s['welcome'],
		'quick'         => array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $s['quick_replies'] ) ) ) ),
		'placeholder'   => $s['placeholder'],
		'position'      => $s['position'],
		'icon'          => $s['launcher_icon'],
		'iconImage'     => $s['launcher_image'],
		'label'         => $s['launcher_label'],
		'contact'       => $contact,
		'contactLayout' => $s['contact_layout'],
		'contactInChat' => (bool) $s['contact_in_chat'],
		'lead'          => array(
			'mode'    => $s['lead_mode'],
			'title'   => $s['lead_title'],
			'fields'  => array_values( (array) $s['lead_fields'] ),
			'privacy' => $s['privacy_text'],
		),
		'autoOpen'      => $s['auto_open'] ? intval( $s['auto_open_delay'] ) : 0,
		'maxLength'     => intval( $s['max_length'] ),
		'branding'      => (bool) $s['show_branding'],
		'devices'       => $s['devices'],
		'i18n'          => array(
			'open'       => __( 'Open chat', 'wp-ai-chat' ),
			'close'      => __( 'Close chat', 'wp-ai-chat' ),
			'send'       => __( 'Send', 'wp-ai-chat' ),
			'typing'     => __( 'Typing…', 'wp-ai-chat' ),
			'error'      => __( 'Something went wrong. Please try again, or contact us below.', 'wp-ai-chat' ),
			'restart'    => __( 'New chat', 'wp-ai-chat' ),
			'contactUs'  => __( 'Contact us', 'wp-ai-chat' ),
			'name'       => __( 'Your name', 'wp-ai-chat' ),
			'email'      => __( 'Email address', 'wp-ai-chat' ),
			'phone'      => __( 'Phone number', 'wp-ai-chat' ),
			'start'      => __( 'Start chat', 'wp-ai-chat' ),
			'skip'       => __( 'Skip', 'wp-ai-chat' ),
			'powered'    => __( 'Powered by WP AI Chat', 'wp-ai-chat' ),
		),
	);
}

function svchat_css_vars() {
	$s = svchat_settings();
	return sprintf(
		':root{--svc-primary:%1$s;--svc-on-primary:%2$s;--svc-accent:%3$s;--svc-x:%4$dpx;--svc-y:%5$dpx;--svc-size:%6$dpx;--svc-width:%7$dpx;--svc-radius:%8$dpx;--svc-font:%9$s;}',
		$s['color_primary'],
		$s['color_on_primary'],
		$s['color_accent'],
		$s['offset_x'],
		$s['offset_y'],
		$s['launcher_size'],
		$s['panel_width'],
		$s['radius'],
		'inherit' === $s['font'] || '' === $s['font'] ? 'inherit' : '"' . str_replace( array( '"', ';', '}' ), '', $s['font'] ) . '", system-ui, sans-serif'
	);
}

function svchat_enqueue( $inline = false ) {
	$s = svchat_settings();
	wp_enqueue_style( 'svchat', SVCHAT_URL . 'assets/chat.css', array(), SVCHAT_VERSION );
	wp_add_inline_style( 'svchat', svchat_css_vars() );
	wp_enqueue_script( 'svchat', SVCHAT_URL . 'assets/chat.js', array(), SVCHAT_VERSION, true );
	wp_add_inline_script( 'svchat', 'window.SVCHAT=' . wp_json_encode( svchat_front_config( $inline ) ) . ';', 'before' );
}

add_action( 'wp_enqueue_scripts', function() {
	if ( svchat_should_show() ) {
		svchat_enqueue();
		add_action( 'wp_footer', function() {
			$s = svchat_settings();
			printf(
				'<div id="svchat-root" class="svchat-root svchat-%1$s svchat-theme-%2$s svchat-dev-%3$s" data-svchat></div>',
				esc_attr( $s['position'] ),
				esc_attr( $s['theme_mode'] ),
				esc_attr( $s['devices'] )
			);
		}, 50 );
	}
} );

// [svchat_inline height="520"] — the chat embedded in a page (e.g. a Contact or Help page).
add_shortcode( 'svchat_inline', function( $atts ) {
	$a = shortcode_atts( array( 'height' => 520 ), $atts );
	$s = svchat_settings();
	if ( empty( $s['enabled'] ) ) {
		return '';
	}
	svchat_enqueue( true );
	return sprintf(
		'<div class="svchat-inline-host svchat-theme-%1$s" style="height:%2$dpx" data-svchat-inline></div>',
		esc_attr( $s['theme_mode'] ),
		max( 320, intval( $a['height'] ) )
	);
} );
