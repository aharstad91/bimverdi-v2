<?php
/**
 * Min Side - Ny lukket melding med «Til»-felt (krav 31 v4, runde C del 2)
 *
 * /min-side/meldinger/ny/?til[]=ID&til[]=ID&sok=…&fra=ID
 *
 * Vises i stedet for v3-skjemaet når bv_meldinger_kan_flere() er sann
 * (bryteren bimverdi_meldinger_flere_mottakere, eller administrator).
 * Valgte mottakere ligger i adressen, så alt virker uten JS (B-002): «Legg til»
 * og × er vanlige lenker. JS gir treff mens du skriver, og tar vare på teksten
 * i feltet når du legger til eller fjerner en person.
 *
 * Sending: POST med til[] til handleren i mu-plugins/bimverdi-meldinger.php.
 *
 * @package BimVerdi_Theme
 */

if (!defined('ABSPATH')) exit;

$bruker_id = get_current_user_id();
$liste_url = home_url('/min-side/meldinger/');
$maks      = (int) BIMVERDI_MELDINGER_MAKS_MOTTAKERE;

// Valgte mottakere fra adressen. Bare personer som finnes og kan bruke meldinger.
$valgte = array_values(array_filter(
    bv_meldinger_les_mottakere(isset($_GET['til']) ? wp_unslash($_GET['til']) : array(), $bruker_id),
    function ($id) {
        return (bool) get_userdata($id) && bv_meldinger_kan_bruke($id);
    }
));
$fra        = isset($_GET['fra']) ? (int) $_GET['fra'] : 0;
$gjelder_id = $valgte ? bv_meldinger_gjelder_gyldig($fra, $bruker_id, $valgte) : 0;
$sok        = isset($_GET['sok']) ? trim(sanitize_text_field(wp_unslash($_GET['sok']))) : '';

// Feil fra forrige innsending.
$feilkode  = isset($_GET['bv_feil']) ? sanitize_key(wp_unslash($_GET['bv_feil'])) : '';
$feilet    = isset($_GET['feilet']) ? array_map('intval', explode(',', (string) wp_unslash($_GET['feilet']))) : array();
$feiltekst = '';
if ($feilkode === 'utlopt') {
    $feiltekst = __('Skjemaet utløp. Prøv igjen.', 'bimverdi');
} elseif ($feilkode !== '' && $feilkode !== 'tar_ikke_imot') {
    $feiltekst = bv_meldinger_feiltekst($feilkode);
}

// Hvem kan ikke nås nå? Markeres på brikken, og Send er av til de er fjernet.
$sperret = array_values(array_intersect($feilet, $valgte));
if ($valgte) {
    $kan = bv_kan_starte_samtale($bruker_id, $valgte);
    if (is_wp_error($kan)) {
        $data = $kan->get_error_data();
        if (!empty($data['feilet'])) {
            $sperret = array_values(array_unique(array_merge($sperret, array_map('intval', $data['feilet']))));
        } elseif ($feiltekst === '' && $kan->get_error_code() !== 'bv_melding_for_mange') {
            $feiltekst = $kan->get_error_message();
        }
    }
}

// Utkast som skal tilbake i feltet etter en feil.
$utkast_nokkel = 'bv_meld_utkast_ny_' . $bruker_id . '_' . bv_meldinger_nokkel($valgte);
$utkast = (string) get_transient($utkast_nokkel);
if ($utkast !== '') {
    delete_transient($utkast_nokkel);
}

// Samtalen som finnes fra før, med nøyaktig de samme personene.
$traad_fra_for = $valgte ? bv_meldinger_traad_for_sett(array_merge(array($bruker_id), $valgte)) : null;

$treff = ($sok !== '' && count($valgte) < $maks) ? bv_meldinger_sok_mottakere($bruker_id, $sok, $valgte) : array();

get_template_part('parts/components/page-header', null, [
    'title'       => __('Ny lukket melding', 'bimverdi'),
    'description' => sprintf(__('Send til 1–%d personer. Søk på navn eller foretak.', 'bimverdi'), $maks),
    'actions'     => [[
        'text'    => __('Alle lukkede meldinger', 'bimverdi'),
        'url'     => $liste_url,
        'variant' => 'secondary',
        'icon'    => 'arrow-left',
    ]],
]);
?>
<div class="bv-ny">
    <!-- «Til»: valgte mottakere som brikker -->
    <div class="bv-til">
        <p class="bv-ny__etikett" id="bv-til-etikett"><?php esc_html_e('Til', 'bimverdi'); ?></p>
        <?php if ($valgte): ?>
            <ul class="bv-til__brikker" aria-labelledby="bv-til-etikett">
                <?php foreach ($valgte as $id):
                    $navn    = bv_meldinger_navn($id);
                    $foretak = bv_meldinger_foretaksnavn($id);
                    $uten    = array_values(array_diff($valgte, array($id)));
                    $er_sperret = in_array($id, $sperret, true); ?>
                    <li class="bv-til__brikke<?php echo $er_sperret ? ' bv-til__brikke--sperret' : ''; ?>">
                        <span class="bv-til__navn"><?php echo esc_html($navn); ?></span>
                        <?php if ($foretak !== ''): ?><span class="bv-til__foretak"><?php echo esc_html(html_entity_decode($foretak, ENT_QUOTES, 'UTF-8')); ?></span><?php endif; ?>
                        <a class="bv-til__fjern" href="<?php echo esc_url(bv_meldinger_ny_url($uten, $fra)); ?>"
                           aria-label="<?php echo esc_attr(sprintf(__('Fjern %s', 'bimverdi'), $navn)); ?>">×</a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php foreach ($sperret as $id): ?>
                <p class="bv-ny__feil" role="alert">
                    <?php echo esc_html(bv_meldinger_feiltekst('tar_ikke_imot', $id)); ?>
                    <?php esc_html_e('Fjern personen før du sender.', 'bimverdi'); ?>
                </p>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="bv-ny__hjelp bv-til__tom"><?php esc_html_e('Ingen valgt ennå.', 'bimverdi'); ?></p>
        <?php endif; ?>

        <?php if (count($valgte) < $maks): ?>
            <form method="get" action="<?php echo esc_url(home_url('/min-side/meldinger/ny/')); ?>" class="bv-ny__sok" role="search">
                <?php foreach ($valgte as $id): ?>
                    <input type="hidden" name="til[]" value="<?php echo (int) $id; ?>">
                <?php endforeach; ?>
                <?php if ($fra): ?><input type="hidden" name="fra" value="<?php echo (int) $fra; ?>"><?php endif; ?>
                <label for="bv-ny-sok" class="bv-ny__skjult"><?php esc_html_e('Navn eller foretak', 'bimverdi'); ?></label>
                <div class="bv-ny__sokrad">
                    <input type="search" id="bv-ny-sok" name="sok" minlength="2" maxlength="60" required
                           value="<?php echo esc_attr($sok); ?>" class="bv-ny__felt" autocomplete="off"
                           placeholder="<?php echo esc_attr($valgte ? __('Legg til en person til', 'bimverdi') : __('Navn eller foretak', 'bimverdi')); ?>">
                    <button type="submit" class="bv-btn bv-btn--secondary px-6 py-2.5 text-sm font-semibold rounded-lg"><?php esc_html_e('Søk', 'bimverdi'); ?></button>
                </div>
                <p class="bv-ny__hjelp"><?php esc_html_e('Minst 2 tegn. Du finner bare personer som tar imot lukkede meldinger.', 'bimverdi'); ?></p>
            </form>

            <div id="bv-ny-resultat" aria-live="polite">
            <?php if ($sok !== ''): ?>
                <?php if (mb_strlen($sok, 'UTF-8') < 2): ?>
                    <p class="bv-ny__sperre"><?php esc_html_e('Skriv minst 2 tegn.', 'bimverdi'); ?></p>
                <?php elseif (!$treff): ?>
                    <p class="bv-ny__sperre"><?php echo esc_html(sprintf(__('Ingen treff på «%s».', 'bimverdi'), $sok)); ?></p>
                <?php else: ?>
                    <ul class="bv-ny__treff">
                        <?php foreach ($treff as $t): ?>
                            <li class="bv-ny__rad">
                                <span>
                                    <span class="bv-ny__navn"><?php echo esc_html($t['navn']); ?></span>
                                    <?php if ($t['foretak'] !== ''): ?><span class="bv-ny__foretak"><?php echo esc_html($t['foretak']); ?></span><?php endif; ?>
                                </span>
                                <a class="bv-ny__lenke" href="<?php echo esc_url(bv_meldinger_ny_url(array_merge($valgte, array($t['id'])), $fra)); ?>"><?php esc_html_e('Legg til', 'bimverdi'); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (count($treff) >= 20): ?>
                        <p class="bv-ny__hjelp"><?php esc_html_e('Viser de 20 første treffene. Skriv mer for å snevre inn.', 'bimverdi'); ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="bv-ny__hjelp"><?php echo esc_html(sprintf(__('Du kan sende til maks %d personer.', 'bimverdi'), $maks)); ?></p>
        <?php endif; ?>
    </div>

    <?php if ($traad_fra_for && count($valgte) === 1): ?>
        <p class="bv-ny__info">
            <?php echo esc_html(sprintf(
                __('Du har en samtale med %1$s fra før. Sender du bare til %1$s, havner meldingen der.', 'bimverdi'),
                bv_meldinger_navn($valgte[0])
            )); ?>
            <a class="bv-ny__lenke" href="<?php echo esc_url(bv_meldinger_traad_url($traad_fra_for->id) . '#svar'); ?>"><?php esc_html_e('Gå til samtalen', 'bimverdi'); ?></a>
        </p>
    <?php elseif ($traad_fra_for): ?>
        <p class="bv-ny__info">
            <?php esc_html_e('Dere har en samtale fra før. Meldingen havner der.', 'bimverdi'); ?>
            <a class="bv-ny__lenke" href="<?php echo esc_url(bv_meldinger_traad_url($traad_fra_for->id) . '#svar'); ?>"><?php esc_html_e('Gå til samtalen', 'bimverdi'); ?></a>
        </p>
    <?php endif; ?>

    <!-- Selve meldingen -->
    <form method="post" action="" class="bv-ny__skjema" id="bv-ny-skjema">
        <?php wp_nonce_field('bv_melding_ny'); ?>
        <input type="hidden" name="bv_melding_ny" value="1">
        <?php foreach ($valgte as $id): ?>
            <input type="hidden" name="til[]" value="<?php echo (int) $id; ?>">
        <?php endforeach; ?>
        <?php if ($gjelder_id): ?>
            <input type="hidden" name="gjelder" value="<?php echo (int) $gjelder_id; ?>">
            <?php echo bv_meldinger_gjelder_html($gjelder_id, 'bv-gjelder bv-gjelder--skjema'); ?>
        <?php endif; ?>

        <?php if ($feiltekst !== ''): ?>
            <p class="bv-ny__feil" role="alert"><?php echo esc_html($feiltekst); ?></p>
        <?php endif; ?>

        <?php if (count($valgte) > 1): ?>
            <p class="bv-ny__varsel"><?php esc_html_e('Alle mottakerne ser hverandres navn og foretak, og alle svar.', 'bimverdi'); ?></p>
        <?php endif; ?>

        <label for="bv-ny-tekst" class="bv-ny__etikett"><?php esc_html_e('Melding', 'bimverdi'); ?></label>
        <textarea id="bv-ny-tekst" name="tekst" rows="6" maxlength="<?php echo (int) BIMVERDI_MELDINGER_MAKS_TEGN; ?>"
                  class="bv-ny__felt" required><?php echo esc_textarea($utkast); ?></textarea>
        <p class="bv-ny__hjelp"><?php esc_html_e('Ren tekst, maks 5 000 tegn. Mottakerne får varsel på Min Side og på e-post. E-postadressen din vises ikke.', 'bimverdi'); ?></p>

        <?php if (!$valgte): ?>
            <p class="bv-ny__hjelp" id="bv-ny-mangler"><?php esc_html_e('Velg minst én mottaker.', 'bimverdi'); ?></p>
        <?php endif; ?>
        <button type="submit" class="bv-btn bv-btn--primary px-6 py-2.5 text-sm font-semibold rounded-lg"
                <?php echo (!$valgte || $sperret) ? 'disabled aria-disabled="true"' : ''; ?>>
            <?php esc_html_e('Send', 'bimverdi'); ?>
        </button>
    </form>
</div>

<script>
// B-002: JS for interaksjon. Uten JS virker søk, «Legg til» og × som vanlige lenker.
(function () {
    var tekstfelt = document.getElementById('bv-ny-tekst');
    var skjema    = document.getElementById('bv-ny-skjema');
    var lagring   = 'bv-ny-utkast';

    // Ta vare på teksten når siden lastes på nytt ved «Legg til» eller ×.
    try {
        if (tekstfelt && tekstfelt.value === '' && sessionStorage.getItem(lagring)) {
            tekstfelt.value = sessionStorage.getItem(lagring);
        }
        if (tekstfelt) {
            tekstfelt.addEventListener('input', function () { sessionStorage.setItem(lagring, tekstfelt.value); });
        }
        if (skjema) {
            skjema.addEventListener('submit', function () { sessionStorage.removeItem(lagring); });
        }
    } catch (e) {}

    // Treff mens du skriver.
    var felt = document.getElementById('bv-ny-sok');
    var boks = document.getElementById('bv-ny-resultat');
    if (!felt || !boks || !window.fetch) return;
    var api    = <?php echo wp_json_encode(rest_url('bimverdi/v1/meldinger/mottakere')); ?>;
    var nonce  = <?php echo wp_json_encode(wp_create_nonce('wp_rest')); ?>;
    var nyUrl  = <?php echo wp_json_encode(home_url('/min-side/meldinger/ny/')); ?>;
    var valgte = <?php echo wp_json_encode(array_values($valgte)); ?>;
    var fra    = <?php echo (int) $fra; ?>;
    var tekst = {
        leggTil: <?php echo wp_json_encode(__('Legg til', 'bimverdi')); ?>,
        ingen:   <?php echo wp_json_encode(__('Ingen treff på «%s».', 'bimverdi')); ?>,
        mange:   <?php echo wp_json_encode(__('Viser de 20 første treffene. Skriv mer for å snevre inn.', 'bimverdi')); ?>,
        feil:    <?php echo wp_json_encode(__('Søket feilet. Trykk «Søk» for å prøve igjen.', 'bimverdi')); ?>
    };
    var tidtaker = null, siste = '';

    function adresse(ider, sok) {
        var deler = ider.map(function (id) { return 'til%5B%5D=' + encodeURIComponent(id); });
        if (fra) deler.push('fra=' + fra);
        if (sok) deler.push('sok=' + encodeURIComponent(sok));
        return nyUrl + (deler.length ? (nyUrl.indexOf('?') === -1 ? '?' : '&') + deler.join('&') : '');
    }
    function el(tag, klasse, innhold) {
        var e = document.createElement(tag);
        if (klasse) e.className = klasse;
        if (innhold) e.textContent = innhold;
        return e;
    }
    function vis(sok, treff) {
        boks.innerHTML = '';
        if (!treff.length) {
            boks.appendChild(el('p', 'bv-ny__sperre', tekst.ingen.replace('%s', sok)));
            return;
        }
        var ul = el('ul', 'bv-ny__treff');
        treff.forEach(function (t) {
            var li = el('li', 'bv-ny__rad'), span = el('span');
            span.appendChild(el('span', 'bv-ny__navn', t.navn));
            if (t.foretak) span.appendChild(el('span', 'bv-ny__foretak', t.foretak));
            var a = el('a', 'bv-ny__lenke', tekst.leggTil);
            a.href = adresse(valgte.concat([t.id]), '');
            li.appendChild(span); li.appendChild(a); ul.appendChild(li);
        });
        boks.appendChild(ul);
        if (treff.length >= 20) boks.appendChild(el('p', 'bv-ny__hjelp', tekst.mange));
    }
    function sok() {
        var q = felt.value.trim();
        if (q === siste) return;
        siste = q;
        if (q.length < 2) { boks.innerHTML = ''; return; }
        var url = api + (api.indexOf('?') === -1 ? '?' : '&') + 'sok=' + encodeURIComponent(q)
            + valgte.map(function (id) { return '&utelat%5B%5D=' + encodeURIComponent(id); }).join('');
        fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': nonce }
        }).then(function (r) {
            if (!r.ok) throw new Error(r.status);
            return r.json();
        }).then(function (data) {
            if (felt.value.trim() !== q) return; // Utdatert svar.
            vis(q, Array.isArray(data) ? data : []);
            try { history.replaceState(null, '', adresse(valgte, q)); } catch (e) {}
        }).catch(function () {
            boks.innerHTML = '';
            boks.appendChild(el('p', 'bv-ny__sperre', tekst.feil));
        });
    }
    felt.addEventListener('input', function () {
        clearTimeout(tidtaker);
        tidtaker = setTimeout(sok, 300);
    });
})();
</script>

<style>
.bv-ny { max-width: 760px; }
.bv-ny__etikett { display: block; margin: 0 0 8px; font-size: 14px; font-weight: 600; color: #1A1A1A; }
.bv-ny__felt { display: block; width: 100%; box-sizing: border-box; padding: 12px 16px; border: 1px solid #E5E0D5; border-radius: 8px; font: inherit; color: #1A1A1A; background: #FFFFFF; }
.bv-ny__felt:focus { outline: 2px solid #FF8B5E; outline-offset: 0; border-color: transparent; }
.bv-ny__sokrad { display: flex; gap: 12px; align-items: stretch; }
.bv-ny__sokrad .bv-ny__felt { flex: 1; }
.bv-ny__hjelp { margin: 6px 0 16px; font-size: 12px; color: #888888; }
.bv-ny__feil { margin: 0 0 12px; color: #B91C1C; font-size: 15px; }
.bv-ny__sperre { padding: 16px 0; border-top: 1px solid #E5E0D5; color: #5A5A5A; }
.bv-ny__info { margin: 0 0 24px; padding: 12px 0; border-top: 1px solid #E5E0D5; border-bottom: 1px solid #E5E0D5; font-size: 15px; color: #1A1A1A; }
.bv-ny__varsel { margin: 0 0 12px; font-size: 14px; color: #57534E; }
.bv-ny__treff { list-style: none; margin: 8px 0 0; padding: 0; border-top: 1px solid #E5E0D5; }
.bv-ny__rad { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: baseline; gap: 6px 16px; padding: 14px 0; border-bottom: 1px solid #E5E0D5; }
.bv-ny__navn { font-weight: 600; color: #1A1A1A; margin-right: 10px; }
.bv-ny__foretak { font-size: 14px; color: #5A5A5A; }
.bv-ny__lenke { font-size: 14px; font-weight: 500; color: #1A1A1A; text-decoration: underline; text-decoration-color: #D6D1C6; }
.bv-ny__lenke:hover { text-decoration-color: #1A1A1A; }
.bv-ny__skjema { margin-top: 32px; padding-top: 24px; border-top: 1px solid #E5E0D5; }
.bv-ny__skjema button[disabled] { opacity: .5; cursor: not-allowed; }
.bv-ny__skjult { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
.bv-til { margin-bottom: 24px; }
.bv-til__brikker { list-style: none; display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 12px; padding: 0; }
.bv-til__brikke { display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 2px 8px; max-width: 100%; padding: 6px 6px 6px 12px; border: 1px solid #D6D1C6; border-radius: 8px; background: #FFFFFF; font-size: 14px; }
.bv-til__brikke--sperret { border-color: #B91C1C; background: #FEF2F2; }
.bv-til__navn { font-weight: 600; color: #1A1A1A; overflow-wrap: anywhere; }
.bv-til__foretak { color: #5A5A5A; font-size: 13px; overflow-wrap: anywhere; }
.bv-til__fjern { display: inline-flex; align-items: center; justify-content: center; min-width: 28px; min-height: 28px; border-radius: 6px; color: #57534E; font-size: 18px; line-height: 1; text-decoration: none; }
.bv-til__fjern:hover { background: #F5F5F4; color: #1A1A1A; }
.bv-til__fjern:focus-visible { outline: 2px solid #FF8B5E; outline-offset: 1px; }
.bv-til__tom { margin-top: 0; }
.bv-gjelder { margin: 0 0 16px; font-size: 14px; color: #5A5A5A; }
.bv-gjelder a { color: #1A1A1A; text-decoration: underline; text-decoration-color: #D6D1C6; }
.bv-gjelder a:hover { text-decoration-color: #1A1A1A; }
@media (max-width: 600px) {
    .bv-ny__sokrad { flex-direction: column; }
}
</style>
