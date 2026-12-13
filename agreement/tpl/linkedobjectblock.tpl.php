<?php
/* Copyright (C) 2026 Krisztian Vanyolai */

if (empty($conf) || !is_object($conf)) {
	print "Error, template page can't be called as URL";
	exit(1);
}

global $linkedObjectBlock, $noMoreLinkedObjectBlockAfter, $user, $db;

$langs->load('contractgen@contractgen');

$linkedObjectBlock = dol_sort_array($linkedObjectBlock, 'date_contract,ref', 'desc', 0, 0, 1);

$ilink = 0;
foreach ($linkedObjectBlock as $key => $objectlink) {
	$ilink++;
	$trclass = 'oddeven';
	if ($ilink == count($linkedObjectBlock) && empty($noMoreLinkedObjectBlockAfter) && count($linkedObjectBlock) <= 1) {
		$trclass .= ' liste_sub_total';
	}

	print '<tr class="'.$trclass.'" data-element="'.$objectlink->element.'" data-id="'.((int) $objectlink->id).'">';
	print '<td class="linkedcol-element tdoverflowmax100">'.$langs->trans('Agreement').'</td>';
	print '<td class="linkedcol-name tdoverflowmax150">'.$objectlink->getNomUrl(1).'</td>';
	$thirdRef = !empty($objectlink->ref_customer) ? $objectlink->ref_customer : $objectlink->order_ref;
	print '<td class="linkedcol-ref tdoverflowmax150" title="'.dol_escape_htmltag($thirdRef).'">'.dol_escape_htmltag($thirdRef).'</td>';
	$date = !empty($objectlink->date_contract) ? $db->jdate($objectlink->date_contract) : 0;
	print '<td class="linkedcol-date center">'.dol_print_date($date, 'day').'</td>';
	print '<td class="linkedcol-amount right nowraponall">';
	if ((int) $objectlink->status === $objectlink::STATUS_CANCELED) {
		print '<strike>'.price($objectlink->amount_ht).' '.dol_escape_htmltag($objectlink->currency_code).'</strike>';
	} else {
		print price($objectlink->amount_ht).' '.dol_escape_htmltag($objectlink->currency_code);
	}
	print '</td>';
	print '<td class="linkedcol-statut right">'.$objectlink->getLibStatut(3).'</td>';
	print '<td class="linkedcol-action right"></td>';
	print '</tr>';
}
