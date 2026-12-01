<?php
/**
 * Plugin Name: LEDS ONE - Bônus Black Friday
 * Description: Gera e envia por e-mail um cupom exclusivo de bonificação para pedidos com Módulos Chocolate nas quantidades da promoção.
 * Version: 1.0.0
 * Author: Paulo Sergio
 * Author URI: mailto:pboavadesouza@gmail.com
 * Requires Plugins: woocommerce
 * WC requires at least: 7.0
 *
 * Desenvolvido por Paulo Sergio
 */

defined('ABSPATH') || exit;

final class LedsOne_Bonus_BF
{
    const OPT        = 'ledsone_bonus_bf';
    const META_CODE  = '_ledsone_bonus_cupom';
    const META_VALOR = '_ledsone_bonus_valor';
    const META_QTD   = '_ledsone_bonus_qtd';
    const META_ORDER = '_ledsone_bonus_pedido';

    public static function init()
    {
        add_action('before_woocommerce_init', [__CLASS__, 'hpos']);
        add_action('plugins_loaded', [__CLASS__, 'boot']);
    }

    public static function hpos()
    {
        if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }

    public static function boot()
    {
        if (!class_exists('WooCommerce')) {
            return;
        }

        add_action('woocommerce_order_status_processing', [__CLASS__, 'on_paid'], 20, 1);
        add_action('woocommerce_order_status_completed', [__CLASS__, 'on_paid'], 20, 1);
        add_action('woocommerce_order_status_cancelled', [__CLASS__, 'on_cancel'], 20, 1);
        add_action('woocommerce_order_status_refunded', [__CLASS__, 'on_cancel'], 20, 1);
        add_action('woocommerce_order_status_failed', [__CLASS__, 'on_cancel'], 20, 1);

        add_action('woocommerce_email_before_order_table', [__CLASS__, 'email_block'], 5, 4);

        add_filter('woocommerce_order_actions', [__CLASS__, 'order_actions'], 10, 2);
        add_action('woocommerce_order_action_ledsone_bonus_gerar', [__CLASS__, 'action_generate']);
        add_action('woocommerce_order_action_ledsone_bonus_reenviar', [__CLASS__, 'action_resend']);

        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
    }

    public static function settings()
    {
        $defaults = [
            'ativo'        => 'yes',
            'produtos'     => '',
            'faixa1_qtd'   => 800,
            'faixa1_valor' => 200,
            'faixa2_qtd'   => 1600,
            'faixa2_valor' => 500,
        ];
        $saved = get_option(self::OPT, []);

        return wp_parse_args(is_array($saved) ? $saved : [], $defaults);
    }

    private static function configured_ids()
    {
        $raw = (string) self::settings()['produtos'];
        $ids = array_filter(array_map('absint', preg_split('/[\s,;]+/', $raw)));

        return array_values(array_unique($ids));
    }

    private static function is_chocolate($item, array $ids)
    {
        $pid = (int) $item->get_product_id();
        if (!$pid) {
            return false;
        }
        if ($ids) {
            return in_array($pid, $ids, true);
        }
        $product = wc_get_product($pid);

        return $product && stripos($product->get_name(), 'chocolate') !== false;
    }

    public static function count_chocolate($order)
    {
        $ids   = self::configured_ids();
        $total = 0;
        $found = [];

        foreach ($order->get_items() as $item_id => $item) {
            if (!self::is_chocolate($item, $ids)) {
                continue;
            }
            $qty = (int) $item->get_quantity() - abs((int) $order->get_qty_refunded_for_item($item_id));
            if ($qty > 0) {
                $total  += $qty;
                $found[] = (int) $item->get_product_id();
            }
        }

        return [$total, array_values(array_unique(array_merge($ids, $found)))];
    }

    public static function bonus_for($qty)
    {
        $s = self::settings();
        if ($qty >= (int) $s['faixa2_qtd'] && (float) $s['faixa2_valor'] > 0) {
            return (float) $s['faixa2_valor'];
        }
        if ($qty >= (int) $s['faixa1_qtd'] && (float) $s['faixa1_valor'] > 0) {
            return (float) $s['faixa1_valor'];
        }

        return 0.0;
    }

    private static function money($valor)
    {
        return 'R$ ' . number_format((float) $valor, 2, ',', '.');
    }

    private static function words()
    {
        return ['NEON', 'INTERONE', 'DIODO', 'LUMEN', 'LED', 'CHIP', 'PIXEL', 'FOTON', 'LASER', 'VOLT', 'WATT', 'LENTE', 'PRISMA', 'BRILHO'];
    }

    private static function code_exists($code)
    {
        global $wpdb;

        return (bool) $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_coupon' AND post_title = %s LIMIT 1",
            $code
        ));
    }

    private static function unique_code()
    {
        $words = self::words();
        $last  = count($words) - 1;

        for ($i = 0; $i < 60; $i++) {
            $code = $words[random_int(0, $last)] . random_int(1, 999);
            if (!self::code_exists($code)) {
                return $code;
            }
        }

        do {
            $code = $words[random_int(0, $last)] . random_int(1000, 99999);
        } while (self::code_exists($code));

        return $code;
    }

    private static function coupon_id($code)
    {
        global $wpdb;

        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_coupon' AND post_title = %s ORDER BY ID DESC LIMIT 1",
            $code
        ));
    }

    public static function on_paid($order_id)
    {
        if (self::settings()['ativo'] !== 'yes') {
            return;
        }
        $order = wc_get_order($order_id);
        if (!$order || $order->get_meta(self::META_CODE)) {
            if ($order) {
                self::issue($order, false);
            }
            return;
        }
        $code = self::issue($order, false);
        if (!$code) {
            return;
        }
        $class = $order->has_status('completed') ? 'WC_Email_Customer_Completed_Order' : 'WC_Email_Customer_Processing_Order';
        $mails = WC()->mailer()->get_emails();
        $confirmation_on = isset($mails[$class]) && $mails[$class]->is_enabled();

        if ($confirmation_on) {
            $order->add_order_note(sprintf('Bônus Black Friday: o cupom %s vai junto no e-mail de confirmação do pedido.', $code));
        } else {
            self::send_and_note($order, $code);
        }
    }

    public static function issue($order, $manual)
    {
        $existing = (string) $order->get_meta(self::META_CODE);
        if ($existing) {
            $cid = self::coupon_id($existing);
            if ($cid && get_post_status($cid) !== 'publish') {
                wp_update_post(['ID' => $cid, 'post_status' => 'publish']);
                $order->add_order_note(sprintf('Bônus Black Friday: cupom %s reativado.', $existing));
            } elseif ($manual) {
                $order->add_order_note(sprintf('Bônus Black Friday: este pedido já tem o cupom %s.', $existing));
            }
            return '';
        }

        $lock = 'ledsone_bonus_lock_' . $order->get_id();
        if (get_transient($lock)) {
            return '';
        }
        set_transient($lock, 1, MINUTE_IN_SECONDS);

        list($qty, $exclude) = self::count_chocolate($order);
        $valor = self::bonus_for($qty);

        if ($valor <= 0) {
            if ($manual) {
                $order->add_order_note(sprintf(
                    'Bônus Black Friday: pedido com %d Módulos Chocolate, abaixo do mínimo de %d. Cupom não gerado.',
                    $qty,
                    (int) self::settings()['faixa1_qtd']
                ));
            }
            delete_transient($lock);
            return '';
        }

        $email = $order->get_billing_email();
        if (!is_email($email)) {
            $order->add_order_note('Bônus Black Friday: o pedido não tem e-mail válido. Preencha o e-mail de cobrança e use a ação "Gerar bônus Black Friday".');
            delete_transient($lock);
            return '';
        }

        $code   = self::unique_code();
        $coupon = new WC_Coupon();
        $coupon->set_code($code);
        $coupon->set_discount_type('fixed_cart');
        $coupon->set_amount($valor);
        $coupon->set_usage_limit(1);
        $coupon->set_usage_limit_per_user(1);
        $coupon->set_individual_use(false);
        $coupon->set_email_restrictions([$email]);
        $coupon->set_excluded_product_ids($exclude);
        $coupon->set_description(sprintf(
            'Bônus Black Friday - pedido #%s (%d Módulos Chocolate)',
            $order->get_order_number(),
            $qty
        ));
        $coupon->update_meta_data(self::META_ORDER, $order->get_id());
        $coupon->save();

        $order->update_meta_data(self::META_CODE, $code);
        $order->update_meta_data(self::META_VALOR, $valor);
        $order->update_meta_data(self::META_QTD, $qty);
        $order->save();

        $order->add_order_note(sprintf(
            'Bônus Black Friday: cupom %s de %s gerado para %s (%d Módulos Chocolate).',
            $code,
            self::money($valor),
            $email,
            $qty
        ));

        delete_transient($lock);

        return $code;
    }

    public static function on_cancel($order_id)
    {
        $order = wc_get_order($order_id);
        if (!$order) {
            return;
        }
        $code = (string) $order->get_meta(self::META_CODE);
        if (!$code) {
            return;
        }
        $cid = self::coupon_id($code);
        if (!$cid) {
            return;
        }
        $coupon = new WC_Coupon($cid);
        if ($coupon->get_usage_count() > 0) {
            $order->add_order_note(sprintf('Bônus Black Friday: atenção, o cupom %s já foi utilizado pelo cliente e não pôde ser anulado.', $code));
            return;
        }
        if (get_post_status($cid) === 'publish') {
            wp_update_post(['ID' => $cid, 'post_status' => 'draft']);
            $order->add_order_note(sprintf('Bônus Black Friday: cupom %s anulado porque o pedido foi %s.', $code, wc_get_order_status_name($order->get_status())));
        }
    }

    private static function coupon_html($order)
    {
        $code  = (string) $order->get_meta(self::META_CODE);
        $valor = (float) $order->get_meta(self::META_VALOR);
        $loja  = esc_url(wc_get_page_permalink('shop'));

        ob_start();
        ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
    <tr>
        <td align="center" style="border:2px dashed #1a8f3c;border-radius:10px;background:#f2fbf4;padding:24px 16px;">
            <p style="margin:0 0 10px;font-size:16px;font-weight:700;color:#1a8f3c;">Bônus Black Friday</p>
            <p style="margin:0;font-size:32px;line-height:1.2;font-weight:700;letter-spacing:4px;color:#1a8f3c;font-family:Arial,Helvetica,sans-serif;"><?php echo esc_html($code); ?></p>
            <p style="margin:10px 0 12px;font-size:18px;font-weight:700;color:#222222;">vale <?php echo esc_html(self::money($valor)); ?></p>
            <p style="margin:0 0 18px;font-size:14px;color:#555555;">Use em qualquer outro produto, no site ou pelo WhatsApp.</p>
            <a href="<?php echo $loja; ?>" style="display:inline-block;background:#1a8f3c;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 26px;border-radius:8px;">Usar meu cupom</a>
        </td>
    </tr>
</table>
        <?php
        return ob_get_clean();
    }

    private static function coupon_text($order)
    {
        return "BÔNUS BLACK FRIDAY\n"
            . $order->get_meta(self::META_CODE) . ' - vale ' . self::money($order->get_meta(self::META_VALOR)) . "\n"
            . "Use em qualquer outro produto, no site ou pelo WhatsApp.\n\n";
    }

    public static function email_block($order, $sent_to_admin = false, $plain_text = false, $email = null)
    {
        if ($sent_to_admin || !$order instanceof WC_Order || !is_object($email)) {
            return;
        }
        if (!in_array($email->id, ['customer_processing_order', 'customer_completed_order'], true)) {
            return;
        }
        if (!$order->get_meta(self::META_CODE) && $order->is_paid() && self::settings()['ativo'] === 'yes') {
            self::issue($order, false);
        }
        if (!$order->get_meta(self::META_CODE)) {
            return;
        }
        $cid = self::coupon_id((string) $order->get_meta(self::META_CODE));
        if (!$cid || get_post_status($cid) !== 'publish') {
            return;
        }
        echo $plain_text ? self::coupon_text($order) : self::coupon_html($order);
    }

    private static function send($order)
    {
        $mailer  = WC()->mailer();
        $nome    = trim($order->get_billing_first_name()) ?: 'cliente';
        $heading = 'Seu bônus Black Friday chegou!';
        $subject = sprintf('Seu cupom de %s da Black Friday LEDS ONE', self::money($order->get_meta(self::META_VALOR)));

        $body = '<p>Olá, ' . esc_html($nome) . '!</p>'
            . self::coupon_html($order);

        $message = $mailer->wrap_message($heading, $body);
        $styler  = new WC_Email();
        $message = apply_filters('woocommerce_mail_content', $styler->style_inline($message));

        return (bool) $mailer->send($order->get_billing_email(), $subject, $message);
    }

    private static function send_and_note($order, $code)
    {
        $sent = self::send($order);
        $order->add_order_note(sprintf(
            'Bônus Black Friday: %s',
            $sent ? 'e-mail com o cupom ' . $code . ' enviado ao cliente.' : 'falha ao enviar o e-mail do cupom ' . $code . '; use a ação "Reenviar e-mail do bônus Black Friday".'
        ));
    }

    public static function order_actions($actions, $order = null)
    {
        if (!$order instanceof WC_Order) {
            global $theorder;
            $order = $theorder;
        }
        if (!$order instanceof WC_Order) {
            return $actions;
        }
        if ($order->get_meta(self::META_CODE)) {
            $actions['ledsone_bonus_reenviar'] = 'Reenviar e-mail do bônus Black Friday';
        } else {
            $actions['ledsone_bonus_gerar'] = 'Gerar bônus Black Friday';
        }

        return $actions;
    }

    public static function action_generate($order)
    {
        if (self::settings()['ativo'] !== 'yes') {
            $order->add_order_note('Bônus Black Friday: a promoção está desligada. Ligue em WooCommerce > Bônus Black Friday para gerar o cupom.');
            return;
        }
        $code = self::issue($order, true);
        if ($code) {
            self::send_and_note($order, $code);
        }
    }

    public static function action_resend($order)
    {
        $code = (string) $order->get_meta(self::META_CODE);
        if ($code) {
            self::send_and_note($order, $code);
        }
    }

    public static function menu()
    {
        add_submenu_page('woocommerce', 'Bônus Black Friday', 'Bônus Black Friday', 'manage_woocommerce', 'ledsone-bonus-bf', [__CLASS__, 'page']);
    }

    public static function register_settings()
    {
        register_setting('ledsone_bonus_bf_group', self::OPT, [
            'type'              => 'array',
            'sanitize_callback' => [__CLASS__, 'sanitize'],
        ]);
    }

    public static function sanitize($in)
    {
        $in = is_array($in) ? $in : [];

        return [
            'ativo'        => !empty($in['ativo']) ? 'yes' : 'no',
            'produtos'     => implode(', ', array_filter(array_map('absint', preg_split('/[\s,;]+/', (string) ($in['produtos'] ?? ''))))),
            'faixa1_qtd'   => max(1, absint($in['faixa1_qtd'] ?? 800)),
            'faixa1_valor' => max(0, (float) str_replace(',', '.', (string) ($in['faixa1_valor'] ?? 200))),
            'faixa2_qtd'   => max(1, absint($in['faixa2_qtd'] ?? 1600)),
            'faixa2_valor' => max(0, (float) str_replace(',', '.', (string) ($in['faixa2_valor'] ?? 500))),
        ];
    }

    public static function page()
    {
        if (!current_user_can('manage_woocommerce')) {
            return;
        }
        $s   = self::settings();
        $ids = self::configured_ids();
        $opt = self::OPT;

        if ($ids) {
            $products = array_filter(array_map('wc_get_product', $ids));
        } else {
            $products = array_filter(wc_get_products(['limit' => 50, 'status' => 'publish', 's' => 'chocolate']), function ($p) {
                return stripos($p->get_name(), 'chocolate') !== false;
            });
        }
        ?>
<div class="wrap">
    <h1>Bônus Black Friday</h1>
    <p>Quando o pagamento de um pedido é confirmado e ele tem a quantidade mínima de Módulos Chocolate (somando todas as cores), o cupom exclusivo com o valor da bonificação vai junto no e-mail de confirmação do pedido.</p>
    <form method="post" action="options.php">
        <?php settings_fields('ledsone_bonus_bf_group'); ?>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row">Promoção</th>
                <td><label><input type="checkbox" name="<?php echo esc_attr($opt); ?>[ativo]" value="1" <?php checked($s['ativo'], 'yes'); ?>> Ligada</label></td>
            </tr>
            <tr>
                <th scope="row"><label for="lo-prod">IDs dos produtos Módulo Chocolate</label></th>
                <td>
                    <input id="lo-prod" type="text" class="regular-text" name="<?php echo esc_attr($opt); ?>[produtos]" value="<?php echo esc_attr($s['produtos']); ?>" placeholder="Ex.: 123, 456">
                    <p class="description">Deixe em branco para reconhecer automaticamente os produtos com "Chocolate" no nome.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Faixa 1</th>
                <td>
                    A partir de <input type="number" min="1" step="1" style="width:100px" name="<?php echo esc_attr($opt); ?>[faixa1_qtd]" value="<?php echo esc_attr($s['faixa1_qtd']); ?>"> unidades,
                    cupom de R$ <input type="text" style="width:90px" name="<?php echo esc_attr($opt); ?>[faixa1_valor]" value="<?php echo esc_attr(number_format((float) $s['faixa1_valor'], 2, ',', '')); ?>">
                </td>
            </tr>
            <tr>
                <th scope="row">Faixa 2</th>
                <td>
                    A partir de <input type="number" min="1" step="1" style="width:100px" name="<?php echo esc_attr($opt); ?>[faixa2_qtd]" value="<?php echo esc_attr($s['faixa2_qtd']); ?>"> unidades,
                    cupom de R$ <input type="text" style="width:90px" name="<?php echo esc_attr($opt); ?>[faixa2_valor]" value="<?php echo esc_attr(number_format((float) $s['faixa2_valor'], 2, ',', '')); ?>">
                </td>
            </tr>
        </table>
        <?php submit_button('Salvar'); ?>
    </form>

    <h2>Produtos que contam para o bônus</h2>
    <?php if ($products) : ?>
        <ul style="list-style:disc;padding-left:20px;">
            <?php foreach ($products as $p) : ?>
                <li><?php echo esc_html($p->get_name()); ?> (ID <?php echo (int) $p->get_id(); ?>)</li>
            <?php endforeach; ?>
        </ul>
    <?php else : ?>
        <p><strong>Nenhum produto encontrado.</strong> Informe os IDs acima.</p>
    <?php endif; ?>

    <p>Para pedidos fechados pelo WhatsApp, abra o pedido e use a ação <strong>Gerar bônus Black Friday</strong>, caso o cupom não tenha sido gerado automaticamente.</p>
</div>
        <?php
    }
}

LedsOne_Bonus_BF::init();
