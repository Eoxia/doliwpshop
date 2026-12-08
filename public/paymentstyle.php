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
 * \file    htdocs/custom/doliwpshop/public/paymentstyle.php
 * \ingroup doliwpshop
 * \brief   Stylesheet of the public payment pages opened from the WPshop shop
 *
 * Public file (the payment pages need no login), like the Dolibarr themes. It only writes validated settings, see
 * PaymentPageDoliWPshop::buildCss(). Empty when the shop style is turned off.
 *
 * Not in css/: some hosts (o2switch) refuse any PHP file served from a css folder (HTTP 406).
 */

if (!defined('NOREQUIRESOC')) {
	define('NOREQUIRESOC', '1');
}
if (!defined('NOCSRFCHECK')) {
	define('NOCSRFCHECK', 1);
}
if (!defined('NOTOKENRENEWAL')) {
	define('NOTOKENRENEWAL', 1);
}
if (!defined('NOLOGIN')) {
	define('NOLOGIN', 1);
}
if (!defined('NOREQUIREMENU')) {
	define('NOREQUIREMENU', 1);
}
if (!defined('NOREQUIREHTML')) {
	define('NOREQUIREHTML', 1);
}
if (!defined('NOREQUIREAJAX')) {
	define('NOREQUIREAJAX', '1');
}
if (!defined('NOIPCHECK')) {
	define('NOIPCHECK', '1');
}
if (!defined('NOBROWSERNOTIF')) {
	define('NOBROWSERNOTIF', '1');
}

// Entity of the payment page (multicompany), read before main.inc.php like the payment pages do
$entity = (!empty($_GET['e']) ? (int) $_GET['e'] : 1);
if ($entity > 0) {
	define('DOLENTITY', $entity);
}

// Load Dolibarr environment
$res = @include '../../main.inc.php'; // From htdocs directory
if (!$res) {
	$res = @include '../../../main.inc.php'; // From "custom" directory
}
if (!$res) {
	http_response_code(500);
	exit;
}

require_once __DIR__.'/../class/paymentpage_doliwpshop.class.php';

global $langs;

// The payment pages add "?lang=xx_XX" to the URL, which ends with the empty parameter "l" (see getStylesheetUrl())
if (preg_match('/lang=([a-z]{2}_[A-Z]{2})/', (string) GETPOST('l', 'alphanohtml'), $reg)) {
	$langs->setDefaultLang($reg[1]);
}
$langs->load('doliwpshop@doliwpshop');

top_httphead('text/css');
header('X-Content-Type-Options: nosniff');

if (!PaymentPageDoliWPshop::isEnabled()) {
	header('Cache-Control: no-cache');
	print '/* DoliWPshop: shop style turned off */'."\n";
	exit;
}

// The URL changes with the settings (parameter v), so the file can be cached
header('Cache-Control: public, max-age=86400');

print PaymentPageDoliWPshop::buildCss(PaymentPageDoliWPshop::getSettings(), $langs);
