<?php
/* Copyright (C) 2026 Krisztian Vanyolai
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Archives generated contract PDFs in Paperless-ngx through the Paperless module's client.
 * Uses the Paperless module configuration (URL, token, timeout).
 */
class ContractGenPaperlessArchiver
{
	/** @var DoliDB */
	private $db;
	/** @var string */
	public $error = '';
	/** @var PaperlessClient|null */
	private $client = null;

	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Whether automatic archiving is possible (setting on, Paperless module enabled and configured).
	 *
	 * @return bool
	 */
	public static function isAvailable()
	{
		return isModEnabled('paperless')
			&& trim(getDolGlobalString('PAPERLESS_API_URL')) !== ''
			&& trim(getDolGlobalString('PAPERLESS_API_TOKEN')) !== ''
			&& dol_buildpath('/paperless/class/paperlessclient.class.php', 0) !== ''
			&& is_readable(dol_buildpath('/paperless/class/paperlessclient.class.php', 0));
	}

	/**
	 * @return PaperlessClient|false
	 */
	private function getClient()
	{
		if ($this->client !== null) {
			return $this->client;
		}
		if (!self::isAvailable()) {
			$this->error = 'Paperless module is not enabled or not configured.';
			return false;
		}
		dol_include_once('/paperless/class/paperlessclient.class.php');
		$this->client = new PaperlessClient(
			getDolGlobalString('PAPERLESS_API_URL'),
			getDolGlobalString('PAPERLESS_API_TOKEN'),
			getDolGlobalString('PAPERLESS_WEB_URL'),
			max(1, getDolGlobalInt('PAPERLESS_HTTP_TIMEOUT', 30))
		);
		return $this->client;
	}

	/**
	 * Upload one generated version and record the result on the version row.
	 *
	 * @param Agreement $agreement Agreement
	 * @param object $doc Version row (contractgen_agreement_doc)
	 * @param User $user Current user
	 * @return int 1 uploaded, <0 error (message in $this->error, also stored on the row)
	 */
	public function archive($agreement, $doc, $user)
	{
		global $conf, $langs;

		$this->error = '';
		if (empty($doc->filename_pdf)) {
			$this->error = $langs->trans('ContractGenNoPdfToArchive');
			return -1;
		}
		$path = $agreement->getOutputDir().'/'.$doc->filename_pdf;
		if (!is_readable($path)) {
			$this->error = $langs->trans('ErrorFileNotFound', $doc->filename_pdf);
			return -1;
		}

		$client = $this->getClient();
		if ($client === false) {
			return -1;
		}

		$tagId = 0;
		$tagName = trim(getDolGlobalString('CONTRACTGEN_PAPERLESS_TAG'));
		if ($tagName === '') {
			$tagName = trim(getDolGlobalString('PAPERLESS_TAG_NAME'));
		}
		if ($tagName !== '') {
			$resolved = $client->getOrCreateTagId($tagName);
			if ($resolved !== false) {
				$tagId = (int) $resolved;
			}
		}

		$title = $agreement->ref.' v'.((int) $doc->version).($agreement->thirdparty_name !== '' ? ' – '.$agreement->thirdparty_name : '');
		$taskId = $client->uploadDocument($path, $doc->filename_pdf, $title, $tagId);
		if ($taskId === false) {
			$this->error = $client->error;
			$agreement->updateDoc((int) $doc->rowid, array('paperless_error' => $this->error));
			return -2;
		}

		// A Dolibarr link on the order, resolved by the Paperless module's open.php.
		require_once DOL_DOCUMENT_ROOT.'/core/class/link.class.php';
		$resolverBase = dol_buildpath('/paperless/open.php', 2);
		$linkId = 0;
		$link = new Link($this->db);
		$link->entity = (int) $conf->entity;
		$link->url = $resolverBase.'?task='.rawurlencode($taskId);
		$link->label = $doc->filename_pdf.' (Paperless)';
		$link->objecttype = 'commande';
		$link->objectid = (int) $agreement->fk_commande;
		$res = $link->create($user);
		if ($res > 0) {
			$linkId = (int) $res;
			$link->url = $resolverBase.'?task='.rawurlencode($taskId).'&linkid='.$linkId;
			$link->update($user, 0);
		}

		$values = array('paperless_task' => $taskId, 'paperless_error' => '', 'fk_link' => $linkId);

		// Try to resolve the document id right away; Paperless consumes asynchronously.
		$wait = max(0, min(5, getDolGlobalInt('PAPERLESS_RESOLVE_WAIT', 10)));
		$start = time();
		do {
			$documentId = $client->resolveDocumentId($taskId);
			if ($documentId === false) {
				$values['paperless_error'] = $client->error;
				break;
			}
			if ($documentId > 0) {
				$values['paperless_document'] = (int) $documentId;
				break;
			}
			if ((time() - $start) >= $wait) {
				break;
			}
			sleep(1);
		} while (true);

		$agreement->updateDoc((int) $doc->rowid, $values);
		return 1;
	}

	/**
	 * Resolve a pending upload (task without document id). Quick, no waiting.
	 *
	 * @param Agreement $agreement Agreement
	 * @param object $doc Version row
	 * @return int Document id, 0 pending, <0 error
	 */
	public function refresh($agreement, $doc)
	{
		if (empty($doc->paperless_task) || !empty($doc->paperless_document)) {
			return (int) ($doc->paperless_document ?? 0);
		}
		$client = $this->getClient();
		if ($client === false) {
			return -1;
		}
		$documentId = $client->resolveDocumentId((string) $doc->paperless_task);
		if ($documentId === false) {
			$agreement->updateDoc((int) $doc->rowid, array('paperless_error' => $client->error));
			return -1;
		}
		if ($documentId > 0) {
			$agreement->updateDoc((int) $doc->rowid, array('paperless_document' => (int) $documentId, 'paperless_error' => ''));
		}
		return (int) $documentId;
	}

	/**
	 * URL that opens the archived document (through the Paperless module, token stays server-side).
	 *
	 * @param object $doc Version row
	 * @return string
	 */
	public static function getOpenUrl($doc)
	{
		if (!empty($doc->paperless_document)) {
			return dol_buildpath('/paperless/open.php', 1).'?document='.((int) $doc->paperless_document);
		}
		if (!empty($doc->paperless_task)) {
			return dol_buildpath('/paperless/open.php', 1).'?task='.rawurlencode((string) $doc->paperless_task);
		}
		return '';
	}
}
