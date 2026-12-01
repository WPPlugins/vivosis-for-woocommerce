<?php
/**
 * Plugin Name:       Vivosis for WooCommerce
 * Plugin URI:        https://dev.vivosis.com/entegrasyonlar/woocommerce
 * Description:       WooCommerce siparişlerini tek tıkla Vivosis'e satış faturası olarak işler; müşteriyi cari açar, e-Fatura / e-Arşiv (internet satışı) gönderir ve fatura PDF'ini siparişe ekler.
 * Version:           1.0.1
 * Author:            Vivosis
 * Author URI:        https://vivosis.com
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 6.0
 * WC tested up to:   11.3
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vivosis-for-woocommerce
 */
if (!defined('ABSPATH')) { exit; }

define('VIVOSIS_WC_SURUM', '1.0.1');
define('VIVOSIS_WC_DOSYA', __FILE__);

require_once __DIR__ . '/includes/class-vivosis-api.php';
require_once __DIR__ . '/includes/class-vivosis-wc.php';

// WooCommerce yüksek performanslı sipariş tablosu (HPOS) uyumu
add_action('before_woocommerce_init', function () {
	if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
	}
});

add_action('plugins_loaded', function () {
	if (!class_exists('WooCommerce')) {
		add_action('admin_notices', function () {
			echo '<div class="notice notice-error"><p><b>Vivosis for WooCommerce:</b> bu eklenti için WooCommerce kurulu ve etkin olmalıdır.</p></div>';
		});
		return;
	}
	Vivosis_WC::baslat();
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($l) {
	array_unshift($l, '<a href="' . esc_url(admin_url('admin.php?page=vivosis')) . '">Ayarlar</a>');
	return $l;
});
