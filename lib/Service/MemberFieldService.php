<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberField;
use OCA\Vereinsbuchhaltung\Db\MemberFieldMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\Sepa\MemberCsvParser;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;

/**
 * Zusatzfelder der Mitglieder (#320): Felder festlegen und ihre Werte prüfen.
 *
 * Die Werte liegen als JSON an der Zeile des Mitglieds statt in einer eigenen
 * Tabelle: Löschen, Anonymisieren und die Sicherung erfassen sie damit von
 * selbst, und die Mitgliederliste braucht keine weitere Abfrage.
 *
 * Gespeicherte Form je Typ: Text und Zahl als Zeichenkette (Dezimalpunkt),
 * Datum JJJJ-MM-TT, Ja/Nein als bool, Auswahl als Options-ID, Mehrfachauswahl
 * als Liste von Options-IDs. „Keine Angabe“ steht nicht im JSON.
 */
class MemberFieldService {
	private const MAX_FIELDS = 50;
	private const MAX_OPTIONS = 100;
	private const MAX_NAME_LENGTH = 64;
	private const MAX_TEXT_LENGTH = 500;
	private const MAX_TEXTAREA_LENGTH = 5000;

	public function __construct(
		private MemberFieldMapper $mapper,
		private MemberMapper $members,
		private TransactionRunner $transaction,
		private AuditService $audit,
		private IL10N $l10n,
	) {
	}

	/** @return list<MemberField> */
	public function findAll(): array {
		return $this->mapper->findAll();
	}

	/**
	 * @return list<array<string, mixed>> die Felder samt Zahl der Mitglieder, bei denen sie
	 *                                    ausgefüllt sind (`usageCount`) bzw. als Pflichtfeld fehlen würden (`missingCount`)
	 */
	public function listWithUsage(): array {
		$usage = [];
		$filled = [];
		$obliged = 0;
		foreach ($this->members->findAll() as $member) {
			$isObliged = self::isObliged($member);
			$obliged += $isObliged ? 1 : 0;
			foreach (array_keys($member->customFieldValues()) as $fieldId) {
				$usage[$fieldId] = ($usage[$fieldId] ?? 0) + 1;
				$filled[$fieldId] = ($filled[$fieldId] ?? 0) + ($isObliged ? 1 : 0);
			}
		}
		return array_map(
			static fn (MemberField $field): array => $field->jsonSerialize() + [
				'usageCount' => $usage[(int)$field->getId()] ?? 0,
				'missingCount' => $obliged - ($filled[(int)$field->getId()] ?? 0),
			],
			$this->mapper->findAll(),
		);
	}

	/**
	 * @param array<mixed> $options Liste von {label}
	 * @throws \InvalidArgumentException bei ungültigen Eingaben
	 */
	public function create(string $name, string $type, array $options = [], bool $showInList = false, string $section = '', bool $mandatory = false, bool $showInStats = false): MemberField {
		$existing = $this->mapper->findAll();
		if (count($existing) >= self::MAX_FIELDS) {
			throw new \InvalidArgumentException($this->l10n->t('Mehr als %d Zusatzfelder sind nicht möglich.', [self::MAX_FIELDS]));
		}
		$field = new MemberField();
		$field->setName($this->normalizeName($name, null, $existing));
		$field->setType($this->requireType($type));
		$field->setOptionLabels($this->normalizeOptions($field, $options));
		$field->setShowInList($showInList ? 1 : 0);
		$this->applyRoles($field, $mandatory, $showInStats);
		$field->setSection($this->normalizeSection($section, null, $existing));
		$field->setSortOrder($existing === [] ? 0 : max(array_map(static fn (MemberField $f): int => (int)$f->getSortOrder(), $existing)) + 1);
		$field = $this->mapper->insert($field);
		$this->audit->log('Zusatzfeld angelegt', 'member_field', (int)$field->getId(), ['name' => $field->getName()]);
		return $field;
	}

	/**
	 * Der Typ lässt sich nur ändern, solange kein Mitglied einen Wert hat; eine
	 * Auswahlmöglichkeit nur entfernen, solange kein Mitglied sie trägt.
	 *
	 * @param array<mixed> $options Liste von {id?, label}; ohne `id` ist es eine neue Auswahlmöglichkeit
	 * @throws DoesNotExistException
	 * @throws \InvalidArgumentException bei ungültigen Eingaben
	 */
	public function update(int $id, string $name, string $type, array $options = [], bool $showInList = false, string $section = '', bool $mandatory = false, bool $showInStats = false): MemberField {
		return $this->transaction->run(function () use ($id, $name, $type, $options, $showInList, $section, $mandatory, $showInStats): MemberField {
			$field = $this->mapper->find($id);
			$before = $field->getName();
			$existing = $this->mapper->findAll();
			$field->setName($this->normalizeName($name, $id, $existing));
			$field->setSection($this->normalizeSection($section, $id, $existing));
			$values = $this->valuesOf($id);

			$typeChanged = $this->requireType($type) !== $field->getType();
			if ($typeChanged && $values !== []) {
				throw new \InvalidArgumentException($this->l10n->t('Der Typ lässt sich nicht mehr ändern: Das Feld ist schon bei Mitgliedern ausgefüllt.'));
			}
			$oldLabels = $field->optionLabels();
			$field->setType($type);
			$labels = $this->normalizeOptions($field, $options);
			if (!$typeChanged) {
				foreach (array_diff_key($oldLabels, $labels) as $optionId => $label) {
					$count = count(array_filter($values, static fn (mixed $value): bool => in_array($optionId, (array)$value, true)));
					if ($count > 0) {
						throw new \InvalidArgumentException($this->l10n->n(
							'„%1$s“ ist noch bei %n Mitglied ausgewählt und lässt sich deshalb nicht entfernen.',
							'„%1$s“ ist noch bei %n Mitgliedern ausgewählt und lässt sich deshalb nicht entfernen.',
							$count,
							[$label],
						));
					}
				}
			}
			$field->setOptionLabels($labels);
			$field->setShowInList($showInList ? 1 : 0);
			$this->applyRoles($field, $mandatory, $showInStats);
			$field = $this->mapper->update($field);
			$this->audit->log('Zusatzfeld geändert', 'member_field', $id, ['von' => $before, 'nach' => $field->getName()]);
			return $field;
		});
	}

	/** Ausgezählt werden nur feste Werte; bei anderen Typen bleibt der Schalter aus. */
	private function applyRoles(MemberField $field, bool $mandatory, bool $showInStats): void {
		$field->setMandatory($mandatory ? 1 : 0);
		$field->setShowInStats($showInStats && $field->isCountable() ? 1 : 0);
	}

	/**
	 * Neue Reihenfolge; Felder, die in der Liste fehlen, behalten ihre
	 * Reihenfolge und stehen dahinter.
	 *
	 * @param array<mixed> $ids
	 */
	public function reorder(array $ids): void {
		$this->transaction->run(function () use ($ids): void {
			$position = array_flip(array_values(array_unique(array_map(intval(...), $ids))));
			$fields = $this->mapper->findAll();
			usort($fields, static fn (MemberField $a, MemberField $b): int => ($position[(int)$a->getId()] ?? PHP_INT_MAX) <=> ($position[(int)$b->getId()] ?? PHP_INT_MAX));
			foreach ($fields as $index => $field) {
				if ((int)$field->getSortOrder() !== $index) {
					$field->setSortOrder($index);
					$this->mapper->update($field);
				}
			}
		});
	}

	/**
	 * Löscht das Feld samt seiner Werte bei allen Mitgliedern.
	 *
	 * @throws DoesNotExistException
	 */
	public function delete(int $id): void {
		$this->transaction->run(function () use ($id): void {
			$field = $this->mapper->find($id);
			$count = 0;
			foreach ($this->members->findAll() as $member) {
				$values = $member->customFieldValues();
				if (array_key_exists($id, $values)) {
					unset($values[$id]);
					$member->setCustomFieldValues($values);
					$this->members->update($member);
					$count++;
				}
			}
			$this->mapper->delete($field);
			$this->audit->log('Zusatzfeld gelöscht', 'member_field', $id, ['name' => $field->getName(), 'mitglieder' => $count]);
		});
	}

	/**
	 * Übernimmt Werte in das (noch nicht gespeicherte) Mitglied. Nicht genannte
	 * Felder behalten ihren Wert. Unbekannte Feld-IDs werden übergangen: das
	 * Feld wurde inzwischen gelöscht, während die Akte offen war.
	 *
	 * @param array<int|string, mixed> $input Feld-ID => Wert (null oder leer = keine Angabe)
	 * @throws \InvalidArgumentException bei ungültigen Werten
	 */
	public function applyValues(Member $member, array $input): void {
		$values = $member->customFieldValues();
		foreach ($this->mapper->findAll() as $field) {
			$id = (int)$field->getId();
			if (!array_key_exists($id, $input)) {
				continue;
			}
			$value = $this->normalizeValue($field, $input[$id]);
			if ($value === null) {
				unset($values[$id]);
			} else {
				$values[$id] = $value;
			}
		}
		$member->setCustomFieldValues($values);
	}

	/** Pflichtangaben gelten für Mitglieder, nicht für externe Spender und anonymisierte Akten. */
	private static function isObliged(Member $member): bool {
		return !$member->isDonorOnly() && !$member->isRedacted();
	}

	/**
	 * @param iterable<MemberField> $fields
	 * @param array<int, mixed> $values Feld-ID => Wert
	 * @return list<string> die Bezeichnungen der Pflichtfelder ohne Angabe
	 */
	public static function missingMandatory(iterable $fields, array $values): array {
		$missing = [];
		foreach ($fields as $field) {
			if ($field->getMandatory() === 1 && !array_key_exists((int)$field->getId(), $values)) {
				$missing[] = $field->getName();
			}
		}
		return $missing;
	}

	/** @throws \InvalidArgumentException wenn eine Pflichtangabe fehlt */
	public function assertMandatory(Member $member): void {
		if (!self::isObliged($member)) {
			return;
		}
		$missing = self::missingMandatory($this->mapper->findAll(), $member->customFieldValues());
		if ($missing !== []) {
			throw new \InvalidArgumentException($this->l10n->t('Es fehlen Pflichtangaben: %s', [implode(', ', $missing)]));
		}
	}

	/**
	 * Ein Wert aus einer Mitgliederliste (CSV): deutsche Zahlen und
	 * Datumsangaben, Auswahl nach Beschriftung, mehrere durch Komma oder
	 * senkrechten Strich getrennt.
	 *
	 * @throws \InvalidArgumentException wenn der Text nicht zum Feld passt
	 */
	public function parseText(MemberField $field, string $text): mixed {
		$text = trim($text);
		if ($text === '') {
			return null;
		}
		switch ($field->getType()) {
			case MemberField::TYPE_NUMBER:
				// „1.234,5“ und „1.234“ sind in deutschen Listen Tausenderpunkte.
				if (str_contains($text, ',') || preg_match('/^-?\d{1,3}(\.\d{3})+$/', $text) === 1) {
					$text = str_replace(',', '.', str_replace('.', '', $text));
				}
				return $this->normalizeValue($field, $text);
			case MemberField::TYPE_DATE:
				return $this->normalizeValue($field, MemberCsvParser::parseDate($text) ?? $text);
			case MemberField::TYPE_BOOLEAN:
				$key = mb_strtolower($text);
				if (in_array($key, ['ja', 'j', 'x', '1', 'wahr', 'yes', 'y', 'true'], true)) {
					return true;
				}
				if (in_array($key, ['nein', 'n', '0', 'falsch', 'no', 'false'], true)) {
					return false;
				}
				throw $this->invalid($field, $text);
			case MemberField::TYPE_SELECT:
				return $this->optionByLabel($field, $text);
			case MemberField::TYPE_MULTISELECT:
				$ids = [];
				foreach (preg_split('/[,|]/', $text) ?: [] as $part) {
					if (trim($part) !== '') {
						$ids[] = $this->optionByLabel($field, trim($part));
					}
				}
				return $this->normalizeValue($field, $ids);
			default:
				return $this->normalizeValue($field, $text);
		}
	}

	/** @return list<array{name: string, text: string, section: string|null}> die ausgefüllten Zusatzfelder in lesbarer Form */
	public function describeValues(Member $member): array {
		$values = $member->customFieldValues();
		if ($values === []) {
			return [];
		}
		$result = [];
		foreach ($this->mapper->findAll() as $field) {
			$value = $values[(int)$field->getId()] ?? null;
			if ($value === null) {
				continue;
			}
			$labels = $field->optionLabels();
			$result[] = ['name' => $field->getName(), 'section' => $field->getSection(), 'text' => match ($field->getType()) {
				MemberField::TYPE_NUMBER => str_replace('.', ',', (string)$value),
				MemberField::TYPE_DATE => GermanDate::format((string)$value),
				MemberField::TYPE_BOOLEAN => $value ? $this->l10n->t('Ja') : $this->l10n->t('Nein'),
				MemberField::TYPE_SELECT, MemberField::TYPE_MULTISELECT => implode(', ', array_intersect_key($labels, array_flip((array)$value))),
				default => (string)$value,
			}];
		}
		return $result;
	}

	/** @return list<mixed> die gespeicherten Werte dieses Feldes über alle Mitglieder */
	private function valuesOf(int $fieldId): array {
		$values = [];
		foreach ($this->members->findAll() as $member) {
			$own = $member->customFieldValues();
			if (array_key_exists($fieldId, $own)) {
				$values[] = $own[$fieldId];
			}
		}
		return $values;
	}

	/** @throws \InvalidArgumentException */
	private function normalizeValue(MemberField $field, mixed $value): mixed {
		if (is_string($value)) {
			$value = trim($value);
		}
		if ($value === null || $value === '' || $value === []) {
			return null;
		}
		switch ($field->getType()) {
			case MemberField::TYPE_TEXT:
			case MemberField::TYPE_TEXTAREA:
				if (!is_string($value) && !is_int($value) && !is_float($value)) {
					throw $this->invalid($field, $value);
				}
				$max = $field->getType() === MemberField::TYPE_TEXTAREA ? self::MAX_TEXTAREA_LENGTH : self::MAX_TEXT_LENGTH;
				if (mb_strlen((string)$value) > $max) {
					throw new \InvalidArgumentException($this->l10n->t('%1$s ist zu lang (höchstens %2$d Zeichen).', [$field->getName(), $max]));
				}
				return (string)$value;
			case MemberField::TYPE_NUMBER:
				$text = is_string($value) || is_int($value) || is_float($value) ? str_replace(',', '.', (string)$value) : '';
				if (preg_match('/^-?\d{1,15}(\.\d{1,6})?$/', $text) !== 1) {
					throw $this->invalid($field, $value);
				}
				return $text;
			case MemberField::TYPE_DATE:
				if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1 || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
					throw $this->invalid($field, $value);
				}
				return $value;
			case MemberField::TYPE_BOOLEAN:
				if (!is_bool($value)) {
					throw $this->invalid($field, $value);
				}
				return $value;
			case MemberField::TYPE_SELECT:
				return $this->requireOption($field, $value);
			default:
				if (!is_array($value)) {
					throw $this->invalid($field, $value);
				}
				$chosen = array_map(fn (mixed $id): int => $this->requireOption($field, $id), $value);
				// In der Reihenfolge der Auswahlmöglichkeiten, ohne Doppelte.
				return array_values(array_intersect(array_keys($field->optionLabels()), $chosen));
		}
	}

	private function requireOption(MemberField $field, mixed $id): int {
		if ((!is_int($id) && !(is_string($id) && ctype_digit($id))) || !isset($field->optionLabels()[(int)$id])) {
			throw $this->invalid($field, $id);
		}
		return (int)$id;
	}

	private function optionByLabel(MemberField $field, string $text): int {
		foreach ($field->optionLabels() as $id => $label) {
			if (mb_strtolower($label) === mb_strtolower($text)) {
				return $id;
			}
		}
		throw new \InvalidArgumentException($this->l10n->t('Unbekannte Auswahl für „%1$s“: %2$s', [$field->getName(), $text]));
	}

	private function invalid(MemberField $field, mixed $value): \InvalidArgumentException {
		return new \InvalidArgumentException($this->l10n->t('Ungültiger Wert für „%1$s“: %2$s', [$field->getName(), is_scalar($value) ? (string)$value : '…']));
	}

	/** @param list<MemberField> $existing */
	private function normalizeName(string $name, ?int $ownId, array $existing): string {
		$name = trim($name);
		if ($name === '') {
			throw new \InvalidArgumentException($this->l10n->t('Bitte eine Bezeichnung angeben.'));
		}
		if (mb_strlen($name) > self::MAX_NAME_LENGTH) {
			throw new \InvalidArgumentException($this->l10n->t('Die Bezeichnung ist zu lang (höchstens %d Zeichen).', [self::MAX_NAME_LENGTH]));
		}
		// Sonst wäre beim Einlesen einer Liste offen, welches Feld die Spalte meint.
		if (MemberCsvParser::isBuiltInColumn($name)) {
			throw new \InvalidArgumentException($this->l10n->t('„%s“ gibt es schon als festes Feld. Bitte eine andere Bezeichnung wählen.', [$name]));
		}
		foreach ($existing as $field) {
			if ((int)$field->getId() !== $ownId && mb_strtolower($field->getName()) === mb_strtolower($name)) {
				throw new \InvalidArgumentException($this->l10n->t('Ein Zusatzfeld mit dieser Bezeichnung gibt es schon: %s', [$field->getName()]));
			}
		}
		return $name;
	}

	/**
	 * Ein Bereich entsteht dadurch, dass ein Feld ihn nennt. Damit „graduierungen“
	 * nicht neben „Graduierungen“ steht, gilt die Schreibweise der übrigen Felder.
	 *
	 * @param list<MemberField> $existing
	 */
	private function normalizeSection(string $section, ?int $ownId, array $existing): ?string {
		$section = trim($section);
		if ($section === '') {
			return null;
		}
		if (mb_strlen($section) > self::MAX_NAME_LENGTH) {
			throw new \InvalidArgumentException($this->l10n->t('Der Bereich ist zu lang (höchstens %d Zeichen).', [self::MAX_NAME_LENGTH]));
		}
		foreach ($existing as $field) {
			if ((int)$field->getId() !== $ownId && mb_strtolower((string)$field->getSection()) === mb_strtolower($section)) {
				return $field->getSection();
			}
		}
		return $section;
	}

	private function requireType(string $type): string {
		if (!in_array($type, MemberField::TYPES, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Unbekannter Feldtyp: %s', [$type]));
		}
		return $type;
	}

	/**
	 * @param array<mixed> $options
	 * @return array<int, string> Options-ID => Beschriftung
	 */
	private function normalizeOptions(MemberField $field, array $options): array {
		if (!$field->hasOptions()) {
			return [];
		}
		$known = $field->optionLabels();
		$nextId = $known === [] ? 1 : max(array_keys($known)) + 1;
		$labels = [];
		$seen = [];
		foreach ($options as $option) {
			$label = is_array($option) && is_string($option['label'] ?? null) ? trim($option['label']) : '';
			if ($label === '') {
				continue;
			}
			if (mb_strlen($label) > self::MAX_NAME_LENGTH) {
				throw new \InvalidArgumentException($this->l10n->t('Eine Auswahlmöglichkeit ist zu lang (höchstens %d Zeichen).', [self::MAX_NAME_LENGTH]));
			}
			// Beide trennen in der CSV-Liste mehrere Werte voneinander.
			if ($field->getType() === MemberField::TYPE_MULTISELECT && preg_match('/[,|]/', $label) === 1) {
				throw new \InvalidArgumentException($this->l10n->t('Bei einer Mehrfachauswahl dürfen die Auswahlmöglichkeiten kein Komma und keinen senkrechten Strich enthalten: %s', [$label]));
			}
			if (isset($seen[mb_strtolower($label)])) {
				throw new \InvalidArgumentException($this->l10n->t('Diese Auswahlmöglichkeit steht doppelt in der Liste: %s', [$label]));
			}
			$seen[mb_strtolower($label)] = true;
			$id = (int)($option['id'] ?? 0);
			if (!isset($known[$id]) || isset($labels[$id])) {
				$id = $nextId++;
			}
			$labels[$id] = $label;
		}
		if ($labels === []) {
			throw new \InvalidArgumentException($this->l10n->t('Bitte mindestens eine Auswahlmöglichkeit angeben.'));
		}
		if (count($labels) > self::MAX_OPTIONS) {
			throw new \InvalidArgumentException($this->l10n->t('Mehr als %d Auswahlmöglichkeiten sind nicht möglich.', [self::MAX_OPTIONS]));
		}
		return $labels;
	}
}
