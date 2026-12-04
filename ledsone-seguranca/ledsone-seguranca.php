<?php
/**
 * Plugin Name:       LEDS ONE — Segurança
 * Description:       Reforço de segurança da loja: bloqueia o XML-RPC, esconde os nomes de usuário na API, no sitemap e no oEmbed e envia os cabeçalhos de segurança em todas as páginas.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Paulo Sergio
 * Text Domain:       ledsone-seguranca
 *
 * Desenvolvido por Paulo Sergio
 * pboavadesouza@gmail.com
 */

defined( 'ABSPATH' ) || exit;

define( 'LO_SG_VER', '1.0.0' );
define( 'LO_SG_HSTS', 31536000 );

if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
	status_header( 403 );
	nocache_headers();
	header( 'Content-Type: text/plain; charset=utf-8' );
	echo 'XML-RPC desativado.';
	exit;
}

function lo_sg_cabecalhos() {
	if ( headers_sent() ) {
		return;
	}
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
	header( "Content-Security-Policy: frame-ancestors 'self'" );
	if ( is_ssl() ) {
		header( 'Strict-Transport-Security: max-age=' . LO_SG_HSTS );
	}
}
lo_sg_cabecalhos();

add_action( 'template_redirect', function () {
	if ( is_embed() && ! headers_sent() ) {
		header_remove( 'X-Frame-Options' );
		header_remove( 'Content-Security-Policy' );
	}
}, 0 );

add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'xmlrpc_methods', '__return_empty_array' );
remove_action( 'wp_head', 'rsd_link' );

add_filter( 'wp_headers', function ( $cabecalhos ) {
	unset( $cabecalhos['X-Pingback'] );
	return $cabecalhos;
} );

function lo_sg_rota_de_usuarios( $rota ) {
	return 0 === strpos( (string) $rota, '/wp/v2/users' );
}

add_filter( 'rest_endpoints', function ( $rotas ) {
	if ( is_user_logged_in() ) {
		return $rotas;
	}
	foreach ( array_keys( $rotas ) as $rota ) {
		if ( lo_sg_rota_de_usuarios( $rota ) ) {
			unset( $rotas[ $rota ] );
		}
	}
	return $rotas;
} );

add_filter( 'rest_pre_dispatch', function ( $resultado, $servidor, $pedido ) {
	if ( null !== $resultado || is_user_logged_in() ) {
		return $resultado;
	}
	if ( lo_sg_rota_de_usuarios( $pedido->get_route() ) ) {
		return new WP_Error( 'rest_no_route', 'Nenhuma rota foi encontrada para este endereço.', array( 'status' => 404 ) );
	}
	return $resultado;
}, 10, 3 );

add_filter( 'wp_sitemaps_add_provider', function ( $provedor, $nome ) {
	return 'users' === $nome ? false : $provedor;
}, 10, 2 );

add_filter( 'oembed_response_data', function ( $dados ) {
	unset( $dados['author_name'], $dados['author_url'] );
	return $dados;
} );
