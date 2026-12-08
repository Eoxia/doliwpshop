<?php
/* Copyright (C) 2026 Eoxia
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    htdocs/custom/doliwpshop/class/paymentpage_doliwpshop.class.php
 * \ingroup doliwpshop
 * \brief   Style of the Dolibarr public payment page, only for the payments of the WPshop shop
 *
 * The payment itself stays on the native Dolibarr pages (public/payment/newpayment.php, paymentok.php,
 * paymentko.php). The payment URL given to WPshop carries suffix=wpshop, a native Dolibarr parameter kept up to
 * the return pages. Only then does the module add its stylesheet, in memory for the request: the other payments
 * of the Dolibarr platform keep the default page.
 *
 * Security rules:
 * - CSS only, never JavaScript, on the payment pages;
 * - the stylesheet is served by Dolibarr (public/paymentstyle.php), never by WordPress or another site: a compromised
 *   shop cannot change the payment page;
 * - every setting is validated (hexadecimal colors, bounded radius, fonts from a closed list), there is no free CSS
 *   field (CSS can leak typed data through attribute selectors and url()).
 */

/**
 * Class PaymentPageDoliWPshop
 */
class PaymentPageDoliWPshop
{
	/**
	 * Value of the native "suffix" parameter that marks the payments of the shop
	 */
	const SUFFIX = 'wpshop';

	/**
	 * Hook context initialized by the three public payment pages
	 */
	const HOOK_CONTEXT = 'newpayment';

	/**
	 * Name of the logo file, stored with the company logos (the payment page only reads logos/thumbs/)
	 */
	const LOGO_BASENAME = 'doliwpshop_payment_logo';

	/**
	 * Largest logo file accepted, in bytes
	 */
	const LOGO_MAX_SIZE = 1048576;

	/**
	 * Logo formats accepted (no SVG: it may carry scripts)
	 */
	const LOGO_MIME_TYPES = array(
		'image/png'  => 'png',
		'image/jpeg' => 'jpg',
		'image/webp' => 'webp',
	);

	/**
	 * Longest name shown as creditor
	 */
	const CREDITOR_MAX_LENGTH = 100;

	/**
	 * @var bool True once the stylesheet was set for the current request
	 */
	private static $applied = false;

	/**
	 * Settings of the style: constant name, default value and type
	 *
	 * @return array<string, array{const: string, default: string, type: string}>
	 */
	public static function getSettingsDefinition(): array
	{
		return array(
			'enabled'     => array('const' => 'DOLIWPSHOP_PAYMENT_STYLE_ENABLED', 'default' => '0', 'type' => 'bool'),
			'primary'     => array('const' => 'DOLIWPSHOP_PAYMENT_COLOR_PRIMARY', 'default' => '#2563eb', 'type' => 'color'),
			'button_text' => array('const' => 'DOLIWPSHOP_PAYMENT_COLOR_BUTTON_TEXT', 'default' => '#ffffff', 'type' => 'color'),
			'background'  => array('const' => 'DOLIWPSHOP_PAYMENT_COLOR_BACKGROUND', 'default' => '#f5f6f8', 'type' => 'color'),
			'text'        => array('const' => 'DOLIWPSHOP_PAYMENT_COLOR_TEXT', 'default' => '#1f2937', 'type' => 'color'),
			'radius'      => array('const' => 'DOLIWPSHOP_PAYMENT_RADIUS', 'default' => '8', 'type' => 'radius'),
			'font'        => array('const' => 'DOLIWPSHOP_PAYMENT_FONT', 'default' => 'system', 'type' => 'font'),
		);
	}

	/**
	 * Fonts that can be chosen: system font stacks only, nothing is loaded from another site
	 *
	 * @return array<string, array{label: string, stack: string}> Translation key of the label and CSS font stack
	 */
	public static function getFonts(): array
	{
		return array(
			'system'  => array('label' => 'DoliWPshopPaymentFontSystem', 'stack' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif'),
			'humanist' => array('label' => 'DoliWPshopPaymentFontHumanist', 'stack' => 'Seravek, "Gill Sans Nova", Ubuntu, Calibri, "DejaVu Sans", source-sans-pro, sans-serif'),
			'geometric' => array('label' => 'DoliWPshopPaymentFontGeometric', 'stack' => 'Avenir, Montserrat, Corbel, "URW Gothic", source-sans-pro, sans-serif'),
			'serif'   => array('label' => 'DoliWPshopPaymentFontSerif', 'stack' => 'Charter, "Bitstream Charter", "Sitka Text", Cambria, Georgia, serif'),
		);
	}

	/**
	 * Validate one setting value
	 *
	 * @param  string $type  Type of the setting (bool, color, radius, font)
	 * @param  mixed  $value Value to check
	 * @return string|null   Normalized value, null when the value is not valid
	 */
	public static function sanitizeSetting(string $type, $value)
	{
		$value = is_scalar($value) ? trim((string) $value) : '';

		switch ($type) {
			case 'bool':
				return in_array($value, array('1', 'on', 'true'), true) ? '1' : '0';
			case 'color':
				if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $value)) {
					if (strlen($value) === 4) {
						$value = '#'.$value[1].$value[1].$value[2].$value[2].$value[3].$value[3];
					}
					return strtolower($value);
				}
				return null;
			case 'radius':
				if (preg_match('/^\d{1,2}$/', $value) && (int) $value <= 24) {
					return (string) (int) $value;
				}
				return null;
			case 'font':
				return array_key_exists($value, self::getFonts()) ? $value : null;
		}

		return null;
	}

	/**
	 * Current settings, validated (a stored value that is not valid gives the default value)
	 *
	 * @return array<string, string>
	 */
	public static function getSettings(): array
	{
		$settings = array();
		foreach (self::getSettingsDefinition() as $key => $definition) {
			$value = self::sanitizeSetting($definition['type'], getDolGlobalString($definition['const'], $definition['default']));
			$settings[$key] = ($value === null) ? $definition['default'] : $value;
		}

		return $settings;
	}

	/**
	 * Whether the shop style is turned on
	 *
	 * @return bool
	 */
	public static function isEnabled(): bool
	{
		return getDolGlobalString(self::getSettingsDefinition()['enabled']['const']) === '1';
	}

	/**
	 * Whether the module is registered on the payment pages
	 *
	 * The hook contexts of a module are stored when it is activated: after an update that adds the newpayment
	 * context, the module must be turned off and on again.
	 *
	 * @return bool
	 */
	public static function isHookActive(): bool
	{
		global $conf;

		$hooks = isset($conf->modules_parts['hooks']['doliwpshop']) ? (array) $conf->modules_parts['hooks']['doliwpshop'] : array();

		return in_array(self::HOOK_CONTEXT, $hooks, true) || in_array('all', $hooks, true);
	}

	/**
	 * Add the shop parameter to a payment URL of Dolibarr, when the shop style is turned on
	 *
	 * Without the style, the URL is left unchanged: the payment page stays the default one.
	 *
	 * @param  string $url Payment URL given by getOnlinePaymentUrl()
	 * @return string
	 */
	public static function addSuffixToUrl(string $url): string
	{
		if ($url === '' || !self::isEnabled()) {
			return $url;
		}

		return $url.(strpos($url, '?') === false ? '?' : '&').'suffix='.self::SUFFIX;
	}

	/**
	 * Whether the current request is a public payment page opened for the shop
	 *
	 * @return bool
	 */
	public static function isShopPaymentPage(): bool
	{
		global $hookmanager;

		if (!is_object($hookmanager) || !in_array(self::HOOK_CONTEXT, (array) $hookmanager->contextarray, true)) {
			return false;
		}

		return GETPOST('suffix', 'aZ09') === self::SUFFIX;
	}

	/**
	 * Set the stylesheet of the payment page for the current request, when it is a payment of the shop
	 *
	 * Called when the hooks of the payment pages are loaded (initHooks), which happens before their header on the
	 * three pages. The constant is only changed in memory: nothing is saved.
	 *
	 * @return void
	 */
	public static function applyOnPaymentPage()
	{
		global $conf;

		if (self::$applied || !self::isShopPaymentPage() || !self::isEnabled()) {
			return;
		}
		self::$applied = true;

		$conf->global->ONLINE_PAYMENT_CSS_URL = self::getStylesheetUrl();

		// Return link after a successful payment: the account page of the shop, where the customer finds the order
		$message = self::getAccountLinkHtml();
		if ($message !== '') {
			$conf->global->ONLINE_PAYMENT_MESSAGE_OK = $message;
		}

		// Dolibarr allows any site to frame its payment pages (XFRAMEOPTIONS_ALLOWALL, for its website module). The
		// shop payments are never framed: forbid it to stop clickjacking. A CSP forced by the Dolibarr settings
		// (MAIN_SECURITY_FORCECSP) is sent later and replaces this header.
		if (!headers_sent()) {
			header("Content-Security-Policy: frame-ancestors 'self'");
		}
	}

	/**
	 * Address of the account page of the shop
	 *
	 * A fixed address that WPshop redirects to the current permalink of the account page chosen in its settings, so
	 * the link stays right when the page or its slug changes.
	 *
	 * @return string Empty when the shop URL is not set or not http(s)
	 */
	public static function getAccountUrl(): string
	{
		$base  = trim(getDolGlobalString('WPSHOP_URL_WORDPRESS'));
		$parts = parse_url($base);
		if (!is_array($parts) || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), array('http', 'https'), true)) {
			return '';
		}

		$base = preg_replace('/[?#].*$/', '', $base);

		return rtrim($base, '/').'/?wps_page=my-account';
	}

	/**
	 * Return link shown after a successful payment (ONLINE_PAYMENT_MESSAGE_OK)
	 *
	 * @return string HTML, empty when the shop URL is not set
	 */
	public static function getAccountLinkHtml(): string
	{
		global $langs;

		$url = self::getAccountUrl();
		if ($url === '' || !is_object($langs)) {
			return '';
		}
		$langs->load('doliwpshop@doliwpshop');

		return '<a href="'.dol_escape_htmltag($url).'">'.dol_escape_htmltag($langs->transnoentitiesnoconv('DoliWPshopPaymentBackToAccount')).'</a>';
	}

	/**
	 * URL of the stylesheet
	 *
	 * The payment pages add "?lang=..." to ONLINE_PAYMENT_CSS_URL. The URL ends with an empty parameter so that
	 * this addition lands in it and the entity and version parameters stay readable.
	 *
	 * @return string
	 */
	public static function getStylesheetUrl(): string
	{
		global $conf;

		return dol_buildpath('/doliwpshop/public/paymentstyle.php', 1).'?e='.((int) $conf->entity).'&v='.self::getVersionHash().'&l=';
	}

	/**
	 * Short hash of the settings, to refresh the browser cache when they change
	 *
	 * @return string
	 */
	public static function getVersionHash(): string
	{
		// The date of this file changes the URL when the stylesheet code changes without a new module version
		return substr(md5(implode(',', self::getSettings()).'|'.self::getModuleVersion().'|'.((string) @filemtime(__FILE__)).'|'.getDolGlobalString('ONLINE_PAYMENT_LOGO_'.self::SUFFIX)), 0, 10);
	}

	/**
	 * Version of the module, from its descriptor
	 *
	 * @return string
	 */
	public static function getModuleVersion(): string
	{
		global $db;

		static $version = null;
		if ($version === null) {
			dol_include_once('/doliwpshop/core/modules/modDoliWPshop.class.php');
			$version = class_exists('modDoliWPshop') ? (string) (new modDoliWPshop($db))->version : '';
		}

		return $version;
	}

	/**
	 * Relative luminance of a color (WCAG)
	 *
	 * @param  string $hex Color #rrggbb
	 * @return float
	 */
	public static function getLuminance(string $hex): float
	{
		$channels = array();
		foreach (array(1, 3, 5) as $offset) {
			$c = hexdec(substr($hex, $offset, 2)) / 255;
			$channels[] = ($c <= 0.03928) ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
		}

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	/**
	 * Contrast ratio between two colors (WCAG), from 1 to 21
	 *
	 * @param  string $hex1 Color #rrggbb
	 * @param  string $hex2 Color #rrggbb
	 * @return float
	 */
	public static function getContrastRatio(string $hex1, string $hex2): float
	{
		$l1 = self::getLuminance($hex1);
		$l2 = self::getLuminance($hex2);

		return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
	}

	/**
	 * Pairs of colors whose contrast is too low to read (WCAG AA, 4.5:1)
	 *
	 * @param  array<string, string> $settings Settings (see getSettings())
	 * @return array<int, array{0: string, 1: string, 2: float}> Keys of both settings and their contrast ratio
	 */
	public static function getContrastWarnings(array $settings): array
	{
		$warnings = array();
		foreach (array(array('button_text', 'primary'), array('text', 'background')) as $pair) {
			$ratio = self::getContrastRatio($settings[$pair[0]], $settings[$pair[1]]);
			if ($ratio < 4.5) {
				$warnings[] = array($pair[0], $pair[1], round($ratio, 1));
			}
		}

		return $warnings;
	}

	/**
	 * Security of the payment links
	 *
	 * Since Dolibarr 18, with PAYMENT_SECURITY_TOKEN the key of an order link is a hash of the token, the type and
	 * the reference: one key per order. Without the token, or with PAYMENT_SECURITY_ACCEPT_ANY_TOKEN, anyone can
	 * open the payment page of any order by guessing its reference.
	 *
	 * @return array{ok: bool, token_set: bool, accept_any_token: bool}
	 */
	public static function getSecurityStatus(): array
	{
		$token_set        = getDolGlobalString('PAYMENT_SECURITY_TOKEN') !== '';
		$accept_any_token = getDolGlobalString('PAYMENT_SECURITY_ACCEPT_ANY_TOKEN') !== '';

		return array(
			'ok'               => $token_set && !$accept_any_token,
			'token_set'        => $token_set,
			'accept_any_token' => $accept_any_token,
		);
	}

	/**
	 * URL to preview the payment page with the shop style
	 *
	 * Page of the module settings (administrators only) that shows the payment page with a fictitious order: no
	 * customer data, nothing to pay. A real free payment page cannot be used: since Dolibarr 18, with
	 * PAYMENT_SECURITY_TOKEN set, newpayment.php refuses every key when there is no source ("Bad value for key").
	 *
	 * @return string
	 */
	public static function getPreviewUrl(): string
	{
		return self::getAbsoluteUrl('/doliwpshop/admin/payment_preview.php');
	}

	/**
	 * Absolute URL of a page of the module, built with the external URL of Dolibarr
	 *
	 * @param  string $path Path of the page from the module root folder parent, e.g. /doliwpshop/admin/x.php
	 * @return string
	 */
	private static function getAbsoluteUrl(string $path): string
	{
		global $dolibarr_main_url_root;

		$urlwithouturlroot = preg_replace('/'.preg_quote(DOL_URL_ROOT, '/').'$/i', '', trim($dolibarr_main_url_root));

		return $urlwithouturlroot.dol_buildpath($path, 1);
	}

	/**
	 * URL of the settings page in Dolibarr
	 *
	 * @return string
	 */
	public static function getSettingsUrl(): string
	{
		return self::getAbsoluteUrl('/doliwpshop/admin/payment_page.php');
	}

	/**
	 * State of the payment page, for WPshop (API) and the settings page
	 *
	 * @return array<string, mixed>
	 */
	public static function getStatus(): array
	{
		$settings = self::getSettings();

		return array(
			'enabled'        => $settings['enabled'] === '1',
			'active'         => $settings['enabled'] === '1' && self::isHookActive(),
			'hook_active'    => self::isHookActive(),
			'suffix'         => self::SUFFIX,
			'logo'           => getDolGlobalString('ONLINE_PAYMENT_LOGO_'.self::SUFFIX) !== '',
			'creditor'       => getDolGlobalString('ONLINE_PAYMENT_CREDITOR_'.self::SUFFIX),
			'colors'         => array(
				'primary'     => $settings['primary'],
				'button_text' => $settings['button_text'],
				'background'  => $settings['background'],
				'text'        => $settings['text'],
			),
			'radius'         => (int) $settings['radius'],
			'font'           => $settings['font'],
			'security'       => self::getSecurityStatus(),
			'preview_url'    => self::getPreviewUrl(),
			'settings_url'   => self::getSettingsUrl(),
			'module_version' => self::getModuleVersion(),
		);
	}

	/**
	 * Store a logo sent from the settings page
	 *
	 * The file must be a PNG, JPEG or WebP image of at most 1 MB. It is saved with the company logos, in the folder
	 * the payment page reads (logos/thumbs/), under a fixed name.
	 *
	 * @param  array $file Entry of $_FILES
	 * @return string      Translation key of the error, empty on success
	 */
	public static function saveLogo(array $file): string
	{
		global $conf, $db;

		if (empty($file['tmp_name']) || !empty($file['error']) || !is_uploaded_file($file['tmp_name'])) {
			return 'DoliWPshopPaymentLogoErrorUpload';
		}
		if ((int) $file['size'] > self::LOGO_MAX_SIZE) {
			return 'DoliWPshopPaymentLogoErrorSize';
		}

		$info = @getimagesize($file['tmp_name']);
		$mime = is_array($info) ? $info['mime'] : '';
		if (!array_key_exists($mime, self::LOGO_MIME_TYPES)) {
			return 'DoliWPshopPaymentLogoErrorType';
		}

		return self::storeLogo($file['tmp_name'], $mime, true);
	}

	/**
	 * Store the logo of the WPshop shop, downloaded from the shop
	 *
	 * The URL is asked again to the shop (never taken from the form) and must be on the shop site (same scheme, host
	 * and port as WPSHOP_URL_WORDPRESS). The download follows no redirection, stops at 1 MB and the file must be a
	 * PNG, JPEG or WebP image.
	 *
	 * @return string Translation key of the error, empty on success
	 */
	public static function saveLogoFromShop(): string
	{
		$style = self::fetchShopStyle();
		if ($style === null) {
			return 'DoliWPshopPaymentImportFailed';
		}
		if ($style['logo_url'] === '') {
			return 'DoliWPshopPaymentLogoErrorNoShopLogo';
		}
		if (!self::isShopUrl($style['logo_url']) || !function_exists('curl_init')) {
			return 'DoliWPshopPaymentLogoErrorShopUrl';
		}

		$tmpfile = tempnam(sys_get_temp_dir(), 'dwpslogo');
		$handle  = $tmpfile === false ? false : fopen($tmpfile, 'wb');
		if ($handle === false) {
			return 'DoliWPshopPaymentLogoErrorUpload';
		}

		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $style['logo_url']);
		curl_setopt($ch, CURLOPT_FILE, $handle);
		curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
		curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
		curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
		curl_setopt($ch, CURLOPT_TIMEOUT, 15);
		curl_setopt($ch, CURLOPT_MAXFILESIZE, self::LOGO_MAX_SIZE);
		curl_setopt($ch, CURLOPT_NOPROGRESS, false);
		// CURLOPT_XFERINFOFUNCTION (PHP 8.2+) replaces CURLOPT_PROGRESSFUNCTION, same callback
		curl_setopt($ch, defined('CURLOPT_XFERINFOFUNCTION') ? constant('CURLOPT_XFERINFOFUNCTION') : CURLOPT_PROGRESSFUNCTION, function ($resource, $dltotal, $dlnow) {
			return ($dlnow > self::LOGO_MAX_SIZE) ? 1 : 0; // Non-zero stops the download
		});
		$ok   = curl_exec($ch);
		$code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		curl_close($ch);
		fclose($handle);

		$error = '';
		if ($ok === false || $code !== 200) {
			$error = 'DoliWPshopPaymentLogoErrorUpload';
		} elseif (filesize($tmpfile) > self::LOGO_MAX_SIZE) {
			$error = 'DoliWPshopPaymentLogoErrorSize';
		} else {
			$info  = @getimagesize($tmpfile);
			$mime  = is_array($info) ? $info['mime'] : '';
			$error = array_key_exists($mime, self::LOGO_MIME_TYPES) ? self::storeLogo($tmpfile, $mime, false) : 'DoliWPshopPaymentLogoErrorType';
		}

		if (file_exists($tmpfile)) {
			unlink($tmpfile);
		}

		return $error;
	}

	/**
	 * Whether a URL is on the WPshop shop site (same scheme, host and port as WPSHOP_URL_WORDPRESS)
	 *
	 * @param  string $url URL
	 * @return bool
	 */
	public static function isShopUrl(string $url): bool
	{
		$shop   = parse_url(getDolGlobalString('WPSHOP_URL_WORDPRESS'));
		$target = parse_url($url);
		if (!is_array($shop) || !is_array($target) || empty($shop['host']) || empty($target['host'])) {
			return false;
		}

		$scheme = strtolower($target['scheme'] ?? '');
		if (!in_array($scheme, array('http', 'https'), true) || $scheme !== strtolower($shop['scheme'] ?? '')) {
			return false;
		}

		return strtolower($target['host']) === strtolower($shop['host']) && ($target['port'] ?? null) === ($shop['port'] ?? null);
	}

	/**
	 * Save a checked image file as the logo of the shop payments
	 *
	 * A new name on each save: the payment page shows the logo by its name, so browsers never keep the old one. The
	 * previous logo is only removed once the new one is in place.
	 *
	 * @param  string $path     Image file
	 * @param  string $mime     Image type, a key of LOGO_MIME_TYPES
	 * @param  bool   $uploaded True for a file sent by the form ($_FILES)
	 * @return string           Translation key of the error, empty on success
	 */
	private static function storeLogo(string $path, string $mime, bool $uploaded): string
	{
		global $conf, $db;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$dir = $conf->mycompany->dir_output.'/logos/thumbs';
		if (dol_mkdir($dir) < 0) {
			return 'DoliWPshopPaymentLogoErrorUpload';
		}

		$filename = self::LOGO_BASENAME.'_'.dol_now().'.'.self::LOGO_MIME_TYPES[$mime];
		if ($uploaded) {
			$result = dol_move_uploaded_file($path, $dir.'/'.$filename, 1, 0, 0);
		} else {
			$result = (dol_copy($path, $dir.'/'.$filename, '0', 1, 1) > 0) ? 1 : -1;
		}
		if ($result !== 1) {
			return 'DoliWPshopPaymentLogoErrorUpload';
		}

		dolibarr_set_const($db, 'ONLINE_PAYMENT_LOGO_'.self::SUFFIX, $filename, 'chaine', 0, '', $conf->entity);
		self::deleteLogoFiles($filename);

		return '';
	}

	/**
	 * Remove the logo of the shop payments
	 *
	 * @return void
	 */
	public static function deleteLogo()
	{
		global $conf, $db;

		self::deleteLogoFiles();
		dolibarr_del_const($db, 'ONLINE_PAYMENT_LOGO_'.self::SUFFIX, $conf->entity);
	}

	/**
	 * Delete the logo files of the shop payments
	 *
	 * @param  string $keep Name of a file to keep (the logo just saved)
	 * @return void
	 */
	private static function deleteLogoFiles(string $keep = '')
	{
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$dir = $conf->mycompany->dir_output.'/logos/thumbs';
		foreach (dol_dir_list($dir, 'files', 0, '^'.preg_quote(self::LOGO_BASENAME, '/').'(_\d+)?\.('.implode('|', self::LOGO_MIME_TYPES).')$') as $logofile) {
			if ($logofile['name'] !== $keep) {
				dol_delete_file($logofile['fullname'], 0, 0, 0, null, false, 0);
			}
		}
	}

	/**
	 * Save the name shown as creditor on the shop payments (plain text, empty = company name)
	 *
	 * @param  string $creditor Name
	 * @return void
	 */
	public static function saveCreditor(string $creditor)
	{
		global $conf, $db;

		$creditor = dol_trunc(trim(dol_string_nohtmltag($creditor, 1)), self::CREDITOR_MAX_LENGTH, 'right', 'UTF-8', 1);

		if ($creditor === '') {
			dolibarr_del_const($db, 'ONLINE_PAYMENT_CREDITOR_'.self::SUFFIX, $conf->entity);
		} else {
			dolibarr_set_const($db, 'ONLINE_PAYMENT_CREDITOR_'.self::SUFFIX, $creditor, 'chaine', 0, '', $conf->entity);
		}
	}

	/**
	 * Identity of the WPshop shop, to fill the settings form (never saved without the administrator)
	 *
	 * Route wpshop/v2/payment-style of WPshop: name, logo and main color of the site. With a main color, the button
	 * text takes white or near-black, whichever reads better on it.
	 *
	 * @return array{settings: array<string, string>, creditor: string, logo_url: string}|null Null when the shop
	 *         does not answer or is too old. settings: valid values found (keys of getSettingsDefinition())
	 */
	public static function fetchShopStyle()
	{
		dol_include_once('/doliwpshop/lib/api_doliwpshop.class.php');

		// WPshopAPI::get() decodes JSON into objects
		$response = WPshopAPI::get('/wp-json/wpshop/v2/payment-style');
		$encoded  = is_object($response) ? json_encode($response) : false;
		$response = is_string($encoded) ? json_decode($encoded, true) : null;
		if (!is_array($response) || !isset($response['colors']) || !is_array($response['colors'])) {
			return null;
		}

		$definition = self::getSettingsDefinition();
		$values     = array();
		$sources    = array_merge($response['colors'], array_intersect_key($response, array('radius' => 1, 'font' => 1)));
		foreach ($sources as $key => $value) {
			if (!isset($definition[$key]) || $key === 'enabled') {
				continue;
			}
			$clean = self::sanitizeSetting($definition[$key]['type'], $value);
			if ($clean !== null) {
				$values[$key] = $clean;
			}
		}

		if (isset($values['primary']) && !isset($values['button_text'])) {
			$light = '#ffffff';
			$dark  = '#111827';
			$values['button_text'] = (self::getContrastRatio($light, $values['primary']) >= self::getContrastRatio($dark, $values['primary'])) ? $light : $dark;
		}

		$creditor = isset($response['name']) && is_string($response['name']) ? trim(dol_string_nohtmltag($response['name'], 1)) : '';
		$logo_url = '';
		if (isset($response['logo']['url']) && is_string($response['logo']['url']) && self::isShopUrl($response['logo']['url'])) {
			$logo_url = $response['logo']['url'];
		}

		return array(
			'settings' => $values,
			'creditor' => dol_trunc($creditor, self::CREDITOR_MAX_LENGTH, 'right', 'UTF-8', 1),
			'logo_url' => $logo_url,
		);
	}

	/**
	 * Build the stylesheet of the payment pages
	 *
	 * Every rule is scoped by body.onlinepaymentbody (class of the three payment pages). Only validated values are
	 * written. The card field of Stripe is an iframe of Stripe: it keeps the look Dolibarr gives it.
	 *
	 * @param  array<string, string> $settings Settings (see getSettings())
	 * @param  Translate             $outputlangs Language of the texts added by the stylesheet
	 * @return string
	 */
	public static function buildCss(array $settings, $outputlangs): string
	{
		$fonts  = self::getFonts();
		$font   = $fonts[$settings['font']]['stack'];
		$radius = (int) $settings['radius'];

		$secure = self::cssString($outputlangs->transnoentitiesnoconv('DoliWPshopPaymentSecureNotice'));

		$css = <<<CSS
/* DoliWPshop: style of the Dolibarr payment pages opened from the WPshop shop (suffix=wpshop). Generated from the
   module settings, CSS only. */

body.onlinepaymentbody {
	--wps-pay-primary: {$settings['primary']};
	--wps-pay-button-text: {$settings['button_text']};
	--wps-pay-background: {$settings['background']};
	--wps-pay-text: {$settings['text']};
	--wps-pay-radius: {$radius}px;
	--wps-pay-font: {$font};
	--wps-pay-surface: #ffffff;
	--wps-pay-border: color-mix(in srgb, var(--wps-pay-text) 14%, transparent);
	--wps-pay-muted: color-mix(in srgb, var(--wps-pay-text) 64%, var(--wps-pay-surface));
	--wps-pay-focus: color-mix(in srgb, var(--wps-pay-primary) 35%, transparent);

	background: var(--wps-pay-background) !important;
	color: var(--wps-pay-text);
	font-family: var(--wps-pay-font);
	font-size: 15px;
	line-height: 1.5;
	-webkit-font-smoothing: antialiased;
}

body.onlinepaymentbody,
body.onlinepaymentbody input,
body.onlinepaymentbody button,
body.onlinepaymentbody select,
body.onlinepaymentbody textarea {
	font-family: var(--wps-pay-font);
}

/* Header: logo or name of the shop */
body.onlinepaymentbody .backgreypublicpayment {
	background: var(--wps-pay-surface);
	border-bottom: 1px solid var(--wps-pay-border);
	padding: 16px 20px;
	min-height: 0;
}

body.onlinepaymentbody .logopublicpayment {
	color: var(--wps-pay-text);
	font-size: 1.15rem;
	font-weight: 600;
}

body.onlinepaymentbody #dolpaymentlogo {
	max-height: 48px;
	max-width: 200px;
	width: auto;
	height: auto;
}

/* "Powered by Dolibarr": unknown to the customers of the shop */
body.onlinepaymentbody .poweredbypublicpayment {
	display: none;
}

/* Main column */
body.onlinepaymentbody #dolpublictable {
	width: 100% !important;
	max-width: 560px;
	margin: 0 auto;
	padding: 0 16px;
	box-sizing: border-box;
	border-collapse: separate;
}

body.onlinepaymentbody #dolpublictable > tbody > tr > td {
	text-align: center;
}

body.onlinepaymentbody #dolpublictable > tbody > tr > td.textpublicpayment {
	color: var(--wps-pay-text);
}

body.onlinepaymentbody #dolpublictable > tbody > tr:first-child > td.textpublicpayment strong {
	display: block;
	margin-top: 8px;
	font-size: 1.35rem;
	font-weight: 650;
	letter-spacing: -.01em;
}

body.onlinepaymentbody .opacitymedium {
	color: var(--wps-pay-muted);
	opacity: 1;
}

/* Order summary */
body.onlinepaymentbody #tablepublicpayment {
	background: var(--wps-pay-surface);
	border: 1px solid var(--wps-pay-border) !important;
	border-radius: var(--wps-pay-radius) !important;
	box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 4px 16px rgba(16, 24, 40, .05);
	width: 100% !important;
	box-sizing: border-box;
	padding: 20px 24px !important;
	margin: 8px 0 24px;
	border-collapse: separate;
	border-spacing: 0;
	text-align: left;
}

body.onlinepaymentbody #tablepublicpayment td {
	padding: 10px 0;
	vertical-align: baseline;
}

body.onlinepaymentbody #tablepublicpayment tr.CTableRow2 > td:first-child {
	color: var(--wps-pay-muted);
	padding-right: 16px;
	width: 40%;
}

body.onlinepaymentbody #tablepublicpayment tr.CTableRow2:has(.amount) > td {
	border-top: 1px solid var(--wps-pay-border);
}

body.onlinepaymentbody #tablepublicpayment b {
	font-weight: 600;
}

body.onlinepaymentbody #tablepublicpayment .pictofixedwidth {
	color: var(--wps-pay-primary) !important;
}

body.onlinepaymentbody #tablepublicpayment .amount {
	color: var(--wps-pay-text);
	font-size: 1.25rem;
	font-weight: 700;
}

/* Rows the customer does not need: introduction text, creditor and third party (both carry the company icon),
   technical payment code */
body.onlinepaymentbody #tablepublicpayment tr.hideonsmartphone,
body.onlinepaymentbody #tablepublicpayment tr.CTableRow2:has(.fa-building),
body.onlinepaymentbody #tablepublicpayment tr:has(input[name="fulltag"]) {
	display: none;
}

/* Payment buttons */
body.onlinepaymentbody .button.buttonpayment,
body.onlinepaymentbody #buttontopay {
	background: var(--wps-pay-primary) !important;
	color: var(--wps-pay-button-text) !important;
	border: 0 !important;
	border-radius: var(--wps-pay-radius) !important;
	box-shadow: 0 1px 2px rgba(16, 24, 40, .08);
	font-size: 1rem;
	font-weight: 600;
	text-transform: none;
	letter-spacing: normal;
	line-height: 1.35;
	height: auto !important;
	min-height: 48px;
	min-width: 0;
	width: 100%;
	max-width: none;
	margin: 0 0 12px;
	padding: 12px 16px !important;
	box-sizing: border-box;
	cursor: pointer;
	transition: filter .15s ease, box-shadow .15s ease;
}

body.onlinepaymentbody .button.buttonpayment:hover,
body.onlinepaymentbody #buttontopay:hover {
	filter: brightness(.93);
}

body.onlinepaymentbody .button.buttonpayment:focus-within,
body.onlinepaymentbody #buttontopay:focus-visible {
	box-shadow: 0 0 0 4px var(--wps-pay-focus);
	outline: none;
}

body.onlinepaymentbody .button.buttonpayment input[type="submit"] {
	background: transparent !important;
	color: inherit !important;
	border: 0;
	font: inherit;
	font-size: 1rem;
	text-transform: none;
	cursor: pointer;
}

body.onlinepaymentbody .button.buttonpayment .fa,
body.onlinepaymentbody .button.buttonpayment .buttonpaymentsmall {
	color: inherit;
	opacity: .85;
}

/* Card form */
body.onlinepaymentbody #dolpaymenttable {
	width: 100% !important;
	max-width: 560px;
	margin: 0 auto;
	padding: 0 16px;
	box-sizing: border-box;
}

body.onlinepaymentbody #dolpaymenttable .form-row {
	background: var(--wps-pay-surface);
	border: 1px solid var(--wps-pay-border);
	border-radius: var(--wps-pay-radius);
	padding: 20px 24px;
	margin-bottom: 20px;
	text-align: left;
}

body.onlinepaymentbody #dolpaymenttable label {
	display: block;
	margin-bottom: 10px;
	font-weight: 600;
}

body.onlinepaymentbody #cardholder-name,
body.onlinepaymentbody #card-element,
body.onlinepaymentbody #tablepublicpayment input[type="text"],
body.onlinepaymentbody #tablepublicpayment input[type="email"] {
	width: 100%;
	box-sizing: border-box;
	background: var(--wps-pay-surface);
	border: 1px solid var(--wps-pay-border) !important;
	border-radius: calc(var(--wps-pay-radius) * .75) !important;
	padding: 12px 14px !important;
	margin: 0 0 12px;
	color: var(--wps-pay-text);
	font-size: 1rem;
}

body.onlinepaymentbody #cardholder-name:focus,
body.onlinepaymentbody #card-element.StripeElement--focus {
	border-color: var(--wps-pay-primary) !important;
	box-shadow: 0 0 0 3px var(--wps-pay-focus);
	outline: none;
}

body.onlinepaymentbody #card-errors {
	color: #b42318;
	margin-top: 4px;
}

/* Secure payment notice: under the payment buttons, or under the card form once it is shown. Not shown when there
   is nothing to pay (order already paid) */
body.onlinepaymentbody:not(:has(#payment-form)) #dolpaymentform:has(.buttonpayment)::after,
body.onlinepaymentbody #payment-form::after {
	content: "{$secure}";
	display: block;
	max-width: 528px;
	margin: 4px auto 0;
	padding: 0 16px;
	color: var(--wps-pay-muted);
	font-size: .85rem;
	text-align: center;
}

/* Result pages (paymentok.php, paymentko.php): the messages are bare text in #dolpaymentdiv, split by <br>. The
   block becomes a centered card: the header leaves the flow to stay at the top of the page, a round icon comes
   before the texts, the return / retry link becomes a button. The card stays in normal flow: in a flex box, Chrome
   gives each <br> a full line whatever its style, and hiding one would join the texts around it. */
body.onlinepaymentbody #dolpaymentdiv {
	display: block;
	box-sizing: border-box;
	width: calc(100% - 32px);
	max-width: 480px;
	margin: 128px auto 32px;
	padding: 32px 28px;
	background: var(--wps-pay-surface);
	border: 1px solid var(--wps-pay-border);
	border-radius: var(--wps-pay-radius);
	box-shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 4px 16px rgba(16, 24, 40, .05);
	color: var(--wps-pay-text);
	text-align: center;
	line-height: 1.5;
}

body.onlinepaymentbody #dolpaymentdiv > .backgreypublicpayment {
	position: absolute;
	top: 0;
	left: 0;
	right: 0;
	box-sizing: border-box;
}

/* Empty lines: the <br> before the texts (3 on paymentok, 2 on paymentko), around the Font Awesome icon and before
   the link. The single <br> between two texts is kept. */
body.onlinepaymentbody #dolpaymentdiv > .backgreypublicpayment + br,
body.onlinepaymentbody #dolpaymentdiv > .backgreypublicpayment + br + br,
body.onlinepaymentbody #dolpaymentdiv:has(> center) > .backgreypublicpayment + br + br + br,
body.onlinepaymentbody #dolpaymentdiv > br:has(+ center),
body.onlinepaymentbody #dolpaymentdiv > br:has(+ a),
body.onlinepaymentbody #dolpaymentdiv > center,
body.onlinepaymentbody #dolpaymentdiv > .backimagepublicpayment {
	display: none;
}

/* Icon before the texts: success when paymentok.php shows its check icon, failure otherwise */
body.onlinepaymentbody #dolpaymentdiv::before {
	content: "\\00d7";
	display: flex;
	align-items: center;
	justify-content: center;
	width: 64px;
	height: 64px;
	margin: 0 auto 16px;
	border-radius: 50%;
	background: #fdecec;
	color: #b42318;
	font-size: 40px;
	line-height: 1;
}

body.onlinepaymentbody #dolpaymentdiv:has(> center)::before {
	content: "\\2713";
	background: #e7f6ec;
	color: #15803d;
	font-size: 32px;
	font-weight: 700;
}

/* Return to the shop / try again: button */
body.onlinepaymentbody #dolpaymentdiv > a {
	display: inline-block;
	margin-top: 20px;
	padding: 12px 24px;
	background: var(--wps-pay-primary);
	color: var(--wps-pay-button-text) !important;
	border-radius: var(--wps-pay-radius);
	font-weight: 600;
	text-decoration: none !important;
	transition: filter .15s ease;
}

body.onlinepaymentbody #dolpaymentdiv > a:hover {
	filter: brightness(.93);
}

body.onlinepaymentbody #dolpaymentdiv > a:focus-visible {
	outline: none;
	box-shadow: 0 0 0 4px var(--wps-pay-focus);
}

body.onlinepaymentbody #dolpaymentdiv > .warning {
	margin-top: 16px;
	text-align: left;
}

/* Footer */
body.onlinepaymentbody footer {
	color: var(--wps-pay-muted);
	opacity: 1;
}

/* Company block (name, address, identifiers): the shop already shows who the customer pays. The messages of
   ONLINE_PAYMENT_MESSAGE_FORM, printed before it, stay. */
body.onlinepaymentbody footer > span {
	display: none;
}

@media (max-width: 600px) {
	body.onlinepaymentbody #tablepublicpayment,
	body.onlinepaymentbody #dolpaymenttable .form-row {
		padding: 16px !important;
	}

	body.onlinepaymentbody #tablepublicpayment tr.CTableRow2 > td:first-child {
		width: auto;
	}
}

CSS;

		return $css;
	}

	/**
	 * Escape a text for a CSS string between double quotes
	 *
	 * @param  string $text Text
	 * @return string
	 */
	private static function cssString(string $text): string
	{
		$out = '';
		$length = mb_strlen($text, 'UTF-8');
		for ($i = 0; $i < $length; $i++) {
			$char = mb_substr($text, $i, 1, 'UTF-8');
			if (preg_match('/^[\p{L}\p{N} .,:;!?\'()\-]$/u', $char)) {
				$out .= $char;
			} else {
				$out .= '\\'.dechex(mb_ord($char, 'UTF-8')).' ';
			}
		}

		return $out;
	}
}
