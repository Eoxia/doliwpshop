<?php
/* Copyright (C) 2020 Eoxia
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

use Luracast\Restler\RestException;

require_once DOL_DOCUMENT_ROOT .'/core/lib/product.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/modules/product/modules_product.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/categories.lib.php';

require_once DOL_DOCUMENT_ROOT.'/variants/class/ProductCombination.class.php';

require_once DOL_DOCUMENT_ROOT.'/societe/class/societe.class.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';

require_once DOL_DOCUMENT_ROOT.'/product/class/api_products.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/api_thirdparties.class.php';
require_once DOL_DOCUMENT_ROOT.'/categories/class/api_categories.class.php';
require_once DOL_DOCUMENT_ROOT.'/societe/class/api_contacts.class.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/api_orders.class.php';
require_once DOL_DOCUMENT_ROOT.'/comm/propal/class/api_proposals.class.php';
require_once __DIR__.'/paymentpage_doliwpshop.class.php';

/**
 * \file     htdocs/custom/doliwpshop/class/api_doliwpshop.class.php
 * \ingroup doliwpshop
 * \brief   File for API management of myobject.
 */

/**
 * API class for doliwpshop myobject
 *
 * @property DoliDB db
 * @access protected
 * @class  DolibarrApiAccess {@requires user,external}
 */
class DoliWPshop extends DolibarrApi
{
	/**
	 * @var Product
	 */
	private $product;

	/**
	 * Constructor
	 *
	 * @url     GET /
	 *
	 */
	function __construct()
	{
		global $db, $conf;
		$this->db = $db;
		$this->product = new Product($this->db);
		$this->societe = new Societe($this->db);
		$this->category = new Categorie($this->db);
		$this->order = new Commande($this->db);
	}

	/**
	 * Check if the API key has permissions and the module is responsive
	 *
	 * Checks every right of doliwpshop_get_required_rights() and lists all the missing ones at once, in the form
	 * "Missing rights: 81 commande->lire (Read customers orders); 82 commande->creer (...)", read by WPshop.
	 *
	 * @url GET /checkPermissions
	 */
	public function checkPermissions() {
		require_once __DIR__ . '/../lib/doliwpshop.lib.php';

		$missing = doliwpshop_get_missing_rights(DolibarrApiAccess::$user);

		if (!empty($missing)) {
			$list = array();
			foreach ($missing as $id => $description) {
				$list[] = $id . ' ' . $description;
			}
			throw new RestException(403, 'Missing rights: ' . implode('; ', $list));
		}

		return array(
			'success' => array(
				'code' => 200,
				'message' => 'OK',
				'user' => array(
					'id' => \DolibarrApiAccess::$user->id,
					'login' => \DolibarrApiAccess::$user->login,
					'name' => \DolibarrApiAccess::$user->getFullName(null)
				)
			)
		);
	}

	/**
	 * @param integer $wp_id
	 * @param integer $doli_id
	 *
	 * @url GET /associateProduct
	 */
	public function associateProduct($wp_id, $doli_id) {
		$result = $this->product->fetch($doli_id);

		// fetch() returns 0 when not found, -1 on error.
		if ($result <= 0) {
			throw new RestException(404, 'Product not found');
		}

		if (!DolibarrApi::_checkAccessToResource('product', $this->product->id)) {
			throw new RestException(401, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$oldproduct = dol_clone($this->product, 0);

		$this->product->array_options['options__wps_id'] = $wp_id;

		$updatetype = false;

		if ($this->product->type != $oldproduct->type && ($this->product->isProduct() || $this->product->isService())) {
			$updatetype = true;
		}

		$result = $this->product->update($doli_id, DolibarrApiAccess::$user, 1, 'update', $updatetype);

		return $result;
	}

	/**
	 * @param integer $wp_id
	 * @param integer $doli_id
	 *
	 * @url GET /associatecategory
	 */
	public function associateCategory($wp_id, $doli_id) {
		$result = $this->category->fetch($doli_id);

		// fetch() returns 0 when not found, -1 on error.
		if ($result <= 0) {
			throw new RestException(404, 'Category not found');
		}

		if (!DolibarrApi::_checkAccessToResource('category', $this->category->id)) {
			throw new RestException(401, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$this->category->array_options['options__wps_id'] = $wp_id;

		// Categorie::update(User $user, $notrigger = 0) also saves the extrafields.
		$result = $this->category->update(DolibarrApiAccess::$user);
		if ($result < 0) {
			throw new RestException(500, 'Error when updating category: '.$this->category->error);
		}

		return $result;
	}

	/**
	 * @param integer $wp_id
	 * @param integer $doli_id
	 *
	 * @url GET /associateThirdparty
	 */
	public function associateThirdparty($wp_id, $doli_id) {
		$result = $this->societe->fetch($doli_id);

		if (!$result) {
			throw new RestException(404, 'Thirdparty not found');
		}

		if (!DolibarrApi::_checkAccessToResource('societe', $this->societe->id)) {
			throw new RestException(401, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$oldsociety = dol_clone($this->societe, 0);

		$this->societe->array_options['options__wps_id'] = $wp_id;

		$updatetype = false;

		if ($this->societe->type != $oldsociety->type) {
			$updatetype = true;
		}

		$result = $this->societe->update($doli_id, DolibarrApiAccess::$user, 1, 'update', $updatetype);

		return $result;
	}

	/**
	 * @param integer $doli_id
	 *
	 * @url GET /getOnlinePaymentUrl
	 */
	public function getOnlinePaymentUrl($doli_id) {
		global $conf;

		$result = $this->order->fetch($doli_id);

		if (!$result) {
			throw new RestException(404, 'Order not found');
		}

		if (!DolibarrApi::_checkAccessToResource('commande', $this->order->id)) {
			throw new RestException(401, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		$url = '';

		$useonlinepayment = (!empty($conf->paypal->enabled) || !empty($conf->stripe->enabled) || !empty($conf->paybox->enabled));
		if (!empty($conf->global->ORDER_HIDE_ONLINE_PAYMENT_ON_ORDER)) $useonlinepayment = 0;
		if ($this->order->statut != Commande::STATUS_DRAFT && $useonlinepayment)
		{
			require_once DOL_DOCUMENT_ROOT.'/core/lib/payments.lib.php';
			$url = getOnlinePaymentUrl(0, 'order',  $this->order->ref);

			// Payments of the shop: suffix=wpshop gives them the shop style (only when it is turned on)
			$url = PaymentPageDoliWPshop::addSuffixToUrl($url);
		}

		return $url;
	}

	/**
	 * State of the payment page of the shop
	 *
	 * Read by WPshop to show it in its settings: shop style turned on or not, links to preview it and to change it
	 * in Dolibarr, and the security of the payment links (PAYMENT_SECURITY_TOKEN).
	 *
	 * @return array
	 *
	 * @url GET /getPaymentPageStatus
	 */
	public function getPaymentPageStatus() {
		// Tells whether the payment links are protected: only for the users of the module (the WPshop API user)
		if (empty(DolibarrApiAccess::$user->rights->doliwpshop->read)) {
			throw new RestException(403, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}

		return PaymentPageDoliWPshop::getStatus();
	}

	/**
	 * List the files of a product or service, like its "Linked files" tab.
	 *
	 * The core documents API only reads the ref folder (produit/<ref>/). When PRODUCT_USE_OLD_PATH_FOR_PHOTO is on,
	 * Dolibarr stores the photos (new uploads included) in the old folder produit/<x>/<y>/<id>/photos/, so the core
	 * API returns nothing. Priority: the ref folder first; the old folder only when the ref folder has no file.
	 *
	 * Each entry has the core documents API fields (name, filename, level1name, relativename, fullname, date, size,
	 * content-type, position, cover) plus "source" (normal|old). Files are sorted like Dolibarr: position, then name.
	 * An empty array when the product has no file.
	 *
	 * @param integer $doli_id Id of the product or service
	 *
	 * @return array
	 *
	 * @url GET /getProductFiles
	 */
	public function getProductFiles($doli_id) {
		$this->fetchProductForFiles($doli_id);

		$found = $this->findProductFiles();

		// An empty list (not a 404): a 404 tells WPshop that this route does not exist (older doliwpshop).
		return $found['files'];
	}

	/**
	 * Download a file of a product or service, searched with the same priority as getProductFiles.
	 *
	 * Only the file name is accepted (no path): the file is looked for in the folders of this product only.
	 * Same answer as the core documents/download route.
	 *
	 * @param integer $doli_id  Id of the product or service
	 * @param string  $filename File name, as returned by getProductFiles
	 *
	 * @return array
	 *
	 * @url GET /downloadProductFile
	 */
	public function downloadProductFile($doli_id, $filename) {
		$this->fetchProductForFiles($doli_id);

		$filename = (string) $filename;
		if ($filename === '' || $filename !== basename($filename) || strpos($filename, '..') !== false) {
			throw new RestException(400, 'Bad value for parameter filename');
		}

		$found = $this->findProductFiles();
		foreach ($found['files'] as $file) {
			if ($file['name'] !== $filename) {
				continue;
			}

			$fullpath = dol_osencode($file['fullname']);
			if (!is_readable($fullpath)) {
				break;
			}

			return array(
				'filename'     => $file['name'],
				'content-type' => dol_mimetype($file['name']),
				'filesize'     => filesize($fullpath),
				'content'      => base64_encode(file_get_contents($fullpath)),
				'encoding'     => 'base64',
				'source'       => $file['source'],
			);
		}

		throw new RestException(404, 'File not found');
	}

	/**
	 * Fetch the product or service and check the API user may read it.
	 *
	 * @param integer $doli_id Id of the product or service
	 *
	 * @return void
	 */
	private function fetchProductForFiles($doli_id) {
		$result = $this->product->fetch((int) $doli_id);
		if ($result <= 0) {
			throw new RestException(404, 'Product not found');
		}

		$isservice = ((int) $this->product->type === Product::TYPE_SERVICE);
		if (!DolibarrApiAccess::$user->hasRight($isservice ? 'service' : 'produit', 'lire')) {
			throw new RestException(403);
		}

		if (!DolibarrApi::_checkAccessToResource('product', $this->product->id)) {
			throw new RestException(401, 'Access not allowed for login '.DolibarrApiAccess::$user->login);
		}
	}

	/**
	 * Files of the fetched product: ref folder first, old photos folder only if the ref folder has none.
	 *
	 * @return array{source:string, files:array}
	 */
	private function findProductFiles() {
		global $conf;

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';

		$object = $this->product;
		$entity = !empty($object->entity) ? $object->entity : $conf->entity;
		$module = ((int) $object->type === Product::TYPE_SERVICE && isModEnabled('service')) ? 'service' : 'product';
		$root   = $conf->$module->multidir_output[$entity];

		// Same folders as product/document.php.
		$dirs = array('normal' => $root.'/'.get_exdir(0, 0, 0, 1, $object, 'product'));
		if (getDolGlobalInt('PRODUCT_USE_OLD_PATH_FOR_PHOTO')) {
			$dirs['old'] = $root.'/'.substr(substr('000'.$object->id, -2), 1, 1).'/'.substr(substr('000'.$object->id, -2), 0, 1).'/'.$object->id.'/photos';
		}

		foreach ($dirs as $source => $dir) {
			$files = dol_dir_list($dir, 'files', 0, '', '(\.meta|_preview.*\.png)$', 'name', SORT_ASC, 1);
			if (!empty($files)) {
				return array('source' => $source, 'files' => $this->completeProductFiles($files, $dir, $source));
			}
		}

		return array('source' => '', 'files' => array());
	}

	/**
	 * Add the core API fields and the Dolibarr position (read only from the ECM index), then sort by position.
	 *
	 * Files missing from the ECM index go last, like in Dolibarr. Nothing is written to the database.
	 *
	 * @param array  $files  Files from dol_dir_list
	 * @param string $dir    Absolute folder
	 * @param string $source normal|old
	 *
	 * @return array
	 */
	private function completeProductFiles($files, $dir, $source) {
		$relativedir = trim(preg_replace('/^'.preg_quote(DOL_DATA_ROOT, '/').'/', '', $dir), '/\\');
		$indexed     = array();
		foreach (dol_dir_list_in_database($relativedir, '', null, 'name', SORT_ASC) as $line) {
			$indexed[$line['name']] = $line;
		}

		foreach ($files as $key => $file) {
			$line = isset($indexed[$file['name']]) ? $indexed[$file['name']] : null;

			$files[$key]['filename']     = $file['name'];
			$files[$key]['content-type'] = dol_mimetype($file['name']);
			$files[$key]['position']     = ($line && $line['position'] !== '' && $line['position'] !== null) ? (int) $line['position'] : 999999;
			$files[$key]['cover']        = $line ? (int) $line['cover'] : 0;
			$files[$key]['source']       = $source;
		}

		usort($files, function ($a, $b) {
			if ($a['position'] !== $b['position']) {
				return $a['position'] < $b['position'] ? -1 : 1;
			}
			return strcmp($a['name'], $b['name']);
		});

		return $files;
	}

}


