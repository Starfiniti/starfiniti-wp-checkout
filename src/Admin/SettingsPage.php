<?php
/**
 * WooCommerce > Starfiniti Checkout: the mode and the few settings.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout\Admin;

use Starfiniti\Checkout\Guard;
use Starfiniti\Checkout\Mode;
use Starfiniti\Checkout\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SettingsPage {

	private const SLUG = 'sfco';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_post_sfco_save', array( $this, 'save' ) );
		add_action( 'admin_post_sfco_reset', array( $this, 'reset' ) );
	}

	public function menu(): void {
		add_submenu_page( 'woocommerce', 'Starfiniti Checkout', 'Starfiniti Checkout', 'manage_woocommerce', self::SLUG, array( $this, 'render' ) );
	}

	public function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'starfiniti-checkout' ), 403 );
		}

		check_admin_referer( 'sfco_save' );

		Settings::save(
			array(
				'mode'         => isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'off',
				'accent'       => isset( $_POST['accent'] ) ? sanitize_text_field( wp_unslash( $_POST['accent'] ) ) : '',
				'logo'         => isset( $_POST['logo'] ) ? absint( wp_unslash( $_POST['logo'] ) ) : 0,
				'company'      => isset( $_POST['company'] ),
				'company_only' => isset( $_POST['company_only'] ),
				'vat_key'      => isset( $_POST['vat_key'] ) ? sanitize_key( wp_unslash( $_POST['vat_key'] ) ) : '',
				'vat_required' => isset( $_POST['vat_required'] ),
			)
		);

		wp_safe_redirect( add_query_arg( 'updated', '1', self::url() ) );
		exit;
	}

	public function reset(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'starfiniti-checkout' ), 403 );
		}

		check_admin_referer( 'sfco_reset' );
		Guard::reset();

		wp_safe_redirect( self::url() );
		exit;
	}

	public function render(): void {
		$settings = Settings::get();
		$guard    = Guard::state();
		$modes    = array(
			'off'     => __( 'Off: the store uses its own checkout page', 'starfiniti-checkout' ),
			'preview' => __( 'Preview: only for a browser that opened the preview link', 'starfiniti-checkout' ),
			'on'      => __( 'On: for every visitor', 'starfiniti-checkout' ),
		);
		?>
		<div class="wrap">
			<h1>Starfiniti Checkout</h1>

			<?php if ( isset( $_GET['updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'Settings saved.', 'starfiniti-checkout' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $guard['tripped'] ) : ?>
			<div class="notice notice-error">
				<p><strong><?php esc_html_e( 'This checkout stands aside after repeated errors. The store sells through its own checkout page.', 'starfiniti-checkout' ); ?></strong></p>
				<p><code><?php echo esc_html( $guard['last'] ); ?></code></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="sfco_reset">
					<?php wp_nonce_field( 'sfco_reset' ); ?>
					<p><button class="button"><?php esc_html_e( 'Switch it back on', 'starfiniti-checkout' ); ?></button></p>
				</form>
			</div>
			<?php elseif ( '' !== $guard['last'] ) : ?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'Last caught error:', 'starfiniti-checkout' ); ?> <code><?php echo esc_html( $guard['last'] ); ?></code></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="sfco_save">
				<?php wp_nonce_field( 'sfco_save' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Mode', 'starfiniti-checkout' ); ?></th>
						<td>
							<fieldset>
								<?php foreach ( $modes as $value => $label ) : ?>
								<label><input type="radio" name="mode" value="<?php echo esc_attr( $value ); ?>" <?php checked( $settings['mode'], $value ); ?>> <?php echo esc_html( $label ); ?></label><br>
								<?php endforeach; ?>
							</fieldset>
							<?php if ( 'preview' === $settings['mode'] ) : ?>
							<p class="description"><a href="<?php echo esc_url( add_query_arg( Mode::PARAM, '1', wc_get_checkout_url() ) ); ?>" target="_blank"><?php esc_html_e( 'Open the preview (put a product in the cart first)', 'starfiniti-checkout' ); ?></a></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sfco-accent"><?php esc_html_e( 'Colour of the button', 'starfiniti-checkout' ); ?></label></th>
						<td>
							<input type="text" id="sfco-accent" name="accent" value="<?php echo esc_attr( $settings['accent'] ); ?>" placeholder="#1a1a1a" class="regular-text" maxlength="7">
							<p class="description"><?php esc_html_e( 'Empty: the brand colour of the page builder or the theme.', 'starfiniti-checkout' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sfco-logo"><?php esc_html_e( 'Logo (ID of a picture in the media library)', 'starfiniti-checkout' ); ?></label></th>
						<td>
							<input type="number" id="sfco-logo" name="logo" value="<?php echo esc_attr( (string) $settings['logo'] ); ?>" min="0" class="small-text">
							<p class="description"><?php esc_html_e( '0: the logo of the site, or its name.', 'starfiniti-checkout' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Invoice to a company', 'starfiniti-checkout' ); ?></th>
						<td>
							<label><input type="checkbox" name="company" <?php checked( $settings['company'] ); ?>> <?php esc_html_e( 'Offer the checkbox with the company name and the VAT number', 'starfiniti-checkout' ); ?></label><br>
							<label><input type="checkbox" name="vat_required" <?php checked( $settings['vat_required'] ); ?>> <?php esc_html_e( 'The VAT number is required when the checkbox is ticked', 'starfiniti-checkout' ); ?></label><br>
							<label><input type="checkbox" name="company_only" <?php checked( $settings['company_only'] ); ?>> <?php esc_html_e( 'Companies only: no checkbox, the company name and the VAT number are always asked for', 'starfiniti-checkout' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sfco-vat-key"><?php esc_html_e( 'Name of the VAT field', 'starfiniti-checkout' ); ?></label></th>
						<td>
							<input type="text" id="sfco-vat-key" name="vat_key" value="<?php echo esc_attr( $settings['vat_key'] ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'Keep the name the store used before, so invoices and e-mails find the number in the order.', 'starfiniti-checkout' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	private static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}
}
