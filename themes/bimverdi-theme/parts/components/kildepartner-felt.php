<?php
/**
 * Kilde-partner-felt for registrering og redigering av kunnskapskilder.
 * Bård 03.12.2026: søkbart oppslag blant publiserte foretak, og lenke til partnerens samling.
 * Hjelpefunksjonene ligger i mu-plugins/bimverdi-kunnskapskilde-registration.php.
 *
 * Søket bruker nettleserens innebygde søkeliste (datalist). Et lite skript setter
 * skjult foretaks-ID når navnet matcher et valg. Uten skript slår behandleren opp navnet.
 *
 * @package BimVerdi
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Skriv ut feltene.
 *
 * @param array $verdier ['kilde_partner' => 0, 'kildepartner_url' => ''].
 */
function bimverdi_kildepartner_felt($verdier = array()) {
    $verdier = wp_parse_args($verdier, array(
        'kilde_partner'    => 0,
        'kildepartner_url' => '',
    ));
    $valgt_id   = absint($verdier['kilde_partner']);
    $valg       = function_exists('bimverdi_kildepartner_foretak_valg') ? bimverdi_kildepartner_foretak_valg($valgt_id) : array();
    $valgt_navn = ($valgt_id && isset($valg[$valgt_id])) ? $valg[$valgt_id] : '';
    if ($valgt_navn === '') {
        $valgt_id = 0;
    }
    $input_class = 'w-full px-4 py-3 border border-[#E5E0D5] rounded-lg text-[#1A1A1A] placeholder:text-[#A8A29E] focus:outline-none focus:ring-2 focus:ring-[#FF8B5E] focus:border-transparent';
    ?>
    <div class="grid sm:grid-cols-2 gap-4" data-kildepartner-felt>
        <div>
            <label for="kilde_partner_navn" class="block text-sm font-semibold text-[#1A1A1A] mb-2">Kilde-partner</label>
            <input type="text" id="kilde_partner_navn" name="kilde_partner_navn"
                   list="kilde_partner_liste" autocomplete="off"
                   value="<?php echo esc_attr($valgt_navn); ?>"
                   placeholder="Søk etter foretak"
                   aria-describedby="kilde_partner_hjelp"
                   class="<?php echo esc_attr($input_class); ?>">
            <input type="hidden" name="kilde_partner" value="<?php echo esc_attr($valgt_id ?: ''); ?>">
            <datalist id="kilde_partner_liste">
                <?php foreach ($valg as $id => $etikett) : ?>
                <option value="<?php echo esc_attr($etikett); ?>" data-id="<?php echo esc_attr($id); ?>"></option>
                <?php endforeach; ?>
            </datalist>
            <p id="kilde_partner_hjelp" class="mt-1 text-xs text-[#888888]">Foretaket som har samlet eller kuratert kilden. Valgfritt.</p>
        </div>
        <div>
            <label for="kildepartner_url" class="block text-sm font-semibold text-[#1A1A1A] mb-2">Kildepartner-URL</label>
            <input type="url" id="kildepartner_url" name="kildepartner_url"
                   value="<?php echo esc_attr($verdier['kildepartner_url']); ?>"
                   placeholder="https://..."
                   aria-describedby="kildepartner_url_hjelp"
                   class="<?php echo esc_attr($input_class); ?>">
            <p id="kildepartner_url_hjelp" class="mt-1 text-xs text-[#888888]">Lenke til partnerens samling eller oversikt der kilden er hentet fra. Valgfritt.</p>
        </div>
    </div>
    <script>
    (function () {
        var felt = document.querySelector('[data-kildepartner-felt]');
        if (!felt) return;
        var navn = felt.querySelector('#kilde_partner_navn');
        var skjult = felt.querySelector('input[name="kilde_partner"]');
        var valg = felt.querySelectorAll('#kilde_partner_liste option');
        function oppdater() {
            var verdi = navn.value.trim().toLowerCase();
            var id = '';
            for (var i = 0; i < valg.length; i++) {
                if (valg[i].value.toLowerCase() === verdi) { id = valg[i].getAttribute('data-id'); break; }
            }
            skjult.value = id;
            navn.setCustomValidity(verdi && !id ? 'Velg et foretak fra listen, eller tøm feltet.' : '');
        }
        navn.addEventListener('input', oppdater);
        navn.addEventListener('change', oppdater);
    })();
    </script>
    <?php
}
