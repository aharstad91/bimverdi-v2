<?php
/**
 * Min Side - Én samtale (krav 31, runde A)
 *
 * /min-side/meldinger/traad/?id=123. Bare deltakerne ser samtalen. I samtaler
 * med flere (krav 31 v4) vises alle deltakerne, og man kan forlate samtalen.
 * Å åpne siden markerer motpartens meldinger som lest. Svar sendes med
 * vanlig POST (håndteres i mu-plugins/bimverdi-meldinger.php).
 *
 * @package BimVerdi_Theme
 */

if (!defined('ABSPATH')) exit;

$bruker_id = get_current_user_id();

if (!function_exists('bv_meldinger_hent_traad') || !bv_meldinger_klar()) {
    echo '<p>' . esc_html__('Meldinger er ikke tilgjengelig akkurat nå.', 'bimverdi') . '</p>';
    return;
}

if (!bv_meldinger_kan_bruke($bruker_id)) {
    get_template_part('parts/components/block-vegg', null, [
        'oppgave_label' => 'lukkede meldinger',
        'tekst'         => bv_meldinger_vegg_tekst(),
        'retry_url'     => home_url('/min-side/?retry=1'),
    ]);
    return;
}

$traad_id  = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$traad     = bv_meldinger_hent_traad($traad_id);
$liste_url = home_url('/min-side/meldinger/');

if (!bv_meldinger_er_deltaker($traad, $bruker_id)) : ?>
    <?php get_template_part('parts/components/page-header', null, [
        'title' => __('Lukkede meldinger', 'bimverdi'),
    ]); ?>
    <p style="color: #5A5A5A;"><?php esc_html_e('Fant ikke samtalen.', 'bimverdi'); ?>
        <a href="<?php echo esc_url($liste_url); ?>" style="color: #1A1A1A; text-decoration: underline;"><?php esc_html_e('Tilbake til lukkede meldinger', 'bimverdi'); ?></a></p>
    <?php
    return;
endif;

bv_meldinger_marker_lest($bruker_id, $traad_id);

// Samtale med flere enn to (krav 31 v4)? Den som har forlatt, ser samtalen
// fram til hen gikk ut, uten svarfelt.
$gruppe      = bv_meldinger_er_gruppe($traad);
$meg         = bv_meldinger_deltaker($traad_id, $bruker_id);
$har_forlatt = $meg && $meg->forlatt !== null;
$andre       = []; // [id => forlatt?]
foreach (bv_meldinger_deltakere($traad_id) as $rad) {
    if ((int) $rad->user_id !== $bruker_id) {
        $andre[(int) $rad->user_id] = $rad->forlatt !== null;
    }
}
$aktive_andre = array_keys(array_filter($andre, function ($forlatt) { return !$forlatt; }));

$motpart_id      = bv_meldinger_motpart($traad, $bruker_id);
$motpart_navn    = $gruppe ? bv_meldinger_navneliste(array_keys($andre)) : bv_meldinger_navn($motpart_id);
$motpart_foretak = $gruppe ? '' : bv_meldinger_foretaksnavn($motpart_id);
$meldinger       = bv_meldinger_i_traad($traad_id, $har_forlatt ? (int) $meg->forlatt_melding_id : 0);
// «Gjelder» må være synlig for alle som får svaret.
$gjelder_mot     = $gruppe ? $aktive_andre : $motpart_id;

// Kan brukeren svare nå? Viser årsaken i stedet for skjemaet hvis ikke.
$kan_svare = $gruppe ? bv_kan_skrive_i_traad($bruker_id, $traad) : bv_kan_sende_melding($bruker_id, $motpart_id);
$sperre    = is_wp_error($kan_svare) && $kan_svare->get_error_code() !== 'bv_melding_for_mange'
    ? $kan_svare->get_error_message()
    : '';

// Feil fra forrige innsending, og eventuelt utkast som skal tilbake i feltet.
$feilkode = isset($_GET['bv_feil']) ? sanitize_key(wp_unslash($_GET['bv_feil'])) : '';
$feiltekst = '';
if ($feilkode !== '') {
    $feiltekst = $feilkode === 'utlopt'
        ? __('Skjemaet utløp. Prøv igjen.', 'bimverdi')
        : bv_meldinger_feiltekst($feilkode, $motpart_id);
}
$utkast_nokkel = 'bv_meld_utkast_' . $bruker_id . '_' . $traad_id;
$utkast = (string) get_transient($utkast_nokkel);
if ($utkast !== '') {
    delete_transient($utkast_nokkel);
}

if ($gruppe) {
    $undertittel = __('Samtale med flere. Alle deltakerne ser alle meldingene.', 'bimverdi');
} else {
    $undertittel = $motpart_foretak !== ''
        ? sprintf(__('Samtale med %1$s i %2$s', 'bimverdi'), $motpart_navn, $motpart_foretak)
        : sprintf(__('Samtale med %s', 'bimverdi'), $motpart_navn);
}
?>

<?php get_template_part('parts/components/page-header', null, [
    'title'       => $motpart_navn,
    'description' => $undertittel,
    'actions'     => [[
        'text'    => __('Alle lukkede meldinger', 'bimverdi'),
        'url'     => $liste_url,
        'variant' => 'secondary',
        'icon'    => 'arrow-left',
    ]],
]); ?>

<div class="bv-samtale">
    <?php if ($gruppe): ?>
        <!-- Alle deltakerne med navn og foretak (krav 31 v4) -->
        <ul class="bv-samtale__deltakere" aria-label="<?php esc_attr_e('Deltakere', 'bimverdi'); ?>">
            <li class="bv-samtale__deltaker"><span class="bv-samtale__avsender"><?php esc_html_e('Du', 'bimverdi'); ?></span><?php if ($har_forlatt): ?> <span class="bv-samtale__foretak"><?php esc_html_e('(har forlatt)', 'bimverdi'); ?></span><?php endif; ?></li>
            <?php foreach ($andre as $id => $forlatt): $foretak = bv_meldinger_foretaksnavn($id); ?>
                <li class="bv-samtale__deltaker">
                    <span class="bv-samtale__avsender"><?php echo esc_html(bv_meldinger_navn($id)); ?></span>
                    <?php if ($foretak !== ''): ?><span class="bv-samtale__foretak"><?php echo esc_html(html_entity_decode($foretak, ENT_QUOTES, 'UTF-8')); ?></span><?php endif; ?>
                    <?php if ($forlatt): ?><span class="bv-samtale__foretak"><?php esc_html_e('(har forlatt)', 'bimverdi'); ?></span><?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <ol class="bv-samtale__liste">
        <?php $antall = count($meldinger); foreach ($meldinger as $i => $m): $fra_meg = $m['avsender_id'] === $bruker_id; ?>
            <?php if ($m['type'] === 'forlatt'): ?>
                <li class="bv-samtale__system"<?php echo ($i === $antall - 1) ? ' id="siste"' : ''; ?>>
                    <?php echo esc_html($fra_meg
                        ? __('Du har forlatt samtalen.', 'bimverdi')
                        : sprintf(__('%s har forlatt samtalen.', 'bimverdi'), $m['avsender'])); ?>
                    <time class="bv-samtale__tid" datetime="<?php echo esc_attr(mysql2date('c', $m['opprettet'])); ?>"><?php echo esc_html(bv_meldinger_tid($m['opprettet'])); ?></time>
                </li>
                <?php continue; ?>
            <?php endif; ?>
            <li class="bv-samtale__melding<?php echo $fra_meg ? ' bv-samtale__melding--meg' : ''; ?>"<?php echo ($i === $antall - 1) ? ' id="siste"' : ''; ?>>
                <div class="bv-samtale__meta">
                    <span class="bv-samtale__avsender"><?php echo $fra_meg ? esc_html__('Du', 'bimverdi') : esc_html($m['avsender']); ?></span>
                    <?php if (!$fra_meg && $m['foretak'] !== ''): ?>
                        <span class="bv-samtale__foretak"><?php echo esc_html($m['foretak']); ?></span>
                    <?php endif; ?>
                    <time class="bv-samtale__tid" datetime="<?php echo esc_attr(mysql2date('c', $m['opprettet'])); ?>"><?php echo esc_html(bv_meldinger_tid($m['opprettet'])); ?></time>
                </div>
                <?php if (!empty($m['gjelder_id']) && bv_meldinger_gjelder_gyldig($m['gjelder_id'], $bruker_id, $gruppe ? array_keys($andre) : $motpart_id)) {
                    echo bv_meldinger_gjelder_html($m['gjelder_id'], 'bv-gjelder');
                } ?>
                <div class="bv-samtale__tekst"><?php echo nl2br(esc_html($m['tekst'])); ?></div>
            </li>
        <?php endforeach; ?>
    </ol>

    <?php if (isset($_GET['sendt']) && $feiltekst === ''): ?>
        <p class="bv-samtale__ok" role="status"><?php esc_html_e('Meldingen er sendt.', 'bimverdi'); ?></p>
    <?php endif; ?>

    <?php if ($sperre !== ''): ?>
        <p class="bv-samtale__sperre"><?php echo esc_html($sperre); ?></p>
    <?php else: ?>
        <form method="post" action="" class="bv-samtale__skjema" id="svar">
            <?php wp_nonce_field('bv_melding_svar_' . $traad_id); ?>
            <input type="hidden" name="bv_melding_svar" value="1">
            <input type="hidden" name="traad_id" value="<?php echo (int) $traad_id; ?>">
            <?php
            // «Gjelder»: kom brukeren fra en knapp på en side, følger siden med svaret.
            $gjelder_id = (isset($_GET['fra']) && !isset($_GET['sendt']))
                ? bv_meldinger_gjelder_gyldig((int) $_GET['fra'], $bruker_id, $gjelder_mot)
                : 0;
            if ($gjelder_id): ?>
                <input type="hidden" name="gjelder" value="<?php echo (int) $gjelder_id; ?>">
                <?php echo bv_meldinger_gjelder_html($gjelder_id, 'bv-gjelder bv-gjelder--skjema'); ?>
            <?php endif; ?>

            <?php if ($feiltekst !== ''): ?>
                <p class="bv-samtale__feil" role="alert"><?php echo esc_html($feiltekst); ?></p>
            <?php endif; ?>

            <label for="bv-melding-tekst" class="bv-samtale__etikett"><?php esc_html_e('Svar', 'bimverdi'); ?></label>
            <textarea id="bv-melding-tekst" name="tekst" rows="5" maxlength="<?php echo (int) BIMVERDI_MELDINGER_MAKS_TEGN; ?>"
                      class="bv-samtale__felt" required><?php echo esc_textarea($utkast); ?></textarea>
            <p class="bv-samtale__hjelp"><?php echo esc_html($gruppe
                ? __('Ren tekst, maks 5 000 tegn. Alle i samtalen får varsel på Min Side og på e-post.', 'bimverdi')
                : __('Ren tekst, maks 5 000 tegn. Mottakeren får varsel på Min Side og på e-post.', 'bimverdi')); ?></p>

            <button type="submit" class="bv-btn bv-btn--primary px-6 py-2.5 text-sm font-semibold rounded-lg">
                <?php esc_html_e('Send', 'bimverdi'); ?>
            </button>
        </form>
    <?php endif; ?>

    <?php if (!$har_forlatt): ?>
    <!-- Skjul samtale (krav 31 v2) og Forlat samtalen (krav 31 v4): bekreftelse på samme side, ingen JS -->
    <div class="bv-samtale__skjul">
        <?php if (isset($_GET['skjul'])): ?>
            <form method="post" action="" class="bv-samtale__bekreft">
                <?php wp_nonce_field('bv_melding_skjul_' . $traad_id); ?>
                <input type="hidden" name="bv_melding_skjul" value="1">
                <input type="hidden" name="traad_id" value="<?php echo (int) $traad_id; ?>">
                <p class="bv-samtale__bekreft-tekst">
                    <?php echo esc_html($gruppe
                        ? __('Skjule samtalen? Den forsvinner fra innboksen din. De andre beholder sin kopi.', 'bimverdi')
                        : sprintf(
                            __('Skjule samtalen med %1$s? Den forsvinner fra innboksen din. %1$s beholder sin kopi.', 'bimverdi'),
                            $motpart_navn
                        )); ?>
                </p>
                <button type="submit" class="bv-btn bv-btn--primary px-6 py-2.5 text-sm font-semibold rounded-lg"><?php esc_html_e('Skjul', 'bimverdi'); ?></button>
                <a class="bv-samtale__avbryt" href="<?php echo esc_url(bv_meldinger_traad_url($traad_id)); ?>"><?php esc_html_e('Avbryt', 'bimverdi'); ?></a>
            </form>
        <?php elseif ($gruppe && isset($_GET['forlat'])): ?>
            <form method="post" action="" class="bv-samtale__bekreft" id="forlat">
                <?php wp_nonce_field('bv_melding_forlat_' . $traad_id); ?>
                <input type="hidden" name="bv_melding_forlat" value="1">
                <input type="hidden" name="traad_id" value="<?php echo (int) $traad_id; ?>">
                <p class="bv-samtale__bekreft-tekst">
                    <?php esc_html_e('Forlate samtalen? Du får ikke flere meldinger herfra og kan ikke skrive mer. Det du har skrevet, blir stående. De andre ser at du har gått ut.', 'bimverdi'); ?>
                </p>
                <button type="submit" class="bv-btn bv-btn--primary px-6 py-2.5 text-sm font-semibold rounded-lg"><?php esc_html_e('Forlat', 'bimverdi'); ?></button>
                <a class="bv-samtale__avbryt" href="<?php echo esc_url(bv_meldinger_traad_url($traad_id)); ?>"><?php esc_html_e('Avbryt', 'bimverdi'); ?></a>
            </form>
        <?php else: ?>
            <a class="bv-samtale__skjul-lenke" href="<?php echo esc_url(add_query_arg('skjul', '1', bv_meldinger_traad_url($traad_id)) . '#skjul'); ?>" id="skjul"><?php esc_html_e('Skjul samtale', 'bimverdi'); ?></a>
            <?php if ($gruppe): ?>
                <a class="bv-samtale__skjul-lenke" href="<?php echo esc_url(add_query_arg('forlat', '1', bv_meldinger_traad_url($traad_id)) . '#forlat'); ?>"><?php esc_html_e('Forlat samtalen', 'bimverdi'); ?></a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<style>
.bv-samtale { max-width: 760px; }
.bv-samtale__liste { list-style: none; margin: 0 0 32px; padding: 0; border-top: 1px solid #E5E0D5; }
.bv-samtale__melding { padding: 16px 0; border-bottom: 1px solid #E5E0D5; }
.bv-samtale__melding--meg { padding-left: 24px; }
.bv-samtale__meta { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; margin-bottom: 6px; }
.bv-samtale__avsender { font-weight: 600; color: #1A1A1A; }
.bv-samtale__melding--meg .bv-samtale__avsender { color: #57534E; }
.bv-samtale__foretak { font-size: 14px; color: #5A5A5A; }
.bv-samtale__tid { margin-left: auto; font-size: 13px; color: #78716C; white-space: nowrap; }
.bv-samtale__tekst { font-size: 16px; line-height: 1.6; color: #1A1A1A; overflow-wrap: anywhere; }
.bv-samtale__ok { margin: 0 0 16px; color: #166534; font-size: 15px; }
.bv-samtale__sperre { padding: 16px 0; border-top: 1px solid #E5E0D5; color: #5A5A5A; }
.bv-samtale__feil { margin: 0 0 12px; color: #B91C1C; font-size: 15px; }
.bv-samtale__etikett { display: block; margin-bottom: 8px; font-size: 14px; font-weight: 600; color: #1A1A1A; }
.bv-samtale__felt { display: block; width: 100%; box-sizing: border-box; padding: 12px 16px; border: 1px solid #E5E0D5; border-radius: 8px; font: inherit; color: #1A1A1A; }
.bv-samtale__felt:focus { outline: 2px solid #FF8B5E; outline-offset: 0; border-color: transparent; }
.bv-samtale__hjelp { margin: 6px 0 16px; font-size: 12px; color: #888888; }
.bv-gjelder { margin: 0 0 6px; font-size: 14px; color: #5A5A5A; }
.bv-gjelder--skjema { margin-bottom: 12px; }
.bv-gjelder a { color: #1A1A1A; text-decoration: underline; text-decoration-color: #D6D1C6; }
.bv-gjelder a:hover { text-decoration-color: #1A1A1A; }
.bv-samtale__skjul { display: flex; flex-wrap: wrap; gap: 8px 24px; margin-top: 40px; padding-top: 16px; border-top: 1px solid #E5E0D5; }
.bv-samtale__deltakere { list-style: none; margin: 0 0 24px; padding: 0; display: flex; flex-wrap: wrap; gap: 6px 24px; font-size: 15px; }
.bv-samtale__deltaker { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 8px; }
.bv-samtale__system { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; padding: 12px 0; border-bottom: 1px solid #E5E0D5; font-size: 14px; font-style: italic; color: #5A5A5A; }
.bv-samtale__skjul-lenke, .bv-samtale__avbryt { font-size: 14px; color: #5A5A5A; text-decoration: underline; text-decoration-color: #D6D1C6; }
.bv-samtale__skjul-lenke:hover, .bv-samtale__avbryt:hover { color: #1A1A1A; text-decoration-color: #1A1A1A; }
.bv-samtale__bekreft { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 20px; }
.bv-samtale__bekreft-tekst { flex-basis: 100%; margin: 0; font-size: 15px; color: #1A1A1A; }
@media (max-width: 600px) {
    .bv-samtale__melding--meg { padding-left: 12px; }
    .bv-samtale__tid { margin-left: 0; width: 100%; }
}
</style>
