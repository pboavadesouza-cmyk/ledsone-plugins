<?php
/**
 * Plugin Name:       LEDS ONE — Log de E-mails
 * Description:       Registra todos os e-mails enviados pelo site, com data, destinatário, assunto, situação do envio e o conteúdo completo. Mostra os e-mails de cada pedido na tela do pedido, apaga sozinho os registros com mais de 90 dias e apaga os registros de um cliente quando os dados pessoais dele são apagados.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Paulo Sergio
 * Text Domain:       ledsone-log-emails
 *
 * Desenvolvido por Paulo Sergio
 * pboavadesouza@gmail.com
 */

defined( 'ABSPATH' ) || exit;

define( 'LO_ML_VER', '1.0.1' );
define( 'LO_ML_FILE', __FILE__ );
define( 'LO_ML_DB', '1' );
define( 'LO_ML_DIAS', 90 );
define( 'LO_ML_POR_PAGINA', 30 );
define( 'LO_ML_CAP', 'manage_options' );
define( 'LO_ML_PAGINA', 'lo-mail-log' );

$GLOBALS['lo_ml_pilha']  = array();
$GLOBALS['lo_ml_pedido'] = 0;

function lo_ml_tabela() {
	global $wpdb;
	return $wpdb->prefix . 'lo_mail_log';
}

function lo_ml_dias() {
	return max( 1, (int) apply_filters( 'lo_ml_dias', LO_ML_DIAS ) );
}

function lo_ml_instalar() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$tabela  = lo_ml_tabela();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$tabela} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  criado_em datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  destinatario text NOT NULL,
  assunto text NOT NULL,
  mensagem longtext NOT NULL,
  cabecalhos text NOT NULL,
  anexos text NOT NULL,
  situacao varchar(20) NOT NULL DEFAULT 'pendente',
  erro text NOT NULL,
  pedido_id bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY criado_em (criado_em),
  KEY situacao (situacao),
  KEY pedido_id (pedido_id)
) {$charset};"
	);
	update_option( 'lo_ml_db', LO_ML_DB, false );
	lo_ml_agendar();
}
register_activation_hook( LO_ML_FILE, 'lo_ml_instalar' );

function lo_ml_agendar() {
	if ( ! wp_next_scheduled( 'lo_ml_limpeza' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'lo_ml_limpeza' );
	}
}

function lo_ml_desativar() {
	wp_clear_scheduled_hook( 'lo_ml_limpeza' );
}
register_deactivation_hook( LO_ML_FILE, 'lo_ml_desativar' );

function lo_ml_conferir_instalacao() {
	if ( LO_ML_DB !== get_option( 'lo_ml_db' ) ) {
		lo_ml_instalar();
		return;
	}
	lo_ml_agendar();
}
add_action( 'admin_init', 'lo_ml_conferir_instalacao' );

function lo_ml_limpar() {
	global $wpdb;
	$limite = gmdate( 'Y-m-d H:i:s', time() - lo_ml_dias() * DAY_IN_SECONDS );
	$tabela = lo_ml_tabela();
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$tabela} WHERE criado_em < %s", $limite ) );
}
add_action( 'lo_ml_limpeza', 'lo_ml_limpar' );

function lo_ml_enderecos( $texto ) {
	preg_match_all( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', (string) $texto, $achados );
	return array_map( 'strtolower', $achados[0] );
}

function lo_ml_apagar_ids( $ids ) {
	global $wpdb;
	$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
	if ( ! $ids ) {
		return 0;
	}
	$tabela   = lo_ml_tabela();
	$apagados = 0;
	foreach ( array_chunk( $ids, 500 ) as $lote ) {
		$marcas    = implode( ',', array_fill( 0, count( $lote ), '%d' ) );
		$apagados += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$tabela} WHERE id IN ({$marcas})", $lote ) );
	}
	return $apagados;
}

function lo_ml_apagar_do_pedido( $pedido_id ) {
	global $wpdb;
	$pedido_id = absint( $pedido_id );
	if ( ! $pedido_id ) {
		return 0;
	}
	$tabela = lo_ml_tabela();
	return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$tabela} WHERE pedido_id = %d", $pedido_id ) );
}

function lo_ml_apagar_do_email( $email ) {
	global $wpdb;
	$email = strtolower( sanitize_email( $email ) );
	if ( '' === $email ) {
		return 0;
	}
	$tabela = lo_ml_tabela();
	$linhas = $wpdb->get_results( $wpdb->prepare( "SELECT id, destinatario FROM {$tabela} WHERE destinatario LIKE %s", '%' . $wpdb->esc_like( $email ) . '%' ) );
	$ids    = array();
	foreach ( (array) $linhas as $linha ) {
		if ( in_array( $email, lo_ml_enderecos( $linha->destinatario ), true ) ) {
			$ids[] = (int) $linha->id;
		}
	}
	$apagados = lo_ml_apagar_ids( $ids );
	if ( function_exists( 'wc_get_orders' ) ) {
		$pedidos = wc_get_orders( array(
			'billing_email' => $email,
			'limit'         => -1,
			'return'        => 'ids',
		) );
		foreach ( (array) $pedidos as $pedido_id ) {
			$apagados += lo_ml_apagar_do_pedido( $pedido_id );
		}
	}
	return $apagados;
}

function lo_ml_apagador( $email, $pagina = 1 ) {
	$apagados = lo_ml_apagar_do_email( $email );
	return array(
		'items_removed'  => $apagados > 0,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}

add_filter( 'wp_privacy_personal_data_erasers', function ( $apagadores ) {
	$apagadores['ledsone-log-emails'] = array(
		'eraser_friendly_name' => 'Log de E-mails da LEDS ONE',
		'callback'             => 'lo_ml_apagador',
	);
	return $apagadores;
} );

add_action( 'woocommerce_privacy_remove_order_personal_data', function ( $pedido ) {
	if ( $pedido instanceof WC_Order ) {
		lo_ml_apagar_do_pedido( $pedido->get_id() );
	}
} );

function lo_ml_lista( $valor ) {
	if ( ! is_array( $valor ) ) {
		$valor = explode( ',', (string) $valor );
	}
	$itens = array();
	foreach ( $valor as $item ) {
		$item = trim( is_scalar( $item ) ? (string) $item : '' );
		if ( '' !== $item ) {
			$itens[] = $item;
		}
	}
	return implode( ', ', $itens );
}

function lo_ml_linhas( $valor ) {
	if ( is_array( $valor ) ) {
		$linhas = array();
		foreach ( $valor as $linha ) {
			if ( is_scalar( $linha ) && '' !== trim( (string) $linha ) ) {
				$linhas[] = trim( (string) $linha );
			}
		}
		return implode( "\n", $linhas );
	}
	return trim( str_replace( "\r\n", "\n", (string) $valor ) );
}

function lo_ml_anexos( $valor ) {
	if ( ! is_array( $valor ) ) {
		$valor = explode( "\n", str_replace( "\r\n", "\n", (string) $valor ) );
	}
	$nomes = array();
	foreach ( $valor as $arquivo ) {
		if ( is_scalar( $arquivo ) && '' !== trim( (string) $arquivo ) ) {
			$nomes[] = wp_basename( trim( (string) $arquivo ) );
		}
	}
	return implode( "\n", $nomes );
}

function lo_ml_texto( $valor ) {
	if ( is_scalar( $valor ) || null === $valor ) {
		return (string) $valor;
	}
	return (string) wp_json_encode( $valor );
}

function lo_ml_chave( $para, $assunto ) {
	return md5( lo_ml_lista( $para ) . '|' . lo_ml_texto( $assunto ) );
}

function lo_ml_achar_pedido( $assunto, $mensagem ) {
	if ( ! function_exists( 'wc_get_order' ) ) {
		return 0;
	}
	$candidatos = array();
	if ( preg_match_all( '/#\s*(\d{2,10})\b/', $assunto, $m ) ) {
		$candidatos = array_merge( $candidatos, $m[1] );
	}
	$trecho = function_exists( 'mb_substr' ) ? mb_substr( $mensagem, 0, 20000 ) : substr( $mensagem, 0, 20000 );
	$texto  = $assunto . ' ' . wp_strip_all_tags( $trecho );
	if ( preg_match_all( '/pedido\s*(?:n[ºo°.]{0,2}\s*)?[:#]?\s*#?(\d{2,10})\b/iu', $texto, $m ) ) {
		$candidatos = array_merge( $candidatos, $m[1] );
	}
	$candidatos = array_slice( array_unique( array_map( 'intval', $candidatos ) ), 0, 3 );
	foreach ( $candidatos as $id ) {
		$pedido = $id > 0 ? wc_get_order( $id ) : false;
		if ( $pedido instanceof WC_Order ) {
			return (int) $pedido->get_id();
		}
	}
	return 0;
}

function lo_ml_inserir( $dados, $situacao, $erro, $pedido_id ) {
	global $wpdb;
	$dados    = is_array( $dados ) ? $dados : array();
	$assunto  = lo_ml_texto( isset( $dados['subject'] ) ? $dados['subject'] : '' );
	$mensagem = lo_ml_texto( isset( $dados['message'] ) ? $dados['message'] : '' );
	if ( ! $pedido_id ) {
		$pedido_id = lo_ml_achar_pedido( $assunto, $mensagem );
	}
	$antes = $wpdb->suppress_errors( true );
	$ok    = $wpdb->insert(
		lo_ml_tabela(),
		array(
			'criado_em'    => current_time( 'mysql', true ),
			'destinatario' => lo_ml_lista( isset( $dados['to'] ) ? $dados['to'] : '' ),
			'assunto'      => $assunto,
			'mensagem'     => $mensagem,
			'cabecalhos'   => lo_ml_linhas( isset( $dados['headers'] ) ? $dados['headers'] : '' ),
			'anexos'       => lo_ml_anexos( isset( $dados['attachments'] ) ? $dados['attachments'] : array() ),
			'situacao'     => $situacao,
			'erro'         => (string) $erro,
			'pedido_id'    => (int) $pedido_id,
		),
		array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d' )
	);
	$id    = $ok ? (int) $wpdb->insert_id : 0;
	$wpdb->suppress_errors( $antes );
	return $id;
}

function lo_ml_wc_parametros( $parametros, $email = null ) {
	$GLOBALS['lo_ml_pedido'] = 0;
	if ( is_object( $email ) && isset( $email->object ) && $email->object instanceof WC_Order ) {
		$GLOBALS['lo_ml_pedido'] = (int) $email->object->get_id();
	}
	return $parametros;
}
add_filter( 'woocommerce_mail_callback_params', 'lo_ml_wc_parametros', 9999, 2 );

function lo_ml_registrar( $dados ) {
	$pedido_id               = (int) $GLOBALS['lo_ml_pedido'];
	$GLOBALS['lo_ml_pedido'] = 0;
	$id                      = lo_ml_inserir( $dados, 'pendente', '', $pedido_id );
	if ( $id ) {
		$GLOBALS['lo_ml_pilha'][] = array(
			'id'    => $id,
			'chave' => lo_ml_chave( isset( $dados['to'] ) ? $dados['to'] : '', isset( $dados['subject'] ) ? $dados['subject'] : '' ),
		);
	}
	return $dados;
}
add_filter( 'wp_mail', 'lo_ml_registrar', PHP_INT_MAX );

function lo_ml_fechar( $dados, $situacao, $erro ) {
	global $wpdb;
	$dados = is_array( $dados ) ? $dados : array();
	$pilha = $GLOBALS['lo_ml_pilha'];
	if ( ! $pilha ) {
		if ( isset( $dados['to'] ) ) {
			lo_ml_inserir( $dados, $situacao, $erro, 0 );
		}
		return;
	}
	$indice = count( $pilha ) - 1;
	if ( isset( $dados['to'] ) ) {
		$chave = lo_ml_chave( $dados['to'], isset( $dados['subject'] ) ? $dados['subject'] : '' );
		for ( $i = count( $pilha ) - 1; $i >= 0; $i-- ) {
			if ( $pilha[ $i ]['chave'] === $chave ) {
				$indice = $i;
				break;
			}
		}
	}
	$id = (int) $pilha[ $indice ]['id'];
	array_splice( $pilha, $indice, 1 );
	$GLOBALS['lo_ml_pilha'] = $pilha;
	$antes                  = $wpdb->suppress_errors( true );
	$wpdb->update(
		lo_ml_tabela(),
		array(
			'situacao' => $situacao,
			'erro'     => (string) $erro,
		),
		array( 'id' => $id ),
		array( '%s', '%s' ),
		array( '%d' )
	);
	$wpdb->suppress_errors( $antes );
}

function lo_ml_sucesso( $dados ) {
	lo_ml_fechar( $dados, 'enviado', '' );
}
add_action( 'wp_mail_succeeded', 'lo_ml_sucesso' );

function lo_ml_falha( $erro ) {
	$dados    = array();
	$mensagem = '';
	if ( is_wp_error( $erro ) ) {
		$dados    = $erro->get_error_data();
		$mensagem = $erro->get_error_message();
	}
	lo_ml_fechar( $dados, 'falhou', $mensagem ? $mensagem : 'Falha no envio.' );
}
add_action( 'wp_mail_failed', 'lo_ml_falha' );

function lo_ml_situacoes() {
	return array(
		'enviado'  => 'Enviado',
		'falhou'   => 'Falhou',
		'pendente' => 'Sem confirmação',
	);
}

function lo_ml_selo( $situacao ) {
	$nomes = lo_ml_situacoes();
	$nome  = isset( $nomes[ $situacao ] ) ? $nomes[ $situacao ] : $situacao;
	return '<span class="lo-ml-selo lo-ml-' . esc_attr( $situacao ) . '">' . esc_html( $nome ) . '</span>';
}

function lo_ml_data( $gmt ) {
	return get_date_from_gmt( $gmt, 'd/m/Y H:i:s' );
}

function lo_ml_e_html( $mensagem ) {
	return (bool) preg_match( '/<\s*(html|body|table|div|p|br|a|span|h[1-6])\b/i', $mensagem );
}

function lo_ml_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => LO_ML_PAGINA ), $args ), admin_url( 'admin.php' ) );
}

function lo_ml_link_pedido( $pedido_id ) {
	$pedido_id = (int) $pedido_id;
	if ( ! $pedido_id ) {
		return '—';
	}
	$pedido = function_exists( 'wc_get_order' ) ? wc_get_order( $pedido_id ) : false;
	if ( $pedido instanceof WC_Order ) {
		return '<a href="' . esc_url( $pedido->get_edit_order_url() ) . '">#' . esc_html( $pedido->get_order_number() ) . '</a>';
	}
	return '#' . $pedido_id;
}

function lo_ml_css() {
	static $feito = false;
	if ( $feito ) {
		return;
	}
	$feito = true;
	echo '<style>
.lo-ml-selo{display:inline-block;padding:2px 10px;border-radius:999px;font-size:12px;font-weight:600;line-height:1.6;white-space:nowrap}
.lo-ml-enviado{background:#e3f4e6;color:#1a6b2c}
.lo-ml-falhou{background:#fbe4e4;color:#a01c1c}
.lo-ml-pendente{background:#eef0f2;color:#50575e}
.lo-ml-filtros{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin:12px 0}
.lo-ml-filtros label{display:flex;flex-direction:column;gap:3px;font-size:12px;color:#50575e}
.lo-ml-lista .column-data{width:150px}
.lo-ml-lista .column-pedido{width:90px}
.lo-ml-lista .column-situacao{width:140px}
.lo-ml-erro{color:#a01c1c;font-size:12px;margin-top:3px}
.lo-ml-ficha th{width:140px;text-align:left;vertical-align:top;padding:8px 10px}
.lo-ml-ficha td{padding:8px 10px}
.lo-ml-ficha pre{margin:0;white-space:pre-wrap;word-break:break-word}
.lo-ml-quadro{width:100%;height:820px;border:1px solid #c3c4c7;background:#fff;margin-top:12px}
.lo-ml-caixa{width:100%;border-collapse:collapse}
.lo-ml-caixa th,.lo-ml-caixa td{text-align:left;padding:7px 8px;border-bottom:1px solid #f0f0f1;vertical-align:top}
</style>';
}

function lo_ml_menu() {
	add_menu_page( 'Log de E-mails', 'Log de E-mails', LO_ML_CAP, LO_ML_PAGINA, 'lo_ml_pagina', 'dashicons-email-alt', 58 );
}
add_action( 'admin_menu', 'lo_ml_menu' );

function lo_ml_link_plugin( $links ) {
	array_unshift( $links, '<a href="' . esc_url( lo_ml_url() ) . '">Ver log</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( LO_ML_FILE ), 'lo_ml_link_plugin' );

function lo_ml_filtros() {
	$ler = static function ( $nome ) {
		return isset( $_GET[ $nome ] ) ? sanitize_text_field( wp_unslash( $_GET[ $nome ] ) ) : '';
	};
	$filtros = array(
		's'        => $ler( 's' ),
		'pedido'   => preg_replace( '/\D+/', '', $ler( 'pedido' ) ),
		'situacao' => $ler( 'situacao' ),
		'de'       => $ler( 'de' ),
		'ate'      => $ler( 'ate' ),
	);
	if ( ! isset( lo_ml_situacoes()[ $filtros['situacao'] ] ) ) {
		$filtros['situacao'] = '';
	}
	foreach ( array( 'de', 'ate' ) as $campo ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filtros[ $campo ] ) ) {
			$filtros[ $campo ] = '';
		}
	}
	return $filtros;
}

function lo_ml_condicoes( $filtros, $com_situacao = true ) {
	global $wpdb;
	$onde   = array( '1=1' );
	$params = array();
	if ( '' !== $filtros['s'] ) {
		$termo    = '%' . $wpdb->esc_like( $filtros['s'] ) . '%';
		$onde[]   = '(destinatario LIKE %s OR assunto LIKE %s)';
		$params[] = $termo;
		$params[] = $termo;
	}
	if ( '' !== $filtros['pedido'] ) {
		$onde[]   = 'pedido_id = %d';
		$params[] = (int) $filtros['pedido'];
	}
	if ( $com_situacao && '' !== $filtros['situacao'] ) {
		$onde[]   = 'situacao = %s';
		$params[] = $filtros['situacao'];
	}
	if ( '' !== $filtros['de'] ) {
		$onde[]   = 'criado_em >= %s';
		$params[] = get_gmt_from_date( $filtros['de'] . ' 00:00:00' );
	}
	if ( '' !== $filtros['ate'] ) {
		$onde[]   = 'criado_em <= %s';
		$params[] = get_gmt_from_date( $filtros['ate'] . ' 23:59:59' );
	}
	return array( implode( ' AND ', $onde ), $params );
}

function lo_ml_preparar( $sql, $params ) {
	global $wpdb;
	return $params ? $wpdb->prepare( $sql, $params ) : $sql;
}

function lo_ml_pagina() {
	if ( ! current_user_can( LO_ML_CAP ) ) {
		wp_die( 'Sem permissão para acessar esta página.' );
	}
	lo_ml_css();
	$ver = isset( $_GET['ver'] ) ? absint( $_GET['ver'] ) : 0;
	if ( $ver ) {
		lo_ml_pagina_email( $ver );
		return;
	}
	lo_ml_pagina_lista();
}

function lo_ml_pagina_lista() {
	global $wpdb;
	$tabela  = lo_ml_tabela();
	$filtros = lo_ml_filtros();
	$pagina  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;

	list( $onde_geral, $params_geral ) = lo_ml_condicoes( $filtros, false );
	$contagem                          = array();
	$linhas                            = $wpdb->get_results( lo_ml_preparar( "SELECT situacao, COUNT(*) AS total FROM {$tabela} WHERE {$onde_geral} GROUP BY situacao", $params_geral ) );
	foreach ( (array) $linhas as $linha ) {
		$contagem[ $linha->situacao ] = (int) $linha->total;
	}
	$total_geral = array_sum( $contagem );
	$total       = '' !== $filtros['situacao'] ? ( isset( $contagem[ $filtros['situacao'] ] ) ? $contagem[ $filtros['situacao'] ] : 0 ) : $total_geral;
	$paginas     = max( 1, (int) ceil( $total / LO_ML_POR_PAGINA ) );
	$pagina      = min( $pagina, $paginas );

	list( $onde, $params ) = lo_ml_condicoes( $filtros );
	$params[]              = LO_ML_POR_PAGINA;
	$params[]              = ( $pagina - 1 ) * LO_ML_POR_PAGINA;
	$emails                = $wpdb->get_results( $wpdb->prepare( "SELECT id, criado_em, destinatario, assunto, situacao, erro, pedido_id FROM {$tabela} WHERE {$onde} ORDER BY id DESC LIMIT %d OFFSET %d", $params ) );

	$base = array_filter(
		array(
			's'      => $filtros['s'],
			'pedido' => $filtros['pedido'],
			'de'     => $filtros['de'],
			'ate'    => $filtros['ate'],
		),
		'strlen'
	);

	echo '<div class="wrap lo-ml-lista">';
	echo '<h1 class="wp-heading-inline">Log de E-mails</h1><hr class="wp-header-end">';
	echo '<p class="description">Todo e-mail que o site envia fica registrado aqui. Registros com mais de ' . esc_html( lo_ml_dias() ) . ' dias são apagados automaticamente.</p>';

	$abas   = array();
	$abas[] = '<li><a href="' . esc_url( lo_ml_url( $base ) ) . '"' . ( '' === $filtros['situacao'] ? ' class="current"' : '' ) . '>Todos <span class="count">(' . esc_html( number_format_i18n( $total_geral ) ) . ')</span></a>';
	foreach ( lo_ml_situacoes() as $chave => $nome ) {
		$n      = isset( $contagem[ $chave ] ) ? $contagem[ $chave ] : 0;
		$abas[] = '<li><a href="' . esc_url( lo_ml_url( array_merge( $base, array( 'situacao' => $chave ) ) ) ) . '"' . ( $chave === $filtros['situacao'] ? ' class="current"' : '' ) . '>' . esc_html( $nome ) . ' <span class="count">(' . esc_html( number_format_i18n( $n ) ) . ')</span></a>';
	}
	echo '<ul class="subsubsub">' . implode( ' |</li>', $abas ) . '</li></ul><div class="clear"></div>';

	echo '<form method="get" class="lo-ml-filtros">';
	echo '<input type="hidden" name="page" value="' . esc_attr( LO_ML_PAGINA ) . '">';
	if ( '' !== $filtros['situacao'] ) {
		echo '<input type="hidden" name="situacao" value="' . esc_attr( $filtros['situacao'] ) . '">';
	}
	echo '<label>E-mail ou assunto<input type="search" name="s" value="' . esc_attr( $filtros['s'] ) . '" placeholder="cliente@exemplo.com"></label>';
	echo '<label>Pedido<input type="text" name="pedido" value="' . esc_attr( $filtros['pedido'] ) . '" placeholder="8113" size="8" inputmode="numeric"></label>';
	echo '<label>De<input type="date" name="de" value="' . esc_attr( $filtros['de'] ) . '"></label>';
	echo '<label>Até<input type="date" name="ate" value="' . esc_attr( $filtros['ate'] ) . '"></label>';
	echo '<button type="submit" class="button button-primary">Filtrar</button>';
	if ( $base || '' !== $filtros['situacao'] ) {
		echo '<a class="button" href="' . esc_url( lo_ml_url() ) . '">Limpar filtros</a>';
	}
	echo '</form>';

	echo '<table class="wp-list-table widefat fixed striped">';
	echo '<thead><tr><th class="column-data">Data</th><th>Destinatário</th><th>Assunto</th><th class="column-pedido">Pedido</th><th class="column-situacao">Situação</th></tr></thead><tbody>';
	if ( ! $emails ) {
		echo '<tr><td colspan="5">Nenhum e-mail encontrado.</td></tr>';
	}
	foreach ( (array) $emails as $email ) {
		$assunto = '' !== $email->assunto ? $email->assunto : '(sem assunto)';
		echo '<tr>';
		echo '<td class="column-data">' . esc_html( lo_ml_data( $email->criado_em ) ) . '</td>';
		echo '<td>' . esc_html( $email->destinatario ) . '</td>';
		echo '<td><strong><a class="row-title" href="' . esc_url( lo_ml_url( array( 'ver' => (int) $email->id ) ) ) . '">' . esc_html( $assunto ) . '</a></strong></td>';
		echo '<td class="column-pedido">' . wp_kses_post( lo_ml_link_pedido( $email->pedido_id ) ) . '</td>';
		echo '<td class="column-situacao">' . wp_kses_post( lo_ml_selo( $email->situacao ) );
		if ( '' !== $email->erro ) {
			echo '<div class="lo-ml-erro">' . esc_html( $email->erro ) . '</div>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';

	if ( $paginas > 1 ) {
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%' ),
				'format'    => '',
				'current'   => $pagina,
				'total'     => $paginas,
				'prev_text' => '‹',
				'next_text' => '›',
			)
		);
		echo '<div class="tablenav bottom"><div class="tablenav-pages"><span class="displaying-num">' . esc_html( number_format_i18n( $total ) ) . ' e-mails</span> ' . wp_kses_post( $links ) . '</div></div>';
	}
	echo '</div>';
}

function lo_ml_pagina_email( $id ) {
	global $wpdb;
	$tabela = lo_ml_tabela();
	$email  = $wpdb->get_row( $wpdb->prepare( "SELECT id, criado_em, destinatario, assunto, cabecalhos, anexos, situacao, erro, pedido_id FROM {$tabela} WHERE id = %d", $id ) );

	echo '<div class="wrap">';
	echo '<h1 class="wp-heading-inline">E-mail enviado</h1> <a class="page-title-action" href="' . esc_url( lo_ml_url() ) . '">Voltar ao log</a><hr class="wp-header-end">';
	if ( ! $email ) {
		echo '<p>Este registro não existe mais.</p></div>';
		return;
	}
	$conteudo = add_query_arg(
		array(
			'action'   => 'lo_ml_conteudo',
			'id'       => (int) $email->id,
			'_wpnonce' => wp_create_nonce( 'lo_ml_conteudo' ),
		),
		admin_url( 'admin-ajax.php' )
	);

	echo '<table class="widefat striped lo-ml-ficha"><tbody>';
	echo '<tr><th>Data</th><td>' . esc_html( lo_ml_data( $email->criado_em ) ) . '</td></tr>';
	echo '<tr><th>Para</th><td>' . esc_html( $email->destinatario ) . '</td></tr>';
	echo '<tr><th>Assunto</th><td>' . esc_html( '' !== $email->assunto ? $email->assunto : '(sem assunto)' ) . '</td></tr>';
	echo '<tr><th>Situação</th><td>' . wp_kses_post( lo_ml_selo( $email->situacao ) );
	if ( '' !== $email->erro ) {
		echo '<div class="lo-ml-erro">' . esc_html( $email->erro ) . '</div>';
	}
	echo '</td></tr>';
	echo '<tr><th>Pedido</th><td>' . wp_kses_post( lo_ml_link_pedido( $email->pedido_id ) ) . '</td></tr>';
	if ( '' !== $email->cabecalhos ) {
		echo '<tr><th>Cabeçalhos</th><td><pre>' . esc_html( $email->cabecalhos ) . '</pre></td></tr>';
	}
	if ( '' !== $email->anexos ) {
		echo '<tr><th>Anexos</th><td><pre>' . esc_html( $email->anexos ) . '</pre></td></tr>';
	}
	echo '</tbody></table>';
	echo '<iframe class="lo-ml-quadro" sandbox title="Conteúdo do e-mail" src="' . esc_url( $conteudo ) . '"></iframe>';
	echo '</div>';
}

function lo_ml_conteudo() {
	global $wpdb;
	if ( ! current_user_can( LO_ML_CAP ) ) {
		wp_die( 'Sem permissão.', '', array( 'response' => 403 ) );
	}
	check_ajax_referer( 'lo_ml_conteudo' );
	$id       = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$tabela   = lo_ml_tabela();
	$mensagem = $wpdb->get_var( $wpdb->prepare( "SELECT mensagem FROM {$tabela} WHERE id = %d", $id ) );
	if ( null === $mensagem ) {
		wp_die( 'Este registro não existe mais.', '', array( 'response' => 404 ) );
	}
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	header( "Content-Security-Policy: sandbox; default-src 'none'; img-src * data:; style-src 'unsafe-inline' *; font-src * data:" );
	if ( lo_ml_e_html( $mensagem ) ) {
		echo $mensagem;
	} else {
		echo '<!doctype html><meta charset="utf-8"><pre style="white-space:pre-wrap;word-break:break-word;font:14px/1.6 -apple-system,Segoe UI,sans-serif;margin:16px">' . esc_html( $mensagem ) . '</pre>';
	}
	exit;
}
add_action( 'wp_ajax_lo_ml_conteudo', 'lo_ml_conteudo' );

function lo_ml_caixa_registrar() {
	if ( ! current_user_can( LO_ML_CAP ) ) {
		return;
	}
	$telas = array( 'shop_order' );
	if ( function_exists( 'wc_get_page_screen_id' ) ) {
		$telas[] = wc_get_page_screen_id( 'shop-order' );
	}
	foreach ( array_unique( $telas ) as $tela ) {
		add_meta_box( 'lo-ml-pedido', 'E-mails enviados', 'lo_ml_caixa', $tela, 'normal', 'default' );
	}
}
add_action( 'add_meta_boxes', 'lo_ml_caixa_registrar' );

function lo_ml_caixa( $objeto ) {
	global $wpdb;
	$pedido = $objeto instanceof WP_Post ? wc_get_order( $objeto->ID ) : $objeto;
	if ( ! $pedido instanceof WC_Order ) {
		return;
	}
	lo_ml_css();
	$tabela = lo_ml_tabela();
	$emails = $wpdb->get_results( $wpdb->prepare( "SELECT id, criado_em, destinatario, assunto, situacao, erro FROM {$tabela} WHERE pedido_id = %d ORDER BY id DESC LIMIT 50", $pedido->get_id() ) );
	if ( ! $emails ) {
		echo '<p>Nenhum e-mail registrado para este pedido nos últimos ' . esc_html( lo_ml_dias() ) . ' dias.</p>';
		return;
	}
	echo '<table class="lo-ml-caixa"><thead><tr><th>Data</th><th>Assunto</th><th>Destinatário</th><th>Situação</th></tr></thead><tbody>';
	foreach ( $emails as $email ) {
		echo '<tr>';
		echo '<td>' . esc_html( lo_ml_data( $email->criado_em ) ) . '</td>';
		echo '<td><a href="' . esc_url( lo_ml_url( array( 'ver' => (int) $email->id ) ) ) . '">' . esc_html( '' !== $email->assunto ? $email->assunto : '(sem assunto)' ) . '</a></td>';
		echo '<td>' . esc_html( $email->destinatario ) . '</td>';
		echo '<td>' . wp_kses_post( lo_ml_selo( $email->situacao ) );
		if ( '' !== $email->erro ) {
			echo '<div class="lo-ml-erro">' . esc_html( $email->erro ) . '</div>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p><a href="' . esc_url( lo_ml_url( array( 'pedido' => $pedido->get_id() ) ) ) . '">Ver no log de e-mails</a></p>';
}
