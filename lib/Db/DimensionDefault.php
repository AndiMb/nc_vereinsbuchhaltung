<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Vorgabe je Dimension (#354): ein Wert, den ein Träger (Regel, Regelteil,
 * Rechnungsposition, Beitragsgruppe) vorbelegt. Je Träger und Dimension
 * höchstens einer; das prüft der Dienst, nicht die Tabelle.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string getOwnerType()
 * @method void setOwnerType(string $ownerType)
 * @method int getOwnerId()
 * @method void setOwnerId(int $ownerId)
 * @method int getValueId()
 * @method void setValueId(int $valueId)
 */
class DimensionDefault extends Entity {
	protected $userId;
	protected $ownerType;
	protected $ownerId;
	protected $valueId;

	public function __construct() {
		$this->addType('ownerId', 'integer');
		$this->addType('valueId', 'integer');
	}
}
