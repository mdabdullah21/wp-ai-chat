/* WP AI Chat — front-end widget. No dependencies. */
(function () {
  'use strict';
  var C = window.SVCHAT;
  if (!C) return;

  var ICONS = {
    chat: '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/>',
    sparkles: '<path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
    help: '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.6 2.6 0 0 1 5 .9c0 1.7-2.5 2.3-2.5 4"/><path d="M12 17.5h.01"/>',
    headset: '<path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/><path d="M19 20a3 3 0 0 1-3 2h-3"/>',
    close: '<path d="M6 6l12 12M18 6 6 18"/>',
    send: '<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/>',
    restart: '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
    whatsapp: '<path fill="currentColor" stroke="none" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.2 2.2 2.2 0 0 0 .1-1.2c0-.2-.2-.2-.4-.3Z"/>',
    messenger: '<path fill="currentColor" stroke="none" d="M12 2C6.4 2 2 6.1 2 11.6c0 2.9 1.2 5.4 3.1 7.1V22l2.9-1.6c.9.3 2 .4 3 .4 5.6 0 10-4.1 10-9.6S17.6 2 12 2Zm1 12.9-2.5-2.7-5 2.7 5.5-5.8 2.6 2.7 4.9-2.7-5.5 5.8Z"/>',
    telegram: '<path fill="currentColor" stroke="none" d="M21.9 4.3 18.7 19.4c-.2 1-.9 1.3-1.8.8l-4.9-3.6-2.4 2.3c-.3.3-.5.5-1 .5l.4-5 9.1-8.2c.4-.4-.1-.6-.6-.2l-11.3 7.1-4.8-1.5c-1-.3-1.1-1 .2-1.5l18.9-7.3c.9-.3 1.6.2 1.4 1.5Z"/>',
    phone: '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2Z"/>',
    email: '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/>'
  };
  function icon(name, size) {
    return '<svg viewBox="0 0 24 24" width="' + (size || 22) + '" height="' + (size || 22) + '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || ICONS.chat) + '</svg>';
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }
  /* Safe mini-markdown: escape first, then **bold**, links, "- " lists, line breaks. */
  function md(text) {
    var lines = esc(text).split(/\r?\n/), html = '', inList = false;
    lines.forEach(function (l) {
      var m = l.match(/^\s*(?:[-*•]|\d+[.)])\s+(.*)$/);
      if (m) {
        if (!inList) { html += '<ul>'; inList = true; }
        html += '<li>' + inline(m[1]) + '</li>';
      } else {
        if (inList) { html += '</ul>'; inList = false; }
        html += l.trim() ? '<p>' + inline(l) + '</p>' : '';
      }
    });
    if (inList) html += '</ul>';
    return html;
  }
  function inline(s) {
    s = s.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    s = s.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>');
    s = s.replace(/(^|[\s(])(https?:\/\/[^\s<)]+)/g, function (all, pre, url) {
      var clean = url.replace(/[.,;:!?]+$/, ''), tail = url.slice(clean.length);
      return pre + '<a href="' + clean + '" target="_blank" rel="noopener">' + clean + '</a>' + tail;
    });
    return s;
  }

  /* Storage that never throws. */
  var mem = {};
  function store(kind) {
    try { var s = window[kind]; s.setItem('svc_t', '1'); s.removeItem('svc_t'); return s; } catch (e) { return null; }
  }
  var LS = store('localStorage'), SS = store('sessionStorage');
  function get(k, persistent) { var s = persistent ? LS : SS; try { return s ? s.getItem(k) : (mem[k] || null); } catch (e) { return mem[k] || null; } }
  function set(k, v, persistent) { var s = persistent ? LS : SS; try { if (s) s.setItem(k, v); else mem[k] = v; } catch (e) { mem[k] = v; } }
  function del(k, persistent) { var s = persistent ? LS : SS; try { if (s) s.removeItem(k); } catch (e) {} delete mem[k]; }

  function newToken() {
    var a = new Uint8Array(16);
    (window.crypto || window.msCrypto).getRandomValues(a);
    return Array.prototype.map.call(a, function (b) { return ('0' + b.toString(16)).slice(-2); }).join('');
  }
  var token = get('svchat_token', true);
  if (!/^[a-f0-9]{32}$/.test(token || '')) { token = newToken(); set('svchat_token', token, true); }

  function loadHistory() { try { return JSON.parse(get('svchat_history') || '[]'); } catch (e) { return []; } }
  function saveHistory(h) { set('svchat_history', JSON.stringify(h.slice(-40))); }
  var history = loadHistory();
  var leadDone = get('svchat_lead', true) === '1';

  function post(path, data) {
    data.token = token;
    data.page = location.href;
    data.hp = '';
    return fetch(C.rest + path, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify(data)
    }).then(function (r) { return r.json().then(function (j) { j._status = r.status; return j; }); });
  }

  /* ---------- Build one chat panel (used by the floating widget and inline embeds) ---------- */
  function buildPanel(host, opts) {
    var avatar = C.avatar ? '<img src="' + esc(C.avatar) + '" alt="">' : icon(C.icon === 'image' ? 'chat' : C.icon, 20);
    host.innerHTML =
      '<div class="svc-panel' + (opts.inline ? ' is-inline' : '') + '" role="dialog" aria-label="' + esc(C.botName) + '">' +
        '<div class="svc-head">' +
          '<span class="svc-avatar">' + avatar + '</span>' +
          '<span class="svc-title"><b>' + esc(C.botName) + '</b>' + (C.subtitle ? '<small>' + esc(C.subtitle) + '</small>' : '') + '</span>' +
          '<button type="button" class="svc-icon-btn" data-act="restart" title="' + esc(C.i18n.restart) + '" aria-label="' + esc(C.i18n.restart) + '">' + icon('restart', 18) + '</button>' +
          (opts.inline ? '' : '<button type="button" class="svc-icon-btn" data-act="close" aria-label="' + esc(C.i18n.close) + '">' + icon('close', 20) + '</button>') +
        '</div>' +
        '<div class="svc-body" aria-live="polite"></div>' +
        '<div class="svc-contact"></div>' +
        '<form class="svc-form">' +
          '<input type="text" class="svc-hp" tabindex="-1" autocomplete="off" aria-hidden="true">' +
          '<textarea rows="1" maxlength="' + C.maxLength + '" placeholder="' + esc(C.placeholder) + '" aria-label="' + esc(C.placeholder) + '"></textarea>' +
          '<button type="submit" class="svc-send" aria-label="' + esc(C.i18n.send) + '">' + icon('send', 18) + '</button>' +
        '</form>' +
        (C.branding ? '<div class="svc-brand">' + esc(C.i18n.powered) + '</div>' : '') +
      '</div>';

    var panel = host.querySelector('.svc-panel'),
        body = panel.querySelector('.svc-body'),
        form = panel.querySelector('.svc-form'),
        input = form.querySelector('textarea'),
        contact = panel.querySelector('.svc-contact'),
        busy = false;

    function scroll() { body.scrollTop = body.scrollHeight; }
    function bubble(role, text, animate) {
      var d = document.createElement('div');
      d.className = 'svc-msg is-' + role + (animate ? ' is-new' : '');
      d.innerHTML = role === 'user' ? '<p>' + esc(text).replace(/\n/g, '<br>') + '</p>' : md(text);
      body.appendChild(d);
      scroll();
      return d;
    }
    function renderContact(where) {
      if (!C.contact.length) return '';
      return C.contact.map(function (c) {
        return '<a class="svc-pill svc-pill-' + c.type + '" href="' + esc(c.url) + '"' + (/^https?:/.test(c.url) ? ' target="_blank" rel="noopener"' : '') + '>' + icon(c.type, 16) + '<span>' + esc(c.label) + '</span></a>';
      }).join('');
    }
    function quick() {
      if (!C.quick.length || history.some(function (m) { return m.role === 'user'; })) return;
      var q = document.createElement('div');
      q.className = 'svc-quick';
      C.quick.forEach(function (t) {
        var b = document.createElement('button');
        b.type = 'button';
        b.textContent = t;
        b.addEventListener('click', function () { send(t); });
        q.appendChild(b);
      });
      body.appendChild(q);
    }
    function leadForm() {
      var f = document.createElement('form');
      f.className = 'svc-lead';
      var html = '<p class="svc-lead-title">' + esc(C.lead.title) + '</p>';
      C.lead.fields.forEach(function (k) {
        var type = k === 'email' ? 'email' : (k === 'phone' ? 'tel' : 'text');
        html += '<input name="' + k + '" type="' + type + '" placeholder="' + esc(C.i18n[k]) + '" required autocomplete="' + (k === 'name' ? 'name' : k === 'email' ? 'email' : 'tel') + '">';
      });
      html += '<div class="svc-lead-err" hidden></div><div class="svc-lead-actions"><button type="submit" class="svc-btn">' + esc(C.i18n.start) + '</button>' +
        (C.lead.mode === 'optional' ? '<button type="button" class="svc-link" data-skip>' + esc(C.i18n.skip) + '</button>' : '') + '</div>' +
        (C.lead.privacy ? '<small>' + esc(C.lead.privacy) + '</small>' : '');
      f.innerHTML = html;
      f.addEventListener('submit', function (e) {
        e.preventDefault();
        var data = {};
        Array.prototype.forEach.call(f.elements, function (el) { if (el.name) data[el.name] = el.value.trim(); });
        var err = f.querySelector('.svc-lead-err');
        post('lead', data).then(function (r) {
          if (r.ok) { leadDone = true; set('svchat_lead', '1', true); f.remove(); setInputState(); input.focus(); }
          else { err.textContent = r.error || C.i18n.error; err.hidden = false; }
        }).catch(function () { err.textContent = C.i18n.error; err.hidden = false; });
      });
      var skip = f.querySelector('[data-skip]');
      if (skip) skip.addEventListener('click', function () { leadDone = true; set('svchat_lead', '1', true); f.remove(); setInputState(); });
      body.appendChild(f);
    }
    function setInputState() {
      var locked = C.lead.mode === 'required' && !leadDone;
      input.disabled = locked;
      form.classList.toggle('is-locked', locked);
    }
    function render() {
      body.innerHTML = '';
      if (C.welcome) bubble('bot', C.welcome);
      history.forEach(function (m) { bubble(m.role, m.text); });
      if (C.lead.mode !== 'off' && !leadDone) leadForm();
      quick();
      contact.innerHTML = C.contactInChat ? renderContact() : '';
      contact.hidden = !C.contactInChat || !C.contact.length;
      setInputState();
    }
    function send(text) {
      text = (text || '').trim();
      if (!text || busy) return;
      if (C.lead.mode === 'required' && !leadDone) return;
      busy = true;
      var q = body.querySelector('.svc-quick'); if (q) q.remove();
      history.push({ role: 'user', text: text }); saveHistory(history);
      bubble('user', text, true);
      var t = document.createElement('div');
      t.className = 'svc-msg is-bot svc-typing';
      t.setAttribute('aria-label', C.i18n.typing);
      t.innerHTML = '<span></span><span></span><span></span>';
      body.appendChild(t); scroll();
      post('message', { message: text }).then(function (r) {
        t.remove();
        if (r.error === 'need_lead') { leadDone = false; set('svchat_lead', '0', true); render(); return; }
        var reply = r.reply || C.i18n.error;
        history.push({ role: 'bot', text: reply }); saveHistory(history);
        bubble('bot', reply, true);
        if (r.showContact && C.contact.length && !C.contactInChat) {
          var c = document.createElement('div'); c.className = 'svc-inline-contact'; c.innerHTML = renderContact(); body.appendChild(c); scroll();
        }
      }).catch(function () {
        t.remove(); bubble('bot', C.i18n.error, true);
      }).then(function () { busy = false; input.focus(); });
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (form.querySelector('.svc-hp').value) return;
      var v = input.value; input.value = ''; autosize(); send(v);
    });
    input.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); }
    });
    function autosize() { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 120) + 'px'; }
    input.addEventListener('input', autosize);
    panel.querySelector('[data-act="restart"]').addEventListener('click', function () {
      history = []; saveHistory(history); del('svchat_history');
      token = newToken(); set('svchat_token', token, true);
      if (C.lead.mode !== 'off') { leadDone = false; del('svchat_lead', true); }
      render();
    });
    render();
    return { panel: panel, input: input, render: render };
  }

  /* ---------- Floating widget ---------- */
  function mountFloating(root) {
    var stackHtml = '';
    if (C.contactLayout === 'stack' && C.contact.length) {
      stackHtml = C.contact.map(function (c) {
        return '<a class="svc-fab svc-fab-' + c.type + '" href="' + esc(c.url) + '"' + (/^https?:/.test(c.url) ? ' target="_blank" rel="noopener"' : '') + ' aria-label="' + esc(c.label) + '" title="' + esc(c.label) + '">' + icon(c.type, 24) + '</a>';
      }).join('');
    }
    var launcherInner = C.icon === 'image' && C.iconImage ? '<img src="' + esc(C.iconImage) + '" alt="">' : icon(C.icon, 26);
    root.innerHTML =
      '<div class="svc-window" hidden></div>' +
      '<div class="svc-dock">' +
        stackHtml +
        '<button type="button" class="svc-fab svc-launcher' + (C.label ? ' has-label' : '') + '" aria-expanded="false" aria-label="' + esc(C.i18n.open) + '">' +
          '<span class="svc-launch-open">' + launcherInner + (C.label ? '<span class="svc-launch-label">' + esc(C.label) + '</span>' : '') + '</span>' +
          '<span class="svc-launch-close">' + icon('close', 24) + '</span>' +
        '</button>' +
      '</div>';
    var win = root.querySelector('.svc-window'), btn = root.querySelector('.svc-launcher'), ui = null;
    function open() {
      if (!ui) {
        ui = buildPanel(win, { inline: false });
        ui.panel.querySelector('[data-act="close"]').addEventListener('click', close);
      }
      win.hidden = false;
      root.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
      btn.setAttribute('aria-label', C.i18n.close);
      set('svchat_open', '1');
      setTimeout(function () { if (!ui.input.disabled) ui.input.focus(); }, 60);
    }
    function close() {
      root.classList.remove('is-open');
      btn.setAttribute('aria-expanded', 'false');
      btn.setAttribute('aria-label', C.i18n.open);
      set('svchat_open', '0');
      setTimeout(function () { if (!root.classList.contains('is-open')) win.hidden = true; }, 220);
      btn.focus();
    }
    btn.addEventListener('click', function () { root.classList.contains('is-open') ? close() : open(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && root.classList.contains('is-open')) close(); });
    if (get('svchat_open') === '1') open();
    else if (C.autoOpen && get('svchat_auto') !== '1') {
      setTimeout(function () { if (!root.classList.contains('is-open')) { set('svchat_auto', '1'); open(); } }, C.autoOpen * 1000);
    }
    window.SVChat = { open: open, close: close };
  }

  function boot() {
    var root = document.getElementById('svchat-root');
    if (root) mountFloating(root);
    Array.prototype.forEach.call(document.querySelectorAll('[data-svchat-inline]'), function (h) { buildPanel(h, { inline: true }); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot); else boot();
})();
