<?php

require_once DOL_DOCUMENT_ROOT.'/core/triggers/dolibarrtriggers.class.php';
require_once __DIR__.'/../../class/rexelsyncstock.class.php';

/**
 * Optional warning after a native supplier line is written. Never changes the line.
 */
class InterfaceRexelSyncTriggers extends DolibarrTriggers
{
	/**
	 * @param string $action Native trigger code
	 * @param CommonObject $object Updated line
	 * @return int Neutral even when stock is unknown or insufficient
	 */
	public function runTrigger($action, $object, User $user, Translate $langs, Conf $conf)
	{
		if (!in_array($action, array('LINEORDER_SUPPLIER_CREATE', 'LINEORDER_SUPPLIER_MODIFY', 'LINESUPPLIER_PROPOSAL_INSERT', 'LINESUPPLIER_PROPOSAL_MODIFY'), true)
			|| ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isModEnabled('rexelsync')
			|| !$user->hasRight('rexelsync', 'sync', 'read') || !$object instanceof CommonObjectLine
			|| (int) $object->fk_product <= 0 || !isset($object->qty) || (float) $object->qty <= 0) {
			return 0;
		}

		$requestAction = GETPOST('action', 'aZ09', 2);
		$add = $action === 'LINEORDER_SUPPLIER_CREATE' || $action === 'LINESUPPLIER_PROPOSAL_INSERT';
		if (($add && (!GETPOSTISSET('addline') || $requestAction !== 'addline'))
			|| (!$add && ($requestAction !== 'updateline' || GETPOSTINT('lineid') !== (int) $object->id))) {
			return 0;
		}

		$path = $_SERVER['SCRIPT_NAME'] ?? '';
		if ($object instanceof CommandeFournisseurLigne && str_ends_with($path, '/fourn/commande/card.php')
			&& ($user->hasRight('fournisseur', 'commande', 'creer') || $user->hasRight('supplier_order', 'creer'))) {
			$table = 'commande_fournisseur';
			$parentId = (int) $object->fk_commande;
		} elseif ($object instanceof SupplierProposalLine && str_ends_with($path, '/supplier_proposal/card.php')
			&& $user->hasRight('supplier_proposal', 'creer')) {
			$table = 'supplier_proposal';
			$parentId = (int) $object->fk_supplier_proposal;
		} else {
			return 0;
		}

		$supplierId = getDolGlobalInt('REXELSYNC_SUPPLIER_ID');
		if ($parentId <= 0 || $parentId !== GETPOSTINT('id') || $supplierId <= 0) {
			return 0;
		}
		$sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$table." WHERE rowid = ".$parentId;
		$sql .= " AND entity = ".((int) $conf->entity)." AND fk_soc = ".$supplierId." AND fk_statut = 0";
		$resql = $this->db->query($sql);
		if (!$resql) {
			return 0;
		}
		$allowed = (bool) $this->db->fetch_object($resql);
		$this->db->free($resql);
		if (!$allowed) {
			return 0;
		}

		$stock = RexelSyncStock::readLine($this->db, $supplierId, $object);
		$total = RexelSyncStock::comparableTotal($stock);
		$qty = (float) $object->qty;
		if ($total !== null && $qty <= $total) {
			return 0;
		}
		$langs->load('rexelsync@rexelsync');
		$message = $total === null ? $langs->trans('RexelSyncStockAvailabilityUnknown')
			: $langs->trans('RexelSyncStockShortage', price($qty, 0, $langs, 0, 0), price($total, 0, $langs, 0, 0), price($qty - $total, 0, $langs, 0, 0));
		if ($stock['date'] > 0) {
			$message .= ' '.$langs->trans('RexelSyncStockFreshness', dol_print_date($stock['date'], 'dayhour', 'tzuser', $langs));
		}
		static $warned = array();
		$warningKey = $table.':'.$parentId.':'.((int) $object->id);
		if (!isset($warned[$warningKey])) {
			$warned[$warningKey] = true;
			setEventMessages($message, null, 'warnings');
		}
		return 0;
	}
}
