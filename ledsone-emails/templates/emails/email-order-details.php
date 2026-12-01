<?php
/**
 * Desenvolvido por Paulo Sergio
 * pboavadesouza@gmail.com
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_before_order_table', $order, $sent_to_admin, $plain_text, $email );

$lo_totals = $order->get_order_item_totals();
$lo_grand  = null;
if ( isset( $lo_totals['order_total'] ) ) {
	$lo_grand = $lo_totals['order_total'];
	unset( $lo_totals['order_total'] );
}
$lo_created = $order->get_date_created();
?>
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation" style="margin-top:24px;">
<tr>
<td class="lo-divider" height="1">&nbsp;</td>
</tr>
</table>
<table class="lo-sum-head" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation" style="margin-top:32px;">
<tr>
<td valign="bottom"><h2 class="lo-h2" style="margin:0;">Resumo do pedido</h2></td>
<td class="lo-date" valign="bottom" align="right">
<?php
if ( $sent_to_admin ) {
	echo '<a class="link" href="' . esc_url( $order->get_edit_order_url() ) . '">Pedido #' . esc_html( $order->get_order_number() ) . '</a> · ';
}
if ( $lo_created ) {
	echo '<time datetime="' . esc_attr( $lo_created->format( 'c' ) ) . '">' . esc_html( wc_format_datetime( $lo_created ) ) . '</time>';
}
?>
</td>
</tr>
</table>
<table class="lo-items" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<?php
echo wc_get_email_order_items(
	$order,
	array(
		'show_sku'      => $sent_to_admin,
		'show_image'    => true,
		'image_size'    => array( 120, 120 ),
		'plain_text'    => $plain_text,
		'sent_to_admin' => $sent_to_admin,
	)
);
?>
</table>
<?php if ( $lo_totals ) : ?>
<table class="lo-totals" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<?php foreach ( $lo_totals as $lo_key => $lo_total ) : ?>
<tr class="order-totals order-totals-<?php echo esc_attr( $lo_total['type'] ?? $lo_key ); ?>">
<td class="lo-tl"><?php echo wp_kses_post( rtrim( trim( $lo_total['label'] ), ':' ) ); ?></td>
<td class="lo-tv<?php echo 'discount' === $lo_key ? ' lo-tv-disc' : ''; ?>" align="right"><?php echo wp_kses_post( $lo_total['value'] ); ?></td>
</tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ( $lo_grand ) : ?>
<table class="lo-total-box" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="lo-total-l"><?php echo wp_kses_post( rtrim( trim( $lo_grand['label'] ), ':' ) ); ?></td>
<td class="lo-total-v" align="right"><?php echo wp_kses_post( $lo_grand['value'] ); ?></td>
</tr>
</table>
<?php endif; ?>
<?php if ( $order->get_customer_note() ) : ?>
<div class="lo-note"><b>Observação do pedido</b><br><?php echo wp_kses( nl2br( wc_wptexturize_order_note( $order->get_customer_note() ) ), array( 'br' => array() ) ); ?></div>
<?php endif; ?>
<?php
do_action( 'woocommerce_email_after_order_table', $order, $sent_to_admin, $plain_text, $email );
