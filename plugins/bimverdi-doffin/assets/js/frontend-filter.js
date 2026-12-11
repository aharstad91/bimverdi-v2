/**
 * Frontend filter-UI + paginering for BIMverdi Doffin-blokken.
 *
 * Aktiveres når blokken har data-bvd-filter="on" (full filter) ELLER
 * data-bvd-pagination="on" (kun «Vis flere»-knapp).
 */
(function () {
	'use strict';

	function escHtml(s) {
		if (s === null || s === undefined) return '';
		return String(s).replace(/[&<>"']/g, function (c) {
			return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]);
		});
	}

	function fmtDate(s) {
		if (!s) return '';
		var d = new Date(s);
		if (isNaN(d.getTime())) return escHtml(s);
		return d.toLocaleDateString('nb-NO', { year: 'numeric', month: '2-digit', day: '2-digit' });
	}

	function init(root) {
		var cfg;
		try {
			cfg = JSON.parse(root.getAttribute('data-config') || '{}');
		} catch (e) {
			return;
		}

		var i18n = cfg.i18n || {};
		var show = cfg.show || {};
		var resultsEl = root.querySelector('.bvd-results');
		if (!resultsEl) return;

		var bar = root.querySelector('.bvd-filterbar');
		var hasFilterBar = !!bar;

		var vedleggsokBase = (cfg.vedleggsokUrlBase || 'https://www.doffin.no/search');

		// Tilstand som alltid trengs (paginering)
		var currentPage = 1;
		var currentParams = null;
		var totalHits = (cfg.initialTotal | 0);
		var loadedCount = (cfg.initialCount | 0);

		// Filter-input-refs (kun satt når filter-bar finnes)
		var searchInput = null, vedleggsokLink = null, cpvBox = null, fylkerBox = null;

		function fetchJSON(url) {
			return fetch(url, {
				credentials: 'same-origin',
				headers: { 'X-WP-Nonce': cfg.nonce }
			}).then(function (r) {
				if (!r.ok) throw new Error('HTTP ' + r.status);
				return r.json();
			});
		}

		function buildCheckboxList(container, items, preselected) {
			container.innerHTML = '';
			Object.keys(items).forEach(function (key) {
				var label = document.createElement('label');
				var cb = document.createElement('input');
				cb.type = 'checkbox';
				cb.value = key;
				if (preselected.indexOf(key) !== -1) cb.checked = true;
				label.appendChild(cb);
				label.appendChild(document.createTextNode(' ' + items[key]));
				container.appendChild(label);
			});
		}

		function buildCpvGroupCheckboxes(container, groups) {
			container.innerHTML = '';
			Object.keys(groups).forEach(function (division) {
				var group = groups[division];
				var label = document.createElement('label');
				var cb = document.createElement('input');
				cb.type = 'checkbox';
				cb.value = division;
				cb.setAttribute('data-codes', (group.codes || []).join(','));
				cb.checked = true;
				label.appendChild(cb);
				label.appendChild(document.createTextNode(' ' + division + ' - ' + group.label));
				container.appendChild(label);
			});
		}

		function selectedValues(container) {
			if (!container) return [];
			var out = [];
			Array.prototype.slice
				.call(container.querySelectorAll('input[type=checkbox]:checked'))
				.filter(function (cb) { return !cb.classList.contains('bvd-fylke-all'); })
				.forEach(function (cb) {
					var dataCodes = cb.getAttribute('data-codes');
					if (dataCodes) {
						dataCodes.split(',').forEach(function (c) { if (c) out.push(c); });
					} else {
						out.push(cb.value);
					}
				});
			return out;
		}

		function cpvLabelFor(code) {
			var labels = cfg.cpvLabels || {};
			code = String(code);
			if (labels[code]) return labels[code];
			var current = code;
			for (var i = 0; i < 8; i++) {
				var next = current.replace(/[1-9](0*)$/, '0$1');
				if (next === current || next === '00000000') break;
				current = next;
				if (labels[current]) return labels[current] + ' (overordnet)';
			}
			return '';
		}

		function renderItemHtml(n) {
			var title = escHtml(n.title || '');
			var html = '<li class="bimverdi-doffin-item">';
			html += n.url
				? '<a class="bimverdi-doffin-title" href="' + escHtml(n.url) + '" target="_blank" rel="noopener">' + title + '</a>'
				: '<span class="bimverdi-doffin-title">' + title + '</span>';
			var meta = '';
			if (show.buyer && n.buyer)         meta += '<span class="bimverdi-doffin-buyer">' + escHtml(n.buyer) + '</span> ';
			if (show.published && n.published) meta += '<span class="bimverdi-doffin-published">' + escHtml(i18n.published || 'Publisert') + ': ' + fmtDate(n.published) + '</span> ';
			if (show.deadline && n.deadline)   meta += '<span class="bimverdi-doffin-deadline">' + escHtml(i18n.deadline || 'Frist') + ': ' + fmtDate(n.deadline) + '</span> ';
			if (n.location)                    meta += '<span class="bimverdi-doffin-location">' + escHtml(n.location) + '</span>';
			html += '<div class="bimverdi-doffin-meta">' + meta + '</div>';
			var vUrl = n.url ? n.url : vedleggsokBase + '?searchString=' + encodeURIComponent(n.title || '');
			html += '<div class="bimverdi-doffin-actions"><a class="bimverdi-doffin-vedleggsok" href="' + escHtml(vUrl) + '" target="_blank" rel="noopener">' + escHtml(i18n.itemVedleggsokLabel || 'Se vedlegg paa Doffin') + ' &rarr;</a></div>';
			if (show.description && n.description) {
				var desc = String(n.description).replace(/<[^>]+>/g, '');
				if (desc.length > 240) desc = desc.slice(0, 240) + '…';
				html += '<p class="bimverdi-doffin-description">' + escHtml(desc) + '</p>';
			}
			if (show.cpv && n.cpv && n.cpv.length) {
				html += '<ul class="bimverdi-doffin-cpv">';
				n.cpv.forEach(function (c) {
					var lbl = cpvLabelFor(c);
					html += '<li><code>' + escHtml(c) + '</code>';
					if (lbl) html += ' &mdash; ' + escHtml(lbl);
					html += '</li>';
				});
				html += '</ul>';
			}
			html += '</li>';
			return html;
		}

		function renderReplace(items) {
			if (!items || items.length === 0) {
				resultsEl.innerHTML = '<p class="bimverdi-doffin-empty">' + escHtml(i18n.empty || 'Ingen treff.') + '</p>';
				return;
			}
			var html = '<ul class="bimverdi-doffin-list">';
			items.forEach(function (n) { html += renderItemHtml(n); });
			html += '</ul>';
			resultsEl.innerHTML = html;
		}

		function renderAppend(items) {
			var listEl = resultsEl.querySelector('.bimverdi-doffin-list');
			if (!listEl) {
				resultsEl.innerHTML = '<ul class="bimverdi-doffin-list"></ul>';
				listEl = resultsEl.querySelector('.bimverdi-doffin-list');
			}
			items.forEach(function (n) {
				var tmp = document.createElement('div');
				tmp.innerHTML = renderItemHtml(n);
				while (tmp.firstChild) listEl.appendChild(tmp.firstChild);
			});
		}

		function renderLoadMoreButton() {
			var existing = resultsEl.querySelector('.bvd-load-more-wrap');
			if (existing) existing.parentNode.removeChild(existing);
			var perPageCfg = cfg.perPage || 10;
			var maybeMore = (loadedCount > 0 && loadedCount % perPageCfg === 0 && loadedCount >= perPageCfg);
			if (loadedCount < totalHits || maybeMore) {
				var wrap = document.createElement('div');
				wrap.className = 'bvd-load-more-wrap';
				var btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'bvd-load-more';
				var remaining = totalHits - loadedCount;
				var perPage = cfg.perPage || 10;
				var next = Math.min(perPage, remaining);
				if (loadedCount < totalHits) {
					btn.textContent = (i18n.loadMore || 'Vis flere utlysninger') + ' (' + next + ' av ' + totalHits + ')';
				} else {
					btn.textContent = (i18n.loadMore || 'Vis flere utlysninger');
				}
				btn.addEventListener('click', function () {
					btn.disabled = true;
					btn.textContent = i18n.loadingMore || 'Henter flere...';
					currentPage += 1;
					load(currentParams || initialParams(), true);
				});
				wrap.appendChild(btn);
				resultsEl.appendChild(wrap);
			}
		}

		function initialParams() {
			return {
				cpv: selectedValues(cpvBox),
				nuts: selectedValues(fylkerBox),
				search: searchInput ? searchInput.value : ''
			};
		}

		function load(params, append) {
			params = params || {};
			currentParams = params;
			if (!append) {
				currentPage = 1;
				loadedCount = 0;
				resultsEl.innerHTML = '<p class="bvd-loading">' + escHtml(i18n.loading || 'Laster…') + '</p>';
			}
			var q = new URLSearchParams();
			if (params.cpv && params.cpv.length)   q.set('cpv', params.cpv.join(','));
			if (params.nuts && params.nuts.length) q.set('nuts', params.nuts.join(','));
			if (params.search) q.set('search', params.search);
			q.set('per_page', cfg.perPage || 25);
			q.set('page', currentPage);
			fetchJSON(cfg.restNotices + '?' + q.toString())
				.then(function (data) {
					var items = data.items || [];
					if (append) {
						renderAppend(items);
					} else {
						renderReplace(items);
					}
					loadedCount += items.length;
					var reported = (data.total | 0);
					totalHits = Math.max(reported, loadedCount);
					// Heuristikk: hvis denne siden ga fewer enn per_page items, er vi ferdige
					if (items.length < (cfg.perPage || 10)) {
						totalHits = loadedCount;
					}
					renderLoadMoreButton();
				})
				.catch(function () {
					resultsEl.innerHTML = '<p class="bvd-error">' + escHtml(i18n.error || 'Feil.') + '</p>';
				});
		}

		// =====================================================================
		// Filter-bar (kun når «Aktiver brukerfilter» er på)
		// =====================================================================
		if (hasFilterBar) {
			bar.innerHTML =
				'<div class="bvd-filter bvd-filter--search">' +
					'<label class="bvd-filter__label">' + escHtml(i18n.searchLabel || 'Søk') + '</label>' +
					'<input type="search" class="bvd-filter__search" placeholder="' + escHtml(i18n.searchPlaceholder || '') + '" />' +
					'<small class="bvd-filter__hint">' +
						escHtml(i18n.searchHintBefore || 'Bruk') + ' ' +
						'<a class="bvd-vedleggsok" href="' + escHtml(vedleggsokBase) + '" target="_blank" rel="noopener">' + escHtml(i18n.vedleggsokLabel || 'Vedleggsøk på Doffin') + '</a> ' +
						escHtml(i18n.searchHintAfter || 'dersom du vil søke i underliggende dokumenter') +
					'</small>' +
				'</div>' +
				'<div class="bvd-filter bvd-filter--cpv-wrap">' +
					'<label class="bvd-filter__label">' + escHtml(i18n.filterCpv || 'CPV') + '</label>' +
					'<div class="bvd-filter__options bvd-filter__cpv"></div>' +
				'</div>' +
				'<div class="bvd-filter bvd-filter--fylker-wrap">' +
					'<label class="bvd-filter__label">' + escHtml(i18n.filterFylker || 'Fylker') + '</label>' +
					'<div class="bvd-filter__options bvd-filter__fylker"></div>' +
				'</div>' +
				'<div class="bvd-filter__actions">' +
					'<button type="button" class="bvd-apply">' + escHtml(i18n.apply || 'Bruk filter') + '</button>' +
					'<button type="button" class="bvd-reset">' + escHtml(i18n.reset || 'Reset') + '</button>' +
				'</div>';

			searchInput = bar.querySelector('.bvd-filter__search');
			vedleggsokLink = bar.querySelector('.bvd-vedleggsok');
			cpvBox = bar.querySelector('.bvd-filter__cpv');
			fylkerBox = bar.querySelector('.bvd-filter__fylker');

			function updateVedleggsokLink() {
				var q = searchInput.value.trim();
				vedleggsokLink.href = q
					? vedleggsokBase + '?searchString=' + encodeURIComponent(q)
					: vedleggsokBase;
			}
			searchInput.addEventListener('input', updateVedleggsokLink);

			fetchJSON(cfg.restOptions).then(function (opts) {
				if (opts.cpv_groups && Object.keys(opts.cpv_groups).length) {
					buildCpvGroupCheckboxes(cpvBox, opts.cpv_groups);
				} else {
					var activeCpv = Object.keys(opts.cpv || {});
					buildCheckboxList(cpvBox, opts.cpv || {}, activeCpv);
				}
				buildCheckboxList(fylkerBox, opts.fylker || {}, opts.user_fylker || []);

				// «Alle fylker»-checkbox
				var allLabel = document.createElement('label');
				allLabel.className = 'bvd-fylke-all-label';
				var allCb = document.createElement('input');
				allCb.type = 'checkbox';
				allCb.className = 'bvd-fylke-all';
				allCb.checked = !(opts.user_fylker && opts.user_fylker.length);
				allLabel.appendChild(allCb);
				allLabel.appendChild(document.createTextNode(' ' + (i18n.allFylker || 'Alle fylker')));
				fylkerBox.insertBefore(allLabel, fylkerBox.firstChild);

				function syncFylkeAllFromChildren() {
					var individuals = fylkerBox.querySelectorAll('input[type=checkbox]:not(.bvd-fylke-all)');
					var anyChecked = Array.prototype.some.call(individuals, function (c) { return c.checked; });
					allCb.checked = !anyChecked;
				}
				allCb.addEventListener('change', function () {
					if (allCb.checked) {
						fylkerBox.querySelectorAll('input[type=checkbox]:not(.bvd-fylke-all)').forEach(function (c) { c.checked = false; });
					}
				});
				fylkerBox.addEventListener('change', function (ev) {
					if (ev.target.matches('input[type=checkbox]:not(.bvd-fylke-all)')) {
						syncFylkeAllFromChildren();
					}
				});

				bar.hidden = false;
				currentParams = initialParams();
				renderLoadMoreButton();
			}).catch(function () {
				bar.hidden = true;
				renderLoadMoreButton();
			});

			searchInput.addEventListener('keydown', function (ev) {
				if (ev.key === 'Enter') {
					ev.preventDefault();
					load(initialParams(), false);
				}
			});

			bar.addEventListener('click', function (ev) {
				if (ev.target.matches('.bvd-apply')) {
					load(initialParams(), false);
				} else if (ev.target.matches('.bvd-reset')) {
					cpvBox.querySelectorAll('input').forEach(function (cb) { cb.checked = true; });
					fylkerBox.querySelectorAll('input').forEach(function (cb) { cb.checked = false; });
					var allCbReset = fylkerBox.querySelector('.bvd-fylke-all');
					if (allCbReset) allCbReset.checked = true;
					searchInput.value = '';
					load({ cpv: selectedValues(cpvBox), nuts: [], search: '' }, false);
				}
			});
		} else {
			// Ingen filter-bar — bare paginering. Render «Vis flere»-knapp basert på server-rendret state.
			renderLoadMoreButton();
		}
	}

	document.addEventListener('DOMContentLoaded', function () {
		document.querySelectorAll('[data-bvd-filter="on"], [data-bvd-pagination="on"]').forEach(init);
	});
})();
