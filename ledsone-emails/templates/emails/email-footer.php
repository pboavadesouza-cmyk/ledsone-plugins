<?php
/**
 * Desenvolvido por Paulo Sergio
 * pboavadesouza@gmail.com
 */

defined( 'ABSPATH' ) || exit;

$lo_email = ( isset( $email ) && $email instanceof WC_Email ) ? $email : ( $GLOBALS['lo_em_state']['email'] ?? null );
$lo_help  = $lo_email instanceof WC_Email && $lo_email->is_customer_email();
?>
</div>
</td>
</tr>
<?php if ( $lo_help ) : ?>
<tr>
<td class="lo-pad lo-help-wrap">
<table class="lo-help" width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="lo-help-cell">
<div class="lo-help-title"><?php echo esc_html( lo_em_help( $lo_email ) ); ?></div>
<div class="lo-help-text">Fale com a gente pelo WhatsApp <a href="<?php echo esc_url( 'https://wa.me/' . LO_EM_WA ); ?>" target="_blank" style="color:#397e26;font-weight:700;text-decoration:none;"><?php echo esc_html( LO_EM_WA_LABEL ); ?></a>, de segunda a sexta, das 8h às 18h.</div>
</td>
</tr>
</table>
</td>
</tr>
<?php endif; ?>
<tr>
<td class="lo-foot lo-pad">
<div class="lo-foot-name">LEDS ONE · Distribuidores exclusivos INTERONE</div>
<div>Zona 7 · Maringá - PR · <a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" style="color:#9ee35d;text-decoration:none;">ledsone.com.br</a></div>
<div class="lo-foot-reason"><?php echo esc_html( lo_em_reason( $lo_email ) ); ?></div>
</td>
</tr>
</table>
<table class="lo-sign" width="600" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="lo-credit" align="center">Design e desenvolvimento por <a href="mailto:pboavadesouza@gmail.com" style="color:#66756b;text-decoration:underline;">Paulo Sergio</a></td>
</tr>
</table>
</td>
</tr>
</table>
</body>
</html>
