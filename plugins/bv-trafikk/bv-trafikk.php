<?php
/**
 * Plugin Name: BV-trafikk
 * Description: Trafikk på bimverdi.no fra Google Analytics 4 – økter, brukere og sidevisninger med graf, nøkkeltall, mest besøkte sider og CSV-eksport. Erstatter «Trafikksammenligning».
 * Version:     2.0.0
 * Author:      Verdinettverk AS
 * Requires PHP: 7.4
 * Requires at least: 6.0
 * Text Domain: bv-trafikk
 */

defined( 'ABSPATH' ) || exit;

final class BV_Trafikk {

	const VERSION       = '2.0.0';

	const SLUG          = 'bv-trafikk';
	const CAP           = 'manage_options';
	const OPT_PROPERTY  = 'bv_trafikk_ga4_property_id';
	const OPT_KEY       = 'bv_trafikk_ga4_service_account';
	const OPT_CACHE_VER = 'bv_trafikk_ga4_cache_version';
	const CACHE_TTL     = 10800; // 3 timer.

	const PERIODS = array(
		30   => '30 dager',
		90   => '3 mnd',
		180  => '6 mnd',
		365  => '1 år',
		1095 => '3 år',
	);

	const METRICS = array(
		'sessions'        => 'Økter',
		'totalUsers'      => 'Brukere',
		'screenPageViews' => 'Sidevisninger',
	);

	private static $hook_suffix = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_bv_trafikk_ga4_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_bv_trafikk_ga4_refresh', array( __CLASS__, 'handle_refresh' ) );
		add_action( 'admin_post_bv_trafikk_ga4_csv', array( __CLASS__, 'handle_csv' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Admin UI                                                            */
	/* ------------------------------------------------------------------ */

	public static function menu() {
		self::$hook_suffix = add_menu_page(
			'BV-trafikk',
			'BV-trafikk',
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-chart-area',
			3
		);
	}

	public static function assets( $hook ) {
		if ( $hook !== self::$hook_suffix ) {
			return;
		}
		wp_enqueue_script( 'bv-trafikk-chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js', array(), '4.4.1', false );
	}

	private static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Ingen tilgang.' );
		}
		$tab = isset( $_GET['tab'] ) && 'innstillinger' === $_GET['tab'] ? 'innstillinger' : 'graf'; // phpcs:ignore WordPress.Security.NonceVerification
		printf( '<div class="wrap bvtr-wrap"><h1>BV-trafikk <span class="bvtr-version">v%s</span></h1>', esc_html( self::VERSION ) );
		self::print_notice();
		echo '<nav class="nav-tab-wrapper">';
		printf( '<a href="%s" class="nav-tab %s">Graf</a>', esc_url( self::url() ), 'graf' === $tab ? 'nav-tab-active' : '' );
		printf( '<a href="%s" class="nav-tab %s">Innstillinger</a>', esc_url( self::url( array( 'tab' => 'innstillinger' ) ) ), 'innstillinger' === $tab ? 'nav-tab-active' : '' );
		echo '</nav>';
		self::styles();
		if ( 'innstillinger' === $tab ) {
			self::render_settings();
		} else {
			self::render_graph();
		}
		echo '</div>';
	}

	private static function current_filters() {
		// phpcs:disable WordPress.Security.NonceVerification
		$days = isset( $_GET['periode'] ) ? absint( $_GET['periode'] ) : 90;
		if ( ! isset( self::PERIODS[ $days ] ) ) {
			$days = 90;
		}
		$path = isset( $_GET['side'] ) ? sanitize_text_field( wp_unslash( $_GET['side'] ) ) : '';
		// phpcs:enable
		return array( $days, $path );
	}

	private static function render_graph() {
		if ( ! self::is_configured() ) {
			printf(
				'<div class="notice notice-warning inline"><p>Google Analytics er ikke koblet til ennå. <a href="%s">Gå til Innstillinger</a>.</p></div>',
				esc_url( self::url( array( 'tab' => 'innstillinger' ) ) )
			);
			return;
		}

		list( $days, $path ) = self::current_filters();
		$data = self::get_data( $days, $path );

		$default_view = $days <= 90 ? 'daily' : ( $days <= 365 ? 'week' : 'month' );
		?>
		<form method="get" class="bvtr-toolbar">
			<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
			<label>Måling
				<select id="bvtr-metric">
					<?php foreach ( self::METRICS as $key => $label ) : ?>
						<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $key, 'sessions' ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>Periode
				<select name="periode" onchange="this.form.submit()">
					<?php foreach ( self::PERIODS as $d => $label ) : ?>
						<option value="<?php echo esc_attr( $d ); ?>" <?php selected( $d, $days ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label>Visning
				<select id="bvtr-view">
					<option value="daily" <?php selected( $default_view, 'daily' ); ?>>Per dag</option>
					<option value="avg7">7-dagers snitt</option>
					<option value="week" <?php selected( $default_view, 'week' ); ?>>Per uke</option>
					<option value="month" <?php selected( $default_view, 'month' ); ?>>Per måned</option>
				</select>
			</label>
			<label>Side (URL inneholder)
				<input type="text" name="side" value="<?php echo esc_attr( $path ); ?>" placeholder="f.eks. /arrangementer/">
			</label>
			<button class="button">Vis</button>
			<?php if ( '' !== $path ) : ?>
				<a class="button-link" href="<?php echo esc_url( self::url( array( 'periode' => $days ) ) ); ?>">Nullstill side</a>
			<?php endif; ?>
		</form>

		<div class="bvtr-actions">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'bv_trafikk_ga4_refresh' ); ?>
				<input type="hidden" name="action" value="bv_trafikk_ga4_refresh">
				<input type="hidden" name="periode" value="<?php echo esc_attr( $days ); ?>">
				<input type="hidden" name="side" value="<?php echo esc_attr( $path ); ?>">
				<button class="button button-primary">Hent ferske tall</button>
			</form>
			<a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( array( 'action' => 'bv_trafikk_ga4_csv', 'periode' => $days, 'side' => $path ), admin_url( 'admin-post.php' ) ), 'bv_trafikk_ga4_csv' ) ); ?>">Last ned CSV</a>
			<?php if ( ! is_wp_error( $data ) ) : ?>
				<span class="description">Hentet <?php echo esc_html( wp_date( 'j. F Y H:i', $data['fetched'] ) ); ?> · <?php echo esc_html( wp_date( 'j.n.Y', strtotime( $data['labels'][0] ) ) ); ?>–<?php echo esc_html( wp_date( 'j.n.Y', strtotime( end( $data['labels'] ) ) ) ); ?> (i går er siste dag)</span>
			<?php endif; ?>
		</div>

		<?php
		if ( is_wp_error( $data ) ) {
			printf( '<div class="notice notice-error inline"><p><strong>Kunne ikke hente data fra Google Analytics:</strong> %s</p></div>', esc_html( $data->get_error_message() ) );
			return;
		}
		?>

		<div class="bvtr-cards">
			<?php
			foreach ( self::METRICS as $key => $label ) :
				$cur  = (float) $data['totals']['cur'][ $key ];
				$prev = (float) $data['totals']['prev'][ $key ];
				$chg  = $prev > 0 ? ( $cur - $prev ) / $prev * 100 : null;
				?>
				<div class="bvtr-card">
					<div class="bvtr-card-label"><?php echo esc_html( $label ); ?></div>
					<div class="bvtr-card-value"><?php echo esc_html( number_format_i18n( $cur ) ); ?></div>
					<div class="bvtr-card-delta <?php echo null === $chg ? '' : ( $chg >= 0 ? 'up' : 'down' ); ?>">
						<?php
						echo null === $chg
							? 'ingen sammenligning'
							: esc_html( sprintf( '%s%s %% mot forrige %s', $chg >= 0 ? '+' : '', number_format_i18n( $chg, 0 ), self::PERIODS[ $days ] ) );
						?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="bvtr-chart-box">
			<canvas id="bvtr-chart" height="110" aria-label="Besøk over tid" role="img"></canvas>
		</div>

		<h2>Mest besøkte sider<?php echo '' !== $path ? ' (filtrert)' : ''; ?></h2>
		<table class="widefat striped bvtr-pages">
			<thead><tr><th>Side</th><th class="num">Sidevisninger</th><th class="num">Brukere</th><th></th></tr></thead>
			<tbody>
			<?php if ( empty( $data['pages'] ) ) : ?>
				<tr><td colspan="4">Ingen sider i perioden.</td></tr>
			<?php endif; ?>
			<?php foreach ( $data['pages'] as $p ) : ?>
				<tr>
					<td>
						<strong><?php echo esc_html( $p['title'] ); ?></strong><br>
						<a href="<?php echo esc_url( home_url( $p['path'] ) ); ?>" target="_blank" rel="noopener"><code><?php echo esc_html( $p['path'] ); ?></code></a>
					</td>
					<td class="num"><?php echo esc_html( number_format_i18n( $p['views'] ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $p['users'] ) ); ?></td>
					<td><a href="<?php echo esc_url( self::url( array( 'periode' => $days, 'side' => $p['path'] ) ) ); ?>">Vis graf</a></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>

		<script>
		window.BVTrafikkData = <?php echo wp_json_encode( array( 'labels' => $data['labels'], 'series' => $data['series'], 'metricLabels' => self::METRICS ) ); ?>;
		<?php self::chart_js(); ?>
		</script>
		<?php
	}

	private static function chart_js() {
		?>
		(function () {
			var d = window.BVTrafikkData;
			var canvas = document.getElementById('bvtr-chart');
			if (!d || !canvas || !window.Chart) { return; }
			var mSel = document.getElementById('bvtr-metric');
			var vSel = document.getElementById('bvtr-view');
			var MONTHS = ['jan','feb','mar','apr','mai','jun','jul','aug','sep','okt','nov','des'];

			function isoWeekKey(s) {
				var dt = new Date(s + 'T00:00:00Z');
				var day = (dt.getUTCDay() + 6) % 7;
				dt.setUTCDate(dt.getUTCDate() - day + 3);
				var year = dt.getUTCFullYear();
				var jan4 = new Date(Date.UTC(year, 0, 4));
				var week = 1 + Math.round(((dt - jan4) / 864e5 - 3 + ((jan4.getUTCDay() + 6) % 7)) / 7);
				return 'Uke ' + week + ' ' + year;
			}
			function dayLabel(s) { var p = s.split('-'); return +p[2] + '. ' + MONTHS[+p[1] - 1]; }
			function monthLabel(s) { var p = s.split('-'); return MONTHS[+p[1] - 1] + ' ' + p[0]; }

			function build() {
				var raw = d.series[mSel.value] || [];
				var view = vSel.value, labels = [], values = [];
				if (view === 'daily' || view === 'avg7') {
					labels = d.labels.map(dayLabel);
					values = view === 'daily' ? raw.slice() : raw.map(function (_, i) {
						var s = raw.slice(Math.max(0, i - 6), i + 1);
						return Math.round(s.reduce(function (a, b) { return a + b; }, 0) / s.length * 10) / 10;
					});
				} else {
					var keys = [], sums = {};
					d.labels.forEach(function (l, i) {
						var k = view === 'month' ? monthLabel(l) : isoWeekKey(l);
						if (!(k in sums)) { sums[k] = 0; keys.push(k); }
						sums[k] += raw[i];
					});
					labels = keys;
					values = keys.map(function (k) { return sums[k]; });
				}
				return { labels: labels, values: values };
			}

			var first = build();
			var chart = new Chart(canvas, {
				type: 'line',
				data: { labels: first.labels, datasets: [{
					label: d.metricLabels[mSel.value],
					data: first.values,
					borderColor: '#2271b1',
					backgroundColor: 'rgba(34,113,177,0.12)',
					fill: true,
					tension: 0.25,
					pointRadius: 0,
					pointHoverRadius: 4,
					borderWidth: 2
				}]},
				options: {
					interaction: { mode: 'index', intersect: false },
					plugins: {
						legend: { display: false },
						tooltip: { callbacks: { label: function (c) { return c.dataset.label + ': ' + c.parsed.y.toLocaleString('nb-NO'); } } }
					},
					scales: {
						y: { beginAtZero: true, ticks: { callback: function (v) { return v.toLocaleString('nb-NO'); } } },
						x: { ticks: { maxTicksLimit: 12, autoSkip: true } }
					}
				}
			});

			function update() {
				var b = build();
				chart.data.labels = b.labels;
				chart.data.datasets[0].data = b.values;
				chart.data.datasets[0].label = d.metricLabels[mSel.value];
				chart.update();
			}
			mSel.addEventListener('change', update);
			vSel.addEventListener('change', update);
		})();
		<?php
	}

	private static function render_settings() {
		$property = get_option( self::OPT_PROPERTY, '' );
		$sa       = self::service_account();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bvtr-settings">
			<?php wp_nonce_field( 'bv_trafikk_ga4_save' ); ?>
			<input type="hidden" name="action" value="bv_trafikk_ga4_save">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="bvtr-property">GA4 Property ID</label></th>
					<td>
						<input id="bvtr-property" name="property_id" type="text" inputmode="numeric" class="regular-text" value="<?php echo esc_attr( $property ); ?>" placeholder="123456789">
						<p class="description">Tallet under GA4 → Administrator → Egenskapsinnstillinger → «Egenskaps-ID». Ikke «G-»-målings-ID-en.</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="bvtr-key">Tjenestekonto (JSON-nøkkel)</label></th>
					<td>
						<?php if ( ! is_wp_error( $sa ) ) : ?>
							<p>Lagret konto: <code><?php echo esc_html( $sa['client_email'] ); ?></code></p>
						<?php endif; ?>
						<textarea id="bvtr-key" name="service_account" rows="6" class="large-text code" placeholder='{"type": "service_account", ...}'></textarea>
						<p class="description">Lim inn hele JSON-filen for en Google Cloud-tjenestekonto. La feltet stå tomt for å beholde nøkkelen som er lagret.</p>
					</td>
				</tr>
			</table>
			<?php submit_button( 'Lagre og test tilkobling' ); ?>
		</form>

		<div class="bvtr-help">
			<h2>Oppsett</h2>
			<ol>
				<li>I Google Cloud Console: velg eller opprett et prosjekt, og aktiver <strong>Google Analytics Data API</strong>.</li>
				<li>Opprett en tjenestekonto under IAM → Tjenestekontoer, og last ned en nøkkel i JSON-format.</li>
				<li>I GA4: Administrator → Tilgangsadministrasjon for egenskap → legg til tjenestekontoens e-postadresse med rollen <strong>Leser</strong>.</li>
				<li>Lim inn Property ID og JSON-nøkkelen her og trykk «Lagre og test tilkobling».</li>
			</ol>
			<p>Brukte du GA4-kobling i den gamle «Trafikksammenligning», kan du bruke samme tjenestekonto og Property ID her.</p>
			<p>Tall caches i 3 timer. «Hent ferske tall» på Graf-fanen tømmer cachen.</p>
		</div>
		<?php
	}

	private static function styles() {
		?>
		<style>
			.bvtr-toolbar { display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; margin:16px 0 8px; }
			.bvtr-toolbar label { display:flex; flex-direction:column; font-weight:600; font-size:12px; gap:4px; text-transform:uppercase; letter-spacing:.02em; }
			.bvtr-toolbar select, .bvtr-toolbar input[type=text] { font-weight:400; text-transform:none; min-width:150px; }
			.bvtr-actions { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:8px 0 16px; }
			.bvtr-actions form { margin:0; }
			.bvtr-cards { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:12px; margin-bottom:16px; }
			.bvtr-card { background:#fff; border:1px solid #dcdcde; border-top:3px solid #2271b1; padding:14px 16px; border-radius:4px; }
			.bvtr-card-label { color:#50575e; font-size:13px; }
			.bvtr-card-value { font-size:28px; font-weight:600; margin:4px 0; font-variant-numeric:tabular-nums; }
			.bvtr-card-delta { font-size:12px; color:#646970; }
			.bvtr-card-delta.up { color:#00a32a; }
			.bvtr-card-delta.down { color:#d63638; }
			.bvtr-chart-box { background:#fff; border:1px solid #dcdcde; border-radius:4px; padding:16px; margin-bottom:24px; }
			.bvtr-pages td.num, .bvtr-pages th.num { text-align:right; font-variant-numeric:tabular-nums; }
			.bvtr-help { max-width:760px; }
			.bvtr-version { font-size:13px; font-weight:400; color:#646970; vertical-align:middle; }
		</style>
		<?php
	}

	private static function print_notice() {
		$key    = 'bv_trafikk_ga4_notice_' . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! $notice ) {
			return;
		}
		delete_transient( $key );
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $notice['type'] ), esc_html( $notice['msg'] ) );
	}

	private static function notice( $type, $msg ) {
		set_transient( 'bv_trafikk_ga4_notice_' . get_current_user_id(), array( 'type' => $type, 'msg' => $msg ), 120 );
	}

	/* ------------------------------------------------------------------ */
	/* Handlers                                                            */
	/* ------------------------------------------------------------------ */

	public static function handle_save() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Ingen tilgang.' );
		}
		check_admin_referer( 'bv_trafikk_ga4_save' );

		$property = isset( $_POST['property_id'] ) ? preg_replace( '/\D/', '', wp_unslash( $_POST['property_id'] ) ) : '';
		update_option( self::OPT_PROPERTY, $property, false );

		$raw = isset( $_POST['service_account'] ) ? trim( wp_unslash( $_POST['service_account'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON-nøkkel valideres under.
		if ( '' !== $raw ) {
			$json = json_decode( $raw, true );
			if ( ! is_array( $json ) || empty( $json['client_email'] ) || empty( $json['private_key'] ) ) {
				self::notice( 'error', 'JSON-nøkkelen er ugyldig. Den må inneholde client_email og private_key.' );
				wp_safe_redirect( self::url( array( 'tab' => 'innstillinger' ) ) );
				exit;
			}
			update_option( self::OPT_KEY, wp_json_encode( array(
				'client_email' => sanitize_email( $json['client_email'] ),
				'private_key'  => $json['private_key'],
			) ), false );
		}

		delete_transient( 'bv_trafikk_ga4_token' );
		self::bump_cache();

		$test = self::run_report( array(
			'dateRanges' => array( array( 'startDate' => '7daysAgo', 'endDate' => 'yesterday' ) ),
			'metrics'    => array( array( 'name' => 'sessions' ) ),
		) );
		if ( is_wp_error( $test ) ) {
			self::notice( 'error', 'Lagret, men testen mot GA4 feilet: ' . $test->get_error_message() );
			wp_safe_redirect( self::url( array( 'tab' => 'innstillinger' ) ) );
		} else {
			$sessions = isset( $test['rows'][0]['metricValues'][0]['value'] ) ? (int) $test['rows'][0]['metricValues'][0]['value'] : 0;
			self::notice( 'success', sprintf( 'Tilkoblet. %s økter siste 7 dager.', number_format_i18n( $sessions ) ) );
			wp_safe_redirect( self::url() );
		}
		exit;
	}

	public static function handle_refresh() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Ingen tilgang.' );
		}
		check_admin_referer( 'bv_trafikk_ga4_refresh' );
		self::bump_cache();
		self::notice( 'success', 'Cachen er tømt, og tallene er hentet på nytt.' );
		$args = array();
		if ( ! empty( $_POST['periode'] ) ) {
			$args['periode'] = absint( $_POST['periode'] );
		}
		if ( ! empty( $_POST['side'] ) ) {
			$args['side'] = sanitize_text_field( wp_unslash( $_POST['side'] ) );
		}
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	public static function handle_csv() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Ingen tilgang.' );
		}
		check_admin_referer( 'bv_trafikk_ga4_csv' );
		list( $days, $path ) = self::current_filters();
		$data = self::get_data( $days, $path );
		if ( is_wp_error( $data ) ) {
			wp_die( esc_html( $data->get_error_message() ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="bv-trafikk-' . gmdate( 'Y-m-d' ) . '-' . $days . 'd.csv"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // BOM for Excel.
		fputcsv( $out, array_merge( array( 'Dato' ), array_values( self::METRICS ) ), ';' );
		foreach ( $data['labels'] as $i => $date ) {
			$row = array( $date );
			foreach ( array_keys( self::METRICS ) as $m ) {
				$row[] = $data['series'][ $m ][ $i ];
			}
			fputcsv( $out, $row, ';' );
		}
		fclose( $out );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Data                                                                */
	/* ------------------------------------------------------------------ */

	private static function is_configured() {
		return '' !== get_option( self::OPT_PROPERTY, '' ) && ! is_wp_error( self::service_account() );
	}

	private static function service_account() {
		$json = json_decode( (string) get_option( self::OPT_KEY, '' ), true );
		if ( ! is_array( $json ) || empty( $json['client_email'] ) || empty( $json['private_key'] ) ) {
			return new WP_Error( 'bvtr_no_key', 'Mangler tjenestekonto-nøkkel.' );
		}
		return $json;
	}

	private static function bump_cache() {
		update_option( self::OPT_CACHE_VER, (int) get_option( self::OPT_CACHE_VER, 1 ) + 1, false );
	}

	private static function b64url( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	private static function access_token() {
		$cached = get_transient( 'bv_trafikk_ga4_token' );
		if ( $cached ) {
			return $cached;
		}
		$sa = self::service_account();
		if ( is_wp_error( $sa ) ) {
			return $sa;
		}
		if ( ! function_exists( 'openssl_sign' ) ) {
			return new WP_Error( 'bvtr_openssl', 'PHP mangler OpenSSL-utvidelsen.' );
		}

		$now    = time();
		$header = self::b64url( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claims = self::b64url( wp_json_encode( array(
			'iss'   => $sa['client_email'],
			'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
			'aud'   => 'https://oauth2.googleapis.com/token',
			'iat'   => $now,
			'exp'   => $now + 3600,
		) ) );
		$key = openssl_pkey_get_private( $sa['private_key'] );
		if ( ! $key || ! openssl_sign( $header . '.' . $claims, $signature, $key, OPENSSL_ALGO_SHA256 ) ) {
			return new WP_Error( 'bvtr_sign', 'Kunne ikke signere med den private nøkkelen. Sjekk JSON-nøkkelen.' );
		}

		$res = wp_remote_post( 'https://oauth2.googleapis.com/token', array(
			'timeout' => 20,
			'body'    => array(
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion'  => $header . '.' . $claims . '.' . self::b64url( $signature ),
			),
		) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( empty( $body['access_token'] ) ) {
			$msg = isset( $body['error_description'] ) ? $body['error_description'] : 'ukjent feil ved innlogging mot Google.';
			return new WP_Error( 'bvtr_token', 'Google-innlogging feilet: ' . $msg );
		}
		$ttl = isset( $body['expires_in'] ) ? (int) $body['expires_in'] - 300 : 3000;
		set_transient( 'bv_trafikk_ga4_token', $body['access_token'], max( 60, $ttl ) );
		return $body['access_token'];
	}

	private static function run_report( array $request ) {
		$property = get_option( self::OPT_PROPERTY, '' );
		if ( '' === $property ) {
			return new WP_Error( 'bvtr_no_property', 'Mangler GA4 Property ID.' );
		}
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$res = wp_remote_post(
			'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode( $property ) . ':runReport',
			array(
				'timeout' => 30,
				'headers' => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( $request ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = wp_remote_retrieve_response_code( $res );
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== (int) $code ) {
			if ( 401 === (int) $code ) {
				delete_transient( 'bv_trafikk_ga4_token' );
			}
			$msg = isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code;
			return new WP_Error( 'bvtr_api', $msg );
		}
		return is_array( $body ) ? $body : array();
	}

	private static function path_filter( $path ) {
		if ( '' === $path ) {
			return array();
		}
		return array(
			'dimensionFilter' => array(
				'filter' => array(
					'fieldName'    => 'pagePath',
					'stringFilter' => array( 'matchType' => 'CONTAINS', 'value' => $path, 'caseSensitive' => false ),
				),
			),
		);
	}

	/**
	 * Henter tidsserie, totaler (med forrige periode) og toppsider. Cachet.
	 */
	private static function get_data( $days, $path = '' ) {
		$cache_key = 'bv_trafikk_ga4_' . md5( implode( '|', array( get_option( self::OPT_PROPERTY ), get_option( self::OPT_CACHE_VER, 1 ), $days, $path ) ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$metrics = array_map( function ( $m ) {
			return array( 'name' => $m );
		}, array_keys( self::METRICS ) );
		$current  = array( 'startDate' => $days . 'daysAgo', 'endDate' => 'yesterday' );
		$previous = array( 'startDate' => ( 2 * $days ) . 'daysAgo', 'endDate' => ( $days + 1 ) . 'daysAgo' );
		$filter   = self::path_filter( $path );

		// 1) Tidsserie per dag.
		$series_res = self::run_report( array_merge( array(
			'dateRanges' => array( $current ),
			'dimensions' => array( array( 'name' => 'date' ) ),
			'metrics'    => $metrics,
			'limit'      => 10000,
			'keepEmptyRows' => true,
		), $filter ) );
		if ( is_wp_error( $series_res ) ) {
			return $series_res;
		}

		$tz     = wp_timezone();
		$end    = new DateTimeImmutable( 'yesterday', $tz );
		$start  = $end->modify( '-' . ( $days - 1 ) . ' days' );
		$labels = array();
		$index  = array();
		for ( $d = $start; $d <= $end; $d = $d->modify( '+1 day' ) ) {
			$index[ $d->format( 'Ymd' ) ] = count( $labels );
			$labels[]                      = $d->format( 'Y-m-d' );
		}
		$series = array();
		foreach ( array_keys( self::METRICS ) as $m ) {
			$series[ $m ] = array_fill( 0, count( $labels ), 0 );
		}
		$metric_keys = array_keys( self::METRICS );
		foreach ( isset( $series_res['rows'] ) ? $series_res['rows'] : array() as $row ) {
			$date = $row['dimensionValues'][0]['value'];
			if ( ! isset( $index[ $date ] ) ) {
				continue;
			}
			foreach ( $metric_keys as $i => $m ) {
				$series[ $m ][ $index[ $date ] ] = (int) $row['metricValues'][ $i ]['value'];
			}
		}

		// 2) Totaler for denne og forrige periode (brukere kan ikke summeres per dag).
		$totals_res = self::run_report( array_merge( array(
			'dateRanges' => array(
				array_merge( $current, array( 'name' => 'cur' ) ),
				array_merge( $previous, array( 'name' => 'prev' ) ),
			),
			'metrics'    => $metrics,
		), $filter ) );
		if ( is_wp_error( $totals_res ) ) {
			return $totals_res;
		}
		$totals = array(
			'cur'  => array_fill_keys( $metric_keys, 0 ),
			'prev' => array_fill_keys( $metric_keys, 0 ),
		);
		foreach ( isset( $totals_res['rows'] ) ? $totals_res['rows'] : array() as $row ) {
			$range = $row['dimensionValues'][0]['value'];
			if ( ! isset( $totals[ $range ] ) ) {
				continue;
			}
			foreach ( $metric_keys as $i => $m ) {
				$totals[ $range ][ $m ] = (int) $row['metricValues'][ $i ]['value'];
			}
		}

		// 3) Mest besøkte sider.
		$pages_res = self::run_report( array_merge( array(
			'dateRanges' => array( $current ),
			'dimensions' => array( array( 'name' => 'pagePath' ), array( 'name' => 'pageTitle' ) ),
			'metrics'    => array( array( 'name' => 'screenPageViews' ), array( 'name' => 'totalUsers' ) ),
			'orderBys'   => array( array( 'metric' => array( 'metricName' => 'screenPageViews' ), 'desc' => true ) ),
			'limit'      => 25,
		), $filter ) );
		if ( is_wp_error( $pages_res ) ) {
			return $pages_res;
		}
		$pages = array();
		foreach ( isset( $pages_res['rows'] ) ? $pages_res['rows'] : array() as $row ) {
			$pages[] = array(
				'path'  => $row['dimensionValues'][0]['value'],
				'title' => html_entity_decode( $row['dimensionValues'][1]['value'], ENT_QUOTES, 'UTF-8' ),
				'views' => (int) $row['metricValues'][0]['value'],
				'users' => (int) $row['metricValues'][1]['value'],
			);
		}

		$data = array(
			'labels'  => $labels,
			'series'  => $series,
			'totals'  => $totals,
			'pages'   => $pages,
			'fetched' => time(),
		);
		set_transient( $cache_key, $data, self::CACHE_TTL );
		return $data;
	}

	/**
	 * Ved aktivering: fjern planlagte kjøringer (daglig 04:10) etter den gamle
	 * «Trafikksammenligning», som ellers blir liggende i WP-cron uten mottaker.
	 */
	public static function activate() {
		$crons = _get_cron_array();
		if ( ! is_array( $crons ) ) {
			return;
		}
		foreach ( $crons as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( preg_match( '/^(bvt_|bv_trafikk_(?!ga4_)|bv-trafikk|trafikksammenligning)/i', $hook ) ) {
					wp_unschedule_hook( $hook );
				}
			}
		}
	}

	public static function uninstall() {
		delete_option( self::OPT_PROPERTY );
		delete_option( self::OPT_KEY );
		delete_option( self::OPT_CACHE_VER );
		delete_transient( 'bv_trafikk_ga4_token' );
	}
}

BV_Trafikk::init();
register_activation_hook( __FILE__, array( 'BV_Trafikk', 'activate' ) );
register_uninstall_hook( __FILE__, array( 'BV_Trafikk', 'uninstall' ) );
