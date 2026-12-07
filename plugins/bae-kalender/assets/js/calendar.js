/*
 * BAE Kalender frontend.
 * Renderer en månedsgrid, henter events fra REST og oppdaterer på filterendring.
 */
(function () {
    'use strict';

    var cfg = window.BAEKalenderConfig || {};
    var i18n = cfg.i18n || {};

    document.querySelectorAll('[data-bae-kalender]').forEach(initCalendar);

    function initCalendar(root) {
        var today = new Date();
        var state = {
            year: today.getFullYear(),
            month: today.getMonth(),
            filters: {
                bransje: (cfg.preset && cfg.preset.bransje) || '',
                type: (cfg.preset && cfg.preset.type) || '',
                sted: (cfg.preset && cfg.preset.sted) || '',
                q: ''
            },
            events: []
        };

        // Forhåndsfyll filterkontroller dersom shortcode-attributter er satt.
        // --- Visningsvalg (kalender / liste / begge) ---
        var initialView = (cfg.preset && cfg.preset.visning) || 'begge';
        try {
            var savedView = window.localStorage.getItem('baeKalenderView');
            if (savedView && ['kalender','liste','begge'].indexOf(savedView) !== -1) {
                initialView = savedView;
            }
        } catch (e) {}
        state.view = initialView;

        function applyView() {
            root.classList.remove('bae-kalender--view-kalender','bae-kalender--view-liste','bae-kalender--view-begge');
            root.classList.add('bae-kalender--view-' + state.view);
            root.querySelectorAll('[data-bae-view]').forEach(function(btn){
                var pressed = btn.getAttribute('data-bae-view') === state.view;
                btn.setAttribute('aria-pressed', pressed ? 'true' : 'false');
                btn.classList.toggle('bae-kalender__view-btn--active', pressed);
            });
        }
        applyView();
        root.querySelectorAll('[data-bae-view]').forEach(function(btn){
            btn.addEventListener('click', function(){
                state.view = btn.getAttribute('data-bae-view');
                try { window.localStorage.setItem('baeKalenderView', state.view); } catch (e) {}
                applyView();
            });
        });

                Object.keys(state.filters).forEach(function (key) {
            var control = root.querySelector('[data-bae-filter="' + key + '"]');
            if (control && state.filters[key]) {
                control.value = state.filters[key];
            }
        });

        root.querySelector('[data-bae-prev]').addEventListener('click', function () { stepMonth(-1); });
        root.querySelector('[data-bae-next]').addEventListener('click', function () { stepMonth(1); });
        root.querySelector('[data-bae-today]').addEventListener('click', function () {
            var now = new Date();
            state.year = now.getFullYear();
            state.month = now.getMonth();
            refresh();
        });

        root.querySelectorAll('[data-bae-filter]').forEach(function (el) {
            var evt = (el.tagName === 'INPUT') ? 'input' : 'change';
            var debounce;
            el.addEventListener(evt, function () {
                clearTimeout(debounce);
                debounce = setTimeout(function () {
                    state.filters[el.dataset.baeFilter] = el.value.trim();
                    refresh();
                }, 200);
            });
        });

        root.querySelectorAll('[data-bae-close]').forEach(function (el) {
            el.addEventListener('click', closeModal);
        });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeModal();
        });

        refresh();

        function isDigitalLocation(loc) {
            if (!loc) return null;
            var l = String(loc).toLowerCase();
            var digitalKeywords = ['teams','zoom','webinar','digital','online','nett','streaming','livestream','virtual','live event','direkte'];
            for (var i = 0; i < digitalKeywords.length; i++) {
                if (l.indexOf(digitalKeywords[i]) !== -1) return true;
            }
            return false;
        }
        function formatLocation(loc) {
            if (!loc) return '';
            var digital = isDigitalLocation(loc);
            var icon = digital ? '💻' : '📍';
            var prefix = digital ? '<span class="bae-kalender__stedtag bae-kalender__stedtag--digital">' + icon + ' Digital</span> ' : '';
            return '<span class="bae-kalender__sted">' + prefix + (digital ? '' : icon + ' ') + escapeHtml(loc) + '</span>';
        }

        function stepMonth(delta) {
            state.month += delta;
            if (state.month < 0) { state.month = 11; state.year--; }
            else if (state.month > 11) { state.month = 0; state.year++; }
            refresh();
        }

        function refresh() {
            showLoading(true);
            var params = new URLSearchParams();
            params.set('year', state.year);
            params.set('month', state.month + 1);
            ['bransje', 'type', 'sted', 'q'].forEach(function (key) {
                if (state.filters[key]) params.set(key, state.filters[key]);
            });

            fetch(cfg.restUrl + '?' + params.toString(), {
                headers: { 'X-WP-Nonce': cfg.nonce || '' },
                credentials: 'same-origin'
            })
                .then(function (resp) {
                    if (!resp.ok) throw new Error('HTTP ' + resp.status);
                    return resp.json();
                })
                .then(function (events) {
                    state.events = Array.isArray(events) ? events : [];
                    renderGrid();
                    renderList();
                })
                .catch(function () {
                    state.events = [];
                    renderGrid();
                    renderList();
                })
                .then(function () { showLoading(false); });
        }

        function showLoading(visible) {
            var el = root.querySelector('[data-bae-loading]');
            if (el) el.hidden = !visible;
        }

        function renderGrid() {
            var months = i18n.months || [];
            var firstWeekday = (cfg.firstWeekday === 0) ? 0 : 1;
            var weekdays = (firstWeekday === 0) ? (i18n.weekdays_sun || []) : (i18n.weekdays_mon || []);

            root.querySelector('[data-bae-title]').textContent = (months[state.month] || '') + ' ' + state.year;

            var first = new Date(state.year, state.month, 1);
            var firstDow = first.getDay(); // 0 = søn
            var offset = (firstDow - firstWeekday + 7) % 7;
            var daysInMonth = new Date(state.year, state.month + 1, 0).getDate();
            var daysPrev = new Date(state.year, state.month, 0).getDate();

            var totalCells = Math.ceil((offset + daysInMonth) / 7) * 7;
            var cells = [];
            // Forrige måned
            for (var i = offset - 1; i >= 0; i--) {
                cells.push({ day: daysPrev - i, other: true, date: new Date(state.year, state.month - 1, daysPrev - i) });
            }
            // Denne måneden
            for (var d = 1; d <= daysInMonth; d++) {
                cells.push({ day: d, other: false, date: new Date(state.year, state.month, d) });
            }
            // Neste måned
            var nextDay = 1;
            while (cells.length < totalCells) {
                cells.push({ day: nextDay, other: true, date: new Date(state.year, state.month + 1, nextDay) });
                nextDay++;
            }

            var html = '';
            weekdays.forEach(function (w) {
                html += '<div class="bae-kalender__weekday">' + escapeHtml(w) + '</div>';
            });

            var now = new Date();
            cells.forEach(function (cell) {
                var isToday = sameDay(cell.date, now);
                var dayEvents = eventsOnDate(cell.date);
                var classes = ['bae-kalender__cell'];
                if (cell.other) classes.push('bae-kalender__cell--other-month');
                if (isToday) classes.push('bae-kalender__cell--today');

                html += '<div class="' + classes.join(' ') + '">';
                html += '<span class="bae-kalender__date">' + cell.day + '</span>';
                if (dayEvents.length) {
                    html += '<div class="bae-kalender__events">';
                    dayEvents.slice(0, 3).forEach(function (ev) {
                        html += '<button type="button" class="bae-kalender__event" style="background:' + escapeAttr(ev.color || '#2563eb') + '" data-bae-event="' + ev.__idx + '" title="' + escapeAttr(ev.title) + '">'
                            + escapeHtml(ev.title) + '</button>';
                    });
                    if (dayEvents.length > 3) {
                        html += '<button type="button" class="bae-kalender__more" data-bae-event-list="' + cell.date.toISOString() + '">+' + (dayEvents.length - 3) + ' '
                            + escapeHtml(dayEvents.length - 3 === 1 ? 'til' : 'flere') + '</button>';
                    }
                    html += '</div>';
                }
                html += '</div>';
            });

            var grid = root.querySelector('[data-bae-grid]');
            grid.innerHTML = html;

            grid.querySelectorAll('[data-bae-event]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var idx = parseInt(btn.getAttribute('data-bae-event'), 10);
                    openModal(state.events[idx]);
                });
            });
            grid.querySelectorAll('[data-bae-event-list]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var date = new Date(btn.getAttribute('data-bae-event-list'));
                    showDayList(date);
                });
            });
        }

        function eventsOnDate(date) {
            var matches = [];
            state.events.forEach(function (ev, idx) {
                ev.__idx = idx;
                if (!ev.start) return;
                var s = new Date(ev.start * 1000);
                var e = ev.end ? new Date(ev.end * 1000) : s;
                var sStart = new Date(s.getFullYear(), s.getMonth(), s.getDate());
                var eEnd = new Date(e.getFullYear(), e.getMonth(), e.getDate());
                var d = new Date(date.getFullYear(), date.getMonth(), date.getDate());
                if (d >= sStart && d <= eEnd) matches.push(ev);
            });
            return matches;
        }

        function renderList() {
            var listEl = root.querySelector('[data-bae-list]');
            var titleEl = root.querySelector('[data-bae-list-title]');
            var months = i18n.months || [];
            titleEl.textContent = (i18n.list_label || 'Arrangementer') + ' – ' + (months[state.month] || '') + ' ' + state.year;

            if (!state.events.length) {
                listEl.innerHTML = '<li class="bae-kalender__list-item" style="justify-content:center;color:#6b7280">' + escapeHtml(i18n.no_events || 'Ingen arrangementer.') + '</li>';
                return;
            }

            var html = '';
            state.events.forEach(function (ev, idx) {
                if (!ev.start) return;
                var d = new Date(ev.start * 1000);
                var monLabel = (months[d.getMonth()] || '').substr(0, 3);
                html += '<li class="bae-kalender__list-item" data-bae-event="' + idx + '">'
                    + '<div class="bae-kalender__list-date">'
                    + '<div class="bae-kalender__list-day">' + d.getDate() + '</div>'
                    + '<div class="bae-kalender__list-mon">' + escapeHtml(monLabel) + '</div>'
                    + '</div>'
                    + '<div class="bae-kalender__list-body">'
                    + '<div class="bae-kalender__list-title-row">'
                    + '<span class="bae-kalender__dot" style="background:' + escapeAttr(ev.color || '#2563eb') + '"></span>'
                    + '<span class="bae-kalender__list-name">' + escapeHtml(ev.title) + '</span>'
                    + '</div>'
                    + '<div class="bae-kalender__list-meta">'
                    + '<span>' + formatTime(ev) + '</span>'
                    + (ev.feed_name ? '<span class="bae-kalender__arrangor">📢 ' + escapeHtml(ev.feed_name) + '</span>' : '')
                    + formatLocation(ev.location)
                    + '</div>'
                    + '</div>'
                    + '</li>';
            });
            listEl.innerHTML = html;
            listEl.querySelectorAll('[data-bae-event]').forEach(function (li) {
                li.addEventListener('click', function () {
                    var idx = parseInt(li.getAttribute('data-bae-event'), 10);
                    openModal(state.events[idx]);
                });
            });
        }

        function showDayList(date) {
            var evs = eventsOnDate(date);
            if (!evs.length) return;
            var body = '<h3>' + date.getDate() + '. ' + (i18n.months[date.getMonth()] || '') + ' ' + date.getFullYear() + '</h3>';
            evs.forEach(function (ev) {
                body += '<div style="border-top:1px solid #e5e7eb;padding-top:0.75rem;margin-top:0.75rem">'
                    + '<strong>' + escapeHtml(ev.title) + '</strong><br>'
                    + '<span style="color:#6b7280;font-size:0.875rem">' + formatTime(ev) + (ev.location ? ' · ' + escapeHtml(ev.location) : '') + '</span>'
                    + (ev.url ? '<br><a href="' + escapeAttr(ev.url) + '" target="_blank" rel="noopener">' + escapeHtml(i18n.read_more || 'Mer info') + '</a>' : '')
                    + '</div>';
            });
            root.querySelector('[data-bae-modal-body]').innerHTML = body;
            root.querySelector('[data-bae-modal]').hidden = false;
        }

        function openModal(ev) {
            if (!ev) return;
            var start = new Date(ev.start * 1000);
            var end = ev.end ? new Date(ev.end * 1000) : null;
            var time = formatTime(ev);
            var html = '<h3>' + escapeHtml(ev.title) + '</h3>'
                + '<div class="bae-kalender__modal-meta">'
                + time
                + (ev.location ? ' · 📍 ' + escapeHtml(ev.location) : '')
                + '</div>'
                + (ev.feed_name ? '<div class="bae-kalender__modal-meta">' + escapeHtml(ev.feed_name) + '</div>' : '')
                + (ev.description ? '<div class="bae-kalender__modal-desc">' + escapeHtml(ev.description) + '</div>' : '')
                + (ev.url ? '<a class="bae-kalender__modal-cta" href="' + escapeAttr(ev.url) + '" target="_blank" rel="noopener">' + escapeHtml(i18n.read_more || 'Mer info') + '</a>' : '');
            root.querySelector('[data-bae-modal-body]').innerHTML = html;
            root.querySelector('[data-bae-modal]').hidden = false;
        }

        function closeModal() {
            var m = root.querySelector('[data-bae-modal]');
            if (m) m.hidden = true;
        }

        function formatTime(ev) {
            if (!ev.start) return '';
            var s = new Date(ev.start * 1000);
            var e = ev.end ? new Date(ev.end * 1000) : null;
            var months = i18n.months || [];
            var dateStr = s.getDate() + '. ' + (months[s.getMonth()] || '').toLowerCase() + ' ' + s.getFullYear();
            if (ev.all_day) {
                if (e && !sameDay(s, e)) {
                    return dateStr + ' – ' + e.getDate() + '. ' + (months[e.getMonth()] || '').toLowerCase() + ' (' + (i18n.all_day || 'hele dagen') + ')';
                }
                return dateStr + ' (' + (i18n.all_day || 'hele dagen') + ')';
            }
            var t = pad(s.getHours()) + ':' + pad(s.getMinutes());
            if (e && !sameDay(s, e)) {
                return dateStr + ' kl. ' + t + ' – ' + e.getDate() + '. ' + (months[e.getMonth()] || '').toLowerCase() + ' kl. ' + pad(e.getHours()) + ':' + pad(e.getMinutes());
            }
            if (e) {
                t += '–' + pad(e.getHours()) + ':' + pad(e.getMinutes());
            }
            return dateStr + ' kl. ' + t;
        }

        function label(group, key) {
            var dict = cfg[group] || {};
            return dict[key] || key;
        }
    }

    function sameDay(a, b) {
        return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
    }

    function pad(n) { return n < 10 ? '0' + n : '' + n; }

    function escapeHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }
    function escapeAttr(str) {
        return escapeHtml(str);
    }
})();
