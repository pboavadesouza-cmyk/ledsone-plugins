<?php
/**
 * Plugin Name: 24V Tag Alert
 * Description: Selo pulsante "24 VOLTS" nos produtos 24V da LEDS ONE, na foto da página do produto, no carrinho e no checkout.
 * Version: 1.0.0
 * Author: Paulo Sergio
 * Author URI: mailto:pboavadesouza@gmail.com
 * Requires Plugins: woocommerce
 * Text Domain: 24v-tag-alert
 *
 * Desenvolvido por Paulo Sergio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LO24V_VERSION', '1.0.0' );
define( 'LO24V_URL', plugin_dir_url( __FILE__ ) );
define( 'LO24V_PATTERN', '/(?<![0-9a-z])24\s*v(?:olts?|dc)?(?![0-9a-z])/iu' );

function lo24v_text_is_24v( $text ) {
	if ( ! is_string( $text ) || '' === $text ) {
		return false;
	}

	return 1 === preg_match( LO24V_PATTERN, wp_strip_all_tags( $text ) );
}

function lo24v_product_is_24v( $product ) {
	$result = false;

	if ( $product instanceof WC_Product ) {
		$texts = array( $product->get_name() );

		if ( $product->is_type( 'variation' ) ) {
			$texts[] = wc_get_formatted_variation( $product, true, false, false );
			$parent  = wc_get_product( $product->get_parent_id() );

			if ( $parent ) {
				$texts[] = $parent->get_name();
			}
		}

		foreach ( $texts as $text ) {
			if ( lo24v_text_is_24v( $text ) ) {
				$result = true;
				break;
			}
		}
	}

	return (bool) apply_filters( 'lo24v_is_24v', $result, $product );
}

function lo24v_label() {
	return __( 'Atenção: este produto funciona em 24 volts', '24v-tag-alert' );
}

function lo24v_badge( $context ) {
	return sprintf(
		'<span class="lo24v-badge lo24v-badge--%1$s" role="note" title="%2$s" aria-label="%2$s"><span class="lo24v-badge__icon" aria-hidden="true">&#9889;</span>%3$s</span>',
		esc_attr( $context ),
		esc_attr( lo24v_label() ),
		esc_html__( '24 VOLTS', '24v-tag-alert' )
	);
}

function lo24v_render_single_holder( $product = null ) {
	static $rendered = false;

	if ( $rendered ) {
		return;
	}

	if ( ! $product instanceof WC_Product ) {
		$product = wc_get_product( get_queried_object_id() );
	}

	if ( ! $product instanceof WC_Product ) {
		return;
	}

	$variations = array();

	if ( ! lo24v_product_is_24v( $product ) ) {
		if ( ! $product->is_type( 'variable' ) ) {
			return;
		}

		foreach ( $product->get_children() as $child_id ) {
			if ( lo24v_product_is_24v( wc_get_product( $child_id ) ) ) {
				$variations[] = (int) $child_id;
			}
		}

		if ( empty( $variations ) ) {
			return;
		}
	}

	$rendered = true;

	printf(
		'<div class="lo24v-single-holder" data-lo24v-single%1$s>%2$s</div>',
		$variations ? ' data-lo24v-variations="' . esc_attr( implode( ',', $variations ) ) . '"' : '',
		lo24v_badge( 'single' )
	);
}

add_action( 'woocommerce_before_single_product_summary', 'lo24v_single_badge', 25 );

function lo24v_single_badge() {
	global $product;

	if ( ! is_product() || ! $product instanceof WC_Product || $product->get_id() !== get_queried_object_id() ) {
		return;
	}

	lo24v_render_single_holder( $product );
}

add_action( 'wp_footer', 'lo24v_single_badge_fallback', 5 );

function lo24v_single_badge_fallback() {
	if ( function_exists( 'is_product' ) && is_product() ) {
		lo24v_render_single_holder();
	}
}

add_filter( 'woocommerce_cart_item_name', 'lo24v_cart_item_name', 20, 3 );

function lo24v_cart_item_name( $name, $cart_item, $cart_item_key ) {
	$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;

	if ( false === strpos( (string) $name, 'lo24v-badge' ) && lo24v_product_is_24v( $product ) ) {
		$name .= ' ' . lo24v_badge( 'cart' );
	}

	return $name;
}

add_action( 'wp_enqueue_scripts', 'lo24v_enqueue_assets' );

function lo24v_enqueue_assets() {
	if ( ! function_exists( 'is_product' ) ) {
		return;
	}

	wp_enqueue_style( 'lo24v', LO24V_URL . 'assets/24v-tag-alert.css', array(), LO24V_VERSION );

	if ( is_product() || is_cart() || is_checkout() ) {
		wp_enqueue_script( 'lo24v', LO24V_URL . 'assets/24v-tag-alert.js', array(), LO24V_VERSION, true );
		wp_localize_script(
			'lo24v',
			'lo24vSettings',
			array(
				'text'  => __( '24 VOLTS', '24v-tag-alert' ),
				'label' => lo24v_label(),
			)
		);
	}
}
