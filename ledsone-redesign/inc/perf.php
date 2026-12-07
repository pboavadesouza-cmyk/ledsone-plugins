<?php
/**
 * Desenvolvido por Paulo Sergio
 * pboavadesouza@gmail.com
 */

defined( 'ABSPATH' ) || exit;

function lo_rd_perf_on() {
	static $on = null;
	if ( null !== $on ) {
		return $on;
	}
	if ( is_admin() || ! function_exists( 'is_cart' ) || ! did_action( 'wp' ) ) {
		return false;
	}
	if ( ! lo_rd_active() ) {
		return $on = false;
	}
	$admin = current_user_can( 'manage_options' );
	if ( $admin && isset( $_GET['lo_perf'] ) ) {
		return $on = '1' === $_GET['lo_perf'];
	}
	if ( '1' === get_option( 'lo_rd_perf_live', '0' ) ) {
		return $on = true;
	}
	return $on = $admin;
}

function lo_rd_perf_fora() {
	static $fora = null;
	if ( null !== $fora ) {
		return $fora;
	}
	$vazio = array( 'js' => array(), 'css' => array() );
	if ( ! did_action( 'wp' ) ) {
		return $vazio;
	}
	$fora = $vazio;
	if ( ! lo_rd_perf_on() ) {
		return $fora;
	}
	$final   = is_cart() || is_checkout() || is_account_page();
	$produto = is_product();
	$inicio  = is_front_page();
	$vitrine = ! $final && ( $inicio || is_shop() || is_product_taxonomy() || is_search() );

	if ( ! $final ) {
		$fora['js'][]  = 'woo-asaas-store';
		$fora['css'][] = 'woo-asaas-store';
	}
	if ( $vitrine ) {
		$fora['js']  = array_merge( $fora['js'], array(
			'local-pickup-for-woocommerce',
			'infixs-correios-automatico-front',
			'infixs-correios-automatico-autofill-address',
			'wc_shipping_simulator_form',
			'martfury-product-bought-together',
		) );
		$fora['css'] = array_merge( $fora['css'], array(
			'dslpfw-jquery-ui',
			'dslpfw-datepicker',
			'dslpfw-blocks',
			'jquery-ui',
			'local-pickup-for-woocommerce',
			'local-pickup-for-woocommerce-datepicker',
			'infixs-correios-automatico-front',
			'infixs-correios-automatico-pro-front',
			'wc_shipping_simulator_form',
			'martfury-product-bought-together',
		) );
	}
	if ( $vitrine || $produto || $final ) {
		$fora['js']  = array_merge( $fora['js'], array( 'contact-form-7', 'swv' ) );
		$fora['css'][] = 'contact-form-7';
	}
	if ( $inicio ) {
		$fora['js']  = array_merge( $fora['js'], array(
			'elementor-frontend',
			'elementor-frontend-modules',
			'elementor-webpack-runtime',
			'martfury-elementor',
		) );
		$fora['css'] = array_merge( $fora['css'], array(
			'elementor-post-' . get_queried_object_id(),
			'e-shapes',
			'elementor-gf-local-roboto',
			'elementor-gf-local-robotoslab',
		) );
	}
	return $fora;
}

function lo_rd_perf_tirar() {
	$fora = lo_rd_perf_fora();
	foreach ( $fora['js'] as $handle ) {
		wp_dequeue_script( $handle );
	}
	foreach ( $fora['css'] as $handle ) {
		wp_dequeue_style( $handle );
	}
}
add_action( 'wp_enqueue_scripts', 'lo_rd_perf_tirar', 9999 );
add_action( 'wp_print_styles', 'lo_rd_perf_tirar', 9999 );
add_action( 'wp_footer', 'lo_rd_perf_tirar', 19 );
add_action( 'wp_print_footer_scripts', 'lo_rd_perf_tirar', 1 );
