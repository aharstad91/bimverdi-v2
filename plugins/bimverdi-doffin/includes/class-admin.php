<?php
/**
 * Admin-grensesnitt for BIMverdi Doffin-pluginen.
 *
 * @package BIMverdi_Doffin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Hovedklasse for admin-meny og innstillinger.
 */
class BIMverdi_Doffin_Admin {

	/**
	 * Settings-side slug.
	 */
	const MENU_SLUG = 'bimverdi-doffin';

	/**
	 * Konstruktør registrerer hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_bimverdi_doffin_save_cpv', array( $this, 'handle_save_cpv' ) );
		add_action( 'admin_post_bimverdi_doffin_clear_cache', array( $this, 'handle_clear_cache' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Registrer meny og undermenyer.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'BAE anbudskunngjøringer - Doffin', 'bimverdi-doffin' ),
			__( 'BAE-anbudskunngjøringer', 'bimverdi-doffin' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_cpv_page' ),
			'dashicons-hammer',
			58
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'CPV-koder', 'bimverdi-doffin' ),
			__( 'CPV-koder', 'bimverdi-doffin' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_cpv_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Innstillinger', 'bimverdi-doffin' ),
			__( 'Innstillinger', 'bimverdi-doffin' ),
			'manage_options',
			self::MENU_SLUG . '-settings',
			array( $this, 'render_settings_page' )
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Test API-kall', 'bimverdi-doffin' ),
			__( 'Test API', 'bimverdi-doffin' ),
			'manage_options',
			self::MENU_SLUG . '-test',
			array( $this, 'render_test_page' )
		);
	}

	/**
	 * Registrer settings via Settings API.
	 */
	public function register_settings() {
		register_setting(
			'bimverdi_doffin_settings_group',
			'bimverdi_doffin_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(
					'api_key'        => '',
					'api_base'       => 'https://api.doffin.no',
					'endpoint_path'  => '/public/v2/search',
					'cache_minutes'  => 60,
					'default_status' => 'ACTIVE',
					'results_limit'  => 10,
				),
			)
		);
	}

	/**
	 * Sanitering av settings.
	 *
	 * @param array $input Råverdier.
	 * @return array
	 */
	public function sanitize_settings( $input ) {
		$out = array();

		$out['api_key']        = isset( $input['api_key'] ) ? sanitize_text_field( $input['api_key'] ) : '';
		$out['api_base']       = isset( $input['api_base'] ) ? untrailingslashit( esc_url_raw( $input['api_base'] ) ) : '';
		$out['endpoint_path']  = isset( $input['endpoint_path'] ) ? '/' . ltrim( sanitize_text_field( $input['endpoint_path'] ), '/' ) : '/notices';
		$out['cache_minutes']  = isset( $input['cache_minutes'] ) ? max( 1, (int) $input['cache_minutes'] ) : 60;
		$out['default_status'] = isset( $input['default_status'] ) && in_array( $input['default_status'], array( 'ACTIVE', 'EXPIRED', 'AWARDED' ), true )
			? $input['default_status']
			: 'ACTIVE';
		$out['results_limit']  = isset( $input['results_limit'] ) ? max( 1, min( 50, (int) $input['results_limit'] ) ) : 10;

		// Tøm cache når innstillinger endres.
		BIMverdi_Doffin_API::clear_cache();

		return $out;
	}

	/**
	 * Last inn admin-assets.
	 *
	 * @param string $hook Aktiv admin-side.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, self::MENU_SLUG ) ) {
			return;
		}

		wp_enqueue_style(
			'bimverdi-doffin-admin',
			BIMVERDI_DOFFIN_URL . 'assets/css/admin.css',
			array(),
			BIMVERDI_DOFFIN_VERSION
		);

		wp_enqueue_script(
			'bimverdi-doffin-admin',
			BIMVERDI_DOFFIN_URL . 'assets/js/admin.js',
			array( 'jquery' ),
			BIMVERDI_DOFFIN_VERSION,
			true
		);
	}

	/**
	 * Vis CPV-administrasjonsside.
	 */
	public function render_cpv_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$groups   = BIMverdi_Doffin_CPV_Codes::get_grouped_codes();
		$selected = BIMverdi_Doffin_API::get_selected_cpv();
		$custom   = get_option( 'bimverdi_doffin_custom_cpv', '' );
		?>
		<div class="wrap bimverdi-doffin-wrap">
			<h1><?php esc_html_e( 'BAE anbudskunngjøringer – velg CPV-koder', 'bimverdi-doffin' ); ?>
				<span class="bimverdi-doffin-version" style="font-size:14px;color:#666;font-weight:normal;margin-left:8px;">v<?php echo esc_html( BIMVERDI_DOFFIN_VERSION ); ?></span>
			</h1>
			<p class="description">
				<?php
				esc_html_e(
					'Huk av CPV-kodene du vil overvåke. Disse brukes til å filtrere anbudsutlysninger fra Doffin.no før de vises på sidene dine via Gutenberg-blokken "Doffin anbudsliste".',
					'bimverdi-doffin'
				);
				?>
			</p>

			<?php settings_errors( 'bimverdi_doffin_cpv' ); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bimverdi_doffin_save_cpv" />
				<?php wp_nonce_field( 'bimverdi_doffin_save_cpv', 'bimverdi_doffin_nonce' ); ?>

				<p>
					<input type="search" id="bimverdi-cpv-filter" placeholder="<?php esc_attr_e( 'Filtrer koder…', 'bimverdi-doffin' ); ?>" class="regular-text" />
					<button type="button" class="button" id="bimverdi-select-all"><?php esc_html_e( 'Velg alle synlige', 'bimverdi-doffin' ); ?></button>
					<button type="button" class="button" id="bimverdi-deselect-all"><?php esc_html_e( 'Fjern alle synlige', 'bimverdi-doffin' ); ?></button>
					<button type="button" class="button" id="bimverdi-restore-defaults"><?php esc_html_e( 'Tilbakestill til standard', 'bimverdi-doffin' ); ?></button>
				</p>

				<?php foreach ( $groups as $division => $group ) : ?>
					<div class="bimverdi-cpv-group" data-division="<?php echo esc_attr( $division ); ?>">
						<h2>
							<?php
							printf(
								/* translators: 1: divisjonsnummer, 2: navn. */
								esc_html__( '%1$s – %2$s', 'bimverdi-doffin' ),
								esc_html( $division ),
								esc_html( $group['label'] )
							);
							?>
						</h2>
						<table class="widefat striped bimverdi-cpv-table">
							<thead>
								<tr>
									<th style="width:50px;">&nbsp;</th>
									<th style="width:120px;"><?php esc_html_e( 'CPV-kode', 'bimverdi-doffin' ); ?></th>
									<th><?php esc_html_e( 'Beskrivelse', 'bimverdi-doffin' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $group['codes'] as $code => $label ) : ?>
									<tr class="bimverdi-cpv-row" data-code="<?php echo esc_attr( $code ); ?>" data-label="<?php echo esc_attr( strtolower( $label ) ); ?>">
										<td>
											<input
												type="checkbox"
												name="cpv_codes[]"
												value="<?php echo esc_attr( $code ); ?>"
												<?php checked( in_array( (string) $code, $selected, true ) ); ?>
											/>
										</td>
										<td><code><?php echo esc_html( $code ); ?></code></td>
										<td><?php echo esc_html( $label ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endforeach; ?>

				<h2><?php esc_html_e( 'Egne CPV-koder', 'bimverdi-doffin' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Skriv inn ytterligere CPV-koder (8 siffer) adskilt med komma. Disse legges til de avhukede kodene over.', 'bimverdi-doffin' ); ?>
				</p>
				<p>
					<textarea name="custom_cpv" rows="3" cols="80" placeholder="44100000, 51500000"><?php echo esc_textarea( $custom ); ?></textarea>
				</p>

				<?php submit_button( __( 'Lagre valgte CPV-koder', 'bimverdi-doffin' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Vis innstillinger-side.
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = BIMverdi_Doffin_API::get_settings();
		?>
		<div class="wrap bimverdi-doffin-wrap">
			<h1><?php esc_html_e( 'BAE anbudskunngjøringer - Doffin – innstillinger', 'bimverdi-doffin' ); ?>
				<span class="bimverdi-doffin-version" style="font-size:14px;color:#666;font-weight:normal;margin-left:8px;">v<?php echo esc_html( BIMVERDI_DOFFIN_VERSION ); ?></span>
			</h1>

			<div class="notice notice-info inline">
				<p>
					<?php
					printf(
						wp_kses(
							/* translators: %s: link til Doffin developer portal. */
							__( 'For å bruke pluginen trenger du en gratis API-nøkkel. Registrer deg på <a href="%s" target="_blank" rel="noopener">Doffin Developer Portal</a>, opprett en subscription på "Public API" og lim inn nøkkelen under.', 'bimverdi-doffin' ),
							array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
						),
						'https://dof-notices-prod-api.developer.azure-api.net/'
					);
					?>
				</p>
			</div>

			<form method="post" action="options.php">
				<?php settings_fields( 'bimverdi_doffin_settings_group' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="bimverdi-api-key"><?php esc_html_e( 'Doffin API-nøkkel', 'bimverdi-doffin' ); ?></label>
						</th>
						<td>
							<input
								type="text"
								id="bimverdi-api-key"
								name="bimverdi_doffin_settings[api_key]"
								value="<?php echo esc_attr( $settings['api_key'] ); ?>"
								class="regular-text"
								autocomplete="off"
							/>
							<p class="description"><?php esc_html_e( 'Subscription Key fra Doffin Developer Portal.', 'bimverdi-doffin' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="bimverdi-api-base"><?php esc_html_e( 'API base-URL', 'bimverdi-doffin' ); ?></label>
						</th>
						<td>
							<input type="url" id="bimverdi-api-base" name="bimverdi_doffin_settings[api_base]" value="<?php echo esc_attr( isset( $settings['api_base'] ) ? $settings['api_base'] : '' ); ?>" class="regular-text" placeholder="https://api.doffin.no" />
							<p class="description"><?php esc_html_e( 'Gateway-URL fra Azure-portalen (uten avsluttende skraastrek).', 'bimverdi-doffin' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="bimverdi-endpoint-path"><?php esc_html_e( 'Endepunkt-sti', 'bimverdi-doffin' ); ?></label>
						</th>
						<td>
							<input type="text" id="bimverdi-endpoint-path" name="bimverdi_doffin_settings[endpoint_path]" value="<?php echo esc_attr( isset( $settings['endpoint_path'] ) ? $settings['endpoint_path'] : '' ); ?>" class="regular-text" placeholder="/public/v2/search" />
							<p class="description"><?php esc_html_e( 'Stien til soeke-endepunktet, f.eks. /public/v2/search.', 'bimverdi-doffin' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="bimverdi-cache-minutes"><?php esc_html_e( 'Cache (minutter)', 'bimverdi-doffin' ); ?></label>
						</th>
						<td>
							<input
								type="number"
								id="bimverdi-cache-minutes"
								name="bimverdi_doffin_settings[cache_minutes]"
								value="<?php echo esc_attr( $settings['cache_minutes'] ); ?>"
								min="1"
								max="1440"
							/>
							<p class="description"><?php esc_html_e( 'Hvor lenge resultater fra Doffin caches lokalt før et nytt API-kall gjøres.', 'bimverdi-doffin' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="bimverdi-default-status"><?php esc_html_e( 'Standard status', 'bimverdi-doffin' ); ?></label>
						</th>
						<td>
							<select id="bimverdi-default-status" name="bimverdi_doffin_settings[default_status]">
								<option value="ACTIVE" <?php selected( $settings['default_status'], 'ACTIVE' ); ?>><?php esc_html_e( 'Aktive (åpne for tilbud)', 'bimverdi-doffin' ); ?></option>
								<option value="EXPIRED" <?php selected( $settings['default_status'], 'EXPIRED' ); ?>><?php esc_html_e( 'Utløpte', 'bimverdi-doffin' ); ?></option>
								<option value="AWARDED" <?php selected( $settings['default_status'], 'AWARDED' ); ?>><?php esc_html_e( 'Tildelt', 'bimverdi-doffin' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="bimverdi-results-limit"><?php esc_html_e( 'Standard antall treff', 'bimverdi-doffin' ); ?></label>
						</th>
						<td>
							<input
								type="number"
								id="bimverdi-results-limit"
								name="bimverdi_doffin_settings[results_limit]"
								value="<?php echo esc_attr( $settings['results_limit'] ); ?>"
								min="1"
								max="50"
							/>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Cache', 'bimverdi-doffin' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bimverdi_doffin_clear_cache" />
				<?php wp_nonce_field( 'bimverdi_doffin_clear_cache', 'bimverdi_doffin_nonce' ); ?>
				<?php submit_button( __( 'Tøm cache nå', 'bimverdi-doffin' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Test-side som gjør et live-kall mot API og viser resultatet.
	 */
	public function render_test_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		echo '<div class="wrap bimverdi-doffin-wrap"><h1>' . esc_html__( 'Test API-kall', 'bimverdi-doffin' ) . '</h1>';

		$selected = BIMverdi_Doffin_API::get_selected_cpv();
		if ( empty( $selected ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Ingen CPV-koder valgt – velg minst én under "CPV-koder" først.', 'bimverdi-doffin' ) . '</p></div>';
		} else {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: %s: kommaseparert liste over CPV-koder. */
					__( 'Søker etter aktive anbud med CPV-koder: %s', 'bimverdi-doffin' ),
					implode( ', ', $selected )
				)
			) . '</p>';
		}

		$result = BIMverdi_Doffin_API::search( array( 'per_page' => 5 ) );

		if ( is_wp_error( $result ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $result->get_error_message() ) . '</p></div>';
		} elseif ( empty( $result['hits'] ) ) {
			echo '<p>' . esc_html__( 'Ingen treff returnert. Verifiser API-nøkkel og CPV-utvalg.', 'bimverdi-doffin' ) . '</p>';
		} else {
			echo '<p><strong>' . esc_html(
				sprintf(
					/* translators: %d: antall treff. */
					_n( '%d treff funnet (viser opptil 5):', '%d treff funnet (viser opptil 5):', (int) $result['total'], 'bimverdi-doffin' ),
					(int) $result['total']
				)
			) . '</strong></p>';
			echo '<ol>';
			foreach ( $result['hits'] as $hit ) {
				echo '<li><a href="' . esc_url( $hit['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $hit['title'] ) . '</a>';
				if ( $hit['buyer'] ) {
					echo ' – <em>' . esc_html( $hit['buyer'] ) . '</em>';
				}
				if ( $hit['deadline'] ) {
					echo ' – ' . esc_html__( 'frist:', 'bimverdi-doffin' ) . ' ' . esc_html( $hit['deadline'] );
				}
				echo '</li>';
			}
			echo '</ol>';
		}

		echo '</div>';
	}

	/**
	 * Lagre valgte CPV-koder.
	 */
	public function handle_save_cpv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bimverdi-doffin' ) );
		}
		check_admin_referer( 'bimverdi_doffin_save_cpv', 'bimverdi_doffin_nonce' );

		$selected = array();
		if ( isset( $_POST['cpv_codes'] ) && is_array( $_POST['cpv_codes'] ) ) {
			foreach ( wp_unslash( $_POST['cpv_codes'] ) as $code ) {
				$code = preg_replace( '/[^0-9]/', '', (string) $code );
				if ( 8 === strlen( $code ) ) {
					$selected[] = $code;
				}
			}
		}

		$custom_raw = isset( $_POST['custom_cpv'] ) ? sanitize_textarea_field( wp_unslash( $_POST['custom_cpv'] ) ) : '';
		if ( $custom_raw ) {
			$parts = preg_split( '/[\s,;]+/', $custom_raw );
			foreach ( $parts as $code ) {
				$code = preg_replace( '/[^0-9]/', '', (string) $code );
				if ( 8 === strlen( $code ) ) {
					$selected[] = $code;
				}
			}
		}

		$selected = array_values( array_unique( $selected ) );

		update_option( 'bimverdi_doffin_selected_cpv', $selected );
		update_option( 'bimverdi_doffin_custom_cpv', $custom_raw );

		BIMverdi_Doffin_API::clear_cache();

		add_settings_error(
			'bimverdi_doffin_cpv',
			'bimverdi_doffin_saved',
			sprintf(
				/* translators: %d: antall lagrede koder. */
				__( '%d CPV-koder lagret. Cache er tømt.', 'bimverdi-doffin' ),
				count( $selected )
			),
			'updated'
		);

		set_transient( 'settings_errors', get_settings_errors(), 30 );

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'settings-updated' => 'true' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Tøm cache manuelt.
	 */
	public function handle_clear_cache() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Du har ikke tilgang.', 'bimverdi-doffin' ) );
		}
		check_admin_referer( 'bimverdi_doffin_clear_cache', 'bimverdi_doffin_nonce' );

		BIMverdi_Doffin_API::clear_cache();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'          => self::MENU_SLUG . '-settings',
					'cache-cleared' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}