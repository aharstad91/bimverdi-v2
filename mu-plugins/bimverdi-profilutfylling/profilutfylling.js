/*
 * Profilutfylling (krav 32-v1) – live-oppdatering av markering og teller.
 *
 * Serveren avgjør status ved sidevisning og ved lagring. Dette skriptet
 * fjerner bare markeringen mens brukeren skriver (regel 8), og legger den
 * tilbake hvis feltet tømmes igjen.
 *
 * TOM-regelen må være lik bv_profil_er_tom() i bimverdi-profilutfylling.php:
 * bare mellomrom, «-» eller «.» regnes som tomt.
 */
(function () {
    'use strict';

    // «0» regnes også som tomt, som i PHP (bv_profil_er_tom). Det fanger skjulte 0-verdier i wp-admin.
    var TOM = /^(?:[\s \-.–—]*|0)$/;

    function harVerdi(wrap) {
        if (wrap.getAttribute('data-bv-statisk') === '1') {
            return !wrap.classList.contains('bv-profil-tom');
        }
        var felt = wrap.querySelectorAll('input, textarea, select');
        var harFil = false;
        var valgt = false;
        for (var i = 0; i < felt.length; i++) {
            var el = felt[i];
            var type = (el.type || '').toLowerCase();
            if (type === 'file') {
                harFil = true;
                if (el.files && el.files.length) { valgt = true; }
                continue;
            }
            if (type === 'button' || type === 'submit' || el.disabled) { continue; }
            if (type === 'checkbox' || type === 'radio') {
                if (el.checked) { valgt = true; }
                continue;
            }
            if (type === 'hidden' && !el.name) { continue; }
            if (!TOM.test(el.value || '')) { valgt = true; }
        }
        // Bildefelt i Min side: allerede lagret bilde teller som utfylt.
        if (harFil && wrap.getAttribute('data-bv-lagret') === '1') { return true; }
        return valgt;
    }

    function oppdaterFelt(wrap) {
        var fylt = harVerdi(wrap);
        wrap.classList.toggle('bv-profil-tom', !fylt);
        var hint = wrap.querySelector('.bv-profil-hint');
        if (hint) { hint.hidden = fylt; }
        return fylt;
    }

    function alleFelt() {
        return Array.prototype.slice.call(document.querySelectorAll('.bv-profil-felt[data-bv-anbefalt]'));
    }

    function antallFylt(liste) {
        return liste.filter(function (w) { return !w.classList.contains('bv-profil-tom'); }).length;
    }

    // wp-admin: felt som ikke er ACF (Biografi, temagruppe-boksen).
    function merkEkstra() {
        var ekstra = window.bvProfilEkstra || [];
        ekstra.forEach(function (e) {
            var el = document.querySelector(e.velger);
            if (!el) { return; }
            el.classList.add('bv-profil-felt');
            if (!e.utfylt) { el.classList.add('bv-profil-tom'); }
            el.setAttribute('data-bv-anbefalt', e.nokkel);
            if (e.statisk) { el.setAttribute('data-bv-statisk', '1'); }
            if (!el.id || el.tagName === 'TR') { el.id = 'bv-felt-' + e.nokkel; }
            if (e.hint) {
                var mal = document.createElement('div');
                mal.innerHTML = e.hint;
                var hint = mal.firstElementChild;
                var maal = el.querySelector('td') || el.querySelector('.inside') || el;
                if (hint) { maal.appendChild(hint); }
            }
        });
    }

    function init() {
        merkEkstra();

        var felt = alleFelt();
        if (!felt.length && !document.querySelector('[data-bv-teller]')) { return; }

        // Koble hjelpeteksten til første skjemafelt for skjermlesere.
        felt.forEach(function (wrap) {
            var hint = wrap.querySelector('.bv-profil-hint');
            var input = wrap.querySelector('input:not([type=hidden]), textarea, select');
            if (hint && hint.id && input) {
                var d = input.getAttribute('aria-describedby');
                if (!d || d.split(' ').indexOf(hint.id) === -1) {
                    input.setAttribute('aria-describedby', (d ? d + ' ' : '') + hint.id);
                }
            }
        });

        var startFylt = antallFylt(felt);
        var tellere = Array.prototype.slice.call(document.querySelectorAll('[data-bv-teller]'));

        function oppdaterTellere() {
            var naa = alleFelt();
            var delta = antallFylt(naa) - startFylt;
            tellere.forEach(function (t) {
                var total = parseInt(t.getAttribute('data-total'), 10) || 0;
                var fylt = Math.min(total, (parseInt(t.getAttribute('data-fylt'), 10) || 0) + delta);
                var tall = t.querySelector('.bv-teller-fylt');
                if (tall) { tall.textContent = String(fylt); }
                t.hidden = fylt >= total;
                var lenke = t.querySelector('.bv-teller-lenke');
                if (lenke && lenke.getAttribute('data-bv-samme-side') === '1') {
                    var forste = naa.filter(function (w) { return w.classList.contains('bv-profil-tom'); })[0];
                    if (forste && forste.id) { lenke.setAttribute('href', '#' + forste.id); }
                }
            });
        }

        function vedEndring(ev) {
            var maal = ev && ev.target;
            if (!maal || !maal.closest) { return; }
            var wrap = maal.closest('.bv-profil-felt[data-bv-anbefalt]');
            if (!wrap) { return; }
            oppdaterFelt(wrap);
            oppdaterTellere();
        }

        // jQuery fanger også endringer ACF utløser med .trigger('change') (bildevelgeren).
        if (window.jQuery) {
            window.jQuery(document).on('input change', function (ev) { vedEndring(ev); });
        } else {
            document.addEventListener('input', vedEndring, true);
            document.addEventListener('change', vedEndring, true);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
