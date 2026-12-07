<?php
/**
 * Plugin Name:       Støtteordninger BAE
 * Plugin URI:        https://bimverdi.no/
 * Description:       Sorterbar oversikt over finansieringsmuligheter og utlysninger av forsknings- og innovasjonsmidler for BAE-næringen (bygg, anlegg, eiendom) – med vekt på miljø, bærekraft, digitalisering, modellering, BIM og KI. Vis oversikten med shortcoden [stotteordninger_bae]. Brukeren kan filtrere på område (Europeisk/Nordisk/Norsk/Regionalt), tema og status med avkrysningsbokser (flervalg), søke i fritekst og sortere på kolonner.
 * Version:           2.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.2
 * Author:            BIM Verdi
 * Author URI:        https://bimverdi.no/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stotteordninger-bae
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Ingen direkte tilgang.
}

define( 'STOTTEBAE_VERSION', '2.0.0' );
define( 'STOTTEBAE_PATH', plugin_dir_path( __FILE__ ) );
define( 'STOTTEBAE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Hent datasettet med ordninger. Redigér listen i includes/data.php.
 *
 * @return array
 */
function stottebae_get_data() {
	$data = include STOTTEBAE_PATH . 'includes/data.php';
	return is_array( $data ) ? $data : array();
}

/**
 * Registrer frontend-assets.
 */
function stottebae_register_assets() {
	wp_register_style(
		'stottebae-style',
		STOTTEBAE_URL . 'assets/css/stotteordninger-bae.css',
		array(),
		STOTTEBAE_VERSION
	);

	wp_register_script(
		'stottebae-script',
		STOTTEBAE_URL . 'assets/js/stotteordninger-bae.js',
		array(),
		STOTTEBAE_VERSION,
		true
	);
}
add_action( 'wp_enqueue_scripts', 'stottebae_register_assets' );

/**
 * Shortcode: [stotteordninger_bae]
 *
 * Valgfrie attributter:
 *   omrade="Norsk"          – forhåndskryss av et område
 *   tema="BIM"              – forhåndskryss av et tema
 *   oppdatert="31.05.2026"  – dato som vises i info-boksen
 *
 * @param array $atts
 * @return string
 */
function stottebae_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'omrade'    => '',
			'tema'      => '',
			'oppdatert' => date_i18n( 'd.m.Y' ),
		),
		$atts,
		'stotteordninger_bae'
	);

	try {

	wp_enqueue_style( 'stottebae-style' );
	wp_enqueue_script( 'stottebae-script' );

	$sb_logged_in = is_user_logged_in();
	$sb_permalink = get_permalink();
	if ( ! $sb_permalink ) {
		$sb_permalink = home_url( '/' );
	}
	$sb_login_url = wp_login_url( $sb_permalink );

	$sb_ordninger = array_values( stottebae_get_data() );
	if ( ! $sb_logged_in ) {
		// Skjul kildelenken for ikke-innloggede brukere.
		foreach ( $sb_ordninger as $sb_i => $sb_o ) {
			unset( $sb_ordninger[ $sb_i ]['lenke'] );
		}
	}

	wp_localize_script(
		'stottebae-script',
		'STOTTEBAE_DATA',
		array(
			'ordninger' => $sb_ordninger,
			'preOmrade' => sanitize_text_field( $atts['omrade'] ),
			'preTema'   => sanitize_text_field( $atts['tema'] ),
			'loggedIn'  => $sb_logged_in,
			'loginUrl'  => $sb_login_url,
		)
	);

	$oppdatert = esc_html( $atts['oppdatert'] );

	$sb_omrader = array(
		'Europeisk' => 'Europeisk',
		'Nordisk'   => 'Nordisk',
		'Norsk'     => 'Norsk',
		'Regionalt' => 'Regionalt',
	);
	$sb_temaer = array(
		'KI'              => 'KI / kunstig intelligens',
		'Digitalisering'  => 'Digitalisering',
		'BIM'             => 'BIM / modellering',
		'Bærekraft'       => 'Bærekraft',
		'Miljø'           => 'Miljø / klima',
		'Sirkulær'        => 'Sirkulærøkonomi',
		'Energi'          => 'Energi',
		'Datasuverenitet' => 'Datasuverenitet',
	);
	$sb_statuser = array(
		'open'    => 'Åpen / kommende frist',
		'lopende' => 'Løpende',
		'passert' => 'Frist passert (gjentas)',
	);

	ob_start();
	?>
	<div class="stottebae" id="stottebae-app" data-oppdatert="<?php echo $oppdatert; ?>">
		<div class="stottebae-controls">
			<div class="stottebae-filters">
				<fieldset class="stottebae-group" data-group="omrade">
					<legend><?php esc_html_e( 'Område', 'stotteordninger-bae' ); ?></legend>
					<div class="stottebae-checks">
						<?php foreach ( $sb_omrader as $val => $label ) : ?>
							<label class="stottebae-check"><input type="checkbox" value="<?php echo esc_attr( $val ); ?>"> <span><?php echo esc_html( $label ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<fieldset class="stottebae-group" data-group="tema">
					<legend><?php esc_html_e( 'Tema', 'stotteordninger-bae' ); ?></legend>
					<div class="stottebae-checks">
						<?php foreach ( $sb_temaer as $val => $label ) : ?>
							<label class="stottebae-check"><input type="checkbox" value="<?php echo esc_attr( $val ); ?>"> <span><?php echo esc_html( $label ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
				<fieldset class="stottebae-group" data-group="status">
					<legend><?php esc_html_e( 'Status', 'stotteordninger-bae' ); ?></legend>
					<div class="stottebae-checks">
						<?php foreach ( $sb_statuser as $val => $label ) : ?>
							<label class="stottebae-check"><input type="checkbox" value="<?php echo esc_attr( $val ); ?>"> <span><?php echo esc_html( $label ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</fieldset>
			</div>
			<div class="stottebae-toolbar">
				<div class="stottebae-field stottebae-field--grow">
					<label for="stottebae-sok"><?php esc_html_e( 'Søk', 'stotteordninger-bae' ); ?></label>
					<input type="search" id="stottebae-sok" placeholder="<?php esc_attr_e( 'Søk i navn, utlyser, beskrivelse…', 'stotteordninger-bae' ); ?>">
				</div>
				<button type="button" class="stottebae-reset" id="stottebae-reset"><?php esc_html_e( 'Nullstill filtre', 'stotteordninger-bae' ); ?></button>
				<span class="stottebae-count" id="stottebae-count"></span>
			</div>
		</div>

		<p class="stottebae-note">
			<?php
			printf(
				/* translators: %s: dato */
				esc_html__( 'Frister, beløp og betingelser endres. Bekreft alltid detaljene på den offisielle utlysningssiden (lenke i hver rad) før du planlegger en søknad. Sist oppdatert: %s.', 'stotteordninger-bae' ),
				$oppdatert
			);
			?>
		</p>

		<div class="stottebae-tablewrap">
			<table class="stottebae-table" id="stottebae-table">
				<thead>
					<tr>
						<th data-key="navn"><?php esc_html_e( 'Virkemiddel / utlysning', 'stotteordninger-bae' ); ?> <span class="stottebae-arrow">↕</span></th>
						<th data-key="omrade"><?php esc_html_e( 'Område', 'stotteordninger-bae' ); ?> <span class="stottebae-arrow">↕</span></th>
						<th data-key="beskrivelse"><?php esc_html_e( 'Tema / beskrivelse', 'stotteordninger-bae' ); ?> <span class="stottebae-arrow">↕</span></th>
						<th data-key="belopSort"><?php esc_html_e( 'Ramme (MNOK)', 'stotteordninger-bae' ); ?> <span class="stottebae-arrow">↕</span></th>
						<th data-key="fristSort"><?php esc_html_e( 'Søknadsfrist', 'stotteordninger-bae' ); ?> <span class="stottebae-arrow">↕</span></th>
						<th data-key="sokere"><?php esc_html_e( 'Hvem kan søke', 'stotteordninger-bae' ); ?> <span class="stottebae-arrow">↕</span></th>
					</tr>
				</thead>
				<tbody id="stottebae-tbody"></tbody>
			</table>
			<div class="stottebae-empty" id="stottebae-empty" style="display:none;"><?php esc_html_e( 'Ingen ordninger matcher filtrene.', 'stotteordninger-bae' ); ?></div>
		</div>

		<p class="stottebae-footer">
			<?php esc_html_e( 'Kilder: Forskningsrådet, Innovasjon Norge, Enova, Regionale forskningsfond, EU Funding & Tenders Portal / CORDIS, Nordic Innovation og Interreg. Beløp i MNOK er totale rammer eller maksbeløp per prosjekt der ikke annet er oppgitt; EU-beløp er omregnet fra EUR (veiledende).', 'stotteordninger-bae' ); ?>
			<br><span class="stottebae-version"><?php echo esc_html( 'Versjon ' . STOTTEBAE_VERSION ); ?></span>
		</p>
	</div>
	<?php
	return ob_get_clean();
	} catch ( Throwable $sb_e ) {
		// Aldri la en visningsfeil ta ned siden – rydd buffer og returner stille.
		if ( ob_get_level() ) {
			ob_end_clean();
		}
		return '<!-- Stotteordninger BAE: kunne ikke vises -->';
	}
}
add_shortcode( 'stotteordninger_bae', 'stottebae_shortcode' );
