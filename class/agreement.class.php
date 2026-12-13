<?php
/* Copyright (C) 2026 Krisztian Vanyolai
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

/**
 * Contract (work agreement) created for a customer order.
 */
class Agreement extends CommonObject
{
	public const STATUS_DRAFT = 0;
	public const STATUS_SIGNED = 1;
	public const STATUS_CANCELED = 9;

	public $module = 'contractgen';
	public $element = 'agreement';
	public $table_element = 'contractgen_agreement';
	public $picto = 'contract';
	public $ismultientitymanaged = 1;
	public $isextrafieldmanaged = 0;
	public $TRIGGER_PREFIX = 'CONTRACTGEN_AGREEMENT';

	public $rowid;
	public $entity = 1;
	public $ref = '';
	public $socid = 0;
	public $fk_soc = 0;
	public $fk_commande = 0;
	public $template = '';
	/** @var string YYYY-MM-DD */
	public $date_contract = '';
	public $place = '';
	public $customer_signatory = '';
	public $subject = '';
	public $contractor_duties = '';
	public $customer_duties = '';
	public $amount_ht = 0.0;
	public $amount_ttc = 0.0;
	public $currency_code = '';
	public $payment_days = 8;
	public $completion_terms = '';
	public $other_terms = '';
	public $note_private = '';
	public $status = self::STATUS_DRAFT;
	public $last_version = 0;
	/** @var string YYYY-MM-DD or '' */
	public $date_signed = '';
	public $fk_user_author = 0;
	public $fk_user_modif = 0;
	public $date_creation = 0;

	public $order_ref = '';
	public $ref_customer = '';
	public $thirdparty_name = '';

	/** @var array<int,object> Payment schedule rows */
	public $payments = array();
	/** @var array<int,object> Generated document versions, newest first */
	public $docs = array();

	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * @param int $id Row id
	 * @param string|null $ref Reference
	 * @return int 1 found, 0 not found, <0 error
	 */
	public function fetch($id, $ref = null)
	{
		global $conf;

		$sql = 'SELECT a.*, s.nom AS thirdparty_name, co.ref AS order_ref, co.ref_client AS ref_customer';
		$sql .= ' FROM '.$this->db->prefix().'contractgen_agreement AS a';
		$sql .= ' INNER JOIN '.$this->db->prefix().'societe AS s ON s.rowid = a.fk_soc';
		$sql .= ' INNER JOIN '.$this->db->prefix().'commande AS co ON co.rowid = a.fk_commande';
		$sql .= ' WHERE a.entity = '.((int) $conf->entity);
		if ($id > 0) {
			$sql .= ' AND a.rowid = '.((int) $id);
		} elseif ($ref !== null && $ref !== '') {
			$sql .= " AND a.ref = '".$this->db->escape($ref)."'";
		} else {
			return 0;
		}

		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (!$obj) {
			return 0;
		}

		$this->id = (int) $obj->rowid;
		$this->rowid = $this->id;
		$this->entity = (int) $obj->entity;
		$this->ref = (string) $obj->ref;
		$this->fk_soc = (int) $obj->fk_soc;
		$this->socid = $this->fk_soc;
		$this->fk_commande = (int) $obj->fk_commande;
		$this->template = (string) ($obj->template ?? '');
		$this->date_contract = (string) $obj->date_contract;
		$this->place = (string) ($obj->place ?? '');
		$this->customer_signatory = (string) ($obj->customer_signatory ?? '');
		$this->subject = (string) ($obj->subject ?? '');
		$this->contractor_duties = (string) ($obj->contractor_duties ?? '');
		$this->customer_duties = (string) ($obj->customer_duties ?? '');
		$this->amount_ht = (float) $obj->amount_ht;
		$this->amount_ttc = (float) $obj->amount_ttc;
		$this->currency_code = (string) ($obj->currency_code ?? '');
		if ($this->currency_code === '') {
			$this->currency_code = (string) $conf->currency;
		}
		$this->payment_days = (int) $obj->payment_days;
		$this->completion_terms = (string) ($obj->completion_terms ?? '');
		$this->other_terms = (string) ($obj->other_terms ?? '');
		$this->note_private = (string) ($obj->note_private ?? '');
		$this->status = (int) $obj->status;
		$this->last_version = (int) $obj->last_version;
		$this->date_signed = (string) ($obj->date_signed ?? '');
		$this->fk_user_author = (int) ($obj->fk_user_author ?? 0);
		$this->fk_user_modif = (int) ($obj->fk_user_modif ?? 0);
		$this->date_creation = !empty($obj->datec) ? $this->db->jdate($obj->datec) : 0;
		$this->order_ref = (string) $obj->order_ref;
		$this->ref_customer = (string) ($obj->ref_customer ?? '');
		$this->thirdparty_name = (string) $obj->thirdparty_name;

		if ($this->fetchPayments() < 0) {
			return -1;
		}
		return $this->fetchDocs() < 0 ? -1 : 1;
	}

	public function fetchPayments()
	{
		$this->payments = array();
		$sql = 'SELECT * FROM '.$this->db->prefix().'contractgen_agreement_payment';
		$sql .= ' WHERE fk_agreement = '.((int) $this->id);
		$sql .= ' ORDER BY rang, rowid';
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$this->payments[] = $obj;
		}
		$this->db->free($resql);
		return 1;
	}

	public function fetchDocs()
	{
		$this->docs = array();
		$sql = 'SELECT * FROM '.$this->db->prefix().'contractgen_agreement_doc';
		$sql .= ' WHERE fk_agreement = '.((int) $this->id);
		$sql .= ' ORDER BY version DESC';
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$this->docs[] = $obj;
		}
		$this->db->free($resql);
		return 1;
	}

	/**
	 * Badge counter for the order tab (called by complete_head_from_modules()).
	 *
	 * @param int $orderId Order id
	 * @param mixed $unused Unused
	 * @return int
	 */
	public function getOrderAgreementCount($orderId, $unused = null)
	{
		global $conf;

		$sql = 'SELECT COUNT(*) AS nb FROM '.$this->db->prefix().'contractgen_agreement';
		$sql .= ' WHERE entity = '.((int) $conf->entity).' AND fk_commande = '.((int) $orderId);
		$resql = $this->db->query($sql);
		if (!$resql) {
			return 0;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		return (int) ($obj->nb ?? 0);
	}

	/**
	 * Fill this (unsaved) object with defaults taken from an order and the module setup.
	 *
	 * @param Commande $order Source order (lines loaded)
	 * @return void
	 */
	public function initFromOrder($order)
	{
		global $mysoc;

		$order->fetch_thirdparty();

		$this->fk_commande = (int) $order->id;
		$this->fk_soc = (int) $order->socid;
		$this->socid = $this->fk_soc;
		$this->order_ref = (string) $order->ref;
		$this->ref_customer = (string) $order->ref_client;
		$this->thirdparty_name = is_object($order->thirdparty) ? (string) $order->thirdparty->name : '';
		$this->date_contract = dol_print_date(dol_now(), '%Y-%m-%d');
		$this->place = trim((string) ($mysoc->town ?? ''));
		$this->payment_days = getDolGlobalInt('CONTRACTGEN_PAYMENT_DAYS', 8);
		$this->currency_code = self::getOrderCurrencyCode($order);
		$this->amount_ht = self::getOrderAmount($order, 'ht');
		$this->amount_ttc = self::getOrderAmount($order, 'ttc');
		$this->contractor_duties = getDolGlobalString('CONTRACTGEN_DEFAULT_CONTRACTOR_DUTIES');
		$this->customer_duties = getDolGlobalString('CONTRACTGEN_DEFAULT_CUSTOMER_DUTIES');
		$this->completion_terms = getDolGlobalString('CONTRACTGEN_DEFAULT_COMPLETION_TERMS');
		$this->other_terms = getDolGlobalString('CONTRACTGEN_DEFAULT_OTHER_TERMS');
		$this->template = getDolGlobalString('CONTRACTGEN_DEFAULT_TEMPLATE');

		$subject = array();
		foreach ($order->lines as $line) {
			if (!empty($line->special_code) || (isset($line->product_type) && (int) $line->product_type === 9)) {
				continue; // titles/subtotals
			}
			$text = self::buildOrderLineDescription($line);
			if ($text !== '') {
				$subject[] = $text;
			}
		}
		$this->subject = implode("\n", $subject);

		// Customer signatory: the order's customer contact when there is one.
		$this->customer_signatory = '';
		$contacts = $order->getIdContact('external', 'CUSTOMER');
		if (!empty($contacts)) {
			require_once DOL_DOCUMENT_ROOT.'/contact/class/contact.class.php';
			$contact = new Contact($this->db);
			if ($contact->fetch((int) $contacts[0]) > 0) {
				$this->customer_signatory = trim($contact->getFullName($GLOBALS['langs']));
			}
		}

		$this->payments = array(
			(object) array(
				'rowid' => 0,
				'label' => 'Végszámla',
				'amount_ht' => $this->amount_ht,
				'due_text' => 'a teljesítést követően',
				'condition_text' => 'a teljesítésigazolás aláírása',
				'fk_completioncertificate' => 0,
				'rang' => 1,
			),
		);
	}

	/**
	 * Insert a new agreement with its payment schedule and link it to the order.
	 *
	 * @param User $user Current user
	 * @return int New id or <0
	 */
	public function create($user)
	{
		global $conf, $langs;

		$error = $this->checkFields();
		if ($error !== '') {
			$this->error = $error;
			return -1;
		}

		$this->db->begin();

		$this->ref = $this->getNextReference();
		if ($this->ref === '') {
			$this->db->rollback();
			return -2;
		}

		$sql = 'INSERT INTO '.$this->db->prefix().'contractgen_agreement (';
		$sql .= 'entity, ref, fk_soc, fk_commande, template, date_contract, place, customer_signatory, subject, contractor_duties,';
		$sql .= ' customer_duties, amount_ht, amount_ttc, currency_code, payment_days, completion_terms, other_terms, note_private,';
		$sql .= ' status, last_version, fk_user_author, datec) VALUES (';
		$sql .= ((int) $conf->entity).', ';
		$sql .= "'".$this->db->escape($this->ref)."', ";
		$sql .= ((int) $this->fk_soc).', ';
		$sql .= ((int) $this->fk_commande).', ';
		$sql .= $this->sqlFieldValues();
		$sql .= ', '.self::STATUS_DRAFT.', 0, '.((int) $user->id).", '".$this->db->idate(dol_now())."')";

		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -3;
		}
		$this->id = (int) $this->db->last_insert_id($this->db->prefix().'contractgen_agreement');

		if ($this->savePayments() < 0) {
			$this->db->rollback();
			return -4;
		}

		$this->db->commit();

		if ($this->add_object_linked('commande', (int) $this->fk_commande, $user) <= 0) {
			$this->warnings[] = $langs->trans('ContractGenLinkWarning');
		}

		return $this->id;
	}

	/**
	 * Update a draft agreement (header + payment schedule).
	 *
	 * @param User $user Current user
	 * @return int 1 or <0
	 */
	public function update($user)
	{
		global $langs;

		if ($this->status !== self::STATUS_DRAFT) {
			$this->error = $langs->trans('ContractGenOnlyDraftEditable');
			return -1;
		}
		$error = $this->checkFields();
		if ($error !== '') {
			$this->error = $error;
			return -1;
		}

		$this->db->begin();

		$sql = 'UPDATE '.$this->db->prefix().'contractgen_agreement SET ';
		$sql .= "template = ".$this->quoteOrNull($this->template).', ';
		$sql .= "date_contract = '".$this->db->escape($this->date_contract)."', ";
		$sql .= 'place = '.$this->quoteOrNull($this->place).', ';
		$sql .= 'customer_signatory = '.$this->quoteOrNull($this->customer_signatory).', ';
		$sql .= 'subject = '.$this->quoteOrNull($this->subject).', ';
		$sql .= 'contractor_duties = '.$this->quoteOrNull($this->contractor_duties).', ';
		$sql .= 'customer_duties = '.$this->quoteOrNull($this->customer_duties).', ';
		$sql .= 'amount_ht = '.((float) $this->amount_ht).', ';
		$sql .= 'amount_ttc = '.((float) $this->amount_ttc).', ';
		$sql .= 'payment_days = '.((int) $this->payment_days).', ';
		$sql .= 'completion_terms = '.$this->quoteOrNull($this->completion_terms).', ';
		$sql .= 'other_terms = '.$this->quoteOrNull($this->other_terms).', ';
		$sql .= 'note_private = '.$this->quoteOrNull($this->note_private).', ';
		$sql .= 'fk_user_modif = '.((int) $user->id);
		$sql .= ' WHERE rowid = '.((int) $this->id);

		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -2;
		}
		if ($this->savePayments() < 0) {
			$this->db->rollback();
			return -3;
		}

		$this->db->commit();
		return 1;
	}

	/**
	 * Mark as signed. Content is locked afterwards (documents can still be regenerated).
	 *
	 * @param User $user Current user
	 * @param string $dateSigned YYYY-MM-DD
	 * @return int
	 */
	public function sign($user, $dateSigned)
	{
		if ($this->status !== self::STATUS_DRAFT) {
			return 0;
		}
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $dateSigned)) {
			$dateSigned = dol_print_date(dol_now(), '%Y-%m-%d');
		}
		$sql = 'UPDATE '.$this->db->prefix().'contractgen_agreement';
		$sql .= ' SET status = '.self::STATUS_SIGNED.", date_signed = '".$this->db->escape($dateSigned)."', fk_user_modif = ".((int) $user->id);
		$sql .= ' WHERE rowid = '.((int) $this->id).' AND status = '.self::STATUS_DRAFT;
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->status = self::STATUS_SIGNED;
		$this->date_signed = $dateSigned;
		return 1;
	}

	public function setDraft($user)
	{
		return $this->setStatusValue($user, self::STATUS_DRAFT, array(self::STATUS_SIGNED, self::STATUS_CANCELED), true);
	}

	public function cancel($user)
	{
		return $this->setStatusValue($user, self::STATUS_CANCELED, array(self::STATUS_DRAFT, self::STATUS_SIGNED), false);
	}

	private function setStatusValue($user, $newStatus, array $allowedFrom, $clearSignedDate)
	{
		if (!in_array($this->status, $allowedFrom, true)) {
			return 0;
		}
		$sql = 'UPDATE '.$this->db->prefix().'contractgen_agreement SET status = '.((int) $newStatus);
		if ($clearSignedDate) {
			$sql .= ', date_signed = NULL';
		}
		$sql .= ', fk_user_modif = '.((int) $user->id).' WHERE rowid = '.((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$this->status = (int) $newStatus;
		if ($clearSignedDate) {
			$this->date_signed = '';
		}
		return 1;
	}

	/**
	 * Delete a draft or canceled agreement and its local files.
	 * Documents already archived in Paperless are kept there on purpose.
	 *
	 * @param User $user Current user
	 * @return int
	 */
	public function delete($user, $notrigger = 0)
	{
		global $langs;

		if ($this->id <= 0 || !in_array($this->status, array(self::STATUS_DRAFT, self::STATUS_CANCELED), true)) {
			$this->error = $langs->trans('ContractGenDeleteNotAllowed');
			return -1;
		}

		$this->db->begin();
		$this->deleteObjectLinked(null, '', null, '', 0, $user);
		foreach (array('contractgen_agreement_payment', 'contractgen_agreement_doc') as $table) {
			if (!$this->db->query('DELETE FROM '.$this->db->prefix().$table.' WHERE fk_agreement = '.((int) $this->id))) {
				$this->error = $this->db->lasterror();
				$this->db->rollback();
				return -2;
			}
		}
		if (!$this->db->query('DELETE FROM '.$this->db->prefix().'contractgen_agreement WHERE rowid = '.((int) $this->id))) {
			$this->error = $this->db->lasterror();
			$this->db->rollback();
			return -3;
		}
		$this->db->commit();

		require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
		$dir = $this->getOutputDir();
		if ($dir !== '' && dol_is_dir($dir)) {
			$countDeleted = 0;
			dol_delete_dir_recursive($dir, 0, 1, 0, $countDeleted, 1);
		}
		return 1;
	}

	/**
	 * Reserve the next document version number.
	 *
	 * @return int New version number or <0
	 */
	public function reserveNextVersion()
	{
		$sql = 'UPDATE '.$this->db->prefix().'contractgen_agreement SET last_version = last_version + 1 WHERE rowid = '.((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$resql = $this->db->query('SELECT last_version FROM '.$this->db->prefix().'contractgen_agreement WHERE rowid = '.((int) $this->id));
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$obj = $this->db->fetch_object($resql);
		$this->db->free($resql);
		$this->last_version = (int) $obj->last_version;
		return $this->last_version;
	}

	/**
	 * Record one generated version.
	 *
	 * @param User $user Current user
	 * @param int $version Version number
	 * @param string $template Template file name
	 * @param string $pdf PDF file name ('' when no PDF)
	 * @param string $odt ODT file name ('' when not kept)
	 * @return int Row id or <0
	 */
	public function addDoc($user, $version, $template, $pdf, $odt)
	{
		$sql = 'INSERT INTO '.$this->db->prefix().'contractgen_agreement_doc (fk_agreement, version, template, filename_pdf, filename_odt, fk_user_author, datec) VALUES (';
		$sql .= ((int) $this->id).', '.((int) $version).', '.$this->quoteOrNull($template).', '.$this->quoteOrNull($pdf).', '.$this->quoteOrNull($odt).', ';
		$sql .= ((int) $user->id).", '".$this->db->idate(dol_now())."')";
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return (int) $this->db->last_insert_id($this->db->prefix().'contractgen_agreement_doc');
	}

	/**
	 * @param int $docId Doc row id
	 * @param array<string,mixed> $values Column => value (paperless_task, paperless_document, paperless_error, fk_link)
	 * @return int
	 */
	public function updateDoc($docId, array $values)
	{
		$allowed = array('paperless_task', 'paperless_document', 'paperless_error', 'fk_link');
		$set = array();
		foreach ($values as $key => $value) {
			if (!in_array($key, $allowed, true)) {
				continue;
			}
			if ($value === null || $value === '') {
				$set[] = $key.' = NULL';
			} elseif (in_array($key, array('paperless_document', 'fk_link'), true)) {
				$set[] = $key.' = '.((int) $value);
			} else {
				$set[] = $key." = '".$this->db->escape(dol_trunc((string) $value, 250, 'right', 'UTF-8', 1))."'";
			}
		}
		if (empty($set)) {
			return 0;
		}
		$sql = 'UPDATE '.$this->db->prefix().'contractgen_agreement_doc SET '.implode(', ', $set);
		$sql .= ' WHERE rowid = '.((int) $docId).' AND fk_agreement = '.((int) $this->id);
		if (!$this->db->query($sql)) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		return 1;
	}

	/**
	 * @param int $docId Doc row id
	 * @return object|null
	 */
	public function getDoc($docId)
	{
		foreach ($this->docs as $doc) {
			if ((int) $doc->rowid === (int) $docId) {
				return $doc;
			}
		}
		return null;
	}

	/**
	 * Directory holding the generated files of this agreement.
	 *
	 * @return string
	 */
	public function getOutputDir()
	{
		global $conf;

		if ($this->ref === '') {
			return '';
		}
		$base = '';
		if (!empty($conf->contractgen->multidir_output[$this->entity ?: $conf->entity])) {
			$base = $conf->contractgen->multidir_output[$this->entity ?: $conf->entity];
		} elseif (!empty($conf->contractgen->dir_output)) {
			$base = $conf->contractgen->dir_output;
		} else {
			$base = DOL_DATA_ROOT.'/contractgen';
		}
		return $base.'/agreement/'.dol_sanitizeFileName($this->ref);
	}

	/**
	 * Relative path used by document.php?modulepart=contractgen.
	 *
	 * @param string $filename File name
	 * @return string
	 */
	public function getRelativeFile($filename)
	{
		return 'agreement/'.dol_sanitizeFileName($this->ref).'/'.$filename;
	}

	/**
	 * Completion certificates of the same order (when that module is enabled).
	 *
	 * @param int $orderId Order id
	 * @return array<int,object> rowid => (ref, total_ht, status)
	 */
	public function getOrderCertificates($orderId)
	{
		global $conf;

		$result = array();
		if (!isModEnabled('completioncertificate')) {
			return $result;
		}
		$sql = 'SELECT rowid, ref, total_ht, status FROM '.$this->db->prefix().'completioncertificate';
		$sql .= ' WHERE entity = '.((int) $conf->entity).' AND fk_commande = '.((int) $orderId);
		$sql .= ' ORDER BY rowid';
		$resql = $this->db->query($sql);
		if (!$resql) {
			return $result;
		}
		while ($obj = $this->db->fetch_object($resql)) {
			$result[(int) $obj->rowid] = $obj;
		}
		$this->db->free($resql);
		return $result;
	}

	public function getNomUrl($withpicto = 0, $option = '', $notooltip = 0, $morecss = '')
	{
		global $langs;

		$url = dol_buildpath('/contractgen/card.php', 1).'?id='.((int) $this->id);
		$picto = $withpicto ? img_picto($langs->trans('Agreement'), $this->picto, 'class="pictofixedwidth"').' ' : '';
		return '<a class="'.dol_escape_htmltag($morecss).'" href="'.$url.'">'.$picto.dol_escape_htmltag($this->ref).'</a>';
	}

	public function getLibStatut($mode = 0)
	{
		return $this->LibStatut($this->status, $mode);
	}

	public function LibStatut($status, $mode = 0)
	{
		global $langs;

		$langs->load('contractgen@contractgen');
		if ((int) $status === self::STATUS_SIGNED) {
			return dolGetStatus($langs->trans('AgreementStatusSigned'), '', '', 'status4', $mode);
		}
		if ((int) $status === self::STATUS_CANCELED) {
			return dolGetStatus($langs->trans('Canceled'), '', '', 'status9', $mode);
		}
		return dolGetStatus($langs->trans('Draft'), '', '', 'status0', $mode);
	}

	/**
	 * Split a multi-line text into list items (one per line, bullets stripped).
	 *
	 * @param string $text Text
	 * @return string[]
	 */
	public static function splitItems($text)
	{
		$items = array();
		foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
			$line = trim(preg_replace('/^\s*(?:[-–—•*]\s*)/u', '', $line));
			if ($line !== '') {
				$items[] = $line;
			}
		}
		return $items;
	}

	public static function useOrderMulticurrency($order)
	{
		return isModEnabled('multicurrency')
			&& !empty($order->multicurrency_code)
			&& isset($order->multicurrency_tx)
			&& (float) $order->multicurrency_tx != 1.0;
	}

	public static function getOrderCurrencyCode($order)
	{
		global $conf;
		return self::useOrderMulticurrency($order) ? (string) $order->multicurrency_code : (string) $conf->currency;
	}

	/**
	 * @param Commande $order Order
	 * @param string $kind 'ht' or 'ttc'
	 * @return float
	 */
	public static function getOrderAmount($order, $kind)
	{
		$field = ($kind === 'ttc') ? 'total_ttc' : 'total_ht';
		if (self::useOrderMulticurrency($order)) {
			$mfield = 'multicurrency_'.$field;
			return (float) $order->$mfield;
		}
		return (float) $order->$field;
	}

	/**
	 * Gross/net ratio of the agreement, used to show gross payment amounts.
	 *
	 * @return float
	 */
	public function getGrossRatio()
	{
		return abs($this->amount_ht) > 0.00001 ? ($this->amount_ttc / $this->amount_ht) : 1.0;
	}

	public static function buildOrderLineDescription($line)
	{
		$ref = trim((string) ($line->product_ref ?? $line->ref ?? ''));
		$label = trim((string) ($line->label ?? ''));
		if ($label === '') {
			$label = trim((string) ($line->product_label ?? $line->libelle ?? ''));
		}
		$desc = self::plainText($line->desc ?? $line->description ?? '');

		$main = $label !== '' ? $label : $ref;
		if ($main === '') {
			$main = $desc;
		} elseif ($desc !== '' && $desc !== $label && $desc !== $main) {
			$main .= ' – '.preg_replace('/\s*\n\s*/', '; ', $desc);
		}
		$qty = (float) ($line->qty ?? 0);
		if ($main !== '' && $qty > 0 && abs($qty - 1.0) > 0.00001) {
			$unit = '';
			if (method_exists($line, 'getLabelOfUnit')) {
				$unit = trim((string) $line->getLabelOfUnit('short'));
			}
			$main .= ' ('.price2num($qty).($unit !== '' ? ' '.$unit : ' db').')';
		}
		return $main;
	}

	private static function plainText($value)
	{
		$value = (string) $value;
		$value = preg_replace('/<br\s*\/?>/i', "\n", $value);
		$value = preg_replace('/<\/p>/i', "\n", $value);
		$value = strip_tags($value);
		$value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$value = str_replace("\r", '', $value);
		return trim($value);
	}

	private function checkFields()
	{
		global $langs;

		if (empty($this->fk_commande) || empty($this->fk_soc)) {
			return $langs->trans('ContractGenInvalidSourceOrder');
		}
		if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->date_contract)) {
			return $langs->trans('ErrorFieldRequired', $langs->transnoentities('ContractDate'));
		}
		if ($this->template !== '' && basename($this->template) !== $this->template) {
			return $langs->trans('ContractGenInvalidTemplate');
		}
		foreach ($this->payments as $payment) {
			if (trim((string) $payment->label) === '') {
				return $langs->trans('ErrorFieldRequired', $langs->transnoentities('PaymentLabel'));
			}
		}
		return '';
	}

	private function sqlFieldValues()
	{
		$parts = array(
			$this->quoteOrNull($this->template),
			"'".$this->db->escape($this->date_contract)."'",
			$this->quoteOrNull($this->place),
			$this->quoteOrNull($this->customer_signatory),
			$this->quoteOrNull($this->subject),
			$this->quoteOrNull($this->contractor_duties),
			$this->quoteOrNull($this->customer_duties),
			(string) ((float) $this->amount_ht),
			(string) ((float) $this->amount_ttc),
			$this->quoteOrNull($this->currency_code),
			(string) ((int) $this->payment_days),
			$this->quoteOrNull($this->completion_terms),
			$this->quoteOrNull($this->other_terms),
			$this->quoteOrNull($this->note_private),
		);
		return implode(', ', $parts);
	}

	private function savePayments()
	{
		if (!$this->db->query('DELETE FROM '.$this->db->prefix().'contractgen_agreement_payment WHERE fk_agreement = '.((int) $this->id))) {
			$this->error = $this->db->lasterror();
			return -1;
		}
		$rang = 0;
		foreach ($this->payments as $payment) {
			$rang++;
			$cert = (int) ($payment->fk_completioncertificate ?? 0);
			$sql = 'INSERT INTO '.$this->db->prefix().'contractgen_agreement_payment (fk_agreement, label, amount_ht, due_text, condition_text, fk_completioncertificate, rang) VALUES (';
			$sql .= ((int) $this->id).', ';
			$sql .= "'".$this->db->escape(dol_trunc(trim((string) $payment->label), 128, 'right', 'UTF-8', 1))."', ";
			$sql .= ((float) $payment->amount_ht).', ';
			$sql .= $this->quoteOrNull(dol_trunc(trim((string) $payment->due_text), 255, 'right', 'UTF-8', 1)).', ';
			$sql .= $this->quoteOrNull(dol_trunc(trim((string) $payment->condition_text), 255, 'right', 'UTF-8', 1)).', ';
			$sql .= ($cert > 0 ? $cert : 'NULL').', ';
			$sql .= $rang.')';
			if (!$this->db->query($sql)) {
				$this->error = $this->db->lasterror();
				return -1;
			}
		}
		return $this->fetchPayments();
	}

	private function quoteOrNull($value)
	{
		$value = (string) $value;
		return $value === '' ? 'NULL' : "'".$this->db->escape($value)."'";
	}

	private function getNextReference()
	{
		global $conf;

		$prefix = 'SZ-'.dol_print_date(dol_now(), '%Y').'-';
		$sql = 'SELECT ref FROM '.$this->db->prefix().'contractgen_agreement';
		$sql .= ' WHERE entity = '.((int) $conf->entity)." AND ref LIKE '".$this->db->escape($prefix)."%'";
		$resql = $this->db->query($sql);
		if (!$resql) {
			$this->error = $this->db->lasterror();
			return '';
		}
		$max = 0;
		while ($obj = $this->db->fetch_object($resql)) {
			$num = (int) substr((string) $obj->ref, strlen($prefix));
			$max = max($max, $num);
		}
		$this->db->free($resql);
		return $prefix.str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
	}
}
