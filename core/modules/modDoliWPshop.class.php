<?php
/* Copyright (C) 2019-2020 Eoxia <dev@eoxia.com>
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

/**
 *  \defgroup   doliwpshop     Module DoliWPshop
 *  \brief      DoliWPshop module descriptor.
 *
 *  \file       htdocs/custom/doliwpshop/core/modules/modDoliWPshop.class.php
 *  \ingroup    doliwpshop
 *  \brief      Description and activation file for module DoliWPshop
 */
include_once DOL_DOCUMENT_ROOT . '/core/modules/DolibarrModules.class.php';

/**
 *  Description and activation class for module DoliWPshop
 */
class modDoliWPshop extends DolibarrModules {
	/**
	 * Constructor. Define names, constants, directories, boxes, permissions
	 *
	 * @param   DoliDB  $db  Database handler
	 */
	public function __construct( $db ) {
		global $langs, $conf;

		$this->db = $db;

		$this->numero          = 800000;
		$this->rights_class    = 'doliwpshop';
		$this->family          = "Connectors";
		$this->module_position = '90';
		$this->name            = preg_replace( '/^mod/i', '', get_class( $this ) );
		$this->description     = $langs->trans("ModuleDoliWPshopDesc");
		$this->descriptionlong = $langs->trans("ModuleDoliWPshopDescLong");
		$this->editor_name     = 'Eoxia';
		$this->editor_url      = 'https://eoxia.com';
		$this->version         = '23.0.1';
		$this->const_name      = 'MAIN_MODULE_' . strtoupper( $this->name );
		$this->picto           = 'doliwpshop@doliwpshop';

		$this->module_parts = array(
			'triggers'          => 1,
			'login'             => 0,
			'substitutions'     => 0,
			'menus'             => 0,
			'theme'             => 0,
			'tpl'               => 0,
			'barcode'           => 0,
			'models'            => 0,
			'moduleforexternal' => 0,
			'hooks'             => array(
				'productcard',
				'thirdpartycard',
				'categorycard',
				'producttranslationcard',
				'newpayment', // Public payment pages: style of the shop payments (see PaymentPageDoliWPshop)
			)
		);

		$this->dirs = array("/doliwpshop/temp");

		// Config pages.
		$this->config_page_url = array("doliwpshop.php@doliwpshop");

		// Dependencies
		$this->hidden       = false;
		$this->depends      = array("modSociete","modPropale","modCommande","modFacture","modBanque","modProduct","modService","modStock","modAgenda","modCategorie","modApi","modPaypal","modStripe");
		$this->requiredby   = array();
		$this->conflictwith = array();
		$this->langfiles    = array("doliwpshop@doliwpshop");
		$this->phpmin                  = array(7, 4);
		$this->need_dolibarr_version   = array(23, 0); // Minimum version of Dolibarr required by module
		$this->max_dolibarr_version    = array(24, 0); // Maximum version of Dolibarr supported by module
		$this->warnings_activation     = array();
		$this->warnings_activation_ext = array();
		//$this->automatic_activation = array('FR'=>'WPshopWasAutomaticallyActivatedBecauseOfYourCountryChoice');
		//$this->always_enabled = true;								// If true, can't be disabled

		// Constants
		if ( ! isset( $conf->doliwpshop ) || ! isset( $conf->doliwpshop->enabled ) ) {
			$conf->doliwpshop          = new stdClass();
			$conf->doliwpshop->enabled = 0;
		}

		// Array to add new pages in new tabs
		$this->tabs = array();
		$this->tabs[] = array('data' => 'product_admin:+productLangAttributes:Attributs supplémentaires (Traduction):@doliwpshop:$conf->global->MAIN_MULTILANGS:/custom/doliwpshop/admin/product_lang_extrafields.php');
		$this->tabs[] = array('data' => 'product:+translate_doliwpshop:Traduction WPshop:@doliwpshop:$conf->global->MAIN_MULTILANGS:/custom/doliwpshop/traduction_doliwpshop.php?id=__ID__');
		
		// Permissions provided by this module
		$this->rights = array();

		$r                     = 0;
		$this->rights[$r][0] = $this->numero.$r;    // Permission id (must not be already used)
		$this->rights[$r][1] = $langs->trans("ReadRightDoliWPshop");    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'read';                // In php code, permission will be checked by test if ($user->rights->wpshop->level1->level2)
		$this->rights[$r][5] = '';                    // In php code, permission will be checked by test if ($user->rights->wpshop->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero.$r;    // Permission id (must not be already used)
		$this->rights[$r][1] = $langs->trans("CreateRightDoliWPshop");    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'write';                // In php code, permission will be checked by test if ($user->rights->wpshop->level1->level2)
		$this->rights[$r][5] = '';                    // In php code, permission will be checked by test if ($user->rights->wpshop->level1->level2)

		$r++;
		$this->rights[$r][0] = $this->numero.$r;    // Permission id (must not be already used)
		$this->rights[$r][1] = $langs->trans("DeleteRightDoliWPshop");    // Permission label
		$this->rights[$r][3] = 1;                    // Permission by default for new user (0/1)
		$this->rights[$r][4] = 'delete';                // In php code, permission will be checked by test if ($user->rights->wpshop->level1->level2)
		$this->rights[$r][5] = '';                    // In php code, permission will be checked by test if ($user->rights->wpshop->level1->level2)

		// Main menu entries
		$this->menu = array();            // List of menus to add
		$r = 0;
		// Top menu
		$this->menu[$r] = array(
			'fk_menu' => 0,
			'type' => 'top',
			'titre' => 'WPShop',
			'mainmenu' => 'doliwpshop',
			'leftmenu' => '',
			'url' => '/doliwpshop/index.php',
			'langs' => 'doliwpshop@doliwpshop',
			'position' => 10000,
			'enabled' => '$conf->doliwpshop->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2,
			'picto' => 'doliwpshop@doliwpshop'
		);
		$r++;
		// Left menu : Catégories
		$this->menu[$r] = array(
			'fk_menu' => 'fk_mainmenu=doliwpshop,fk_leftmenu=doliwpshop_products',
			'type' => 'left',
			'titre' => 'Categories',
			'mainmenu' => 'doliwpshop',
			'leftmenu' => 'doliwpshop_categories',
			'url' => '/doliwpshop/categorie_list.php',
			'langs' => 'doliwpshop@doliwpshop',
			'position' => 122,
			'enabled' => '$conf->doliwpshop->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);
		$r++;
		// Left menu : Produit
		$this->menu[$r] = array(
			'fk_menu' => 'fk_mainmenu=doliwpshop',
			'type' => 'left',
			'titre' => 'Products',
			'mainmenu' => 'doliwpshop',
			'leftmenu' => 'doliwpshop_products',
			'url' => '/doliwpshop/index.php',
			'langs' => 'doliwpshop@doliwpshop',
			'position' => 120,
			'enabled' => '$conf->doliwpshop->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);
		$r++;
		// Left menu : Produit -> Liste
		$this->menu[$r] = array(
			'fk_menu' => 'fk_mainmenu=doliwpshop,fk_leftmenu=doliwpshop_products',
			'type' => 'left',
			'titre' => 'List',
			'mainmenu' => 'doliwpshop',
			'leftmenu' => 'doliwpshop_products_list',
			'url' => '/doliwpshop/product/list.php',
			'langs' => 'doliwpshop@doliwpshop',
			'position' => 121,
			'enabled' => '$conf->doliwpshop->enabled',
			'perms' => '1',
			'target' => '',
			'user' => 2
		);
		$r++;
		// Left menu : Setup
		$this->menu[$r] = array(
			'fk_menu' => 'fk_mainmenu=doliwpshop',
			'type' => 'left',
			'titre' => 'SetupWPshop',
			'mainmenu' => 'doliwpshop',
			'leftmenu' => 'doliwpshop_admin',
			'url' => '/doliwpshop/admin/doliwpshop.php',
			'langs' => 'doliwpshop@doliwpshop',
			'position' => 1000,
			'enabled' => '$conf->doliwpshop->enabled',
			'perms' => '$user->admin',
			'target' => '',
			'user' => 2
		);
		$r++;
	}

	/**
	 *    Function called when module is enabled.
	 *    The init function add constants, boxes, permissions and menus (defined in constructor) into Dolibarr database.
	 *    It also creates data directories
	 *
	 * @param   string  $options  Options when enabling module ('', 'noboxes')
	 *
	 * @return     int                1 if OK, 0 if KO
	 */
	public function init( $options = '' ) {
		global $conf, $langs, $user;

		// Translations
		$langs->load("doliwpshop@doliwpshop");

		$this->_load_tables('/doliwpshop/sql/');

		if ( !isset($conf->global->DOLIWPSHOP_USERAPI_SET) || $conf->global->DOLIWPSHOP_USERAPI_SET == 0 ) {
			require_once DOL_DOCUMENT_ROOT.'/user/class/user.class.php';

			$usertmp = new User($this->db);
			$usertmp->lastname  = 'API';
			$usertmp->firstname = 'REST';
			$usertmp->login     = 'USERAPI';
			$usertmp->entity    = $conf->entity;
			$usertmp->email     = '';
			$usertmp->setPassword($user);
			$usertmp->api_key = getRandomPassword(true);

			$user_id = $usertmp->create($user);

			dolibarr_set_const($this->db, 'DOLIWPSHOP_USERAPI_SET', $user_id, 'integer', 0, '', $conf->entity);
		}

		// Create extrafields during init
		include_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extra_fields = new ExtraFields( $this->db );
		
		$default_status = !empty($conf->global->WPSHOP_DEFAULT_PRODUCT_STATUS) ? $conf->global->WPSHOP_DEFAULT_PRODUCT_STATUS : 'draft';
		$extra_fields->addExtraField( '_wps_status', $langs->trans("WPshopStatus"), 'select', 999, '', 'product', 0, 0, $default_status, array('options' => array('publish'=> 'publish', 'draft' => 'draft') ) );
		$extra_fields->addExtraField( '_wps_id', 'WPshop ID', 'int', 1000, '', 'product', 1, 0,'','', 0,'','1' );

		$extra_fields->addExtraField( 'firstname', 'Firstname', 'varchar', 2, '255', 'thirdparty' );
		$extra_fields->addExtraField( '_wps_id', 'WPshop ID', 'int', 1000, '', 'thirdparty', 1, 0,'','', 0,'','1' );

		$extra_fields->addExtraField( '_wps_id', 'WPshop ID', 'int', 1000, '', 'categorie', 1, 0,'','', 0,'','1' );
		// _wps_slug n'est plus ecrit (slug lu via l'API WordPress) mais la colonne reste : WPshop 2.6.1 la lit encore.

		$extra_fields->addExtraField( 'wpshopidtradmultilangs', 'WPshop_ID_trad_multilangs', 'int', 100, '10', 'product_lang', 1, 0,'','', 0,'','5' );
		$extra_fields->addExtraField( 'wpshopurltradmultilangs', 'WPshop_Url_trad_multilangs', 'url', 101, '', 'product_lang', 1, 0,'','', 0,'','5' );
		$extra_fields->addExtraField( 'language_code', 'WPML_code', 'varchar', 102, '10', 'product_lang', 1, 1,'','', 0,'','1' );

		return $this->_init(array());
	}

	/**
	 *    Function called when module is disabled.
	 *    Remove from database constants, boxes and permissions from Dolibarr database.
	 *    Data directories are not deleted
	 *
	 * @param   string  $options  Options when enabling module ('', 'noboxes')
	 *
	 * @return     int                1 if OK, 0 if KO
	 *
	 */
	public function remove( $options = '' ) {
		return $this->_remove(array());
	}
}
