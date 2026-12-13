<?php
/* Copyright (C) 2026 Krisztian Vanyolai
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Module descriptor: contracts generated from ODT templates for customer orders.
 */
class modContractGen extends DolibarrModules
{
	public function __construct($db)
	{
		global $conf;

		$this->db = $db;
		$this->numero = 581300;
		$this->rights_class = 'contractgen';
		$this->family = 'crm';
		$this->module_position = '91';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'ModuleContractGenDesc';
		$this->editor_name = 'Krisztian Vanyolai';
		$this->editor_url = 'https://github.com/vanyolai/dolibarr-contractgen';
		$this->version = '0.1.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'contract';

		$this->module_parts = array(
			'triggers' => 0,
			'login' => 0,
			'substitutions' => 0,
			'menus' => 0,
			'tpl' => 0,
			'barcode' => 0,
			'models' => 0,
			'printing' => 0,
			'theme' => 0,
			'css' => array(),
			'js' => array(),
			'hooks' => array('ordercard'),
			'moduleforexternal' => 0,
		);

		$this->dirs = array('/contractgen/temp', '/contractgen/agreement');
		$this->config_page_url = array('setup.php@contractgen');
		$this->hidden = false;
		$this->depends = array('modCommande');
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('contractgen@contractgen');
		$this->phpmin = array(8, 1);
		$this->need_dolibarr_version = array(23, 0);
		$this->need_javascript_ajax = 0;

		$this->const = array(
			array('CONTRACTGEN_PAYMENT_DAYS', 'chaine', '8', 'Default payment term in days', 0, 'current', 0),
			array('CONTRACTGEN_REGNO_FIELD', 'chaine', 'idprof1', 'Company field holding the company registration number', 0, 'current', 0),
			array('CONTRACTGEN_KEEP_ODT', 'chaine', '1', 'Keep the filled ODT next to the PDF', 0, 'current', 0),
			array('CONTRACTGEN_PAPERLESS_ENABLED', 'chaine', '1', 'Upload generated PDFs to Paperless-ngx', 0, 'current', 0),
			array('CONTRACTGEN_PAPERLESS_TAG', 'chaine', 'szerződés', 'Paperless tag for generated contracts', 0, 'current', 0),
			array('CONTRACTGEN_COLLABORA_TIMEOUT', 'chaine', '60', 'Collabora conversion timeout in seconds', 0, 'current', 0),
			array('CONTRACTGEN_DEFAULT_COMPLETION_TERMS', 'chaine', "A munka szerződésszerű megvalósítása\nAz előírt szabványoknak, előírásoknak való megfelelés\nA szükséges dokumentumok, dokumentációk átadása\nA jogszabályok által előírt teljesítmény-nyilatkozatok", 'Default completion terms, one per line', 0, 'current', 0),
		);

		if (!isModEnabled('contractgen')) {
			$conf->contractgen = new stdClass();
			$conf->contractgen->enabled = 0;
		}

		$this->tabs = array();
		$this->tabs[] = array(
			'data' => 'order:+contractgen:ContractGenContracts,Agreement,/contractgen/class/agreement.class.php,getOrderAgreementCount:contractgen@contractgen:$user->hasRight("contractgen", "read"):/contractgen/order.php?id=__ID__'
		);
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		$this->rights = array();
		$r = 0;

		$r++;
		$this->rights[$r][0] = 581301;
		$this->rights[$r][1] = 'Read contracts';
		$this->rights[$r][2] = 'r';
		$this->rights[$r][3] = 1;
		$this->rights[$r][4] = 'read';

		$r++;
		$this->rights[$r][0] = 581302;
		$this->rights[$r][1] = 'Create/modify contracts and generate documents';
		$this->rights[$r][2] = 'w';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'write';

		$r++;
		$this->rights[$r][0] = 581303;
		$this->rights[$r][1] = 'Delete contracts';
		$this->rights[$r][2] = 'd';
		$this->rights[$r][3] = 0;
		$this->rights[$r][4] = 'delete';

		$this->menu = array();
	}

	public function init($options = '')
	{
		global $conf, $langs;

		$result = $this->_load_tables('/contractgen/sql/');
		if ($result <= 0) {
			return -1;
		}

		// Install the bundled template into the editable template directory, without overwriting.
		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		dol_include_once('/contractgen/class/agreementgenerator.class.php');
		$src = dol_buildpath('/contractgen/doctemplates/template_vallalkozasi_szerzodes.odt', 0);
		$dir = AgreementGenerator::getTemplateDir();
		$dest = $dir.'/template_vallalkozasi_szerzodes.odt';
		if (file_exists($src) && !file_exists($dest)) {
			dol_mkdir($dir);
			if (dol_copy($src, $dest, '0', 0) < 0) {
				$this->error = $langs->trans('ErrorFailToCopyFile', $src, $dest);
				return 0;
			}
		}

		return $this->_init(array(), $options);
	}

	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
