<?php

/**
 * Cached stock on a native supplier tariff. Quantities are in Rexel sales units.
 */
class RexelSyncStock
{
	const COMPONENTS = array(
		'availableBranchStock' => 'rexelsync_branch_stock',
		'availableCLRStock' => 'rexelsync_clr_stock',
		'availableServiceCenterStock' => 'rexelsync_service_stock',
	);
	const DATE_FIELD = 'rexelsync_stock_date';

	/**
	 * @return array{total:?float,branch:?float,clr:?float,service:?float,date:int}
	 */
	public static function read(DoliDB $db, int $supplierId, int $priceId = 0, int $productId = 0, string $reference = ''): array
	{
		$stock = array('total' => null, 'branch' => null, 'clr' => null, 'service' => null, 'date' => 0);
		if ($supplierId <= 0 || ($priceId <= 0 && ($productId <= 0 || $reference === ''))) {
			return $stock;
		}

		$details = self::hasDetails($db);
		$sql = "SELECT ef.supplier_stock".($details ? ", ef.rexelsync_branch_stock, ef.rexelsync_clr_stock, ef.rexelsync_service_stock, ef.rexelsync_stock_date" : "");
		$sql .= " FROM ".MAIN_DB_PREFIX."product_fournisseur_price AS pfp";
		$sql .= " LEFT JOIN ".MAIN_DB_PREFIX."product_fournisseur_price_extrafields AS ef ON ef.fk_object = pfp.rowid";
		$sql .= " WHERE pfp.fk_soc = ".$supplierId;
		$sql .= " AND pfp.entity IN (".$db->sanitize(getEntity('productsupplierprice')).")";
		if ($priceId > 0) {
			$sql .= " AND pfp.rowid = ".$priceId;
		}
		if ($productId > 0) {
			$sql .= " AND pfp.fk_product = ".$productId;
		}
		if ($reference !== '') {
			$sql .= " AND pfp.ref_fourn = '".$db->escape($reference)."'";
		}
		if ($priceId <= 0) {
			$sql .= " ORDER BY ".($details ? "ef.rexelsync_stock_date DESC, " : "")."pfp.quantity ASC, pfp.rowid ASC";
		}
		$resql = $db->query($sql.$db->plimit(1));
		if (!$resql) {
			return $stock;
		}
		$row = $db->fetch_object($resql);
		$db->free($resql);
		if (!is_object($row)) {
			return $stock;
		}

		$stock['total'] = $row->supplier_stock === null ? null : (float) $row->supplier_stock;
		if ($details) {
			$stock['branch'] = $row->rexelsync_branch_stock === null ? null : (float) $row->rexelsync_branch_stock;
			$stock['clr'] = $row->rexelsync_clr_stock === null ? null : (float) $row->rexelsync_clr_stock;
			$stock['service'] = $row->rexelsync_service_stock === null ? null : (float) $row->rexelsync_service_stock;
			$stock['date'] = (int) $db->jdate($row->rexelsync_stock_date);
		}
		return $stock;
	}

	/**
	 * Check additive schema before touching columns on an instance awaiting activation.
	 */
	public static function hasDetails(DoliDB $db): bool
	{
		global $conf;
		static $checked = array();

		$key = spl_object_id($db).':'.((int) $conf->entity);
		if (isset($checked[$key])) {
			return $checked[$key];
		}
		require_once DOL_DOCUMENT_ROOT.'/core/class/extrafields.class.php';
		$extrafields = new ExtraFields($db);
		$fields = $extrafields->fetch_name_optionals_label('product_fournisseur_price');
		if (!is_array($fields) || !isset($fields[self::DATE_FIELD])) {
			return $checked[$key] = false;
		}
		foreach (self::COMPONENTS as $field) {
			if (!isset($fields[$field])) {
				return $checked[$key] = false;
			}
		}
		return $checked[$key] = true;
	}

	/**
	 * Read a document line without using another supplier's tariff or guessing a reference.
	 * @return array{total:?float,branch:?float,clr:?float,service:?float,date:int}
	 */
	public static function readLine(DoliDB $db, int $supplierId, CommandeFournisseurLigne|SupplierProposalLine $line): array
	{
		$reference = !empty($line->ref_supplier) ? (string) $line->ref_supplier : (string) ($line->ref_fourn ?? '');
		$priceId = (int) ($line->fk_fournprice ?? 0);
		$productId = (int) $line->fk_product;
		$stock = self::read($db, $supplierId, $priceId, $productId, $reference);
		if ($priceId > 0 && $stock['total'] === null && $reference !== '') {
			return self::read($db, $supplierId, 0, $productId, $reference);
		}
		return $stock;
	}

	/**
	 * @param array{total:?float,branch:?float,clr:?float,service:?float,date:int} $stock
	 */
	public static function comparableTotal(array $stock): ?float
	{
		return $stock['date'] > 0 && $stock['branch'] !== null && $stock['clr'] !== null && $stock['service'] !== null ? $stock['total'] : null;
	}

	/**
	 * @param array{total:?float,branch:?float,clr:?float,service:?float,date:int} $stock
	 */
	public static function tooltip(array $stock, Translate $langs): string
	{
		$qty = static function (?float $value) use ($langs): string {
			return $value === null ? $langs->transnoentities('RexelSyncStockUnknown') : price($value, 0, $langs, 0, 0);
		};
		return $langs->transnoentities('RexelSyncStockBreakdown', $qty($stock['branch']), $qty($stock['clr']), $qty($stock['service']),
			$stock['date'] > 0 ? dol_print_date($stock['date'], 'dayhour', 'tzuser', $langs) : $langs->transnoentities('RexelSyncStockUnknown'));
	}
}
