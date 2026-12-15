=== WP AI Chat ===
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

A customisable AI chat assistant for any WordPress site.

== Installation ==
1. Plugins → Add New → Upload Plugin → wp-ai-chat.zip → Install → Activate.
2. AI Chat → Settings. Go through the tabs:
   - General: name, welcome message, quick reply buttons.
   - AI engine: pick OpenAI, Gemini or Claude and paste an API key (or "No AI" for FAQ-only). Click "Test connection".
   - Knowledge & FAQs: describe the business, add FAQs, choose which content types the bot may search.
   - Appearance, Contact buttons, Lead capture, Where it shows, Privacy & limits.
3. Open the website and try the chat.

== How answers are chosen ==
1. A close FAQ match is answered instantly with your exact text (no AI cost).
2. Otherwise the AI answers using your business info, FAQs and matching site pages.
3. If the AI is off or fails, a looser FAQ match, then your fallback message with contact buttons.

== Options for developers ==
* define( 'SVCHAT_API_KEY', '…' ); in wp-config.php keeps the key out of the database.
* define( 'SVCHAT_TRUST_PROXY', true ); if the site is behind Cloudflare or a load balancer (for per-visitor limits).
* Filters: svchat_should_show, svchat_system_prompt, svchat_site_context, svchat_reply. Action: svchat_new_lead.
* JavaScript: window.SVChat.open() / window.SVChat.close().
* Shortcode: [svchat_inline height="520"] embeds the chat in a page.
* Themes can call svchat_is_active() to hide their own chat button.

== Privacy ==
Conversations are stored in your own database (tables wp_svchat_conversations / wp_svchat_messages) and deleted automatically after the number of days you choose. Visitor IPs are stored only as a one-way hash. Messages are sent to the AI provider you choose.
