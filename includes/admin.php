<?php
/**
 * Admin: AI Chat menu — settings tabs, conversations, test connection.
 *
 * @package WP_AI_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', function() {
	add_menu_page( __( 'AI Chat', 'wp-ai-chat' ), __( 'AI Chat', 'wp-ai-chat' ), 'manage_options', 'svchat', 'svchat_render_settings', 'dashicons-format-chat', 58 );
	add_submenu_page( 'svchat', __( 'Settings', 'wp-ai-chat' ), __( 'Settings', 'wp-ai-chat' ), 'manage_options', 'svchat', 'svchat_render_settings' );
	add_submenu_page( 'svchat', __( 'Conversations', 'wp-ai-chat' ), __( 'Conversations', 'wp-ai-chat' ), 'manage_options', 'svchat-conversations', 'svchat_render_conversations' );
} );

add_filter( 'plugin_action_links_' . plugin_basename( SVCHAT_FILE ), function( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=svchat' ) ) . '">' . esc_html__( 'Settings', 'wp-ai-chat' ) . '</a>' );
	return $links;
} );

add_action( 'admin_enqueue_scripts', function( $hook ) {
	if ( false === strpos( $hook, 'svchat' ) ) {
		return;
	}
	wp_enqueue_media();
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'svchat-admin', SVCHAT_URL . 'assets/admin.js', array( 'jquery', 'wp-color-picker' ), SVCHAT_VERSION, true );
	wp_enqueue_style( 'svchat-admin', SVCHAT_URL . 'assets/admin.css', array(), SVCHAT_VERSION );
} );

/* ---------- Save ---------- */

add_action( 'admin_post_svchat_save', function() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'wp-ai-chat' ) );
	}
	check_admin_referer( 'svchat_save' );
	$old = wp_parse_args( (array) get_option( SVCHAT_OPTION, array() ), svchat_defaults() );
	$new = svchat_sanitize_settings( wp_unslash( $_POST ), $old );
	update_option( SVCHAT_OPTION, $new, false );
	$tab = sanitize_key( $_POST['_tab'] ?? 'general' );
	wp_safe_redirect( admin_url( 'admin.php?page=svchat&tab=' . $tab . '&saved=1' ) );
	exit;
} );

add_action( 'admin_post_svchat_test_ai', function() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'wp-ai-chat' ) );
	}
	check_admin_referer( 'svchat_test_ai' );
	$q   = __( 'In one short sentence, what can you help visitors with?', 'wp-ai-chat' );
	$res = svchat_ai_reply( svchat_system_prompt( $q ), array( array( 'role' => 'user', 'text' => $q ) ) );
	set_transient( 'svchat_test_' . get_current_user_id(), is_wp_error( $res )
		? array( 'ok' => false, 'msg' => $res->get_error_message() )
		: array( 'ok' => true, 'msg' => $res ), 300 );
	if ( ! is_wp_error( $res ) ) {
		delete_option( 'svchat_last_error' );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=svchat&tab=ai' ) );
	exit;
} );

/* ---------- Field helpers ---------- */

function svchat_field_text( $key, $label, $help = '', $type = 'text', $attrs = '' ) {
	$s = svchat_settings();
	printf(
		'<tr><th scope="row"><label for="svc-%1$s">%2$s</label></th><td><input type="%4$s" id="svc-%1$s" name="%1$s" value="%3$s" class="regular-text" %5$s>%6$s</td></tr>',
		esc_attr( $key ), esc_html( $label ), esc_attr( $s[ $key ] ), esc_attr( $type ), $attrs, // phpcs:ignore
		$help ? '<p class="description">' . wp_kses_post( $help ) . '</p>' : ''
	);
}

function svchat_field_area( $key, $label, $help = '', $rows = 4 ) {
	$s = svchat_settings();
	printf(
		'<tr><th scope="row"><label for="svc-%1$s">%2$s</label></th><td><textarea id="svc-%1$s" name="%1$s" rows="%4$d" class="large-text">%3$s</textarea>%5$s</td></tr>',
		esc_attr( $key ), esc_html( $label ), esc_textarea( $s[ $key ] ), intval( $rows ),
		$help ? '<p class="description">' . wp_kses_post( $help ) . '</p>' : ''
	);
}

function svchat_field_select( $key, $label, $options, $help = '' ) {
	$s    = svchat_settings();
	$opts = '';
	foreach ( $options as $v => $l ) {
		$opts .= sprintf( '<option value="%s"%s>%s</option>', esc_attr( $v ), selected( $s[ $key ], $v, false ), esc_html( $l ) );
	}
	printf(
		'<tr><th scope="row"><label for="svc-%1$s">%2$s</label></th><td><select id="svc-%1$s" name="%1$s">%3$s</select>%4$s</td></tr>',
		esc_attr( $key ), esc_html( $label ), $opts, // phpcs:ignore
		$help ? '<p class="description">' . wp_kses_post( $help ) . '</p>' : ''
	);
}

function svchat_field_check( $key, $label, $text, &$checks ) {
	$s        = svchat_settings();
	$checks[] = $key;
	printf(
		'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="%2$s" value="1" %3$s> %4$s</label></td></tr>',
		esc_html( $label ), esc_attr( $key ), checked( ! empty( $s[ $key ] ), true, false ), esc_html( $text )
	);
}

function svchat_field_color( $key, $label ) {
	$s = svchat_settings();
	printf(
		'<tr><th scope="row"><label for="svc-%1$s">%2$s</label></th><td><input type="text" id="svc-%1$s" name="%1$s" value="%3$s" class="svc-color"></td></tr>',
		esc_attr( $key ), esc_html( $label ), esc_attr( $s[ $key ] )
	);
}

function svchat_field_media( $key, $label, $help = '' ) {
	$s = svchat_settings();
	printf(
		'<tr><th scope="row"><label for="svc-%1$s">%2$s</label></th><td><input type="url" id="svc-%1$s" name="%1$s" value="%3$s" class="regular-text"> <button type="button" class="button svc-media" data-target="svc-%1$s">%4$s</button>%5$s</td></tr>',
		esc_attr( $key ), esc_html( $label ), esc_attr( $s[ $key ] ), esc_html__( 'Choose image', 'wp-ai-chat' ),
		$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
	);
}

/* ---------- Settings page ---------- */

function svchat_render_settings() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$tabs = array(
		'general'    => __( 'General', 'wp-ai-chat' ),
		'ai'         => __( 'AI engine', 'wp-ai-chat' ),
		'knowledge'  => __( 'Knowledge & FAQs', 'wp-ai-chat' ),
		'appearance' => __( 'Appearance', 'wp-ai-chat' ),
		'contact'    => __( 'Contact buttons', 'wp-ai-chat' ),
		'leads'      => __( 'Lead capture', 'wp-ai-chat' ),
		'display'    => __( 'Where it shows', 'wp-ai-chat' ),
		'privacy'    => __( 'Privacy & limits', 'wp-ai-chat' ),
	);
	$tab    = isset( $_GET['tab'], $tabs[ $_GET['tab'] ] ) ? sanitize_key( $_GET['tab'] ) : 'general';
	$s      = svchat_settings();
	$checks = array();
	$err    = get_option( 'svchat_last_error' );
	?>
	<div class="wrap svc-admin">
		<h1 class="svc-admin-title"><span class="dashicons dashicons-format-chat"></span> <?php esc_html_e( 'AI Chat', 'wp-ai-chat' ); ?>
			<span class="svc-status <?php echo $s['enabled'] ? 'is-on' : 'is-off'; ?>"><?php echo $s['enabled'] ? esc_html__( 'Live on site', 'wp-ai-chat' ) : esc_html__( 'Off', 'wp-ai-chat' ); ?></span>
			<span class="svc-status is-info"><?php echo esc_html( svchat_providers()[ $s['provider'] ]['label'] ?? '' ); ?></span>
			<a class="page-title-action" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank"><?php esc_html_e( 'View on site', 'wp-ai-chat' ); ?></a>
		</h1>
		<?php if ( isset( $_GET['saved'] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Saved.', 'wp-ai-chat' ); ?></p></div>
		<?php endif; ?>
		<?php if ( $err && 'none' !== $s['provider'] ) : ?>
			<div class="notice notice-error"><p><strong><?php esc_html_e( 'Last AI error:', 'wp-ai-chat' ); ?></strong> <?php echo esc_html( $err['message'] . ' (' . $err['time'] . ')' ); ?> — <?php esc_html_e( 'visitors got your FAQ or fallback answer instead.', 'wp-ai-chat' ); ?></p></div>
		<?php endif; ?>

		<nav class="nav-tab-wrapper">
			<?php foreach ( $tabs as $k => $l ) : ?>
				<a class="nav-tab <?php echo $k === $tab ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=svchat&tab=' . $k ) ); ?>"><?php echo esc_html( $l ); ?></a>
			<?php endforeach; ?>
		</nav>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="svc-card" autocomplete="off">
			<?php wp_nonce_field( 'svchat_save' ); ?>
			<input type="hidden" name="action" value="svchat_save">
			<input type="hidden" name="_tab" value="<?php echo esc_attr( $tab ); ?>">
			<table class="form-table" role="presentation">
			<?php
			switch ( $tab ) {
				case 'general':
					svchat_field_check( 'enabled', __( 'Chat on the website', 'wp-ai-chat' ), __( 'Show the chat widget to visitors', 'wp-ai-chat' ), $checks );
					svchat_field_text( 'bot_name', __( 'Assistant name', 'wp-ai-chat' ) );
					svchat_field_text( 'bot_subtitle', __( 'Subtitle', 'wp-ai-chat' ), __( 'Shown under the name, e.g. "Usually replies instantly".', 'wp-ai-chat' ) );
					svchat_field_media( 'avatar', __( 'Avatar image', 'wp-ai-chat' ), __( 'Optional. Square image or logo.', 'wp-ai-chat' ) );
					svchat_field_area( 'welcome', __( 'Welcome message', 'wp-ai-chat' ), '', 3 );
					svchat_field_area( 'quick_replies', __( 'Quick reply buttons', 'wp-ai-chat' ), __( 'One per line. Shown under the welcome message until the visitor asks something.', 'wp-ai-chat' ), 4 );
					svchat_field_text( 'placeholder', __( 'Message box text', 'wp-ai-chat' ) );
					svchat_field_area( 'fallback', __( 'Answer when it doesn\'t know', 'wp-ai-chat' ), __( 'Used when no FAQ matches and the AI is off or unavailable. Contact buttons are shown with it.', 'wp-ai-chat' ), 3 );
					svchat_field_text( 'language', __( 'Reply language', 'wp-ai-chat' ), __( '"auto" = reply in the visitor\'s language. Or write a language, e.g. English, Bangla, Italian.', 'wp-ai-chat' ) );
					break;

				case 'ai':
					$prov = array();
					foreach ( svchat_providers() as $k => $p ) {
						$prov[ $k ] = $p['label'];
					}
					svchat_field_select( 'provider', __( 'AI provider', 'wp-ai-chat' ), $prov, __( 'With "No AI" the chat answers from your FAQs only — free, no API key needed.', 'wp-ai-chat' ) );
					$p        = svchat_providers()[ $s['provider'] ] ?? array();
					$locked   = defined( 'SVCHAT_API_KEY' ) && SVCHAT_API_KEY;
					$has_key  = '' !== $s['api_key'];
					?>
					<tr><th scope="row"><label for="svc-api_key"><?php esc_html_e( 'API key', 'wp-ai-chat' ); ?></label></th><td>
						<?php if ( $locked ) : ?>
							<em><?php esc_html_e( 'Set in wp-config.php (SVCHAT_API_KEY).', 'wp-ai-chat' ); ?></em>
						<?php else : ?>
							<input type="password" id="svc-api_key" name="api_key" class="regular-text" autocomplete="new-password" placeholder="<?php echo $has_key ? esc_attr__( '•••••••• saved — leave blank to keep', 'wp-ai-chat' ) : ''; ?>">
							<?php if ( $has_key ) : ?><br><label><input type="checkbox" name="api_key_clear" value="1"> <?php esc_html_e( 'Remove the saved key', 'wp-ai-chat' ); ?></label><?php endif; ?>
							<p class="description"><?php esc_html_e( 'Stored encrypted. Never sent to visitors\' browsers.', 'wp-ai-chat' ); ?>
							<?php foreach ( svchat_providers() as $k => $pp ) : if ( $pp['keys'] ) : ?>
								<br><?php echo esc_html( $pp['label'] ); ?>: <a href="<?php echo esc_url( $pp['keys'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'get a key', 'wp-ai-chat' ); ?></a>
							<?php endif; endforeach; ?></p>
						<?php endif; ?>
					</td></tr>
					<?php
					svchat_field_text( 'model', __( 'Model', 'wp-ai-chat' ), sprintf( __( 'Leave blank for the default (%s). You can enter any model name your provider offers.', 'wp-ai-chat' ), $p['model'] ?? '—' ) );
					svchat_field_text( 'temperature', __( 'Creativity', 'wp-ai-chat' ), __( '0 = strict and factual, 1 = more creative. 0.3–0.5 suits most businesses.', 'wp-ai-chat' ), 'number', 'min="0" max="1" step="0.1" class="small-text"' );
					svchat_field_text( 'max_tokens', __( 'Max answer length', 'wp-ai-chat' ), __( 'In tokens (about ¾ of a word each). 300–600 is typical.', 'wp-ai-chat' ), 'number', 'min="50" max="4000"' );
					svchat_field_text( 'history_turns', __( 'Conversation memory', 'wp-ai-chat' ), __( 'How many earlier exchanges the AI remembers in a chat.', 'wp-ai-chat' ), 'number', 'min="0" max="20"' );
					svchat_field_area( 'personality', __( 'Instructions & personality', 'wp-ai-chat' ), __( 'How the assistant should behave: tone, what to focus on, what never to do.', 'wp-ai-chat' ), 6 );
					break;

				case 'knowledge':
					svchat_field_area( 'business_info', __( 'About your business', 'wp-ai-chat' ), __( 'Everything the assistant should know: what you do, services and prices, opening hours, location, delivery, policies. Plain text is fine.', 'wp-ai-chat' ), 10 );
					?>
					<tr><th scope="row"><?php esc_html_e( 'FAQs', 'wp-ai-chat' ); ?></th><td>
						<p class="description" style="margin-top:0;"><?php esc_html_e( 'A close match is answered instantly with your exact text (no AI cost). The AI also uses them as reference.', 'wp-ai-chat' ); ?></p>
						<div id="svc-faqs">
							<?php foreach ( array_merge( (array) $s['faqs'], array( array( 'q' => '', 'a' => '' ) ) ) as $f ) : ?>
								<div class="svc-faq">
									<input type="text" name="faq_q[]" value="<?php echo esc_attr( $f['q'] ); ?>" placeholder="<?php esc_attr_e( 'Question', 'wp-ai-chat' ); ?>" class="large-text">
									<textarea name="faq_a[]" rows="2" class="large-text" placeholder="<?php esc_attr_e( 'Answer', 'wp-ai-chat' ); ?>"><?php echo esc_textarea( $f['a'] ); ?></textarea>
									<button type="button" class="button-link svc-faq-del"><?php esc_html_e( 'Remove', 'wp-ai-chat' ); ?></button>
								</div>
							<?php endforeach; ?>
						</div>
						<button type="button" class="button" id="svc-faq-add">+ <?php esc_html_e( 'Add FAQ', 'wp-ai-chat' ); ?></button>
					</td></tr>
					<?php
					svchat_field_check( 'site_search', __( 'Use website content', 'wp-ai-chat' ), __( 'Search the site for pages that match each question and give them to the AI', 'wp-ai-chat' ), $checks );
					?>
					<tr><th scope="row"><?php esc_html_e( 'Content to search', 'wp-ai-chat' ); ?></th><td>
						<input type="hidden" name="_has_search_types" value="1">
						<?php foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) :
							if ( 'attachment' === $pt->name ) {
								continue;
							} ?>
							<label style="display:inline-block;margin:0 14px 6px 0;"><input type="checkbox" name="search_types[]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, (array) $s['search_types'], true ) ); ?>> <?php echo esc_html( $pt->labels->name ); ?></label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Works with any content type: pages, posts, products, courses, services…', 'wp-ai-chat' ); ?></p>
					</td></tr>
					<?php
					svchat_field_text( 'search_limit', __( 'Pages per answer', 'wp-ai-chat' ), __( 'How many matching pages are given to the AI (1–8).', 'wp-ai-chat' ), 'number', 'min="0" max="8"' );
					break;

				case 'appearance':
					svchat_field_color( 'color_primary', __( 'Main colour', 'wp-ai-chat' ) );
					svchat_field_color( 'color_on_primary', __( 'Text on main colour', 'wp-ai-chat' ) );
					svchat_field_color( 'color_accent', __( 'Accent colour', 'wp-ai-chat' ) );
					svchat_field_select( 'theme_mode', __( 'Chat window style', 'wp-ai-chat' ), array( 'light' => __( 'Light', 'wp-ai-chat' ), 'dark' => __( 'Dark', 'wp-ai-chat' ) ) );
					svchat_field_select( 'position', __( 'Position', 'wp-ai-chat' ), array( 'right' => __( 'Bottom right', 'wp-ai-chat' ), 'left' => __( 'Bottom left', 'wp-ai-chat' ) ) );
					svchat_field_text( 'offset_x', __( 'Distance from side (px)', 'wp-ai-chat' ), '', 'number', 'min="0" max="200" class="small-text"' );
					svchat_field_text( 'offset_y', __( 'Distance from bottom (px)', 'wp-ai-chat' ), '', 'number', 'min="0" max="300" class="small-text"' );
					svchat_field_select( 'launcher_icon', __( 'Button icon', 'wp-ai-chat' ), array( 'chat' => __( 'Chat bubble', 'wp-ai-chat' ), 'sparkles' => __( 'AI sparkles', 'wp-ai-chat' ), 'help' => __( 'Question mark', 'wp-ai-chat' ), 'headset' => __( 'Headset', 'wp-ai-chat' ), 'image' => __( 'My own image', 'wp-ai-chat' ) ) );
					svchat_field_media( 'launcher_image', __( 'Button image', 'wp-ai-chat' ), __( 'Used when "My own image" is chosen.', 'wp-ai-chat' ) );
					svchat_field_text( 'launcher_label', __( 'Button text', 'wp-ai-chat' ), __( 'Optional, e.g. "Chat with us". Leave empty for a round icon button.', 'wp-ai-chat' ) );
					svchat_field_text( 'launcher_size', __( 'Button size (px)', 'wp-ai-chat' ), '', 'number', 'min="40" max="90" class="small-text"' );
					svchat_field_text( 'panel_width', __( 'Chat window width (px)', 'wp-ai-chat' ), '', 'number', 'min="300" max="520" class="small-text"' );
					svchat_field_text( 'radius', __( 'Corner roundness (px)', 'wp-ai-chat' ), '', 'number', 'min="0" max="32" class="small-text"' );
					svchat_field_text( 'font', __( 'Font', 'wp-ai-chat' ), __( '"inherit" uses your theme\'s font. Or type a font name already loaded on the site.', 'wp-ai-chat' ) );
					svchat_field_check( 'show_branding', __( 'Branding', 'wp-ai-chat' ), __( 'Show "Powered by WP AI Chat"', 'wp-ai-chat' ), $checks );
					break;

				case 'contact':
					svchat_field_text( 'whatsapp', __( 'WhatsApp number', 'wp-ai-chat' ), __( 'With country code, e.g. 8801712345678 or 35699764900.', 'wp-ai-chat' ) );
					svchat_field_text( 'whatsapp_text', __( 'WhatsApp first message', 'wp-ai-chat' ) );
					svchat_field_text( 'messenger', __( 'Messenger link', 'wp-ai-chat' ), __( 'e.g. https://m.me/yourpage', 'wp-ai-chat' ), 'url' );
					svchat_field_text( 'telegram', __( 'Telegram link', 'wp-ai-chat' ), __( 'e.g. https://t.me/yourname', 'wp-ai-chat' ), 'url' );
					svchat_field_text( 'phone', __( 'Phone number', 'wp-ai-chat' ), '', 'tel' );
					svchat_field_text( 'email', __( 'Email address', 'wp-ai-chat' ), '', 'email' );
					svchat_field_select( 'contact_layout', __( 'Floating buttons', 'wp-ai-chat' ), array( 'stack' => __( 'Stack above the chat button', 'wp-ai-chat' ), 'none' => __( 'Don\'t show as floating buttons', 'wp-ai-chat' ) ) );
					svchat_field_check( 'contact_in_chat', __( 'Inside the chat', 'wp-ai-chat' ), __( 'Show the contact options as small buttons inside the chat window', 'wp-ai-chat' ), $checks );
					break;

				case 'leads':
					svchat_field_select( 'lead_mode', __( 'Ask for contact details', 'wp-ai-chat' ), array( 'off' => __( 'Off', 'wp-ai-chat' ), 'optional' => __( 'Ask, but visitors can skip', 'wp-ai-chat' ), 'required' => __( 'Required before chatting', 'wp-ai-chat' ) ) );
					svchat_field_text( 'lead_title', __( 'Form heading', 'wp-ai-chat' ) );
					?>
					<tr><th scope="row"><?php esc_html_e( 'Fields', 'wp-ai-chat' ); ?></th><td>
						<input type="hidden" name="_has_lead_fields" value="1">
						<?php foreach ( array( 'name' => __( 'Name', 'wp-ai-chat' ), 'email' => __( 'Email', 'wp-ai-chat' ), 'phone' => __( 'Phone', 'wp-ai-chat' ) ) as $k => $l ) : ?>
							<label style="margin-right:14px;"><input type="checkbox" name="lead_fields[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $s['lead_fields'], true ) ); ?>> <?php echo esc_html( $l ); ?></label>
						<?php endforeach; ?>
					</td></tr>
					<?php
					svchat_field_text( 'lead_notify', __( 'Send new leads to', 'wp-ai-chat' ), __( 'An email arrives with the visitor\'s details and a link to the conversation.', 'wp-ai-chat' ), 'email' );
					break;

				case 'display':
					svchat_field_select( 'show_on', __( 'Show on', 'wp-ai-chat' ), array( 'all' => __( 'Every page', 'wp-ai-chat' ), 'only' => __( 'Only the pages below', 'wp-ai-chat' ), 'except' => __( 'Every page except the pages below', 'wp-ai-chat' ) ) );
					svchat_field_text( 'page_ids', __( 'Page IDs', 'wp-ai-chat' ), __( 'Comma-separated IDs (the number in the edit link, post=123).', 'wp-ai-chat' ) );
					svchat_field_area( 'exclude_urls', __( 'Hide on these URLs', 'wp-ai-chat' ), __( 'One per line. * is a wildcard, e.g. /checkout/ or /account/*', 'wp-ai-chat' ), 3 );
					svchat_field_select( 'devices', __( 'Devices', 'wp-ai-chat' ), array( 'all' => __( 'Desktop and mobile', 'wp-ai-chat' ), 'desktop' => __( 'Desktop only', 'wp-ai-chat' ), 'mobile' => __( 'Mobile only', 'wp-ai-chat' ) ) );
					?>
					<tr><th scope="row"><?php esc_html_e( 'Hide for logged-in roles', 'wp-ai-chat' ); ?></th><td>
						<input type="hidden" name="_has_hide_roles" value="1">
						<?php foreach ( wp_roles()->get_names() as $k => $l ) : ?>
							<label style="display:inline-block;margin:0 14px 6px 0;"><input type="checkbox" name="hide_roles[]" value="<?php echo esc_attr( $k ); ?>" <?php checked( in_array( $k, (array) $s['hide_roles'], true ) ); ?>> <?php echo esc_html( translate_user_role( $l ) ); ?></label>
						<?php endforeach; ?>
					</td></tr>
					<?php
					svchat_field_check( 'auto_open', __( 'Open automatically', 'wp-ai-chat' ), __( 'Open the chat once per visit after a delay', 'wp-ai-chat' ), $checks );
					svchat_field_text( 'auto_open_delay', __( 'Delay (seconds)', 'wp-ai-chat' ), '', 'number', 'min="1" max="120" class="small-text"' );
					?>
					<tr><th scope="row"><?php esc_html_e( 'Embed in a page', 'wp-ai-chat' ); ?></th><td><code>[svchat_inline height="520"]</code><p class="description"><?php esc_html_e( 'Put this shortcode on any page (e.g. Contact or Help) to show the chat inside the page.', 'wp-ai-chat' ); ?></p></td></tr>
					<?php
					break;

				case 'privacy':
					svchat_field_check( 'log_enabled', __( 'Save conversations', 'wp-ai-chat' ), __( 'Keep chat history in Conversations', 'wp-ai-chat' ), $checks );
					svchat_field_text( 'log_days', __( 'Delete conversations after (days)', 'wp-ai-chat' ), __( '0 = keep forever.', 'wp-ai-chat' ), 'number', 'min="0" max="3650" class="small-text"' );
					svchat_field_area( 'privacy_text', __( 'Privacy note', 'wp-ai-chat' ), __( 'Shown under the contact-details form.', 'wp-ai-chat' ), 2 );
					svchat_field_text( 'rate_limit', __( 'Messages per visitor per hour', 'wp-ai-chat' ), __( 'Protects your AI bill from abuse.', 'wp-ai-chat' ), 'number', 'min="5" max="500" class="small-text"' );
					svchat_field_text( 'max_length', __( 'Longest message (characters)', 'wp-ai-chat' ), '', 'number', 'min="50" max="2000" class="small-text"' );
					break;
			}
			?>
			</table>
			<input type="hidden" name="_section_checks" value="<?php echo esc_attr( implode( ',', $checks ) ); ?>">
			<?php submit_button( __( 'Save changes', 'wp-ai-chat' ) ); ?>
		</form>

		<?php if ( 'ai' === $tab ) :
			$t = get_transient( 'svchat_test_' . get_current_user_id() );
			delete_transient( 'svchat_test_' . get_current_user_id() ); ?>
			<div class="svc-card">
				<h2 style="margin-top:0;"><?php esc_html_e( 'Test the AI', 'wp-ai-chat' ); ?></h2>
				<?php if ( $t ) : ?>
					<div class="notice inline <?php echo $t['ok'] ? 'notice-success' : 'notice-error'; ?>"><p><?php echo $t['ok'] ? '<strong>' . esc_html__( 'Working. The AI said:', 'wp-ai-chat' ) . '</strong> ' : '<strong>' . esc_html__( 'Not working:', 'wp-ai-chat' ) . '</strong> '; ?><?php echo esc_html( $t['msg'] ); ?></p></div>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'svchat_test_ai' ); ?>
					<input type="hidden" name="action" value="svchat_test_ai">
					<p class="description"><?php esc_html_e( 'Save first, then send one question to the provider with your settings and knowledge.', 'wp-ai-chat' ); ?></p>
					<?php submit_button( __( 'Test connection', 'wp-ai-chat' ), 'secondary', 'submit', false ); ?>
				</form>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

/* ---------- Conversations ---------- */

add_action( 'admin_post_svchat_delete', function() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'wp-ai-chat' ) );
	}
	check_admin_referer( 'svchat_delete' );
	global $wpdb;
	$ids = array_filter( array_map( 'intval', (array) ( $_POST['ids'] ?? array() ) ) );
	if ( ! empty( $_POST['all'] ) ) {
		$wpdb->query( 'DELETE FROM ' . svchat_table( 'messages' ) );
		$wpdb->query( 'DELETE FROM ' . svchat_table( 'conversations' ) );
	} elseif ( $ids ) {
		$in = implode( ',', $ids );
		$wpdb->query( 'DELETE FROM ' . svchat_table( 'messages' ) . " WHERE conversation_id IN ($in)" ); // Integers only.
		$wpdb->query( 'DELETE FROM ' . svchat_table( 'conversations' ) . " WHERE id IN ($in)" );
	}
	wp_safe_redirect( admin_url( 'admin.php?page=svchat-conversations&deleted=1' ) );
	exit;
} );

add_action( 'admin_post_svchat_export', function() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'wp-ai-chat' ) );
	}
	check_admin_referer( 'svchat_export' );
	global $wpdb;
	$leads_only = ! empty( $_GET['leads'] );
	$rows       = $wpdb->get_results( 'SELECT * FROM ' . svchat_table( 'conversations' ) . ( $leads_only ? ' WHERE is_lead = 1' : '' ) . ' ORDER BY updated_at DESC', ARRAY_A );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=chat-' . ( $leads_only ? 'leads' : 'conversations' ) . '-' . gmdate( 'Y-m-d' ) . '.csv' );
	$out  = fopen( 'php://output', 'w' );
	$cell = function( $v ) {
		$v = (string) $v;
		return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v; // Stop spreadsheet formulas.
	};
	fwrite( $out, "\xEF\xBB\xBF" );
	fputcsv( $out, array( 'ID', 'Started', 'Last message', 'Name', 'Email', 'Phone', 'Messages', 'Page', 'Transcript' ) );
	foreach ( $rows as $r ) {
		$msgs = $wpdb->get_results( $wpdb->prepare( 'SELECT role, content FROM ' . svchat_table( 'messages' ) . ' WHERE conversation_id = %d ORDER BY id', $r['id'] ), ARRAY_A );
		$tx   = implode( "\n", array_map( function( $m ) {
			return ( 'user' === $m['role'] ? 'Visitor: ' : 'Bot: ' ) . $m['content'];
		}, $msgs ) );
		fputcsv( $out, array_map( $cell, array( $r['id'], $r['created_at'], $r['updated_at'], $r['name'], $r['email'], $r['phone'], $r['messages'], $r['page_url'], $tx ) ) );
	}
	fclose( $out );
	exit;
} );

function svchat_render_conversations() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	global $wpdb;
	$c = svchat_table( 'conversations' );
	$m = svchat_table( 'messages' );

	if ( ! empty( $_GET['view'] ) ) {
		$conv = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $c WHERE id = %d", intval( $_GET['view'] ) ), ARRAY_A );
		$msgs = $conv ? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $m WHERE conversation_id = %d ORDER BY id", $conv['id'] ), ARRAY_A ) : array();
		?>
		<div class="wrap svc-admin">
			<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=svchat-conversations' ) ); ?>">← <?php esc_html_e( 'All conversations', 'wp-ai-chat' ); ?></a></p>
			<?php if ( ! $conv ) : ?>
				<p><?php esc_html_e( 'Conversation not found.', 'wp-ai-chat' ); ?></p></div><?php return; ?>
			<?php endif; ?>
			<h1><?php echo esc_html( $conv['name'] ?: ( $conv['email'] ?: sprintf( __( 'Visitor #%d', 'wp-ai-chat' ), $conv['id'] ) ) ); ?></h1>
			<div class="svc-card svc-meta">
				<?php if ( $conv['email'] ) : ?><span><strong><?php esc_html_e( 'Email', 'wp-ai-chat' ); ?>:</strong> <a href="mailto:<?php echo esc_attr( $conv['email'] ); ?>"><?php echo esc_html( $conv['email'] ); ?></a></span><?php endif; ?>
				<?php if ( $conv['phone'] ) : ?><span><strong><?php esc_html_e( 'Phone', 'wp-ai-chat' ); ?>:</strong> <?php echo esc_html( $conv['phone'] ); ?></span><?php endif; ?>
				<span><strong><?php esc_html_e( 'Started', 'wp-ai-chat' ); ?>:</strong> <?php echo esc_html( $conv['created_at'] ); ?></span>
				<?php if ( $conv['page_url'] ) : ?><span><strong><?php esc_html_e( 'Page', 'wp-ai-chat' ); ?>:</strong> <a href="<?php echo esc_url( $conv['page_url'] ); ?>" target="_blank"><?php echo esc_html( wp_parse_url( $conv['page_url'], PHP_URL_PATH ) ?: '/' ); ?></a></span><?php endif; ?>
			</div>
			<div class="svc-card svc-transcript">
				<?php foreach ( $msgs as $msg ) : ?>
					<div class="svc-t-row is-<?php echo esc_attr( $msg['role'] ); ?>">
						<div class="svc-t-bubble"><?php echo nl2br( esc_html( $msg['content'] ) ); ?></div>
						<small><?php echo esc_html( mysql2date( 'j M, H:i', $msg['created_at'] ) ); ?><?php echo $msg['source'] ? ' · ' . esc_html( strtoupper( $msg['source'] ) ) : ''; ?></small>
					</div>
				<?php endforeach; ?>
				<?php if ( ! $msgs ) : ?><p><?php esc_html_e( 'No messages saved.', 'wp-ai-chat' ); ?></p><?php endif; ?>
			</div>
		</div>
		<?php
		return;
	}

	$filter = isset( $_GET['filter'] ) && 'leads' === $_GET['filter'] ? 'leads' : 'all';
	$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	$paged  = max( 1, intval( $_GET['paged'] ?? 1 ) );
	$per    = 25;
	$where  = 'WHERE messages > 0';
	$args   = array();
	if ( 'leads' === $filter ) {
		$where .= ' AND is_lead = 1';
	}
	if ( $search ) {
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$where .= " AND (name LIKE %s OR email LIKE %s OR phone LIKE %s OR id IN (SELECT conversation_id FROM $m WHERE content LIKE %s))";
		$args   = array( $like, $like, $like, $like );
	}
	$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM $c $where", $args ) : "SELECT COUNT(*) FROM $c $where" );
	$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $c $where ORDER BY updated_at DESC LIMIT %d OFFSET %d", array_merge( $args, array( $per, ( $paged - 1 ) * $per ) ) ), ARRAY_A );
	$leads = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $c WHERE is_lead = 1" );
	$week  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $c WHERE messages > 0 AND created_at >= %s", gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - WEEK_IN_SECONDS ) ) );
	$ai    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $m WHERE source = 'ai'" );
	$faq   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $m WHERE source = 'faq'" );
	$fb    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $m WHERE source = 'fallback'" );
	$base  = admin_url( 'admin.php?page=svchat-conversations' );
	?>
	<div class="wrap svc-admin">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Conversations', 'wp-ai-chat' ); ?></h1>
		<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=svchat_export' ), 'svchat_export' ) ); ?>"><?php esc_html_e( 'Export all (CSV)', 'wp-ai-chat' ); ?></a>
		<a class="page-title-action" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=svchat_export&leads=1' ), 'svchat_export' ) ); ?>"><?php esc_html_e( 'Export leads (CSV)', 'wp-ai-chat' ); ?></a>
		<?php if ( isset( $_GET['deleted'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Deleted.', 'wp-ai-chat' ); ?></p></div><?php endif; ?>

		<div class="svc-stats">
			<div class="svc-stat"><small><?php esc_html_e( 'Chats this week', 'wp-ai-chat' ); ?></small><b><?php echo intval( $week ); ?></b></div>
			<div class="svc-stat"><small><?php esc_html_e( 'Leads', 'wp-ai-chat' ); ?></small><b><?php echo intval( $leads ); ?></b></div>
			<div class="svc-stat"><small><?php esc_html_e( 'Answered by AI', 'wp-ai-chat' ); ?></small><b><?php echo intval( $ai ); ?></b></div>
			<div class="svc-stat"><small><?php esc_html_e( 'Answered from FAQs', 'wp-ai-chat' ); ?></small><b><?php echo intval( $faq ); ?></b></div>
			<div class="svc-stat"><small><?php esc_html_e( 'Couldn\'t answer', 'wp-ai-chat' ); ?></small><b><?php echo intval( $fb ); ?></b><em><?php esc_html_e( 'Read these to find FAQs to add', 'wp-ai-chat' ); ?></em></div>
		</div>

		<ul class="subsubsub">
			<li><a href="<?php echo esc_url( $base ); ?>" class="<?php echo 'all' === $filter ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'wp-ai-chat' ); ?></a> |</li>
			<li><a href="<?php echo esc_url( $base . '&filter=leads' ); ?>" class="<?php echo 'leads' === $filter ? 'current' : ''; ?>"><?php esc_html_e( 'Leads', 'wp-ai-chat' ); ?> <span class="count">(<?php echo intval( $leads ); ?>)</span></a></li>
		</ul>
		<form method="get" class="search-box" style="margin:8px 0;">
			<input type="hidden" name="page" value="svchat-conversations">
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name, email or words', 'wp-ai-chat' ); ?>">
			<button class="button"><?php esc_html_e( 'Search', 'wp-ai-chat' ); ?></button>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'svchat_delete' ); ?>
			<input type="hidden" name="action" value="svchat_delete">
			<table class="widefat striped">
				<thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll('.svc-cb').forEach(function(c){c.checked=this.checked}.bind(this))"></td><th><?php esc_html_e( 'Visitor', 'wp-ai-chat' ); ?></th><th><?php esc_html_e( 'First message', 'wp-ai-chat' ); ?></th><th><?php esc_html_e( 'Messages', 'wp-ai-chat' ); ?></th><th><?php esc_html_e( 'Page', 'wp-ai-chat' ); ?></th><th><?php esc_html_e( 'Last activity', 'wp-ai-chat' ); ?></th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No conversations yet.', 'wp-ai-chat' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) :
					$first = $wpdb->get_var( $wpdb->prepare( "SELECT content FROM $m WHERE conversation_id = %d AND role = 'user' ORDER BY id LIMIT 1", $r['id'] ) );
					$link  = admin_url( 'admin.php?page=svchat-conversations&view=' . intval( $r['id'] ) ); ?>
					<tr>
						<th class="check-column"><input type="checkbox" class="svc-cb" name="ids[]" value="<?php echo intval( $r['id'] ); ?>"></th>
						<td><a href="<?php echo esc_url( $link ); ?>"><strong><?php echo esc_html( $r['name'] ?: sprintf( __( 'Visitor #%d', 'wp-ai-chat' ), $r['id'] ) ); ?></strong></a><?php echo $r['is_lead'] ? ' <span class="svc-badge">' . esc_html__( 'Lead', 'wp-ai-chat' ) . '</span>' : ''; ?><br><small><?php echo esc_html( trim( $r['email'] . ' ' . $r['phone'] ) ); ?></small></td>
						<td><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( wp_trim_words( (string) $first, 14 ) ); ?></a></td>
						<td><?php echo intval( $r['messages'] ); ?></td>
						<td><small><?php echo esc_html( wp_parse_url( $r['page_url'], PHP_URL_PATH ) ?: '/' ); ?></small></td>
						<td><?php echo esc_html( human_time_diff( strtotime( $r['updated_at'] ), current_time( 'timestamp' ) ) ); ?> <?php esc_html_e( 'ago', 'wp-ai-chat' ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p>
				<button class="button" onclick="return confirm('<?php echo esc_js( __( 'Delete the selected conversations?', 'wp-ai-chat' ) ); ?>')"><?php esc_html_e( 'Delete selected', 'wp-ai-chat' ); ?></button>
				<?php if ( $total ) : ?>
					<button class="button-link-delete" name="all" value="1" style="margin-left:12px;" onclick="return confirm('<?php echo esc_js( __( 'Delete ALL conversations? This cannot be undone.', 'wp-ai-chat' ) ); ?>')"><?php esc_html_e( 'Delete all', 'wp-ai-chat' ); ?></button>
				<?php endif; ?>
			</p>
		</form>
		<?php
		$pages = (int) ceil( $total / $per );
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => $pages ) ) ) . '</div></div>';
		}
		?>
	</div>
	<?php
}
