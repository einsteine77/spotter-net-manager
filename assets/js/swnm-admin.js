/* Spotter Net Manager admin helpers. */
(function () {
	'use strict';
	var C = window.SWNMA || {};
	var $ = function (s, r) { return (r || document).querySelector(s); };
	var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
	var pad = function (n) { return (n < 10 ? '0' : '') + n; };

	/* Confirm destructive buttons/forms. */
	$$('[data-swa-confirm]').forEach(function (el) {
		var ev = el.tagName === 'FORM' ? 'submit' : 'click';
		el.addEventListener(ev, function (e) { if (!window.confirm(el.getAttribute('data-swa-confirm'))) { e.preventDefault(); } });
	});

	/* Local Eastern wall time as datetime-local value. */
	function nyLocal(ms) {
		var p = {};
		new Intl.DateTimeFormat('en-US', { timeZone: 'America/New_York', hourCycle: 'h23', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit' })
			.formatToParts(new Date(ms)).forEach(function (x) { p[x.type] = x.value; });
		return p.year + '-' + p.month + '-' + p.day + 'T' + p.hour + ':' + p.minute;
	}

	/* ---------- Net form: hazard guidance, time helpers ---------- */
	var haz = $('[data-swa-hazard]');
	if (haz) {
		var custom = $('[data-swa-hazard-custom]'), guide = $('[data-swa-guidance]');
		var syncCustom = function () { custom.hidden = haz.value !== 'Other'; };
		syncCustom();
		haz.addEventListener('change', function () {
			syncCustom();
			var g = haz.options[haz.selectedIndex].getAttribute('data-group');
			var known = Object.keys(C.guidance || {}).map(function (k) { return C.guidance[k]; });
			if (guide && C.guidance && C.guidance[g] && (!guide.value.trim() || known.indexOf(guide.value.trim()) > -1)) {
				guide.value = C.guidance[g];
			}
		});
	}
	$$('[data-swa-now]').forEach(function (b) {
		b.addEventListener('click', function () {
			var d = new Date(); d.setSeconds(0, 0);
			document.getElementById(b.getAttribute('data-swa-now')).value = nyLocal(d.getTime());
		});
	});
	$$('[data-swa-plus]').forEach(function (b) {
		b.addEventListener('click', function () {
			var s = document.getElementById('sw-cs'), e = document.getElementById('sw-ce');
			if (!s.value) { s.value = nyLocal(Date.now()); }
			// Add hours to the Eastern wall time (treated as a plain clock value).
			var m = s.value.match(/(\d+)-(\d+)-(\d+)T(\d+):(\d+)/);
			var base = Date.UTC(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]) + Number(b.getAttribute('data-swa-plus')) * 3600000;
			var d = new Date(base);
			e.value = d.getUTCFullYear() + '-' + pad(d.getUTCMonth() + 1) + '-' + pad(d.getUTCDate()) + 'T' + pad(d.getUTCHours()) + ':' + pad(d.getUTCMinutes());
		});
	});

	/* ---------- Header countdown (saved schedule) ---------- */
	var hc = $('[data-swa-clock]');
	if (hc && C.clock) {
		var c = C.clock;
		var span = function (ms) { var s = Math.max(0, Math.floor(ms / 1000)), h = Math.floor(s / 3600); return (h ? h + ':' : '') + pad(Math.floor(s % 3600 / 60)) + ':' + pad(s % 60); };
		var run = function () {
			var now = Date.now(), l = $('[data-sw-label]', hc), t = $('[data-sw-time]', hc), lab = '', tm = '';
			if (now < c.start) { lab = 'Reports start in'; tm = span((c.times[0] || c.start) - now); }
			else if (now > c.end + c.window) { lab = 'Collection ended'; }
			else if (c.mode === 'continuous') { lab = 'Open net'; tm = 'any time'; }
			else {
				lab = 'Collection ended';
				for (var i = 0; i < c.times.length; i++) {
					if (now >= c.times[i] && now < c.times[i] + c.window) { lab = 'Check-ins OPEN'; tm = span(c.times[i] + c.window - now) + ' left'; break; }
					if (c.times[i] > now) { lab = 'Next check-in in'; tm = span(c.times[i] - now); break; }
				}
			}
			l.textContent = lab; t.textContent = tm;
			hc.classList.toggle('is-open', lab === 'Check-ins OPEN');
		};
		run(); setInterval(run, 1000);
	}

	/* ---------- Report entry ---------- */
	var form = $('[data-swa-entry]');
	if (form) {
		var known = {};
		known = window.SWNM_KNOWN || {};
		var f = function (n) { return form.elements[n]; };
		var call = $('[data-swa-call]');

		var info = $('[data-swa-lookup]');
		var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
		var lastCall = '', seq = 0;
		/* Fill a field only if it is empty or was filled automatically for a previous call. */
		var put = function (n, v) {
			var el = f(n);
			if (!el || v === undefined || v === null || v === '') { return; }
			if (el.value && !el.classList.contains('is-auto')) { return; }
			el.value = v; el.classList.add('is-auto');
		};
		['name', 'spotter_id', 'location', 'county'].forEach(function (n) {
			f(n).addEventListener('input', function () { f(n).classList.remove('is-auto'); });
		});
		var clearAuto = function () {
			$$('.is-auto', form).forEach(function (el) { el.value = ''; el.classList.remove('is-auto'); });
		};

		call.addEventListener('input', function () { call.value = call.value.toUpperCase().replace(/[^A-Z0-9\/\-]/g, ''); });
		var onCall = function () {
			var cs = call.value.trim();
			if (cs === lastCall) { return; }
			lastCall = cs;
			clearAuto();
			info.className = 'swnm-a__lookup'; info.textContent = '';
			if (!cs) { return; }
			// 1. This site's own past check-ins (spotter ID, where they report from).
			var k = known[cs];
			if (k) {
				['name', 'spotter_id', 'location', 'county'].forEach(function (n) { put(n, k[n]); });
				if (k.method && f('method')) { f('method').value = k.method; }
			}
			// 2. License databases.
			var base = (cs.split('/').filter(function (p) { return /\d/.test(p) && /[A-Z]$/.test(p); }).sort(function (a, b) { return b.length - a.length; })[0]) || '';
			if (!C.lookup || !/^[A-Z0-9]{1,3}\d[A-Z0-9]{0,3}[A-Z]$/.test(base)) {
				if (k) { info.innerHTML = 'Filled from an earlier check-in on this site.'; }
				return;
			}
			var my = ++seq;
			info.className = 'swnm-a__lookup is-busy';
			info.textContent = 'Looking up ' + base + (C.qrz ? ' on QRZ…' : ' in the FCC database…');
			fetch(C.ajax + '?action=swnm_lookup&nonce=' + encodeURIComponent(C.lookup) + '&call=' + encodeURIComponent(cs), { credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (my !== seq) { return; }
					if (!res || !res.success) {
						info.className = 'swnm-a__lookup is-warn';
						info.textContent = k ? 'Not in the license databases. Filled from their earlier check-in on this site; double-check the call sign.' : ((res && res.data && res.data.msg) || 'Lookup failed.');
						return;
					}
					var d = res.data;
					put('name', d.name);
					put('location', d.city);
					put('county', d.state === 'NY' || !d.state ? d.county : (d.county ? d.county + ', ' + d.state : ''));
					var where = [d.city, d.county ? d.county + ' Co.' : '', d.state].filter(Boolean).join(', ');
					var bits = ['<b>' + esc(d.name || d.call) + '</b>', esc(where), esc(d.class), d.grid ? esc(d.grid.slice(0, 6)) : ''].filter(Boolean);
					var warn = d.status === 'Expired';
					info.className = 'swnm-a__lookup' + (warn ? ' is-warn' : '');
					info.innerHTML = (warn ? 'License EXPIRED ' + esc(d.expires) + ' · ' : '') + bits.join(' · ') +
						'<span class="src">' + esc(d.source) + '</span>' +
						(d.county_pending ? ' <span class="cty">Finding county…</span>' : '') +
						(k && k.location && k.location !== d.city ? ' <span>Location kept from their last check-in.</span>' : '');
					if (d.county_pending) {
						fetch(C.ajax + '?action=swnm_lookup&step=county&nonce=' + encodeURIComponent(C.lookup) + '&call=' + encodeURIComponent(cs), { credentials: 'same-origin' })
							.then(function (r) { return r.json(); })
							.then(function (c) {
								if (my !== seq) { return; }
								var cty = c && c.success && c.data.county;
								var sp = $('.cty', info);
								if (cty) {
									put('county', d.state === 'NY' || !d.state ? cty : cty + ', ' + d.state);
									if (sp) { sp.textContent = cty + ' County'; sp.className = 'cty is-done'; }
								} else if (sp) { sp.textContent = 'County not found. Enter it by hand.'; }
							})
							.catch(function () { var sp = $('.cty', info); if (sp && my === seq) { sp.textContent = 'County lookup timed out. Enter it by hand.'; } });
					}
				})
				.catch(function () { if (my === seq) { info.className = 'swnm-a__lookup is-warn'; info.textContent = 'Lookup service didn’t answer. Fill in by hand.'; } });
		};
		call.addEventListener('change', onCall);
		call.addEventListener('blur', onCall);
		var tmr;
		call.addEventListener('input', function () { clearTimeout(tmr); tmr = setTimeout(function () { if (call.value.length >= 4) { onCall(); } }, 900); });

		var num = function (n) {
			var v = (f(n) && f(n).value || '').trim().replace(',', '.');
			var m = v.match(/^(\d+)\s*\/\s*(\d+)$/);
			if (m && +m[2]) { return +m[1] / +m[2]; }
			return v === '' || isNaN(v) ? null : Number(v);
		};
		var flagsEl = $('[data-swa-flags]');
		var preview = function () {
			var th = C.th || {}, out = [], sev = [];
			var cond = (f('conditions').value || '').toLowerCase();
			if (num('snow_rate') !== null && num('snow_rate') >= th.th_snow_rate) { out.push('Heavy snow rate'); }
			if (num('snow_total') !== null && num('snow_total') >= th.th_snow_total) { out.push('Snowfall total'); }
			var g = Math.max(num('gust_mph') || 0, num('wind_mph') || 0);
			if (g >= th.th_gust_sev) { sev.push('Severe wind'); } else if (g >= th.th_gust_app) { out.push('Strong wind'); }
			if (num('hail_in')) { (num('hail_in') >= th.th_hail_sev ? sev : out).push(num('hail_in') >= th.th_hail_sev ? 'Severe hail' : 'Hail'); }
			if (num('ice_in') || cond.indexOf('freezing') > -1) { sev.push('Freezing rain/ice'); }
			if ((num('vis_mi') !== null && num('vis_mi') <= th.th_vis) || cond === 'whiteout') { out.push('Low visibility'); }
			if (cond === 'tornado' || cond === 'funnel cloud') { sev.push(cond.charAt(0).toUpperCase() + cond.slice(1)); }
			if (cond === 'thundersnow' || cond === 'snow squall') { out.push(cond.charAt(0).toUpperCase() + cond.slice(1)); }
			if (cond === 'flooding') { sev.push('Flooding'); }
			if (num('wind_chill') !== null && num('wind_chill') <= th.th_cold_chill) { out.push('Dangerous cold'); }
			if ((f('damage').value || '').trim()) { sev.push('Damage'); }
			var html = sev.map(function (x) { return '<span class="swnm-a__tag is-sev">' + x + '</span>'; }).join('') +
				out.map(function (x) { return '<span class="swnm-a__tag">' + x + '</span>'; }).join('');
			flagsEl.innerHTML = html ? '<b>Meets NWS criteria:</b> ' + html : '';
		};
		$$('[data-swa-wx]', form).forEach(function (el) { el.addEventListener('input', preview); el.addEventListener('change', preview); });
		preview();

		$('[data-swa-clear]').addEventListener('click', function () {
			$$('input[type=text], input[type=number], select', form).forEach(function (el) { if (el.name !== 'method' && el.name !== 'wind_est') { el.value = ''; } });
			f('obs').value = nyLocal(Date.now());
			f('id').value = 0;
			$$('.is-auto', form).forEach(function (el) { el.classList.remove('is-auto'); });
			lastCall = ''; info.textContent = ''; info.className = 'swnm-a__lookup';
			preview(); call.focus();
		});

		/* "New report" from a station row: carry identity + last readings, fresh time. */
		$$('[data-swa-update]').forEach(function (b) {
			b.addEventListener('click', function () {
				var d = JSON.parse(b.getAttribute('data-swa-update'));
				f('id').value = 0;
				Object.keys(d).forEach(function (k) {
					if (f(k)) { f(k).value = d[k] === null ? '' : String(d[k]).replace(/\.0+$|(\.\d*?)0+$/, '$1'); }
				});
				['damage', 'notes'].forEach(function (k) { f(k).value = ''; });
				f('relayed').checked = false;
				f('obs').value = nyLocal(Date.now());
				lastCall = call.value; info.className = 'swnm-a__lookup'; info.textContent = 'Next report for ' + call.value + '. Readings carried over from their last report.';
				$$('.is-auto', form).forEach(function (el) { el.classList.remove('is-auto'); });
				preview();
				form.scrollIntoView({ behavior: 'smooth', block: 'start' });
				setTimeout(function () { f('temp_f').focus(); f('temp_f').select(); }, 300);
			});
		});

		/* Club weather station prefill. */
		var sb = $('[data-swa-station]');
		if (sb && C.station) {
			sb.hidden = false;
			sb.textContent = 'Fill from ' + (C.station.id || 'club station');
			sb.addEventListener('click', function () {
				var s = C.station;
				if (s.temp !== null) { f('temp_f').value = s.temp; }
				if (s.wind !== null) { f('wind_mph').value = s.wind; }
				if (s.gust !== null) { f('gust_mph').value = s.gust; }
				if (s.dir) { f('wind_dir').value = s.dir; }
				if (s.baro !== null) { f('baro_in').value = s.baro; }
				f('wind_est').value = '0';
				preview();
			});
		}
	}

	$$('[data-swa-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

	/* Copy NWS text. */
	$$('[data-swa-copy]').forEach(function (b) {
		b.addEventListener('click', function () {
			var t = b.getAttribute('data-swa-copy');
			(navigator.clipboard ? navigator.clipboard.writeText(t) : Promise.reject()).then(function () {
				b.textContent = 'Copied'; setTimeout(function () { b.textContent = 'Copy'; }, 1500);
			}, function () { window.prompt('Copy this report:', t); });
		});
	});

	/* Media picker for the emblem. */
	var mb = $('[data-swa-media]');
	if (mb && window.wp && wp.media) {
		mb.addEventListener('click', function () {
			var fr = wp.media({ title: 'SKYWARN emblem', library: { type: 'image' }, multiple: false });
			fr.on('select', function () {
				var a = fr.state().get('selection').first().toJSON();
				$('[data-swa-logo]').value = a.url;
				$('[data-swa-logoprev]').src = a.url;
			});
			fr.open();
		});
	}
})();
