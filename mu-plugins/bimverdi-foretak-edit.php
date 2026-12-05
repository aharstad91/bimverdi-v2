<?php
/**
 * BIM Verdi - Foretak Edit Handler
 *
 * Handles plain HTML form submission for editing company (foretak) profile.
 * Replaces Gravity Forms Form #7 with a direct POST handler.
 *
 * Pattern: POST-Redirect-GET (PRG)
 * Hook: template_redirect (runs after CPTs/taxonomies are registered on init)
 * - Success: /min-side/foretak/?updated=1
 * - Error:   /min-side/foretak/rediger/?bv_error=<code>
 *
 * @package BIMVerdi
 * @version 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Handle foretak edit form submission
 */
add_action('template_redirect', function () {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['bimverdi_edit_foretak'])) {
        return;
    }

    // Must be logged in
    if (!is_user_logged_in()) {
        wp_redirect(home_url('/logg-inn/'));
        exit;
    }

    $user_id = get_current_user_id();
    $redirect_error = home_url('/min-side/foretak/rediger/');

    // Verify nonce
    if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', 'bimverdi_edit_foretak')) {
        wp_redirect(add_query_arg('bv_error', 'nonce', $redirect_error));
        exit;
    }

    // Get company ID from hidden field
    $company_id = absint($_POST['company_id'] ?? 0);
    if (!$company_id) {
        wp_redirect(add_query_arg('bv_error', 'missing_company', $redirect_error));
        exit;
    }

    // Verify the company exists and is a foretak
    $company = get_post($company_id);
    $cpt = defined('BV_CPT_COMPANY') ? BV_CPT_COMPANY : 'foretak';
    if (!$company || $company->post_type !== $cpt) {
        wp_redirect(add_query_arg('bv_error', 'invalid_company', $redirect_error));
        exit;
    }

    // Verify user is hovedkontakt or admin
    $is_hovedkontakt = function_exists('bimverdi_is_hovedkontakt') && bimverdi_is_hovedkontakt($user_id, $company_id);
    $is_admin = current_user_can('manage_options');
    if (!$is_hovedkontakt && !$is_admin) {
        wp_redirect(add_query_arg('bv_error', 'not_authorized', $redirect_error));
        exit;
    }

    // Rate limiting: max 10 edits per hour per user
    $rate_key = 'bv_foretak_edit_' . $user_id;
    $attempts = (int) get_transient($rate_key);
    if ($attempts >= 10) {
        wp_redirect(add_query_arg('bv_error', 'rate_limit', $redirect_error));
        exit;
    }
    set_transient($rate_key, $attempts + 1, HOUR_IN_SECONDS);

    // --- Sanitize editable inputs ---
    $kort_beskrivelse = sanitize_textarea_field($_POST['kort_beskrivelse'] ?? '');
    $beskrivelse = sanitize_textarea_field($_POST['beskrivelse'] ?? '');
    $telefon     = sanitize_text_field($_POST['telefon'] ?? '');
    $epost       = sanitize_email($_POST['epost'] ?? '');
    // trim() før esc_url_raw: en URL limt inn med mellomrom rundt ville ellers
    // blitt lagret med %20 i enden og gitt en død lenke.
    $nettside    = esc_url_raw(trim((string) ($_POST['nettside'] ?? '')));
    // Trello #347 pkt 8 — lenke til foretakets egen arrangementsside.
    $arrangement_nettside = esc_url_raw(trim((string) ($_POST['arrangement_nettside'] ?? '')));
    // Krav 32: foretakets LinkedIn kan nå redigeres på Min side. Feltet røres
    // bare når det faktisk er sendt med, så eldre skjema ikke tømmer det.
    $linkedin_sendt = array_key_exists('linkedin_url', $_POST);
    $linkedin_url   = esc_url_raw(trim((string) wp_unslash($_POST['linkedin_url'] ?? '')));

    // --- Validate kort_beskrivelse length (grandfather: allow existing long values, block growth) ---
    $kort_len = mb_strlen($kort_beskrivelse, 'UTF-8');
    if ($kort_len > 500) {
        $existing_kort = (string) get_field('kort_beskrivelse', $company_id);
        $existing_len  = mb_strlen($existing_kort, 'UTF-8');
        // Block save only if user INCREASED length beyond 500 (grandfather protects existing >500 data)
        if ($kort_len > max($existing_len, 500)) {
            wp_redirect(add_query_arg('bv_error', 'kort_beskrivelse_too_long', $redirect_error));
            exit;
        }
    }

    // Sanitize taxonomy selections
    $bransje_rolle = array_map('sanitize_text_field', (array) ($_POST['bransje_rolle'] ?? []));
    $kundetyper    = array_map('sanitize_text_field', (array) ($_POST['kundetyper'] ?? []));

    // --- Handle logo upload (optional) ---
    $logo_attachment_id = 0;
    if (!empty($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/svg+xml'];
        $file_type = wp_check_filetype($_FILES['logo']['name']);
        $mime_check = wp_check_filetype_and_ext($_FILES['logo']['tmp_name'], $_FILES['logo']['name']);

        if (!in_array($mime_check['type'], $allowed_types) && !in_array($file_type['type'], $allowed_types)) {
            wp_redirect(add_query_arg('bv_error', 'invalid_file_type', $redirect_error));
            exit;
        }

        if ($_FILES['logo']['size'] > 5 * 1024 * 1024) {
            wp_redirect(add_query_arg('bv_error', 'file_too_large', $redirect_error));
            exit;
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $upload = wp_handle_upload($_FILES['logo'], ['test_form' => false]);

        if (isset($upload['error'])) {
            error_log('BIMVerdi foretak logo upload error: ' . $upload['error']);
            wp_redirect(add_query_arg('bv_error', 'upload_failed', $redirect_error));
            exit;
        }

        $attachment = [
            'post_mime_type' => $upload['type'],
            'post_title'     => sanitize_file_name($company->post_title . '-logo'),
            'post_content'   => '',
            'post_status'    => 'inherit',
        ];

        $logo_attachment_id = wp_insert_attachment($attachment, $upload['file']);
        if (!is_wp_error($logo_attachment_id)) {
            $metadata = wp_generate_attachment_metadata($logo_attachment_id, $upload['file']);
            wp_update_attachment_metadata($logo_attachment_id, $metadata);
        }
    }

    // --- Update foretak post ---
    // post_content røres IKKE: beskrivelsen bor i ACF-feltet 'beskrivelse'
    // (skrives under). post_content er reservert til Gutenberg-redigerbar topp —
    // å skrive den her ville overskrevet redaksjonelt innhold ved hver lagring.
    // wp_update_post kjøres likevel for å bumpe post_modified («Sist oppdatert»).
    $update_data = [
        'ID' => $company_id,
    ];

    $result = wp_update_post($update_data, true);

    if (is_wp_error($result)) {
        error_log('BIMVerdi foretak update error: ' . $result->get_error_message());
        wp_redirect(add_query_arg('bv_error', 'system', $redirect_error));
        exit;
    }

    // --- Update ACF fields ---
    if (function_exists('update_field')) {
        update_field('kort_beskrivelse', $kort_beskrivelse, $company_id);
        update_field('beskrivelse', $beskrivelse, $company_id);
        update_field('telefon', $telefon, $company_id);
        update_field('epost', $epost, $company_id);
        // Den offentlige foretakssiden og wp-admin bruker kontakt_epost.
        update_field('kontakt_epost', $epost, $company_id);
        update_field('nettside', $nettside, $company_id);
        update_field('hjemmeside', $nettside, $company_id);
        update_field('arrangement_nettside', $arrangement_nettside, $company_id);
        if ($linkedin_sendt) {
            update_field('linkedin_url', $linkedin_url, $company_id);
        }

        if ($logo_attachment_id) {
            update_field('logo', $logo_attachment_id, $company_id);
        }
    } else {
        update_post_meta($company_id, 'kort_beskrivelse', $kort_beskrivelse);
        update_post_meta($company_id, 'beskrivelse', $beskrivelse);
        update_post_meta($company_id, 'telefon', $telefon);
        update_post_meta($company_id, 'epost', $epost);
        update_post_meta($company_id, 'kontakt_epost', $epost);
        update_post_meta($company_id, 'nettside', $nettside);
        update_post_meta($company_id, 'hjemmeside', $nettside);
        update_post_meta($company_id, 'arrangement_nettside', $arrangement_nettside);
        if ($linkedin_sendt) {
            update_post_meta($company_id, 'linkedin_url', $linkedin_url);
        }

        if ($logo_attachment_id) {
            set_post_thumbnail($company_id, $logo_attachment_id);
        }
    }

    // --- Update taxonomies ---
    $cpt_tax_industry = defined('BV_TAX_INDUSTRY') ? BV_TAX_INDUSTRY : 'bransjekategori';
    $cpt_tax_customer = defined('BV_TAX_CUSTOMER_TYPE') ? BV_TAX_CUSTOMER_TYPE : 'kundetype';

    $bransje_result = wp_set_object_terms($company_id, !empty($bransje_rolle) ? $bransje_rolle : [], $cpt_tax_industry);
    if (is_wp_error($bransje_result)) {
        error_log('BIMVerdi: Failed to set bransjekategori terms: ' . $bransje_result->get_error_message());
    } else {
        error_log('BIMVerdi: Set bransjekategori terms: ' . implode(', ', $bransje_rolle) . ' → result: ' . implode(', ', (array) $bransje_result));
    }

    $kundetype_result = wp_set_object_terms($company_id, !empty($kundetyper) ? $kundetyper : [], $cpt_tax_customer);
    if (is_wp_error($kundetype_result)) {
        error_log('BIMVerdi: Failed to set kundetype terms: ' . $kundetype_result->get_error_message());
    } else {
        error_log('BIMVerdi: Set kundetype terms: ' . implode(', ', $kundetyper) . ' → result: ' . implode(', ', (array) $kundetype_result));
    }

    // Clear rate limit on success
    delete_transient($rate_key);

    error_log('BIMVerdi: Foretak updated: ' . $company_id . ' by user ' . $user_id);

    // --- Deferred Servebolt cache-purge (shutdown hook — doesn't block redirect) ---
    // TODO: extract to bimverdi-cache-invalidation.php when 2nd CPT needs purging (rule of three-minus-one)
    add_action('shutdown', function () use ($company_id) {
        static $purged = false;
        if ($purged) return;
        $purged = true;
        if (function_exists('sb_purge_cache_post')) {
            sb_purge_cache_post($company_id);
        }
        if (function_exists('sb_purge_cache_url')) {
            sb_purge_cache_url(home_url('/deltakere/'));
        }
    });

    // Redirect to foretak page with success
    wp_redirect(add_query_arg('updated', '1', home_url('/min-side/foretak/')));
    exit;
});
