<?php
/**
 * Part: Rediger foretak
 *
 * Plain HTML form for editing company (foretak) profile.
 * Replaces Gravity Forms Form #7.
 * Kun tilgjengelig for hovedkontakt eller admin.
 *
 * @package BimVerdi_Theme
 */

defined('ABSPATH') || exit;

$current_user = wp_get_current_user();
$user_id = $current_user->ID;
$company_data = bimverdi_get_user_company($user_id);

// Check if user has a company
if (!$company_data) {
    wp_redirect(bimverdi_minside_url('foretak') . '?ikke_koblet=1');
    exit;
}

$company_id = is_array($company_data) ? $company_data['id'] : $company_data;
$company = get_post($company_id);

if (!$company || $company->post_type !== 'foretak') {
    wp_redirect(bimverdi_minside_url('foretak') . '?ugyldig=1');
    exit;
}

// Check if user is hovedkontakt or admin
$is_hovedkontakt = bimverdi_is_hovedkontakt($user_id, $company_id);
$is_admin = current_user_can('manage_options');

if (!$is_hovedkontakt && !$is_admin) {
    wp_redirect(bimverdi_minside_url('foretak') . '?ikke_hovedkontakt=1');
    exit;
}

// Get current field values
$org_nummer  = get_field('organisasjonsnummer', $company_id) ?: '';
$bedriftsnavn = $company->post_title;
// Kun ACF — post_content er reservert til Gutenberg-redigerbar topp og skal
// ikke lekke inn i beskrivelse-feltet. (Per 11.08: alle foretak med
// post_content har også ACF-beskrivelse, så fallbacken var død kode.)
$beskrivelse_raw = get_field('beskrivelse', $company_id);
$beskrivelse = wp_strip_all_tags($beskrivelse_raw);
$kort_beskrivelse = get_field('kort_beskrivelse', $company_id) ?: '';
$kort_beskrivelse_initial_length = mb_strlen($kort_beskrivelse, 'UTF-8');
$kort_beskrivelse_max = 500;
$telefon     = get_field('telefon', $company_id) ?: '';
// Den offentlige foretakssiden leser kontakt_epost. Skjemaet lagret tidligere bare
// i epost, så vi leser kontakt_epost først og faller tilbake på epost.
$epost       = get_field('kontakt_epost', $company_id) ?: get_field('epost', $company_id) ?: '';
$nettside    = get_field('hjemmeside', $company_id) ?: get_field('nettside', $company_id) ?: '';
// Trello #347 pkt 8: egen lenke til foretakets arrangementsside, som skal mate
// en KI-generert bransjekalender senere.
$arrangement_nettside = get_field('arrangement_nettside', $company_id) ?: '';
$gateadresse = get_field('gateadresse', $company_id) ?: get_field('adresse', $company_id) ?: '';
$postnummer  = get_field('postnummer', $company_id) ?: '';
$poststed    = get_field('poststed', $company_id) ?: '';

// Get current bransje/rolle and kundetyper
$current_bransjer = wp_get_object_terms($company_id, 'bransjekategori', ['fields' => 'slugs']);
if (is_wp_error($current_bransjer)) $current_bransjer = [];
$current_kundetyper = wp_get_object_terms($company_id, 'kundetype', ['fields' => 'slugs']);
if (is_wp_error($current_kundetyper)) $current_kundetyper = [];

// Bransje/rolle options (same as registration)
$bransje_options = [
    'bestiller_byggherre'    => 'Bestiller/byggherre',
    'boligutvikler'          => 'Boligutvikler',
    'arkitekt_radgiver'      => 'Arkitekt/rådgiver',
    'radgivende_ingenior'    => 'Rådgivende ingeniør',
    'entreprenor_byggmester'  => 'Entreprenør/byggmester',
    'byggevareprodusent'     => 'Byggevareprodusent',
    'byggevarehandel'        => 'Byggevarehandel',
    'eiendom_drift'          => 'Eiendom/drift',
    'digital_leverandor'     => 'Leverandør av digitale verktøy, innhold og løsninger',
    'organisasjon'           => 'Organisasjon, nettverk m.m.',
    'tjenesteleverandor'     => 'Tjenesteleverandør',
    'offentlig'              => 'Offentlig instans',
    'utdanning'              => 'Utdanningsinstitusjon',
    'annet'                  => 'Annet',
];

// Kundetype options (same as registration)
$kundetype_options = [
    'bestiller_byggherre'    => 'Bestiller/byggherre',
    'arkitekt_radgiver'      => 'Arkitekt/rådgiver',
    'entreprenor_byggmester'  => 'Entreprenør/byggmester',
    'byggevareprodusent'     => 'Byggevareprodusent',
    'byggevarehandel'        => 'Byggevarehandel',
    'eiendom_drift'          => 'Eiendom/drift',
    'digital_leverandor'     => 'Leverandør av digitale verktøy',
    'organisasjon'           => 'Organisasjon',
    'tjenesteleverandor'     => 'Tjenesteleverandør',
    'offentlig'              => 'Offentlig instans',
    'utdanning'              => 'Utdanningsinstitusjon',
    'annet'                  => 'Annet',
];

// Current logo
$logo = get_field('logo', $company_id);
$logo_url = '';
if ($logo) {
    $logo_url = is_array($logo) ? ($logo['sizes']['medium'] ?? $logo['url'] ?? '') : (wp_get_attachment_image_url($logo, 'medium') ?: '');
}

// Foretakets LinkedIn (krav 32: anbefalt felt, fantes før bare i wp-admin)
$linkedin_url = get_field('linkedin_url', $company_id) ?: '';

// Krav 32: gul markering av tomme anbefalte felt (mu-plugins/bimverdi-profilutfylling.php).
$bv_attr = function ($felt) use ($company_id) {
    return function_exists('bv_profil_felt_attr') ? bv_profil_felt_attr('foretak', $company_id, $felt) : '';
};
$bv_hint = function ($felt) use ($company_id) {
    return function_exists('bv_profil_felt_hint') ? bv_profil_felt_hint('foretak', $company_id, $felt) : '';
};

// Error messages
$error = isset($_GET['bv_error']) ? sanitize_text_field($_GET['bv_error']) : '';
$error_messages = [
    'nonce'            => 'Skjemaet utløp. Vennligst prøv igjen.',
    'missing_company'  => 'Foretak ikke funnet.',
    'invalid_company'  => 'Ugyldig foretak.',
    'not_authorized'   => 'Du har ikke tilgang til å redigere dette foretaket.',
    'rate_limit'       => 'For mange forsøk. Vennligst vent litt før du prøver igjen.',
    'invalid_file_type'=> 'Ugyldig filtype. Tillatte formater: jpg, jpeg, png, gif, svg.',
    'file_too_large'   => 'Filen er for stor. Maks størrelse er 5 MB.',
    'upload_failed'    => 'Kunne ikke laste opp logo. Vennligst prøv igjen.',
    'kort_beskrivelse_too_long' => 'Kort beskrivelse er for lang (maks 500 tegn). Kort den ned før lagring.',
    'system'           => 'En teknisk feil oppstod. Vennligst prøv igjen.',
];
$error_text = isset($error_messages[$error]) ? $error_messages[$error] : '';
?>

<!-- Account Layout with Sidenav -->
<?php get_template_part('parts/components/account-layout', null, [
    'title' => __('Rediger foretak', 'bimverdi'),
    'description' => sprintf(__('Oppdater informasjon om %s', 'bimverdi'), esc_html($bedriftsnavn)),
]); ?>

    <!-- Form Container -->
    <div class="max-w-2xl">

        <?php if ($error_text): ?>
        <div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg flex items-start gap-3">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-0.5">
                <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            <p class="text-red-800 text-sm"><?php echo esc_html($error_text); ?></p>
        </div>
        <?php endif; ?>

        <?php if (function_exists('bv_profil_teller')) { echo bv_profil_teller('foretak', $company_id); } ?>

        <!-- BRreg info notice -->
        <?php if ($org_nummer): ?>
        <div class="mb-6 p-3 bg-[#F5F5F4] border border-[#E7E5E4] rounded-lg flex items-center gap-3 text-sm text-[#57534E]">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#888" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0">
                <rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <p>
                <?php _e('Felt merket med', 'bimverdi'); ?>
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 bg-[#E7E5E4] rounded text-xs font-medium text-[#57534E]">
                    <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                    <?php _e('Brreg', 'bimverdi'); ?>
                </span>
                <?php _e('hentes fra Brønnøysundregistrene og kan ikke redigeres her.', 'bimverdi'); ?>
            </p>
        </div>
        <?php endif; ?>

        <form method="post" action="" enctype="multipart/form-data" class="space-y-6">
            <?php wp_nonce_field('bimverdi_edit_foretak'); ?>
            <input type="hidden" name="bimverdi_edit_foretak" value="1">
            <input type="hidden" name="company_id" value="<?php echo esc_attr($company_id); ?>">

            <!-- Readonly BRreg fields -->
            <?php if ($org_nummer): ?>
            <div>
                <label class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                    <?php _e('Organisasjonsnummer', 'bimverdi'); ?>
                    <span class="inline-flex items-center gap-1 ml-2 px-1.5 py-0.5 bg-[#E7E5E4] rounded text-xs font-medium text-[#57534E]">
                        <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                        Brreg
                    </span>
                </label>
                <input type="text" value="<?php echo esc_attr($org_nummer); ?>" disabled
                       class="w-full px-4 py-3 border border-[#E7E5E4] rounded-lg bg-[#EEECE9] text-[#78716C] cursor-not-allowed opacity-60">
                <p class="mt-1 text-xs text-[#888888]"><?php _e('Hentes fra Brønnøysundregistrene', 'bimverdi'); ?></p>
            </div>
            <?php endif; ?>

            <div>
                <label class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                    <?php _e('Bedriftsnavn', 'bimverdi'); ?>
                    <span class="inline-flex items-center gap-1 ml-2 px-1.5 py-0.5 bg-[#E7E5E4] rounded text-xs font-medium text-[#57534E]">
                        <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                        Brreg
                    </span>
                </label>
                <input type="text" value="<?php echo esc_attr($bedriftsnavn); ?>" disabled
                       class="w-full px-4 py-3 border border-[#E7E5E4] rounded-lg bg-[#EEECE9] text-[#78716C] cursor-not-allowed opacity-60">
                <p class="mt-1 text-xs text-[#888888]"><?php _e('Hentes fra Brønnøysundregistrene', 'bimverdi'); ?></p>
            </div>

            <!-- Editable fields -->
            <?php
            $kort_over = $kort_beskrivelse_initial_length > $kort_beskrivelse_max;
            ?>
            <div<?php echo $bv_attr('kort_beskrivelse'); ?>>
                <div class="flex items-baseline justify-between mb-2">
                    <label for="kort_beskrivelse" class="block text-sm font-semibold text-[#1A1A1A]">
                        <?php _e('Kort beskrivelse', 'bimverdi'); ?>
                    </label>
                    <span id="kort_beskrivelse_counter"
                          class="text-xs tabular-nums text-[#888888]<?php echo $kort_over ? ' is-invalid text-[#772015] font-semibold' : ''; ?>"
                          aria-live="polite">
                        <span class="bv-char-count__current"><?php echo esc_html($kort_beskrivelse_initial_length); ?></span>/<?php echo esc_html($kort_beskrivelse_max); ?>
                    </span>
                </div>
                <textarea id="kort_beskrivelse" name="kort_beskrivelse" rows="3"
                          data-char-count
                          data-char-count-max="<?php echo esc_attr($kort_beskrivelse_max); ?>"
                          data-char-count-initial="<?php echo esc_attr($kort_beskrivelse_initial_length); ?>"
                          data-char-count-counter="kort_beskrivelse_counter"
                          autocapitalize="sentences"
                          aria-describedby="kort_beskrivelse_hint kort_beskrivelse_counter"
                          aria-invalid="<?php echo $kort_over ? 'true' : 'false'; ?>"
                          placeholder="<?php esc_attr_e('Kort beskrivelse av foretaket — vises på kort/lister.', 'bimverdi'); ?>"
                          class="bv-char-input w-full px-4 py-3 border border-[#E5E0D5] rounded-lg text-[#1A1A1A] placeholder:text-[#A8A29E] focus:outline-none focus:ring-2 focus:ring-[#FF8B5E] focus:border-transparent resize-y<?php echo $kort_over ? ' is-invalid' : ''; ?>"
                ><?php echo esc_textarea($kort_beskrivelse); ?></textarea>
                <p id="kort_beskrivelse_hint" class="mt-1 text-xs text-[#888888]">
                    <?php _e('Maks 500 tegn. Vises i kort- og liste-visninger av foretaket.', 'bimverdi'); ?>
                </p>
                <?php echo $bv_hint('kort_beskrivelse'); ?>
            </div>

            <div<?php echo $bv_attr('beskrivelse'); ?>>
                <label for="beskrivelse" class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                    <?php _e('Beskrivelse', 'bimverdi'); ?>
                </label>
                <textarea id="beskrivelse" name="beskrivelse" rows="6"
                          autocapitalize="sentences"
                          placeholder="<?php esc_attr_e('Utdypende beskrivelse av foretaket...', 'bimverdi'); ?>"
                          class="w-full px-4 py-3 border border-[#E5E0D5] rounded-lg text-[#1A1A1A] placeholder:text-[#A8A29E] focus:outline-none focus:ring-2 focus:ring-[#FF8B5E] focus:border-transparent resize-y"
                ><?php echo esc_textarea($beskrivelse); ?></textarea>
                <p class="mt-1 text-xs text-[#888888]">
                    <?php _e('Maks 800 tegn. Vises på offentlig foretaksside.', 'bimverdi'); ?>
                </p>
                <?php echo $bv_hint('beskrivelse'); ?>
            </div>

            <!-- Logo -->
            <div<?php echo $bv_attr('logo'); ?>>
                <label class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                    <?php _e('Logo', 'bimverdi'); ?>
                </label>
                <?php if ($logo_url): ?>
                <div class="mb-3 flex items-center gap-4">
                    <img src="<?php echo esc_url($logo_url); ?>" alt="" class="w-16 h-16 rounded-lg object-cover border border-[#E7E5E4]">
                    <span class="text-xs text-[#57534E]"><?php _e('Nåværende logo', 'bimverdi'); ?></span>
                </div>
                <?php endif; ?>
                <input type="file" id="logo" name="logo" accept="image/jpeg,image/png,image/gif,image/webp,image/svg+xml"
                       class="w-full text-sm text-[#5A5A5A] file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border file:border-[#E5E0D5] file:text-sm file:font-medium file:bg-gray-100 file:text-[#1A1A1A] hover:file:bg-gray-200 file:cursor-pointer file:transition-colors">
                <p class="mt-1 text-xs text-[#888888]"><?php _e('Last opp ny logo (valgfritt). Tillatte formater: jpg, jpeg, png, gif, svg. Maks 5 MB.', 'bimverdi'); ?></p>
                <?php echo $bv_hint('logo'); ?>
            </div>

            <!-- Divider -->
            <hr class="border-[#E5E0D5]">

            <!-- Contact Info Section -->
            <div>
                <h3 class="text-base font-semibold text-[#1A1A1A] mb-4"><?php _e('Kontaktinformasjon', 'bimverdi'); ?></h3>
                <div class="space-y-4">
                    <!-- Telefon -->
                    <div<?php echo $bv_attr('telefon'); ?>>
                        <label for="telefon" class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                            <?php _e('Telefon', 'bimverdi'); ?>
                        </label>
                        <input type="tel" id="telefon" name="telefon" value="<?php echo esc_attr($telefon); ?>"
                               placeholder="<?php esc_attr_e('F.eks. +47 123 45 678', 'bimverdi'); ?>"
                               class="w-full px-4 py-3 border border-[#E5E0D5] rounded-lg text-[#1A1A1A] placeholder:text-[#A8A29E] focus:outline-none focus:ring-2 focus:ring-[#FF8B5E] focus:border-transparent">
                        <?php echo $bv_hint('telefon'); ?>
                    </div>

                    <!-- E-post -->
                    <div<?php echo $bv_attr('kontakt_epost'); ?>>
                        <label for="epost" class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                            <?php _e('E-post', 'bimverdi'); ?>
                        </label>
                        <input type="email" id="epost" name="epost" value="<?php echo esc_attr($epost); ?>"
                               placeholder="<?php esc_attr_e('kontakt@bedrift.no', 'bimverdi'); ?>"
                               class="w-full px-4 py-3 border border-[#E5E0D5] rounded-lg text-[#1A1A1A] placeholder:text-[#A8A29E] focus:outline-none focus:ring-2 focus:ring-[#FF8B5E] focus:border-transparent">
                        <?php echo $bv_hint('kontakt_epost'); ?>
                    </div>

                    <!-- Nettside -->
                    <div<?php echo $bv_attr('hjemmeside'); ?>>
                        <label for="nettside" class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                            <?php _e('Nettside', 'bimverdi'); ?>
                        </label>
                        <input type="url" id="nettside" name="nettside" value="<?php echo esc_attr($nettside); ?>"
                               placeholder="https://"
                               autocomplete="url"
                               class="w-full px-4 py-3 border border-[#E5E0D5] rounded-lg text-[#1A1A1A] placeholder:text-[#A8A29E] focus:outline-none focus:ring-2 focus:ring-[#FF8B5E] focus:border-transparent">
                        <?php echo $bv_hint('hjemmeside'); ?>
                    </div>

                    <!-- LinkedIn (krav 32) -->
                    <div<?php echo $bv_attr('linkedin_url'); ?>>
                        <label for="linkedin_url" class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                            <?php _e('LinkedIn', 'bimverdi'); ?>
                        </label>
                        <input type="url" id="linkedin_url" name="linkedin_url" value="<?php echo esc_attr($linkedin_url); ?>"
                               placeholder="https://www.linkedin.com/company/..."
                               autocomplete="url"
                               class="w-full px-4 py-3 border border-[#E5E0D5] rounded-lg text-[#1A1A1A] placeholder:text-[#A8A29E] focus:outline-none focus:ring-2 focus:ring-[#FF8B5E] focus:border-transparent">
                        <?php echo $bv_hint('linkedin_url'); ?>
                    </div>

                    <!-- Nettside for egne arrangement (Trello #347 pkt 8) -->
                    <div>
                        <label for="arrangement_nettside" class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                            <?php _e('Nettside for egne arrangement', 'bimverdi'); ?>
                        </label>
                        <input type="url" id="arrangement_nettside" name="arrangement_nettside" value="<?php echo esc_attr($arrangement_nettside); ?>"
                               placeholder="https://"
                               autocomplete="url"
                               aria-describedby="arrangement_nettside_hjelp"
                               class="w-full px-4 py-3 border border-[#E5E0D5] rounded-lg text-[#1A1A1A] placeholder:text-[#A8A29E] focus:outline-none focus:ring-2 focus:ring-[#FF8B5E] focus:border-transparent">
                        <p id="arrangement_nettside_hjelp" class="mt-2 text-sm text-[#5A5A5A]">
                            <?php _e('Har dere en egen side for kurs, webinarer eller arrangementer? Lenken brukes til BIM Verdis bransjekalender.', 'bimverdi'); ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Divider -->
            <hr class="border-[#E5E0D5]">

            <?php
            // Krav 32: temagrupper meldes inn fra temagruppesidene, så her vises bare status og lenke.
            $bv_temagruppe_rad = function_exists('bv_profil_temagruppe_rad') ? bv_profil_temagruppe_rad($company_id) : '';
            if ($bv_temagruppe_rad !== ''): ?>
            <?php echo $bv_temagruppe_rad; ?>
            <hr class="border-[#E5E0D5]">
            <?php endif; ?>

            <!-- Readonly address section -->
            <?php if ($gateadresse || $postnummer || $poststed): ?>
            <div>
                <h3 class="text-base font-semibold text-[#1A1A1A] mb-4"><?php _e('Adresse', 'bimverdi'); ?>
                    <span class="inline-flex items-center gap-1 ml-2 px-1.5 py-0.5 bg-[#E7E5E4] rounded text-xs font-medium text-[#57534E]">
                        <svg xmlns="http://www.w3.org/2000/svg" width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                        Brreg
                    </span>
                </h3>

                <div class="space-y-4">
                    <?php if ($gateadresse): ?>
                    <div>
                        <label class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                            <?php _e('Gateadresse', 'bimverdi'); ?>
                        </label>
                        <input type="text" value="<?php echo esc_attr($gateadresse); ?>" disabled
                               class="w-full px-4 py-3 border border-[#E7E5E4] rounded-lg bg-[#EEECE9] text-[#78716C] cursor-not-allowed opacity-60">
                    </div>
                    <?php endif; ?>

                    <div class="grid grid-cols-2 gap-4">
                        <?php if ($postnummer): ?>
                        <div>
                            <label class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                                <?php _e('Postnummer', 'bimverdi'); ?>
                            </label>
                            <input type="text" value="<?php echo esc_attr($postnummer); ?>" disabled
                                   class="w-full px-4 py-3 border border-[#E7E5E4] rounded-lg bg-[#EEECE9] text-[#78716C] cursor-not-allowed opacity-60">
                        </div>
                        <?php endif; ?>

                        <?php if ($poststed): ?>
                        <div>
                            <label class="block text-sm font-semibold text-[#1A1A1A] mb-2">
                                <?php _e('Poststed', 'bimverdi'); ?>
                            </label>
                            <input type="text" value="<?php echo esc_attr($poststed); ?>" disabled
                                   class="w-full px-4 py-3 border border-[#E7E5E4] rounded-lg bg-[#EEECE9] text-[#78716C] cursor-not-allowed opacity-60">
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <p class="mt-2 text-xs text-[#888888]"><?php _e('Adresseinformasjon hentes fra Brønnøysundregistrene', 'bimverdi'); ?></p>
            </div>
            <?php endif; ?>

            <!-- Divider -->
            <hr class="border-[#E5E0D5]">

            <!-- Bransje / Rolle -->
            <fieldset<?php echo $bv_attr('bransjekategori'); ?>>
                <legend class="text-sm font-semibold text-[#1A1A1A] mb-1">
                    <?php _e('Vår rolle/fag/bransje', 'bimverdi'); ?>
                </legend>
                <p class="text-xs text-[#888888] mb-3"><?php _e('Du kan velge flere', 'bimverdi'); ?></p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <?php foreach ($bransje_options as $value => $label): ?>
                    <label class="flex items-start gap-3 p-3 rounded-lg border border-[#E5E0D5] hover:border-[#FF8B5E] hover:bg-[#FFF8F5] transition-colors cursor-pointer has-[:checked]:border-[#FF8B5E] has-[:checked]:bg-[#FFF8F5]">
                        <input type="checkbox"
                               name="bransje_rolle[]"
                               value="<?php echo esc_attr($value); ?>"
                               <?php checked(in_array($value, $current_bransjer)); ?>
                               class="mt-0.5 w-4 h-4 rounded border-[#D6D1C6] text-[#FF8B5E] focus:ring-[#FF8B5E]">
                        <span class="text-sm text-[#1A1A1A]"><?php echo esc_html($label); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php echo $bv_hint('bransjekategori'); ?>
            </fieldset>

            <!-- Kundetype -->
            <fieldset<?php echo $bv_attr('kundetype'); ?>>
                <legend class="text-sm font-semibold text-[#1A1A1A] mb-1">
                    <?php _e('Kundetyper', 'bimverdi'); ?>
                </legend>
                <p class="text-xs text-[#888888] mb-3"><?php _e('Hvem er dine kunder? Du kan velge flere', 'bimverdi'); ?></p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <?php foreach ($kundetype_options as $value => $label): ?>
                    <label class="flex items-start gap-3 p-3 rounded-lg border border-[#E5E0D5] hover:border-[#FF8B5E] hover:bg-[#FFF8F5] transition-colors cursor-pointer has-[:checked]:border-[#FF8B5E] has-[:checked]:bg-[#FFF8F5]">
                        <input type="checkbox"
                               name="kundetyper[]"
                               value="<?php echo esc_attr($value); ?>"
                               <?php checked(in_array($value, $current_kundetyper)); ?>
                               class="mt-0.5 w-4 h-4 rounded border-[#D6D1C6] text-[#FF8B5E] focus:ring-[#FF8B5E]">
                        <span class="text-sm text-[#1A1A1A]"><?php echo esc_html($label); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <?php echo $bv_hint('kundetype'); ?>
            </fieldset>

            <!-- Submit -->
            <div class="pt-4">
                <button type="submit"
                        class="bv-btn bv-btn--primary px-6 py-2.5 text-sm font-semibold rounded-lg inline-flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                    <?php _e('Lagre endringer', 'bimverdi'); ?>
                </button>
            </div>
        </form>

        <!-- Help Section -->
        <div class="mt-12 pt-8 border-t border-[#E7E5E4]">
            <h3 class="text-sm font-bold text-[#111827] uppercase tracking-wider mb-4 flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/>
                    <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/>
                    <path d="M12 17h.01"/>
                </svg>
                <?php _e('Hjelp', 'bimverdi'); ?>
            </h3>

            <div class="space-y-4 text-sm text-[#57534E]">
                <div class="flex gap-3 items-start">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mt-0.5 flex-shrink-0">
                        <circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>
                    </svg>
                    <p><?php _e('Kun hovedkontakt kan redigere foretaksinformasjon.', 'bimverdi'); ?></p>
                </div>
                <div class="flex gap-3 items-start">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mt-0.5 flex-shrink-0">
                        <rect width="18" height="11" x="3" y="11" rx="2" ry="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    <p><strong><?php _e('Låste felt:', 'bimverdi'); ?></strong> <?php _e('Bedriftsnavn, org.nr, adresse og poststed hentes fra Brønnøysundregistrene og kan ikke redigeres her.', 'bimverdi'); ?></p>
                </div>
                <div class="flex gap-3 items-start">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="mt-0.5 flex-shrink-0">
                        <circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>
                    </svg>
                    <p><?php _e('Trenger du å endre hovedkontakt?', 'bimverdi'); ?> <a href="mailto:post@bimverdi.no" class="text-[#111827] underline"><?php _e('Kontakt oss', 'bimverdi'); ?></a>.</p>
                </div>
            </div>
        </div>

    </div>

<script>
(function () {
    'use strict';

    var textareas = document.querySelectorAll('[data-char-count]');
    if (!textareas.length) return;

    textareas.forEach(function (el) {
        var max = parseInt(el.dataset.charCountMax, 10);
        var initial = parseInt(el.dataset.charCountInitial, 10) || 0;
        var counter = document.getElementById(el.dataset.charCountCounter);
        if (!counter) return;
        var currentSpan = counter.querySelector('.bv-char-count__current');
        var composing = false;
        var debounceTimer = null;
        var lastAnnouncedState = null;

        function measure() {
            return Array.from(el.value).length;
        }

        function render(len, announce) {
            if (currentSpan) currentSpan.textContent = len;
            var over = len > max;
            counter.classList.toggle('is-invalid', over);
            counter.classList.toggle('text-[#772015]', over);
            counter.classList.toggle('font-semibold', over);
            counter.classList.toggle('text-[#888888]', !over);
            el.classList.toggle('is-invalid', over);
            el.setAttribute('aria-invalid', over ? 'true' : 'false');

            // Only announce state flip (crossed max boundary) to avoid aria-live spam
            if (announce) {
                var state = over ? 'over' : 'under';
                if (state !== lastAnnouncedState) {
                    lastAnnouncedState = state;
                }
            }
        }

        function update() {
            if (composing) return;
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(function () {
                render(measure(), true);
            }, 150);
        }

        el.addEventListener('compositionstart', function () { composing = true; });
        el.addEventListener('compositionend', function () {
            composing = false;
            render(measure(), true);
        });
        el.addEventListener('input', update);

        // Initial render (respects server-rendered state, but ensures consistency)
        render(measure(), false);

        // Submit guard: block if over max, UNLESS grandfather allows (never increased)
        var form = el.closest('form');
        if (form) {
            form.addEventListener('submit', function (e) {
                var len = measure();
                if (len > max && len > initial) {
                    e.preventDefault();
                    el.focus();
                    render(len, true);
                    // Inline alert via the hint element — no blocking alert()
                    var hint = document.getElementById('kort_beskrivelse_hint');
                    if (hint) {
                        hint.setAttribute('role', 'alert');
                        hint.textContent = 'Kort beskrivelse har ' + len + ' tegn, maks er ' + max + '. Kort den ned før lagring.';
                        hint.classList.add('text-[#772015]', 'font-semibold');
                    }
                }
            });
        }
    });
})();
</script>

<?php get_template_part('parts/components/account-layout-end'); ?>
