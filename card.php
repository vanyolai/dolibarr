<?php
/* Copyright (C) 2026 Krisztian Vanyolai
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

define('CSRFCHECK_WITH_TOKEN', 1);

// Load Dolibarr environment (works with htdocs/custom and symlinked module directories)
$res = 0;
if (!$res && !empty($_SERVER["CONTEXT_DOCUMENT_ROOT"])) {
	$res = @include $_SERVER["CONTEXT_DOCUMENT_ROOT"]."/main.inc.php";
}
$tmp = empty($_SERVER['SCRIPT_FILENAME']) ? '' : $_SERVER['SCRIPT_FILENAME'];
$tmp2 = realpath(__FILE__);
$i = strlen($tmp) - 1;
$j = strlen($tmp2) - 1;
while ($i > 0 && $j > 0 && isset($tmp[$i]) && isset($tmp2[$j]) && $tmp[$i] == $tmp2[$j]) {
	$i--;
	$j--;
}
if (!$res && $i > 0 && file_exists(substr($tmp, 0, ($i + 1))."/main.inc.php")) {
	$res = @include substr($tmp, 0, ($i + 1))."/main.inc.php";
}
if (!$res && $i > 0 && file_exists(dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php")) {
	$res = @include dirname(substr($tmp, 0, ($i + 1)))."/main.inc.php";
}
if (!$res && file_exists("../../main.inc.php")) {
	$res = @include "../../main.inc.php";
}
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
dol_include_once('/contractgen/class/agreement.class.php');
dol_include_once('/contractgen/class/agreementgenerator.class.php');
dol_include_once('/contractgen/class/paperlessarchiver.class.php');

$langs->loadLangs(array('main', 'orders', 'bills', 'companies', 'contractgen@contractgen'));

if (!$user->hasRight('contractgen', 'read')) {
	accessforbidden();
}

$id = GETPOSTINT('id');
$orderId = GETPOSTINT('orderid');
$action = GETPOST('action', 'aZ09');
$confirm = GETPOST('confirm', 'alpha');

$permissiontoadd = $user->hasRight('contractgen', 'write');
$permissiontodelete = $user->hasRight('contractgen', 'delete');

$agreement = new Agreement($db);
$object = $agreement;

if ($id > 0) {
	if ($agreement->fetch($id) <= 0) {
		accessforbidden();
	}
	$agreement->fetch_thirdparty();
	if (restrictedArea($user, 'commande', (int) $agreement->fk_commande, '') < 0) {
		accessforbidden();
	}
}

$form = new Form($db);
$selfUrl = dol_buildpath('/contractgen/card.php', 1);

/**
 * Read the edit form into the agreement object.
 *
 * @param Agreement $agreement Target
 * @return void
 */
function contractgenReadForm($agreement)
{
	$agreement->template = basename(GETPOST('template', 'alphanohtml'));
	$agreement->date_contract = GETPOST('date_contract', 'alpha');
	$agreement->place = GETPOST('place', 'alphanohtml');
	$agreement->customer_signatory = GETPOST('customer_signatory', 'alphanohtml');
	$agreement->subject = GETPOST('subject', 'nohtml');
	$agreement->contractor_duties = GETPOST('contractor_duties', 'nohtml');
	$agreement->customer_duties = GETPOST('customer_duties', 'nohtml');
	$agreement->amount_ht = (float) price2num(GETPOST('amount_ht', 'alphanohtml'));
	$agreement->amount_ttc = (float) price2num(GETPOST('amount_ttc', 'alphanohtml'));
	$agreement->payment_days = max(0, GETPOSTINT('payment_days'));
	$agreement->completion_terms = GETPOST('completion_terms', 'nohtml');
	$agreement->other_terms = GETPOST('other_terms', 'nohtml');
	$agreement->note_private = GETPOST('note_private', 'nohtml');

	$labels = GETPOST('pay_label', 'array');
	$amounts = GETPOST('pay_amount', 'array');
	$dues = GETPOST('pay_due', 'array');
	$conditions = GETPOST('pay_condition', 'array');
	$certs = GETPOST('pay_cert', 'array');
	$agreement->payments = array();
	foreach ((array) $labels as $i => $label) {
		$label = trim(strip_tags((string) $label));
		$amount = trim((string) ($amounts[$i] ?? ''));
		$due = trim(strip_tags((string) ($dues[$i] ?? '')));
		$condition = trim(strip_tags((string) ($conditions[$i] ?? '')));
		if ($label === '' && $amount === '' && $due === '' && $condition === '') {
			continue; // empty row
		}
		$agreement->payments[] = (object) array(
			'rowid' => 0,
			'label' => $label,
			'amount_ht' => (float) price2num($amount),
			'due_text' => $due,
			'condition_text' => $condition,
			'fk_completioncertificate' => (int) ($certs[$i] ?? 0),
			'rang' => count($agreement->payments) + 1,
		);
	}
}

/**
 * Generate a new version and archive it in Paperless when enabled.
 *
 * @param Agreement $agreement Agreement
 * @return void
 */
function contractgenGenerate($agreement)
{
	global $db, $user, $langs;

	$outputlangs = $langs;
	$generator = new AgreementGenerator($db);
	$result = $generator->generate($agreement, $user, $outputlangs);
	if ($result === false) {
		setEventMessages($generator->error, null, 'errors');
		return;
	}
	if (!empty($generator->warnings)) {
		setEventMessages('', $generator->warnings, 'warnings');
	}
	setEventMessages($langs->trans('ContractGenGenerated', $result['version']), null, 'mesgs');

	if ($result['pdf'] !== '' && getDolGlobalInt('CONTRACTGEN_PAPERLESS_ENABLED', 1)) {
		if (!ContractGenPaperlessArchiver::isAvailable()) {
			setEventMessages($langs->trans('ContractGenPaperlessUnavailable'), null, 'warnings');
			return;
		}
		$agreement->fetchDocs();
		$doc = $agreement->getDoc((int) $result['doc_id']);
		$archiver = new ContractGenPaperlessArchiver($db);
		if ($doc && $archiver->archive($agreement, $doc, $user) > 0) {
			setEventMessages($langs->trans('ContractGenArchived'), null, 'mesgs');
		} else {
			setEventMessages($langs->trans('ContractGenArchiveFailed', $archiver->error), null, 'warnings');
		}
	}
}

/*
 * Actions
 */

if ($action === 'add' && $permissiontoadd) {
	$order = new Commande($db);
	if ($order->fetch($orderId) <= 0 || restrictedArea($user, 'commande', $order->id, '') < 0) {
		accessforbidden();
	}
	$agreement->initFromOrder($order);
	contractgenReadForm($agreement);
	$newId = $agreement->create($user);
	if ($newId > 0) {
		if (!empty($agreement->warnings)) {
			setEventMessages('', $agreement->warnings, 'warnings');
		}
		header('Location: '.$selfUrl.'?id='.$newId);
		exit;
	}
	setEventMessages($agreement->error, $agreement->errors, 'errors');
	$action = 'create';
}

if ($action === 'update' && $id > 0 && $permissiontoadd) {
	contractgenReadForm($agreement);
	if ($agreement->update($user) > 0) {
		header('Location: '.$selfUrl.'?id='.$id);
		exit;
	}
	setEventMessages($agreement->error, $agreement->errors, 'errors');
	$action = 'edit';
}

if ($action === 'generate' && $id > 0 && $permissiontoadd) {
	if ($agreement->status === Agreement::STATUS_CANCELED) {
		accessforbidden();
	}
	contractgenGenerate($agreement);
	header('Location: '.$selfUrl.'?id='.$id);
	exit;
}

if ($action === 'archive' && $id > 0 && $permissiontoadd) {
	$doc = $agreement->getDoc(GETPOSTINT('docid'));
	$archiver = new ContractGenPaperlessArchiver($db);
	if ($doc && $archiver->archive($agreement, $doc, $user) > 0) {
		setEventMessages($langs->trans('ContractGenArchived'), null, 'mesgs');
	} else {
		setEventMessages($langs->trans('ContractGenArchiveFailed', $archiver->error), null, 'errors');
	}
	header('Location: '.$selfUrl.'?id='.$id);
	exit;
}

if ($action === 'confirm_sign' && $confirm === 'yes' && $id > 0 && $permissiontoadd) {
	$dateSigned = dol_print_date(dol_mktime(0, 0, 0, GETPOSTINT('date_signedmonth'), GETPOSTINT('date_signedday'), GETPOSTINT('date_signedyear')), '%Y-%m-%d');
	if ($agreement->sign($user, $dateSigned) < 0) {
		setEventMessages($agreement->error, null, 'errors');
	}
	header('Location: '.$selfUrl.'?id='.$id);
	exit;
}

if ($action === 'confirm_setdraft' && $confirm === 'yes' && $id > 0 && $permissiontoadd) {
	$agreement->setDraft($user);
	header('Location: '.$selfUrl.'?id='.$id);
	exit;
}

if ($action === 'confirm_cancel' && $confirm === 'yes' && $id > 0 && $permissiontoadd) {
	$agreement->cancel($user);
	header('Location: '.$selfUrl.'?id='.$id);
	exit;
}

if ($action === 'confirm_delete' && $confirm === 'yes' && $id > 0 && $permissiontodelete) {
	$orderIdBack = (int) $agreement->fk_commande;
	if ($agreement->delete($user) > 0) {
		header('Location: '.dol_buildpath('/contractgen/order.php', 1).'?id='.$orderIdBack);
		exit;
	}
	setEventMessages($agreement->error, null, 'errors');
}

/*
 * View
 */

llxHeader('', $langs->trans('Agreement'));

/**
 * Print the create/edit form.
 *
 * @param Agreement $agreement Agreement
 * @param Commande $order Order
 * @param string $nextAction add|update
 * @return void
 */
function contractgenPrintForm($agreement, $order, $nextAction)
{
	global $langs, $selfUrl;

	$templates = AgreementGenerator::listTemplates();
	$certificates = $agreement->getOrderCertificates((int) $order->id);

	print '<form method="post" action="'.$selfUrl.'">';
	print '<input type="hidden" name="token" value="'.newToken().'">';
	print '<input type="hidden" name="action" value="'.$nextAction.'">';
	if ($agreement->id > 0) {
		print '<input type="hidden" name="id" value="'.((int) $agreement->id).'">';
	} else {
		print '<input type="hidden" name="orderid" value="'.((int) $order->id).'">';
	}

	print '<table class="border centpercent">';
	if ($agreement->id > 0) {
		print '<tr><td class="titlefield">'.$langs->trans('Ref').'</td><td>'.dol_escape_htmltag($agreement->ref).'</td></tr>';
	}
	print '<tr><td class="titlefield">'.$langs->trans('Order').'</td><td>'.$order->getNomUrl(1).'</td></tr>';
	print '<tr><td>'.$langs->trans('ThirdParty').'</td><td>'.$order->thirdparty->getNomUrl(1).'</td></tr>';

	print '<tr><td class="fieldrequired">'.$langs->trans('ContractTemplate').'</td><td><select name="template" class="minwidth300">';
	$current = $agreement->template !== '' ? $agreement->template : getDolGlobalString('CONTRACTGEN_DEFAULT_TEMPLATE');
	foreach ($templates as $name => $path) {
		print '<option value="'.dol_escape_htmltag($name).'"'.($name === $current ? ' selected' : '').'>'.dol_escape_htmltag($name).'</option>';
	}
	print '</select></td></tr>';

	print '<tr><td class="fieldrequired">'.$langs->trans('ContractDate').'</td><td><input type="date" name="date_contract" value="'.dol_escape_htmltag($agreement->date_contract).'" required></td></tr>';
	print '<tr><td>'.$langs->trans('ContractPlace').'</td><td><input class="minwidth200" type="text" name="place" maxlength="128" value="'.dol_escape_htmltag($agreement->place).'"></td></tr>';
	print '<tr><td>'.$langs->trans('CustomerSignatory').'</td><td><input class="minwidth300" type="text" name="customer_signatory" maxlength="255" value="'.dol_escape_htmltag($agreement->customer_signatory).'"></td></tr>';
	print '<tr><td>'.$langs->trans('ContractAmountHT').'</td><td><input class="width100 right" type="text" name="amount_ht" value="'.dol_escape_htmltag(price2num($agreement->amount_ht)).'"> '.dol_escape_htmltag($agreement->currency_code);
	print ' &nbsp; '.$langs->trans('ContractAmountTTC').' <input class="width100 right" type="text" name="amount_ttc" value="'.dol_escape_htmltag(price2num($agreement->amount_ttc)).'"> '.dol_escape_htmltag($agreement->currency_code);
	print ' <span class="opacitymedium">('.$langs->trans('ContractGenOrderNetAmount').': '.price(Agreement::getOrderAmount($order, 'ht')).')</span></td></tr>';
	print '<tr><td>'.$langs->trans('PaymentDays').'</td><td><input class="width50 right" type="number" min="0" name="payment_days" value="'.((int) $agreement->payment_days).'"> '.$langs->trans('days').'</td></tr>';
	print '</table><br>';

	$textareas = array(
		'subject' => array('ContractSubject', 'ContractSubjectHelp'),
		'contractor_duties' => array('ContractorDuties', 'OnePerLineHelp'),
		'customer_duties' => array('CustomerDuties', 'OnePerLineHelp'),
	);
	foreach ($textareas as $field => $labels) {
		print '<div class="marginbottomonly"><label for="'.$field.'"><strong>'.$langs->trans($labels[0]).'</strong></label> <span class="opacitymedium small">'.$langs->trans($labels[1]).'</span><br>';
		print '<textarea id="'.$field.'" name="'.$field.'" class="quatrevingtpercent" rows="4">'.dol_escape_htmltag($agreement->$field, 0, 1).'</textarea></div>';
	}

	// Payment schedule
	print '<br><div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><td colspan="'.(empty($certificates) ? 4 : 5).'">'.$langs->trans('PaymentSchedule').'</td></tr>';
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans('PaymentLabel').'</td><td class="right">'.$langs->trans('ContractAmountHT').'</td><td>'.$langs->trans('PaymentDue').'</td><td>'.$langs->trans('PaymentCondition').'</td>';
	if (!empty($certificates)) {
		print '<td>'.$langs->trans('ContractGenCompletionCertificate').'</td>';
	}
	print '</tr>';
	$rows = $agreement->payments;
	$rows[] = null;
	$rows[] = null;
	foreach ($rows as $i => $payment) {
		print '<tr class="oddeven">';
		print '<td><input class="minwidth150" type="text" maxlength="128" name="pay_label['.$i.']" value="'.dol_escape_htmltag($payment ? $payment->label : '').'" placeholder="'.dol_escape_htmltag($langs->trans('PaymentLabelPlaceholder')).'"></td>';
		print '<td class="right"><input class="width100 right" type="text" name="pay_amount['.$i.']" value="'.dol_escape_htmltag($payment ? price2num($payment->amount_ht) : '').'"></td>';
		print '<td><input class="minwidth200" type="text" maxlength="255" name="pay_due['.$i.']" value="'.dol_escape_htmltag($payment ? $payment->due_text : '').'"></td>';
		print '<td><input class="minwidth200" type="text" maxlength="255" name="pay_condition['.$i.']" value="'.dol_escape_htmltag($payment ? $payment->condition_text : '').'"></td>';
		if (!empty($certificates)) {
			$selected = $payment ? (int) $payment->fk_completioncertificate : 0;
			print '<td><select name="pay_cert['.$i.']"><option value="0"></option>';
			foreach ($certificates as $certId => $cert) {
				print '<option value="'.((int) $certId).'"'.($certId === $selected ? ' selected' : '').'>'.dol_escape_htmltag($cert->ref).' ('.price($cert->total_ht).')</option>';
			}
			print '</select></td>';
		}
		print '</tr>';
	}
	print '</table></div>';
	print '<div class="opacitymedium small">'.$langs->trans('PaymentScheduleHelp').'</div><br>';

	$textareas = array(
		'completion_terms' => array('CompletionTerms', 'OnePerLineHelp'),
		'other_terms' => array('OtherTerms', 'OnePerLineHelp'),
		'note_private' => array('NotePrivate', 'NotPrintedHelp'),
	);
	foreach ($textareas as $field => $labels) {
		print '<div class="marginbottomonly"><label for="'.$field.'"><strong>'.$langs->trans($labels[0]).'</strong></label> <span class="opacitymedium small">'.$langs->trans($labels[1]).'</span><br>';
		print '<textarea id="'.$field.'" name="'.$field.'" class="quatrevingtpercent" rows="4">'.dol_escape_htmltag($agreement->$field, 0, 1).'</textarea></div>';
	}

	print '<div class="center">';
	print '<input class="button button-save" type="submit" value="'.$langs->trans($nextAction === 'add' ? 'Create' : 'Save').'">';
	$cancelUrl = $agreement->id > 0 ? $selfUrl.'?id='.((int) $agreement->id) : dol_buildpath('/contractgen/order.php', 1).'?id='.((int) $order->id);
	print ' &nbsp; <a class="button button-cancel" href="'.$cancelUrl.'">'.$langs->trans('Cancel').'</a>';
	print '</div></form>';
}

if ($action === 'create') {
	if (!$permissiontoadd) {
		accessforbidden();
	}
	$order = new Commande($db);
	if ($order->fetch($orderId) <= 0 || restrictedArea($user, 'commande', $order->id, '') < 0) {
		accessforbidden();
	}
	$order->fetch_thirdparty();
	if (empty($agreement->fk_commande)) {
		$agreement->initFromOrder($order);
	}
	print load_fiche_titre($langs->trans('NewAgreement'), '', 'contract');
	if (empty(AgreementGenerator::listTemplates())) {
		print '<div class="warning">'.$langs->trans('ContractGenNoTemplate').'</div>';
	}
	contractgenPrintForm($agreement, $order, 'add');
} elseif ($id > 0 && $action === 'edit' && $agreement->status === Agreement::STATUS_DRAFT && $permissiontoadd) {
	$order = new Commande($db);
	$order->fetch((int) $agreement->fk_commande);
	$order->fetch_thirdparty();
	print load_fiche_titre($langs->trans('Agreement').' '.dol_escape_htmltag($agreement->ref), '', 'contract');
	contractgenPrintForm($agreement, $order, 'update');
} elseif ($id > 0) {
	// Refresh pending Paperless uploads (cheap: only versions with a task and no document id yet).
	if (ContractGenPaperlessArchiver::isAvailable()) {
		$archiver = new ContractGenPaperlessArchiver($db);
		$refreshed = false;
		foreach ($agreement->docs as $doc) {
			if (!empty($doc->paperless_task) && empty($doc->paperless_document) && empty($doc->paperless_error)) {
				$archiver->refresh($agreement, $doc);
				$refreshed = true;
			}
		}
		if ($refreshed) {
			$agreement->fetchDocs();
		}
	}

	$formconfirm = '';
	if ($action === 'delete') {
		$formconfirm = $form->formconfirm($selfUrl.'?id='.$agreement->id, $langs->trans('Delete'), $langs->trans('ConfirmDeleteAgreement', $agreement->ref), 'confirm_delete', '', 0, 1);
	} elseif ($action === 'cancel') {
		$formconfirm = $form->formconfirm($selfUrl.'?id='.$agreement->id, $langs->trans('CancelAgreement'), $langs->trans('ConfirmCancelAgreement', $agreement->ref), 'confirm_cancel', '', 0, 1);
	} elseif ($action === 'sign') {
		$questions = array(array('type' => 'date', 'name' => 'date_signed', 'label' => $langs->trans('DateSigned'), 'value' => dol_now()));
		$formconfirm = $form->formconfirm($selfUrl.'?id='.$agreement->id, $langs->trans('MarkAsSigned'), $langs->trans('ConfirmMarkAsSigned', $agreement->ref), 'confirm_sign', $questions, 0, 1);
	} elseif ($action === 'setdraft') {
		$formconfirm = $form->formconfirm($selfUrl.'?id='.$agreement->id, $langs->trans('SetToDraft'), $langs->trans('ConfirmSetToDraftAgreement', $agreement->ref), 'confirm_setdraft', '', 0, 1);
	}
	print $formconfirm;

	print load_fiche_titre($langs->trans('Agreement').' '.dol_escape_htmltag($agreement->ref), '', 'contract');

	print '<div class="fichecenter"><div class="fichehalfleft">';
	print '<table class="border centpercent tableforfield">';
	print '<tr><td class="titlefield">'.$langs->trans('Ref').'</td><td>'.dol_escape_htmltag($agreement->ref).'</td></tr>';
	print '<tr><td>'.$langs->trans('ThirdParty').'</td><td>'.$agreement->thirdparty->getNomUrl(1).'</td></tr>';
	print '<tr><td>'.$langs->trans('Order').'</td><td><a href="'.DOL_URL_ROOT.'/commande/card.php?id='.((int) $agreement->fk_commande).'">'.dol_escape_htmltag($agreement->order_ref).'</a></td></tr>';
	print '<tr><td>'.$langs->trans('ContractTemplate').'</td><td>'.dol_escape_htmltag($agreement->template).'</td></tr>';
	print '<tr><td>'.$langs->trans('ContractDate').'</td><td>'.dol_print_date($db->jdate($agreement->date_contract), 'day').($agreement->place !== '' ? ', '.dol_escape_htmltag($agreement->place) : '').'</td></tr>';
	print '<tr><td>'.$langs->trans('CustomerSignatory').'</td><td>'.dol_escape_htmltag($agreement->customer_signatory).'</td></tr>';
	print '<tr><td>'.$langs->trans('Status').'</td><td>'.$agreement->getLibStatut(5);
	if ($agreement->status === Agreement::STATUS_SIGNED && $agreement->date_signed !== '') {
		print ' <span class="opacitymedium">('.dol_print_date($db->jdate($agreement->date_signed), 'day').')</span>';
	}
	print '</td></tr>';
	print '</table></div><div class="fichehalfright">';
	print '<table class="border centpercent tableforfield">';
	print '<tr><td class="titlefield">'.$langs->trans('ContractAmountHT').'</td><td>'.price($agreement->amount_ht).' '.dol_escape_htmltag($agreement->currency_code).'</td></tr>';
	print '<tr><td>'.$langs->trans('ContractAmountTTC').'</td><td>'.price($agreement->amount_ttc).' '.dol_escape_htmltag($agreement->currency_code).'</td></tr>';
	print '<tr><td>'.$langs->trans('PaymentDays').'</td><td>'.((int) $agreement->payment_days).' '.$langs->trans('days').'</td></tr>';
	print '<tr><td>'.$langs->trans('LastVersion').'</td><td>'.($agreement->last_version > 0 ? 'v'.((int) $agreement->last_version) : '-').'</td></tr>';
	print '</table></div></div><div class="clearboth"></div><br>';

	$blocks = array(
		'ContractSubject' => array($agreement->subject, false),
		'ContractorDuties' => array($agreement->contractor_duties, true),
		'CustomerDuties' => array($agreement->customer_duties, true),
	);
	foreach ($blocks as $label => $data) {
		print '<div class="marginbottomonly"><strong>'.$langs->trans($label).'</strong><br>';
		if ($data[1]) {
			$items = Agreement::splitItems($data[0]);
			print empty($items) ? '<span class="opacitymedium">-</span>' : '<ul><li>'.implode('</li><li>', array_map('dol_escape_htmltag', $items)).'</li></ul>';
		} else {
			print '<div class="wordbreak">'.dol_nl2br(dol_escape_htmltag($data[0], 0, 1)).'</div>';
		}
		print '</div>';
	}

	// Payment schedule
	$certificates = $agreement->getOrderCertificates((int) $agreement->fk_commande);
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('PaymentSchedule').'</td><td class="right">'.$langs->trans('ContractAmountHT').'</td><td>'.$langs->trans('PaymentDue').'</td><td>'.$langs->trans('PaymentCondition').'</td><td>'.$langs->trans('ContractGenCompletionCertificate').'</td></tr>';
	$sum = 0.0;
	foreach ($agreement->payments as $payment) {
		$sum += (float) $payment->amount_ht;
		print '<tr class="oddeven">';
		print '<td>'.dol_escape_htmltag($payment->label).'</td>';
		print '<td class="right">'.price($payment->amount_ht).' '.dol_escape_htmltag($agreement->currency_code).'</td>';
		print '<td>'.dol_escape_htmltag($payment->due_text).'</td>';
		print '<td>'.dol_escape_htmltag($payment->condition_text).'</td>';
		print '<td>';
		$certId = (int) $payment->fk_completioncertificate;
		if ($certId > 0 && isset($certificates[$certId])) {
			print '<a href="'.dol_buildpath('/completioncertificate/card.php', 1).'?id='.$certId.'">'.img_picto('', 'check-circle', 'class="pictofixedwidth"').dol_escape_htmltag($certificates[$certId]->ref).'</a>';
			print ' <span class="opacitymedium">('.price($certificates[$certId]->total_ht).')</span>';
		}
		print '</td></tr>';
	}
	if (empty($agreement->payments)) {
		print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans('NoPaymentSchedule').'</td></tr>';
	} else {
		print '<tr class="liste_total"><td>'.$langs->trans('Total').'</td><td class="right">'.price($sum).' '.dol_escape_htmltag($agreement->currency_code).'</td><td colspan="3">';
		if (abs($sum - $agreement->amount_ht) > 0.01) {
			print img_warning().' '.$langs->trans('PaymentScheduleMismatch', price($agreement->amount_ht));
		}
		print '</td></tr>';
	}
	print '</table></div><br>';

	foreach (array('CompletionTerms' => $agreement->completion_terms, 'OtherTerms' => $agreement->other_terms) as $label => $text) {
		$items = Agreement::splitItems($text);
		print '<div class="marginbottomonly"><strong>'.$langs->trans($label).'</strong><br>';
		print empty($items) ? '<span class="opacitymedium">-</span>' : '<ul><li>'.implode('</li><li>', array_map('dol_escape_htmltag', $items)).'</li></ul>';
		print '</div>';
	}
	if ($agreement->note_private !== '') {
		print '<div class="marginbottomonly"><strong>'.$langs->trans('NotePrivate').'</strong><br><div class="wordbreak">'.dol_nl2br(dol_escape_htmltag($agreement->note_private, 0, 1)).'</div></div>';
	}

	// Buttons
	print '<div class="tabsAction">';
	if ($agreement->status !== Agreement::STATUS_CANCELED) {
		print dolGetButtonAction('', $langs->trans('GenerateContract'), 'default', $selfUrl.'?id='.$agreement->id.'&action=generate&token='.newToken(), '', $permissiontoadd);
	}
	if ($agreement->status === Agreement::STATUS_DRAFT) {
		print dolGetButtonAction('', $langs->trans('Modify'), 'default', $selfUrl.'?id='.$agreement->id.'&action=edit&token='.newToken(), '', $permissiontoadd);
		print dolGetButtonAction('', $langs->trans('MarkAsSigned'), 'default', $selfUrl.'?id='.$agreement->id.'&action=sign&token='.newToken(), '', $permissiontoadd);
	}
	if ($agreement->status === Agreement::STATUS_SIGNED) {
		print dolGetButtonAction('', $langs->trans('SetToDraft'), 'default', $selfUrl.'?id='.$agreement->id.'&action=setdraft&token='.newToken(), '', $permissiontoadd);
	}
	if ($agreement->status !== Agreement::STATUS_CANCELED) {
		print dolGetButtonAction('', $langs->trans('CancelAgreement'), 'default', $selfUrl.'?id='.$agreement->id.'&action=cancel&token='.newToken(), '', $permissiontoadd);
	} else {
		print dolGetButtonAction('', $langs->trans('ReOpen'), 'default', $selfUrl.'?id='.$agreement->id.'&action=setdraft&token='.newToken(), '', $permissiontoadd);
	}
	if (in_array($agreement->status, array(Agreement::STATUS_DRAFT, Agreement::STATUS_CANCELED), true)) {
		print dolGetButtonAction('', $langs->trans('Delete'), 'delete', $selfUrl.'?id='.$agreement->id.'&action=delete&token='.newToken(), '', $permissiontodelete);
	}
	print '</div>';

	// Versions
	print load_fiche_titre($langs->trans('GeneratedVersions'), '', '');
	print '<div class="div-table-responsive-no-min"><table class="noborder centpercent">';
	print '<tr class="liste_titre"><td>'.$langs->trans('ContractGenVersion').'</td><td>'.$langs->trans('Date').'</td><td>'.$langs->trans('ContractTemplate').'</td><td>PDF</td><td>ODT</td><td>Paperless</td></tr>';
	$paperlessReady = ContractGenPaperlessArchiver::isAvailable();
	foreach ($agreement->docs as $doc) {
		print '<tr class="oddeven">';
		print '<td>v'.((int) $doc->version).'</td>';
		print '<td>'.dol_print_date($db->jdate($doc->datec), 'dayhour').'</td>';
		print '<td>'.dol_escape_htmltag((string) $doc->template).'</td>';
		foreach (array('filename_pdf', 'filename_odt') as $field) {
			print '<td>';
			$name = (string) $doc->$field;
			if ($name !== '' && is_file($agreement->getOutputDir().'/'.$name)) {
				$url = DOL_URL_ROOT.'/document.php?modulepart=contractgen&file='.urlencode($agreement->getRelativeFile($name));
				print '<a href="'.$url.'">'.img_mime($name, '', 'pictofixedwidth').dol_escape_htmltag($name).'</a>';
			} elseif ($name !== '') {
				print '<span class="opacitymedium">'.dol_escape_htmltag($name).' ('.$langs->trans('FileNotFound').')</span>';
			}
			print '</td>';
		}
		print '<td>';
		$openUrl = ContractGenPaperlessArchiver::getOpenUrl($doc);
		if ($openUrl !== '') {
			print '<a href="'.$openUrl.'" target="_blank" rel="noopener">'.img_picto('', 'file-pdf', 'class="pictofixedwidth"');
			print !empty($doc->paperless_document) ? '#'.((int) $doc->paperless_document) : $langs->trans('ContractGenPaperlessPending');
			print '</a>';
		}
		if (!empty($doc->paperless_error)) {
			print ' '.img_warning(dol_escape_htmltag($doc->paperless_error)).' <span class="small opacitymedium">'.dol_escape_htmltag(dol_trunc($doc->paperless_error, 80)).'</span>';
		}
		if ($paperlessReady && !empty($doc->filename_pdf) && empty($doc->paperless_document) && (empty($doc->paperless_task) || !empty($doc->paperless_error)) && $permissiontoadd) {
			print ' <a class="button smallpaddingimp" href="'.$selfUrl.'?id='.$agreement->id.'&action=archive&docid='.((int) $doc->rowid).'&token='.newToken().'">'.$langs->trans('SendToPaperless').'</a>';
		}
		print '</td></tr>';
	}
	if (empty($agreement->docs)) {
		print '<tr class="oddeven"><td colspan="6" class="opacitymedium">'.$langs->trans('NoGeneratedVersions').'</td></tr>';
	}
	print '</table></div>';
} else {
	accessforbidden();
}

llxFooter();
$db->close();
