<?php
/**
 * Single Kunnskapskilde Template
 *
 * Displays detailed information about a single knowledge source.
 * Design based on UI Contract v1 - Variant B (Dividers/Whitespace)
 *
 * @package BimVerdi_Theme
 */

get_header('minside');

if (have_posts()) : while (have_posts()) : the_post();

// Get ACF fields
$kunnskapskilde_navn = get_field('kunnskapskilde_navn') ?: get_the_title();
$kort_beskrivelse = get_field('kort_beskrivelse');
$detaljert_beskrivelse = get_field('detaljert_beskrivelse');
// Innlogging kreves for lenken, bruksrettigheter og lenkesjekk (Bård 06.11.2026).
// Selve siden er åpen, så Google fortsatt finner den.
// Samme regel i archive-kunnskapskilde.php, inc/ressurs-rig.php og temagruppe-malene.
$har_ekstern_lenke = (bool) get_field('ekstern_lenke');
$lenke_tilgang = is_user_logged_in();
$ekstern_lenke = $lenke_tilgang ? get_field('ekstern_lenke') : '';
$logg_inn_url = home_url('/logg-inn/?redirect_to=' . rawurlencode(get_permalink()));
$utgiver = get_field('utgiver');
$spraak = get_field('spraak');
$versjon = get_field('versjon');
$utgivelsesaar = get_field('utgivelsesaar');
$kildetype = bimverdi_get_kildekategorier(get_the_ID());
$geografisk_gyldighet = get_field('geografisk_gyldighet');
$dataformat = get_field('dataformat');
$ant_lovpalagte = get_field('ant_lovpalagte_standarder');
$lovpalagte_standarder = get_field('lovpalagte_standarder');
$ant_anbefalte = get_field('ant_anbefalte_standarder');
$anbefalte_standarder = get_field('anbefalte_standarder');
$tilgang = get_field('tilgang');
$registrert_av = get_field('registrert_av');
$tilknyttet_bedrift = get_field('tilknyttet_bedrift');
// Kilde-partner (Bård 03.12.2026): foretaket som har samlet kilden, og lenke til samlingen.
$kildepartner = function_exists('bimverdi_get_kildepartner') ? bimverdi_get_kildepartner(get_the_ID()) : null;

// Get taxonomy terms
$temagruppe_terms = wp_get_post_terms(get_the_ID(), 'temagruppe');

// Check if current user can edit
$current_user_id = get_current_user_id();
$can_edit = false;
if ($current_user_id) {
    $user_company_id = get_user_meta($current_user_id, 'bim_verdi_company_id', true);
    if (current_user_can('manage_options')) {
        $can_edit = true;
    } elseif ($registrert_av && $registrert_av == $current_user_id) {
        $can_edit = true;
    } elseif ($tilknyttet_bedrift && $user_company_id && $tilknyttet_bedrift == $user_company_id) {
        $can_edit = true;
    } elseif (get_post_field('post_author', get_the_ID()) == $current_user_id) {
        $can_edit = true;
    }
}

// Geografisk gyldighet: nivå, og for «Regionalt» én linje per fylke
// (f.eks. «Oslo», «Akershus: Asker, Bærum» eller «Akershus (hele fylket)»).
$geo = bimverdi_geo_get(get_the_ID());
$geo_linjer = bimverdi_geo_region_linjer($geo['fylker'], $geo['kommuner']);

// Dataformat labels
$dataformat_labels = [
    'pdf' => 'PDF-dokument',
    'web_aapent' => 'Web-innhold - åpent',
    'web_lukket' => 'Web-innhold - lukket/betalt',
    'api' => 'Åpent API',
    'ifc' => 'IFC-fil',
    'database' => 'Database/register',
    'annet' => 'Annet',
];

// Språk labels
$spraak_labels = [
    'norsk' => 'Norsk',
    'engelsk' => 'Engelsk',
    'svensk' => 'Svensk',
    'dansk' => 'Dansk',
    'flerspraklig' => 'Flerspråklig'
];

$kilde_updated = get_the_modified_date('d.m.Y');
$kilde_created = get_the_date('d.m.Y');
?>

<main class="min-h-screen bg-white">
    <div class="max-w-7xl mx-auto px-6 py-8">

        <!-- Breadcrumb -->
        <nav class="mb-6" aria-label="Brødsmulesti">
            <ol class="flex items-center gap-2 text-sm text-[#57534E]">
                <li>
                    <a href="<?php echo esc_url(home_url('/kunnskapskilder/')); ?>" class="hover:text-[#111827] transition-colors flex items-center gap-1">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                        Kunnskapskilder
                    </a>
                </li>
                <li>
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                </li>
                <li class="text-[#111827] font-medium line-clamp-1" aria-current="page"><?php echo esc_html($kunnskapskilde_navn); ?></li>
            </ol>
        </nav>

        <?php
        // Diskusjonsbanner (Bård, Trello #348 punkt 3.2) — infoboks om tråden nederst.
        if (function_exists('bimverdi_diskusjon_banner')) {
            bimverdi_diskusjon_banner();
        }
        ?>

        <?php
        // Delingsvalg (Bård, Trello #348 punkt 9): LinkedIn, e-post og kopier
        // lenke øverst på siden — ikke nederst slik det lå i artiklene.
        if (function_exists('bimverdi_delingsvalg')) {
            bimverdi_delingsvalg(['class' => 'mb-8']);
        }
        ?>

        <!-- Page Header -->
        <div class="flex flex-col md:flex-row md:items-start justify-between gap-6 mb-10">
            <div class="flex-1">
                <h1 class="text-3xl font-bold text-[#111827] mb-1"><?php echo esc_html($kunnskapskilde_navn); ?><?php echo bimverdi_admin_id_badge(); ?><?php echo bimverdi_admin_user_badge(); ?></h1>
                <?php if ($utgiver): ?>
                <p class="text-[#57534E]"><?php echo esc_html($utgiver); ?><?php if ($utgivelsesaar): ?> - <?php echo esc_html($utgivelsesaar); ?><?php endif; ?></p>
                <?php endif; ?>
            </div>

            <div class="flex items-center gap-3 flex-shrink-0">
                <?php if ($can_edit): ?>
                <?php bimverdi_button([
                    'text' => 'Rediger',
                    'variant' => 'secondary',
                    'icon' => 'square-pen',
                    'href' => bimverdi_minside_url('kunnskapskilder/rediger', ['kunnskapskilde_id' => get_the_ID()])
                ]); ?>
                <?php endif; ?>
                <?php if ($ekstern_lenke): ?>
                <?php bimverdi_button([
                    'text' => 'Åpne kilde',
                    'variant' => 'primary',
                    'icon' => 'external-link',
                    'href' => $ekstern_lenke,
                    'target' => '_blank'
                ]); ?>
                <?php elseif ($har_ekstern_lenke): ?>
                <?php bimverdi_button([
                    'text' => 'Logg inn for å åpne kilden',
                    'variant' => 'primary',
                    'icon' => 'log-in',
                    'href' => $logg_inn_url,
                ]); ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Redigerbar topp (Gutenberg, admin) -->
        <?php // kunnskapskilde_navn er H1 på denne malen, ikke post_title.
        bv_redigerbar_topp(get_the_ID(), ['detaljert_beskrivelse', 'kort_beskrivelse', 'kunnskapskilde_navn']); ?>

        <!-- Two-Column Layout -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-10">

            <!-- Left Column: Main Content -->
            <div class="lg:col-span-2 space-y-10">

                <!-- Beskrivelse Section -->
                <section>
                    <h2 class="text-lg font-bold text-[#111827] mb-4">Om denne kilden</h2>

                    <?php if ($kort_beskrivelse): ?>
                    <p class="text-[#57534E] text-lg mb-4"><?php echo esc_html($kort_beskrivelse); ?></p>
                    <?php endif; ?>

                    <?php if ($detaljert_beskrivelse): ?>
                    <div class="prose prose-sm max-w-none text-[#57534E]">
                        <?php echo wpautop($detaljert_beskrivelse); ?>
                    </div>
                    <?php endif; ?>

                    <!-- Tags -->
                    <?php if (!empty($temagruppe_terms)): ?>
                    <div class="flex flex-wrap gap-2 pt-6 mt-6 border-t border-[#E7E5E4]">
                        <?php if (!empty($temagruppe_terms)): ?>
                            <?php foreach ($temagruppe_terms as $term): ?>
                            <span class="inline-block text-xs font-medium bg-[#F5F5F4] text-[#57534E] px-3 py-1.5 rounded">
                                <?php echo esc_html($term->name); ?>
                            </span>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </section>

                <!-- Detaljer Section (Definition List) -->
                <section class="border-t border-[#E7E5E4] pt-10">
                    <h2 class="text-lg font-bold text-[#111827] mb-6">Detaljer</h2>

                    <dl class="space-y-0 divide-y divide-[#E7E5E4]">
                        <!-- Utgiver -->
                        <?php if ($utgiver): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Utgiver</dt>
                            <dd class="text-sm text-[#111827]"><?php echo esc_html($utgiver); ?></dd>
                        </div>
                        <?php endif; ?>

                        <!-- Kilde-partner -->
                        <?php if ($kildepartner): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Kilde-partner</dt>
                            <dd class="text-sm text-[#111827] space-y-1">
                                <?php if ($kildepartner['navn']): ?>
                                <div>
                                    <?php if ($kildepartner['lenke']): ?>
                                    <a href="<?php echo esc_url($kildepartner['lenke']); ?>" class="text-[#111827] hover:underline"><?php echo esc_html($kildepartner['navn']); ?></a>
                                    <?php else: ?>
                                    <?php echo esc_html($kildepartner['navn']); ?>
                                    <?php endif; ?>
                                </div>
                                <?php endif; ?>
                                <?php if ($kildepartner['url']): ?>
                                <div>
                                    <a href="<?php echo esc_url($kildepartner['url']); ?>"
                                       target="_blank"
                                       rel="noopener"
                                       class="text-[#111827] hover:underline inline-flex items-center gap-1">
                                        Se partnerens samling
                                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-[#57534E]" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                </div>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- År -->
                        <?php if ($utgivelsesaar): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">År (antatt)</dt>
                            <dd class="text-sm text-[#111827]"><?php
                                $aar_display = [
                                    'eldre' => 'Eldre enn 2022',
                                ];
                                echo esc_html($aar_display[$utgivelsesaar] ?? $utgivelsesaar);
                            ?></dd>
                        </div>
                        <?php endif; ?>

                        <!-- Geografisk gyldighet -->
                        <?php if ($geo['niva']): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Geografisk gyldighet</dt>
                            <dd class="text-sm text-[#111827]">
                                <?php echo esc_html(bimverdi_geo_niva_label($geo['niva'])); ?>
                                <?php foreach ($geo_linjer as $geo_linje): ?>
                                <span class="block text-[#57534E] mt-1"><?php echo esc_html($geo_linje); ?></span>
                                <?php endforeach; ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Dataformat -->
                        <?php if ($dataformat): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Dataformat</dt>
                            <dd class="text-sm text-[#111827]"><?php echo esc_html($dataformat_labels[$dataformat] ?? $dataformat); ?></dd>
                        </div>
                        <?php endif; ?>

                        <!-- Versjon -->
                        <?php if ($versjon): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Versjon</dt>
                            <dd class="text-sm text-[#111827]"><?php echo esc_html($versjon); ?></dd>
                        </div>
                        <?php endif; ?>

                        <!-- Tilgang -->
                        <?php if ($tilgang && $tilgang !== 'ukjent'): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Tilgang</dt>
                            <dd class="text-sm text-[#111827]"><?php
                                $tilgang_labels = [
                                    'gratis' => 'Gratis',
                                    'betalt' => 'Betalt',
                                    'abonnement' => 'Abonnement',
                                    'ukjent' => 'Ukjent',
                                ];
                                echo esc_html($tilgang_labels[$tilgang] ?? $tilgang);
                            ?></dd>
                        </div>
                        <?php endif; ?>

                        <!-- Lovpålagte standarder -->
                        <?php if ($ant_lovpalagte || $lovpalagte_standarder): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Lovpålagte standarder</dt>
                            <dd class="text-sm text-[#111827]">
                                <?php if ($ant_lovpalagte): ?>
                                    <span class="font-medium"><?php echo esc_html($ant_lovpalagte); ?></span>
                                <?php endif; ?>
                                <?php if ($lovpalagte_standarder): ?>
                                    <?php if ($ant_lovpalagte): ?><br><?php endif; ?>
                                    <?php echo esc_html($lovpalagte_standarder); ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Anbefalte standarder -->
                        <?php if ($ant_anbefalte || $anbefalte_standarder): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Anbefalte standarder</dt>
                            <dd class="text-sm text-[#111827]">
                                <?php if ($ant_anbefalte): ?>
                                    <span class="font-medium"><?php echo esc_html($ant_anbefalte); ?></span>
                                <?php endif; ?>
                                <?php if ($anbefalte_standarder): ?>
                                    <?php if ($ant_anbefalte): ?><br><?php endif; ?>
                                    <?php echo esc_html($anbefalte_standarder); ?>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Språk -->
                        <?php if ($spraak): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Språk</dt>
                            <dd class="text-sm text-[#111827]"><?php echo esc_html(isset($spraak_labels[$spraak]) ? $spraak_labels[$spraak] : $spraak); ?></dd>
                        </div>
                        <?php endif; ?>

                        <!-- Kildetype -->
                        <?php if (!empty($kildetype)): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Kilde-kategori</dt>
                            <dd class="text-sm flex flex-wrap gap-2">
                                <?php foreach ($kildetype as $kildetype_slug): ?>
                                <span class="inline-block text-xs font-medium bg-[#F5F5F4] text-[#57534E] px-3 py-1.5 rounded">
                                    <?php echo esc_html(bimverdi_kildekategori_label($kildetype_slug)); ?>
                                </span>
                                <?php endforeach; ?>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <!-- Ekstern lenke -->
                        <?php if ($ekstern_lenke): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Ekstern lenke</dt>
                            <dd class="text-sm">
                                <a href="<?php echo esc_url($ekstern_lenke); ?>"
                                   target="_blank"
                                   rel="noopener"
                                   class="text-[#111827] hover:underline inline-flex items-center gap-1">
                                    <?php echo esc_html(parse_url($ekstern_lenke, PHP_URL_HOST) ?: $ekstern_lenke); ?>
                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-[#57534E]"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                </a>
                            </dd>
                        </div>
                        <?php elseif ($har_ekstern_lenke): ?>
                        <div class="grid grid-cols-2 py-6 gap-4">
                            <dt class="text-sm text-[#57534E]">Ekstern lenke</dt>
                            <dd class="text-sm">
                                <a href="<?php echo esc_url($logg_inn_url); ?>" class="text-[#111827] hover:underline">
                                    Logg inn for å se lenken
                                </a>
                            </dd>
                        </div>
                        <?php endif; ?>

                    </dl>
                </section>

                <?php
                // Diskusjon (Bård, Trello #348 punkt 3.1). Vakten står, så tråden
                // forsvinner igjen om typen tas ut av bimverdi_sporsmal_post_types().
                if (function_exists('bimverdi_diskusjon_aktiv') && bimverdi_diskusjon_aktiv()
                    && (comments_open() || get_comments_number() > 0)) {
                    echo '<div class="border-t border-[#E7E5E4] pt-10">';
                    comments_template();
                    echo '</div>';
                }
                ?>

            </div>

            <!-- Right Column: Sidebar -->
            <div class="lg:col-span-1 space-y-6">

                <!-- STATUS Section -->
                <section class="bg-[#F5F5F4] rounded-lg p-5">
                    <h3 class="text-xs font-bold text-[#57534E] uppercase tracking-wider mb-6">Status</h3>

                    <dl class="space-y-6">
                        <div class="flex justify-between items-center">
                            <dt class="text-sm text-[#57534E]">Status</dt>
                            <dd>
                                <?php
                                $post_status = get_post_status();
                                $status_label = $post_status === 'publish' ? 'Publisert' : ($post_status === 'pending' ? 'Venter' : 'Kladd');
                                $status_class = $post_status === 'publish' ? 'bg-[#DCFCE7] text-[#166534]' : 'bg-[#FEF9C3] text-[#854D0E]';
                                ?>
                                <span class="inline-block text-xs font-medium <?php echo $status_class; ?> px-2.5 py-1 rounded">
                                    <?php echo $status_label; ?>
                                </span>
                            </dd>
                        </div>

                        <div>
                            <dt class="text-sm text-[#57534E] flex items-center gap-2 mb-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-[#57534E]"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                Registrert
                            </dt>
                            <dd class="text-sm text-[#111827] pl-[22px]"><?php echo esc_html($kilde_created); ?></dd>
                        </div>

                        <div>
                            <dt class="text-sm text-[#57534E] flex items-center gap-2 mb-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-[#57534E]"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                Sist oppdatert
                            </dt>
                            <dd class="text-sm text-[#111827] pl-[22px]"><?php echo esc_html($kilde_updated); ?></dd>
                        </div>

                        <?php
                        $bedrift = $tilknyttet_bedrift ? get_post($tilknyttet_bedrift) : null;
                        if ($bedrift):
                        ?>
                        <div>
                            <dt class="text-sm text-[#57534E] flex items-center gap-2 mb-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-[#57534E]"><rect width="16" height="20" x="4" y="2" rx="2" ry="2"/><path d="M9 22v-4h6v4"/><path d="M8 6h.01"/><path d="M16 6h.01"/><path d="M12 6h.01"/><path d="M12 10h.01"/><path d="M12 14h.01"/><path d="M16 10h.01"/><path d="M16 14h.01"/><path d="M8 10h.01"/><path d="M8 14h.01"/></svg>
                                Registrert av
                            </dt>
                            <dd class="text-sm text-[#111827] pl-[22px]"><?php echo esc_html($bedrift->post_title); ?></dd>
                        </div>
                        <?php endif; ?>
                    </dl>
                </section>

                <?php if ($lenke_tilgang): ?>
                <?php
                // LENKESJEKK (Bård 05.11.2026). Viser resultatet fra pluginen bv-lenkevakt,
                // som sjekker alle kunnskapskilder hver søndag kl. 06:00. Vi leser bare
                // metadataene den lagrer; ingen ny sjekk kjøres her.
                $lv_status  = (string) get_post_meta(get_the_ID(), '_lenkevakt_status', true);
                $lv_kode    = (int) get_post_meta(get_the_ID(), '_lenkevakt_http_kode', true);
                $lv_melding = (string) get_post_meta(get_the_ID(), '_lenkevakt_melding', true);
                $lv_sist    = (string) get_post_meta(get_the_ID(), '_lenkevakt_sist_sjekket', true);
                $lv_dato    = $lv_sist ? mysql2date('d.m.Y', $lv_sist) : '';
                $lv_visning = array(
                    'ok'            => array('OK – lenken virker', 'bg-[#DCFCE7] text-[#166534]'),
                    'oppdatert'     => array('OK – lenken er flyttet og rettet', 'bg-[#DCFCE7] text-[#166534]'),
                    'midlertidig'   => array('Midlertidig feil', 'bg-[#FEF9C3] text-[#854D0E]'),
                    'advarsel'      => array('Advarsel', 'bg-[#FEF9C3] text-[#854D0E]'),
                    'brutt'         => array('Brutt – lenken virker ikke', 'bg-[#FEE2E2] text-[#991B1B]'),
                    'mangler_lenke' => array('Mangler lenke', 'bg-[#FEE2E2] text-[#991B1B]'),
                    'ikke_sjekkbar' => array('Kan ikke sjekkes automatisk', 'bg-[#FEF9C3] text-[#854D0E]'),
                );
                list($lv_tekst, $lv_klasse) = $lv_visning[$lv_status] ?? array('Ikke sjekket ennå', 'bg-[#FEF9C3] text-[#854D0E]');
                // Lenkevakten er av: vis det tydelig i stedet for et foreldet resultat.
                $lv_aktiv = function_exists('bimverdi_lenkevakt_aktiv') ? bimverdi_lenkevakt_aktiv() : class_exists('BV_Lenkevakt');
                if (!$lv_aktiv) {
                    $lv_tekst   = 'Lenkesjekk er ikke aktiv';
                    $lv_klasse  = 'bg-[#FEF9C3] text-[#854D0E]';
                    $lv_status  = '';
                }
                ?>
                <section class="bg-[#F5F5F4] rounded-lg p-5">
                    <h3 class="text-xs font-bold text-[#57534E] uppercase tracking-wider mb-6">Lenkesjekk</h3>

                    <dl class="space-y-6">
                        <div>
                            <dt class="text-sm text-[#57534E] mb-1.5">Resultat</dt>
                            <dd>
                                <span class="inline-block text-xs font-medium <?php echo esc_attr($lv_klasse); ?> px-2.5 py-1 rounded">
                                    <?php echo esc_html($lv_tekst); ?>
                                </span>
                                <?php if ($lv_status && $lv_status !== 'ok' && ($lv_melding || $lv_kode)): ?>
                                <p class="text-sm text-[#57534E] mt-2">
                                    <?php echo esc_html(trim(($lv_kode ? 'HTTP ' . $lv_kode . '. ' : '') . $lv_melding)); ?>
                                </p>
                                <?php endif; ?>
                            </dd>
                        </div>

                        <div>
                            <dt class="text-sm text-[#57534E] flex items-center gap-2 mb-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-[#57534E]"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                Sist sjekket
                            </dt>
                            <dd class="text-sm text-[#111827] pl-[22px]"><?php
                                if (!$lv_aktiv) {
                                    echo esc_html($lv_dato ? $lv_dato . ' (lenkesjekken er stoppet)' : 'Ikke sjekket');
                                } else {
                                    echo esc_html($lv_dato ? $lv_dato . ' (automatisk, hver søndag)' : 'Ikke sjekket ennå');
                                }
                            ?></dd>
                        </div>
                    </dl>
                </section>

                <?php
                // BRUKSRETTIGHETER (Bård 05.11.2026). Viser lisens, maskinell bruk og
                // når de sist ble sjekket. Automatisk sjekk: mu-plugins/bimverdi-rettighetssjekk.php.
                $rs_lisens_valg   = function_exists('bimverdi_bruksrettigheter_valg') ? bimverdi_bruksrettigheter_valg() : array();
                $rs_maskinell_valg = function_exists('bimverdi_maskinell_bruk_valg') ? bimverdi_maskinell_bruk_valg() : array();
                $rs_lisens        = (string) get_post_meta(get_the_ID(), 'bruksrettigheter', true);
                $rs_maskinell     = (string) get_post_meta(get_the_ID(), 'maskinell_bruk', true);
                $rs_vilkaar       = (string) get_post_meta(get_the_ID(), 'vilkaar_lenke', true);
                $rs_dato = function ($felt) {
                    $raa = (string) get_post_meta(get_the_ID(), $felt, true);
                    $d = $raa ? DateTime::createFromFormat('Ymd', $raa) : false;
                    return $d ? $d->format('d.m.Y') : '';
                };
                $rs_auto   = $rs_dato('maskinell_bruk_sjekket');
                $rs_manuel = $rs_dato('rettigheter_kontrollert');
                ?>
                <section class="bg-[#F5F5F4] rounded-lg p-5">
                    <h3 class="text-xs font-bold text-[#57534E] uppercase tracking-wider mb-6">Bruksrettigheter</h3>

                    <dl class="space-y-6">
                        <div>
                            <dt class="text-sm text-[#57534E] mb-1.5">Lisens / bruksrett</dt>
                            <dd class="text-sm text-[#111827]"><?php echo esc_html($rs_lisens_valg[$rs_lisens] ?? 'Ikke kartlagt'); ?></dd>
                        </div>

                        <div>
                            <dt class="text-sm text-[#57534E] mb-1.5">Maskinell bruk (scraping/AI)</dt>
                            <dd class="text-sm text-[#111827]"><?php echo esc_html($rs_maskinell_valg[$rs_maskinell] ?? 'Ikke kartlagt'); ?></dd>
                        </div>

                        <?php if ($rs_vilkaar): ?>
                        <div>
                            <dt class="text-sm text-[#57534E] mb-1.5">Vilkår</dt>
                            <dd class="text-sm">
                                <a href="<?php echo esc_url($rs_vilkaar); ?>" target="_blank" rel="noopener" class="text-[#111827] hover:underline">
                                    <?php echo esc_html(parse_url($rs_vilkaar, PHP_URL_HOST) ?: $rs_vilkaar); ?>
                                </a>
                            </dd>
                        </div>
                        <?php endif; ?>

                        <div>
                            <dt class="text-sm text-[#57534E] flex items-center gap-2 mb-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-[#57534E]"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                Maskinell bruk sjekket
                            </dt>
                            <dd class="text-sm text-[#111827] pl-[22px]"><?php echo esc_html($rs_auto ? $rs_auto . ' (automatisk, hver søndag)' : 'Ikke sjekket ennå'); ?></dd>
                        </div>

                        <div>
                            <dt class="text-sm text-[#57534E] flex items-center gap-2 mb-1.5">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-[#57534E]"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                Vilkår og bruksrett kontrollert
                            </dt>
                            <dd class="text-sm text-[#111827] pl-[22px]"><?php echo esc_html($rs_manuel ? $rs_manuel . ' (manuelt)' : 'Ikke kontrollert manuelt'); ?></dd>
                        </div>
                    </dl>
                </section>
                <?php else: ?>
                <!-- Utlogget: lenke, lenkesjekk og bruksrettigheter krever innlogging -->
                <section class="bg-[#F5F5F4] rounded-lg p-5">
                    <h3 class="text-xs font-bold text-[#57534E] uppercase tracking-wider mb-4">Kun for innloggede</h3>
                    <p class="text-sm text-[#57534E] mb-4">
                        Logg inn for å åpne kilden og se bruksrettigheter og lenkesjekk. Det er gratis å opprette konto.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <a href="<?php echo esc_url($logg_inn_url); ?>"
                           class="px-4 py-2 text-sm font-medium text-center text-white bg-[#111827] rounded-lg hover:bg-[#1F2937] transition-colors">
                            Logg inn
                        </a>
                        <a href="<?php echo esc_url(home_url('/registrer/')); ?>"
                           class="px-4 py-2 text-sm font-medium text-center text-[#111827] bg-white rounded-lg hover:bg-[#E7E5E4] transition-colors">
                            Opprett konto
                        </a>
                    </div>
                </section>
                <?php endif; ?>

                <?php
                // KONTAKT UTGIVER (Bård 06.11.2026). Bare for administratorer.
                if (current_user_can('manage_options')):
                    $ku_person = (string) get_post_meta(get_the_ID(), 'utgiver_kontaktperson', true);
                    $ku_epost  = (string) get_post_meta(get_the_ID(), 'utgiver_epost', true);
                    $ku_kilde  = (string) get_post_meta(get_the_ID(), 'utgiver_kontakt_kilde', true);
                ?>
                <section class="bg-[#F5F5F4] rounded-lg p-5">
                    <h3 class="text-xs font-bold text-[#57534E] uppercase tracking-wider mb-6">Kontakt utgiver (kun admin)</h3>

                    <dl class="space-y-6">
                        <div>
                            <dt class="text-sm text-[#57534E] mb-1.5">Kontaktperson</dt>
                            <dd class="text-sm text-[#111827]"><?php echo esc_html($ku_person ?: 'Ikke registrert'); ?></dd>
                        </div>
                        <div>
                            <dt class="text-sm text-[#57534E] mb-1.5">E-post</dt>
                            <dd class="text-sm">
                                <?php if ($ku_epost): ?>
                                <a href="mailto:<?php echo esc_attr($ku_epost); ?>" class="text-[#111827] hover:underline"><?php echo esc_html($ku_epost); ?></a>
                                <?php else: ?>
                                <span class="text-[#111827]">Ikke registrert</span>
                                <?php endif; ?>
                            </dd>
                        </div>
                        <?php if ($ku_kilde): ?>
                        <div>
                            <dt class="text-sm text-[#57534E] mb-1.5">Funnet</dt>
                            <dd class="text-sm text-[#57534E]" style="overflow-wrap:anywhere"><?php echo esc_html($ku_kilde); ?></dd>
                        </div>
                        <?php endif; ?>
                    </dl>
                </section>
                <?php endif; ?>

                <!-- SNARVEIER Section -->
                <section class="bg-[#F5F5F4] rounded-lg p-5">
                    <h3 class="text-xs font-bold text-[#57534E] uppercase tracking-wider mb-4">Snarveier</h3>

                    <nav class="space-y-0 divide-y divide-[#E7E5E4]">
                        <?php if ($ekstern_lenke): ?>
                        <a href="<?php echo esc_url($ekstern_lenke); ?>"
                           target="_blank"
                           rel="noopener"
                           class="block py-3 text-sm text-[#111827] hover:text-[#F97316] transition-colors">
                            Åpne ekstern kilde
                        </a>
                        <?php elseif ($har_ekstern_lenke): ?>
                        <a href="<?php echo esc_url($logg_inn_url); ?>"
                           class="block py-3 text-sm text-[#111827] hover:text-[#F97316] transition-colors">
                            Logg inn for å åpne kilden
                        </a>
                        <?php endif; ?>


                        <a href="<?php echo esc_url(home_url('/kunnskapskilder/')); ?>"
                           class="block py-3 text-sm text-[#111827] hover:text-[#F97316] transition-colors">
                            Tilbake til katalogen
                        </a>
                    </nav>
                </section>

            </div>

        </div>

    </div>
</main>

<?php
endwhile;
endif;

get_footer();
?>
