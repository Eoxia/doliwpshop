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
 * \file    htdocs/custom/doliwpshop/admin/payment_page.php
 * \ingroup doliwpshop
 * \brief   Style of the payment page for the payments of the WPshop shop
 */

// Load Dolibarr environment
$res = @include("../../main.inc.php"); // From htdocs directory
if (! $res) {
	$res = @include("../../../main.inc.php"); // From "custom" directory
}
require_once DOL_DOCUMENT_ROOT . "/core/lib/admin.lib.php";
require_once DOL_DOCUMENT_ROOT . "/core/lib/files.lib.php";
require_once DOL_DOCUMENT_ROOT . "/core/lib/ajax.lib.php";
require_once __DIR__.'/../lib/doliwpshop.lib.php';
require_once __DIR__.'/../class/paymentpage_doliwpshop.class.php';

global $conf, $db, $langs, $mysoc, $user;

// Translations
$langs->loadLangs(array("admin", "doliwpshop@doliwpshop"));

// Access control
if (! $user->admin) accessforbidden();

// Parameters
$action     = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');

$definition = PaymentPageDoliWPshop::getSettingsDefinition();
$settings   = PaymentPageDoliWPshop::getSettings();
$prefill    = array(); // Values suggested by the shop, shown in the form but not saved
$prefillcreditor = null;
$shoplogourl     = '';

/*
 * Actions
 */

if ($action == 'update') {
	$error = 0;

	foreach ($definition as $key => $setting) {
		if ($key === 'enabled') {
			continue; // On/off switch, saved on its own (ajax_constantonoff)
		}
		$value = PaymentPageDoliWPshop::sanitizeSetting($setting['type'], GETPOST($key, 'alphanohtml'));
		if ($value === null) {
			$error++;
			setEventMessages($langs->trans('DoliWPshopPaymentInvalidValue', $langs->transnoentitiesnoconv('DoliWPshopPaymentSetting_'.$key)), null, 'errors');
			continue;
		}
		dolibarr_set_const($db, $setting['const'], $value, 'chaine', 0, '', $conf->entity);
	}

	PaymentPageDoliWPshop::saveCreditor(GETPOST('creditor', 'alphanohtml'));

	if (GETPOST('delete_logo', 'int')) {
		PaymentPageDoliWPshop::deleteLogo();
	} elseif (!empty($_FILES['logo']['name'])) {
		$logoerror = PaymentPageDoliWPshop::saveLogo($_FILES['logo']);
		if ($logoerror !== '') {
			$error++;
			setEventMessages($langs->trans($logoerror), null, 'errors');
		}
	} elseif (GETPOST('use_shop_logo', 'int')) {
		// The logo URL is asked again to the shop, never taken from the form
		$logoerror = PaymentPageDoliWPshop::saveLogoFromShop();
		if ($logoerror !== '') {
			$error++;
			setEventMessages($langs->trans($logoerror), null, 'errors');
		}
	}

	if (!$error) {
		setEventMessages($langs->trans('SetupSaved'), null, 'mesgs');
	}
	header('Location: '.$_SERVER['PHP_SELF']);
	exit;
}

if ($action == 'importshop') {
	$shopstyle = PaymentPageDoliWPshop::fetchShopStyle();
	if ($shopstyle === null) {
		setEventMessages($langs->trans('DoliWPshopPaymentImportFailed'), null, 'errors');
	} else {
		$prefill         = $shopstyle['settings'];
		$prefillcreditor = $shopstyle['creditor'] !== '' ? $shopstyle['creditor'] : null;
		$shoplogourl     = $shopstyle['logo_url'];
		if (empty($prefill) && $prefillcreditor === null && $shoplogourl === '') {
			setEventMessages($langs->trans('DoliWPshopPaymentImportEmpty'), null, 'warnings');
		} else {
			setEventMessages($langs->trans('DoliWPshopPaymentImportDone'), null, 'mesgs');
		}
	}
}

/*
 * View
 */

$title = $langs->trans('DoliWPshopPaymentPage');
$form  = new Form($db);

llxHeader('', $title, '', '', 0, 0, '', doliwpshop_header_css(), '', doliwpshop_body_classes());

$linkback = '<a href="'.($backtopage ?: DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.$langs->trans("BackToModuleList").'</a>';
print load_fiche_titre($langs->trans('DoliWPshopSetup'), $linkback, 'object_doliwpshop@doliwpshop');

$head = doliwpshopAdminPrepareHead();
print dol_get_fiche_head($head, 'paymentpage', '', -1, "doliwpshop@doliwpshop");

print '<p class="opacitymedium">'.$langs->trans('DoliWPshopPaymentPageIntro').'</p>';

// Module registered on the payment pages
if (!PaymentPageDoliWPshop::isHookActive()) {
	print info_admin($langs->trans('DoliWPshopPaymentHookInactive'), 0, 0, 'warning');
}

// Security of the payment links
$security = PaymentPageDoliWPshop::getSecurityStatus();
if (!$security['token_set']) {
	print info_admin($langs->trans('DoliWPshopPaymentSecurityNoToken'), 0, 0, 'error');
} elseif ($security['accept_any_token']) {
	print info_admin($langs->trans('DoliWPshopPaymentSecurityAcceptAny'), 0, 0, 'error');
}

// Readable colors
foreach (PaymentPageDoliWPshop::getContrastWarnings($settings) as $warning) {
	print info_admin($langs->trans('DoliWPshopPaymentContrastLow', $langs->transnoentitiesnoconv('DoliWPshopPaymentSetting_'.$warning[0]), $langs->transnoentitiesnoconv('DoliWPshopPaymentSetting_'.$warning[1]), price2num($warning[2])), 0, 0, 'warning');
}

$values = array_merge($settings, $prefill);

// On/off switch of the shop template, saved at once
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td class="titlefield">'.$langs->trans('Parameter').'</td><td>'.$langs->trans('Value').'</td></tr>';
print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans('DoliWPshopPaymentSetting_enabled'), $langs->trans('DoliWPshopPaymentSetting_enabledHelp')).'</td><td>';
print ajax_constantonoff($definition['enabled']['const'], array(), null, 0, 0, 1, 2, 0, 1);
print '</td></tr>';
print '</table>';
print '<br>';

print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" enctype="multipart/form-data">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="update">';

print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td class="titlefield">'.$langs->trans('DoliWPshopPaymentLook').'</td><td></td></tr>';

// Logo
$logo = getDolGlobalString('ONLINE_PAYMENT_LOGO_'.PaymentPageDoliWPshop::SUFFIX);
print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans('DoliWPshopPaymentSetting_logo'), $langs->trans('DoliWPshopPaymentSetting_logoHelp')).'</td><td>';
if ($shoplogourl !== '') {
	// Logo of the shop found by the import: shown from the shop, downloaded again by Dolibarr on save
	print '<img class="doliwpshop-payment-logo doliwpshop-prefilled" src="'.dol_escape_htmltag($shoplogourl).'" alt="" referrerpolicy="no-referrer"> ';
	print '<label class="marginleftonly"><input type="checkbox" name="use_shop_logo" value="1" checked> '.$langs->trans('DoliWPshopPaymentUseShopLogo').'</label><br>';
} elseif ($logo !== '' && dol_is_file($conf->mycompany->dir_output.'/logos/thumbs/'.$logo)) {
	print '<img class="doliwpshop-payment-logo" src="'.DOL_URL_ROOT.'/viewimage.php?modulepart=mycompany&amp;entity='.((int) $conf->entity).'&amp;file='.urlencode('logos/thumbs/'.$logo).'" alt=""> ';
	print '<label class="marginleftonly"><input type="checkbox" name="delete_logo" value="1"> '.$langs->trans('Delete').'</label><br>';
}
print '<input type="file" name="logo" accept="image/png,image/jpeg,image/webp">';
print '</td></tr>';

// Creditor
$creditorvalue = $prefillcreditor !== null ? $prefillcreditor : getDolGlobalString('ONLINE_PAYMENT_CREDITOR_'.PaymentPageDoliWPshop::SUFFIX);
print '<tr class="oddeven"><td>'.$form->textwithpicto($langs->trans('DoliWPshopPaymentSetting_creditor'), $langs->trans('DoliWPshopPaymentSetting_creditorHelp')).'</td><td>';
print '<input type="text" name="creditor" class="minwidth300'.($prefillcreditor !== null ? ' doliwpshop-prefilled' : '').'" maxlength="'.PaymentPageDoliWPshop::CREDITOR_MAX_LENGTH.'" value="'.dol_escape_htmltag($creditorvalue).'" placeholder="'.dol_escape_htmltag($mysoc->name).'">';
print '</td></tr>';

// Colors
foreach (array('primary', 'button_text', 'background', 'text') as $key) {
	print '<tr class="oddeven"><td>'.$langs->trans('DoliWPshopPaymentSetting_'.$key).'</td><td>';
	print '<input type="color" name="'.$key.'" id="'.$key.'" value="'.dol_escape_htmltag($values[$key]).'"'.(isset($prefill[$key]) ? ' class="doliwpshop-prefilled"' : '').'>';
	print ' <span class="opacitymedium">'.dol_escape_htmltag($values[$key]).'</span>';
	print '</td></tr>';
}

// Radius
print '<tr class="oddeven"><td>'.$langs->trans('DoliWPshopPaymentSetting_radius').'</td><td>';
print '<input type="number" name="radius" min="0" max="24" step="1" class="width50" value="'.((int) $values['radius']).'"> px';
print '</td></tr>';

// Font
$fontoptions = array();
foreach (PaymentPageDoliWPshop::getFonts() as $key => $font) {
	$fontoptions[$key] = $langs->trans($font['label']);
}
print '<tr class="oddeven"><td>'.$langs->trans('DoliWPshopPaymentSetting_font').'</td><td>';
print $form->selectarray('font', $fontoptions, $values['font']);
print '</td></tr>';

print '</table>';

print '<div class="center">';
print '<input type="submit" class="button button-save" value="'.$langs->trans('Save').'">';
print '</div>';
print '</form>';

// Import the colors of the shop, preview
print '<div class="tabsAction">';
print '<form method="POST" action="'.$_SERVER['PHP_SELF'].'" class="inline-block">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="importshop">';
print '<input type="submit" class="butAction" value="'.dol_escape_htmltag($langs->trans('DoliWPshopPaymentImport')).'" title="'.dol_escape_htmltag($langs->trans('DoliWPshopPaymentImportHelp')).'">';
print '</form>';

if (PaymentPageDoliWPshop::isEnabled()) {
	print '<a class="butAction" href="'.dol_escape_htmltag(PaymentPageDoliWPshop::getPreviewUrl()).'" target="_blank" rel="noopener noreferrer">'.$langs->trans('DoliWPshopPaymentPreview').'</a>';
} else {
	print '<span class="butActionRefused classfortooltip" title="'.dol_escape_htmltag($langs->trans('DoliWPshopPaymentPreviewDisabled')).'">'.$langs->trans('DoliWPshopPaymentPreview').'</span>';
}
print '</div>';

print dol_get_fiche_end();

llxFooter();
$db->close();
