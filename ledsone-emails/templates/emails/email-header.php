<?php
/**
 * Desenvolvido por Paulo Sergio
 * pboavadesouza@gmail.com
 */

defined( 'ABSPATH' ) || exit;

$lo_email = ( isset( $email ) && $email instanceof WC_Email ) ? $email : ( $GLOBALS['lo_em_state']['email'] ?? null );
$lo_order = ( $lo_email && $lo_email->object instanceof WC_Order ) ? $lo_email->object : null;
$lo_meta  = lo_em_meta( $lo_email, $lo_order, isset( $email_heading ) ? $email_heading : '' );
$lo_logo  = lo_em_logo();
$lo_store = get_bloginfo( 'name', 'display' );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=<?php bloginfo( 'charset' ); ?>" />
<meta content="width=device-width, initial-scale=1.0" name="viewport">
<title><?php echo esc_html( $lo_store ); ?></title>
</head>
<body class="lo-body" leftmargin="0" marginwidth="0" topmargin="0" marginheight="0" offset="0">
<table class="lo-bg" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="lo-outer" align="center" valign="top">
<table class="lo-card" width="600" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="lo-head lo-pad">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td valign="middle">
<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" style="text-decoration:none;">
<?php if ( $lo_logo ) : ?>
<img class="lo-logo" src="<?php echo esc_url( $lo_logo ); ?>" width="140" alt="<?php echo esc_attr( $lo_store ); ?>" />
<?php else : ?>
<span class="lo-logo-text"><?php echo esc_html( $lo_store ); ?></span>
<?php endif; ?>
</a>
</td>
<?php if ( $lo_order ) : ?>
<td class="lo-head-num" valign="middle" align="right">
<div class="lo-head-label">Pedido</div>
<div class="lo-head-value">#<?php echo esc_html( $lo_order->get_order_number() ); ?></div>
</td>
<?php endif; ?>
</tr>
</table>
</td>
</tr>
<tr>
<td class="lo-stripe" height="4">&nbsp;</td>
</tr>
<tr>
<td class="lo-main lo-pad" valign="top">
<?php if ( $lo_meta['pill'] ) : ?>
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="lo-pill"><?php echo esc_html( $lo_meta['pill'] ); ?></td>
</tr>
</table>
<?php endif; ?>
<?php if ( $lo_meta['title'] ) : ?>
<h1 class="lo-title"><?php echo esc_html( $lo_meta['title'] ); ?></h1>
<?php endif; ?>
<div class="lo-content">
