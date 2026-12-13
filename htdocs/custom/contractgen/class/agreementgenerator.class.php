<?php
/* Copyright (C) 2026 Krisztian Vanyolai
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commondocgenerator.class.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/functions2.lib.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
dol_include_once('/contractgen/class/agreement.class.php');
dol_include_once('/contractgen/class/collaboraclient.class.php');

/**
 * Fills an ODT contract template for an Agreement, converts it to PDF through
 * Collabora Online and stores every generation as a new version.
 */
class AgreementGenerator extends CommonDocGenerator
{
	/** Repeated blocks of the template: segment name => Agreement property or 'payments' */
	public const LIST_SEGMENTS = array(
		'contractorduties' => 'contractor_duties',
		'customerduties' => 'customer_duties',
		'completionterms' => 'completion_terms',
		'otherterms' => 'other_terms',
	);

	/** @var string[] */
	public $warnings = array();

	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Editable template directory (per entity), e.g. documents/doctemplates/contractgen.
	 *
	 * @return string
	 */
	public static function getTemplateDir()
	{
		global $conf;
		return DOL_DATA_ROOT.($conf->entity > 1 ? '/'.$conf->entity : '').'/doctemplates/contractgen';
	}

	/**
	 * Available templates: file name => absolute path. Uploaded templates win over the bundled one.
	 *
	 * @return array<string,string>
	 */
	public static function listTemplates()
	{
		$result = array();
		$bundled = dol_buildpath('/contractgen/doctemplates', 0);
		foreach (array($bundled, self::getTemplateDir()) as $dir) {
			if (!is_dir($dir)) {
				continue;
			}
			foreach (dol_dir_list($dir, 'files', 0, '\.odt$') as $file) {
				$result[$file['name']] = $file['fullname'];
			}
		}
		ksort($result);
		return $result;
	}

	/**
	 * @param string $name Template file name ('' = default)
	 * @return string Absolute path or ''
	 */
	public static function resolveTemplate($name)
	{
		$templates = self::listTemplates();
		if ($name !== '' && isset($templates[$name])) {
			return $templates[$name];
		}
		$default = getDolGlobalString('CONTRACTGEN_DEFAULT_TEMPLATE');
		if ($default !== '' && isset($templates[$default])) {
			return $templates[$default];
		}
		return empty($templates) ? '' : reset($templates);
	}

	/**
	 * Generate a new document version.
	 *
	 * @param Agreement $agreement Agreement (fetched)
	 * @param User $user Current user
	 * @param Translate $outputlangs Output language
	 * @return array{doc_id:int,version:int,pdf:string,odt:string}|false
	 */
	public function generate($agreement, $user, $outputlangs)
	{
		global $conf, $langs;

		$this->error = '';
		$this->warnings = array();

		$templatePath = self::resolveTemplate((string) $agreement->template);
		if ($templatePath === '' || !is_readable($templatePath)) {
			$this->error = $langs->trans('ContractGenNoTemplate');
			return false;
		}

		$dir = $agreement->getOutputDir();
		if ($dir === '' || dol_mkdir($dir) < 0) {
			$this->error = $langs->trans('ErrorCanNotCreateDir', $dir);
			return false;
		}
		$tempDir = !empty($conf->contractgen->dir_temp) ? $conf->contractgen->dir_temp : DOL_DATA_ROOT.'/contractgen/temp';
		dol_mkdir($tempDir);

		$version = $agreement->reserveNextVersion();
		if ($version <= 0) {
			$this->error = $agreement->error;
			return false;
		}

		$base = dol_sanitizeFileName($agreement->ref).'_v'.$version;
		$odtPath = $dir.'/'.$base.'.odt';
		$pdfPath = $dir.'/'.$base.'.pdf';

		if (!$this->fillTemplate($agreement, $templatePath, $odtPath, $tempDir, $outputlangs, $user)) {
			return false;
		}

		$pdfName = '';
		$collabora = new CollaboraClient(
			getDolGlobalString('CONTRACTGEN_COLLABORA_URL'),
			getDolGlobalInt('CONTRACTGEN_COLLABORA_TIMEOUT', 60),
			!getDolGlobalInt('CONTRACTGEN_COLLABORA_INSECURE')
		);
		if (!$collabora->isConfigured()) {
			$this->warnings[] = $langs->trans('ContractGenCollaboraNotConfigured');
		} elseif ($collabora->convertToPdf($odtPath, $pdfPath)) {
			dolChmod($pdfPath);
			$pdfName = basename($pdfPath);
		} else {
			$this->warnings[] = $langs->trans('ContractGenPdfFailed', $collabora->error);
		}

		$odtName = basename($odtPath);
		if ($pdfName !== '' && !getDolGlobalInt('CONTRACTGEN_KEEP_ODT', 1)) {
			dol_delete_file($odtPath, 0, 0, 0, null, false, 0);
			$odtName = '';
		} else {
			dolChmod($odtPath);
		}

		$docId = $agreement->addDoc($user, $version, basename($templatePath), $pdfName, $odtName);
		if ($docId <= 0) {
			$this->error = $agreement->error;
			return false;
		}

		return array(
			'doc_id' => $docId,
			'version' => $version,
			'pdf' => $pdfName !== '' ? $pdfPath : '',
			'odt' => $odtName !== '' ? $odtPath : '',
		);
	}

	/**
	 * Fill the ODT template and write it to $targetPath.
	 *
	 * @return bool
	 */
	public function fillTemplate($agreement, $templatePath, $targetPath, $tempDir, $outputlangs, $user)
	{
		global $mysoc, $langs;

		$outputlangs->loadLangs(array('main', 'dict', 'companies', 'bills', 'contractgen@contractgen'));
		$savCharset = $outputlangs->charset_output;
		$outputlangs->charset_output = 'UTF-8';

		$order = new Commande($this->db);
		if ($order->fetch((int) $agreement->fk_commande) <= 0) {
			$this->error = $langs->trans('ContractGenInvalidSourceOrder');
			return false;
		}
		$order->fetch_thirdparty();
		$agreement->fetch_thirdparty();
		$thirdparty = is_object($agreement->thirdparty) ? $agreement->thirdparty : $order->thirdparty;

		require_once ODTPHP_PATH.'odf.php';
		try {
			$odf = new Odf($templatePath, array(
				'PATH_TO_TMP' => $tempDir,
				'ZIP_PROXY' => getDolGlobalString('MAIN_ODF_ZIP_PROXY', 'PclZipProxy'),
				'DELIMITER_LEFT' => '{',
				'DELIMITER_RIGHT' => '}',
			));
		} catch (Exception $e) {
			$this->error = $e->getMessage();
			return false;
		}

		$vars = array_merge(
			getCommonSubstitutionArray($outputlangs, 0, null, $order),
			$this->get_substitutionarray_user($user, $outputlangs),
			$this->get_substitutionarray_mysoc($mysoc, $outputlangs),
			$this->get_substitutionarray_thirdparty($thirdparty, $outputlangs),
			$this->get_substitutionarray_object($order, $outputlangs),
			$this->get_substitutionarray_other($outputlangs),
			$this->getAgreementSubstitutions($agreement, $outputlangs)
		);
		complete_substitutions_array($vars, $outputlangs, $agreement);

		foreach ($vars as $key => $value) {
			if (is_array($value) || is_object($value)) {
				continue;
			}
			try {
				if (preg_match('/logo$/', $key)) {
					if (is_string($value) && file_exists($value)) {
						$odf->setImage($key, $value);
					}
				} else {
					$odf->setVars($key, (string) $value, true, 'UTF-8');
				}
			} catch (Exception $e) {
				dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_DEBUG);
			}
		}

		// Text lists: one item per non-empty line.
		foreach (self::LIST_SEGMENTS as $segmentName => $property) {
			$this->mergeItems($odf, $segmentName, $segmentName.'_item', Agreement::splitItems($agreement->$property));
		}

		// Payment schedule.
		try {
			$segment = $odf->setSegment('payments');
			$ratio = $agreement->getGrossRatio();
			$index = 0;
			foreach ($agreement->payments as $payment) {
				$index++;
				$segment->setVars('payment_index', (string) $index, true, 'UTF-8');
				$segment->setVars('payment_label', (string) $payment->label, true, 'UTF-8');
				$segment->setVars('payment_amount', $this->formatAmount((float) $payment->amount_ht, $agreement, $outputlangs), true, 'UTF-8');
				$segment->setVars('payment_amount_ttc', $this->formatAmount((float) $payment->amount_ht * $ratio, $agreement, $outputlangs), true, 'UTF-8');
				$segment->setVars('payment_due', (string) $payment->due_text, true, 'UTF-8');
				$segment->setVars('payment_condition', (string) $payment->condition_text, true, 'UTF-8');
				$segment->merge();
			}
			$odf->mergeSegment($segment);
		} catch (OdfExceptionSegmentNotFound $e) {
			dol_syslog(__METHOD__.' no payments segment in template', LOG_DEBUG);
		} catch (Exception $e) {
			$this->error = $e->getMessage();
			return false;
		}

		// Translated labels, like core ODT generators.
		foreach ($outputlangs->get_translations_for_substitutions() as $key => $value) {
			try {
				$odf->setVars($key, $value, true, 'UTF-8');
			} catch (Exception $e) {
				// ignore
			}
		}

		try {
			$odf->saveToDisk($targetPath);
		} catch (Exception $e) {
			$this->error = $e->getMessage();
			return false;
		}
		$odf = null;
		$outputlangs->charset_output = $savCharset;

		return is_file($targetPath);
	}

	/**
	 * Contract specific substitution keys ({contract_*}).
	 *
	 * @param Agreement $agreement Agreement
	 * @param Translate $outputlangs Output language
	 * @return array<string,string>
	 */
	public function getAgreementSubstitutions($agreement, $outputlangs)
	{
		global $mysoc;

		$regnoField = getDolGlobalString('CONTRACTGEN_REGNO_FIELD', 'idprof1');
		if (!preg_match('/^idprof[1-6]$/', $regnoField)) {
			$regnoField = 'idprof1';
		}

		$dateTs = dol_stringtotime($agreement->date_contract.' 00:00:00', 0);
		$signedTs = $agreement->date_signed !== '' ? dol_stringtotime($agreement->date_signed.' 00:00:00', 0) : 0;

		return array(
			'contract_ref' => $agreement->ref,
			'contract_version' => (string) $agreement->last_version,
			'contract_date' => self::formatLongDate($dateTs, $outputlangs),
			'contract_date_signed' => $signedTs ? self::formatLongDate($signedTs, $outputlangs) : '',
			'contract_place' => $agreement->place,
			'contract_customer_signatory' => $agreement->customer_signatory,
			'contract_subject' => $agreement->subject,
			'contract_contractor_duties' => $agreement->contractor_duties,
			'contract_customer_duties' => $agreement->customer_duties,
			'contract_completion_terms' => $agreement->completion_terms,
			'contract_other_terms' => $agreement->other_terms,
			'contract_amount_ht' => $this->formatAmount($agreement->amount_ht, $agreement, $outputlangs),
			'contract_amount_ttc' => $this->formatAmount($agreement->amount_ttc, $agreement, $outputlangs),
			'contract_amount_vat' => $this->formatAmount($agreement->amount_ttc - $agreement->amount_ht, $agreement, $outputlangs),
			'contract_payment_days' => (string) $agreement->payment_days,
			'contract_order_ref' => $agreement->order_ref,
			'contract_order_ref_customer' => $agreement->ref_customer,
			'contract_mycompany_regno' => (string) ($mysoc->$regnoField ?? ''),
			'contract_bank_account' => $this->getBankAccountText(),
		);
	}

	/**
	 * @param int $ts Timestamp
	 * @param Translate $outputlangs Language
	 * @return string e.g. "2026. december 11." in Hungarian
	 */
	public static function formatLongDate($ts, $outputlangs)
	{
		if (empty($ts)) {
			return '';
		}
		if (strpos((string) $outputlangs->defaultlang, 'hu') === 0) {
			$month = $outputlangs->transnoentitiesnoconv('Month'.dol_print_date($ts, '%m'));
			return dol_print_date($ts, '%Y').'. '.$month.' '.((int) dol_print_date($ts, '%d')).'.';
		}
		return dol_print_date($ts, 'daytext', false, $outputlangs, true);
	}

	private function formatAmount($amount, $agreement, $outputlangs)
	{
		$amount = (float) $amount;
		// Whole amounts (typical for HUF) are printed without decimals.
		$decimals = (abs($amount - round($amount)) < 0.005) ? 0 : 'MT';
		if ($decimals === 0) {
			return price(round($amount), 0, $outputlangs, 1, 0, 0, $agreement->currency_code);
		}
		return price($amount, 0, $outputlangs, 1, -1, 'MT', $agreement->currency_code);
	}

	private function getBankAccountText()
	{
		$accountId = getDolGlobalInt('CONTRACTGEN_BANK_ACCOUNT');
		if ($accountId <= 0) {
			$accountId = getDolGlobalInt('FACTURE_RIB_NUMBER');
		}
		if ($accountId <= 0 || !isModEnabled('bank')) {
			return '';
		}
		require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';
		$account = new Account($this->db);
		if ($account->fetch($accountId) <= 0) {
			return '';
		}
		$number = trim((string) $account->number);
		return $number !== '' ? $number : trim((string) $account->iban);
	}

	/**
	 * Repeat a segment once per item. A missing segment is not an error.
	 *
	 * @param Odf $odf Document
	 * @param string $segmentName Segment name
	 * @param string $varName Variable used inside the segment
	 * @param string[] $items Items
	 * @return void
	 */
	private function mergeItems($odf, $segmentName, $varName, array $items)
	{
		try {
			$segment = $odf->setSegment($segmentName);
		} catch (Exception $e) {
			return;
		}
		foreach ($items as $item) {
			$segment->setVars($varName, $item, true, 'UTF-8');
			$segment->merge();
		}
		try {
			$odf->mergeSegment($segment);
		} catch (Exception $e) {
			dol_syslog(__METHOD__.' '.$e->getMessage(), LOG_WARNING);
		}
	}
}
