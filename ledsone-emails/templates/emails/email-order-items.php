<?php
/**
 * Desenvolvido por Paulo Sergio
 * pboavadesouza@gmail.com
 */

defined( 'ABSPATH' ) || exit;

foreach ( $items as $item_id => $item ) :
	$product       = $item->get_product();
	$sku           = '';
	$purchase_note = '';
	$image         = '';

	if ( ! apply_filters( 'woocommerce_order_item_visible', true, $item ) ) {
		continue;
	}

	if ( is_object( $product ) ) {
		$sku           = $product->get_sku();
		$purchase_note = $product->get_purchase_note();
		$image         = $product->get_image(
			$image_size,
			array(
				'width'  => '56',
				'height' => '56',
				'style'  => 'display:block;width:56px;height:56px;object-fit:contain;border:0;',
			)
		);
	}

	$qty          = $item->get_quantity();
	$refunded_qty = $order->get_qty_refunded_for_item( $item_id );
	if ( $refunded_qty ) {
		$qty_display = '<del>' . esc_html( $qty ) . '</del> <ins>' . esc_html( $qty - ( $refunded_qty * -1 ) ) . '</ins>';
	} else {
		$qty_display = esc_html( $qty );
	}
	$quantity = apply_filters( 'woocommerce_email_order_item_quantity', $qty_display, $item );

	$item_meta = wc_display_item_meta(
		$item,
		array(
			'before'       => '',
			'after'        => '',
			'separator'    => ' · ',
			'echo'         => false,
			'label_before' => '<span>',
			'label_after'  => ':</span> ',
			'autop'        => false,
		)
	);
	?>
	<tr class="lo-item <?php echo esc_attr( apply_filters( 'woocommerce_order_item_class', 'order_item', $item, $order ) ); ?>">
		<?php if ( $show_image ) : ?>
		<td class="lo-item-img" width="80" valign="middle">
			<div style="width:64px;height:64px;border:1px solid #e3eae3;border-radius:10px;background-color:#ffffff;padding:4px;box-sizing:border-box;">
				<?php echo wp_kses_post( apply_filters( 'woocommerce_order_item_thumbnail', $image, $item ) ); ?>
			</div>
		</td>
		<?php endif; ?>
		<td class="lo-item-info" valign="middle">
			<div class="lo-item-name">
				<?php
				echo wp_kses_post( apply_filters( 'woocommerce_order_item_name', $item->get_name(), $item, false ) );
				if ( $show_sku && $sku ) {
					echo wp_kses_post( ' (#' . $sku . ')' );
				}
				?>
			</div>
			<?php do_action( 'woocommerce_order_item_meta_start', $item_id, $item, $order, $plain_text ); ?>
			<div class="lo-item-meta">
				<?php
				$lo_parts = array();
				if ( $item_meta ) {
					$lo_parts[] = wp_kses(
						$item_meta,
						array(
							'br'   => array(),
							'span' => array(),
							'a'    => array(
								'href'   => true,
								'target' => true,
								'rel'    => true,
								'title'  => true,
							),
						)
					);
				}
				if ( '' !== $quantity ) {
					$lo_parts[] = wp_kses_post( $quantity ) . ' un.';
				}
				echo implode( ' · ', $lo_parts );
				?>
			</div>
			<?php do_action( 'woocommerce_order_item_meta_end', $item_id, $item, $order, $plain_text ); ?>
		</td>
		<td class="lo-item-price" valign="middle" align="right"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?></td>
	</tr>
	<?php if ( $show_purchase_note && $purchase_note ) : ?>
	<tr>
		<td colspan="3" class="lo-item-meta" style="padding:0 0 16px;"><?php echo wp_kses_post( wpautop( do_shortcode( $purchase_note ) ) ); ?></td>
	</tr>
	<?php endif; ?>
<?php endforeach; ?>
