<?php
/**
 * Vivosis Ön Muhasebe — Açık API v1 istemcisi (WordPress HTTP API ile).
 * Doküman: https://dev.vivosis.com
 */
if (!defined('ABSPATH')) { exit; }

class Vivosis_Api {
	const URL_CANLI = 'https://api.vivosis.com/api/acik/v1';
	const URL_TEST  = 'https://sandbox.vivosis.com/api/acik/v1';

	private $client_id;
	private $client_secret;
	private $base;
	private $token = '';
	private $last_error = '';
	private $last_code = '';

	public function __construct($client_id, $client_secret, $mode = 'live') {
		$this->client_id     = trim((string)$client_id);
		$this->client_secret = trim((string)$client_secret);
		$this->base = $mode === 'test' ? self::URL_TEST : self::URL_CANLI;
	}

	public function hata() { return $this->last_error; }
	public function hata_kodu() { return $this->last_code; }

	private function anahtar() { return 'vivosis_tk_' . md5($this->base . '|' . $this->client_id . '|' . $this->client_secret); }

	public function token() {
		if ($this->token !== '') { return true; }
		if ($this->client_id === '' || $this->client_secret === '') {
			$this->last_error = 'Vivosis API bilgileri (Client ID ve Client Secret) girilmelidir.';
			return false;
		}
		$t = get_transient($this->anahtar());
		if (is_string($t) && $t !== '') { $this->token = $t; return true; }
		$r = $this->istek('POST', '/token', array('grant_type' => 'client_credentials', 'client_id' => $this->client_id, 'client_secret' => $this->client_secret), false);
		if (!$r || empty($r['access_token'])) {
			if ($this->last_error === '') { $this->last_error = 'Vivosis\'e giriş yapılamadı. Client ID / Client Secret bilgilerini kontrol edin.'; }
			return false;
		}
		$this->token = $r['access_token'];
		$sure = isset($r['expires_in']) ? (int)$r['expires_in'] : 3600;
		set_transient($this->anahtar(), $this->token, max(60, $sure - 120));
		return true;
	}

	public function sirket() {
		if (!$this->token()) { return false; }
		$r = $this->istek('GET', '/sirket');
		return ($r && isset($r['veri'])) ? $r['veri'] : false;
	}

	/** Kod ya da VKN/TCKN ile tam eşleşen cari; yoksa null, hata olursa false */
	public function cari_bul($kod, $vergi_no) {
		if (!$this->token()) { return false; }
		foreach (array_filter(array($vergi_no, $kod)) as $ara) {
			$r = $this->istek('GET', '/cariler?adet=50&ara=' . rawurlencode($ara));
			if ($r === false) { return false; }
			foreach (isset($r['veri']) ? $r['veri'] : array() as $c) {
				if ($vergi_no !== '' && $vergi_no !== '11111111111' && ((isset($c['vergi_no']) && $c['vergi_no'] === $vergi_no) || (isset($c['tc_kimlik_no']) && $c['tc_kimlik_no'] === $vergi_no))) { return $c; }
				if ($kod !== '' && isset($c['kod']) && mb_strtoupper($c['kod'], 'UTF-8') === mb_strtoupper($kod, 'UTF-8')) { return $c; }
			}
		}
		return null;
	}

	public function cari_ekle($veri, $idem) {
		if (!$this->token()) { return false; }
		$r = $this->istek('POST', '/cariler', $veri, true, $idem);
		return ($r && isset($r['veri'])) ? $r['veri'] : false;
	}

	public function stok_bul($kod) {
		if ($kod === '' || !$this->token()) { return null; }
		$r = $this->istek('GET', '/stoklar?adet=20&ara=' . rawurlencode($kod));
		if (!$r) { $this->last_error = ''; return null; }
		foreach (isset($r['veri']) ? $r['veri'] : array() as $s) {
			if (isset($s['kod']) && mb_strtoupper($s['kod'], 'UTF-8') === mb_strtoupper($kod, 'UTF-8')) { return $s; }
		}
		return null;
	}

	public function fatura_ekle($veri, $idem) {
		if (!$this->token()) { return false; }
		$r = $this->istek('POST', '/faturalar', $veri, true, $idem);
		return ($r && isset($r['veri'])) ? $r['veri'] : false;
	}

	public function ebelge_gonder($fatura_id, $ek = array()) {
		if (!$this->token()) { return false; }
		$r = $this->istek('POST', '/faturalar/' . rawurlencode($fatura_id) . '/ebelge', $ek ? $ek : new stdClass());
		return ($r && isset($r['veri'])) ? $r['veri'] : false;
	}

	/** PDF içeriği (ham bayt) ya da false */
	public function pdf($fatura_id) {
		if (!$this->token()) { return false; }
		return $this->istek('GET', '/faturalar/' . rawurlencode($fatura_id) . '/pdf', null, true, '', true);
	}

	private function istek($yontem, $yol, $govde = null, $yetki = true, $idem = '', $ham = false) {
		$this->last_error = '';
		$this->last_code = '';
		$basliklar = array('Accept' => $ham ? 'application/pdf, application/json' : 'application/json');
		if ($yetki) { $basliklar['Authorization'] = 'Bearer ' . $this->token; }
		if ($idem !== '') { $basliklar['Idempotency-Key'] = $idem; }
		$arg = array('method' => $yontem, 'timeout' => 60, 'headers' => $basliklar, 'user-agent' => 'Vivosis-WooCommerce/' . VIVOSIS_WC_SURUM);
		if ($govde !== null && $yontem !== 'GET') {
			$arg['headers']['Content-Type'] = 'application/json';
			$arg['body'] = wp_json_encode($govde);
		}
		$yanit = wp_remote_request($this->base . $yol, $arg);
		if (is_wp_error($yanit)) {
			$this->last_error = 'Vivosis\'e bağlanılamadı: ' . $yanit->get_error_message();
			return false;
		}
		$kod = (int)wp_remote_retrieve_response_code($yanit);
		$tur = (string)wp_remote_retrieve_header($yanit, 'content-type');
		$icerik = wp_remote_retrieve_body($yanit);
		if ($ham && $kod === 200 && stripos($tur, 'pdf') !== false) { return $icerik; }
		$json = json_decode($icerik, true);
		if ($kod >= 200 && $kod < 300 && is_array($json)) { return $json; }
		if ($kod === 401 && $yetki) { delete_transient($this->anahtar()); }
		if (is_array($json) && isset($json['hata'])) {
			$this->last_code  = isset($json['hata']['kod']) ? $json['hata']['kod'] : '';
			$this->last_error = isset($json['hata']['mesaj']) ? $json['hata']['mesaj'] : 'Bilinmeyen hata';
		} else {
			$this->last_error = 'Vivosis yanıtı beklenmedik (HTTP ' . $kod . ').';
		}
		return false;
	}
}
