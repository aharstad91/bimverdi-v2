<?php
/**
 * Brukerprofil-felt: per-bruker valg av fylker som Doffin-feeden skal filtreres til.
 *
 * Verdiene lagres som user_meta `bimverdi_doffin_fylker` - array av NUTS-koder.
 *
 * @package BIMverdi_Doffin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class BIMverdi_Doffin_User_Profile {

	const FIELD_NAME = 'bimverdi_doffin_fylker';

	public static function init() {
		add_action( 'show_user_profile',        array( __CLASS__, 'render_fields' ) );
		add_action( 'edit_user_profile',        array( __CLASS__, 'render_fields' ) );
		add_action( 'personal_options_update',  array( __CLASS__, 'save_fields' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'save_fields' ) );
	}

	public static function render_fields( $user ) {
		if ( ! ( $user instanceof WP_User ) ) {
			return;
		}
		$fylker   = bimverdi_doffin_fylker();
		$selected = self::get_user_fylker( $user->ID );
		?>
		<h2><?php esc_html_e( 'Doffin-feed (BIMverdi)', 'bimverdi-doffin' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th>
					<label><?php esc_html_e( 'Mine fylker', 'bimverdi-doffin' ); ?></label>
				</th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Mine fylker', 'bimverdi-doffin' ); ?></legend>
						<?php wp_nonce_field( 'bimverdi_doffin_profile_' . $user->ID, '_bvd_profile_nonce' ); ?>
						<?php foreach ( $fylker as $code => $label ) : ?>
							<label style="display:inline-block;min-width:230px;margin:0 8px 4px 0">
								<input type="checkbox"
									   name="<?php echo esc_attr( self::FIELD_NAME ); ?>[]"
									   value="<?php echo esc_attr( $code ); ?>"
									   <?php checked( in_array( $code, $selected, true ) ); ?> />
								<?php echo esc_html( $label ); ?>
								<small style="color:#666"><code><?php echo esc_html( $code ); ?></code></small>
							</label>
						<?php endforeach; ?>
						<p class="description">
							<?php esc_html_e( 'Anbudsutlysninger vil bli filtrert til fylkene du krysser av. Tomt utvalg = alle fylker.', 'bimverdi-doffin' ); ?>
						</p>
					</fieldset>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function save_fields( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( empty( $_POST['_bvd_profile_nonce'] ) ||
		     ! wp_verify_nonce(
			     sanitize_text_field( wp_unslash( $_POST['_bvd_profile_nonce'] ) ),
			     'bimverdi_doffin_profile_' . $user_id
		     )
		) {
			return;
		}

		$valid = array_keys( bimverdi_doffin_fylker() );
		$raw   = isset( $_POST[ self::FIELD_NAME ] ) && is_array( $_POST[ self::FIELD_NAME ] )
			? array_map( 'sanitize_text_field', wp_unslash( $_POST[ self::FIELD_NAME ] ) )
			: array();

		$clean = array_values( array_intersect( $raw, $valid ) );
		update_user_meta( $user_id, BIMVERDI_DOFFIN_USERMETA_FYLKER, $clean );
	}

	public static function get_user_fylker( $user_id = 0 ) {
		if ( ! $user_id ) {
			$user_id = get_current_user_id();
		}
		if ( ! $user_id ) {
			return array();
		}
		$valid    = array_keys( bimverdi_doffin_fylker() );
		$selected = (array) get_user_meta( $user_id, BIMVERDI_DOFFIN_USERMETA_FYLKER, true );
		return array_values( array_intersect( $selected, $valid ) );
	}
}
