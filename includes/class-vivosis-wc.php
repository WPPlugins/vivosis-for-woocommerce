<?php
/**
 * Vivosis Ön Muhasebe — WooCommerce tarafı: ayarlar (WooCommerce › Vivosis), sipariş kutusu, fatura / e-belge / PDF.
 * Sipariş bilgisi sipariş meta alanlarında tutulur (_vivosis_*), HPOS ile uyumludur.
 */
if (!defined('ABSPATH')) { exit; }

class Vivosis_WC {
	const INDIR_URL = 'https://vivosis.com/indir';
	const KAYIT_URL = 'https://vivosis.com/ucretsiz-deneme';
	const SECENEK   = 'vivosis_ayarlar';
	const YETKI     = 'edit_shop_orders';

	public static function baslat() {
		add_action('admin_menu', array(__CLASS__, 'menu'), 60);
		add_action('admin_post_vivosis_kaydet', array(__CLASS__, 'kaydet'));
		add_action('admin_post_vivosis_pdf', array(__CLASS__, 'pdf_indir'));
		add_action('wp_ajax_vivosis_test', array(__CLASS__, 'ajax_test'));
		add_action('wp_ajax_vivosis_fatura', array(__CLASS__, 'ajax_fatura'));
		add_action('wp_ajax_vivosis_ebelge', array(__CLASS__, 'ajax_ebelge'));
		add_action('wp_ajax_vivosis_pdf_getir', array(__CLASS__, 'ajax_pdf_getir'));
		add_action('add_meta_boxes', array(__CLASS__, 'kutu_ekle'), 30);
		add_action('admin_enqueue_scripts', array(__CLASS__, 'betikler'));
	}

	/** Form / kutu HTML'ini izin verilen etiketlerle süzüp basar */
	private static function yaz($html) {
		$ortak = array('class' => true, 'id' => true, 'style' => true, 'type' => true, 'name' => true, 'value' => true);
		echo wp_kses($html, array(
			'select' => $ortak, 'option' => array('value' => true, 'selected' => true),
			'input' => $ortak + array('placeholder' => true, 'autocomplete' => true),
			'div' => $ortak, 'p' => $ortak, 'span' => $ortak, 'b' => array(), 'br' => array(),
			'table' => $ortak, 'tr' => $ortak, 'td' => $ortak, 'button' => $ortak + array('data-order' => true, 'data-nonce' => true),
			'a' => $ortak + array('href' => true, 'target' => true, 'rel' => true),
		));
	}

	/** Betikler WordPress yöntemiyle: ayar sayfasında bağlantı testi, sipariş ekranında Vivosis kutusu */
	public static function betikler($hook) {
		$siparisEkrani = function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order';
		$ekran = function_exists('get_current_screen') ? get_current_screen() : null;
		$ayarSayfasi = strpos((string)$hook, 'vivosis') !== false;
		$siparis = $ekran && ($ekran->id === $siparisEkrani || $ekran->id === 'shop_order');
		if (!$ayarSayfasi && !$siparis) { return; }
		wp_register_script('vivosis-admin', false, array('jquery'), VIVOSIS_WC_SURUM, true);
		wp_enqueue_script('vivosis-admin');
		wp_localize_script('vivosis-admin', 'vivosisAyar', array('ajax' => admin_url('admin-ajax.php'), 'testNonce' => wp_create_nonce('vivosis_test'), 'siparisNonce' => wp_create_nonce('vivosis_siparis')));
		wp_add_inline_script('vivosis-admin', self::betik_metni());
	}

	private static function betik_metni() {
		return <<<'JS'
jQuery(function ($) {
	$('#vivosis-test').on('click', function () {
		var b = $(this), s = $('#vivosis-test-sonuc'), f = $('#vivosis-form');
		b.prop('disabled', true); s.css('color', '#50575e').text('Test ediliyor...');
		$.post(vivosisAyar.ajax, { action: 'vivosis_test', _wpnonce: vivosisAyar.testNonce,
			ortam: f.find('[name=ortam]').val(), client_id: f.find('[name=client_id]').val(), client_secret: f.find('[name=client_secret]').val() })
			.done(function (r) { s.css('color', r.success ? '#008a20' : '#d63638').text(r.data); })
			.fail(function () { s.css('color', '#d63638').text('Sunucu hatası.'); })
			.always(function () { b.prop('disabled', false); });
	});
	function islem(eylem, soru, yukleniyor) {
		if (soru && !confirm(soru)) { return; }
		var k = $('#vivosis-icerik'), oid = k.data('order');
		k.html('<p style="color:#646970;"><span class="spinner is-active" style="float:none;margin:0 6px 0 0;"></span></p>');
		k.find('p').append(document.createTextNode(yukleniyor));
		$.post(vivosisAyar.ajax, { action: eylem, order_id: oid, _wpnonce: vivosisAyar.siparisNonce })
			.done(function (r) {
				var d = r.data || {};
				if (d.html) { k.html(d.html); }
				var m = (d.uyari ? d.uyari + '\n' : '') + (d.mesaj || '');
				if (m) { alert(m); }
			})
			.fail(function () { alert('Sunucu hatası.'); location.reload(); });
	}
	$(document).on('click', '#vivosis-olustur', function () { islem('vivosis_fatura', 'Bu sipariş Vivosis\'e satış faturası olarak işlensin mi?', 'Fatura oluşturuluyor, lütfen bekleyin...'); });
	$(document).on('click', '#vivosis-gonder', function () { islem('vivosis_ebelge', 'Fatura e-Fatura / e-Arşiv olarak gönderilsin mi? (Vivosis kontörünüzden 1 düşer)', 'Gönderiliyor, lütfen bekleyin...'); });
	$(document).on('click', '#vivosis-pdf-getir', function () { islem('vivosis_pdf_getir', '', 'PDF getiriliyor...'); });
});
JS;
	}

	// ── Ayarlar ──
	public static function varsayilan() {
		return array(
			'durum' => '0', 'ortam' => 'live', 'client_id' => '', 'client_secret' => '',
			'ebelge' => '1', 'stok_eslestir' => '1', 'urun_kdv' => '20', 'kargo_kdv' => '20',
			'internet_satisi' => '1', 'web' => home_url(), 'kargo_unvan' => '', 'kargo_vkn' => '',
			'vergi_no_alani' => '', 'vergi_dairesi_alani' => '',
		);
	}

	public static function ayar($k = null) {
		$a = wp_parse_args((array)get_option(self::SECENEK, array()), self::varsayilan());
		return $k === null ? $a : (isset($a[$k]) ? $a[$k] : '');
	}

	public static function menu() {
		add_submenu_page('woocommerce', 'Vivosis Ön Muhasebe', 'Vivosis', 'manage_woocommerce', 'vivosis', array(__CLASS__, 'ayar_sayfasi'));
	}

	public static function kaydet() {
		if (!current_user_can('manage_woocommerce')) { wp_die('Yetkiniz yok.'); }
		check_admin_referer('vivosis_kaydet');
		$eski = self::ayar();
		$yeni = array();
		foreach (array_keys(self::varsayilan()) as $k) {
			$yeni[$k] = isset($_POST[$k]) ? sanitize_text_field(wp_unslash($_POST[$k])) : '';
		}
		if ($yeni['client_secret'] === '') { $yeni['client_secret'] = $eski['client_secret']; }   // boş bırakılırsa korunur
		$yeni['web'] = esc_url_raw($yeni['web']);
		update_option(self::SECENEK, $yeni, false);
		wp_safe_redirect(admin_url('admin.php?page=vivosis&kaydedildi=1'));
		exit;
	}

	public static function ayar_sayfasi() {
		if (!current_user_can('manage_woocommerce')) { return; }
		$a = self::ayar();
		$sec = function ($ad, $secenekler) use ($a) {
			$h = '<select name="' . esc_attr($ad) . '">';
			foreach ($secenekler as $d => $y) { $h .= '<option value="' . esc_attr($d) . '"' . selected((string)$a[$ad], (string)$d, false) . '>' . esc_html($y) . '</option>'; }
			return $h . '</select>';
		};
		$metin = function ($ad, $yer = '', $tur = 'text') use ($a) {
			$v = $tur === 'password' ? '' : $a[$ad];
			$ph = ($tur === 'password' && $a[$ad] !== '') ? '•••••••• (kayıtlı — değiştirmek için yazın)' : $yer;
			return '<input type="' . $tur . '" class="regular-text" name="' . esc_attr($ad) . '" value="' . esc_attr($v) . '" placeholder="' . esc_attr($ph) . '" autocomplete="' . ($tur === 'password' ? 'new-password' : 'off') . '">';
		};
		?>
		<div class="wrap">
			<h1>Vivosis Ön Muhasebe</h1>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız "kaydedildi" bildirimi gösterilir, veri işlenmez
			if (!empty($_GET['kaydedildi'])) { echo '<div class="notice notice-success is-dismissible"><p>Ayarlar kaydedildi.</p></div>'; }
			?>
			<div style="display:flex;flex-wrap:wrap;align-items:center;gap:18px;background:#fff;border:1px solid #0B6BC2;border-radius:6px;padding:16px 20px;margin:14px 0 6px;">
				<img src="<?php echo esc_url(plugins_url('assets/vivosis.png', VIVOSIS_WC_DOSYA)); ?>" alt="Vivosis" style="height:60px;max-width:200px;object-fit:contain;">
				<div style="flex:1 1 320px;min-width:0;">
					<div style="font-size:16px;font-weight:700;margin-bottom:4px;">Vivosis Ön Muhasebe Programı</div>
					<div style="color:#50575e;">Cari, stok, fatura, kasa, banka ve e-Fatura / e-Arşiv tek programda. Windows, Mac, telefon ve tarayıcıda çalışır; internet kesilse de kayıt yapılır. Sitenizin siparişleri tek tıkla Vivosis'e fatura olarak işlenir.</div>
				</div>
				<div style="display:flex;flex-direction:column;gap:8px;">
					<a href="<?php echo esc_url(self::INDIR_URL); ?>" target="_blank" rel="noopener" class="button button-primary button-hero" style="background:#0B6BC2;border-color:#0B6BC2;">Vivosis Programını İndir</a>
					<a href="<?php echo esc_url(self::KAYIT_URL); ?>" target="_blank" rel="noopener" class="button">Hesabınız yok mu? Ücretsiz deneyin</a>
				</div>
			</div>
			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" id="vivosis-form">
				<input type="hidden" name="action" value="vivosis_kaydet">
				<?php wp_nonce_field('vivosis_kaydet'); ?>
				<h2>API Bağlantısı</h2>
				<p>Vivosis programında <b>Ayarlar › API Uygulamaları › Yeni Uygulama</b> açın; kapsamlardan <b>Şirket, Cariler, Stoklar (okuma), Faturalar ve E-Fatura / e-Arşiv gönderme</b>yi işaretleyin. Verilen <b>Client ID</b> ve <b>Client Secret</b>'ı aşağıya yapıştırın.</p>
				<table class="form-table" role="presentation">
					<tr><th>Durum</th><td><?php self::yaz($sec('durum', array('1' => 'Aktif', '0' => 'Pasif'))); ?></td></tr>
					<tr><th>Ortam</th><td><?php self::yaz($sec('ortam', array('live' => 'Canlı (api.vivosis.com)', 'test' => 'Test (sandbox.vivosis.com)'))); ?>
						<p class="description">Gerçek faturalar için <b>Canlı</b>. Test ortamında kesilen faturalar resmi değildir ve kontör düşmez.</p></td></tr>
					<tr><th>Client ID</th><td><?php self::yaz($metin('client_id')); ?></td></tr>
					<tr><th>Client Secret</th><td><?php self::yaz($metin('client_secret', '', 'password')); ?></td></tr>
					<tr><th></th><td><button type="button" class="button" id="vivosis-test">Bağlantıyı Test Et</button> <span id="vivosis-test-sonuc" style="margin-left:10px;font-weight:600;"></span></td></tr>
				</table>
				<h2>Fatura</h2>
				<table class="form-table" role="presentation">
					<tr><th>e-Fatura / e-Arşiv Gönder</th><td><?php self::yaz($sec('ebelge', array('1' => 'Evet — fatura oluşunca hemen gönder (önerilen)', '0' => 'Hayır — yalnız Vivosis\'e işle, sonra elle gönderirim'))); ?>
						<p class="description">Tür müşterinin mükellefiyetine göre Vivosis tarafından belirlenir. Her gönderim Vivosis kontörünüzden 1 düşer; Vivosis'te e-Dönüşüm aktivasyonunuz yapılmış olmalıdır.</p></td></tr>
					<tr><th>Ürünleri Stokla Eşleştir</th><td><?php self::yaz($sec('stok_eslestir', array('1' => 'Evet — ürün stok kodu (SKU) Vivosis stok koduyla aynıysa stoktan düş', '0' => 'Hayır — ürünleri yalnız açıklama olarak yaz'))); ?></td></tr>
					<tr><th>Ürün KDV Oranı (%)</th><td><?php self::yaz($sec('urun_kdv', array('20' => '20', '10' => '10', '1' => '1', '0' => '0'))); ?>
						<p class="description">WooCommerce'te vergi hesaplaması kapalıysa fiyatlar KDV dahil sayılır ve bu oran kullanılır. Vergi açıksa her ürünün kendi oranı kullanılır.</p></td></tr>
					<tr><th>Kargo KDV Oranı (%)</th><td><?php self::yaz($sec('kargo_kdv', array('20' => '20', '10' => '10', '1' => '1', '0' => '0'))); ?></td></tr>
					<tr><th>Vergi / TC No Alanı</th><td><?php self::yaz($metin('vergi_no_alani', 'Boş: otomatik bul')); ?>
						<p class="description">Ödeme sayfasındaki vergi numarası / TC kimlik no alanının meta adı (ör. <code>billing_vergi_no</code>). Boş bırakılırsa yaygın adlar denenir.</p></td></tr>
					<tr><th>Vergi Dairesi Alanı</th><td><?php self::yaz($metin('vergi_dairesi_alani', 'Boş: otomatik bul')); ?></td></tr>
				</table>
				<h2>e-Arşiv İnternet Satışı</h2>
				<p>İnternetten yapılan satışlarda e-Arşiv faturası <b>"İnternet Satışı"</b> olarak kesilmelidir: web sitesi adresi, ödeme şekli ve kargo firması bilgisi faturaya eklenir. Müşteri e-Fatura mükellefiyse normal e-Fatura kesilir.</p>
				<table class="form-table" role="presentation">
					<tr><th>İnternet Satışı Olarak Kes</th><td><?php self::yaz($sec('internet_satisi', array('1' => 'Evet (önerilen)', '0' => 'Hayır'))); ?></td></tr>
					<tr><th>Web Sitesi Adresi</th><td><?php self::yaz($metin('web', 'https://www.siteniz.com')); ?></td></tr>
					<tr><th>Kargo Firması Unvanı</th><td><?php self::yaz($metin('kargo_unvan', 'Örn: YURTİÇİ KARGO SERVİSİ A.Ş.')); ?></td></tr>
					<tr><th>Kargo Firması VKN</th><td><?php self::yaz($metin('kargo_vkn', '10 haneli vergi numarası')); ?>
						<p class="description">Çalıştığınız kargo firmasının vergi numarası (kargo faturasında yazar).</p></td></tr>
				</table>
				<?php submit_button('Kaydet'); ?>
			</form>
			<h2>Nasıl Çalışır?</h2>
			<ol>
				<li>WooCommerce › Siparişler › sipariş düzenleme sayfasında sağdaki <b>Vivosis Ön Muhasebe</b> kutusunda <b>"Vivosis'te Fatura Oluştur"</b>a basın.</li>
				<li>Müşteri Vivosis'te cari olarak açılır (vergi no / TC kimlik no varsa onunla eşleşir, tekrar açılmaz).</li>
				<li>Sipariş satış faturası olarak işlenir; açıksa e-Fatura / e-Arşiv olarak gönderilir ve PDF siparişe eklenir.</li>
				<li>Aynı sipariş iki kez faturalanmaz. Fatura, cari hareketi ve stok düşümü Vivosis programınızda görünür.</li>
			</ol>
		</div>
		<?php
	}

	public static function ajax_test() {
		if (!current_user_can('manage_woocommerce')) { wp_send_json_error('Yetkiniz yok.'); }
		check_ajax_referer('vivosis_test');
		$sir = isset($_POST['client_secret']) ? sanitize_text_field(wp_unslash($_POST['client_secret'])) : '';
		$api = new Vivosis_Api(
			isset($_POST['client_id']) ? sanitize_text_field(wp_unslash($_POST['client_id'])) : '',
			$sir !== '' ? $sir : self::ayar('client_secret'),
			isset($_POST['ortam']) && $_POST['ortam'] === 'test' ? 'test' : 'live'
		);
		$s = $api->sirket();
		if ($s) { wp_send_json_success('Bağlantı başarılı: ' . (!empty($s['unvan']) ? $s['unvan'] : 'Vivosis')); }
		wp_send_json_error($api->hata());
	}

	private static function api() {
		return new Vivosis_Api(self::ayar('client_id'), self::ayar('client_secret'), self::ayar('ortam'));
	}

	private static function hazir() {
		return self::ayar('durum') === '1' && self::ayar('client_id') !== '' && self::ayar('client_secret') !== '';
	}

	// ── Sipariş kutusu ──
	public static function kutu_ekle() {
		if (self::ayar('durum') !== '1') { return; }
		$ekran = function_exists('wc_get_page_screen_id') ? wc_get_page_screen_id('shop-order') : 'shop_order';
		add_meta_box('vivosis-kutu', 'Vivosis Ön Muhasebe', array(__CLASS__, 'kutu'), $ekran, 'side', 'high');
	}

	public static function kutu($nesne) {
		$order = ($nesne instanceof WP_Post) ? wc_get_order($nesne->ID) : $nesne;
		if (!$order || !is_a($order, 'WC_Order')) { echo '<p>Sipariş bulunamadı.</p>'; return; }
		echo '<div id="vivosis-icerik" data-order="' . (int)$order->get_id() . '">';
		self::yaz(self::kutu_html($order));
		echo '</div>';
	}

	private static function kutu_html($order) {
		if (!self::hazir()) {
			return '<p style="color:#646970;">Vivosis API bilgileri girilmemiş.</p><a class="button" href="' . esc_url(admin_url('admin.php?page=vivosis')) . '">Vivosis Ayarları</a>';
		}
		$m = function ($k) use ($order) { return (string)$order->get_meta('_vivosis_' . $k); };
		if ($m('fatura_id') === '') {
			return '<p style="color:#646970;margin-top:0;">Sipariş Vivosis\'e satış faturası olarak işlenir; müşteri cari olarak açılır.'
				. (self::ayar('ebelge') === '1' ? ' Ardından e-Fatura / e-Arşiv olarak gönderilir (tür, müşterinin mükellefiyetine göre otomatik).' : '') . '</p>'
				. '<button type="button" class="button button-primary" id="vivosis-olustur" style="width:100%;text-align:center;">Vivosis\'te Fatura Oluştur</button>';
		}
		$h = '<table style="width:100%;border-collapse:collapse;">';
		$satir = function ($a, $b) { return '<tr><td style="padding:4px 0;color:#646970;">' . esc_html($a) . '</td><td style="padding:4px 0;text-align:right;font-weight:600;">' . esc_html($b) . '</td></tr>'; };
		$h .= $satir('Fatura No', $m('belge_no'));
		if ($m('ebelge_tur') !== '') {
			$h .= $satir('E-Belge', self::tur_yazi($m('ebelge_tur')) . ' · ' . self::durum_yazi($m('ebelge_durum')));
			if ($m('ebelge_no') !== '') { $h .= $satir('E-Belge No', $m('ebelge_no')); }
		}
		$h .= '</table><p style="margin:10px 0 0;"><span style="display:inline-block;background:#00a32a;color:#fff;border-radius:3px;padding:3px 8px;">✓ Vivosis\'e işlendi</span></p><p>';
		if ($m('pdf') !== '') {
			$h .= '<a class="button button-primary" target="_blank" href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=vivosis_pdf&order_id=' . $order->get_id()), 'vivosis_pdf_' . $order->get_id())) . '">Faturayı Aç (PDF)</a>';
		} elseif ($m('ebelge_tur') !== '' && $m('ebelge_durum') !== 'hata') {
			$h .= '<button type="button" class="button" id="vivosis-pdf-getir">PDF\'i Getir</button>';
		} else {
			$h .= '<button type="button" class="button button-primary" id="vivosis-gonder">e-Fatura / e-Arşiv Gönder</button>';
		}
		$h .= '</p>';
		if ($m('hata') !== '') { $h .= '<p style="color:#d63638;">' . esc_html($m('hata')) . '</p>'; }
		return $h;
	}

	private static function siparis_al() {
		if (!current_user_can(self::YETKI)) { wp_send_json_error(array('mesaj' => 'Yetkiniz yok.')); }
		check_ajax_referer('vivosis_siparis');
		$order = wc_get_order(isset($_POST['order_id']) ? absint($_POST['order_id']) : 0);
		if (!$order) { wp_send_json_error(array('mesaj' => 'Sipariş bulunamadı.')); }
		return $order;
	}

	private static function yanit($order, $mesaj, $uyari = '') {
		$order = wc_get_order($order->get_id());
		wp_send_json_success(array('html' => self::kutu_html($order), 'mesaj' => $mesaj, 'uyari' => $uyari));
	}

	// ── Fatura oluştur ──
	public static function ajax_fatura() {
		$order = self::siparis_al();
		if ((string)$order->get_meta('_vivosis_fatura_id') !== '') { self::yanit($order, 'Bu sipariş için Vivosis faturası zaten oluşturulmuş.'); }
		if (!self::hazir()) { self::yanit($order, 'Vivosis ayarları eksik.'); }
		$api = self::api();
		$site = preg_replace('/[^a-z0-9.-]/', '', strtolower((string)wp_parse_url(home_url(), PHP_URL_HOST)));

		// Cari: VKN/TCKN ya da WooCommerce müşteri no / e-posta ile bulunur, yoksa açılır
		$vno = preg_replace('/\D/', '', self::meta_bul($order, self::ayar('vergi_no_alani'), array('billing_vergi_no', 'billing_vergino', 'billing_tax_number', 'billing_tax_no', 'billing_vkn', 'billing_tc', 'billing_tckn', 'billing_tc_kimlik', 'billing_tc_no', 'billing_vat', 'vat_number', 'billing_vat_number')));
		$vd = self::meta_bul($order, self::ayar('vergi_dairesi_alani'), array('billing_vergi_dairesi', 'billing_vergidairesi', 'billing_tax_office', 'billing_vd'));
		$firma = trim((string)$order->get_billing_company());
		$uyari = '';
		if ($vno !== '' && !(strlen($vno) == 10 ? self::vkn_gecerli($vno) : (strlen($vno) == 11 && self::tckn_gecerli($vno)))) {
			$uyari = 'Siparişteki vergi / TC kimlik numarası (' . $vno . ') geçersiz olduğu için cari numarasız açıldı; Vivosis\'te carinin numarasını düzeltin.';
			$vno = '';
		}
		$kurumsal = strlen($vno) == 10;
		$ad = trim((string)$order->get_billing_first_name());
		$soyad = trim((string)$order->get_billing_last_name());
		$eposta = trim((string)$order->get_billing_email());
		$kod = $order->get_customer_id() ? 'WC' . (int)$order->get_customer_id() : 'WCM' . strtoupper(substr(md5(mb_strtolower($eposta, 'UTF-8')), 0, 10));

		$cari = $api->cari_bul($kod, $vno);
		if ($cari === false) { self::yanit($order, 'Vivosis: ' . $api->hata()); }
		if (!$cari) {
			$ulkeler = WC()->countries ? WC()->countries->get_states($order->get_billing_country()) : array();
			$il = $order->get_billing_state();
			if (is_array($ulkeler) && isset($ulkeler[$il])) { $il = $ulkeler[$il]; }
			$yeni = array(
				'kod'    => $kod,
				'unvan'  => mb_substr($firma !== '' && ($kurumsal || $uyari !== '') ? $firma : trim($ad . ' ' . $soyad), 0, 100, 'UTF-8'),
				'ad'     => $kurumsal ? null : mb_substr($ad, 0, 50, 'UTF-8'),
				'soyad'  => $kurumsal ? null : mb_substr($soyad, 0, 50, 'UTF-8'),
				'vergi_dairesi' => mb_substr($vd, 0, 50, 'UTF-8'),
				'eposta' => is_email($eposta) ? $eposta : null,
				'cep'    => mb_substr(trim((string)$order->get_billing_phone()), 0, 20, 'UTF-8'),
				'adres'  => mb_substr(trim($order->get_billing_address_1() . ' ' . $order->get_billing_address_2()), 0, 255, 'UTF-8'),
				'il'     => mb_substr(trim((string)$il), 0, 40, 'UTF-8'),
				'ilce'   => mb_substr(trim((string)$order->get_billing_city()), 0, 40, 'UTF-8'),
			);
			// kimliği bilinmeyen tüketici: numarasız açılır (Vivosis e-Arşiv'de 11111111111 kullanır)
			if ($kurumsal) { $yeni['vergi_no'] = $vno; } elseif (strlen($vno) == 11 && $vno !== '11111111111') { $yeni['tc_kimlik_no'] = $vno; }
			$yeni = array_filter($yeni, function ($v) { return $v !== null && $v !== ''; });
			$cari = $api->cari_ekle($yeni, 'wc-' . $site . '-cari-' . $kod);
			if (!$cari) { self::yanit($order, 'Vivosis cari açılamadı: ' . $api->hata()); }
		}

		$satirlar = self::satirlar($order, $api);
		if (!$satirlar) { self::yanit($order, 'Fatura satırı oluşturulamadı (ürün yok).'); }
		$fatura = $api->fatura_ekle(array(
			'tur' => 'satis_faturasi', 'cari_id' => $cari['id'], 'tarih' => current_time('Y-m-d'),
			'aciklama' => mb_substr('Sipariş #' . $order->get_order_number() . ' · ' . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), 0, 100, 'UTF-8'),
			'satirlar' => $satirlar,
		), 'wc-' . $site . '-siparis-' . $order->get_id());
		if (!$fatura) { self::yanit($order, 'Vivosis faturası oluşturulamadı: ' . $api->hata()); }

		foreach (array('ebelge_tur', 'ebelge_durum', 'ebelge_no', 'ettn', 'pdf', 'hata') as $k) { $order->delete_meta_data('_vivosis_' . $k); }
		$order->update_meta_data('_vivosis_fatura_id', $fatura['id']);
		$order->update_meta_data('_vivosis_belge_no', $fatura['belge_no']);
		$order->update_meta_data('_vivosis_cari_id', $cari['id']);
		$order->save();
		$order->add_order_note('Vivosis: satış faturası oluşturuldu (No: ' . $fatura['belge_no'] . ').');
		$mesaj = 'Vivosis\'te satış faturası oluşturuldu (No: ' . $fatura['belge_no'] . ').';

		if (self::ayar('ebelge') === '1') {
			$r = self::ebelge($api, $order);
			if ($r['ok']) { $mesaj .= ' ' . $r['mesaj']; }
			else { $uyari = trim($uyari . ' Fatura Vivosis\'e işlendi fakat e-belge gönderilemedi: ' . $r['mesaj']); }
		}
		self::yanit($order, $mesaj, $uyari);
	}

	public static function ajax_ebelge() {
		$order = self::siparis_al();
		if ((string)$order->get_meta('_vivosis_fatura_id') === '') { self::yanit($order, 'Bu sipariş için Vivosis faturası yok.'); }
		$r = self::ebelge(self::api(), $order);
		self::yanit($order, $r['mesaj']);
	}

	public static function ajax_pdf_getir() {
		$order = self::siparis_al();
		$fid = (string)$order->get_meta('_vivosis_fatura_id');
		if ($fid === '') { self::yanit($order, 'Bu sipariş için Vivosis faturası yok.'); }
		$api = self::api();
		self::yanit($order, self::pdf_kaydet($api, $order, $fid) ? 'Fatura PDF\'i getirildi.' : 'PDF henüz alınamadı: ' . $api->hata() . ' Birkaç dakika sonra tekrar deneyin.');
	}

	private static function ebelge($api, $order) {
		$ek = array();
		$vkn = preg_replace('/\D/', '', (string)self::ayar('kargo_vkn'));
		if (self::ayar('internet_satisi') === '1' && (strlen($vkn) == 10 || strlen($vkn) == 11)) {
			$odeme = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
			$ek['internet_satisi'] = array(
				'web'             => self::ayar('web') !== '' ? self::ayar('web') : home_url(),
				'odeme_sekli'     => self::odeme_sekli($order->get_payment_method()),
				'odeme_araci'     => mb_substr(wp_specialchars_decode((string)$order->get_payment_method_title(), ENT_QUOTES), 0, 120, 'UTF-8'),
				'odeme_tarihi'    => $odeme ? $odeme->date('Y-m-d') : current_time('Y-m-d'),
				'kargo_vkn'       => $vkn,
				'kargo_unvan'     => mb_substr(trim((string)self::ayar('kargo_unvan')), 0, 190, 'UTF-8'),
				'gonderim_tarihi' => current_time('Y-m-d'),
			);
		}
		$fid = (string)$order->get_meta('_vivosis_fatura_id');
		$e = $api->ebelge_gonder($fid, $ek);
		if (!$e) {
			$m = $api->hata();
			if ($api->hata_kodu() === 'EBELGE_KARGO_VKN' || stripos($m, 'kargo') !== false) { $m .= ' (Vivosis ayarlarına kargo firması VKN\'sini girin.)'; }
			$order->update_meta_data('_vivosis_ebelge_durum', 'hata');
			$order->update_meta_data('_vivosis_hata', mb_substr($m, 0, 250, 'UTF-8'));
			$order->save();
			return array('ok' => false, 'mesaj' => $m);
		}
		$order->update_meta_data('_vivosis_ebelge_tur', $e['tur']);
		$order->update_meta_data('_vivosis_ebelge_durum', $e['durum']);
		$order->update_meta_data('_vivosis_ebelge_no', (string)$e['belge_no']);
		$order->update_meta_data('_vivosis_ettn', (string)$e['ettn']);
		$order->delete_meta_data('_vivosis_hata');
		$order->save();
		$order->add_order_note('Vivosis: ' . self::tur_yazi($e['tur']) . ' gönderildi (No: ' . $e['belge_no'] . ').');
		$pdf = self::pdf_kaydet($api, $order, $fid);
		return array('ok' => true, 'mesaj' => self::tur_yazi($e['tur']) . ' gönderildi (No: ' . $e['belge_no'] . ').' . ($pdf ? '' : ' PDF hazır olunca "PDF\'i Getir" ile alabilirsiniz.'));
	}

	// PDF'ler herkese açık olmayan klasörde tutulur; yalnız yetkili kullanıcı indirir
	/** WordPress dosya sistemi (WP_Filesystem, doğrudan erişim) */
	private static function fs() {
		global $wp_filesystem;
		if (empty($wp_filesystem)) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		return $wp_filesystem;
	}

	private static function pdf_klasoru() {
		$u = wp_upload_dir();
		$d = trailingslashit($u['basedir']) . 'vivosis-faturalar/';
		if (!is_dir($d)) {
			wp_mkdir_p($d);
			$fs = self::fs();
			if ($fs) {
				$fs->put_contents($d . '.htaccess', "Require all denied\nDeny from all\n", FS_CHMOD_FILE);
				$fs->put_contents($d . 'index.php', "<?php\n// Silence is golden.\n", FS_CHMOD_FILE);
			}
		}
		return $d;
	}

	private static function pdf_kaydet($api, $order, $fid) {
		$pdf = $api->pdf($fid);
		if ($pdf === false || substr($pdf, 0, 4) !== '%PDF') { return false; }
		$ad = 'vivosis_fatura_' . $order->get_id() . '_' . wp_generate_password(12, false) . '.pdf';
		$fs = self::fs();
		if (!$fs || !$fs->put_contents(self::pdf_klasoru() . $ad, $pdf, FS_CHMOD_FILE)) { return false; }
		$order->update_meta_data('_vivosis_pdf', $ad);
		$order->save();
		return true;
	}

	public static function pdf_indir() {
		$oid = isset($_GET['order_id']) ? absint($_GET['order_id']) : 0;
		if (!current_user_can(self::YETKI)) { wp_die('Yetkiniz yok.'); }
		check_admin_referer('vivosis_pdf_' . $oid);
		$order = wc_get_order($oid);
		$ad = $order ? basename((string)$order->get_meta('_vivosis_pdf')) : '';
		$yol = self::pdf_klasoru() . $ad;
		$fs = self::fs();
		$icerik = ($ad !== '' && $fs && $fs->exists($yol)) ? $fs->get_contents($yol) : false;
		if ($icerik === false || substr($icerik, 0, 4) !== '%PDF') { wp_die('Fatura PDF\'i bulunamadı.'); }
		nocache_headers();
		header('Content-Type: application/pdf');
		header('Content-Disposition: inline; filename="fatura-' . sanitize_file_name((string)$order->get_order_number()) . '.pdf"');
		header('Content-Length: ' . strlen($icerik));
		echo $icerik; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ikili PDF içeriği, HTML değil
		exit;
	}

	/**
	 * Fatura satırları KDV dahil birim fiyatla (müşterinin ödediğiyle aynı).
	 * Kupon indirimi her satırda iskonto oranı olarak; eksi ücretler (indirim) satırlara oranla dağıtılır; kargo ve artı ücretler ayrı satır.
	 */
	private static function satirlar($order, $api) {
		$vergiAcik = wc_tax_enabled();
		$urunKdv = (float)self::ayar('urun_kdv');
		$stokEslestir = self::ayar('stok_eslestir') === '1';
		$satirlar = array();
		$urunToplam = 0.0; $eksi = 0.0;
		foreach ($order->get_items('fee') as $u) {
			$t = (float)$u->get_total() + (float)$u->get_total_tax();
			if ($t < 0) { $eksi += -$t; }
		}
		foreach ($order->get_items() as $u) { $urunToplam += (float)$u->get_total() + (float)$u->get_total_tax(); }
		$ekIsk = ($urunToplam > 0 && $eksi > 0) ? min(1, $eksi / $urunToplam) : 0;

		foreach ($order->get_items() as $u) {
			$adet = (float)$u->get_quantity();
			$ara = (float)$u->get_subtotal();
			$araVergi = (float)$u->get_subtotal_tax();
			$net = (float)$u->get_total();
			if ($adet <= 0 || $ara <= 0) { continue; }
			$kdv = $araVergi > 0 ? self::kdv_orani($araVergi / $ara * 100) : ($vergiAcik ? 0 : self::kdv_orani($urunKdv));
			$kupon = max(0, ($ara - $net) / $ara);
			$isk = round((1 - (1 - $kupon) * (1 - $ekIsk)) * 100, 4);
			$ad = $u->get_name();
			$s = array('ad' => mb_substr(wp_specialchars_decode($ad, ENT_QUOTES), 0, 250, 'UTF-8'), 'miktar' => $adet,
				'birim_fiyat' => round(($ara + $araVergi) / $adet, 4), 'fiyat_turu' => 'dahil', 'kdv_orani' => $kdv, 'birim' => 'Adet');
			if ($isk > 0) { $s['iskonto_orani'] = min(100, $isk); }
			$urun = $u->get_product();
			$sku = $urun ? trim((string)$urun->get_sku()) : '';
			if ($stokEslestir && $sku !== '' && ($stok = $api->stok_bul($sku))) { $s['stok_id'] = $stok['id']; unset($s['birim']); }
			$satirlar[] = $s;
		}
		foreach ($order->get_items('fee') as $u) {
			$t = (float)$u->get_total(); $v = (float)$u->get_total_tax();
			if ($t <= 0) { continue; }
			$satirlar[] = self::ek_satir($u->get_name(), $t, $v, $vergiAcik, $urunKdv);
		}
		$kargo = (float)$order->get_shipping_total();
		if ($kargo > 0) {
			$satirlar[] = self::ek_satir($order->get_shipping_method() !== '' ? $order->get_shipping_method() : 'Kargo Bedeli', $kargo, (float)$order->get_shipping_tax(), $vergiAcik, (float)self::ayar('kargo_kdv'));
		}
		return $satirlar;
	}

	private static function ek_satir($ad, $tutar, $vergi, $vergiAcik, $varsayilanKdv) {
		$kdv = $vergi > 0 ? self::kdv_orani($vergi / $tutar * 100) : ($vergiAcik ? 0 : self::kdv_orani($varsayilanKdv));
		// Vergi hesaplanmışsa tutar KDV hariçtir; vergi kapalıysa müşterinin ödediği tutar KDV dahil sayılır
		return array('ad' => mb_substr(wp_specialchars_decode($ad, ENT_QUOTES), 0, 250, 'UTF-8'), 'miktar' => 1,
			'birim_fiyat' => round($vergi > 0 ? $tutar + $vergi : $tutar, 4), 'fiyat_turu' => 'dahil', 'kdv_orani' => $kdv, 'birim' => 'Adet');
	}

	private static function meta_bul($order, $ayar, $adaylar) {
		$adlar = $ayar !== '' ? array_map('trim', explode(',', $ayar)) : $adaylar;
		foreach ($adlar as $k) {
			if ($k === '') { continue; }
			foreach (array($k, '_' . ltrim($k, '_')) as $mk) {
				$v = trim((string)$order->get_meta($mk));
				if ($v !== '') { return $v; }
			}
		}
		return '';
	}

	private static function vkn_gecerli($v) {
		if (!preg_match('/^\d{10}$/', $v)) { return false; }
		$t = 0;
		for ($i = 0; $i < 9; $i++) {
			$p = ((int)$v[$i] + 9 - $i) % 10;
			if ($p !== 0) { $p = ($p * pow(2, 9 - $i)) % 9; if ($p === 0) { $p = 9; } }
			$t += $p;
		}
		return (10 - ($t % 10)) % 10 === (int)$v[9];
	}

	private static function tckn_gecerli($v) {
		if ($v === '11111111111') { return true; }
		if (!preg_match('/^[1-9]\d{10}$/', $v)) { return false; }
		$d = array_map('intval', str_split($v));
		$tek = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
		$cift = $d[1] + $d[3] + $d[5] + $d[7];
		if ((($tek * 7 - $cift) % 10 + 10) % 10 !== $d[9]) { return false; }
		return (array_sum(array_slice($d, 0, 10)) % 10) === $d[10];
	}

	private static function kdv_orani($x) {
		$en = 20; $fark = 999;
		foreach (array(0, 1, 10, 20) as $o) { if (abs($x - $o) < $fark) { $fark = abs($x - $o); $en = $o; } }
		return $en;
	}

	private static function odeme_sekli($kod) {
		$c = strtolower((string)$kod);
		if (preg_match('/cod|kapida|kapıda/', $c)) { return 'KAPIDAODEME'; }
		if (preg_match('/bacs|bank|havale|transfer|eft/', $c)) { return 'EFT/HAVALE'; }
		if ($c === 'cheque' || $c === '') { return 'DIGER'; }
		return 'KREDIKARTI/BANKAKARTI';
	}

	private static function tur_yazi($t) { return $t === 'efatura' ? 'e-Fatura' : ($t === 'earsiv' ? 'e-Arşiv' : $t); }
	private static function durum_yazi($d) {
		$m = array('gonderildi' => 'gönderildi', 'basarili' => 'başarılı', 'kabul' => 'kabul edildi', 'red' => 'reddedildi', 'hata' => 'hata', 'iptal' => 'iptal', 'bekliyor' => 'bekliyor');
		return isset($m[$d]) ? $m[$d] : $d;
	}
}
