<?php
/**
 * Plugin Name:       LEDS ONE — E-mails
 * Description:       Novo visual dos e-mails da LEDS ONE. Fica em modo de teste (prévia do painel e endereços de teste) até ser ativado em Configurações › E-mails LEDS ONE.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Paulo Sergio
 * Text Domain:       ledsone-emails
 *
 * Desenvolvido por Paulo Sergio
 * pboavadesouza@gmail.com
 */

defined( 'ABSPATH' ) || exit;

define( 'LO_EM_VER', '1.0.0' );
define( 'LO_EM_DIR', plugin_dir_path( __FILE__ ) );
define( 'LO_EM_WA', '5544997607637' );
define( 'LO_EM_WA_LABEL', '(44) 99760-7637' );

$GLOBALS['lo_em_state'] = array(
	'on'    => false,
	'email' => null,
);

function lo_em_templates() {
	return array(
		'emails/email-header.php',
		'emails/email-footer.php',
		'emails/email-styles.php',
		'emails/email-order-details.php',
		'emails/email-order-items.php',
		'emails/email-addresses.php',
		'emails/customer-processing-order.php',
		'emails/customer-completed-order.php',
		'emails/customer-on-hold-order.php',
	);
}

function lo_em_test_list() {
	$raw = get_option( 'lo_em_test_to', '' );
	if ( '' === trim( (string) $raw ) ) {
		$raw = get_option( 'woocommerce_email_from_address', '' );
	}
	$list = array();
	foreach ( explode( ',', (string) $raw ) as $addr ) {
		$addr = strtolower( trim( $addr ) );
		if ( $addr && is_email( $addr ) ) {
			$list[] = $addr;
		}
	}
	return $list;
}

function lo_em_is_live() {
	return 'yes' === get_option( 'lo_em_live', 'no' );
}

function lo_em_applies( $email ) {
	if ( lo_em_is_live() ) {
		return true;
	}
	if ( apply_filters( 'woocommerce_is_email_preview', false ) ) {
		return current_user_can( 'manage_woocommerce' );
	}
	if ( ! $email instanceof WC_Email ) {
		return false;
	}
	$to = array_filter( array_map( 'strtolower', array_map( 'trim', explode( ',', (string) $email->get_recipient() ) ) ) );
	if ( ! $to ) {
		return false;
	}
	$test = lo_em_test_list();
	return $test && ! array_diff( $to, $test );
}

function lo_em_on() {
	return ! empty( $GLOBALS['lo_em_state']['on'] );
}

add_filter(
	'wc_get_template',
	function ( $template, $template_name, $args ) {
		if ( is_array( $args ) && isset( $args['email'] ) && $args['email'] instanceof WC_Email ) {
			$GLOBALS['lo_em_state'] = array(
				'on'    => empty( $args['plain_text'] ) && lo_em_applies( $args['email'] ),
				'email' => $args['email'],
			);
		}
		if ( ! in_array( $template_name, lo_em_templates(), true ) || ! lo_em_on() ) {
			return $template;
		}
		if ( is_array( $args ) && ! empty( $args['plain_text'] ) ) {
			return $template;
		}
		$file = LO_EM_DIR . 'templates/' . $template_name;
		return file_exists( $file ) ? $file : $template;
	},
	20,
	3
);

function lo_em_logo() {
	$logo = get_option( 'lo_em_logo', '' );
	return $logo ? $logo : get_option( 'woocommerce_email_header_image', '' );
}

function lo_em_first_name( $order ) {
	if ( ! $order instanceof WC_Order ) {
		return '';
	}
	$name  = trim( (string) $order->get_billing_first_name() );
	$parts = preg_split( '/\s+/', $name );
	return $parts && $parts[0] ? $parts[0] : '';
}

function lo_em_flows() {
	return array(
		'customer_on_hold_order'                      => array( 'pill' => 'Aguardando pagamento', 'title' => 'received', 'done' => 0, 'cur' => 0, 'step' => '', 'cta' => 'view' ),
		'customer_processing_order'                   => array( 'pill' => 'Pagamento confirmado', 'title' => 'received', 'done' => 1, 'cur' => 1, 'step' => '', 'cta' => 'view' ),
		'customer_completed_order'                    => array( 'pill' => 'Pedido concluído', 'title' => 'completed', 'done' => 3, 'cur' => -1, 'step' => '', 'cta' => 'shop' ),
		'correios_automatico_preparing_to_ship_email' => array( 'pill' => 'Preparando envio', 'title' => 'Estamos preparando seu envio', 'done' => 1, 'cur' => 1, 'step' => '', 'cta' => 'track' ),
		'correios_automatico_tracking_code_email'     => array( 'pill' => 'Em transporte', 'title' => 'Seu pedido está a caminho!', 'done' => 2, 'cur' => 2, 'step' => 'Em transporte', 'cta' => 'track' ),
		'correios_automatico_out_for_delivery_email'  => array( 'pill' => 'Saiu para entrega', 'title' => 'Seu pedido saiu para entrega!', 'done' => 2, 'cur' => 2, 'step' => 'Saiu para entrega', 'cta' => 'track' ),
		'correios_automatico_waiting_pickup_email'    => array( 'pill' => 'Aguardando retirada', 'title' => 'Seu pedido está esperando por você', 'done' => 2, 'cur' => 2, 'step' => 'Para retirada', 'cta' => 'track' ),
		'correios_automatico_delivered_email'         => array( 'pill' => 'Entregue', 'title' => 'Chegou! Seu pedido foi entregue.', 'done' => 4, 'cur' => -1, 'step' => '', 'cta' => 'shop' ),
		'correios_automatico_returning_email'         => array( 'pill' => 'Devolução', 'title' => '', 'done' => null, 'cur' => null, 'step' => '', 'cta' => 'view' ),
	);
}

function lo_em_flow( $email ) {
	if ( ! $email instanceof WC_Email || ! $email->is_customer_email() ) {
		return null;
	}
	$flows = lo_em_flows();
	return isset( $flows[ $email->id ] ) ? $flows[ $email->id ] : null;
}

function lo_em_meta( $email, $order, $heading ) {
	$flow  = lo_em_flow( $email );
	$name  = lo_em_first_name( $order );
	$title = $heading;
	$pill  = '';
	if ( $flow ) {
		$pill = $flow['pill'];
		if ( 'received' === $flow['title'] ) {
			$title = $name ? sprintf( 'Recebemos seu pedido, %s!', $name ) : 'Recebemos seu pedido!';
		} elseif ( 'completed' === $flow['title'] ) {
			$title = $name ? sprintf( 'Seu pedido foi finalizado, %s!', $name ) : 'Seu pedido foi finalizado!';
		} elseif ( '' !== $flow['title'] ) {
			$title = $flow['title'];
		}
	}
	return array(
		'pill'  => $pill,
		'title' => $title,
		'flow'  => $flow,
	);
}

function lo_em_intro( $email, $order ) {
	$texts = array(
		'customer_on_hold_order'    => 'Recebemos seu pedido e ele está aguardando a confirmação do pagamento. Assim que o pagamento for aprovado, começamos a separar os produtos.',
		'customer_processing_order' => 'Seu pagamento foi aprovado e já estamos separando os produtos. Assim que o pedido for postado, você recebe o código de rastreio por aqui.',
		'customer_completed_order'  => 'Seu pedido foi finalizado e despachado. Você pode acompanhar a entrega a qualquer momento pela sua conta na loja.',
	);
	$id = $email instanceof WC_Email ? $email->id : '';
	if ( isset( $texts[ $id ] ) ) {
		echo '<p class="lo-intro">' . esc_html( $texts[ $id ] ) . '</p>';
	}
}

function lo_em_button( $url, $label, $secondary_url = '', $secondary_label = '' ) {
	$html  = '<table class="lo-cta" border="0" cellpadding="0" cellspacing="0" role="presentation"><tr>';
	$html .= '<td class="lo-btn" style="background-color:#397e26;border-radius:10px;">';
	$html .= '<a class="lo-btn-a" href="' . esc_url( $url ) . '" target="_blank" style="display:inline-block;padding:15px 28px;color:#ffffff;font-weight:700;font-size:16px;line-height:1.2;text-decoration:none;border-radius:10px;">' . esc_html( $label ) . '</a>';
	$html .= '</td>';
	if ( $secondary_url ) {
		$html .= '<td style="padding-left:24px;"><a href="' . esc_url( $secondary_url ) . '" target="_blank" style="color:#397e26;font-weight:700;font-size:15px;text-decoration:none;">' . esc_html( $secondary_label ) . '</a></td>';
	}
	$html .= '</tr></table>';
	return $html;
}

function lo_em_progress( $flow ) {
	$done   = (int) $flow['done'];
	$cur    = (int) $flow['cur'];
	$labels = array(
		'Recebido',
		$done > 1 ? 'Separado' : 'Em separação',
		( 2 === $cur && $flow['step'] ) ? $flow['step'] : 'Enviado',
		'Entregue',
	);
	$green  = '#397e26';
	$grey   = '#e3eae3';
	$seg    = function ( $i ) use ( $done, $cur ) {
		return ( $i + 1 < $done ) || ( $i + 1 === $cur );
	};
	$html   = '<table class="lo-steps" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation"><tr>';
	for ( $i = 0; $i < 4; $i++ ) {
		$left  = 0 === $i ? 'transparent' : ( $seg( $i - 1 ) ? $green : $grey );
		$right = 3 === $i ? 'transparent' : ( $seg( $i ) ? $green : $grey );
		if ( $i < $done && $i !== $cur ) {
			$circle = '<div style="width:32px;height:32px;line-height:32px;border-radius:16px;background-color:#397e26;color:#ffffff;font-size:16px;font-weight:700;text-align:center;">&#10003;</div>';
			$lstyle = 'font-weight:700;color:#092b1e;';
		} elseif ( $i === $cur ) {
			$circle = '<div style="width:24px;height:24px;border-radius:16px;background-color:#9ee35d;border:4px solid #d8f2bd;text-align:center;"><div style="width:10px;height:10px;border-radius:5px;background-color:#092b1e;margin:7px auto 0;font-size:0;line-height:0;">&nbsp;</div></div>';
			$lstyle = 'font-weight:700;color:#092b1e;';
		} else {
			$circle = '<div style="width:28px;height:28px;border-radius:16px;background-color:#ffffff;border:2px solid #cfd9d0;font-size:0;line-height:0;">&nbsp;</div>';
			$lstyle = 'color:#5d6a61;';
		}
		$html .= '<td width="25%" align="center" valign="top">';
		$html .= '<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation"><tr>';
		$html .= '<td style="padding-top:15px;"><div style="height:3px;background-color:' . $left . ';font-size:0;line-height:0;">&nbsp;</div></td>';
		$html .= '<td width="32" align="center" valign="top">' . $circle . '</td>';
		$html .= '<td style="padding-top:15px;"><div style="height:3px;background-color:' . $right . ';font-size:0;line-height:0;">&nbsp;</div></td>';
		$html .= '</tr></table>';
		$html .= '<div class="lo-step-label" style="margin-top:8px;font-size:13px;line-height:1.3;' . $lstyle . '">' . esc_html( $labels[ $i ] ) . '</div>';
		$html .= '</td>';
	}
	$html .= '</tr></table>';
	return $html;
}

function lo_em_cta( $flow, $order ) {
	if ( 'shop' === $flow['cta'] ) {
		$shop = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		return lo_em_button( $shop, 'Comprar novamente', wc_get_account_endpoint_url( 'orders' ), 'Ver meus pedidos' );
	}
	if ( 'track' === $flow['cta'] ) {
		return lo_em_button( $order->get_view_order_url() . '#wc-correios-tracking', 'Acompanhar entrega' );
	}
	return lo_em_button( $order->get_view_order_url(), 'Acompanhar meu pedido' );
}

add_action(
	'woocommerce_email_order_details',
	function ( $order, $sent_to_admin, $plain_text, $email ) {
		if ( $plain_text || $sent_to_admin || ! lo_em_on() || ! $order instanceof WC_Order ) {
			return;
		}
		$flow = lo_em_flow( $email );
		if ( ! $flow ) {
			return;
		}
		echo '<div class="lo-progress-block">';
		if ( null !== $flow['done'] ) {
			echo '<div style="padding:16px 0 8px;">' . lo_em_progress( $flow ) . '</div>';
		}
		echo '<div style="padding:24px 0 8px;">' . lo_em_cta( $flow, $order ) . '</div>';
		echo '</div>';
	},
	1,
	4
);

add_action(
	'woocommerce_email_customer_details',
	function ( $order, $sent_to_admin, $plain_text, $email ) {
		if ( $plain_text || $sent_to_admin || ! lo_em_on() || ! $email instanceof WC_Email ) {
			return;
		}
		if ( ! in_array( $email->id, array( 'customer_completed_order', 'correios_automatico_delivered_email' ), true ) ) {
			return;
		}
		$box = 'background-color:#f3f6f0;border-radius:12px;padding:20px 18px;';
		$big = 'font-family:Manrope,Arial,Helvetica,sans-serif;font-weight:800;font-size:28px;line-height:1.2;color:#092b1e;';
		$sml = 'margin-top:6px;font-size:14px;line-height:1.5;color:#4e5b52;';
		echo '<h2 class="lo-h2" style="margin:32px 0 16px;">Sua compra está protegida</h2>';
		echo '<table class="lo-guar" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation"><tr>';
		echo '<td class="lo-guar-col" width="50%" valign="top" style="padding-right:6px;"><div style="' . $box . '"><div style="' . $big . '">30 dias</div><div style="' . $sml . '">para trocar ou devolver</div></div></td>';
		echo '<td class="lo-guar-col" width="50%" valign="top" style="padding-left:6px;"><div style="' . $box . '"><div style="' . $big . '">90 dias</div><div style="' . $sml . '">de garantia contra defeitos</div></div></td>';
		echo '</tr></table>';
	},
	60,
	4
);

function lo_em_help( $email ) {
	$flow  = lo_em_flow( $email );
	$title = 'Precisa de ajuda?';
	if ( $flow ) {
		if ( 'track' === $flow['cta'] ) {
			$title = 'Algum problema na entrega?';
		} elseif ( 'shop' === $flow['cta'] ) {
			$title = 'Precisa de ajuda com a instalação?';
		} else {
			$title = 'Dúvidas sobre o pedido?';
		}
	}
	return $title;
}

function lo_em_reason( $email ) {
	if ( ! $email instanceof WC_Email ) {
		return 'Você recebeu este e-mail da LEDS ONE.';
	}
	if ( ! $email->is_customer_email() ) {
		return 'Notificação interna da loja.';
	}
	if ( $email->object instanceof WC_Order ) {
		return 'Você recebeu este e-mail porque fez um pedido na LEDS ONE.';
	}
	return 'Você recebeu este e-mail porque tem uma conta na LEDS ONE.';
}

function lo_em_sanitize_emails( $value ) {
	$out = array();
	foreach ( explode( ',', (string) $value ) as $addr ) {
		$addr = sanitize_email( trim( $addr ) );
		if ( $addr && is_email( $addr ) ) {
			$out[] = $addr;
		}
	}
	return implode( ', ', array_unique( $out ) );
}

add_action(
	'admin_init',
	function () {
		register_setting(
			'lo_em',
			'lo_em_live',
			array(
				'type'              => 'string',
				'default'           => 'no',
				'sanitize_callback' => function ( $v ) {
					return 'yes' === $v ? 'yes' : 'no';
				},
			)
		);
		register_setting(
			'lo_em',
			'lo_em_test_to',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'lo_em_sanitize_emails',
			)
		);
		register_setting(
			'lo_em',
			'lo_em_logo',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
			)
		);
	}
);

add_filter(
	'option_page_capability_lo_em',
	function () {
		return 'manage_woocommerce';
	}
);

add_action(
	'admin_menu',
	function () {
		add_options_page( 'E-mails LEDS ONE', 'E-mails LEDS ONE', 'manage_woocommerce', 'lo-emails', 'lo_em_settings_page' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=lo-emails' ) ) . '">Configurações</a>' );
		return $links;
	}
);

function lo_em_settings_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		return;
	}
	$test     = get_option( 'lo_em_test_to', '' );
	$fallback = get_option( 'woocommerce_email_from_address', '' );
	$emails   = function_exists( 'WC' ) ? WC()->mailer()->get_emails() : array();
	?>
	<div class="wrap">
		<h1>E-mails LEDS ONE</h1>
		<p>Enquanto o novo visual não estiver ativado para todos, ele aparece só na prévia do painel e nos e-mails enviados para os endereços de teste.</p>
		<form method="post" action="options.php">
			<?php settings_fields( 'lo_em' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row">Novo visual</th>
					<td><label><input type="checkbox" name="lo_em_live" value="yes" <?php checked( lo_em_is_live() ); ?>> Ativar para todos os clientes</label></td>
				</tr>
				<tr>
					<th scope="row"><label for="lo_em_test_to">Endereços de teste</label></th>
					<td><input type="text" class="regular-text" id="lo_em_test_to" name="lo_em_test_to" value="<?php echo esc_attr( $test ); ?>" placeholder="<?php echo esc_attr( $fallback ); ?>"><p class="description">Separe por vírgula. Vazio usa <?php echo esc_html( $fallback ); ?>.</p></td>
				</tr>
				<tr>
					<th scope="row"><label for="lo_em_logo">Logo do cabeçalho</label></th>
					<td><input type="url" class="regular-text" id="lo_em_logo" name="lo_em_logo" value="<?php echo esc_attr( get_option( 'lo_em_logo', '' ) ); ?>"><p class="description">PNG para fundo escuro.</p></td>
				</tr>
			</table>
			<?php submit_button( 'Salvar' ); ?>
		</form>
		<?php if ( $emails ) : ?>
			<h2>Prévias</h2>
			<ul>
				<?php foreach ( $emails as $key => $mail ) : ?>
					<li><a href="<?php echo esc_url( wp_nonce_url( admin_url( '?preview_woocommerce_mail=true&type=' . rawurlencode( $key ) ), 'preview-mail' ) ); ?>" target="_blank"><?php echo esc_html( $mail->get_title() ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}
