<?php
/* Copyright (C) 2026 Krisztian Vanyolai
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';

class ActionsContractGen extends CommonHookActions
{
	/** @var DoliDB */
	public $db;

	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Add "Create contract" to the native order "Create" dropdown.
	 *
	 * @param array<string,mixed> $parameters Hook parameters
	 * @param Commande $object Current order
	 * @param string $action Current action
	 * @param HookManager $hookmanager Hook manager
	 * @return int
	 */
	public function addMoreActionsButtons($parameters, &$object, &$action, $hookmanager)
	{
		global $user, $arrayforbutaction;

		if (!in_array('ordercard', explode(':', (string) ($parameters['context'] ?? '')), true)) {
			return 0;
		}
		if (!is_object($object) || empty($object->id)) {
			return 0;
		}

		$arrayforbutaction[] = array(
			'lang' => 'contractgen@contractgen',
			'enabled' => ((int) $object->status >= 0),
			'perm' => $user->hasRight('contractgen', 'write'),
			'label' => 'CreateAgreement',
			'urlroot' => dol_buildpath('/contractgen/card.php', 1).'?action=create&token='.newToken().'&orderid='.((int) $object->id),
		);

		return 0;
	}
}
