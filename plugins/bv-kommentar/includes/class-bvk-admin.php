<?php
defined( 'ABSPATH' ) || exit;

/**
 * Innstillinger → BV-kommentar: innstillinger og oversikt over siste tråder.
 */
class BVK_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( BVK_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=bv-kommentar' ) ) . '">Innstillinger</a>' );
		return $links;
	}

	public static function menu() {
		add_options_page( 'BV-kommentar', 'BV-kommentar', 'manage_options', 'bv-kommentar', array( __CLASS__, 'page' ) );
	}

	public static function register() {
		register_setting(
			'bvk',
			BVK_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'BVK_Settings', 'sanitize' ),
				'default'           => BVK_Settings::defaults(),
			)
		);
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s      = BVK_Settings::get();
		$o      = BVK_Settings::OPTION;
		$types  = get_post_types( array( 'public' => true ), 'objects' );
		$filter = isset( $_GET['bvk_status'] ) ? sanitize_key( wp_unslash( $_GET['bvk_status'] ) ) : 'open'; // phpcs:ignore WordPress.Security.NonceVerification
		$rows   = BVK_DB::latest_threads( 'all' === $filter ? '' : $filter, 200 );
		$base   = admin_url( 'options-general.php?page=bv-kommentar' );
		?>
		<div class="wrap">
			<h1>BV-kommentar <small style="font-weight:normal;color:#666">v<?php echo esc_html( BVK_VERSION ); ?></small></h1>
			<p>Innloggede brukere som er koblet til et foretak, kan markere tekst på publiserte sider og legge inn kommentarer. Andre ser bare at det er kommentert, ikke hva.</p>

			<h2>Kommentartråder</h2>
			<p>
				<?php
				foreach ( array(
					'open'     => 'Åpne',
					'resolved' => 'Løste',
					'all'      => 'Alle',
				) as $k => $label ) {
					printf(
						'<a href="%s" class="button%s" style="margin-right:4px">%s</a>',
						esc_url( add_query_arg( 'bvk_status', $k, $base ) ),
						$filter === $k ? ' button-primary' : '',
						esc_html( $label )
					);
				}
				?>
			</p>
			<table class="widefat striped">
				<thead><tr><th>Side</th><th>Markert tekst</th><th>Kommentar</th><th>Av</th><th>Svar</th><th>Status</th><th>Dato</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="7">Ingen tråder.</td></tr>
				<?php endif; ?>
				<?php
				foreach ( $rows as $r ) :
					$post = get_post( $r->post_id );
					$user = get_userdata( (int) $r->user_id );
					?>
					<tr>
						<td>
							<?php if ( $post ) : ?>
								<a href="<?php echo esc_url( get_permalink( $post ) . '#bvk-' . (int) $r->id ); ?>" target="_blank"><?php echo esc_html( get_the_title( $post ) ); ?></a>
							<?php else : ?>
								(slettet)
							<?php endif; ?>
						</td>
						<td><em>«<?php echo esc_html( wp_trim_words( $r->quote, 14, '…' ) ); ?>»</em></td>
						<td><?php echo esc_html( wp_trim_words( $r->body, 24, '…' ) ); ?></td>
						<td><?php echo esc_html( $user ? $user->display_name : 'Slettet bruker' ); ?></td>
						<td><?php echo (int) $r->reply_count; ?></td>
						<td><?php echo 'resolved' === $r->status ? 'Løst' : 'Åpen'; ?></td>
						<td><?php echo esc_html( get_date_from_gmt( $r->last_reply ? $r->last_reply : $r->created_at, 'd.m.Y H:i' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2 style="margin-top:2em">Innstillinger</h2>
			<form method="post" action="options.php">
				<?php settings_fields( 'bvk' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Innholdstyper</th>
						<td>
							<?php foreach ( $types as $pt ) : ?>
								<label style="display:inline-block;margin-right:14px">
									<input type="checkbox" name="<?php echo esc_attr( $o ); ?>[post_types][]" value="<?php echo esc_attr( $pt->name ); ?>" <?php checked( in_array( $pt->name, $s['post_types'], true ) ); ?>>
									<?php echo esc_html( $pt->labels->singular_name ); ?> <code><?php echo esc_html( $pt->name ); ?></code>
								</label>
							<?php endforeach; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bvk-cap">Hvem kan kommentere</label></th>
						<td>
							<input id="bvk-cap" type="text" class="regular-text" name="<?php echo esc_attr( $o ); ?>[capability]" value="<?php echo esc_attr( $s['capability'] ); ?>">
							<p class="description">WordPress-rettighet. <code>read</code> = alle innloggede. <code>edit_posts</code> = forfattere og opp. Egne roller kan også få en egen rettighet, f.eks. <code>bvk_comment</code>.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Krev foretak</th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[require_company]" value="1" <?php checked( $s['require_company'] ); ?>> Brukeren må være koblet til et foretak for å se og skrive kommentarer (gratisforetak teller)</label>
							<br><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[mention_no_company]" value="1" <?php checked( $s['mention_no_company'] ); ?>> Brukere uten foretak kan @-nevnes. De får e-post med beskjed om å koble seg til et foretak, og sendes tilbake til avsnittet etterpå.</label>
							<p class="description"><?php echo function_exists( 'bimverdi_user_has_company' ) ? 'Bruker bimverdi_user_has_company() fra BIM Verdi.' : '<strong>bimverdi_user_has_company() finnes ikke på dette nettstedet.</strong> Sjekker brukerfeltet bimverdi_company_id i stedet.'; // phpcs:ignore ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">Uten tilgang</th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[show_teaser]" value="1" <?php checked( $s['show_teaser'] ); ?>> Vis alle at det er lagt inn kommentarer (markert tekst og antall), med beskjed om å logge inn og koble seg til et foretak</label>
							<p class="description">Innholdet i kommentarene og hvem som skrev dem vises aldri. Gjelder bare når synligheten er «alle».</p>
							<p><label>Lenke for å koble til foretak<br><input type="url" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[connect_url]" value="<?php echo esc_attr( $s['connect_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/min-side/foretak/' ) ); ?>"></label></p>
							<p><label>Lenke for å registrere seg<br><input type="url" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[register_url]" value="<?php echo esc_attr( $s['register_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/registrer/' ) ); ?>"></label></p>
						</td>
					</tr>
					<tr>
						<th scope="row">Synlighet</th>
						<td>
							<label><input type="radio" name="<?php echo esc_attr( $o ); ?>[visibility]" value="all" <?php checked( $s['visibility'], 'all' ); ?>> Alle som kan kommentere, ser alle tråder</label><br>
							<label><input type="radio" name="<?php echo esc_attr( $o ); ?>[visibility]" value="own" <?php checked( $s['visibility'], 'own' ); ?>> Hver bruker ser bare egne tråder (redaktører ser alle)</label>
						</td>
					</tr>
					<tr>
						<th scope="row">E-postvarsler</th>
						<td>
							<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[notify_author]" value="1" <?php checked( $s['notify_author'] ); ?>> Varsle forfatteren av siden ved ny kommentar</label><br>
							<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[notify_thread]" value="1" <?php checked( $s['notify_thread'] ); ?>> Varsle dem som har skrevet i tråden ved nytt svar</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bvk-root">Innholdsområde (CSS-selektor), standard</label></th>
						<td>
							<input id="bvk-root" type="text" class="regular-text code" name="<?php echo esc_attr( $o ); ?>[root_selector]" value="<?php echo esc_attr( $s['root_selector'] ); ?>" placeholder=".entry-content">
							<p class="description">Tom = automatisk (<code>.entry-content</code>, <code>.wp-block-post-content</code>, <code>article</code>, <code>main</code>). Elementer med attributtet <code>data-bvk-ignore</code> kan ikke markeres.</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bvk-roots">Innholdsområde per innholdstype</label></th>
						<td>
							<?php
							$bvk_lines = array();
							foreach ( (array) $s['root_selectors'] as $pt => $sel ) {
								$bvk_lines[] = $pt . ' = ' . $sel;
							}
							?>
							<textarea id="bvk-roots" class="large-text code" rows="5" name="<?php echo esc_attr( $o ); ?>[root_selectors]"><?php echo esc_textarea( implode( "\n", $bvk_lines ) ); ?></textarea>
							<p class="description">Én linje per innholdstype: <code>innholdstype = CSS-selektor</code>. Overstyrer feltet over for den typen. Standard for bimverdi-theme: hovedkolonnen <code>.lg\:col-span-2</code> (verktøy, kunnskapskilder) og <code>.md\:col-span-2</code> (arrangementer), slik at sidekolonnen ikke kan markeres.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Avinstallering</th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[delete_on_uninstall]" value="1" <?php checked( $s['delete_on_uninstall'] ); ?>> Slett alle kommentarer og innstillinger når pluginen slettes</label></td>
					</tr>
				</table>
				<?php submit_button( 'Lagre innstillinger' ); ?>
			</form>
		</div>
		<?php
	}
}
