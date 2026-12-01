<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Buchungsdimension (#354): eine Achse, nach der Beträge einer Buchungszeile
 * verteilt werden – klassisch die Kostenstellen, daneben etwa Kostenträger.
 *
 * Die Standarddimension (`is_default`) trägt zunächst keinen Namen
 * (`name`/`singular` NULL); die Anzeige fällt dann auf „Kostenstellen“ zurück.
 *
 * @method string getUserId()
 * @method void setUserId(string $userId)
 * @method string|null getName()
 * @method void setName(?string $name)
 * @method string|null getSingular()
 * @method void setSingular(?string $singular)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 * @method void setActive(bool $active)
 * @method void setIsDefault(bool $isDefault)
 */
class Dimension extends Entity implements \JsonSerializable {
	protected $userId;
	protected $name;
	protected $singular;
	protected $sortOrder = 0;
	protected $active = true;
	protected $isDefault = false;

	public function __construct() {
		$this->addType('sortOrder', 'integer');
		$this->addType('active', 'boolean');
		$this->addType('isDefault', 'boolean');
	}

	/** Eine neue, unbenannte Standarddimension („Kostenstellen“) für den Bestand. */
	public static function unnamedDefault(string $userId): self {
		$dimension = new self();
		$dimension->setUserId($userId);
		$dimension->setName(null);
		$dimension->setSingular(null);
		$dimension->setSortOrder(0);
		$dimension->setActive(true);
		$dimension->setIsDefault(true);
		return $dimension;
	}

	public function getId(): int {
		return (int)$this->id;
	}

	public function isActive(): bool {
		return (bool)$this->active;
	}

	public function isDefault(): bool {
		return (bool)$this->isDefault;
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->getId(),
			'name' => $this->name,
			'singular' => $this->singular,
			'sortOrder' => (int)$this->sortOrder,
			'active' => $this->isActive(),
			'isDefault' => $this->isDefault(),
		];
	}
}
