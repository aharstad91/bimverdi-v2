<?php
/**
 * Archive template for Kunnskapskilde (Knowledge Sources)
 *
 * Public knowledge source catalog with BIM Verdi design.
 * Filter on temagruppe, kilde-kategori (Trello #358: «Kategori» er slått sammen med «Kildetype»)
 * and geografi (nivå, og fylke for regionale kilder).
 * URL: /kunnskapskilder (from CPT rewrite slug)
 * Updated 2026-02-03: Replaced checkbox filters with compact dropdown filter bar.
 *
 * @package BimVerdi_Theme
 */

get_header();

// Include filter bar component
require_once get_template_directory() . '/parts/components/filter-bar.php';

// Get filter parameters
$search = sanitize_text_field($_GET['s'] ?? '');
$temagruppe = isset($_GET['temagruppe']) && is_array($_GET['temagruppe'])
    ? array_map('sanitize_text_field', $_GET['temagruppe'])
    : array();
$kategori = isset($_GET['kategori']) && is_array($_GET['kategori'])
    ? array_map('sanitize_text_field', $_GET['kategori'])
    : array();
$kildetype = isset($_GET['kildetype']) && is_array($_GET['kildetype'])
    ? array_map('sanitize_text_field', $_GET['kildetype'])
    : array();
// Geografi filtreres bare i nettleseren (data-geo på kortene). Verdiene her
// brukes til å vise valgte filtre i nedtrekksmenyen.
$geo_filter = isset($_GET['geo']) && is_array($_GET['geo'])
    ? array_map('sanitize_text_field', $_GET['geo'])
    : array();
// Kilde-partner filtreres også bare i nettleseren (data-kildepartner på kortene).
$kildepartner_filter = isset($_GET['kildepartner']) && is_array($_GET['kildepartner'])
    ? array_map('absint', $_GET['kildepartner'])
    : array();
// Gamle lenker (?kategori=standard) peker nå på samme kilde-kategori.
foreach ($kategori as $gammel_kategori) {
    $ny = bimverdi_kategori_slug_til_kildekategori($gammel_kategori);
    if ($ny && !in_array($ny, $kildetype, true)) {
        $kildetype[] = $ny;
    }
}

// Define filter options
$temagruppe_options = array(
    'byggesaksbim' => 'ByggesaksBIM',
    'prosjektbim' => 'ProsjektBIM',
    'eiendomsbim' => 'EiendomsBIM',
    'miljobim' => 'MiljøBIM',
    'sirkbim' => 'SirkBIM',
    'bimtech' => 'BIMtech',
);

$kildetype_options = bimverdi_kildekategori_valg();


// Build query
$args = array(
    'post_type' => 'kunnskapskilde',
    'posts_per_page' => -1,
    'orderby' => 'title',
    'order' => 'ASC',
    'post_status' => 'publish',
);

if (!empty($search)) {
    $args['s'] = $search;
}

// Tax query for temagruppe
$tax_query = array();
if (!empty($temagruppe)) {
    $tax_query[] = array(
        'taxonomy' => 'temagruppe',
        'field' => 'slug',
        'terms' => $temagruppe,
    );
}
if (!empty($tax_query)) {
    $tax_query['relation'] = 'AND';
    $args['tax_query'] = $tax_query;
}

// Meta query for kildetype
if (!empty($kildetype)) {
    $args['meta_query'] = array(bimverdi_kildekategori_meta_query($kildetype));
}

$kunnskapskilder_query = new WP_Query($args);
$is_logged_in = is_user_logged_in();

// Calculate counts for each filter option (static counts - total items per value)
$temagruppe_counts = array();
foreach (array_keys($temagruppe_options) as $slug) {
    $count_query = new WP_Query([
        'post_type' => 'kunnskapskilde',
        'post_status' => 'publish',
        'posts_per_page' => -1,
        'fields' => 'ids',
        'tax_query' => [[
            'taxonomy' => 'temagruppe',
            'field' => 'slug',
            'terms' => $slug,
        ]],
    ]);
    $temagruppe_counts[$slug] = $count_query->found_posts;
}

$kildetype_counts = array_fill_keys(array_keys($kildetype_options), 0);
$geo_counts = array();
$kildepartner_counts = array();
foreach (get_posts(['post_type' => 'kunnskapskilde', 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids']) as $kilde_id_telling) {
    foreach (bimverdi_get_kildekategorier($kilde_id_telling) as $kildekategori_slug) {
        $kildetype_counts[$kildekategori_slug]++;
    }
    $kildepartner_telling = absint(get_post_meta($kilde_id_telling, 'kilde_partner', true));
    if ($kildepartner_telling && get_post_type($kildepartner_telling) === 'foretak') {
        $kildepartner_counts[$kildepartner_telling] = ($kildepartner_counts[$kildepartner_telling] ?? 0) + 1;
    }
    foreach (bimverdi_geo_filter_tokens(bimverdi_geo_get($kilde_id_telling)) as $geo_token) {
        $geo_counts[$geo_token] = ($geo_counts[$geo_token] ?? 0) + 1;
    }
}

// Geografi-filter: nivåene, og under «Regionalt» bare fylkene som har kilder.
$geo_options = array();
foreach (bimverdi_geo_gyldighet_valg() as $geo_slug => $geo_label) {
    $geo_options[$geo_slug] = bimverdi_geo_niva_label($geo_slug);
    if ($geo_slug === 'regionalt') {
        foreach (bimverdi_geo_data()['fylker'] as $geo_fylke) {
            if (!empty($geo_counts['fylke-' . $geo_fylke['nr']])) {
                $geo_options['fylke-' . $geo_fylke['nr']] = 'Regionalt: ' . $geo_fylke['navn'];
            }
        }
    }
}

// Kilde-partner-filter: bare foretak som er partner for minst én publisert kilde.
$kildepartner_options = array();
foreach (array_keys($kildepartner_counts) as $kildepartner_id) {
    $kildepartner_options[$kildepartner_id] = get_the_title($kildepartner_id);
}
asort($kildepartner_options, SORT_NATURAL | SORT_FLAG_CASE);

?>

<div class="min-h-screen bg-white">

    <?php get_template_part('parts/components/archive-intro', null, [
        'acf_prefix'       => 'kunnskapskilder',
        'fallback_title'   => 'Kunnskapskilder',
        'fallback_ingress' => 'Standarder, veiledere og ressurser fra BIM Verdi-nettverket.',
        'count'            => $kunnskapskilder_query->found_posts,
        'count_label'      => 'kunnskapskilder',
        'tag_cloud'        => [
            'taxonomies' => [
                ['taxonomy' => 'temagruppe', 'filter_class' => 'filter-temagruppe'],
            ],
            'max_tags' => 12,
        ],
    ]); ?>

    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-8">

        <!-- Compact Filter Bar -->
        <?php
        $dropdowns = [
            [
                'name'         => 'temagruppe[]',
                'label'        => 'Temagruppe',
                'options'      => $temagruppe_options,
                'selected'     => $temagruppe,
                'counts'       => $temagruppe_counts,
                'filter_class' => 'filter-temagruppe',
            ],
            [
                'name'         => 'kildetype[]',
                'label'        => 'Kilde-kategori',
                'options'      => $kildetype_options,
                'selected'     => $kildetype,
                'counts'       => $kildetype_counts,
                'filter_class' => 'filter-kildetype',
            ],
            [
                'name'         => 'geo[]',
                'label'        => 'Geografi',
                'options'      => $geo_options,
                'selected'     => $geo_filter,
                'counts'       => $geo_counts,
                'filter_class' => 'filter-geo',
            ],
        ];
        // Vises bare når minst én publisert kilde har kilde-partner.
        if (!empty($kildepartner_options)) {
            $dropdowns[] = [
                'name'         => 'kildepartner[]',
                'label'        => 'Kilde-partner',
                'options'      => $kildepartner_options,
                'selected'     => $kildepartner_filter,
                'counts'       => $kildepartner_counts,
                'filter_class' => 'filter-kildepartner',
            ];
        }

        bimverdi_filter_bar([
            'form_id'            => 'kunnskapskilde-filter-form',
            'search_name'        => 's',
            'search_value'       => $search,
            'search_placeholder' => 'Søk etter kunnskapskilder...',
            'dropdowns'          => $dropdowns,
            'result_count'       => $kunnskapskilder_query->found_posts,
            'total_count'        => $kunnskapskilder_query->found_posts,
            'result_label'       => 'kilder',
            'reset_id'           => 'reset-filters',
            'view_toggle'        => [
                'storage_key' => 'bv-view-kunnskapskilde',
                'grid_id'     => 'kunnskapskilde-grid',
                'list_id'     => 'kunnskapskilde-list',
            ],
        ]);
        ?>

        <!-- Kunnskapskilder Grid & List -->
        <?php if ($kunnskapskilder_query->have_posts()):

        // Collect post data into array for dual rendering
        $items = [];
        while ($kunnskapskilder_query->have_posts()): $kunnskapskilder_query->the_post();
            $temagruppe_terms_post = wp_get_post_terms(get_the_ID(), 'temagruppe');
            $kildetype_val = bimverdi_get_kildekategorier(get_the_ID());
            $geo_val = bimverdi_geo_get(get_the_ID());
            $items[] = [
                'id'               => get_the_ID(),
                'navn'             => get_field('kunnskapskilde_navn', get_the_ID()) ?: get_the_title(),
                'kort_beskrivelse' => get_field('kort_beskrivelse', get_the_ID()),
                // Lenken til kilden vises bare for innloggede (Bård 06.11.2026).
                'ekstern_lenke'    => is_user_logged_in() ? get_field('ekstern_lenke', get_the_ID()) : '',
                'logg_inn_url'     => (!is_user_logged_in() && get_field('ekstern_lenke', get_the_ID()))
                    ? home_url('/logg-inn/?redirect_to=' . rawurlencode(get_the_permalink()))
                    : '',
                'utgiver'          => get_field('utgiver', get_the_ID()),
                'kildetype'        => $kildetype_val,
                'utgivelsesaar'    => get_field('utgivelsesaar', get_the_ID()),
                'permalink'        => get_the_permalink(),
                'temagruppe_terms' => $temagruppe_terms_post,
                'temagruppe_slugs' => !empty($temagruppe_terms_post) ? implode(' ', wp_list_pluck($temagruppe_terms_post, 'slug')) : '',
                'geo_tokens'       => bimverdi_geo_filter_tokens($geo_val),
                'geo_fylker'       => array_filter(array_map('bimverdi_geo_fylke_navn', $geo_val['fylker'])),
                'geo_tekst'        => implode('; ', bimverdi_geo_region_linjer($geo_val['fylker'], $geo_val['kommuner'])),
                'kildepartner'     => absint(get_post_meta(get_the_ID(), 'kilde_partner', true)),
            ];
        endwhile; wp_reset_postdata();

        // Icon map for kildetype
        $icon_map = [
            'standard' => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"></path><rect x="9" y="3" width="6" height="4" rx="2"></rect><path d="m9 14 2 2 4-4"></path>',
            'veiledning' => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>',
            'veileder' => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>',
            'forskrift_norsk' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>',
            'forordning_eu' => '<circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>',
            'mal' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><line x1="10" y1="9" x2="8" y2="9"></line>',
            'forskningsrapport' => '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>',
            'opplaering' => '<path d="M22 10v6M2 10l10-5 10 5-10 5z"></path><path d="M6 12v5c3 3 9 3 12 0v-5"></path>',
            'nettressurs' => '<circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path>',
        ];
        $default_icon = '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"></path><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"></path>';
        ?>

        <!-- Fargekoder: lenke og bruksrett (Bård 05.11.2026) -->
        <?php if (function_exists('bimverdi_kilde_fargekode_forklaring')) echo bimverdi_kilde_fargekode_forklaring(); ?>

        <!-- Grid View -->
        <div id="kunnskapskilde-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-8">
            <?php foreach ($items as $item):
                $forste_kildetype = $item['kildetype'][0] ?? '';
                $icon_path = isset($icon_map[$forste_kildetype]) ? $icon_map[$forste_kildetype] : $default_icon;
            ?>

            <div class="kunnskapskilde-card bg-white rounded-xl border border-[#E7E5E4] shadow-sm overflow-hidden hover:shadow-md hover:border-[#D6D3D1] transition-all group"
               data-title="<?php echo esc_attr(strtolower($item['navn'])); ?>"
               data-utgiver="<?php echo esc_attr(strtolower($item['utgiver'])); ?>"
               data-temagruppe="<?php echo esc_attr($item['temagruppe_slugs']); ?>"
               data-kildetype="<?php echo esc_attr(implode(' ', $item['kildetype'])); ?>"
               data-geo="<?php echo esc_attr(implode(' ', $item['geo_tokens'])); ?>"
               data-kildepartner="<?php echo esc_attr($item['kildepartner'] ?: ''); ?>">

                <!-- Icon Header -->
                <div class="h-32 bg-[#FAFAF9] overflow-hidden flex items-center justify-center p-6">
                    <div class="w-16 h-16 bg-white rounded-lg flex items-center justify-center shadow-sm">
                        <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="text-[#57534E]"><?php echo $icon_path; ?></svg>
                    </div>
                </div>

                <!-- Content -->
                <div class="p-5">
                    <div class="flex flex-wrap gap-2 mb-3">
                        <?php if (function_exists('bimverdi_kilde_fargekode_firkant')) echo bimverdi_kilde_fargekode_firkant($item['id']); ?>
                        <?php if (!empty($item['temagruppe_terms'])): ?>
                        <span class="text-xs font-medium bg-[#F5F5F4] text-[#57534E] px-2 py-1 rounded">
                            <?php echo esc_html($item['temagruppe_terms'][0]->name); ?>
                        </span>
                        <?php endif; ?>
                        <?php foreach ($item['kildetype'] as $kildetype_slug): ?>
                        <span class="text-xs font-medium bg-[#F5F5F4] text-[#57534E] px-2 py-1 rounded">
                            <?php echo esc_html(bimverdi_kildekategori_label($kildetype_slug)); ?>
                        </span>
                        <?php endforeach; ?>
                        <?php if ($item['geo_fylker']): ?>
                        <span class="inline-flex items-center gap-1 text-xs font-medium bg-[#F5F5F4] text-[#57534E] px-2 py-1 rounded" title="<?php echo esc_attr('Regionalt: ' . $item['geo_tekst']); ?>">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                            <?php echo esc_html(implode(', ', $item['geo_fylker'])); ?>
                        </span>
                        <?php endif; ?>
                    </div>

                    <h3 class="text-lg font-bold text-[#111827] mb-1 group-hover:text-[#57534E] transition-colors line-clamp-2">
                        <?php echo esc_html($item['navn']); ?>
                    </h3>

                    <?php if ($item['utgiver'] || $item['utgivelsesaar']): ?>
                    <p class="text-sm text-[#57534E] mb-3">
                        <?php
                        $meta_parts = [];
                        if ($item['utgiver']) $meta_parts[] = $item['utgiver'];
                        if ($item['utgivelsesaar']) {
                            $meta_parts[] = ($item['utgivelsesaar'] === 'eldre') ? 'Eldre enn 2022' : $item['utgivelsesaar'];
                        }
                        echo esc_html(implode(' - ', $meta_parts));
                        ?>
                    </p>
                    <?php endif; ?>

                    <?php if ($item['kort_beskrivelse']): ?>
                    <p class="text-sm text-[#57534E] mb-4 line-clamp-2">
                        <?php echo esc_html(wp_trim_words($item['kort_beskrivelse'], 15)); ?>
                    </p>
                    <?php endif; ?>

                    <div class="flex gap-2 pt-4 border-t border-[#E7E5E4]">
                        <a href="<?php echo esc_url($item['permalink']); ?>"
                           class="flex-1 px-4 py-2 text-sm font-medium text-center text-[#111827] bg-[#F5F5F4] rounded-lg hover:bg-[#E7E5E4] transition-colors">
                            Se detaljer
                        </a>
                        <?php if (!empty($item['ekstern_lenke'])): ?>
                        <a href="<?php echo esc_url($item['ekstern_lenke']); ?>"
                           target="_blank"
                           rel="noopener"
                           class="px-4 py-2 text-sm font-medium text-center text-white bg-[#111827] rounded-lg hover:bg-[#1F2937] transition-colors">
                            Besøk
                        </a>
                        <?php elseif (!empty($item['logg_inn_url'])): ?>
                        <a href="<?php echo esc_url($item['logg_inn_url']); ?>"
                           class="px-4 py-2 text-sm font-medium text-center text-white bg-[#111827] rounded-lg hover:bg-[#1F2937] transition-colors"
                           title="Logg inn for å åpne kilden">
                            Logg inn
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php endforeach; ?>
        </div>

        <!-- List View (hidden by default) -->
        <div id="kunnskapskilde-list" style="display:none" class="mb-8">
            <div class="bg-white rounded-xl border border-[#E7E5E4] overflow-hidden">
                <!-- Sorterbare kolonneoverskrifter (Bård, Trello #348 punkt 3.4) -->
                <table id="kunnskapskilde-table" class="w-full text-sm text-left">
                    <thead class="bg-[#FAFAF9] border-b border-[#E7E5E4]">
                        <tr>
                            <th class="px-4 py-3 font-medium text-[#57534E] cursor-pointer hover:text-[#111827] select-none" data-sort="navn">
                                <span class="inline-flex items-center gap-1">Navn <svg class="w-3 h-3 opacity-40" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m7 15 5 5 5-5"/><path d="m7 9 5-5 5 5"/></svg></span>
                            </th>
                            <th class="px-4 py-3 font-medium text-[#57534E] cursor-pointer hover:text-[#111827] select-none" data-sort="type">
                                <span class="inline-flex items-center gap-1">Kilde-kategori <svg class="w-3 h-3 opacity-40" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m7 15 5 5 5-5"/><path d="m7 9 5-5 5 5"/></svg></span>
                            </th>
                            <th class="px-4 py-3 font-medium text-[#57534E] cursor-pointer hover:text-[#111827] select-none" data-sort="utgiver">
                                <span class="inline-flex items-center gap-1">Utgiver <svg class="w-3 h-3 opacity-40" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m7 15 5 5 5-5"/><path d="m7 9 5-5 5 5"/></svg></span>
                            </th>
                            <th class="px-4 py-3 font-medium text-[#57534E] cursor-pointer hover:text-[#111827] select-none w-20" data-sort="aar">
                                <span class="inline-flex items-center gap-1">År <svg class="w-3 h-3 opacity-40" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m7 15 5 5 5-5"/><path d="m7 9 5-5 5 5"/></svg></span>
                            </th>
                            <th class="px-4 py-3 font-medium text-[#57534E] w-28">Lenker</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E7E5E4]">
                        <?php foreach ($items as $item): ?>
                        <tr class="kunnskapskilde-card hover:bg-[#FAFAF9] transition-colors"
                            data-title="<?php echo esc_attr(strtolower($item['navn'])); ?>"
                            data-utgiver="<?php echo esc_attr(strtolower($item['utgiver'])); ?>"
                            data-temagruppe="<?php echo esc_attr($item['temagruppe_slugs']); ?>"
                            data-kildetype="<?php echo esc_attr(implode(' ', $item['kildetype'])); ?>"
                            data-geo="<?php echo esc_attr(implode(' ', $item['geo_tokens'])); ?>"
                            data-kildepartner="<?php echo esc_attr($item['kildepartner'] ?: ''); ?>"
                            data-kildetype-label="<?php echo esc_attr(mb_strtolower(implode(', ', array_map('bimverdi_kildekategori_label', $item['kildetype'])))); ?>"
                            data-aar="<?php echo esc_attr($item['utgivelsesaar'] === 'eldre' ? '0' : (string) (int) $item['utgivelsesaar']); ?>">
                            <td class="px-4 py-3">
                                <!-- Navnet lenker til detaljsiden (Bård, Trello #348 punkt 3.3) -->
                                <div class="flex items-center gap-2">
                                    <?php if (function_exists('bimverdi_kilde_fargekode_firkant')) echo bimverdi_kilde_fargekode_firkant($item['id']); ?>
                                    <a href="<?php echo esc_url($item['permalink']); ?>" class="font-medium text-[#111827] hover:underline"><?php echo esc_html($item['navn']); ?></a>
                                </div>
                                <?php if ($item['kort_beskrivelse']): ?>
                                <div class="text-xs text-[#57534E] mt-0.5 line-clamp-1"><?php echo esc_html(wp_trim_words($item['kort_beskrivelse'], 12)); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap gap-1">
                                <?php foreach ($item['kildetype'] as $kildetype_slug): ?>
                                <span class="text-xs font-medium bg-[#F5F5F4] text-[#57534E] px-2 py-1 rounded whitespace-nowrap">
                                    <?php echo esc_html(bimverdi_kildekategori_label($kildetype_slug)); ?>
                                </span>
                                <?php endforeach; ?>
                                <?php if ($item['geo_fylker']): ?>
                                <span class="inline-flex items-center gap-1 text-xs font-medium bg-[#F5F5F4] text-[#57534E] px-2 py-1 rounded whitespace-nowrap" title="<?php echo esc_attr('Regionalt: ' . $item['geo_tekst']); ?>">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <?php echo esc_html(implode(', ', $item['geo_fylker'])); ?>
                                </span>
                                <?php endif; ?>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-[#57534E]"><?php echo esc_html($item['utgiver']); ?></td>
                            <td class="px-4 py-3 text-[#57534E]">
                                <?php
                                if ($item['utgivelsesaar']) {
                                    echo esc_html($item['utgivelsesaar'] === 'eldre' ? '<2022' : $item['utgivelsesaar']);
                                }
                                ?>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <a href="<?php echo esc_url($item['permalink']); ?>" class="text-[#111827] hover:text-[#57534E] transition-colors" title="Se detaljer">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 18 6-6-6-6"/></svg>
                                    </a>
                                    <?php if (!empty($item['ekstern_lenke'])): ?>
                                    <a href="<?php echo esc_url($item['ekstern_lenke']); ?>" target="_blank" rel="noopener" class="text-[#111827] hover:text-[#57534E] transition-colors" title="Besøk ekstern kilde">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                                    </a>
                                    <?php elseif (!empty($item['logg_inn_url'])): ?>
                                    <a href="<?php echo esc_url($item['logg_inn_url']); ?>" class="text-[#111827] hover:text-[#57534E] transition-colors" title="Logg inn for å åpne kilden" aria-label="Logg inn for å åpne kilden">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php else: ?>

        <!-- Empty State -->
        <div class="bg-white rounded-lg border border-[#E7E5E4] text-center py-16 px-6">
            <div class="w-16 h-16 bg-[#F5F5F4] rounded-full flex items-center justify-center mx-auto mb-4">
                <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-[#57534E]"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            </div>
            <h3 class="text-xl font-bold text-[#111827] mb-2">Ingen kunnskapskilder funnet</h3>
            <p class="text-[#57534E] mb-6 max-w-md mx-auto">Prøv å justere filtrene eller søket for å finne det du leter etter</p>
            <a href="<?php echo get_post_type_archive_link('kunnskapskilde'); ?>" class="inline-flex items-center px-5 py-2.5 text-sm font-medium rounded-lg text-white bg-[#111827] hover:bg-[#1F2937] transition-colors">
                Vis alle kunnskapskilder
            </a>
        </div>

        <?php endif; ?>

        <?php get_template_part('parts/components/archive-cta', null, [
            'title'       => 'Vil du bidra?',
            'description' => 'Logg inn for å registrere egne kunnskapskilder og få tilgang til deltakerinnhold.',
            'cta_text'    => 'Logg inn',
            'cta_url'     => '/logg-inn/',
            'icon'        => 'log-in',
            'show_for'    => 'logged_out',
        ]); ?>

    </div>
</div>

<!-- Live Filter Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    var searchInput = document.getElementById('kunnskapskilde-filter-form-search');
    var checkboxes = document.querySelectorAll('.filter-checkbox');
    var gridEl = document.getElementById('kunnskapskilde-grid');
    var listEl = document.getElementById('kunnskapskilde-list');
    var visibleCountEl = document.getElementById('visible-count');
    var visibleCountMobile = document.getElementById('visible-count-mobile');
    var resetBtn = document.getElementById('reset-filters');
    var sheetResultCount = document.querySelector('.bv-filter-sheet__result-count');

    var debounceTimer;

    function updateVisibleCount(count) {
        if (visibleCountEl) visibleCountEl.textContent = count;
        if (visibleCountMobile) visibleCountMobile.textContent = count;
        if (sheetResultCount) sheetResultCount.textContent = count;
    }

    // Build URL from current filter state (read only from desktop dropdowns to avoid duplicates)
    function updateURL() {
        var params = new URLSearchParams();
        var searchTerm = searchInput ? searchInput.value.trim() : '';
        if (searchTerm) params.set('s', searchTerm);

        var filterMap = {
            'temagruppe': '.filter-temagruppe:checked',
            'kildetype': '.filter-kildetype:checked',
            'geo': '.filter-geo:checked',
            'kildepartner': '.filter-kildepartner:checked'
        };
        Object.keys(filterMap).forEach(function(key) {
            var checked = document.querySelectorAll('[data-multiselect] ' + filterMap[key]);
            checked.forEach(function(cb) { params.append(key, cb.value); });
        });

        if (typeof currentSort !== 'undefined' && currentSort) {
            params.set('sort', currentSort);
            params.set('order', currentOrder);
        }

        var newURL = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
        history.replaceState(null, '', newURL);
    }

    // Restore filters from URL params on page load
    function restoreFromURL() {
        var params = new URLSearchParams(window.location.search);
        if (!params.toString()) return false;

        var hasFilters = false;

        // Restore search
        var s = params.get('s');
        if (s && searchInput) {
            searchInput.value = s;
            hasFilters = true;
        }

        // Restore checkboxes
        var filterMap = {
            'temagruppe': '.filter-temagruppe',
            'kildetype': '.filter-kildetype',
            'geo': '.filter-geo',
            'kildepartner': '.filter-kildepartner'
        };
        Object.keys(filterMap).forEach(function(key) {
            var values = params.getAll(key);
            if (values.length > 0) {
                hasFilters = true;
                values.forEach(function(val) {
                    // Check desktop checkbox
                    var cb = document.querySelector(filterMap[key] + '[value="' + CSS.escape(val) + '"]');
                    if (cb) {
                        cb.checked = true;
                        cb.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    // Check mobile checkbox
                    var mobileCb = document.querySelector('#mobile-filter-sheet input[value="' + CSS.escape(val) + '"]' + filterMap[key].replace('.', '.'));
                    if (mobileCb) mobileCb.checked = true;
                });
            }
        });

        return hasFilters;
    }

    function applyFilters() {
        var searchTerm = searchInput ? searchInput.value.toLowerCase().trim() : '';
        var selectedTemagruppe = Array.from(document.querySelectorAll('.filter-temagruppe:checked')).map(function(cb) { return cb.value; });
        var selectedKildetype = Array.from(document.querySelectorAll('.filter-kildetype:checked')).map(function(cb) { return cb.value; });
        var selectedGeo = Array.from(document.querySelectorAll('.filter-geo:checked')).map(function(cb) { return cb.value; });
        var selectedKildepartner = Array.from(document.querySelectorAll('.filter-kildepartner:checked')).map(function(cb) { return cb.value; });

        // Filter all cards in both grid and list
        var allCards = document.querySelectorAll('.kunnskapskilde-card');
        allCards.forEach(function(card) {
            var title = card.dataset.title || '';
            var cardTemagruppe = card.dataset.temagruppe || '';
            var cardKildetype = (card.dataset.kildetype || '').split(' ');
            var cardGeo = (card.dataset.geo || '').split(' ');

            var utgiver = card.dataset.utgiver || '';
            var matchesSearch = !searchTerm || title.includes(searchTerm) || utgiver.includes(searchTerm);
            var matchesTemagruppe = selectedTemagruppe.length === 0 || selectedTemagruppe.some(function(t) { return cardTemagruppe.includes(t); });
            var matchesKildetype = selectedKildetype.length === 0 || selectedKildetype.some(function(k) { return cardKildetype.includes(k); });
            var matchesGeo = selectedGeo.length === 0 || selectedGeo.some(function(g) { return cardGeo.includes(g); });
            var matchesKildepartner = selectedKildepartner.length === 0 || selectedKildepartner.indexOf(card.dataset.kildepartner || '') !== -1;

            card.style.display = (matchesSearch && matchesTemagruppe && matchesKildetype && matchesGeo && matchesKildepartner) ? '' : 'none';
        });

        // Count only from active (visible) container to avoid double-counting
        var activeContainer = (listEl && !listEl.classList.contains('hidden')) ? listEl : gridEl;
        var visibleCards = activeContainer ? activeContainer.querySelectorAll('.kunnskapskilde-card:not([style*="display: none"])').length : 0;

        updateVisibleCount(visibleCards);
        updateURL();
    }

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(applyFilters, 200);
        });
    }

    checkboxes.forEach(function(cb) {
        cb.addEventListener('change', applyFilters);
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', function() {
            if (searchInput) searchInput.value = '';
            checkboxes.forEach(function(cb) {
                cb.checked = false;
            });
            // Also reset dropdown count badges
            document.querySelectorAll('[data-multiselect] [data-count]').forEach(function(badge) {
                badge.textContent = '0';
                badge.classList.remove('opacity-100');
                badge.classList.add('opacity-0');
                badge.setAttribute('aria-hidden', 'true');
            });
            // Reset mobile count badge
            var mobileCount = document.querySelector('[data-mobile-count]');
            if (mobileCount) {
                mobileCount.textContent = '0';
                mobileCount.classList.remove('opacity-100');
                mobileCount.classList.add('opacity-0');
            }
            applyFilters();
        });
    }

    // --- Sortering i listevisning (Bård, Trello #348 punkt 3.4) ---
    var currentSort = '';
    var currentOrder = 'asc';

    function sortValue(row, column) {
        switch (column) {
            case 'navn':    return row.dataset.title || '';
            case 'type':    return row.dataset.kildetypeLabel || '';
            case 'utgiver': return row.dataset.utgiver || '';
            case 'aar':     return parseInt(row.dataset.aar || '0', 10);
        }
        return '';
    }

    function sortTable(column, keepOrder) {
        if (!keepOrder) {
            if (currentSort === column) {
                currentOrder = currentOrder === 'asc' ? 'desc' : 'asc';
            } else {
                currentSort = column;
                currentOrder = 'asc';
            }
        }

        var table = document.getElementById('kunnskapskilde-table');
        if (!table) return;
        var tbody = table.querySelector('tbody');
        var rows = Array.from(tbody.querySelectorAll('tr'));
        var dir = currentOrder === 'asc' ? 1 : -1;

        rows.sort(function(a, b) {
            var av = sortValue(a, currentSort);
            var bv = sortValue(b, currentSort);
            // Tomme verdier nederst uansett retning
            var aEmpty = av === '' || av === 0;
            var bEmpty = bv === '' || bv === 0;
            if (aEmpty !== bEmpty) return aEmpty ? 1 : -1;
            if (typeof av === 'number') return (av - bv) * dir;
            return av.localeCompare(bv, 'nb') * dir;
        });
        rows.forEach(function(row) { tbody.appendChild(row); });

        table.querySelectorAll('th[data-sort]').forEach(function(th) {
            var svg = th.querySelector('svg');
            if (!svg) return;
            var active = th.dataset.sort === currentSort;
            svg.style.opacity = active ? '1' : '0.4';
            svg.style.transform = (active && currentOrder === 'desc') ? 'rotate(180deg)' : '';
            th.setAttribute('aria-sort', active ? (currentOrder === 'asc' ? 'ascending' : 'descending') : 'none');
        });

        updateURL();
    }

    document.querySelectorAll('#kunnskapskilde-table th[data-sort]').forEach(function(th) {
        th.addEventListener('click', function() { sortTable(this.dataset.sort); });
    });

    // Restore filters from URL and apply
    restoreFromURL();
    var initParams = new URLSearchParams(window.location.search);
    if (initParams.get('sort')) {
        currentSort = initParams.get('sort');
        currentOrder = initParams.get('order') === 'desc' ? 'desc' : 'asc';
        sortTable(currentSort, true);
    }
    applyFilters();
});
</script>

<?php get_footer(); ?>
