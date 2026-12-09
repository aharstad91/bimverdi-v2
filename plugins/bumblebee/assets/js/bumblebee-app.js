/* Bumblebee – fullskjerm chat. Ingen avhengigheter. */
(function () {
	'use strict';

	var CFG = window.BBEE_APP;
	if (!CFG || !CFG.loggedIn) {
		return;
	}
	var T = CFG.i18n || {};

	var app = document.getElementById('bbee-app');
	var scroll = document.getElementById('bbee-scroll');
	var thread = document.getElementById('bbee-thread');
	var form = document.getElementById('bbee-form');
	var input = document.getElementById('bbee-input');
	var send = document.getElementById('bbee-send');
	var newBtn = document.getElementById('bbee-new');
	var suggestions = document.getElementById('bbee-suggestions');
	var greeting = document.getElementById('bbee-greeting');
	var navList = document.getElementById('bbee-nav-list');
	var navEmpty = document.getElementById('bbee-nav-empty');
	var navToggle = document.getElementById('bbee-nav-toggle');
	var navClose = document.getElementById('bbee-nav-close');
	var scrim = document.getElementById('bbee-nav-scrim');

	var URL_PARAM = 'samtale';
	var NAV_KEY = 'bbee-nav-lukket';
	var narrow = window.matchMedia('(max-width: 900px)');

	/*
	 * Samtalen som vises. 0 = ny samtale som ikke er lagret ennå.
	 * Serveren lagrer spørsmål og svar og lager historikken til svarmodellen.
	 */
	var conversationId = 0;
	var conversations = []; // {id, title, updated} til sidepanelet
	/* Øker når brukeren bytter samtale. Et svar som kommer etter et bytte, vises ikke i feil samtale. */
	var view = 0;
	var busy = false;
	var loading = false; // en lagret samtale hentes
	/* Samtalen ble slettet i en annen fane. Neste spørsmål tømmer visningen og starter en ny samtale. */
	var detached = false;


	var ICONS = {
		copy: '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><rect width="14" height="14" x="8" y="8" rx="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>',
		check: '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
		up: '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"/></svg>',
		down: '<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path d="M17 14V2"/><path d="M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H20a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.88Z"/></svg>',
		trash: '<svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>'
	};

	/* ---------- Oppstart ---------- */

	if (greeting && CFG.firstName) {
		greeting.textContent = 'Hva lurer du på, ' + CFG.firstName + '?';
	}

	(CFG.suggestions || []).forEach(function (q) {
		var b = document.createElement('button');
		b.type = 'button';
		b.className = 'bbee-suggestion';
		b.textContent = q;
		b.addEventListener('click', function () { ask(q); });
		suggestions.appendChild(b);
	});

	// Samtaler lagret i fanen før historikken kom, brukes ikke lenger.
	try { window.sessionStorage.removeItem('bbee-app-samtale'); } catch (e) { /* valgfritt */ }

	setupNav();
	loadList();
	var startId = idFromUrl();
	if (startId) {
		openConversation(startId, false);
	} else {
		setEmpty(true);
	}
	autosize();
	input.focus();

	// Tilbake og fram i nettleseren bytter samtale.
	window.addEventListener('popstate', function () {
		var id = idFromUrl();
		if (id) {
			openConversation(id, false);
		} else {
			reset(false);
		}
	});

	input.addEventListener('input', function () {
		autosize();
		updateSend();
	});

	input.addEventListener('keydown', function (e) {
		if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
			e.preventDefault();
			form.requestSubmit ? form.requestSubmit() : submit();
		}
	});

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		submit();
	});

	if (newBtn) {
		newBtn.addEventListener('click', function () { reset(true); });
	}

	/* ---------- Samtale ---------- */

	function submit() {
		var text = input.value.trim();
		if (!text || busy) {
			return;
		}
		input.value = '';
		autosize();
		ask(text);
	}

	function ask(text) {
		if (busy) {
			return;
		}
		if (detached) {
			detached = false;
			thread.innerHTML = '';
		}
		setEmpty(false);
		addUser(text);

		setBusy(true);
		var askedId = conversationId;
		var thinking = addThinking();
		var myView = view;

		api(CFG.restUrl, 'POST', { message: text, conversation_id: conversationId, nonce: CFG.nonce })
			.then(function (r) {
				if (myView !== view) {
					// Brukeren byttet samtale mens svaret ble laget. Svaret er lagret, og listen oppdateres.
					loadList();
					// Er samtalen åpnet igjen i mellomtiden, mangler svaret i visningen. Hent den på nytt.
					var savedId = r.data && r.data.conversation_id ? parseInt(r.data.conversation_id, 10) : 0;
					// Ikke hvis brukeren allerede har stilt et nytt spørsmål i den.
					if (savedId && savedId === conversationId && (!busy || loading)) {
						openConversation(savedId, false);
					}
					return;
				}
				remove(thinking);
				if (!r.ok) {
					var msg = (r.data && r.data.message) ? r.data.message : T.error;
					addError(msg);
					if (r.data && r.data.code === 'bbee_conversation_not_found') {
						detach();
					}
					return;
				}
				var d = r.data || {};
				addBot(d.answer ? String(d.answer) : '', d.sources || [], d.log_id || '', {
					groups: d.resource_groups || [],
					standards: d.standard_links || []
				});
				if (askedId && !d.conversation_id) {
					// Svaret ble ikke lagret: samtalen ble slettet i en annen fane mens svaret ble laget.
					addError(T.deletedElsewhere);
					detach();
					return;
				}
				if (d.conversation_id && !conversationId) {
					conversationId = parseInt(d.conversation_id, 10) || 0;
					setUrl(conversationId, false);
				}
				loadList();
			})
			.catch(function () {
				if (myView !== view) {
					return;
				}
				remove(thinking);
				addError(T.error);
			})
			.then(function () {
				if (myView !== view) {
					return;
				}
				setBusy(false);
				input.focus();
			});
	}

	/* Samtalen finnes ikke lenger. Neste spørsmål starter en ny samtale i en tom visning. */
	function detach() {
		conversationId = 0;
		detached = true;
		setUrl(0, false);
		loadList();
	}

	/* Tøm visningen før en annen samtale vises. Svar som er på vei, vises ikke. */
	function clearView() {
		view++;
		detached = false;
		thread.innerHTML = '';
		thread.classList.remove('is-loading');
		loading = false;
		setBusy(false);
	}

	/* Ny, tom samtale. push = legg et nytt steg i nettleserhistorikken. */
	function reset(push) {
		clearView();
		conversationId = 0;
		if (push) {
			setUrl(0, true);
		}
		markActive();
		setEmpty(true);
		input.value = '';
		autosize();
		updateSend();
		closeNavIfNarrow();
		input.focus();
	}

	/* Åpne en lagret samtale. */
	function openConversation(id, push) {
		clearView();
		conversationId = id;
		if (push) {
			setUrl(id, true);
		}
		markActive();
		setEmpty(false);
		closeNavIfNarrow();
		thread.classList.add('is-loading');
		// Ingen nye spørsmål før de gamle meldingene vises. Ellers havner de i feil rekkefølge.
		loading = true;
		setBusy(true);
		var myView = view;

		api(CFG.conversationsUrl + '/' + id, 'GET')
			.then(function (r) {
				if (myView !== view) {
					return;
				}
				thread.classList.remove('is-loading');
				loading = false;
				setBusy(false);
				if (!r.ok) {
					conversationId = 0;
					setUrl(0, false);
					markActive();
					addError((r.data && r.data.message) ? r.data.message : (T.loadError || T.error));
					return;
				}
				(r.data.turns || []).forEach(function (t) {
					if (t.kind === 'user') {
						addUser(t.text);
					} else {
						addBot(t.text, t.sources || [], t.logId || '', { groups: t.groups || [], standards: t.standards || [] });
					}
				});
				if (!(r.data.turns || []).length) {
					setEmpty(true);
				}
				if (scroll) {
					scroll.scrollTop = scroll.scrollHeight;
				}
			})
			.catch(function () {
				if (myView !== view) {
					return;
				}
				thread.classList.remove('is-loading');
				loading = false;
				setBusy(false);
				addError(T.loadError || T.error);
			});
	}

	/* ---------- Sidepanel med tidligere samtaler ---------- */

	function setupNav() {
		if (!navToggle) {
			return;
		}
		try {
			if (window.localStorage.getItem(NAV_KEY) === '1') {
				app.classList.add('is-nav-closed');
			}
		} catch (e) { /* valgfritt */ }
		updateNavToggle();

		navToggle.addEventListener('click', function () {
			if (narrow.matches) {
				setNavOpen(!app.classList.contains('is-nav-open'));
				return;
			}
			var closed = app.classList.toggle('is-nav-closed');
			try { window.localStorage.setItem(NAV_KEY, closed ? '1' : '0'); } catch (e) { /* valgfritt */ }
			updateNavToggle();
		});
		if (navClose) {
			navClose.addEventListener('click', function () { setNavOpen(false); navToggle.focus(); });
		}
		if (scrim) {
			scrim.addEventListener('click', function () { setNavOpen(false); });
		}
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && app.classList.contains('is-nav-open')) {
				setNavOpen(false);
				navToggle.focus();
			}
		});
		var onChange = function () {
			app.classList.remove('is-nav-open');
			updateNavToggle();
		};
		if (narrow.addEventListener) {
			narrow.addEventListener('change', onChange);
		} else if (narrow.addListener) {
			narrow.addListener(onChange);
		}
	}

	function setNavOpen(open) {
		app.classList.toggle('is-nav-open', open);
		updateNavToggle();
		if (open) {
			// Chrome flytter ikke fokus inn i panelet mens det glir inn (0,2 s). Vent til det er på plass.
			window.setTimeout(function () {
				if (!app.classList.contains('is-nav-open')) {
					return;
				}
				var first = navList.querySelector('.bbee-nav__link');
				(first || navClose).focus();
			}, 250);
		}
	}

	function closeNavIfNarrow() {
		if (narrow.matches && app.classList.contains('is-nav-open')) {
			setNavOpen(false);
		}
	}

	function updateNavToggle() {
		if (!navToggle) {
			return;
		}
		var visible = narrow.matches ? app.classList.contains('is-nav-open') : !app.classList.contains('is-nav-closed');
		navToggle.setAttribute('aria-expanded', visible ? 'true' : 'false');
		var label = visible ? (T.hideNav || 'Skjul samtalelisten') : (T.showNav || 'Vis samtalelisten');
		navToggle.setAttribute('aria-label', label);
		navToggle.title = label;
	}

	function loadList() {
		if (!navList) {
			return;
		}
		api(CFG.conversationsUrl, 'GET').then(function (r) {
			if (r.ok && r.data && r.data.conversations) {
				conversations = r.data.conversations;
				renderList();
			}
		}).catch(function () { /* listen er valgfri */ });
	}

	/* Samtalene gruppert etter dato, nyeste først. */
	function renderList() {
		navList.innerHTML = '';
		navEmpty.hidden = conversations.length > 0;

		var groups = [];
		var byLabel = {};
		conversations.forEach(function (c) {
			var label = dateGroup(c.updated);
			if (!byLabel[label]) {
				byLabel[label] = [];
				groups.push(label);
			}
			byLabel[label].push(c);
		});

		groups.forEach(function (label) {
			var group = div('bbee-nav__group');
			var h = document.createElement('p');
			h.className = 'bbee-nav__label';
			h.textContent = label;
			group.appendChild(h);

			var ul = document.createElement('ul');
			ul.className = 'bbee-nav__list';
			byLabel[label].forEach(function (c) { ul.appendChild(renderItem(c)); });
			group.appendChild(ul);
			navList.appendChild(group);
		});
		markActive();
	}

	function renderItem(c) {
		var li = document.createElement('li');
		li.className = 'bbee-nav__item';
		li.setAttribute('data-id', String(c.id));

		var a = document.createElement('a');
		a.className = 'bbee-nav__link';
		a.href = urlFor(c.id);
		a.textContent = c.title;
		a.title = c.title;
		a.addEventListener('click', function (e) {
			// Ctrl-, Cmd- og midtklikk åpner samtalen i en ny fane som vanlig.
			if (e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
				return;
			}
			e.preventDefault();
			if (c.id === conversationId) {
				closeNavIfNarrow();
				return;
			}
			openConversation(c.id, true);
		});
		li.appendChild(a);

		var del = actionButton(ICONS.trash, (T.deleteConv || 'Slett samtalen') + ': ' + c.title);
		del.className = 'bbee-nav__del';
		del.title = T.deleteConv || 'Slett samtalen';
		del.addEventListener('click', function () { deleteConversation(c); });
		li.appendChild(del);
		return li;
	}

	function deleteConversation(c) {
		var question = (T.confirmDelete || 'Vil du slette samtalen «%s»? Du kan ikke angre.').replace('%s', c.title);
		if (!window.confirm(question)) {
			return;
		}
		api(CFG.conversationsUrl + '/' + c.id, 'DELETE').then(function (r) {
			if (!r.ok && r.status !== 404) {
				window.alert((r.data && r.data.message) ? r.data.message : T.error);
				return;
			}
			conversations = conversations.filter(function (x) { return x.id !== c.id; });
			renderList();
			if (c.id === conversationId) {
				reset(false);
				setUrl(0, false);
			}
		}).catch(function () {
			window.alert(T.error);
		});
	}

	function markActive() {
		if (!navList) {
			return;
		}
		Array.prototype.forEach.call(navList.querySelectorAll('.bbee-nav__item'), function (li) {
			var active = parseInt(li.getAttribute('data-id'), 10) === conversationId;
			li.classList.toggle('is-active', active);
			var link = li.querySelector('.bbee-nav__link');
			if (active) {
				link.setAttribute('aria-current', 'page');
			} else {
				link.removeAttribute('aria-current');
			}
		});
	}

	/* «I dag», «I går», «Siste 7 dager», «Siste 30 dager» eller «Eldre», etter lokal tid. */
	function dateGroup(updated) {
		var d = new Date((updated || 0) * 1000);
		var today = new Date();
		today.setHours(0, 0, 0, 0);
		var days = Math.floor((today - new Date(d.getFullYear(), d.getMonth(), d.getDate())) / 86400000);
		if (days <= 0) {
			return T.today || 'I dag';
		}
		if (days === 1) {
			return T.yesterday || 'I går';
		}
		if (days < 7) {
			return T.week || 'Siste 7 dager';
		}
		if (days < 30) {
			return T.month || 'Siste 30 dager';
		}
		return T.older || 'Eldre';
	}

	/* ---------- Adresse og REST ---------- */

	function idFromUrl() {
		var v = new URLSearchParams(window.location.search).get(URL_PARAM);
		var id = parseInt(v || '', 10);
		return id > 0 ? id : 0;
	}

	function urlFor(id) {
		var u = new URL(window.location.href);
		u.hash = '';
		if (id) {
			u.searchParams.set(URL_PARAM, String(id));
		} else {
			u.searchParams.delete(URL_PARAM);
		}
		return u.toString();
	}

	/* push = nytt steg i nettleserhistorikken. Ellers byttes bare adressen. */
	function setUrl(id, push) {
		var url = urlFor(id);
		if (url === window.location.href) {
			return;
		}
		try {
			window.history[push ? 'pushState' : 'replaceState']({ samtale: id }, '', url);
		} catch (e) { /* valgfritt */ }
	}

	function api(url, method, body) {
		var opts = {
			method: method,
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': CFG.nonce }
		};
		if (body) {
			opts.headers['Content-Type'] = 'application/json';
			opts.body = JSON.stringify(body);
		}
		return fetch(url, opts).then(function (res) {
			return res.json().catch(function () { return null; }).then(function (data) {
				return { ok: res.ok, status: res.status, data: data };
			});
		});
	}

	/* ---------- Visning ---------- */

	function addUser(text) {
		var el = div('bbee-msg bbee-msg--user');
		var bubble = div('bbee-msg__bubble');
		bubble.textContent = text;
		el.appendChild(bubble);
		thread.appendChild(el);
		scrollDown();
	}

	function addBot(text, sources, logId, extra) {
		extra = extra || {};
		var el = div('bbee-msg bbee-msg--bot');
		var body = div('bbee-msg__body');
		body.innerHTML = renderMarkdown(text, sources);
		linkStandards(body, extra.standards || []);
		el.appendChild(body);

		if (extra.groups && extra.groups.length) {
			el.appendChild(renderResources(extra.groups));
		}

		var cited = citedNumbers(text);
		if (sources && sources.length) {
			el.appendChild(renderSources(sources, cited));
		}
		el.appendChild(renderActions(text, logId));

		thread.appendChild(el);
		scrollDown();
		return el;
	}

	function addError(msg) {
		var el = div('bbee-msg bbee-msg--error');
		var body = div('bbee-msg__body');
		body.textContent = msg;
		el.appendChild(body);
		thread.appendChild(el);
		scrollDown();
	}

	function addThinking() {
		var el = div('bbee-msg bbee-msg--bot');
		el.innerHTML = '<div class="bbee-thinking" role="status"><span class="bbee-thinking__dot"></span><span class="bbee-thinking__text"></span></div>';
		el.querySelector('.bbee-thinking__text').textContent = (T.thinking || 'Leter i kunnskapskildene') + ' …';
		thread.appendChild(el);
		scrollDown();
		return el;
	}

	/* «Relevante ressurser»: det søket fant, gruppert etter type. Tre synlige per gruppe. */
	function renderResources(groups) {
		var VISIBLE = 3;
		var wrap = div('bbee-resources');
		var label = document.createElement('p');
		label.className = 'bbee-resources__label';
		label.textContent = T.resources || 'Relevante ressurser';
		wrap.appendChild(label);

		groups.forEach(function (g) {
			if (!g || !g.items || !g.items.length) {
				return;
			}
			var row = div('bbee-resgroup');
			var name = div('bbee-resgroup__name');
			name.textContent = g.label || '';
			row.appendChild(name);

			var list = document.createElement('ul');
			list.className = 'bbee-resgroup__list';
			g.items.forEach(function (item, i) {
				var url = safeUrl(item.url);
				if (!url) {
					return;
				}
				var li = document.createElement('li');
				if (i >= VISIBLE) {
					li.hidden = true;
					li.className = 'is-extra';
				}
				var a = document.createElement('a');
				a.href = url;
				a.target = '_blank';
				a.rel = 'noopener';
				a.textContent = decode(item.title) || url;
				li.appendChild(a);
				if (item.paid && item.badge) {
					var b = document.createElement('span');
					b.className = 'bbee-badge';
					b.textContent = item.badge;
					li.appendChild(b);
				}
				list.appendChild(li);
			});

			var hidden = list.querySelectorAll('li.is-extra');
			if (hidden.length) {
				var more = document.createElement('button');
				more.type = 'button';
				more.className = 'bbee-more';
				more.setAttribute('aria-expanded', 'false');
				more.textContent = (T.showMore || 'Vis flere') + ' (' + hidden.length + ')';
				more.addEventListener('click', function () {
					var open = more.getAttribute('aria-expanded') === 'true';
					Array.prototype.forEach.call(hidden, function (li) { li.hidden = open; });
					more.setAttribute('aria-expanded', open ? 'false' : 'true');
					more.textContent = open ? (T.showMore || 'Vis flere') + ' (' + hidden.length + ')' : (T.showFewer || 'Vis færre');
				});
				var moreLi = document.createElement('li');
				moreLi.appendChild(more);
				list.appendChild(moreLi);
			}

			row.appendChild(list);
			wrap.appendChild(row);
		});
		return wrap;
	}

	/* «Kilder (n)»: sidene svaret viser til, med merke og utdrag. Knappen folder listen inn og ut. */
	function renderSources(sources, cited) {
		var wrap = div('bbee-sources');
		var listId = 'bbee-src-' + Math.random().toString(36).slice(2, 9);

		var toggle = document.createElement('button');
		toggle.type = 'button';
		toggle.className = 'bbee-sources__label';
		toggle.setAttribute('aria-expanded', 'true');
		toggle.setAttribute('aria-controls', listId);
		toggle.textContent = (T.sources || 'Kilder') + ' (' + sources.length + ')';
		wrap.appendChild(toggle);

		var list = document.createElement('ol');
		list.className = 'bbee-sources__list';
		list.id = listId;

		// Kilder svaret viser til, kommer først.
		var ordered = sources.slice().sort(function (a, b) {
			return (cited[String(b.n)] ? 1 : 0) - (cited[String(a.n)] ? 1 : 0) || a.n - b.n;
		});

		ordered.forEach(function (s) {
			var url = safeUrl(s.url);
			var li = document.createElement('li');
			li.className = 'bbee-source' + (cited[String(s.n)] ? ' is-cited' : '');

			var n = document.createElement('span');
			n.className = 'bbee-source__n';
			n.textContent = String(s.n);
			li.appendChild(n);

			var main = div('bbee-source__main');
			var head = div('bbee-source__head');
			var title = document.createElement(url ? 'a' : 'span');
			title.className = 'bbee-source__title';
			if (url) {
				title.href = url;
				title.target = '_blank';
				title.rel = 'noopener';
			}
			title.textContent = decode(s.title) || s.url || '';
			head.appendChild(title);

			if (s.badge) {
				var badge = document.createElement('span');
				badge.className = 'bbee-badge';
				badge.textContent = s.badge;
				head.appendChild(badge);
			}
			var host = document.createElement('span');
			host.className = 'bbee-source__host';
			host.textContent = hostOf(s.url);
			head.appendChild(host);
			main.appendChild(head);

			if (s.excerpt) {
				var ex = document.createElement('p');
				ex.className = 'bbee-source__excerpt';
				ex.textContent = s.excerpt;
				main.appendChild(ex);
			}
			li.appendChild(main);
			list.appendChild(li);
		});

		toggle.addEventListener('click', function () {
			var open = toggle.getAttribute('aria-expanded') === 'true';
			list.hidden = open;
			toggle.setAttribute('aria-expanded', open ? 'false' : 'true');
		});

		wrap.appendChild(list);
		return wrap;
	}

	/*
	 * Lenk standardene i svaret, for eksempel «NS 3451», til siden om dem på BIM Verdi.
	 * Bare tekstnoder utenfor lenker og kode. Første forekomst av hver skrivemåte.
	 */
	function linkStandards(root, standards) {
		if (!standards || !standards.length) {
			return;
		}
		// Lengste først, så «NS 3451:2022» lenkes før «NS 3451».
		var list = standards.slice().sort(function (a, b) { return String(b.text).length - String(a.text).length; });
		list.forEach(function (std) {
			var text = String(std.text || '');
			var url = safeUrl(std.url);
			if (!text || !url) {
				return;
			}
			var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
				acceptNode: function (node) {
					var p = node.parentNode;
					while (p && p !== root) {
						if (p.nodeName === 'A' || p.nodeName === 'CODE') {
							return NodeFilter.FILTER_REJECT;
						}
						p = p.parentNode;
					}
					return NodeFilter.FILTER_ACCEPT;
				}
			});
			var node;
			while ((node = walker.nextNode())) {
				var at = findStandard(node.nodeValue, text);
				if (at < 0) {
					continue;
				}
				var rest = node.splitText(at);
				rest.splitText(text.length);
				var a = document.createElement('a');
				a.className = 'bbee-std';
				a.href = url;
				a.target = '_blank';
				a.rel = 'noopener';
				a.title = decode(std.title || '');
				a.textContent = text;
				rest.parentNode.replaceChild(a, rest);
				return;
			}
		});
	}

	/* Posisjonen til en hel betegnelse: ikke midt i et ord, og ikke del av en lengre betegnelse
	 * (for eksempel «NS-EN 12845:2015» i «NS-EN 12845:2015+A2:2026»). */
	function findStandard(hay, text) {
		var from = 0;
		var i;
		while ((i = hay.indexOf(text, from)) >= 0) {
			var before = i > 0 ? hay.charAt(i - 1) : '';
			var after = hay.slice(i + text.length, i + text.length + 2);
			if (!/[0-9A-Za-zÆØÅæøå]/.test(before) && !/^(\d|[:\-]\d|\+[A-Za-z])/.test(after)) {
				return i;
			}
			from = i + 1;
		}
		return -1;
	}

	/* Bare http(s)-lenker. */
	function safeUrl(url) {
		try {
			var u = new URL(String(url || ''), window.location.href);
			return (u.protocol === 'https:' || u.protocol === 'http:') ? u.href : '';
		} catch (e) {
			return '';
		}
	}

	function renderActions(text, logId) {
		var bar = div('bbee-actions');

		var copy = actionButton(ICONS.copy, T.copy || 'Kopier');
		copy.addEventListener('click', function () {
			copyText(text).then(function () {
				copy.innerHTML = ICONS.check;
				copy.setAttribute('aria-label', T.copied || 'Kopiert');
				setTimeout(function () {
					copy.innerHTML = ICONS.copy;
					copy.setAttribute('aria-label', T.copy || 'Kopier');
				}, 1500);
			});
		});
		bar.appendChild(copy);

		if (logId) {
			var note = document.createElement('span');
			note.className = 'bbee-actions__note';
			var up = actionButton(ICONS.up, T.useful || 'Nyttig');
			var down = actionButton(ICONS.down, T.notUseful || 'Ikke nyttig');
			var vote = function (value, btn) {
				up.disabled = true;
				down.disabled = true;
				btn.classList.add('is-selected');
				note.textContent = T.thanks || 'Takk';
				fetch(CFG.feedbackUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': CFG.nonce },
					body: JSON.stringify({ log_id: logId, value: value, nonce: CFG.nonce })
				}).catch(function () { /* tilbakemelding er valgfri */ });
			};
			up.addEventListener('click', function () { vote('up', up); });
			down.addEventListener('click', function () { vote('down', down); });
			bar.appendChild(up);
			bar.appendChild(down);
			bar.appendChild(note);
		}
		return bar;
	}

	function actionButton(icon, label) {
		var b = document.createElement('button');
		b.type = 'button';
		b.className = 'bbee-action';
		b.innerHTML = icon;
		b.setAttribute('aria-label', label);
		b.title = label;
		return b;
	}

	/* ---------- Enkel og trygg Markdown ---------- */

	function escapeHtml(s) {
		return String(s)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function inline(s, byN) {
		s = escapeHtml(s);
		s = s.replace(/`([^`]+)`/g, '<code>$1</code>');
		s = s.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>');
		s = s.replace(/(^|[^*])\*([^*\s][^*]*)\*/g, '$1<em>$2</em>');
		s = s.replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, function (m, label, url) {
			return '<a href="' + url + '" target="_blank" rel="noopener">' + label + '</a>';
		});
		s = s.replace(/\[(\d+(?:\s*,\s*\d+)*)\]/g, function (m, nums) {
			return nums.split(/\s*,\s*/).map(function (n) {
				var src = byN[n];
				if (!src || !src.url) {
					return '[' + n + ']';
				}
				return '<a class="bbee-cite" href="' + escapeHtml(src.url) + '" target="_blank" rel="noopener" title="' + escapeHtml(decode(src.title || '')) + '">' + n + '</a>';
			}).join('');
		});
		return s;
	}

	function renderMarkdown(text, sources) {
		var byN = {};
		(sources || []).forEach(function (s) { byN[String(s.n)] = s; });

		var lines = String(text || '').replace(/\r\n/g, '\n').split('\n');
		var html = [];
		var para = [];
		var list = null; // 'ul' | 'ol'

		function flushPara() {
			if (para.length) {
				html.push('<p>' + inline(para.join(' '), byN) + '</p>');
				para = [];
			}
		}
		function closeList() {
			if (list) {
				html.push('</' + list + '>');
				list = null;
			}
		}

		lines.forEach(function (raw) {
			var line = raw.trim();
			var m;
			if (!line) {
				flushPara();
				closeList();
				return;
			}
			if ((m = line.match(/^#{1,6}\s+(.*)$/))) {
				flushPara();
				closeList();
				html.push('<h3>' + inline(m[1], byN) + '</h3>');
				return;
			}
			if ((m = line.match(/^[-*•]\s+(.*)$/))) {
				flushPara();
				if (list !== 'ul') { closeList(); html.push('<ul>'); list = 'ul'; }
				html.push('<li>' + inline(m[1], byN) + '</li>');
				return;
			}
			if ((m = line.match(/^\d+[.)]\s+(.*)$/))) {
				flushPara();
				if (list !== 'ol') { closeList(); html.push('<ol>'); list = 'ol'; }
				html.push('<li>' + inline(m[1], byN) + '</li>');
				return;
			}
			closeList();
			para.push(line);
		});
		flushPara();
		closeList();
		return html.join('');
	}

	function citedNumbers(text) {
		var out = {};
		var re = /\[(\d+(?:\s*,\s*\d+)*)\]/g;
		var m;
		while ((m = re.exec(String(text || ''))) !== null) {
			m[1].split(/\s*,\s*/).forEach(function (n) { out[n] = true; });
		}
		return out;
	}

	/* ---------- Hjelpere ---------- */

	/* Titler fra WordPress kan inneholde HTML-entiteter som &#8211;. */
	var decoder = null;
	function decode(s) {
		decoder = decoder || document.createElement('textarea');
		decoder.innerHTML = String(s == null ? '' : s);
		return decoder.value;
	}

	function div(cls) {
		var el = document.createElement('div');
		el.className = cls;
		return el;
	}

	function remove(node) {
		if (node && node.parentNode) {
			node.parentNode.removeChild(node);
		}
	}

	function hostOf(url) {
		try {
			var h = new URL(url, window.location.href).hostname.replace(/^www\./, '');
			if (h === CFG.homeHost || h === 'localhost') {
				return T.internalHost || 'bimverdi.no';
			}
			return h;
		} catch (e) {
			return '';
		}
	}

	function copyText(text) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text);
		}
		return new Promise(function (resolve) {
			var ta = document.createElement('textarea');
			ta.value = text;
			document.body.appendChild(ta);
			ta.select();
			try { document.execCommand('copy'); } catch (e) { /* ignorer */ }
			document.body.removeChild(ta);
			resolve();
		});
	}

	function setEmpty(empty) {
		app.classList.toggle('is-empty', empty);
		if (newBtn) {
			newBtn.hidden = empty;
		}
	}

	function setBusy(b) {
		busy = b;
		updateSend();
	}

	function updateSend() {
		send.disabled = busy || !input.value.trim();
	}

	function autosize() {
		input.style.height = 'auto';
		input.style.height = Math.min(input.scrollHeight, 200) + 'px';
	}

	function scrollDown() {
		if (scroll) {
			scroll.scrollTop = scroll.scrollHeight;
		}
	}
})();
