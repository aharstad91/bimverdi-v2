<?php
/**
 * Single Artikkel Template
 *
 * Displays a single article with author byline and company info
 *
 * @package BIMVerdi
 */

get_header();

// Get article data
$artikkel_bedrift = get_field('artikkel_bedrift');
$artikkel_ingress = get_field('artikkel_ingress');
$author_id = (int) get_post_field('post_author', get_the_ID());
$author_name = get_the_author_meta('display_name', $author_id);
if (empty($author_name)) {
    $first = get_the_author_meta('first_name', $author_id);
    $last  = get_the_author_meta('last_name', $author_id);
    $author_name = trim($first . ' ' . $last);
}
if (empty($author_name)) {
    $author_name = get_the_author_meta('user_login', $author_id);
}
$author_avatar = get_avatar_url($author_id, array('size' => 80));
// Medforfattere som rene ID-er uansett ACF-returformat (prod kan avvike fra
// acf-json), uten hovedforfatteren selv.
$medforfattere_ids = function_exists('bimverdi_artikkel_medforfatter_ids')
    ? bimverdi_artikkel_medforfatter_ids(get_the_ID())
    : array_map('intval', (array) get_field('artikkel_medforfattere', get_the_ID(), false));
$medforfattere_ids = array_values(array_diff(array_filter($medforfattere_ids), array($author_id)));

// Category from taxonomy (artikkelkategori) instead of ACF field
$artikkel_kategorier = wp_get_post_terms(get_the_ID(), 'artikkelkategori');
$artikkel_kategori_name = !empty($artikkel_kategorier) ? $artikkel_kategorier[0]->name : '';

// Foretak for bylinen: feltet på artikkelen, ellers forfatterens foretak.
// Kjeden bor nå i bimverdi_artikkel_foretak_id() (mu-plugins/bimverdi-artikkel-helpers.php)
// så den ikke er duplisert her og i klassifiseringen. Samme rekkefølge og
// samme resultat som den innlinjede varianten dette erstattet.
if (function_exists('bimverdi_artikkel_foretak_id')) {
    $artikkel_bedrift = bimverdi_artikkel_foretak_id(get_the_ID()) ?: '';
}

// Get company info
$company_name = '';
$company_url = '';
if ($artikkel_bedrift) {
    $company_name = get_the_title($artikkel_bedrift);
    $company_url = get_permalink($artikkel_bedrift);
}

// Medforfattere vises side om side med forfatteren, øverst og i «Om forfatteren»
// (Bård 10.12.2026). Foretaket er medforfatterens eget, ikke artikkelens.
$medforfattere = array();
foreach ($medforfattere_ids as $uid) {
    $u = get_userdata($uid);
    if (!$u) {
        continue;
    }
    $navn = $u->display_name ?: trim($u->first_name . ' ' . $u->last_name) ?: $u->user_login;
    $foretak_id = function_exists('bimverdi_artikkel_bruker_foretak_id')
        ? bimverdi_artikkel_bruker_foretak_id($uid)
        : (int) get_user_meta($uid, 'bimverdi_company_id', true);
    $foretak_ok = $foretak_id && get_post_status($foretak_id) === 'publish';
    $medforfattere[] = array(
        'id'           => (int) $uid,
        'navn'         => $navn,
        'avatar'       => get_avatar_url($uid, array('size' => 80)),
        'bio'          => get_the_author_meta('description', $uid),
        'foretak_navn' => $foretak_ok ? get_the_title($foretak_id) : '',
        'foretak_url'  => $foretak_ok ? get_permalink($foretak_id) : '',
    );
}

// Get temagrupper
$temagrupper = get_the_terms(get_the_ID(), 'temagruppe');
?>

<article class="bg-white">

    <!-- Back link -->
    <div class="container mx-auto px-4 pt-6">
        <a href="<?php echo esc_url(get_post_type_archive_link('artikkel')); ?>" class="inline-flex items-center gap-1.5 text-sm text-[#5A5A5A] hover:text-[#1A1A1A] transition-colors">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
            Artikler
        </a>
    </div>

    <!-- Diskusjonsbanner (Bård, Trello #347 punkt 2) -->
    <div class="container mx-auto px-4 pt-6">
        <?php
        if (function_exists('bimverdi_diskusjon_banner')) {
            bimverdi_diskusjon_banner(['class' => 'max-w-3xl mx-auto']);
        }
        // Delingsvalg (Bård, Trello #348 punkt 9): raden lå nederst i artikkelen
        // og er flyttet hit — «øverst på ALLE sider, ikke nederst som i ARTIKLER».
        if (function_exists('bimverdi_delingsvalg')) {
            bimverdi_delingsvalg([
                'label' => 'Del artikkelen:',
                'class' => 'max-w-3xl mx-auto',
            ]);
        }
        ?>
    </div>

    <!-- Hero section -->
    <div class="bg-gradient-to-b from-gray-50 to-white py-12 lg:py-16">
        <div class="container mx-auto px-4">
            <div class="max-w-3xl mx-auto">

                <!-- Category badge -->
                <?php if ($artikkel_kategori_name) : ?>
                    <div class="mb-4">
                        <span class="inline-flex items-center gap-1.5 text-xs font-medium px-2.5 py-1 rounded-full bg-[#F5F5F4] text-[#57534E]">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/></svg>
                            <?php echo esc_html($artikkel_kategori_name); ?>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Title -->
                <h1 class="text-3xl lg:text-4xl font-bold text-gray-900 mb-4">
                    <?php the_title(); ?>
                    <?php echo bimverdi_admin_id_badge(); ?>
                </h1>

                <!-- Ingress -->
                <?php if ($artikkel_ingress) : ?>
                    <p class="text-xl text-gray-600 leading-relaxed mb-6">
                        <?php echo esc_html($artikkel_ingress); ?>
                    </p>
                <?php endif; ?>

                <!-- Author & meta -->
                <div class="pt-4 border-t border-gray-200">

                    <!-- Forfatter + medforfattere: inntil 3 side om side, resten brytes til ny rad (Bård 10.12.2026) -->
                    <style>
                    .bv-forfattere { display: grid; grid-template-columns: 1fr; gap: 16px 24px; }
                    @media (min-width: 640px) { .bv-forfattere { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
                    </style>
                    <div class="bv-forfattere">
                        <div class="flex items-start gap-3">
                            <img src="<?php echo esc_url($author_avatar); ?>" alt="<?php echo esc_attr($author_name); ?>" class="w-12 h-12 rounded-full bg-[#F5F5F4] object-cover">
                            <div>
                                <div class="font-semibold text-gray-900"><?php echo esc_html($author_name); ?></div>
                                <?php if ($company_name) : ?>
                                    <a href="<?php echo esc_url($company_url); ?>" class="block text-sm text-orange-600 hover:underline">
                                        <?php echo esc_html($company_name); ?>
                                    </a>
                                <?php endif; ?>
                                <?php // Lukket melding (krav 31) til hver forfatter.
                                get_template_part('parts/components/lukket-melding-knapp', null, ['mottaker_id' => $author_id]); ?>
                            </div>
                        </div>
                        <?php foreach ($medforfattere as $mf) : ?>
                            <div class="flex items-start gap-3">
                                <img src="<?php echo esc_url($mf['avatar']); ?>" alt="<?php echo esc_attr($mf['navn']); ?>" class="w-12 h-12 rounded-full bg-[#F5F5F4] object-cover">
                                <div>
                                    <div class="font-semibold text-gray-900"><?php echo esc_html($mf['navn']); ?></div>
                                    <?php if ($mf['foretak_navn']) : ?>
                                        <a href="<?php echo esc_url($mf['foretak_url']); ?>" class="block text-sm text-orange-600 hover:underline">
                                            <?php echo esc_html($mf['foretak_navn']); ?>
                                        </a>
                                    <?php endif; ?>
                                    <?php get_template_part('parts/components/lukket-melding-knapp', null, ['mottaker_id' => $mf['id']]); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Date & Reading time, under forfatterne -->
                    <div class="mt-4 flex items-center gap-1 text-sm text-gray-500">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
                        <?php echo bimverdi_format_date(); ?>
                        <span class="mx-1">&middot;</span>
                        <?php echo esc_html(bimverdi_reading_time()); ?>
                    </div>

                </div>

            </div>
        </div>
    </div>

    <!-- Featured image -->
    <?php if (has_post_thumbnail()) : ?>
        <div class="container mx-auto px-4 -mt-4">
            <div class="max-w-4xl mx-auto">
                <img src="<?php echo esc_url(get_the_post_thumbnail_url(get_the_ID(), 'large')); ?>"
                     alt="<?php the_title_attribute(); ?>"
                     class="w-full h-auto rounded-lg shadow-sm">
            </div>
        </div>
    <?php endif; ?>

    <!-- Content -->
    <div class="container mx-auto px-4 py-8 lg:py-12">
        <div class="max-w-3xl mx-auto">

            <!-- Article content -->
            <div class="prose prose-lg max-w-none">
                <?php the_content(); ?>
            </div>

            <?php
            // Eksterne lenker fra skrive-skjemaet på Min Side (feltet «Eksterne
            // lenker», lagret i bimverdi-artikkel-submission.php). Typisk lenke
            // til originalartikkelen hos foretaket (Bård, møte 24.09).
            $eksterne_lenker = get_post_meta(get_the_ID(), '_bv_eksterne_lenker', true);
            $eksterne_lenker = is_array($eksterne_lenker) ? array_filter($eksterne_lenker, function ($l) {
                return !empty($l['url']);
            }) : [];
            if ($eksterne_lenker) : ?>
                <div class="mt-8 pt-6 border-t border-[#E5E0D8]">
                    <h2 class="text-sm font-semibold text-[#57534E] mb-3">Les mer</h2>
                    <ul class="space-y-2">
                        <?php foreach ($eksterne_lenker as $lenke) : ?>
                            <li>
                                <a href="<?php echo esc_url($lenke['url']); ?>" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-1.5 font-medium text-[#1A1A1A] underline decoration-[#FF8B5E] underline-offset-4 hover:text-[#FF8B5E]">
                                    <?php echo esc_html(!empty($lenke['label']) ? $lenke['label'] : preg_replace('#^https?://(www\.)?#', '', untrailingslashit($lenke['url']))); ?>
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h3"/></svg>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php
            // Snarvei for forfatter/kollega: rett til redigering på Min Side.
            // Admin redigerer i wp-admin og får ikke lenken her.
            if (is_user_logged_in() && !current_user_can('manage_options')
                && function_exists('bimverdi_artikkel_kan_redigere')
                && bimverdi_artikkel_kan_redigere(get_the_ID())
                && !bimverdi_artikkel_er_laast(get_the_ID())) : ?>
                <p class="mt-8 text-sm">
                    <a href="<?php echo esc_url(add_query_arg('id', get_the_ID(), home_url('/min-side/artikler/rediger/'))); ?>"
                       class="inline-flex items-center gap-1.5 text-[#5A5A5A] hover:text-[#1A1A1A]">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                        Rediger artikkelen
                    </a>
                </p>
            <?php endif; ?>

            <!-- Temagrupper -->
            <?php if ($temagrupper && !is_wp_error($temagrupper)) : ?>
                <div class="mt-8 pt-6 border-t border-[#E5E0D8]">
                    <span class="text-sm text-[#5A5A5A] mr-2">Temagrupper:</span>
                    <?php foreach ($temagrupper as $temagruppe) : ?>
                        <span class="inline-flex items-center text-xs font-medium px-2.5 py-1 rounded-full bg-[#F5F5F4] text-[#57534E] mr-2">
                            <?php echo esc_html($temagruppe->name); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php
            // Diskusjon: kommentartråd under artikkelen (Bård, kort #337 24.08).
            // Aktivering styres av bimverdi_diskusjon_aktiv() i
            // mu-plugins/bimverdi-still-sporsmal.php; comments.php har samme vakt
            // og rendrer ingenting uten den — vakten her holder wrapper-diven unna
            // når diskusjonen er av.
            if (function_exists('bimverdi_diskusjon_aktiv') && bimverdi_diskusjon_aktiv()
                && (comments_open() || get_comments_number() > 0)) {
                echo '<div class="mt-8">';
                comments_template();
                echo '</div>';
            }
            ?>

        </div>
    </div>

    <!-- Author box -->
    <div class="container mx-auto px-4 py-8 lg:py-12">
        <div class="max-w-3xl mx-auto">
            <div class="border-t border-[#E5E0D8] pt-8">
                <div class="flex flex-col sm:flex-row gap-4">
                    <img src="<?php echo esc_url($author_avatar); ?>" alt="<?php echo esc_attr($author_name); ?>" class="w-20 h-20 rounded-full bg-[#F5F5F4] object-cover">
                    <div class="flex-1">
                        <h3 class="font-semibold text-[#1A1A1A] mb-1"><?php echo $medforfattere ? 'Om forfatterne' : 'Om forfatteren'; ?></h3>
                        <p class="text-[#1A1A1A] font-medium"><?php echo esc_html($author_name); ?></p>
                        <?php
                        $author_bio = get_the_author_meta('description', $author_id);
                        if ($author_bio) : ?>
                            <p class="text-[#5A5A5A] text-sm mt-1 mb-3"><?php echo esc_html($author_bio); ?></p>
                        <?php endif; ?>
                        <?php if ($company_name) : ?>
                            <p class="text-[#5A5A5A] text-sm mb-3">
                                <?php echo esc_html($company_name); ?>
                            </p>
                            <a href="<?php echo esc_url($company_url); ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#FF8B5E] hover:underline">
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/></svg>
                                Se foretakets profil
                            </a>
                        <?php endif; ?>
                        <div><?php get_template_part('parts/components/lukket-melding-knapp', null, ['mottaker_id' => $author_id]); ?></div>
                    </div>
                </div>
                <?php foreach ($medforfattere as $mf) : ?>
                    <div class="flex flex-col sm:flex-row gap-4 mt-8">
                        <img src="<?php echo esc_url($mf['avatar']); ?>" alt="<?php echo esc_attr($mf['navn']); ?>" class="w-20 h-20 rounded-full bg-[#F5F5F4] object-cover">
                        <div class="flex-1">
                            <p class="text-[#1A1A1A] font-medium"><?php echo esc_html($mf['navn']); ?></p>
                            <?php if ($mf['bio']) : ?>
                                <p class="text-[#5A5A5A] text-sm mt-1 mb-3"><?php echo esc_html($mf['bio']); ?></p>
                            <?php endif; ?>
                            <?php if ($mf['foretak_navn']) : ?>
                                <p class="text-[#5A5A5A] text-sm mb-3"><?php echo esc_html($mf['foretak_navn']); ?></p>
                                <a href="<?php echo esc_url($mf['foretak_url']); ?>" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#FF8B5E] hover:underline">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/></svg>
                                    Se foretakets profil
                                </a>
                            <?php endif; ?>
                            <div><?php get_template_part('parts/components/lukket-melding-knapp', null, ['mottaker_id' => $mf['id']]); ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- More articles from same company -->
    <?php
    if ($artikkel_bedrift) :
        $related_articles = new WP_Query(array(
            'post_type' => 'artikkel',
            'post_status' => 'publish',
            'posts_per_page' => 3,
            'post__not_in' => array(get_the_ID()),
            'meta_query' => array(
                array(
                    'key' => 'artikkel_bedrift',
                    'value' => $artikkel_bedrift,
                ),
            ),
        ));

        if ($related_articles->have_posts()) :
    ?>
    <div class="container mx-auto px-4 py-8 lg:py-12 border-t border-[#E5E0D8]">
        <div class="max-w-5xl mx-auto">
            <h2 class="text-xl font-bold text-[#1A1A1A] mb-6">
                Flere artikler fra <?php echo esc_html($company_name); ?>
            </h2>
            <div class="grid md:grid-cols-3 gap-6">
                <?php while ($related_articles->have_posts()) : $related_articles->the_post(); ?>
                    <div class="bg-white rounded-lg border border-[#E5E0D8] overflow-hidden">
                        <div class="p-5">
                            <h3 class="font-semibold text-[#1A1A1A] mb-2">
                                <a href="<?php the_permalink(); ?>" class="hover:text-[#FF8B5E] transition-colors">
                                    <?php the_title(); ?>
                                </a>
                            </h3>
                            <?php if (has_excerpt() || get_field('artikkel_ingress')) : ?>
                                <p class="text-sm text-[#5A5A5A] mb-3"><?php echo wp_trim_words(get_field('artikkel_ingress') ?: get_the_excerpt(), 20); ?></p>
                            <?php endif; ?>
                            <span class="text-xs text-[#78716C]"><?php echo bimverdi_format_date(get_the_ID()); ?></span>
                        </div>
                    </div>
                <?php endwhile; wp_reset_postdata(); ?>
            </div>
        </div>
    </div>
    <?php
        endif;
    endif;
    ?>

    <!-- Ressurs-rigg: fast fot m/ samme tema (erstatter tidligere «Relaterte artikler»-seksjon, jf. møte m/ Bård 18.08.2026) -->
    <?php
    if ($temagrupper && !is_wp_error($temagrupper) && function_exists('bv_ressurs_rig_render')) :
    ?>
    <div class="container mx-auto px-4 pb-12">
        <div class="max-w-5xl mx-auto">
            <?php bv_ressurs_rig_render($temagrupper, [
                'exclude_ids' => ['artikkel' => [get_the_ID()]],
                'kontekst'    => 'denne artikkelen',
            ]); ?>
        </div>
    </div>
    <?php endif; ?>

</article>

<?php get_footer(); ?>
