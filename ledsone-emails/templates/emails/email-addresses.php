<?php
/**
 * Desenvolvido por Paulo Sergio
 * pboavadesouza@gmail.com
 */

defined( 'ABSPATH' ) || exit;

$address  = $order->get_formatted_billing_address();
$shipping = $order->get_formatted_shipping_address();
$lo_ship  = ! wc_ship_to_billing_address_only() && $order->needs_shipping_address() && $shipping;
?>
<table id="addresses" class="lo-addr" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<?php if ( $lo_ship ) : ?>
<td class="lo-addr-col" width="50%" valign="top">
<div class="lo-label">Entrega</div>
<address class="address">
<?php echo wp_kses_post( $shipping ); ?>
<?php if ( $order->get_shipping_phone() ) : ?>
<br /><?php echo wc_make_phone_clickable( $order->get_shipping_phone() ); ?>
<?php endif; ?>
<?php do_action( 'woocommerce_email_customer_address_section', 'shipping', $order, $sent_to_admin, false ); ?>
</address>
</td>
<?php endif; ?>
<td class="lo-addr-col" width="50%" valign="top">
<div class="lo-label">Cobrança</div>
<address class="address">
<?php echo wp_kses_post( $address ? $address : esc_html__( 'N/A', 'woocommerce' ) ); ?>
<?php if ( $order->get_billing_phone() ) : ?>
<br /><?php echo wc_make_phone_clickable( $order->get_billing_phone() ); ?>
<?php endif; ?>
<?php if ( $order->get_billing_email() ) : ?>
<br /><?php echo esc_html( $order->get_billing_email() ); ?>
<?php endif; ?>
<?php do_action( 'woocommerce_email_customer_address_section', 'billing', $order, $sent_to_admin, false ); ?>
</address>
</td>
</tr>
</table>
