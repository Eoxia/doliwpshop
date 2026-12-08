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
 * \file    htdocs/custom/doliwpshop/admin/payment_preview.php
 * \ingroup doliwpshop
 * \brief   Preview of the payment page with the shop style, on a fictitious order
 *
 * Same header, markup and texts as public/payment/newpayment.php (summary of an order, then the card form), with the
 * stylesheet of the shop payments. No customer data, nothing can be paid: the buttons only switch between both steps.
 * A real free payment page cannot be used: with PAYMENT_SECURITY_TOKEN set, newpayment.php refuses every key when
 * there is no source.
 */

// Load Dolibarr environment
$res = @include("../../main.inc.php"); // From htdocs directory
if (! $res) {
	$res = @include("../../../main.inc.php"); // From "custom" directory
}
require_once DOL_DOCUMENT_ROOT.'/core/lib/company.lib.php';
require_once __DIR__.'/../class/paymentpage_doliwpshop.class.php';

global $conf, $db, $langs, $mysoc, $user;

$langs->loadLangs(array("main", "other", "dict", "bills", "companies", "errors", "orders", "paypal", "stripe", "doliwpshop@doliwpshop"));

// Access control
if (! $user->admin) accessforbidden();

$step = GETPOST('step', 'aZ09') === 'card' ? 'card' : 'summary';

$suffix = PaymentPageDoliWPshop::SUFFIX;

// Creditor, as newpayment.php defines it
$creditor = $mysoc->name;
if (getDolGlobalString('ONLINE_PAYMENT_CREDITOR_'.$suffix)) {
	$creditor = getDolGlobalString('ONLINE_PAYMENT_CREDITOR_'.$suffix);
} elseif (getDolGlobalString('ONLINE_PAYMENT_CREDITOR')) {
	$creditor = getDolGlobalString('ONLINE_PAYMENT_CREDITOR');
}

// Logo, as newpayment.php looks for it
$logosmall = $mysoc->logo_small;
$logo      = $mysoc->logo;
if (getDolGlobalString('ONLINE_PAYMENT_LOGO_'.$suffix)) {
	$logosmall = getDolGlobalString('ONLINE_PAYMENT_LOGO_'.$suffix);
} elseif (getDolGlobalString('ONLINE_PAYMENT_LOGO')) {
	$logosmall = getDolGlobalString('ONLINE_PAYMENT_LOGO');
}
$urllogo = '';
if (!empty($logosmall) && is_readable($conf->mycompany->dir_output.'/logos/thumbs/'.$logosmall)) {
	$urllogo = DOL_URL_ROOT.'/viewimage.php?modulepart=mycompany&amp;entity='.((int) $conf->entity).'&amp;file='.urlencode('logos/thumbs/'.$logosmall);
} elseif (!empty($logo) && is_readable($conf->mycompany->dir_output.'/logos/'.$logo)) {
	$urllogo = DOL_URL_ROOT.'/viewimage.php?modulepart=mycompany&amp;entity='.((int) $conf->entity).'&amp;file='.urlencode('logos/'.$logo);
}

/*
 * View
 */

$head = '';
if (PaymentPageDoliWPshop::isEnabled()) {
	$head = '<link rel="stylesheet" type="text/css" href="'.dol_escape_htmltag(PaymentPageDoliWPshop::getStylesheetUrl()).'?lang='.urlencode($langs->defaultlang).'">'."\n";
}

$conf->dol_hide_topmenu  = 1;
$conf->dol_hide_leftmenu = 1;

llxHeader($head, $langs->trans("PaymentForm"), '', '', 0, 0, '', '', '', 'onlinepaymentbody', '<div><div>');

// Preview banner, outside the page markup
print '<div class="warning" style="margin: 0; text-align: center;">'.$langs->trans('DoliWPshopPaymentPreviewBanner');
if (!PaymentPageDoliWPshop::isEnabled()) {
	print ' '.$langs->trans('DoliWPshopPaymentPreviewDisabled');
}
print '</div>';

print '<span id="dolpaymentspan"></span>'."\n";
print '<div class="center">'."\n";
print '<form id="dolpaymentform" class="center" name="paymentform" action="'.$_SERVER['PHP_SELF'].'" method="GET">'."\n";
print '<input type="hidden" name="step" value="card">';

// Header: logo or creditor
if ($urllogo) {
	print '<div class="backgreypublicpayment">';
	print '<div class="logopublicpayment">';
	print '<img id="dolpaymentlogo" src="'.$urllogo.'">';
	print '</div>';
	if (!getDolGlobalString('MAIN_HIDE_POWERED_BY')) {
		print '<div class="poweredbypublicpayment opacitymedium right"><a class="poweredbyhref" href="https://www.dolibarr.org" target="dolibarr" rel="noopener">'.$langs->trans("PoweredBy").'<br><img class="poweredbyimg" src="'.DOL_URL_ROOT.'/theme/dolibarr_logo.svg" width="80px"></a></div>';
	}
	print '</div>';
} elseif ($creditor) {
	print '<div class="backgreypublicpayment">';
	print '<div class="logopublicpayment">';
	print dol_escape_htmltag($creditor);
	print '</div>';
	print '</div>';
}

// Summary of a fictitious order
print '<table id="dolpublictable" summary="Payment form" class="center">'."\n";
print '<tr><td class="textpublicpayment"><br><strong>'.$langs->trans("WelcomeOnPaymentPage").'</strong></td></tr>'."\n";
print '<tr><td class="textpublicpayment"><span class="opacitymedium">'.$langs->trans("ThisScreenAllowsYouToPay", dol_escape_htmltag((string) $creditor)).'</span><br><br></td></tr>'."\n";

print '<tr><td align="center">';
print '<table class="centpercent left" id="tablepublicpayment">';
print '<tr class="hideonsmartphone"><td colspan="2" class="opacitymedium">'.$langs->trans("ThisIsInformationOnPayment").'...<br><br></td></tr>'."\n";
print '<tr class="CTableRow2"><td class="CTableRow2">'.$langs->trans("Creditor").'</td><td class="CTableRow2">'.img_picto('', 'company', 'class="pictofixedwidth"').'<b>'.dol_escape_htmltag((string) $creditor).'</b></td></tr>'."\n";
print '<tr class="CTableRow2"><td class="CTableRow2">'.$langs->trans("ThirdParty").'</td><td class="CTableRow2">'.img_picto('', 'company', 'class="pictofixedwidth"').'<b>'.$langs->trans('DoliWPshopPaymentPreviewCustomer').'</b></td></tr>'."\n";
print '<tr class="CTableRow2"><td class="CTableRow2">'.$langs->trans("Designation").'</td><td class="CTableRow2"><b>'.$langs->trans("PaymentOrderRef", 'CO0000-0000').'</b></td></tr>'."\n";
print '<tr class="CTableRow2"><td class="CTableRow2">'.$langs->trans("Amount").'</td><td class="CTableRow2"><b class="amount">'.price(49.90, 1, $langs, 1, -1, -1, $conf->currency).'</b></td></tr>'."\n";
print '<tr class="CTableRow2"><td class="CTableRow2">'.$langs->trans("PaymentCode").'</td><td class="CTableRow2"><b>ORD=0.CUS=0</b><input type="hidden" name="fulltag" value="ORD=0.CUS=0"></td></tr>'."\n";
print '</table>';

if ($step === 'summary') {
	print '<div class="button buttonpayment" id="div_dopayment_stripe">';
	print '<span class="fa fa-credit-card"></span> ';
	print '<input class="" type="submit" id="dopayment_stripe" value="'.dol_escape_htmltag($langs->trans("StripeDoPayment")).'">';
	print '<br>';
	print '<span class="buttonpaymentsmall">'.$langs->trans("CreditOrDebitCard").'</span>';
	print '</div>';
}

print '</td></tr>'."\n";
print '</table>'."\n";
print '</form>'."\n";
print '</div>'."\n";

// Card form, without Stripe: plain fields that look like it
if ($step === 'card') {
	print '<br>';
	print '<form action="'.$_SERVER['PHP_SELF'].'" method="GET" id="payment-form">';
	print '<table id="dolpaymenttable" summary="Payment form" class="center centpercent">';
	print '<tbody><tr><td class="textpublicpayment">';
	print '<div class="form-row left">';
	print '<label for="card-element">'.$langs->trans("CreditOrDebitCard").'</label>';
	print '<br><input id="cardholder-name" class="marginbottomonly" type="text" placeholder="'.dol_escape_htmltag($langs->trans("CardOwner")).'" autocomplete="off">';
	print '<div id="card-element" class="StripeElement"><span class="opacitymedium">4242 4242 4242 4242 &nbsp; MM / AA &nbsp; CVC</span></div>';
	print '<div id="card-errors" role="alert"></div>';
	print '</div>';
	print '<br><button type="submit" class="button buttonpayment" id="buttontopay">'.$langs->trans("ValidatePayment").'</button>';
	print '</td></tr></tbody></table>';
	print '</form>';
}

htmlPrintOnlineFooter($mysoc, $langs, 1, $suffix);

llxFooter('', 'public');
$db->close();
