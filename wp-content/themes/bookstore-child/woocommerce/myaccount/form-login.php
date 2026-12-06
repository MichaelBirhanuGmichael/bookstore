<?php
/**
 * Sign in / Create account: one card at a time (like most bookshops), not side by side.
 * Overrides woocommerce/myaccount/form-login.php. Keep the hooks and nonces: payment and security plugins rely on them.
 */
defined( 'ABSPATH' ) || exit;

$register = isset( $_GET['action'] ) && 'register' === $_GET['action'] && 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ); // phpcs:ignore WordPress.Security.NonceVerification
// A failed registration posts back to this URL, so ?action=register is kept and the register card re-renders.
$login_url    = wc_get_page_permalink( 'myaccount' );
$register_url = add_query_arg( 'action', 'register', $login_url );
if ( ! empty( $_GET['redirect_to'] ) ) { $register_url = add_query_arg( 'redirect_to', $_GET['redirect_to'], $register_url ); } // phpcs:ignore
$posted_email = isset( $_POST['email'] ) ? wp_unslash( $_POST['email'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
$redirect_to = isset( $_GET['redirect_to'] ) ? wp_validate_redirect( rawurldecode( wp_unslash( $_GET['redirect_to'] ) ), '' ) : ( isset( $_POST['redirect'] ) ? wp_validate_redirect( wp_unslash( $_POST['redirect'] ), '' ) : '' ); // phpcs:ignore
$posted_login = isset( $_POST['username'] ) ? wp_unslash( $_POST['username'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

do_action( 'woocommerce_before_customer_login_form' ); ?>

<div class="bs-auth">
<?php if ( ! $register ) : ?>
	<h2 class="bs-auth-title"><?php esc_html_e( 'Sign in', 'bookstore' ); ?></h2>
	<div class="bs-auth-card">
		<form class="woocommerce-form woocommerce-form-login login" method="post" novalidate>
			<?php do_action( 'woocommerce_login_form_start' ); ?>
			<p class="woocommerce-form-row form-row">
				<label for="username"><?php esc_html_e( 'Email', 'bookstore' ); ?></label>
				<input type="text" class="woocommerce-Input input-text" name="username" id="username" autocomplete="username" value="<?php echo esc_attr( $posted_login ); ?>" required />
			</p>
			<p class="woocommerce-form-row form-row">
				<label for="password"><?php esc_html_e( 'Password', 'bookstore' ); ?></label>
				<input class="woocommerce-Input input-text" type="password" name="password" id="password" autocomplete="current-password" required />
			</p>
			<?php do_action( 'woocommerce_login_form' ); ?>
			<p class="form-row bs-remember">
				<label class="woocommerce-form__label woocommerce-form__label-for-checkbox woocommerce-form-login__rememberme">
					<input class="woocommerce-form__input woocommerce-form__input-checkbox" name="rememberme" type="checkbox" id="rememberme" value="forever" checked /> <span><?php esc_html_e( 'Remember me', 'bookstore' ); ?></span>
				</label>
			</p>
			<p class="form-row">
				<?php wp_nonce_field( 'woocommerce-login', 'woocommerce-login-nonce' ); ?>
				<input type="hidden" name="redirect" value="<?php echo esc_attr( $redirect_to ); ?>" />
$				<button type="submit" class="woocommerce-button button woocommerce-form-login__submit" name="login" value="<?php esc_attr_e( 'Log in', 'woocommerce' ); ?>"><?php esc_html_e( 'Sign in', 'bookstore' ); ?></button>
			</p>
			<p class="bs-auth-links">
				<?php if ( 'yes' === get_option( 'woocommerce_enable_myaccount_registration' ) ) : ?><?php esc_html_e( 'New here?', 'bookstore' ); ?> <a href="<?php echo esc_url( $register_url ); ?>"><?php esc_html_e( 'Create a new account', 'bookstore' ); ?></a> <span aria-hidden="true">|</span> <?php endif; ?>
				<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Forgot password?', 'bookstore' ); ?></a>
			</p>
			<?php do_action( 'woocommerce_login_form_end' ); ?>
		</form>
	</div>

<?php else : ?>
	<h2 class="bs-auth-title"><?php esc_html_e( 'Create your account', 'bookstore' ); ?></h2>
	<div class="bs-auth-card">
		<form method="post" class="woocommerce-form woocommerce-form-register register" <?php do_action( 'woocommerce_register_form_tag' ); ?> novalidate>
			<?php do_action( 'woocommerce_register_form_start' ); ?>
			<?php if ( 'no' === get_option( 'woocommerce_registration_generate_username' ) ) : ?>
			<p class="woocommerce-form-row form-row">
				<label for="reg_username"><?php esc_html_e( 'Username', 'bookstore' ); ?></label>
				<input type="text" class="woocommerce-Input input-text" name="username" id="reg_username" autocomplete="username" value="<?php echo esc_attr( $posted_login ); ?>" required />
			</p>
			<?php endif; ?>
			<p class="woocommerce-form-row form-row">
				<label for="reg_email"><?php esc_html_e( 'Email', 'bookstore' ); ?></label>
				<input type="email" class="woocommerce-Input input-text" name="email" id="reg_email" autocomplete="email" value="<?php echo esc_attr( $posted_email ); ?>" required />
			</p>
			<?php if ( 'no' === get_option( 'woocommerce_registration_generate_password' ) ) : ?>
			<p class="woocommerce-form-row form-row">
				<label for="reg_password"><?php esc_html_e( 'Password', 'bookstore' ); ?></label>
				<input type="password" class="woocommerce-Input input-text" name="password" id="reg_password" autocomplete="new-password" required />
			</p>
			<p class="woocommerce-form-row form-row">
				<label for="reg_password2"><?php esc_html_e( 'Password confirmation', 'bookstore' ); ?></label>
				<input type="password" class="woocommerce-Input input-text" name="password_confirm" id="reg_password2" autocomplete="new-password" required />
			</p>
			<?php endif; ?>
			<?php do_action( 'woocommerce_register_form' ); ?>
			<p class="form-row">
				<?php wp_nonce_field( 'woocommerce-register', 'woocommerce-register-nonce' ); ?>
				<input type="hidden" name="redirect" value="<?php echo esc_attr( $redirect_to ); ?>" />
$				<button type="submit" class="woocommerce-Button woocommerce-button button woocommerce-form-register__submit" name="register" value="<?php esc_attr_e( 'Register', 'woocommerce' ); ?>"><?php esc_html_e( 'Create account', 'bookstore' ); ?></button>
			</p>
			<p class="bs-auth-links"><?php esc_html_e( 'Already have an account?', 'bookstore' ); ?> <a href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Sign in', 'bookstore' ); ?></a></p>
			<?php do_action( 'woocommerce_register_form_end' ); ?>
		</form>
	</div>
<?php endif; ?>
</div>

<?php do_action( 'woocommerce_after_customer_login_form' );
