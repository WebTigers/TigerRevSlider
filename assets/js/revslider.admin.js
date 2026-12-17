// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * revslider.admin.js — the TigerRevSlider admin page.
 *
 * Everything comes from /api (Revslider_Service_Anywhere): the account card, the module list, connect-with-key,
 * disconnect and "get shortcode". Authorization lives on the server — this only draws. Module names, thumbnails
 * and links come from SR Anywhere and are already checked server-side; they are still escaped / set as
 * properties here, never written as raw HTML.
 */
(function () {
    'use strict';

    var fb;

    function t(k) { return (window.Tiger && Tiger.t) ? Tiger.t(k) : k; }
    function $(id) { return document.getElementById(id); }

    function csrf() {
        var el = document.querySelector('#revslider-csrf input[name="_csrf"]');
        return el ? el.value : '';
    }

    function call(method, data, write) {
        var body = new URLSearchParams(data || {});
        body.set('module', 'revslider'); body.set('service', 'anywhere'); body.set('method', method);
        if (write) { body.set('_csrf', csrf()); }
        return fetch('/api', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: body, credentials: 'same-origin' })
            .then(function (r) { return r.json().catch(function () { return {}; }); });
    }

    function notifyAll(res) {
        (res && res.messages || []).forEach(function (m) { TigerDOM.notify(fb, m.message, { type: m.class }); });
    }

    function networkError() { TigerDOM.notify(fb, t('network'), { type: 'error' }); }

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) { n.className = cls; }
        if (text != null) { n.textContent = text; }
        return n;
    }

    function firstError(form, field) {
        var e = form && form[field];
        if (!e) { return ''; }
        return typeof e === 'object' ? Object.values(e)[0] : String(e);
    }

    // ------------------------------------------------------------ account

    function cap(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : ''; }

    function drawAccount(data) {
        var connected = !!(data && data.connected);
        $('revslider-account').removeAttribute('aria-busy');
        $('revslider-disconnected').hidden = connected;
        $('revslider-connected').hidden = !connected;
        $('revslider-modules-card').hidden = !connected;
        if (!connected) { return; }

        var a = data.account || {};
        var plan = t('plan') + ': ' + (cap(a.plan) || '—');
        if (a.watermark) { plan += ' · ' + t('watermark'); }
        $('revslider-plan').textContent = plan;

        var used = a.used || {}, limits = a.limits || {}, parts = [];
        if (limits.modules != null) { parts.push(t('liveModules') + ' ' + (used.modules || 0) + ' / ' + limits.modules); }
        if (limits.domains != null) { parts.push(t('domains') + ' ' + (used.domains || 0) + ' / ' + limits.domains); }
        if (data.owner) { parts.push(data.owner); }
        $('revslider-usage').textContent = parts.join(' · ');

        var links = a.links || {};
        if (links.modules) { $('revslider-portal').href = links.modules; }
        loadModules();
    }

    function loadStatus() {
        return call('status').then(function (res) {
            if (res && res.result === 1) { drawAccount(res.data); } else { notifyAll(res); }
        }).catch(networkError);
    }

    // ------------------------------------------------------------ modules

    function copyButton(value) {
        var b = el('button', 'btn btn-sm btn-outline-secondary');
        b.type = 'button';
        b.title = t('copy');
        b.setAttribute('aria-label', t('copy'));
        b.appendChild(el('i', 'fa-regular fa-copy'));
        b.addEventListener('click', function () { copy(value); });
        return b;
    }

    function linkButton(href, label) {
        var a = el('a', 'btn btn-sm btn-outline-primary', label);
        a.href = href; a.target = '_blank'; a.rel = 'noopener noreferrer';
        return a;
    }

    function statusBadge(item) {
        var tone = item.status === 'published' ? 'success' : (item.status === 'changed' ? 'warning' : 'secondary');
        return el('span', 'badge text-bg-' + tone + '-subtle text-' + tone + '-emphasis border border-' + tone + '-subtle', t(item.status));
    }

    function card(item) {
        var col = el('div', 'col-sm-6 col-lg-4');
        var c = el('div', 'card h-100');
        if (item.thumb) {
            var img = el('img', 'card-img-top');
            img.src = item.thumb; img.alt = ''; img.loading = 'lazy';
            c.appendChild(img);
        }
        var body = el('div', 'card-body d-flex flex-column gap-2');
        var head = el('div', 'd-flex align-items-start justify-content-between gap-2');
        head.appendChild(el('div', 'fw-semibold text-break', item.name || item.id));
        var badges = el('div', 'text-nowrap');
        if (item.kind === 'page') { badges.appendChild(el('span', 'badge text-bg-info-subtle text-info-emphasis border border-info-subtle me-1', t('page'))); }
        badges.appendChild(statusBadge(item));
        head.appendChild(badges);
        body.appendChild(head);

        if (item.shortcode && item.status !== 'draft') {
            var grp = el('div', 'input-group input-group-sm');
            var inp = el('input', 'form-control font-monospace');
            inp.type = 'text'; inp.readOnly = true; inp.value = item.shortcode;
            grp.appendChild(inp);
            grp.appendChild(copyButton(item.shortcode));
            body.appendChild(grp);
        } else {
            body.appendChild(el('div', 'small text-body-secondary', t('notPublished')));
        }

        var actions = el('div', 'd-flex gap-2 mt-auto');
        if (item.links && item.links.edit) { actions.appendChild(linkButton(item.links.edit, t('edit'))); }
        if (item.links && item.links.preview) { actions.appendChild(linkButton(item.links.preview, t('preview'))); }
        body.appendChild(actions);
        c.appendChild(body);
        col.appendChild(c);
        return col;
    }

    function loadModules() {
        var box = $('revslider-modules');
        box.setAttribute('aria-busy', 'true');
        call('modules').then(function (res) {
            box.removeAttribute('aria-busy');
            box.textContent = '';
            if (!res || res.result !== 1) { notifyAll(res); return; }
            var items = (res.data.pages || []).concat(res.data.modules || []);
            if (!items.length) { box.appendChild(el('p', 'text-body-secondary mb-0', t('empty'))); return; }
            items.forEach(function (it) { box.appendChild(card(it)); });
        }).catch(networkError);
    }

    // ------------------------------------------------------------ writes

    function connectKey(ev) {
        ev.preventDefault();
        var input = $('revslider-key'), err = $('revslider-key-error');
        input.classList.remove('is-invalid'); err.textContent = '';
        TigerButton.run($('revslider-key-save'), function () {
            return call('connectKey', { key: input.value }, true);
        }).then(function (res) {
            if (res && res.result === 1) {
                input.value = '';
                notifyAll(res);
                loadStatus();
                return;
            }
            var msg = firstError(res && res.form, 'key');
            if (msg) { input.classList.add('is-invalid'); err.textContent = msg; } else { notifyAll(res); }
        }).catch(networkError);
    }

    function disconnect() {
        TigerModal.confirm({ title: t('disconnTitle'), body: t('disconnBody'), confirmLabel: t('disconnect'), variant: 'danger' }).then(function (ok) {
            if (!ok) { return; }
            TigerButton.run($('revslider-disconnect'), function () {
                return call('disconnect', {}, true);
            }).then(function (res) {
                notifyAll(res);
                if (res && res.result === 1) { drawAccount({ connected: false }); }
            }).catch(networkError);
        });
    }

    /**
     * Send only the script's src, never a raw `<script …>` tag: a web application firewall in front of a site
     * (AWS WAF's cross-site-scripting rule, for one) refuses a request body that carries one. The server still
     * validates whatever arrives.
     */
    function srcOf(text) {
        var s = String(text || '').trim();
        if (/<\s*script/i.test(s)) {
            var m = s.match(/\bsrc\s*=\s*["']?([^"'\s>]+)/i);
            return m ? m[1] : '';
        }
        return s;
    }

    function parse(ev) {
        ev.preventDefault();
        var input = $('revslider-embed'), err = $('revslider-embed-error');
        input.classList.remove('is-invalid'); err.textContent = '';
        $('revslider-parsed').hidden = true;
        TigerButton.run($('revslider-parse'), function () {
            return call('parse', { embed: srcOf(input.value) });
        }).then(function (res) {
            if (res && res.result === 1) {
                $('revslider-out-shortcode').value = res.data.shortcode;
                $('revslider-out-helper').value = res.data.helper;
                $('revslider-parsed').hidden = false;
                return;
            }
            var m = (res && res.messages && res.messages[0]) ? res.messages[0].message : '';
            input.classList.add('is-invalid'); err.textContent = m;
        }).catch(networkError);
    }

    function copy(value) {
        var done = function () { TigerDOM.notify(fb, t('copied'), { type: 'success' }); };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(value).then(done).catch(function () {});
        }
    }

    function boot() {
        fb = $('revslider-feedback');
        var keyForm = $('revslider-key-form');
        if (keyForm) { keyForm.addEventListener('submit', connectKey); }
        $('revslider-disconnect').addEventListener('click', disconnect);
        $('revslider-parse-form').addEventListener('submit', parse);
        document.querySelectorAll('.revslider-copy').forEach(function (b) {
            b.addEventListener('click', function () { copy($(b.getAttribute('data-target')).value); });
        });
        loadStatus();
    }

    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
