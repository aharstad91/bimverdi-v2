/*!
 * BV-kommentar – marker tekst og kommenter (for innloggede brukere).
 *
 * Forankring: hver tråd lagrer det markerte sitatet med litt tekst før og etter
 * (prefix/suffix) og omtrentlig posisjon. Ved visning letes sitatet opp i
 * sidens tekst, og forekomsten med best treff på konteksten utheves.
 * Endres teksten slik at sitatet ikke finnes lenger, vises tråden i panelet
 * med en merknad i stedet for å forsvinne.
 */
(function () {
	'use strict';

	var C = window.BVK;
	if (!C || !window.fetch || !document.createTreeWalker) return;
	var S = C.strings || {};
	var TEASER = C.mode === 'teaser'; // uten tilgang: ser hvor det er kommentert, ikke innholdet

	var CTX = 40;
	var MAX_QUOTE = 2000;
	var SKIP = 'script,style,noscript,textarea,input,select,button,iframe,svg,.bvk-ui,[data-bvk-ignore],[contenteditable="true"]';

	var root = null;
	var threads = [];
	var pending = null;     // markering som er klar til kommentar
	var activeId = null;
	var showResolved = false;
	var ui = {};

	/* ------------------------------------------------------------------ *
	 * Tekstindeks: alle synlige tekstnoder i innholdsområdet, med posisjon
	 * ------------------------------------------------------------------ */

	function findRoot() {
		var sels = [];
		if (C.rootSelector) sels.push(C.rootSelector);
		sels.push('.entry-content', '.wp-block-post-content', '.post-content', 'article', 'main');
		for (var i = 0; i < sels.length; i++) {
			try {
				var el = document.querySelector(sels[i]);
				if (el) return el;
			} catch (e) { /* ugyldig selektor */ }
		}
		return null;
	}

	function buildIndex() {
		var entries = [];
		var text = '';
		var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
			acceptNode: function (n) {
				var p = n.parentElement;
				if (!p || p.closest(SKIP)) return NodeFilter.FILTER_REJECT;
				return NodeFilter.FILTER_ACCEPT;
			}
		});
		var n;
		while ((n = walker.nextNode())) {
			entries.push({ node: n, start: text.length, end: text.length + n.data.length });
			text += n.data;
		}
		return { entries: entries, text: text };
	}

	/** DOM-punkt (container, offset) → posisjon i indeksens tekst. */
	function pointToOffset(idx, container, offset) {
		var i;
		if (container.nodeType === 3) {
			for (i = 0; i < idx.entries.length; i++) {
				if (idx.entries[i].node === container) return idx.entries[i].start + offset;
			}
		}
		var r = document.createRange();
		try { r.setStart(container, offset); } catch (e) { return -1; }
		r.collapse(true);
		for (i = 0; i < idx.entries.length; i++) {
			if (r.comparePoint(idx.entries[i].node, 0) >= 0) return idx.entries[i].start;
		}
		return idx.text.length;
	}

	function selectionToAnchor() {
		var sel = window.getSelection();
		if (!sel || sel.rangeCount === 0 || sel.isCollapsed) return null;
		var r = sel.getRangeAt(0);
		var ca = r.commonAncestorContainer;
		var caEl = ca.nodeType === 1 ? ca : ca.parentElement;
		if (!root.contains(ca) || (caEl && caEl.closest('.bvk-ui'))) return null;

		var idx = buildIndex();
		var s = pointToOffset(idx, r.startContainer, r.startOffset);
		var e = pointToOffset(idx, r.endContainer, r.endOffset);
		if (s < 0 || e <= s) return null;
		while (s < e && /\s/.test(idx.text.charAt(s))) s++;
		while (e > s && /\s/.test(idx.text.charAt(e - 1))) e--;
		if (e <= s) return null;
		if (e - s > MAX_QUOTE) return { tooLong: true, range: r };

		return {
			start: s,
			end: e,
			quote: idx.text.slice(s, e),
			prefix: idx.text.slice(Math.max(0, s - CTX), s),
			suffix: idx.text.slice(e, e + CTX),
			range: r
		};
	}

	function commonTail(a, b) {
		var n = 0;
		while (n < a.length && n < b.length && a.charAt(a.length - 1 - n) === b.charAt(b.length - 1 - n)) n++;
		return n;
	}

	function commonHead(a, b) {
		var n = 0;
		while (n < a.length && n < b.length && a.charAt(n) === b.charAt(n)) n++;
		return n;
	}

	/** Finn beste forekomst av sitatet. Returnerer {start,end} eller null. */
	function findAnchor(text, t) {
		var q = t.quote;
		if (!q) return null;
		var pre = t.prefix || '', suf = t.suffix || '', hint = t.pos_hint || 0;
		var best = null, bestScore = -1, bestDist = Infinity, from = 0, i;
		while ((i = text.indexOf(q, from)) !== -1) {
			var score = commonTail(text.slice(Math.max(0, i - pre.length), i), pre) +
				commonHead(text.slice(i + q.length, i + q.length + suf.length), suf);
			var dist = Math.abs(i - hint);
			if (score > bestScore || (score === bestScore && dist < bestDist)) {
				best = i; bestScore = score; bestDist = dist;
			}
			from = i + 1;
		}
		return best === null ? null : { start: best, end: best + q.length };
	}

	/* ------------------------------------------------------------------ *
	 * Utheving i teksten
	 * ------------------------------------------------------------------ */

	function highlight(s, e, id, extraClass) {
		var idx = buildIndex();
		var marks = [];
		idx.entries.forEach(function (en) {
			if (en.end <= s || en.start >= e) return;
			var n = en.node;
			var a = Math.max(s, en.start) - en.start;
			var b = Math.min(e, en.end) - en.start;
			if (b <= a) return;
			if (a > 0) { n = n.splitText(a); b -= a; }
			if (b < n.data.length) n.splitText(b);
			if (!/\S/.test(n.data)) return; // ikke pakk inn ren luft mellom blokker
			var m = document.createElement('mark');
			m.className = 'bvk-mark' + (extraClass ? ' ' + extraClass : '');
			m.setAttribute('data-bvk', String(id));
			n.parentNode.insertBefore(m, n);
			m.appendChild(n);
			marks.push(m);
		});
		return marks;
	}

	function unwrap(m) {
		var p = m.parentNode;
		if (!p) return;
		while (m.firstChild) p.insertBefore(m.firstChild, m);
		p.removeChild(m);
		p.normalize();
	}

	function marksFor(id) {
		return root.querySelectorAll('mark.bvk-mark[data-bvk="' + id + '"]');
	}

	function clearMarks(id) {
		var list = id == null ? root.querySelectorAll('mark.bvk-mark') : marksFor(id);
		Array.prototype.slice.call(list).reverse().forEach(unwrap);
	}

	function applyHighlights() {
		clearMarks(null);
		threads.forEach(function (t) {
			t._start = Infinity;
			t._orphan = false;
			if (t.status !== 'open') return;
			var a = findAnchor(buildIndex().text, t);
			if (!a) { t._orphan = true; return; }
			t._start = a.start;
			highlight(a.start, a.end, t.id, TEASER ? 'is-locked' : '');
		});
		if (pending) pending._marks = highlight(pending.start, pending.end, 'pending', 'is-pending');
		setActive(activeId);
	}

	/* ------------------------------------------------------------------ *
	 * Utkast: tas vare på mens brukeren logger inn / kobler seg til foretak
	 * ------------------------------------------------------------------ */

	var DRAFT_KEY = 'bvk_draft';

	function saveDraft(d) {
		try { window.localStorage.setItem(DRAFT_KEY, JSON.stringify(d)); } catch (e) { /* privat modus o.l. */ }
	}

	function readDraft() {
		try {
			var d = JSON.parse(window.localStorage.getItem(DRAFT_KEY) || 'null');
			if (d && d.postId === C.postId && Date.now() - d.time < 7 * 864e5) return d;
		} catch (e) { /* ignorer */ }
		return null;
	}

	function clearDraft() {
		try { window.localStorage.removeItem(DRAFT_KEY); } catch (e) { /* ignorer */ }
	}

	function notice(text) {
		var n = el('p', { 'class': 'bvk-notice', text: text });
		ui.list.insertBefore(n, ui.list.firstChild);
	}

	/** Etter innlogging/foretakskobling: finn avsnittet igjen og åpne skjemaet med teksten. */
	function resumeDraft(d, connected) {
		var a = findAnchor(buildIndex().text, d);
		if (!a) {
			clearDraft();
			openPanel();
			if (d.body) notice(S.draftLost + ' «' + d.body + '»');
			return;
		}
		pending = { start: a.start, end: a.end, quote: d.quote, prefix: d.prefix, suffix: d.suffix };
		pending._marks = highlight(a.start, a.end, 'pending', 'is-pending');
		var m = pending._marks[0];
		if (!m) return;
		m.scrollIntoView({ block: 'center' });
		ui.popQuote.textContent = '«' + short(d.quote, 160) + '»';
		ui.popNote.textContent = connected ? S.connected : '';
		ui.popNote.classList.toggle('is-ok', !!connected);
		ui.popText.value = d.body || '';
		ui.popText._mentions = {};
		ui.pop.classList.add('is-open');
		placeNear(ui.pop, m.getBoundingClientRect());
		ui.popText.focus();
	}

	function cleanUrl() {
		if (!window.history || !history.replaceState) return;
		var u = new URL(window.location.href);
		u.searchParams.delete('bvk_connected');
		if (u.hash === '#bvk-resume') u.hash = '';
		history.replaceState(null, '', u.toString());
	}

	/* ------------------------------------------------------------------ *
	 * API
	 * ------------------------------------------------------------------ */

	function api(method, path, body) {
		var headers = { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' };
		var m = method;
		if (method === 'PATCH' || method === 'DELETE') { headers['X-HTTP-Method-Override'] = method; m = 'POST'; }
		return fetch(C.restUrl + path, {
			method: m,
			credentials: 'same-origin',
			headers: headers,
			body: body ? JSON.stringify(body) : undefined
		}).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) throw new Error(j && j.message ? j.message : 'HTTP ' + r.status);
				return j;
			});
		});
	}

	function fail(err) {
		window.alert((S.error || 'Feil:') + ' ' + (err && err.message ? err.message : err));
	}

	function load() {
		if (TEASER) {
			threads = (C.markers || []).slice();
			applyHighlights();
			render();
			return Promise.resolve();
		}
		return api('GET', 'posts/' + C.postId + '/threads').then(function (res) {
			threads = res.threads || [];
			applyHighlights();
			render();
		});
	}

	/* ------------------------------------------------------------------ *
	 * Små DOM-hjelpere
	 * ------------------------------------------------------------------ */

	function el(tag, attrs, kids) {
		var e = document.createElement(tag);
		if (attrs) Object.keys(attrs).forEach(function (k) {
			if (k === 'text') e.textContent = attrs[k];
			else if (k === 'on') Object.keys(attrs.on).forEach(function (ev) { e.addEventListener(ev, attrs.on[ev]); });
			else if (attrs[k] !== null && attrs[k] !== undefined && attrs[k] !== false) e.setAttribute(k, attrs[k]);
		});
		(kids || []).forEach(function (c) { if (c) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
		return e;
	}

	function short(s, n) { s = s || ''; return s.length > n ? s.slice(0, n) + '…' : s; }

	function when(iso) {
		try {
			return new Date(iso).toLocaleString('nb-NO', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
		} catch (e) { return iso; }
	}

	/* ------------------------------------------------------------------ *
	 * @-omtale: forslag mens man skriver, og visning i teksten
	 * ------------------------------------------------------------------ */

	var mention = { ta: null, items: [], sel: 0, start: -1, q: '', timer: null, cache: {} };

	function mentionQuery(ta) {
		var pos = ta.selectionStart;
		if (pos !== ta.selectionEnd) return null;
		var before = ta.value.slice(0, pos);
		var m = /(^|\s)@([^\s@]{0,40}(?: [^\s@]{0,40})?)$/.exec(before);
		if (!m) return null;
		return { q: m[2], start: pos - m[2].length - 1 };
	}

	function hideMentions() {
		clearTimeout(mention.timer);
		mention.ta = null;
		mention.items = [];
		ui.mention.classList.remove('is-open');
	}

	function showMentionList(ta, info, items, note) {
		mention.ta = ta;
		mention.start = info.start;
		mention.q = info.q;
		mention.items = items;
		mention.sel = 0;
		ui.mention.textContent = '';
		if (note) ui.mention.appendChild(el('div', { 'class': 'bvk-mention-note', text: note }));
		items.forEach(function (u, i) {
			ui.mention.appendChild(el('div', {
				'class': 'bvk-mention-item' + (i === 0 ? ' is-sel' : ''),
				role: 'option',
				on: {
					mousedown: function (e) { e.preventDefault(); pickMention(i); },
					mouseenter: function () { markMention(i); }
				}
			}, [
				u.avatar ? el('img', { src: u.avatar, alt: '', width: '22', height: '22' }) : null,
				el('span', { text: u.name }),
				u.needs_company ? el('small', { 'class': 'bvk-mention-nc', text: S.needsCompany }) : null
			]));
		});
		var r = ta.getBoundingClientRect();
		ui.mention.style.left = (r.left + window.scrollX) + 'px';
		ui.mention.style.top = (r.bottom + window.scrollY + 4) + 'px';
		ui.mention.style.width = Math.max(220, Math.min(r.width, 320)) + 'px';
		ui.mention.classList.add('is-open');
	}

	function markMention(i) {
		mention.sel = i;
		Array.prototype.forEach.call(ui.mention.querySelectorAll('.bvk-mention-item'), function (n, j) {
			n.classList.toggle('is-sel', j === i);
		});
	}

	function pickMention(i) {
		var u = mention.items[i], ta = mention.ta;
		if (!u || !ta) return;
		var end = mention.start + 1 + mention.q.length;
		var ins = '@' + u.name + ' ';
		ta.value = ta.value.slice(0, mention.start) + ins + ta.value.slice(end);
		var caret = mention.start + ins.length;
		ta.setSelectionRange(caret, caret);
		ta._mentions[u.id] = u.name;
		hideMentions();
		ta.focus();
	}

	function onMentionInput(ta) {
		if (TEASER) return;
		var info = mentionQuery(ta);
		if (!info) { hideMentions(); return; }
		var q = info.q.trim();
		if (q.length < 2) { showMentionList(ta, info, [], S.mentionHint); return; }
		clearTimeout(mention.timer);
		mention.timer = setTimeout(function () {
			var key = q.toLowerCase();
			var done = function (list) {
				var now = mentionQuery(ta);
				if (!now || now.q.trim().toLowerCase() !== key) return; // brukeren har skrevet videre
				showMentionList(ta, now, list, list.length ? '' : S.mentionNone);
			};
			if (mention.cache[key]) { done(mention.cache[key]); return; }
			api('GET', 'posts/' + C.postId + '/users?search=' + encodeURIComponent(q))
				.then(function (list) { mention.cache[key] = list || []; done(mention.cache[key]); })
				.catch(function () { hideMentions(); });
		}, 200);
	}

	/** Gjør et tekstfelt klart for @-omtale. Kalles før andre tastaturlyttere. */
	function attachMentions(ta, initial) {
		ta._mentions = {};
		(initial || []).forEach(function (m) { ta._mentions[m.id] = m.name; });
		ta.addEventListener('input', function () { onMentionInput(ta); });
		ta.addEventListener('click', function () { onMentionInput(ta); });
		ta.addEventListener('blur', function () { setTimeout(function () { if (mention.ta === ta) hideMentions(); }, 150); });
		ta.addEventListener('keydown', function (e) {
			if (mention.ta !== ta || !ui.mention.classList.contains('is-open')) return;
			var n = mention.items.length;
			if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); hideMentions(); return; }
			if (!n) return;
			if (e.key === 'ArrowDown') { e.preventDefault(); markMention((mention.sel + 1) % n); }
			else if (e.key === 'ArrowUp') { e.preventDefault(); markMention((mention.sel - 1 + n) % n); }
			else if ((e.key === 'Enter' && !e.ctrlKey && !e.metaKey) || e.key === 'Tab') {
				e.preventDefault(); e.stopImmediatePropagation(); pickMention(mention.sel);
			}
		});
		return ta;
	}

	/** ID-ene til dem som fortsatt står nevnt i teksten. */
	function mentionsIn(ta, body) {
		return Object.keys(ta._mentions || {}).filter(function (id) {
			return body.indexOf('@' + ta._mentions[id]) !== -1;
		}).map(Number);
	}

	function escRe(s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }

	/** Kommentartekst med @Navn uthevet. Alt settes som tekst, aldri som HTML. */
	function renderBody(c) {
		var body = el('div', { 'class': 'bvk-body' });
		var list = (c.mentions || []).slice().sort(function (a, b) { return b.name.length - a.name.length; });
		if (!list.length) { body.textContent = c.body; return body; }
		var byName = {};
		list.forEach(function (m) { byName['@' + m.name.toLowerCase()] = m; });
		var re = new RegExp('@(?:' + list.map(function (m) { return escRe(m.name); }).join('|') + ')', 'gi');
		var last = 0, hit;
		while ((hit = re.exec(c.body))) {
			if (hit.index > last) body.appendChild(document.createTextNode(c.body.slice(last, hit.index)));
			var m = byName[hit[0].toLowerCase()];
			body.appendChild(el('span', {
				'class': 'bvk-mention' + (m && m.id === C.userId ? ' is-me' : ''),
				text: hit[0]
			}));
			last = hit.index + hit[0].length;
		}
		if (last < c.body.length) body.appendChild(document.createTextNode(c.body.slice(last)));
		return body;
	}

	function onCtrlEnter(ta, fn) {
		ta.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); fn(); }
		});
	}

	/* ------------------------------------------------------------------ *
	 * Knapp ved markering + skjema for ny kommentar
	 * ------------------------------------------------------------------ */

	function placeNear(node, rect) {
		var w = node.offsetWidth || 120;
		var left = Math.min(Math.max(8, rect.right + window.scrollX - w), window.scrollX + document.documentElement.clientWidth - w - 8);
		node.style.left = left + 'px';
		node.style.top = (rect.bottom + window.scrollY + 8) + 'px';
	}

	var selTimer = null;
	function onSelection() {
		clearTimeout(selTimer);
		selTimer = setTimeout(function () {
			if (ui.pop.classList.contains('is-open')) return;
			var a = selectionToAnchor();
			if (!a) { ui.add.classList.remove('is-open'); return; }
			ui.add.textContent = a.tooLong ? S.tooLong : '💬 ' + S.add;
			ui.add.disabled = !!a.tooLong;
			ui.add.classList.add('is-open');
			placeNear(ui.add, a.range.getBoundingClientRect());
			ui.add._anchor = a.tooLong ? null : a;
		}, 180);
	}

	function openComposer() {
		var a = ui.add._anchor;
		if (!a) return;
		if (TEASER && C.reason === 'access') { // ingen vei til tilgang: vis bare beskjeden
			ui.add.classList.remove('is-open');
			var s0 = window.getSelection();
			if (s0) s0.removeAllRanges();
			openPanel();
			return;
		}
		var rect = a.range.getBoundingClientRect();
		ui.add.classList.remove('is-open');
		pending = { start: a.start, end: a.end, quote: a.quote, prefix: a.prefix, suffix: a.suffix };
		pending._marks = highlight(a.start, a.end, 'pending', 'is-pending');
		var sel = window.getSelection();
		if (sel) sel.removeAllRanges();

		ui.popQuote.textContent = '«' + short(a.quote, 160) + '»';
		ui.popNote.textContent = TEASER ? (C.reason === 'login' ? S.draftLogin : S.draftCompany) : '';
		ui.popNote.classList.remove('is-ok');
		ui.popSave.textContent = TEASER ? (C.reason === 'login' ? S.saveLogin : S.saveCompany) : S.save;
		ui.popText.value = '';
		ui.popText._mentions = {};
		ui.pop.classList.add('is-open');
		placeNear(ui.pop, rect);
		ui.popText.focus();
	}

	function closeComposer() {
		hideMentions();
		clearDraft();
		ui.pop.classList.remove('is-open');
		if (pending) clearMarks('pending');
		pending = null;
	}

	function saveComposer() {
		var body = ui.popText.value.trim();
		if (TEASER && pending) {
			// Ta vare på markering og tekst, og send brukeren til innlogging / foretakskobling.
			saveDraft({
				postId: C.postId, quote: pending.quote, prefix: pending.prefix, suffix: pending.suffix,
				pos_hint: pending.start, body: body, time: Date.now()
			});
			window.location.href = C.reason === 'login' ? C.links.login : C.links.connect;
			return;
		}
		if (!body || !pending) return;
		ui.popSave.disabled = true;
		api('POST', 'posts/' + C.postId + '/threads', {
			quote: pending.quote,
			prefix: pending.prefix,
			suffix: pending.suffix,
			pos_hint: pending.start,
			body: body,
			mentions: mentionsIn(ui.popText, body)
		}).then(function (t) {
			closeComposer(); // fjerner også et eventuelt utkast
			activeId = t.id;
			return load().then(function () { openPanel(); focusThread(t.id, false); });
		}).catch(fail).then(function () { ui.popSave.disabled = false; });
	}

	/* ------------------------------------------------------------------ *
	 * Panelet
	 * ------------------------------------------------------------------ */

	function openPanel() {
		ui.panel.classList.add('is-open');
		ui.toggle.setAttribute('aria-expanded', 'true');
	}

	function closePanel() {
		ui.panel.classList.remove('is-open');
		ui.toggle.setAttribute('aria-expanded', 'false');
		setActive(null);
	}

	function setActive(id) {
		activeId = id;
		Array.prototype.forEach.call(root.querySelectorAll('mark.bvk-mark.is-active'), function (m) { m.classList.remove('is-active'); });
		Array.prototype.forEach.call(ui.list.querySelectorAll('.bvk-thread.is-active'), function (x) { x.classList.remove('is-active'); });
		if (id == null) return;
		Array.prototype.forEach.call(marksFor(id), function (m) { m.classList.add('is-active'); });
		var box = ui.list.querySelector('.bvk-thread[data-id="' + id + '"]');
		if (box) box.classList.add('is-active');
	}

	function focusThread(id, scrollText) {
		var t = threads.filter(function (x) { return x.id === id; })[0];
		if (t && t.status === 'resolved' && !showResolved) { showResolved = true; render(); }
		setActive(id);
		var box = ui.list.querySelector('.bvk-thread[data-id="' + id + '"]');
		if (box) box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		if (scrollText) {
			var m = marksFor(id)[0];
			if (m) m.scrollIntoView({ block: 'center', behavior: 'smooth' });
		}
	}

	function renderTeaser() {
		ui.count.textContent = String(threads.length);
		ui.toggle.classList.toggle('has-items', threads.length > 0);
		ui.list.textContent = '';

		var L = C.links || {};
		var msg = C.reason === 'company' ? (threads.length ? S.msgCompany : S.msgCompanyEmpty) : (C.reason === 'access' ? S.msgAccess : S.msgLogin);
		var row = el('div', { 'class': 'bvk-row bvk-locked-row' });
		if (C.reason === 'login') {
			row.appendChild(el('a', { href: L.login, 'class': 'bvk-btn bvk-primary', text: S.login }));
			if (L.register) row.appendChild(el('a', { href: L.register, 'class': 'bvk-btn', text: S.register }));
		} else if (C.reason === 'company' && L.connect) {
			row.appendChild(el('a', { href: L.connect, 'class': 'bvk-btn bvk-primary', text: S.connect }));
		}
		ui.list.appendChild(el('div', { 'class': 'bvk-locked' }, [el('p', { text: msg }), row.childNodes.length ? row : null]));

		threads.slice().sort(function (a, b) { return (a._start - b._start) || (a.id - b.id); }).forEach(function (t) {
			if (t._orphan) return; // teksten finnes ikke lenger – ikke vis den
			ui.list.appendChild(el('div', { 'class': 'bvk-thread is-locked', 'data-id': t.id, id: 'bvk-' + t.id }, [
				el('blockquote', {
					'class': 'bvk-quote', title: t.quote, text: short(t.quote, 220),
					on: { click: function () { focusThread(t.id, true); } }
				}),
				el('p', { 'class': 'bvk-locked-count', text: '🔒 ' + (t.count === 1 ? S.countOne : String(S.countMany).replace('%d', t.count)) })
			]));
		});
		setActive(activeId);
	}

	function render() {
		if (TEASER) { renderTeaser(); return; }
		var open = threads.filter(function (t) { return t.status === 'open'; });
		var done = threads.filter(function (t) { return t.status !== 'open'; });
		open.sort(function (a, b) { return (a._start - b._start) || (a.id - b.id); });

		ui.count.textContent = String(open.length);
		ui.toggle.classList.toggle('has-items', open.length > 0);
		ui.list.textContent = '';

		if (!threads.length) ui.list.appendChild(el('p', { 'class': 'bvk-empty', text: S.empty }));
		open.forEach(function (t) { ui.list.appendChild(renderThread(t)); });

		if (done.length) {
			ui.list.appendChild(el('button', {
				type: 'button', 'class': 'bvk-link bvk-resolved-toggle',
				text: (showResolved ? S.hideResolved : S.showResolved) + ' (' + done.length + ')',
				on: { click: function () { showResolved = !showResolved; render(); } }
			}));
			if (showResolved) done.forEach(function (t) { ui.list.appendChild(renderThread(t)); });
		}
		setActive(activeId);
	}

	function renderThread(t) {
		var box = el('div', {
			'class': 'bvk-thread' + (t.status !== 'open' ? ' is-resolved' : '') + (t._orphan ? ' is-orphan' : ''),
			'data-id': t.id,
			id: 'bvk-' + t.id
		});
		box.appendChild(el('blockquote', {
			'class': 'bvk-quote',
			title: t.quote,
			text: short(t.quote, 220),
			on: { click: function () { focusThread(t.id, true); } }
		}));
		if (t._orphan) box.appendChild(el('p', { 'class': 'bvk-note', text: S.orphan }));

		box.appendChild(renderComment(t, true));
		t.replies.forEach(function (c) { box.appendChild(renderComment(c, false)); });

		var actions = el('div', { 'class': 'bvk-actions' });
		var form = el('div', { 'class': 'bvk-reply', hidden: 'hidden' });
		var ta = attachMentions(el('textarea', { rows: '2', placeholder: S.replyPh }));
		var send = el('button', { type: 'button', 'class': 'bvk-btn bvk-primary', text: S.send });
		var sendReply = function () {
			var body = ta.value.trim();
			if (!body) return;
			send.disabled = true;
			api('POST', 'threads/' + t.id + '/replies', { body: body, mentions: mentionsIn(ta, body) })
				.then(function () { activeId = t.id; return load(); })
				.then(function () { focusThread(t.id, false); })
				.catch(fail)
				.then(function () { send.disabled = false; });
		};
		send.addEventListener('click', sendReply);
		onCtrlEnter(ta, sendReply);
		form.appendChild(ta);
		form.appendChild(el('div', { 'class': 'bvk-row' }, [
			el('button', { type: 'button', 'class': 'bvk-btn', text: S.cancel, on: { click: function () { form.hidden = true; } } }),
			send
		]));

		actions.appendChild(el('button', {
			type: 'button', 'class': 'bvk-link', text: S.reply,
			on: { click: function () { form.hidden = false; ta.focus(); setActive(t.id); } }
		}));
		if (t.can_resolve) {
			actions.appendChild(el('button', {
				type: 'button', 'class': 'bvk-link',
				text: t.status === 'open' ? '✓ ' + S.resolve : S.reopen,
				on: {
					click: function () {
						api('PATCH', 'comments/' + t.id, { status: t.status === 'open' ? 'resolved' : 'open' })
							.then(load).catch(fail);
					}
				}
			}));
		}
		box.appendChild(actions);
		box.appendChild(form);

		box.addEventListener('mouseenter', function () { Array.prototype.forEach.call(marksFor(t.id), function (m) { m.classList.add('is-hover'); }); });
		box.addEventListener('mouseleave', function () { Array.prototype.forEach.call(marksFor(t.id), function (m) { m.classList.remove('is-hover'); }); });
		return box;
	}

	function renderComment(c, isThread) {
		var wrap = el('div', { 'class': 'bvk-comment' });
		wrap.appendChild(el('div', { 'class': 'bvk-head' }, [
			c.user.avatar ? el('img', { src: c.user.avatar, alt: '', width: '24', height: '24' }) : null,
			el('strong', { text: c.user.name }),
			el('span', { 'class': 'bvk-time', text: when(c.created) + (c.edited ? ' ' + S.edited : '') })
		]));
		var body = renderBody(c);
		wrap.appendChild(body);

		var tools = el('div', { 'class': 'bvk-tools' });
		if (c.can_edit) {
			tools.appendChild(el('button', {
				type: 'button', 'class': 'bvk-link', text: S.edit,
				on: { click: function () { editComment(wrap, body, tools, c); } }
			}));
		}
		if (c.can_delete) {
			tools.appendChild(el('button', {
				type: 'button', 'class': 'bvk-link bvk-danger', text: S['delete'],
				on: {
					click: function () {
						if (!window.confirm(isThread && c.replies && c.replies.length ? S.confirmDelT : S.confirmDel)) return;
						api('DELETE', 'comments/' + c.id).then(load).catch(fail);
					}
				}
			}));
		}
		if (tools.childNodes.length) wrap.appendChild(tools);
		return wrap;
	}

	function editComment(wrap, body, tools, c) {
		var ta = attachMentions(el('textarea', { rows: '3' }), c.mentions);
		ta.value = c.body;
		var save = el('button', { type: 'button', 'class': 'bvk-btn bvk-primary', text: S.save });
		var row = el('div', { 'class': 'bvk-row' }, [
			el('button', { type: 'button', 'class': 'bvk-btn', text: S.cancel, on: { click: function () { render(); } } }),
			save
		]);
		var doSave = function () {
			var v = ta.value.trim();
			if (!v) return;
			save.disabled = true;
			api('PATCH', 'comments/' + c.id, { body: v, mentions: mentionsIn(ta, v) }).then(load).catch(function (e) { save.disabled = false; fail(e); });
		};
		save.addEventListener('click', doSave);
		onCtrlEnter(ta, doSave);
		body.replaceWith(ta);
		tools.replaceWith(row);
		ta.focus();
	}

	/* ------------------------------------------------------------------ *
	 * Oppstart
	 * ------------------------------------------------------------------ */

	function buildUi() {
		ui.add = el('button', { type: 'button', 'class': 'bvk-ui bvk-add' });
		ui.add.addEventListener('mousedown', function (e) { e.preventDefault(); }); // behold markeringen
		ui.add.textContent = '💬 ' + (S.add || '');
		ui.add.addEventListener('click', openComposer);

		ui.popQuote = el('div', { 'class': 'bvk-pop-quote' });
		ui.mention = el('div', { 'class': 'bvk-ui bvk-mention-list', role: 'listbox' });
		ui.popText = attachMentions(el('textarea', { rows: '4', placeholder: S.placeholder }));
		ui.popSave = el('button', { type: 'button', 'class': 'bvk-btn bvk-primary', text: S.save, on: { click: saveComposer } });
		onCtrlEnter(ui.popText, saveComposer);
		ui.popNote = el('p', { 'class': 'bvk-pop-note' });
		ui.pop = el('div', { 'class': 'bvk-ui bvk-pop', role: 'dialog', 'aria-label': S.add }, [
			ui.popQuote,
			ui.popNote,
			ui.popText,
			el('div', { 'class': 'bvk-row' }, [
				el('button', { type: 'button', 'class': 'bvk-btn', text: S.cancel, on: { click: closeComposer } }),
				ui.popSave
			])
		]);

		ui.count = el('span', { 'class': 'bvk-count', text: '0' });
		ui.toggle = el('button', {
			type: 'button', 'class': 'bvk-ui bvk-toggle', title: S.toggle, 'aria-label': S.toggle, 'aria-expanded': 'false',
			on: { click: function () { if (ui.panel.classList.contains('is-open')) closePanel(); else openPanel(); } }
		}, ['💬 ', ui.count]);

		ui.list = el('div', { 'class': 'bvk-list' });
		ui.panel = el('aside', { 'class': 'bvk-ui bvk-panel', 'aria-label': S.title }, [
			el('div', { 'class': 'bvk-panel-head' }, [
				el('h2', { text: S.title }),
				el('button', { type: 'button', 'class': 'bvk-close', 'aria-label': S.close, text: '×', on: { click: closePanel } })
			]),
			S.hint ? el('p', { 'class': 'bvk-hint', text: S.hint }) : null,
			ui.list
		]);

		[ui.add, ui.pop, ui.toggle, ui.panel, ui.mention].forEach(function (n) { document.body.appendChild(n); });
	}

	function init() {
		root = findRoot();
		if (!root) return;
		root.classList.add('bvk-root');
		buildUi();

		document.addEventListener('mouseup', onSelection);
		document.addEventListener('keyup', function (e) { if (e.shiftKey || e.key === 'Shift') onSelection(); });
		document.addEventListener('selectionchange', onSelection); // mobil/nettbrett

		document.addEventListener('keydown', function (e) {
			if (e.key !== 'Escape') return;
			if (ui.mention.classList.contains('is-open')) hideMentions();
			else if (ui.pop.classList.contains('is-open')) closeComposer();
			else if (ui.panel.classList.contains('is-open')) closePanel();
		});

		root.addEventListener('click', function (e) {
			var m = e.target.closest && e.target.closest('mark.bvk-mark');
			if (!m || m.classList.contains('is-pending')) return;
			var sel = window.getSelection();
			if (sel && !sel.isCollapsed) return;
			if (e.target.closest('a')) return; // vanlige lenker skal fortsatt virke
			openPanel();
			focusThread(parseInt(m.getAttribute('data-bvk'), 10), false);
		});

		load().then(function () {
			var connected = /[?&]bvk_connected=1/.test(window.location.search);
			var h = /^#bvk-(\d+)$/.exec(window.location.hash);
			var draft = TEASER ? null : readDraft();
			if (draft) {
				resumeDraft(draft, connected);
			} else if (h) {
				openPanel();
				focusThread(parseInt(h[1], 10), true);
				if (connected && !TEASER) notice(S.connectedT);
			}
			if (connected || window.location.hash === '#bvk-resume') cleanUrl();
		}).catch(function (e) { if (window.console) console.warn('BV-kommentar:', e); });
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
	else init();
})();
