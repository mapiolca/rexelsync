<?php
/* Copyright (C) 2026 RexelSync contributors
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';
require_once __DIR__.'/rexelsyncstock.class.php';
require_once __DIR__.'/rexelsynccompatibility.class.php';

/**
 * RexelSync hooks.
 */
class ActionsRexelSync extends CommonHookActions
{
	/** @var DoliDB */
	public $db;

	/** @var string|null */
	public $resprints = '';

	/**
	 * Constructor.
	 *
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Add supplier stock badge on supplier proposal/order lines.
	 *
	 * @param array<string,mixed> $parameters Hook parameters
	 * @param CommonObject        $object Object
	 * @param string              $action Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int
	 */
	public function objectLineView_ProductSupplier($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		$this->resprints = '';
		$langs->load('rexelsync@rexelsync');

		if (!isModEnabled('rexelsync') || !RexelSyncCompatibility::isFeatureAvailable('stock_line_tooltip')
			|| !$user->hasRight('rexelsync', 'sync', 'read') || !$this->isRexelSupplierObject($object)) {
			return 0;
		}

		$line = !empty($parameters['line']) ? $parameters['line'] : null;
		if ((!$line instanceof CommandeFournisseurLigne && !$line instanceof SupplierProposalLine) || empty($line->fk_product)) {
			return 0;
		}

		$stock = RexelSyncStock::readLine($this->db, getDolGlobalInt('REXELSYNC_SUPPLIER_ID'), $line);
		$label = $stock['total'] !== null ? price($stock['total'], 0, '', 0, 0) : $langs->trans('RexelSyncStockUnknown');
		$css = RexelSyncStock::comparableTotal($stock) === null ? 'badge-status0' : ($stock['total'] > 0 ? 'badge-status4' : 'badge-status8');
		$title = RexelSyncStock::tooltip($stock, $langs);

		$this->resprints .= '<div class="clearboth rexelsync-line-stock">';
		$this->resprints .= '<span class="opacitymedium">'.$langs->trans('RexelSyncSupplierStock').' : </span>';
		$this->resprints .= '<span class="badge '.$css.'" title="'.dol_escape_htmltag($title).'">'.$label.'</span>';
		$this->resprints .= '</div>';

		return 0;
	}

	/**
	 * Decorate the existing tariff extrafield cell; do not add a competing stock column.
	 * @param array<string,mixed> $parameters Native extrafield output context
	 */
	public function showOutputExtraField($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		$this->resprints = '';
		$tariff = $parameters['object'] ?? null;
		$supplierId = getDolGlobalInt('REXELSYNC_SUPPLIER_ID');
		if (!$this->isContext($parameters, 'pricesuppliercard') || !isModEnabled('rexelsync') || !RexelSyncCompatibility::isFeatureAvailable('stock_tariff_tooltip')
			|| ($parameters['key'] ?? '') !== 'supplier_stock' || ($parameters['extrafieldsobjectkey'] ?? '') !== 'product_fournisseur_price'
			|| !$user->hasRight('rexelsync', 'sync', 'read') || !$tariff instanceof ProductFournisseur
			|| $supplierId <= 0 || (int) $tariff->fourn_id !== $supplierId || (int) $tariff->product_fourn_price_id <= 0) {
			return 0;
		}

		$langs->load('rexelsync@rexelsync');
		$stock = RexelSyncStock::read($this->db, $supplierId, (int) $tariff->product_fourn_price_id);
		$label = $stock['total'] === null ? $langs->transnoentities('RexelSyncStockUnknown') : price($stock['total'], 0, $langs, 0, 0);
		$this->resprints = '<span title="'.dol_escape_htmltag(RexelSyncStock::tooltip($stock, $langs)).'">'.dol_escape_htmltag($label).'</span>';
		return 1;
	}

	/**
	 * Read-only stock preview on the native card after its access checks.
	 * @param array<string,mixed> $parameters Hook parameters
	 */
	public function doActions($parameters, &$object, &$action, $hookmanager)
	{
		global $langs, $user;

		if (!GETPOSTISSET('rexelsync_stock_preview') || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'
			|| !$this->isContext($parameters, array('ordersuppliercard', 'supplier_proposalcard'))) {
			return 0;
		}
		$allowed = isModEnabled('rexelsync') && $user->hasRight('rexelsync', 'sync', 'read')
			&& $this->isRexelSupplierObject($object) && (int) $object->status === 0;
		if (!$allowed) {
			http_response_code(403);
			exit;
		}
		$canEdit = $object->element === 'supplier_proposal' ? $user->hasRight('supplier_proposal', 'creer')
			: ($user->hasRight('fournisseur', 'commande', 'creer') || $user->hasRight('supplier_order', 'creer'));
		if (!$canEdit) {
			http_response_code(403);
			exit;
		}

		$langs->load('rexelsync@rexelsync');
		$stock = RexelSyncStock::read($this->db, getDolGlobalInt('REXELSYNC_SUPPLIER_ID'), GETPOSTINT('rexelsync_stock_preview'));
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo json_encode($this->stockPreviewData($stock, $langs));
		exit;
	}

	/** @param array<string,mixed> $parameters Hook parameters */
	public function formAddObjectLine($parameters, &$object, &$action, $hookmanager)
	{
		$marker = $this->stockPreviewMarker($object);
		if ($marker !== '') {
			print '<tr hidden class="rexelsync-stock-preview-row"><td colspan="100">'.$marker.'</td></tr>';
		}
		return 0;
	}

	/** @param array<string,mixed> $parameters Hook parameters */
	public function formEditProductOptions($parameters, &$object, &$action, $hookmanager)
	{
		$line = $parameters['line'] ?? null;
		if (($line instanceof CommandeFournisseurLigne || $line instanceof SupplierProposalLine) && !empty($line->fk_product)) {
			print $this->stockPreviewMarker($object, $line);
		}
		return 0;
	}

	private function stockPreviewMarker($object, CommandeFournisseurLigne|SupplierProposalLine|null $line = null): string
	{
		global $conf, $user, $langs;

		if (empty($conf->use_javascript_ajax) || !isModEnabled('rexelsync') || !$user->hasRight('rexelsync', 'sync', 'read')
			|| !$this->isRexelSupplierObject($object)) {
			return '';
		}
		$langs->load('rexelsync@rexelsync');
		$stock = $line ? RexelSyncStock::readLine($this->db, getDolGlobalInt('REXELSYNC_SUPPLIER_ID'), $line) : null;
		$initial = $stock === null ? array() : $this->stockPreviewData($stock, $langs);
		return '<div hidden role="status" class="warning rexelsync-stock-preview" data-edit="'.($line ? '1' : '0').'"'
			.' data-initial="'.dol_escape_htmltag((string) json_encode($initial)).'"'
			.' data-unknown="'.dol_escape_htmltag($langs->transnoentities('RexelSyncStockAvailabilityUnknown')).'"'
			.' data-shortage="'.dol_escape_htmltag($langs->transnoentities('RexelSyncStockShortage', '{qty}', '{total}', '{delta}')).'"></div>';
	}

	/**
	 * @param array{total:?float,branch:?float,clr:?float,service:?float,date:int} $stock
	 * @return array{total:?float,detail:string,date:string}
	 */
	private function stockPreviewData(array $stock, Translate $langs): array
	{
		return array(
			'total' => RexelSyncStock::comparableTotal($stock),
			'detail' => RexelSyncStock::tooltip($stock, $langs),
			'date' => $stock['date'] > 0 ? $langs->transnoentities('RexelSyncStockFreshness', dol_print_date($stock['date'], 'dayhour', 'tzuser', $langs)) : '',
		);
	}

	/**
	 * Check if current object is a Rexel supplier proposal/order.
	 *
	 * @param CommonObject $object Object
	 * @return bool
	 */
	private function isRexelSupplierObject($object)
	{
		global $conf;

		if (!$object instanceof CommonObject || (int) $object->id <= 0 || (int) $object->entity !== (int) $conf->entity) {
			return false;
		}

		$allowed = array('supplier_proposal', 'order_supplier', 'commande_fournisseur');
		if (empty($object->element) || !in_array($object->element, $allowed, true)) {
			return false;
		}

		$supplierId = (int) getDolGlobalInt('REXELSYNC_SUPPLIER_ID');
		if ($supplierId <= 0) {
			return false;
		}

		$objectSupplierId = 0;
		if (!empty($object->socid)) {
			$objectSupplierId = (int) $object->socid;
		} elseif (!empty($object->thirdparty) && !empty($object->thirdparty->id)) {
			$objectSupplierId = (int) $object->thirdparty->id;
		}

		return $objectSupplierId === $supplierId;
	}

}
