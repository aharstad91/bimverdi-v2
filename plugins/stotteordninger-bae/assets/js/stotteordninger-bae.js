/* Støtteordninger BAE – frontend logikk (flervalg-filtrering, søk, sortering). Ingen avhengigheter. */
(function () {
	'use strict';

	function ready(fn) {
		if (document.readyState !== 'loading') {
			fn();
		} else {
			document.addEventListener('DOMContentLoaded', fn);
		}
	}

	function escapeHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function escapeAttr(url) {
		var s = String(url == null ? '' : url).trim();
		if (!/^https?:\/\//i.test(s)) {
			return '#';
		}
		return escapeHtml(s);
	}

	ready(function () {
		var app = document.getElementById('stottebae-app');
		if (!app || typeof STOTTEBAE_DATA === 'undefined') {
			return;
		}

		var data = (STOTTEBAE_DATA.ordninger || []).slice();
		var loggedIn = !!STOTTEBAE_DATA.loggedIn;
		var loginUrl = STOTTEBAE_DATA.loginUrl || '#';
		var tbody = document.getElementById('stottebae-tbody');
		var emptyEl = document.getElementById('stottebae-empty');
		var countEl = document.getElementById('stottebae-count');
		var fSok = document.getElementById('stottebae-sok');
		var resetBtn = document.getElementById('stottebae-reset');
		var table = document.getElementById('stottebae-table');

		var groups = {
			omrade: app.querySelector('.stottebae-group[data-group="omrade"]'),
			tema: app.querySelector('.stottebae-group[data-group="tema"]'),
			status: app.querySelector('.stottebae-group[data-group="status"]')
		};

		function boxes(group) {
			return group ? Array.prototype.slice.call(group.querySelectorAll('input[type="checkbox"]')) : [];
		}
		function checkedValues(group) {
			return boxes(group).filter(function (c) { return c.checked; }).map(function (c) { return c.value; });
		}
		function preselect(group, val) {
			if (!group || !val) { return; }
			boxes(group).forEach(function (c) { if (c.value === val) { c.checked = true; } });
		}

		preselect(groups.omrade, STOTTEBAE_DATA.preOmrade);
		preselect(groups.tema, STOTTEBAE_DATA.preTema);

		var sortKey = 'fristSort';
		var sortDir = 1;

		var statusLabel = {
			open: 'Åpen / kommende',
			lopende: 'Løpende',
			passert: 'Frist passert (gjentas)'
		};

		function tema(d) { return Array.isArray(d.tema) ? d.tema : []; }

		function render() {
			var oSel = checkedValues(groups.omrade);
			var tSel = checkedValues(groups.tema);
			var sSel = checkedValues(groups.status);
			var q = fSok ? fSok.value.trim().toLowerCase() : '';

			var rows = data.filter(function (d) {
				if (oSel.length && oSel.indexOf(d.omrade) === -1) { return false; }
				if (sSel.length && sSel.indexOf(d.status) === -1) { return false; }
				if (tSel.length) {
					var hit = tema(d).some(function (x) { return tSel.indexOf(x) !== -1; });
					if (!hit) { return false; }
				}
				if (q) {
					var hay = (d.navn + ' ' + d.utlyser + ' ' + d.beskrivelse + ' ' + d.sokere + ' ' + tema(d).join(' ')).toLowerCase();
					if (hay.indexOf(q) === -1) { return false; }
				}
				return true;
			});

			rows.sort(function (a, b) {
				var va = a[sortKey];
				var vb = b[sortKey];
				if (sortKey === 'beskrivelse' || sortKey === 'navn' || sortKey === 'omrade' || sortKey === 'sokere') {
					return String(va).localeCompare(String(vb), 'no') * sortDir;
				}
				return ((Number(va) || 0) - (Number(vb) || 0)) * sortDir;
			});

			var html = '';
			rows.forEach(function (d) {
				var chips = tema(d).map(function (x) {
					return '<span class="stottebae-chip">' + escapeHtml(x) + '</span>';
				}).join('');
				var omr = escapeHtml(d.omrade);
				var st = (d.status || '').replace(/[^a-z]/g, '');
				var navnHtml, lockedHtml = '';
				if (loggedIn && d.lenke) {
					navnHtml = '<div class="stottebae-navn"><a href="' + escapeAttr(d.lenke) + '" target="_blank" rel="noopener noreferrer">' + escapeHtml(d.navn) + '</a></div>';
				} else {
					navnHtml = '<div class="stottebae-navn">' + escapeHtml(d.navn) + '</div>';
					lockedHtml = '<div class="stottebae-locked"><a href="' + escapeAttr(loginUrl) + '">\uD83D\uDD12 Logg inn for \u00e5 se utlysning</a></div>';
				}
				html += '<tr>' +
						'<td data-label="Virkemiddel">' +
							navnHtml +
							'<div class="stottebae-utlyser">' + escapeHtml(d.utlyser) + '</div>' +
							lockedHtml +
							'<div class="stottebae-chips">' + chips + '</div>' +
						'</td>' +
						'<td data-label="Område"><span class="stottebae-badge omr-' + omr + '">' + omr + '</span></td>' +
						'<td data-label="Tema" class="stottebae-desc">' + escapeHtml(d.beskrivelse) + '</td>' +
						'<td data-label="Ramme" class="stottebae-belop">' + escapeHtml(d.belop) + '</td>' +
						'<td data-label="Frist">' +
							'<div class="stottebae-frist">' + escapeHtml(d.frist) + '</div>' +
							'<div class="stottebae-status ' + st + '">' + escapeHtml(statusLabel[d.status] || '') + '</div>' +
						'</td>' +
						'<td data-label="Hvem kan søke" class="stottebae-sokere">' + escapeHtml(d.sokere) + '</td>' +
					'</tr>';
			});
			tbody.innerHTML = html;

			if (countEl) {
				countEl.textContent = rows.length + ' av ' + data.length + ' ordninger';
			}
			if (emptyEl) {
				emptyEl.style.display = rows.length ? 'none' : 'block';
			}
		}

		if (table) {
			var headers = table.querySelectorAll('thead th');
			Array.prototype.forEach.call(headers, function (th) {
				th.addEventListener('click', function () {
					var key = th.getAttribute('data-key');
					if (!key) { return; }
					if (sortKey === key) { sortDir *= -1; } else { sortKey = key; sortDir = 1; }
					render();
				});
			});
		}

		Object.keys(groups).forEach(function (k) {
			if (groups[k]) { groups[k].addEventListener('change', render); }
		});
		if (fSok) { fSok.addEventListener('input', render); }

		if (resetBtn) {
			resetBtn.addEventListener('click', function () {
				Object.keys(groups).forEach(function (k) {
					boxes(groups[k]).forEach(function (c) { c.checked = false; });
				});
				if (fSok) { fSok.value = ''; }
				render();
			});
		}

		render();
	});
})();
