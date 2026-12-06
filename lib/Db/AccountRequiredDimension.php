<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Pflicht je Dimension (#354): das Konto verlangt in dieser Dimension eine
 * Zuordnung, wenn eine Buchungszeile darauf läuft.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method int getAccountId()
 * @method void setAccountId(int $accountId)
 * @method int getDimensionId()
 * @method void setDimensionId(int $dimensionId)
 */
class AccountRequiredDimension extends Entity {
	protected $userId;
	protected $accountId;
	protected $dimensionId;

	public function __construct() {
		$this->addType('accountId', 'integer');
		$this->addType('dimensionId', 'integer');
	}
}
