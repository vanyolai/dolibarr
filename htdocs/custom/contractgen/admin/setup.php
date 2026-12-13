<?php
/* Copyright (C) 2026 Krisztian Vanyolai
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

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
if (!$res && file_exists("../../../main.inc.php")) {
	$res = @include "../../../main.inc.php";
}
if (!$res && file_exists("../../../../main.inc.php")) {
	$res = @include "../../../../main.inc.php";
}
if (!$res) {
	die("Include of main fails");
}

require_once DOL_DOCUMENT_ROOT.'/core/lib/admin.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/lib/files.lib.php';
require_once DOL_DOCUMENT_ROOT.'/core/class/html.formsetup.class.php';
dol_include_once('/contractgen/class/agreementgenerator.class.php');
dol_include_once('/contractgen/class/collaboraclient.class.php');
dol_include_once('/contractgen/class/paperlessarchiver.class.php');

$langs->loadLangs(array('admin', 'contractgen@contractgen'));

if (!$user->admin) {
	accessforbidden();
}

$action = GETPOST('action', 'aZ09');
$backtopage = GETPOST('backtopage', 'alpha');
$selfUrl = dol_buildpath('/contractgen/admin/setup.php', 1);

$templates = AgreementGenerator::listTemplates();
$templateOptions = array();
foreach (array_keys($templates) as $name) {
	$templateOptions[$name] = $name;
}

$formSetup = new FormSetup($db);

$item = $formSetup->newItem('ContractGenSectionCollabora');
$item->setAsTitle();

$item = $formSetup->newItem('CONTRACTGEN_COLLABORA_URL');
$item->fieldAttr['placeholder'] = 'https://collabora.example.com';
$item->cssClass = 'minwidth500';
$item->helpText = $langs->trans('CONTRACTGEN_COLLABORA_URL_HELP');

$item = $formSetup->newItem('CONTRACTGEN_COLLABORA_TIMEOUT');
$item->setAsNumber(5, 600, 1);

$item = $formSetup->newItem('CONTRACTGEN_COLLABORA_INSECURE');
$item->setAsYesNo();
$item->helpText = $langs->trans('CONTRACTGEN_COLLABORA_INSECURE_HELP');

$item = $formSetup->newItem('CONTRACTGEN_KEEP_ODT');
$item->setAsYesNo();
$item->helpText = $langs->trans('CONTRACTGEN_KEEP_ODT_HELP');

$item = $formSetup->newItem('ContractGenSectionPaperless');
$item->setAsTitle();

$item = $formSetup->newItem('CONTRACTGEN_PAPERLESS_ENABLED');
$item->setAsYesNo();
$item->helpText = $langs->trans('CONTRACTGEN_PAPERLESS_ENABLED_HELP');

$item = $formSetup->newItem('CONTRACTGEN_PAPERLESS_TAG');
$item->cssClass = 'minwidth300';
$item->helpText = $langs->trans('CONTRACTGEN_PAPERLESS_TAG_HELP');

$item = $formSetup->newItem('ContractGenSectionContent');
$item->setAsTitle();

if (!empty($templateOptions)) {
	$item = $formSetup->newItem('CONTRACTGEN_DEFAULT_TEMPLATE');
	$item->setAsSelect($templateOptions);
}

$item = $formSetup->newItem('CONTRACTGEN_REGNO_FIELD');
$regnoOptions = array();
for ($i = 1; $i <= 6; $i++) {
	$regnoOptions['idprof'.$i] = $langs->transcountry('ProfId'.$i, $mysoc->country_code).' (idprof'.$i.')';
}
$item->setAsSelect($regnoOptions);
$item->helpText = $langs->trans('CONTRACTGEN_REGNO_FIELD_HELP');

if (isModEnabled('bank')) {
	$item = $formSetup->newItem('CONTRACTGEN_BANK_ACCOUNT');
	$item->setAsSelectBankAccount();
	$item->helpText = $langs->trans('CONTRACTGEN_BANK_ACCOUNT_HELP');
}

$item = $formSetup->newItem('CONTRACTGEN_PAYMENT_DAYS');
$item->setAsNumber(0, 365, 1);

foreach (array('CONTRACTGEN_DEFAULT_CONTRACTOR_DUTIES', 'CONTRACTGEN_DEFAULT_CUSTOMER_DUTIES', 'CONTRACTGEN_DEFAULT_COMPLETION_TERMS', 'CONTRACTGEN_DEFAULT_OTHER_TERMS') as $key) {
	$item = $formSetup->newItem($key);
	$item->setAsTextarea();
	$item->helpText = $langs->trans('OnePerLineHelp');
}

include DOL_DOCUMENT_ROOT.'/core/actions_setmoduleoptions.inc.php';

// Collabora connection test: converts the default template.
if ($action === 'testcollabora') {
	$client = new CollaboraClient(getDolGlobalString('CONTRACTGEN_COLLABORA_URL'), getDolGlobalInt('CONTRACTGEN_COLLABORA_TIMEOUT', 60), !getDolGlobalInt('CONTRACTGEN_COLLABORA_INSECURE'));
	$source = AgreementGenerator::resolveTemplate('');
	$tmpDir = !empty($conf->contractgen->dir_temp) ? $conf->contractgen->dir_temp : DOL_DATA_ROOT.'/contractgen/temp';
	dol_mkdir($tmpDir);
	$target = $tmpDir.'/collabora_test_'.dol_now().'.pdf';
	if ($source === '') {
		setEventMessages($langs->trans('ContractGenNoTemplate'), null, 'errors');
	} elseif ($client->convertToPdf($source, $target)) {
		setEventMessages($langs->trans('ContractGenCollaboraTestOk', dol_print_size(filesize($target))), null, 'mesgs');
	} else {
		setEventMessages($langs->trans('ContractGenCollaboraTestFailed', $client->error), null, 'errors');
	}
	if (is_file($target)) {
		dol_delete_file($target, 0, 0, 0, null, false, 0);
	}
	header('Location: '.$selfUrl);
	exit;
}

// Template upload (ODT only) into the editable template directory.
if ($action === 'uploadtemplate' && !empty($_FILES['templatefile']['name'])) {
	$name = dol_sanitizeFileName((string) $_FILES['templatefile']['name']);
	if (!preg_match('/\.odt$/i', $name)) {
		setEventMessages($langs->trans('ContractGenTemplateMustBeOdt'), null, 'errors');
	} else {
		$dir = AgreementGenerator::getTemplateDir();
		dol_mkdir($dir);
		$result = dol_move_uploaded_file($_FILES['templatefile']['tmp_name'], $dir.'/'.$name, 1, 0, $_FILES['templatefile']['error']);
		if ($result > 0) {
			setEventMessages($langs->trans('FileTransferComplete'), null, 'mesgs');
		} else {
			setEventMessages($langs->trans('ErrorFileNotUploaded'), null, 'errors');
		}
	}
	header('Location: '.$selfUrl);
	exit;
}

if ($action === 'deletetemplate') {
	$name = basename(GETPOST('file', 'alphanohtml'));
	$path = AgreementGenerator::getTemplateDir().'/'.$name;
	if ($name !== '' && is_file($path)) {
		dol_delete_file($path, 0, 0, 0, null, false, 0);
		setEventMessages($langs->trans('FileWasRemoved', $name), null, 'mesgs');
	}
	header('Location: '.$selfUrl);
	exit;
}

$title = $langs->trans('ContractGenSetup');
llxHeader('', $title, '', '', 0, 0, '', '', '', 'mod-contractgen page-admin');

$linkback = '<a href="'.($backtopage ? $backtopage : DOL_URL_ROOT.'/admin/modules.php?restore_lastsearch_values=1').'">'.img_picto($langs->trans('BackToModuleList'), 'back', 'class="pictofixedwidth"').'<span class="hideonsmartphone">'.$langs->trans('BackToModuleList').'</span></a>';
print load_fiche_titre($title, $linkback, 'title_setup');

print '<div class="opacitymedium">'.$langs->trans('ContractGenSetupIntro').'</div><br>';

if (!ContractGenPaperlessArchiver::isAvailable()) {
	print '<div class="warning">'.$langs->trans('ContractGenPaperlessUnavailable').'</div>';
}

print $formSetup->generateOutput(true);

print '<div class="tabsAction">';
print dolGetButtonAction('', $langs->trans('ContractGenTestCollabora'), 'default', $selfUrl.'?action=testcollabora&token='.newToken(), '', getDolGlobalString('CONTRACTGEN_COLLABORA_URL') !== '');
print '</div>';

// Templates
print load_fiche_titre($langs->trans('ContractTemplates'), '', '');
print '<div class="opacitymedium">'.$langs->trans('ContractTemplatesHelp', dol_escape_htmltag(AgreementGenerator::getTemplateDir())).'</div><br>';
print '<table class="noborder centpercent">';
print '<tr class="liste_titre"><td>'.$langs->trans('File').'</td><td>'.$langs->trans('Location').'</td><td class="right"></td></tr>';
$editableDir = AgreementGenerator::getTemplateDir();
foreach ($templates as $name => $path) {
	$editable = (dirname($path) === $editableDir);
	print '<tr class="oddeven"><td>'.img_mime($name, '', 'pictofixedwidth');
	if ($editable) {
		$rel = 'contractgen/'.$name;
		print '<a href="'.DOL_URL_ROOT.'/document.php?modulepart=doctemplates&file='.urlencode($rel).'">'.dol_escape_htmltag($name).'</a>';
	} else {
		print dol_escape_htmltag($name);
	}
	print '</td><td>'.($editable ? $langs->trans('ContractGenTemplateEditable') : $langs->trans('ContractGenTemplateBundled')).'</td><td class="right">';
	if ($editable) {
		print '<a class="reposition" href="'.$selfUrl.'?action=deletetemplate&file='.urlencode($name).'&token='.newToken().'">'.img_delete().'</a>';
	}
	print '</td></tr>';
}
print '</table><br>';

print '<form method="post" enctype="multipart/form-data" action="'.$selfUrl.'">';
print '<input type="hidden" name="token" value="'.newToken().'">';
print '<input type="hidden" name="action" value="uploadtemplate">';
print '<input type="file" name="templatefile" accept=".odt"> ';
print '<input type="submit" class="button smallpaddingimp" value="'.$langs->trans('Upload').'">';
print '</form><br>';

print '<div class="info">'.$langs->trans('ContractGenVariablesHelp').'</div>';

llxFooter();
$db->close();
