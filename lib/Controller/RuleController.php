<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\DimensionDefaultMapper;
use OCA\Vereinsbuchhaltung\Db\Rule;
use OCA\Vereinsbuchhaltung\Db\RuleMapper;
use OCA\Vereinsbuchhaltung\Db\RulePart;
use OCA\Vereinsbuchhaltung\Db\RulePartMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionDefaults;
use OCA\Vereinsbuchhaltung\Service\JournalService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

class RuleController extends Controller {

	use BookContext;

	/** Feste Anteile je Regel: dazu kommt noch der Restteil (Issue #163). */
	public const MAX_PARTS = JournalService::MAX_LINES - 2;

	public function __construct(
		IRequest $request,
		private RuleMapper $mapper,
		private IL10N $l10n,
		private RulePartMapper $parts,
		private AccountMapper $accounts,
		private TransactionRunner $transaction,
		private DimensionDefaults $dimensionDefaults,
		private DimensionDefaultMapper $links,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	public function index(): DataResponse {
		return new DataResponse($this->mapper->findAll($this->userId()));
	}

	#[NoAdminRequired]
	/** @param list<array<string, mixed>>|null $parts feste Anteile (Issue #163), Beträge in Euro */
	public function create(string $matchField, string $matchValue, int $contraAccountId, int $priority = 0, ?int $costCenterId = null, ?array $parts = null): DataResponse {
		if (!$this->isValid($matchField, $matchValue, $contraAccountId)) {
			return new DataResponse(['message' => $this->l10n->t('Ungültige Regel (Feld, Suchtext oder Gegenkonto fehlt).')], Http::STATUS_BAD_REQUEST);
		}
		$rule = new Rule();
		$error = $this->applyDefaults($rule);
		$newParts = $this->parseParts($parts, $error, $rule->getPartsList());
		$error ??= $this->accountConflict($contraAccountId, $newParts ?? $rule->getPartsList());
		if ($error !== null) {
			return new DataResponse(['message' => $error], Http::STATUS_BAD_REQUEST);
		}
		$rule->setUserId($this->userId());
		$rule->setMatchField($matchField);
		$rule->setMatchValue(trim($matchValue));
		$rule->setContraAccountId($contraAccountId);
		$rule->setPriority($priority);
		return new DataResponse($this->save($rule, $newParts, true), Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	/** @param list<array<string, mixed>>|null $parts feste Anteile (Issue #163), Beträge in Euro */
	public function update(int $id, string $matchField, string $matchValue, int $contraAccountId, int $priority = 0, ?int $costCenterId = null, ?array $parts = null): DataResponse {
		if (!$this->isValid($matchField, $matchValue, $contraAccountId)) {
			return new DataResponse(['message' => $this->l10n->t('Ungültige Regel (Feld, Suchtext oder Gegenkonto fehlt).')], Http::STATUS_BAD_REQUEST);
		}
		try {
			$rule = $this->mapper->find($id, $this->userId());
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Regel nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
		$error = $this->applyDefaults($rule);
		$newParts = $this->parseParts($parts, $error, $rule->getPartsList());
		$error ??= $this->accountConflict($contraAccountId, $newParts ?? $rule->getPartsList());
		if ($error !== null) {
			return new DataResponse(['message' => $error], Http::STATUS_BAD_REQUEST);
		}
		$rule->setMatchField($matchField);
		$rule->setMatchValue(trim($matchValue));
		$rule->setContraAccountId($contraAccountId);
		$rule->setPriority($priority);
		return new DataResponse($this->save($rule, $newParts, false));
	}

	/**
	 * Speichert Regel und Anteile gemeinsam. $parts === null: die
	 * gespeicherten Anteile bleiben, wie sie sind.
	 *
	 * @param list<RulePart>|null $parts
	 */
	private function save(Rule $rule, ?array $parts, bool $isNew): Rule {
		return $this->transaction->run(function () use ($rule, $parts, $isNew): Rule {
			$kept = $rule->getPartsList();
			$defaults = $rule->getDefaultsList();
			$saved = $isNew ? $this->mapper->insert($rule) : $this->mapper->update($rule);
			$saved->setDefaultsList($defaults);
			$this->links->replace($this->userId(), DimensionDefaultMapper::RULE, (int)$saved->getId(), $defaults);
			if ($parts === null) {
				// Ohne `parts` bleiben Teile samt Vorgaben unberührt.
				$saved->setPartsList($kept);
				return $saved;
			}
			$newParts = $this->parts->replaceForRule($this->userId(), (int)$saved->getId(), $parts);
			foreach ($newParts as $part) {
				$this->links->replace($this->userId(), DimensionDefaultMapper::RULE_PART, (int)$part->getId(), $part->getDefaultsList());
			}
			$saved->setPartsList($newParts);
			return $saved;
		});
	}

	/**
	 * Feste Anteile aus dem Request (Issue #163). Fehlt `parts` im Request
	 * (alter Client), kommt null zurück: die gespeicherten Anteile bleiben.
	 * Jeder Anteil braucht ein vorhandenes Konto und einen Betrag > 0; seine
	 * Vorgaben gelten wie an der Regel selbst, gegenüber dem gespeicherten
	 * Anteil an derselben Stelle der Liste (#354).
	 *
	 * @param list<array<string, mixed>>|null $raw
	 * @param string|null $error Fehlermeldung; ist schon eine gesetzt, wird nichts geprüft
	 * @param list<RulePart> $stored die Anteile der Regel vor der Änderung
	 * @return list<RulePart>|null
	 */
	private function parseParts(?array $raw, ?string &$error, array $stored): ?array {
		if ($error !== null || !array_key_exists('parts', $this->request->getParams())) {
			return null;
		}
		// Anteile + Restteil passen in eine Aufteilung (BookingService::validateParts).
		if (count($raw ?? []) > self::MAX_PARTS) {
			$error = $this->l10n->t('Eine Regel kann höchstens %d feste Anteile haben.', [self::MAX_PARTS]);
			return null;
		}
		$parts = [];
		foreach (array_values($raw ?? []) as $i => $item) {
			$accountId = (int)($item['accountId'] ?? 0);
			// Je Anteil auf Cent runden, wie bei der Aufteilung von Hand.
			$cents = (int)round(((float)($item['amount'] ?? 0)) * 100);
			if ($accountId <= 0 || $cents <= 0) {
				$error = $this->l10n->t('Ungültiger Anteil (Konto oder Betrag fehlt).');
				return null;
			}
			try {
				$this->accounts->find($accountId, $this->userId());
			} catch (DoesNotExistException) {
				$error = $this->l10n->t('Konto nicht gefunden');
				return null;
			}
			try {
				$defaults = $this->dimensionDefaults->fromRequest($this->userId(), $item, 'costCenterId', ($stored[$i] ?? null)?->getDefaultsList() ?? []);
			} catch (\InvalidArgumentException $e) {
				$error = $e->getMessage();
				return null;
			}
			$part = new RulePart();
			$part->setAccountId($accountId);
			$part->setAmountCents($cents);
			$part->setDefaultsList($defaults);
			$part->setCostCenterId($this->dimensionDefaults->mirror($this->userId(), $defaults));
			$parts[] = $part;
		}
		return $parts;
	}

	/**
	 * Vorgaben der Regel je Dimension (Issue #331, #354) setzen.
	 *
	 * `defaults` ersetzt alles; nur `costCenterId` ersetzt den Wert der
	 * Standarddimension (null/0 entfernt ihn); fehlt beides (alter Client,
	 * Formular bei ausgeschaltetem Modul), bleibt der gespeicherte Stand. Neue
	 * Werte müssen anwendbar sein. Die Spiegelspalte folgt immer.
	 *
	 * @return string|null Fehlermeldung, oder null
	 */
	private function applyDefaults(Rule $rule): ?string {
		try {
			$defaults = $this->dimensionDefaults->fromRequest($this->userId(), $this->request->getParams(), 'costCenterId', $rule->getDefaultsList());
		} catch (\InvalidArgumentException $e) {
			return $e->getMessage();
		}
		$rule->setDefaultsList($defaults);
		$rule->setCostCenterId($this->dimensionDefaults->mirror($this->userId(), $defaults));
		return null;
	}

	/**
	 * Jedes Konto höchstens einmal – unter den Anteilen und neben dem
	 * Restkonto. Die Buchung lehnt eine Aufteilung mit doppeltem Konto ab
	 * (BookingService::validateParts); eine solche Regel könnte nie buchen.
	 *
	 * @param list<RulePart> $parts
	 */
	private function accountConflict(int $contraAccountId, array $parts): ?string {
		$ids = array_map(static fn (RulePart $p): int => (int)$p->getAccountId(), $parts);
		$ids[] = $contraAccountId;
		if (count($ids) !== count(array_unique($ids))) {
			return $this->l10n->t('Jedes Konto darf in einer Regel nur einmal vorkommen.');
		}
		return null;
	}

	private function isValid(string $matchField, string $matchValue, int $contraAccountId): bool {
		return in_array($matchField, ['counterparty', 'purpose', 'iban'], true)
			&& trim($matchValue) !== ''
			&& $contraAccountId > 0;
	}

	#[NoAdminRequired]
	public function destroy(int $id): DataResponse {
		try {
			$rule = $this->mapper->find($id, $this->userId());
			$this->transaction->run(function () use ($rule): void {
				$this->parts->deleteByRule($this->userId(), (int)$rule->getId());
				$this->links->deleteByOwners(DimensionDefaultMapper::RULE, [(int)$rule->getId()]);
				$this->mapper->delete($rule);
			});
			return new DataResponse([]);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Regel nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
	}
}
