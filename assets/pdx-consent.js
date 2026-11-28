/* ProDefence Consent: banner, preferințe, repornirea scripturilor blocate. Fără dependențe. */
(function (w, d) {
  'use strict';
  var C = w.pdxcConfig, B = w.pdxc;
  if (!C || !B || w.pdxcLoaded) { return; }
  w.pdxcLoaded = true;
  var T = C.t, root, banner, prefs, boxes = {}, btnCustom, fab, meta, lastFocus;

  function el(tag, cls, text) {
    var e = d.createElement(tag);
    if (cls) { e.className = cls; }
    if (text) { e.textContent = text; }
    return e;
  }
  function ok(c, cat) { return cat === 'functional' || !!(c && c[cat]); }
  function uuid() {
    if (w.crypto && w.crypto.randomUUID) { return w.crypto.randomUUID(); }
    var b = new Uint8Array(16), i, h = '';
    (w.crypto || w.msCrypto).getRandomValues(b);
    b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
    for (i = 0; i < 16; i++) { h += (b[i] + 256).toString(16).slice(1) + (i === 3 || i === 5 || i === 7 || i === 9 ? '-' : ''); }
    return h;
  }

  /* Repornește scripturile și cadrele blocate pentru categoriile acceptate, în ordinea din pagină. */
  function activate(c) {
    var list = [].slice.call(d.querySelectorAll('script[type="text/plain"][data-pdxc-cat]')).filter(function (s) {
      return ok(c, s.getAttribute('data-pdxc-cat'));
    });
    (function next() {
      var old = list.shift(), s, src, wait = false;
      if (!old) { return; }
      if (!old.parentNode) { return next(); }
      s = d.createElement('script');
      [].forEach.call(old.attributes, function (a) {
        if (a.name !== 'type' && a.name.indexOf('data-pdxc-') !== 0) { s.setAttribute(a.name, a.value); }
      });
      if (old.getAttribute('data-pdxc-type')) { s.type = old.getAttribute('data-pdxc-type'); }
      src = old.getAttribute('data-pdxc-src');
      if (src) {
        s.src = src;
        if (!old.hasAttribute('async')) { s.async = false; s.onload = s.onerror = next; wait = true; }
      } else {
        s.text = old.text;
      }
      old.parentNode.replaceChild(s, old);
      if (!wait) { next(); }
    })();
    [].forEach.call(d.querySelectorAll('iframe[data-pdxc-src]'), function (f) {
      if (!ok(c, f.getAttribute('data-pdxc-cat'))) { return; }
      var ph = f.previousElementSibling;
      if (ph && ph.className === 'pdxc-ph') { ph.parentNode.removeChild(ph); }
      f.src = f.getAttribute('data-pdxc-src');
      f.removeAttribute('data-pdxc-src');
      f.hidden = false;
    });
  }

  /* Înlocuitor vizibil pentru cadrele blocate (video, hărți). */
  function placeholders(c) {
    [].forEach.call(d.querySelectorAll('iframe[data-pdxc-src]'), function (f) {
      var cat = f.getAttribute('data-pdxc-cat'), ph, b;
      if (ok(c, cat) || (f.previousElementSibling && f.previousElementSibling.className === 'pdxc-ph')) { return; }
      ph = el('div', 'pdxc-ph');
      ph.appendChild(el('p', '', T.placeholder + ': ' + T.cats[cat][0] + '.'));
      b = el('button', 'pdxc-btn', T.show);
      b.type = 'button';
      b.addEventListener('click', function () {
        var cur = B.read(), n = {};
        C.cats.forEach(function (k) { n[k] = cur && cur.c[k] ? 1 : 0; });
        n[cat] = 1;
        save(n, 'custom');
      });
      ph.appendChild(b);
      colors(ph);
      f.hidden = true;
      f.parentNode.insertBefore(ph, f);
    });
  }

  function colors(node) {
    ['bg', 'text', 'accent', 'accent2'].forEach(function (k, i) {
      if (C.colors[i]) { node.style.setProperty('--pdxc-' + k, C.colors[i]); }
    });
  }

  function clearCookies(cat) {
    var names = d.cookie.split(';').map(function (x) { return x.split('=')[0].trim(); });
    var host = location.hostname.split('.'), domains = [''], i;
    for (i = 0; i < host.length - 1; i++) { domains.push('.' + host.slice(i).join('.')); }
    (C.cookies[cat] || []).forEach(function (pat) {
      names.forEach(function (n) {
        var hit = pat.slice(-1) === '*' ? n.indexOf(pat.slice(0, -1)) === 0 : n === pat;
        if (!hit) { return; }
        domains.forEach(function (dm) {
          d.cookie = n + '=; Max-Age=0; Path=/' + (dm ? '; Domain=' + dm : '');
        });
      });
    });
  }

  /* WP Consent API, dacă este instalat: Site Kit și alte pluginuri citesc alegerea de acolo. */
  function wpConsent(c) {
    if (typeof w.wp_set_consent !== 'function') { return; }
    ['functional', 'preferences', 'statistics', 'statistics-anonymous', 'marketing'].forEach(function (k) {
      w.wp_set_consent(k, k === 'functional' || k === 'statistics-anonymous' || c[k] ? 'allow' : 'deny');
    });
  }

  /*
   * La prima alegere, eticheta Google nu este încă încărcată, dar comenzile ei „config" sunt deja în coadă,
   * înaintea actualizării de consimțământ. Mutăm actualizarea imediat după starea implicită, ca afișarea
   * paginii pe care s-a dat acordul să fie măsurată cu acordul deja acordat.
   */
  function hoist() {
    var dl = w.dataLayer, i, pos = 0, upd = null;
    if (!dl || w.google_tag_manager || !Array.isArray(dl)) { return; }
    /* Rămâne o singură actualizare, cea mai recentă; cele mai vechi (de exemplu un refuz anterior) ies din coadă. */
    for (i = dl.length - 1; i >= 0; i--) {
      if (dl[i] && dl[i][0] === 'consent' && dl[i][1] === 'update') {
        if (!upd) { upd = dl[i]; }
        dl.splice(i, 1);
      }
    }
    if (!upd) { return; }
    for (i = 0; i < dl.length; i++) {
      if (dl[i] && dl[i][0] === 'consent' && dl[i][1] === 'default') { pos = i + 1; }
    }
    dl.splice(pos, 0, upd);
  }

  function apply(c) {
    B.gtag('set', 'ads_data_redaction', !c.marketing);
    B.gtag('consent', 'update', B.mode(c));
    hoist();
    wpConsent(c);
    activate(c);
    try { d.dispatchEvent(new CustomEvent('pdxc:consent', { detail: c })); } catch (e) {}
  }

  function save(c, action) {
    var prev = B.read(), revoked = [], o;
    o = { v: C.v, t: Math.floor(Date.now() / 1000), id: prev ? prev.id : uuid(), c: {} };
    C.cats.forEach(function (k) {
      o.c[k] = c[k] ? 1 : 0;
      if (prev && prev.c[k] && !o.c[k]) { revoked.push(k); }
    });
    d.cookie = C.name + '=' + encodeURIComponent(JSON.stringify(o)) + '; Max-Age=' + (C.days * 86400) +
      '; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    try {
      fetch(C.rest, {
        method: 'POST', keepalive: true, credentials: 'omit',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id: o.id, v: o.v, c: o.c, action: action, lang: C.lang })
      }).catch(function () {});
    } catch (e) {}
    close();
    /* Cookie-urile categoriilor neacceptate se șterg la fiecare alegere, inclusiv cele rămase de la o soluție anterioară. */
    C.cats.forEach(function (k) { if (!o.c[k]) { clearCookies(k); } });
    if (revoked.length) {
      /* Retragere: ștergem cookie-urile categoriei și reîncărcăm, ca scripturile deja pornite să dispară. */
      B.gtag('consent', 'update', B.mode(o.c));
      wpConsent(o.c);
      setTimeout(function () { location.reload(); }, 150);
      return;
    }
    apply(o.c);
  }

  /* Auditor local: pe un eșantion de afișări, raportează propriului site ce domenii externe a contactat pagina. */
  function audit() {
    if (!C.audit || Math.random() * 100 >= C.audit || !w.performance || !performance.getEntriesByType) { return; }
    var run = function () {
      setTimeout(function () {
        var seen = {}, hosts = [];
        performance.getEntriesByType('resource').forEach(function (r) {
          var h;
          try { h = new URL(r.name).hostname; } catch (e) { return; }
          if (h && h !== location.hostname && !seen[h]) { seen[h] = 1; hosts.push(h); }
        });
        try {
          fetch(C.auditUrl, {
            method: 'POST', keepalive: true, credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ h: hosts.slice(0, 40), p: location.pathname })
          }).catch(function () {});
        } catch (e) {}
      }, 3500);
    };
    if (d.readyState === 'complete') { run(); } else { w.addEventListener('load', run); }
  }

  function all(v) { var c = {}; C.cats.forEach(function (k) { c[k] = v; }); return c; }

  function build() {
    var body, title, msg, a, actions, bReject, bAccept, row, lab, cb, txt;
    root = el('div', 'pdxc');
    root.id = 'pdxc-root';
    colors(root);

    banner = el('div', 'pdxc-banner');
    banner.setAttribute('role', 'dialog');
    banner.setAttribute('aria-modal', 'false');
    banner.setAttribute('aria-labelledby', 'pdxc-title');
    banner.tabIndex = -1;
    banner.hidden = true;

    body = el('div', 'pdxc-body');
    title = el('h2', 'pdxc-title', T.title);
    title.id = 'pdxc-title';
    msg = el('p', 'pdxc-msg', T.message + ' ');
    if (C.policy) {
      a = el('a', '', T.policy);
      a.href = C.policy;
      msg.appendChild(a);
    }
    body.appendChild(title);
    body.appendChild(msg);

    prefs = el('div', 'pdxc-prefs');
    prefs.hidden = true;
    ['functional'].concat(C.cats).forEach(function (k) {
      row = el('div', 'pdxc-cat');
      lab = el('label');
      cb = el('input');
      cb.type = 'checkbox';
      if (k === 'functional') { cb.checked = true; cb.disabled = true; } else { boxes[k] = cb; }
      lab.appendChild(cb);
      txt = el('span', 'pdxc-cat-name', T.cats[k][0] + (k === 'functional' ? ' (' + T.always + ')' : ''));
      lab.appendChild(txt);
      row.appendChild(lab);
      row.appendChild(el('p', 'pdxc-cat-desc', T.cats[k][1]));
      prefs.appendChild(row);
    });
    meta = el('p', 'pdxc-meta');
    prefs.appendChild(meta);
    if (C.credit) {
      a = el('a', 'pdxc-credit', 'ProDefence Consent');
      a.href = 'https://www.prodefence.ro/';
      a.rel = 'noopener';
      a.target = '_blank';
      prefs.appendChild(a);
    }
    body.appendChild(prefs);

    actions = el('div', 'pdxc-actions');
    btnCustom = el('button', 'pdxc-link', T.customize);
    bReject = el('button', 'pdxc-btn', T.reject);
    bAccept = el('button', 'pdxc-btn', T.accept);
    [btnCustom, bReject, bAccept].forEach(function (b) { b.type = 'button'; actions.appendChild(b); });
    btnCustom.addEventListener('click', function () {
      if (prefs.hidden) { showPrefs(); return; }
      var c = {};
      C.cats.forEach(function (k) { c[k] = boxes[k].checked ? 1 : 0; });
      save(c, 'custom');
    });
    bReject.addEventListener('click', function () { save(all(0), 'reject_all'); });
    bAccept.addEventListener('click', function () { save(all(1), 'accept_all'); });

    banner.appendChild(body);
    banner.appendChild(actions);
    root.appendChild(banner);

    if (C.floating) {
      fab = el('button', 'pdxc-fab', T.reopen);
      fab.type = 'button';
      fab.hidden = true;
      fab.addEventListener('click', function () { open(true); });
      root.appendChild(fab);
    }
    d.body.appendChild(root);
  }

  function showPrefs() {
    var cur = B.read();
    C.cats.forEach(function (k) { boxes[k].checked = !!(cur && cur.c[k]); });
    meta.textContent = cur ? T.consent_id + ': ' + cur.id + ' · ' + new Date(cur.t * 1000).toLocaleString(C.lang) : '';
    prefs.hidden = false;
    btnCustom.textContent = T.save;
    btnCustom.className = 'pdxc-btn pdxc-ghost';
    banner.classList.add('pdxc-wide');
  }

  function open(withPrefs) {
    lastFocus = d.activeElement;
    prefs.hidden = true;
    banner.classList.remove('pdxc-wide');
    btnCustom.textContent = T.customize;
    btnCustom.className = 'pdxc-link';
    if (withPrefs) { showPrefs(); }
    banner.hidden = false;
    if (fab) { fab.hidden = true; }
    if (withPrefs) { banner.focus(); }
  }

  function close() {
    if (!banner) { return; }
    banner.hidden = true;
    if (fab) { fab.hidden = false; }
    if (lastFocus && lastFocus.focus && d.body.contains(lastFocus)) { lastFocus.focus(); }
  }

  function init() {
    var cur = B.read();
    build();
    placeholders(cur ? cur.c : null);
    if (cur) {
      activate(cur.c);
      if (fab) { fab.hidden = false; }
    } else if (C.gpc && navigator.globalPrivacyControl === true) {
      /* Browserul transmite semnalul Global Privacy Control: îl tratăm ca refuz, fără banner. */
      save(all(0), 'gpc');
    } else {
      open(false);
    }
    audit();
    d.addEventListener('click', function (e) {
      var t = e.target.closest ? e.target.closest('.pdxc-open, a[href$="#pdx-consent"]') : null;
      if (t) { e.preventDefault(); open(true); }
    });
    d.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !banner.hidden && B.read()) { close(); }
    });
  }

  w.pdxc.open = function () { open(true); };
  if (d.readyState === 'loading') { d.addEventListener('DOMContentLoaded', init); } else { init(); }
})(window, document);
