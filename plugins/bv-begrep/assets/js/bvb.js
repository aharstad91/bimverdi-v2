/* BV-begrep – hjelpeboble, søk/filter i listen og «Kopier lenke». */
(function () {
	'use strict';
	var pop, aktiv, timer;
	var beroring = window.matchMedia && window.matchMedia('(hover: none)').matches;

	function lagPop() {
		pop = document.createElement('div');
		pop.className = 'bvb-pop';
		pop.id = 'bvb-pop';
		pop.setAttribute('role', 'tooltip');
		pop.hidden = true;
		document.body.appendChild(pop);
		pop.addEventListener('mouseenter', function () { clearTimeout(timer); });
		pop.addEventListener('mouseleave', skjulSnart);
	}

	function vis(a) {
		if (!pop) { lagPop(); }
		clearTimeout(timer);
		if (aktiv && aktiv !== a) { aktiv.removeAttribute('aria-describedby'); }
		aktiv = a;
		pop.innerHTML = '';
		var h = document.createElement('strong');
		h.className = 'bvb-pop-tittel';
		h.textContent = a.textContent;
		var p = document.createElement('p');
		p.textContent = a.getAttribute('data-bvb-tip');
		var l = document.createElement('a');
		l.href = a.href;
		l.className = 'bvb-pop-lenke';
		l.textContent = 'Les mer om ' + a.textContent + ' →';
		pop.appendChild(h); pop.appendChild(p); pop.appendChild(l);
		if (beroring) {
			var x = document.createElement('button');
			x.type = 'button'; x.className = 'bvb-pop-lukk'; x.setAttribute('aria-label', 'Lukk'); x.textContent = '×';
			x.addEventListener('click', skjul);
			pop.appendChild(x);
		}
		pop.hidden = false;
		a.setAttribute('aria-describedby', 'bvb-pop');

		var r = a.getBoundingClientRect();
		var bredde = document.documentElement.clientWidth;
		var w = pop.offsetWidth, hgt = pop.offsetHeight;
		var left = Math.min(Math.max(8, r.left), bredde - w - 8);
		var top = r.bottom + 8;
		if (top + hgt > window.innerHeight - 8 && r.top - hgt - 8 > 0) { top = r.top - hgt - 8; }
		pop.style.left = (left + window.scrollX) + 'px';
		pop.style.top = (top + window.scrollY) + 'px';
	}

	function skjul() {
		clearTimeout(timer);
		if (pop) { pop.hidden = true; }
		if (aktiv) { aktiv.removeAttribute('aria-describedby'); }
		aktiv = null;
	}
	function skjulSnart() { clearTimeout(timer); timer = setTimeout(skjul, 300); }

	function term(el) { return el && el.closest ? el.closest('a.bvb-term[data-bvb-tip]') : null; }

	document.addEventListener('mouseover', function (e) { var a = term(e.target); if (a && !beroring) { vis(a); } });
	document.addEventListener('mouseout', function (e) { if (term(e.target)) { skjulSnart(); } });
	document.addEventListener('focusin', function (e) {
		var a = term(e.target);
		if (a) { vis(a); } else if (pop && !pop.contains(e.target)) { skjulSnart(); }
	});
	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && aktiv) { var a = aktiv; skjul(); a.focus(); } });

	document.addEventListener('click', function (e) {
		// Mobil: første trykk viser forklaringen, «Les mer» åpner siden.
		var a = term(e.target);
		if (a && beroring && aktiv !== a) { e.preventDefault(); vis(a); return; }
		if (pop && !pop.hidden && !pop.contains(e.target) && !a) { skjul(); }

		// Kopier lenke
		var k = e.target.closest ? e.target.closest('[data-bvb-kopier]') : null;
		if (k) {
			var url = k.getAttribute('data-bvb-kopier'), tekst = k.textContent;
			var ferdig = function () { k.textContent = 'Lenke kopiert ✓'; setTimeout(function () { k.textContent = tekst; }, 2000); };
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(url).then(ferdig, function () { window.prompt('Kopier lenken:', url); });
			} else { window.prompt('Kopier lenken:', url); }
		}
	});
	window.addEventListener('scroll', function () { if (aktiv && !beroring) { skjul(); } }, { passive: true });

	// Søk og kategorifilter i begrepslisten
	document.querySelectorAll('.bvb-liste').forEach(function (liste) {
		var inp = liste.querySelector('[data-bvb-sok]');
		var chips = liste.querySelectorAll('[data-bvb-kat-knapp]');
		var rader = liste.querySelectorAll('.bvb-rad');
		var antall = liste.querySelector('.bvb-antall');
		var tom = liste.querySelector('.bvb-ingen-treff');
		var kat = liste.getAttribute('data-bvb-start') || '';
		var total = rader.length;

		function oppdater() {
			var q = inp ? inp.value.trim().toLowerCase() : '';
			var n = 0;
			rader.forEach(function (r) {
				var ok = (!q || r.getAttribute('data-bvb-tekst').indexOf(q) !== -1) &&
					(!kat || (' ' + r.getAttribute('data-bvb-kat') + ' ').indexOf(' ' + kat + ' ') !== -1);
				r.hidden = !ok;
				if (ok) { n++; }
			});
			liste.querySelectorAll('.bvb-gruppe').forEach(function (g) {
				var synlig = !!g.querySelector('.bvb-rad:not([hidden])');
				g.hidden = !synlig;
				var b = liste.querySelector('.bvb-bokstaver [data-bvb-bokstav="' + g.getAttribute('data-bvb-bokstav') + '"]');
				if (b) { b.hidden = !synlig; }
			});
			chips.forEach(function (c) { c.setAttribute('aria-pressed', c.getAttribute('data-bvb-kat-knapp') === kat ? 'true' : 'false'); });
			if (antall) { antall.textContent = n === total ? total + ' begrep' : 'Viser ' + n + ' av ' + total + ' begrep'; }
			if (tom) { tom.hidden = n > 0; }
		}

		if (inp) { inp.addEventListener('input', oppdater); }
		chips.forEach(function (c) { c.addEventListener('click', function () { kat = c.getAttribute('data-bvb-kat-knapp'); oppdater(); }); });
		var null_ = liste.querySelector('[data-bvb-nullstill]');
		if (null_) { null_.addEventListener('click', function () { if (inp) { inp.value = ''; } kat = ''; oppdater(); if (inp) { inp.focus(); } }); }
		oppdater();
	});
})();
