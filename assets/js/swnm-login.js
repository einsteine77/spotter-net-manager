/* Spotter Net Manager sign-in page: show/hide password. */
(function () {
	'use strict';
	var b = document.querySelector('[data-swnm-showpw]');
	var p = document.getElementById('sw-pwd');
	if (!b || !p) { return; }
	b.addEventListener('click', function () {
		var show = p.type === 'password';
		p.type = show ? 'text' : 'password';
		b.textContent = show ? 'Hide' : 'Show';
		b.setAttribute('aria-pressed', show ? 'true' : 'false');
	});
})();
