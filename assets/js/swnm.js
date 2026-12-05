/* Spotter Net Manager: banner + card live refresh and check-in countdown. */
(function () {
	'use strict';
	var C = window.SWNM_CFG || {};
	var $ = function (s, r) { return (r || document).querySelector(s); };
	var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
	var pad = function (n) { return (n < 10 ? '0' : '') + n; };

	/* Themes without wp_body_open: move the footer-printed banner to the top of <body>. */
	var bslot = document.getElementById('swnm-banner-slot');
	if (bslot && document.body) { document.body.insertBefore(bslot, document.body.firstChild); }
	/* Block themes / page builders: move the footer-printed card into the main content area. */
	var cslot = document.getElementById('swnm-card-slot');
	if (cslot) {
		var target = null;
		try { target = document.querySelector(cslot.getAttribute('data-swnm-target') || 'main'); } catch (e) {}
		if (target) {
			var hdr = target.classList.contains('wp-site-blocks') ? target.querySelector(':scope > header, :scope > .wp-block-template-part') : null;
			target.insertBefore(cslot, hdr ? hdr.nextSibling : target.firstChild);
		}
	}

	var banner = $('[data-swnm-banner]');
	var cardWraps = Array.prototype.slice.call(document.querySelectorAll('[data-swnm-card]'));
	var cardWrap = cardWraps[0] || null;
	if (!banner && !cardWrap) { return; }

	var clock = null, rev = null, status = null;

	function readClock() {
		var src = (banner && banner.getAttribute('data-sw-clock')) || '';
		var art = cardWrap && $('[data-sw-clock]', cardWrap);
		if (art) { src = art.getAttribute('data-sw-clock') || src; }
		try { clock = src ? JSON.parse(src) : null; } catch (e) { clock = null; }
	}

	/* Where are we in the check-in schedule? Mirrors SWNM::schedule_now(). */
	function phase(c, now) {
		if (!c) { return { phase: 'none' }; }
		if (now < c.start) { return { phase: 'before', next: c.times && c.times.length ? c.times[0] : c.start }; }
		if (now > c.end + c.window) { return { phase: 'ended' }; }
		if (c.mode === 'continuous') { return { phase: 'open', until: c.end, cont: true }; }
		for (var i = 0; i < (c.times || []).length; i++) {
			var t = c.times[i];
			if (now >= t && now < t + c.window) { return { phase: 'open', next: t, until: t + c.window }; }
			if (t > now) { return { phase: 'waiting', next: t }; }
		}
		return { phase: 'ended' };
	}

	function span(ms) {
		var s = Math.max(0, Math.floor(ms / 1000));
		var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60;
		return h ? h + ':' + pad(m) + ':' + pad(x) : pad(m) + ':' + pad(x);
	}

	function wall(ms) {
		return new Date(ms).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit', timeZone: 'America/New_York' });
	}

	function tick() {
		var now = Date.now(), p = phase(clock, now);
		var label = '', time = '', state = p.phase;
		if (p.phase === 'before') { label = 'Reports start in'; time = span(p.next - now); }
		else if (p.phase === 'waiting') { label = 'Next check-in in'; time = span(p.next - now); }
		else if (p.phase === 'open') { label = p.cont ? 'Reports open until ' + wall(p.until) : 'Check-ins open now'; time = p.cont ? '' : 'closes ' + span(p.until - now); }
		else if (p.phase === 'ended') { label = 'Report collection has ended'; }
		$$('[data-swnm-clock], [data-swa-clock]').forEach(function (el) {
			el.setAttribute('data-phase', state);
			var l = $('[data-sw-label]', el), t = $('[data-sw-time]', el);
			if (l) { l.textContent = label; }
			if (t) {
				t.textContent = time;
				t.title = p.next && p.phase === 'waiting' ? 'at ' + wall(p.next) + ' Eastern' : '';
			}
		});
		if (banner) { banner.classList.toggle('is-open', state === 'open'); }
	}

	function apply(d) {
		if (!d || d.rev === rev) { return; }
		rev = d.rev; status = d.status;
		if (banner) {
			banner.innerHTML = d.banner || '';
			banner.hidden = !d.banner;
			banner.classList.toggle('is-standby', !!d.standby);
			banner.setAttribute('data-sw-clock', JSON.stringify(d.clock || null));
		}
		cardWraps.forEach(function (w) {
			var inner = $('.swnm-wrap', w) || w;
			inner.innerHTML = d.card || '';
			w.hidden = !d.card;
		});
		document.documentElement.classList.toggle('swnm-on', d.status !== 'off');
		clock = d.clock || null;
		tick();
	}

	function poll() {
		if (!C.url) { return; }
		fetch(C.url + (C.url.indexOf('?') > -1 ? '&' : '?') + '_=' + Math.floor(Date.now() / 15000), { headers: { Accept: 'application/json' }, cache: 'no-store' })
			.then(function (r) { return r.ok ? r.json() : null; })
			.then(apply)
			.catch(function () {})
			.then(function () {
				var on = status && status !== 'off';
				setTimeout(poll, document.hidden ? 180000 : (on ? 45000 : 120000));
			});
	}

	readClock();
	tick();
	setInterval(tick, 1000);
	poll();
	document.addEventListener('visibilitychange', function () { if (!document.hidden) { rev = null; } });
})();
