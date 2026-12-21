<?php
/**
 * Standalone Store Manager login screen.
 *
 * @var string $error
 * @var string $redirect_to
 */

defined( 'ABSPATH' ) || exit;

wp_enqueue_style( 'scfwc-login', SCFWC_URL . 'assets/css/login.css', array(), SCFWC_VERSION );
wp_enqueue_script( 'scfwc-login', SCFWC_URL . 'assets/js/login.js', array(), SCFWC_VERSION, true );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="robots" content="noindex,nofollow">
	<title><?php esc_html_e( 'Store Manager Login — Store Console', 'store-console-for-woocommerce' ); ?></title>
	<?php wp_head(); ?>
</head>
<body class="scfwc-login-page">
	<main class="scfwc-login-shell">
		<section class="scfwc-login-brand" aria-label="Store Console for WooCommerce">
			<div class="scfwc-login-brand-inner">
				<div class="scfwc-brand-mark" aria-hidden="true">
					<svg viewBox="0 0 64 44" xmlns="http://www.w3.org/2000/svg">
                        <rect x="4" y="5" width="56" height="34" rx="6" fill="#01411c" stroke="#ffffff" stroke-width="2"/>
                        <path d="m17 16 8 6-8 6" fill="none" stroke="#ffffff" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M31 29h16" stroke="#f5c95d" stroke-width="3.5" stroke-linecap="round"/>
                    </svg>
				</div>
				<p class="scfwc-brand-name"><strong>Store</strong><span>Console</span></p>
				<h1><?php esc_html_e( 'Run Your Store, All in One Place', 'store-console-for-woocommerce' ); ?></h1>
				<p><?php esc_html_e( 'Manage products, orders, customers, inventory, and performance with ease.', 'store-console-for-woocommerce' ); ?></p>
				<ul>
					<li><?php esc_html_e( 'WooCommerce-powered data', 'store-console-for-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Capability-based access', 'store-console-for-woocommerce' ); ?></li>
					<li><?php esc_html_e( 'Independent frontend dashboard', 'store-console-for-woocommerce' ); ?></li>
				</ul>
			</div>
		</section>

		<section class="scfwc-login-panel">
			<div class="scfwc-login-card">
				<div class="scfwc-login-heading">
					<span><?php esc_html_e( 'AUTHORIZED STAFF', 'store-console-for-woocommerce' ); ?></span>
					<h2><?php esc_html_e( 'Sign in to Store Manager', 'store-console-for-woocommerce' ); ?></h2>
					<p><?php esc_html_e( 'Use the account provided by your store administrator.', 'store-console-for-woocommerce' ); ?></p>
				</div>

				<?php if ( $error ) : ?>
					<div class="scfwc-login-alert" role="alert">
						<?php echo esc_html( $error ); ?>
					</div>
				<?php endif; ?>

				<form method="post" action="<?php echo esc_url( SCFWC_Utils::login_url() ); ?>" class="scfwc-login-form" novalidate>
					<?php wp_nonce_field( 'scfwc_login', 'scfwc_login_nonce' ); ?>
					<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect_to ); ?>">

					<label for="scfwc-login-identity"><?php esc_html_e( 'Email or username', 'store-console-for-woocommerce' ); ?></label>
					<input id="scfwc-login-identity" name="log" type="text" autocomplete="username" required autofocus>

					<label for="scfwc-login-password"><?php esc_html_e( 'Password', 'store-console-for-woocommerce' ); ?></label>
					<div class="scfwc-password-wrap">
						<input id="scfwc-login-password" name="pwd" type="password" autocomplete="current-password" required>
						<button type="button" class="scfwc-password-toggle" aria-label="<?php esc_attr_e( 'Show password', 'store-console-for-woocommerce' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z"></path><circle cx="12" cy="12" r="3"></circle></svg>
						</button>
					</div>

					<div class="scfwc-login-options">
						<label class="scfwc-remember"><input type="checkbox" name="rememberme" value="forever"><span><?php esc_html_e( 'Keep me signed in', 'store-console-for-woocommerce' ); ?></span></label>
						<a href="<?php echo esc_url( wp_lostpassword_url( SCFWC_Utils::login_url() ) ); ?>"><?php esc_html_e( 'Forgot password?', 'store-console-for-woocommerce' ); ?></a>
					</div>

					<button class="scfwc-login-submit" type="submit">
						<?php esc_html_e( 'Sign In', 'store-console-for-woocommerce' ); ?>
						<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"></path><path d="m13 6 6 6-6 6"></path></svg>
					</button>
				</form>

				<p class="scfwc-login-footnote"><?php esc_html_e( 'Sign in to access your daily store operations and management dashboard.', 'store-console-for-woocommerce' ); ?></p>
			</div>
		</section>
	</main>
	<?php wp_footer(); ?>
</body>
</html>
