<?php
/* Copyright (C) 2026 Krisztian Vanyolai
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * Minimal client for the Collabora Online conversion API (POST /cool/convert-to/<format>).
 *
 * The Collabora server only accepts conversion requests from hosts listed in
 * net.post_allow of coolwsd.xml, so the Dolibarr server's address must be allowed there.
 */
class CollaboraClient
{
	/** @var string */
	private $baseUrl;
	/** @var int */
	private $timeout;
	/** @var bool */
	private $verifySsl;
	/** @var string */
	public $error = '';

	/**
	 * @param string $baseUrl Collabora server base URL, e.g. https://collabora.example.com
	 * @param int $timeout Timeout in seconds
	 * @param bool $verifySsl Verify the TLS certificate
	 */
	public function __construct($baseUrl, $timeout = 60, $verifySsl = true)
	{
		$this->baseUrl = rtrim(trim((string) $baseUrl), '/');
		$this->timeout = max(5, (int) $timeout);
		$this->verifySsl = (bool) $verifySsl;
	}

	/**
	 * @return bool
	 */
	public function isConfigured()
	{
		return $this->baseUrl !== '' && preg_match('#^https?://#i', $this->baseUrl);
	}

	/**
	 * Convert a document to PDF.
	 *
	 * @param string $sourcePath Readable source file (e.g. .odt)
	 * @param string $targetPath Destination PDF path
	 * @return bool
	 */
	public function convertToPdf($sourcePath, $targetPath)
	{
		$this->error = '';
		if (!$this->isConfigured()) {
			$this->error = 'Collabora URL is not configured.';
			return false;
		}
		if (!is_readable($sourcePath)) {
			$this->error = 'Source file is not readable: '.basename($sourcePath);
			return false;
		}
		if (!function_exists('curl_init')) {
			$this->error = 'PHP cURL extension is required.';
			return false;
		}

		$ch = curl_init($this->baseUrl.'/cool/convert-to/pdf');
		curl_setopt_array($ch, array(
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => array('data' => new CURLFile($sourcePath, 'application/vnd.oasis.opendocument.text', basename($sourcePath))),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => min(15, $this->timeout),
			CURLOPT_TIMEOUT => $this->timeout,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_SSL_VERIFYPEER => $this->verifySsl,
			CURLOPT_SSL_VERIFYHOST => $this->verifySsl ? 2 : 0,
		));
		$body = curl_exec($ch);
		$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$curlError = curl_error($ch);
		curl_close($ch);

		if ($body === false) {
			$this->error = 'Collabora request failed: '.$curlError;
			return false;
		}
		if ($httpCode !== 200 || substr((string) $body, 0, 5) !== '%PDF-') {
			$hint = '';
			if ($httpCode === 403 || $httpCode === 401) {
				$hint = ' Check net.post_allow in coolwsd.xml (the Dolibarr server address must be allowed).';
			} elseif ($httpCode === 404) {
				$hint = ' Check the Collabora URL; the convert-to endpoint was not found.';
			}
			$this->error = 'Collabora conversion failed (HTTP '.$httpCode.').'.$hint;
			return false;
		}
		if (file_put_contents($targetPath, $body) === false) {
			$this->error = 'Cannot write PDF file: '.basename($targetPath);
			return false;
		}
		return true;
	}
}
