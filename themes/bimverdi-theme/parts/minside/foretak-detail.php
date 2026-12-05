<?php
/**
 * Min Side - Foretak Detail Part
 *
 * Shows company information with account sidenav.
 * Follows Variant B design system (dividers, not boxes).
 *
 * @package BimVerdi_Theme
 */

if (!defined('ABSPATH')) exit;

$current_user = wp_get_current_user();
$user_id = $current_user->ID;

// Get company data
// bimverdi_get_user_company() returns array with 'id' key, or false
$company_data = bimverdi_get_user_company($user_id);
$company_id = $company_data ? (is_array($company_data) ? $company_data['id'] : $company_data) : false;
$company = $company_id ? get_post($company_id) : null;

// Check if user is hovedkontakt
$is_hovedkontakt = bimverdi_is_hovedkontakt($user_id, $company_id);

// Check if company is active
$is_active = $company_id ? bimverdi_is_company_active($company_id) : false;
?>

<!-- Success message after registration -->
<?php if (isset($_GET['registered']) && $_GET['registered'] === '1'): ?>
<div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg flex items-start gap-3">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-0.5">
        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
        <polyline points="22 4 12 14.01 9 11.01"/>
    </svg>
    <p class="text-green-800 text-sm">Foretaket ditt er nå registrert i BIM Verdi!</p>
</div>
<?php endif; ?>

<!-- Success message after editing -->
<?php if (isset($_GET['updated']) && $_GET['updated'] === '1'): ?>
<div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg flex items-start gap-3">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-0.5">
        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
        <polyline points="22 4 12 14.01 9 11.01"/>
    </svg>
    <p class="text-green-800 text-sm"><?php _e('Foretaksinformasjonen er oppdatert!', 'bimverdi'); ?></p>
</div>
<?php endif; ?>

<!-- Success message after sending oppgraderings-forespørsel -->
<?php if (isset($_GET['oppgradering_sendt']) && $_GET['oppgradering_sendt'] === '1'): ?>
<div class="mb-6 p-4 bg-green-50 border border-green-200 rounded-lg flex items-start gap-3">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-0.5">
        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
        <polyline points="22 4 12 14.01 9 11.01"/>
    </svg>
    <div>
        <p class="text-green-800 text-sm font-medium">Oppgraderingsforespørsel sendt!</p>
        <p class="text-green-800 text-sm mt-1">Du får e-post når vi har behandlet forespørselen.</p>
    </div>
</div>
<?php endif; ?>

<!-- Error messages from oppgradering-redirect -->
<?php
$oppgradering_errors = [
    'no_company'      => 'Du må være tilknyttet et foretak for å oppgradere.',
    'not_hovedkontakt' => 'Kun hovedkontaktpersonen kan sende oppgraderingsforespørsel for foretaket.',
    'already_paying'  => 'Foretaket er allerede betalende deltaker.',
];
$bv_error = isset($_GET['bv_error']) ? sanitize_key($_GET['bv_error']) : '';
if ($bv_error && isset($oppgradering_errors[$bv_error])):
?>
<div class="mb-6 p-4 bg-red-50 border border-red-200 rounded-lg flex items-start gap-3">
    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#dc2626" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-0.5"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
    <p class="text-red-800 text-sm"><?php echo esc_html($oppgradering_errors[$bv_error]); ?></p>
</div>
<?php endif; ?>

<!-- Account Layout with Sidenav -->
<?php get_template_part('parts/components/account-layout', null, [
    'title' => __('Mitt foretak', 'bimverdi'),
    'description' => $company ? get_the_title($company_id) : __('Administrer foretaksinformasjon', 'bimverdi'),
    'actions' => $company && $is_hovedkontakt ? [
        ['text' => __('Rediger foretak', 'bimverdi'), 'url' => bimverdi_minside_url('foretak/rediger'), 'variant' => 'primary'],
    ] : [],
]); ?>

<?php if (!$company): ?>
    <?php
    // BV20: Check for BRUKER-FORETAK
    $bruker_foretak = function_exists('bimverdi_get_bruker_foretak') ? bimverdi_get_bruker_foretak($user_id) : false;

    if ($bruker_foretak) : ?>
    <!-- BRUKER-FORETAK info -->
    <div class="space-y-6">
        <div class="py-6 border-b border-[#E7E5E4]">
            <p class="text-sm text-[#5A5A5A]"><?php _e('Din arbeidsgiver (ikke deltaker)', 'bimverdi'); ?></p>
            <p class="text-lg font-medium text-[#1A1A1A]"><?php echo esc_html($bruker_foretak['navn']); ?></p>
            <p class="text-sm text-[#888888]"><?php printf(__('Org.nr: %s', 'bimverdi'), esc_html($bruker_foretak['orgnr'])); ?></p>
        </div>
        <p class="text-sm text-[#5A5A5A]">
            <?php _e('Foretaket ditt er ikke deltaker i BIM Verdi.', 'bimverdi'); ?>
            <a href="<?php echo esc_url(home_url('/delta/')); ?>" class="text-[#FF8B5E] hover:underline"><?php _e('Les mer om deltakelse', 'bimverdi'); ?></a>
        </p>
    </div>
    <?php else : ?>
    <!-- BV20: Foretak-kobling widget (krav 32-v2: markeringen ligger i widgeten) -->
    <?php get_template_part('parts/minside/welcome-foretak-kobling', null, ['context' => 'foretak']); ?>

    <div class="mt-6 pt-6 border-t border-[#E7E5E4] text-center">
        <p class="text-sm text-[#5A5A5A] mb-2"><?php _e('Vil du registrere et nytt foretak i stedet?', 'bimverdi'); ?></p>
        <?php bimverdi_button([
            'text'    => __('Registrer foretak', 'bimverdi'),
            'href'    => bimverdi_minside_url('foretak/registrer'),
            'variant' => 'tertiary',
            'icon'    => 'plus',
        ]); ?>
    </div>
    <?php endif; ?>

<?php else: ?>

    <div class="space-y-8">

        <?php // Krav 32: teller vises bare for den som kan redigere foretaket (og admin).
        if (function_exists('bv_profil_teller')) { echo bv_profil_teller('foretak', $company_id, bimverdi_minside_url('foretak/rediger')); } ?>

        <!-- Company Header (Variant B: no box, divider below) -->
        <div class="pb-8 border-b border-[#E7E5E4]">
            <div class="flex items-start gap-4">
                <?php
                $logo = get_field('logo', $company_id);
                $logo_url = '';
                if ($logo) {
                    $logo_url = is_array($logo) ? ($logo['sizes']['medium'] ?? $logo['url'] ?? '') : (wp_get_attachment_image_url($logo, 'medium') ?: '');
                }
                ?>
                <?php if ($logo_url): ?>
                    <img src="<?php echo esc_url($logo_url); ?>" alt="" class="w-20 h-20 rounded-lg object-cover flex-shrink-0">
                <?php else: ?>
                    <div class="w-20 h-20 rounded-lg bg-[#F5F5F4] flex items-center justify-center flex-shrink-0">
                        <svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-[#888888]"><path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"></path><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"></path><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"></path></svg>
                    </div>
                <?php endif; ?>

                <div class="flex-1 min-w-0">
                    <h2 class="text-xl font-bold text-[#111827] mb-1"><?php echo esc_html(get_the_title($company_id)); ?></h2>

                    <?php $org_nr = get_field('organisasjonsnummer', $company_id); ?>
                    <?php if ($org_nr): ?>
                        <p class="text-sm text-[#57534E] mb-2"><?php _e('Org.nr:', 'bimverdi'); ?> <?php echo esc_html($org_nr); ?></p>
                    <?php endif; ?>

                    <?php
                    $bransjer = get_the_terms($company_id, 'bransjekategori');
                    if ($bransjer && !is_wp_error($bransjer)):
                    ?>
                        <p class="text-xs font-medium text-[#57534E] uppercase tracking-wide mb-1"><?php _e('Rolle/bransje', 'bimverdi'); ?></p>
                        <div class="flex flex-wrap gap-2 mb-3">
                            <?php foreach ($bransjer as $bransje): ?>
                                <span class="inline-block text-xs font-medium bg-[#F5F5F4] text-[#57534E] px-2 py-1 rounded">
                                    <?php echo esc_html($bransje->name); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php
                    $kundetyper = get_the_terms($company_id, 'kundetype');
                    if ($kundetyper && !is_wp_error($kundetyper)):
                    ?>
                        <p class="text-xs font-medium text-[#57534E] uppercase tracking-wide mb-1"><?php _e('Kundetyper', 'bimverdi'); ?></p>
                        <div class="flex flex-wrap gap-2 mb-3">
                            <?php foreach ($kundetyper as $kundetype): ?>
                                <span class="inline-block text-xs font-medium bg-[#FFF8F5] text-[#C2613A] px-2 py-1 rounded">
                                    <?php echo esc_html($kundetype->name); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Membership Status inline -->
                    <?php $bv_rolle_label = function_exists('get_field') ? get_field('bv_rolle', $company_id) : ''; ?>
                    <div class="flex items-center gap-2 mt-3">
                        <?php if ($is_active): ?>
                            <span class="w-2 h-2 rounded-full bg-green-500 flex-shrink-0"></span>
                            <span class="text-xs text-[#57534E]">
                                <?php echo esc_html(bimverdi_foretak_rolle_label($bv_rolle_label)); ?>
                            </span>
                        <?php else: ?>
                            <span class="w-2 h-2 rounded-full bg-<?php echo ($bv_rolle_label === 'Ikke deltaker') ? 'gray' : 'amber'; ?>-400 flex-shrink-0"></span>
                            <span class="text-xs text-[#57534E]"><?php echo esc_html(bimverdi_foretak_rolle_label($bv_rolle_label)); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Oppgraderings-CTA / pending-status (kun for hovedkontakt for gratisforetak) -->
        <?php
        $bv_rolle_for_cta = function_exists('get_field') ? get_field('bv_rolle', $company_id) : '';
        $can_upgrade = $is_hovedkontakt && $bv_rolle_for_cta === 'Ikke deltaker';
        $pending_oppgr = $can_upgrade && function_exists('bimverdi_get_pending_oppgradering')
            ? bimverdi_get_pending_oppgradering($company_id)
            : null;
        ?>
        <?php if ($can_upgrade): ?>
            <?php if ($pending_oppgr): ?>
                <div class="pb-8 border-b border-[#E7E5E4]">
                    <div class="border border-[#FF8B5E]/40 rounded-lg p-5 bg-[#FFF8F5]">
                        <div class="flex items-start gap-3">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#FF8B5E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-0.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                            <div class="flex-1">
                                <p class="text-sm font-semibold text-[#1A1A1A]">Oppgraderingsforespørsel sendt</p>
                                <p class="text-sm text-[#5A5A5A] mt-1">
                                    Forespørsel for <strong><?php echo esc_html($pending_oppgr['level']); ?></strong> ble sendt
                                    <?php echo esc_html(date_i18n('j. F Y', strtotime($pending_oppgr['requested_at']))); ?>.
                                    Du får e-post når vi har behandlet forespørselen.
                                </p>
                                <a href="<?php echo esc_url(bimverdi_minside_url('foretak/oppgrader')); ?>" class="inline-block text-sm text-[#FF8B5E] hover:underline mt-3">
                                    Endre forespørselen
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="pb-8 border-b border-[#E7E5E4]">
                    <div class="border border-[#E7E5E4] rounded-lg p-5 bg-[#FAFAF8]">
                        <div class="flex items-start gap-3">
                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#FF8B5E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="flex-shrink-0 mt-0.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                            <div class="flex-1">
                                <p class="text-sm font-semibold text-[#1A1A1A]">Bli betalende deltaker</p>
                                <p class="text-sm text-[#5A5A5A] mt-1">
                                    Få tilgang til temagrupper, lukkede arrangementer, verktøyregistrering og rådgivning.
                                </p>
                                <div class="mt-4">
                                    <?php bimverdi_button([
                                        'text' => 'Oppgrader til betalende deltaker',
                                        'href' => bimverdi_minside_url('foretak/oppgrader'),
                                        'variant' => 'primary',
                                        'size' => 'small',
                                    ]); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Description Section (if exists) -->
        <?php $beskrivelse = get_field('beskrivelse', $company_id); ?>
        <?php if ($beskrivelse): ?>
        <div class="pb-8 border-b border-[#E7E5E4]">
            <h3 class="text-lg font-semibold text-[#111827] mb-3"><?php _e('Om foretaket', 'bimverdi'); ?></h3>
            <div class="text-sm text-[#57534E] leading-relaxed prose prose-sm max-w-none">
                <?php echo wp_kses_post($beskrivelse); ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Contact Info Section (Variant B: stacked items with dividers, no box) -->
        <div>
            <h3 class="text-lg font-semibold text-[#111827] mb-4"><?php _e('Kontaktinformasjon', 'bimverdi'); ?></h3>
            <div class="divide-y divide-[#E7E5E4]">

                <?php
                $adresse = get_field('adresse', $company_id);
                $postnummer = get_field('postnummer', $company_id);
                $poststed = get_field('poststed', $company_id);
                $land = get_field('land', $company_id);
                ?>
                <?php if ($adresse || $postnummer || $poststed): ?>
                <div class="flex items-start gap-3 py-4 first:pt-0">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-[#888888] flex-shrink-0 mt-0.5"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                    <div>
                        <p class="text-xs font-medium text-[#57534E] uppercase tracking-wide mb-1"><?php _e('Adresse', 'bimverdi'); ?></p>
                        <?php if ($adresse): ?>
                            <p class="text-sm text-[#111827]"><?php echo esc_html($adresse); ?></p>
                        <?php endif; ?>
                        <?php if ($postnummer || $poststed): ?>
                            <p class="text-sm text-[#111827]"><?php echo esc_html(trim($postnummer . ' ' . $poststed)); ?></p>
                        <?php endif; ?>
                        <?php if ($land && $land !== 'Norge'): ?>
                            <p class="text-sm text-[#111827]"><?php echo esc_html($land); ?></p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <?php $telefon = get_field('telefon', $company_id); ?>
                <?php if ($telefon): ?>
                <div class="flex items-start gap-3 py-4">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-[#888888] flex-shrink-0 mt-0.5"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                    <div>
                        <p class="text-xs font-medium text-[#57534E] uppercase tracking-wide mb-1"><?php _e('Telefon', 'bimverdi'); ?></p>
                        <p class="text-sm text-[#111827]"><?php echo esc_html($telefon); ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <?php $epost = get_field('kontakt_epost', $company_id) ?: get_field('epost', $company_id); ?>
                <?php if ($epost): ?>
                <div class="flex items-start gap-3 py-4">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-[#888888] flex-shrink-0 mt-0.5"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
                    <div>
                        <p class="text-xs font-medium text-[#57534E] uppercase tracking-wide mb-1"><?php _e('E-post', 'bimverdi'); ?></p>
                        <p class="text-sm text-[#111827]"><?php echo esc_html($epost); ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <?php $nettside = get_field('hjemmeside', $company_id); ?>
                <?php if ($nettside): ?>
                <div class="flex items-start gap-3 py-4">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="text-[#888888] flex-shrink-0 mt-0.5"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
                    <div>
                        <p class="text-xs font-medium text-[#57534E] uppercase tracking-wide mb-1"><?php _e('Nettside', 'bimverdi'); ?></p>
                        <a href="<?php echo esc_url($nettside); ?>" target="_blank" rel="noopener" class="text-sm text-[#111827] hover:text-[#FF8B5E] transition-colors">
                            <?php echo esc_html($nettside); ?>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

                <?php /* Trello #347 pkt 8: foretakets egen arrangementsside */ ?>
                <?php $arrangement_nettside = get_field('arrangement_nettside', $company_id); ?>
                <?php if ($arrangement_nettside): ?>
                <div class="flex items-start gap-3 py-4">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-[#888888] flex-shrink-0 mt-0.5"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"></rect><line x1="16" x2="16" y1="2" y2="6"></line><line x1="8" x2="8" y1="2" y2="6"></line><line x1="3" x2="21" y1="10" y2="10"></line></svg>
                    <div>
                        <p class="text-xs font-medium text-[#57534E] uppercase tracking-wide mb-1"><?php _e('Nettside for egne arrangement', 'bimverdi'); ?></p>
                        <a href="<?php echo esc_url($arrangement_nettside); ?>" target="_blank" rel="noopener" class="text-sm text-[#111827] hover:text-[#FF8B5E] transition-colors">
                            <?php echo esc_html($arrangement_nettside); ?>
                        </a>
                    </div>
                </div>
                <?php endif; ?>

            </div>
        </div>

    </div>

<?php endif; ?>

<?php get_template_part('parts/components/account-layout-end'); ?>
