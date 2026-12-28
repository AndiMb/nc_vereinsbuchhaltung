<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Zusatzfeld der Mitglieder (#320), vom Verein selbst festgelegt. Die Werte
 * stehen am Mitglied ({@see Member::customFieldValues()}).
 *
 * Auswahlmöglichkeiten tragen eine eigene ID, und das Mitglied speichert nur
 * diese: eine umbenannte Auswahl gilt sofort bei allen Mitgliedern.
 *
 * @method string getName()
 * @method void setName(string $name)
 * @method string getType()
 * @method void setType(string $type)
 * @method string|null getOptions()
 * @method void setOptions(?string $options)
 * @method int getShowInList()
 * @method void setShowInList(int $showInList)
 * @method int getMandatory()
 * @method void setMandatory(int $mandatory)
 * @method int getShowInStats()
 * @method void setShowInStats(int $showInStats)
 * @method string|null getSection()
 * @method void setSection(?string $section)
 * @method int getSortOrder()
 * @method void setSortOrder(int $sortOrder)
 */
class MemberField extends Entity implements \JsonSerializable {
	public const TYPE_TEXT = 'text';
	public const TYPE_TEXTAREA = 'textarea';
	public const TYPE_NUMBER = 'number';
	public const TYPE_DATE = 'date';
	public const TYPE_BOOLEAN = 'boolean';
	public const TYPE_SELECT = 'select';
	public const TYPE_MULTISELECT = 'multiselect';
	public const TYPES = [
		self::TYPE_TEXT, self::TYPE_TEXTAREA, self::TYPE_NUMBER, self::TYPE_DATE,
		self::TYPE_BOOLEAN, self::TYPE_SELECT, self::TYPE_MULTISELECT,
	];

	protected $name;
	protected $type;
	protected $options;
	protected $showInList = 0;
	/** Pflichtfeld: ohne Angabe lassen sich die Stammdaten eines Mitglieds nicht speichern. */
	protected $mandatory = 0;
	protected $showInStats = 0;
	/** Überschrift in der Akte; null = „Weitere Angaben“ */
	protected $section;
	protected $sortOrder = 0;

	public function __construct() {
		$this->addType('showInList', 'integer');
		$this->addType('mandatory', 'integer');
		$this->addType('showInStats', 'integer');
		$this->addType('sortOrder', 'integer');
	}

	public function hasOptions(): bool {
		return in_array($this->type, [self::TYPE_SELECT, self::TYPE_MULTISELECT], true);
	}

	/** Nur feste Werte lassen sich auszählen. */
	public function isCountable(): bool {
		return $this->hasOptions() || $this->type === self::TYPE_BOOLEAN;
	}

	/** @return array<int, string> Options-ID => Beschriftung, in der festgelegten Reihenfolge */
	public function optionLabels(): array {
		$labels = [];
		foreach (json_decode((string)$this->options, true) ?: [] as $option) {
			$labels[(int)$option['id']] = (string)$option['label'];
		}
		return $labels;
	}

	/** @param array<int, string> $labels Options-ID => Beschriftung */
	public function setOptionLabels(array $labels): void {
		$options = [];
		foreach ($labels as $id => $label) {
			$options[] = ['id' => $id, 'label' => $label];
		}
		$this->setOptions($options === [] ? null : json_encode($options, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
	}

	public function jsonSerialize(): array {
		return [
			'id' => (int)$this->id,
			'name' => $this->name,
			'type' => $this->type,
			'options' => json_decode((string)$this->options, true) ?: [],
			'showInList' => (int)$this->showInList === 1,
			'mandatory' => (int)$this->mandatory === 1,
			'showInStats' => (int)$this->showInStats === 1,
			'section' => $this->section,
			'sortOrder' => (int)$this->sortOrder,
		];
	}
}
