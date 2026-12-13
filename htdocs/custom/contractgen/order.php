<?php
/* Copyright (C) 2026 Krisztian Vanyolai */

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
require_once DOL_DOCUMENT_ROOT.'/core/lib/order.lib.php';
require_once DOL_DOCUMENT_ROOT.'/commande/class/commande.class.php';
dol_include_once('/contractgen/class/agreement.class.php');

$langs->loadLangs(array('orders', 'contractgen@contractgen'));

$id = GETPOSTINT('id');

if (!$user->hasRight('contractgen', 'read')) {
	accessforbidden();
}
$result = restrictedArea($user, 'commande', $id, '');
if ($result < 0) {
	accessforbidden();
}

$object = new Commande($db);
if ($object->fetch($id) <= 0) {
	accessforbidden();
}
$object->fetch_thirdparty();

llxHeader('', $langs->trans('ContractGenContracts'));

$head = commande_prepare_head($object);
print dol_get_fiche_head($head, 'contractgen', $langs->trans('CustomerOrder'), -1, $object->picto);

$linkback = '<a href="'.DOL_URL_ROOT.'/commande/list.php">'.$langs->trans('BackToList').'</a>';
$morehtmlref = '<div class="refidno">'.$object->thirdparty->getNomUrl(1).'</div>';
dol_banner_tab($object, 'ref', $linkback, 1, 'ref', 'ref', $morehtmlref);
print '<div class="underbanner clearboth"></div>';

if ((int) $object->status >= 0 && $user->hasRight('contractgen', 'write')) {
	print '<div class="tabsAction">';
	print dolGetButtonAction('', $langs->trans('CreateAgreement'), 'default', dol_buildpath('/contractgen/card.php', 1).'?action=create&token='.newToken().'&orderid='.((int) $object->id), '');
	print '</div>';
}

$sql = 'SELECT rowid FROM '.$db->prefix().'contractgen_agreement';
$sql .= ' WHERE entity = '.((int) $conf->entity).' AND fk_commande = '.((int) $object->id);
$sql .= ' ORDER BY date_contract DESC, rowid DESC';
$resql = $db->query($sql);
if (!$resql) {
	dol_print_error($db);
} else {
	print '<div class="div-table-responsive-no-min">';
	print '<table class="noborder centpercent">';
	print '<tr class="liste_titre">';
	print '<td>'.$langs->trans('Ref').'</td>';
	print '<td class="center">'.$langs->trans('ContractDate').'</td>';
	print '<td class="right">'.$langs->trans('ContractAmountHT').'</td>';
	print '<td class="center">'.$langs->trans('LastVersion').'</td>';
	print '<td class="right">'.$langs->trans('Status').'</td>';
	print '</tr>';
	$count = 0;
	while ($row = $db->fetch_object($resql)) {
		$agreement = new Agreement($db);
		if ($agreement->fetch((int) $row->rowid) <= 0) {
			continue;
		}
		$count++;
		print '<tr class="oddeven">';
		print '<td>'.$agreement->getNomUrl(1).'</td>';
		print '<td class="center">'.dol_print_date($db->jdate($agreement->date_contract), 'day').'</td>';
		print '<td class="right">'.price($agreement->amount_ht).' '.dol_escape_htmltag($agreement->currency_code).'</td>';
		print '<td class="center">'.($agreement->last_version > 0 ? 'v'.((int) $agreement->last_version) : '').'</td>';
		print '<td class="right">'.$agreement->getLibStatut(3).'</td>';
		print '</tr>';
	}
	if ($count === 0) {
		print '<tr class="oddeven"><td colspan="5" class="opacitymedium">'.$langs->trans('NoAgreements').'</td></tr>';
	}
	print '</table></div>';
	$db->free($resql);
}

print dol_get_fiche_end();
llxFooter();
$db->close();
