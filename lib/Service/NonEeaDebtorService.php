<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\DebitItem;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\Task;
use OCA\Vereinsbuchhaltung\Service\Sepa\Bic;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaArea;
use OCP\IL10N;

/**
 * Lastschriften von Konten in SEPA-Ländern außerhalb des EWR (Issue #407):
 * dort verlangt das Regelwerk die BIC und die Anschrift des Zahlers.
 *
 * **Welche Anschrift:** Das Mandat führt nur den Namen des Kontoinhabers,
 * keine eigene Anschrift. In die Datei kommt deshalb die Anschrift des
 * Mitglieds aus der Akte – auch wenn der Kontoinhaber ein anderer ist (etwa
 * ein Elternteil). Ein Land wird nie geraten, auch nicht aus der IBAN.
 *
 * **Störfälle:** Fehlen BIC oder ein Teil der Anschrift (Straße, PLZ, Ort,
 * Land), meldet die Lauf-Vorschau das als Handlungsbedarf (über
 * {@see ContributionCycleTaskService::findRunIssues()}), ein freigegebener
 * Lauf ebenso ({@see \OCA\Vereinsbuchhaltung\Controller\DebitBatchController}).
 * Wie alle Störfälle des Einzugs blockieren sie nichts (Spec §7: zwei
 * Schweregrade, kein Sperrgrund) – Handlungsbedarf ist die stärkste Stufe.
 *
 * Für EWR-Konten liefert der Dienst nichts: dort bleibt alles wie bisher.
 */
class NonEeaDebtorService {

	public const MISSING_BIC = 'bic';
	public const MISSING_STREET = 'street';
	public const MISSING_POSTAL_CODE = 'postalCode';
	public const MISSING_CITY = 'city';
	public const MISSING_COUNTRY = 'country';

	public function __construct(
		private MandateMapper $mandates,
		private MemberMapper $members,
		private IL10N $l10n,
	) {
	}

	/**
	 * Was für die Lastschrift von diesem Konto fehlt, in fester Reihenfolge
	 * (BIC, Straße, PLZ, Ort, Land); leer bei EWR-Konten und vollständigen
	 * Angaben. Eine gespeicherte BIC, die die Datei nicht annimmt, fehlt dort
	 * genauso ({@see Bic::normalize()}); ein Land, das kein ISO-Code ist, ebenso.
	 *
	 * @return list<string> MISSING_*-Werte
	 */
	public static function missing(?string $iban, ?string $bic, ?Member $member): array {
		if (!SepaArea::isOutsideEea($iban)) {
			return [];
		}
		$missing = [];
		if (Bic::normalize($bic) === null) {
			$missing[] = self::MISSING_BIC;
		}
		$address = self::addressOf($member);
		foreach ([self::MISSING_STREET, self::MISSING_POSTAL_CODE, self::MISSING_CITY] as $part) {
			if (trim((string)($address[$part] ?? '')) === '') {
				$missing[] = $part;
			}
		}
		if (preg_match('/^[A-Z]{2}$/', strtoupper(trim((string)($address['country'] ?? '')))) !== 1) {
			$missing[] = self::MISSING_COUNTRY;
		}
		return $missing;
	}

	/** @return array{street: ?string, postalCode: ?string, city: ?string, country: ?string}|null */
	private static function addressOf(?Member $member): ?array {
		if ($member === null) {
			return null;
		}
		return [
			'street' => $member->getStreet(),
			'postalCode' => $member->getPostalCode(),
			'city' => $member->getCity(),
			'country' => $member->getCountry(),
		];
	}

	/**
	 * Die Anschrift des Zahlers für die Datei – die des Mitglieds, dem das
	 * Mandat gehört (siehe Klassendoc). Null, wenn es Mandat oder Mitglied
	 * nicht (mehr) gibt.
	 *
	 * @return array{street: ?string, postalCode: ?string, city: ?string, country: ?string}|null
	 */
	public function addressForMandate(int $mandateId): ?array {
		$mandate = $this->mandates->findOrNull($mandateId);
		return $mandate === null ? null : self::addressOf($this->members->findOrNull($mandate->getMemberId()));
	}

	/**
	 * Störfälle der Lauf-Vorschau: je Mandat höchstens einer, geprüft gegen die
	 * aktuellen Mandatsdaten – genau die gingen bei einer Freigabe in die Datei.
	 *
	 * @param OpenItem[] $claims die Forderungen, die in den Lauf kämen
	 * @return list<array{severity:string,message:string,objectType:string,objectId:int}>
	 */
	public function issuesForClaims(array $claims): array {
		$issues = [];
		foreach ($claims as $claim) {
			$memberId = $claim->getMemberId();
			if ($memberId === null) {
				continue;
			}
			$mandate = $this->mandates->findLiveByMember($memberId)[0] ?? null;
			if ($mandate === null || isset($issues[(int)$mandate->getId()])) {
				continue;
			}
			$missing = self::missing($mandate->getIban(), $mandate->getBic(), $this->members->findOrNull($memberId));
			if ($missing === []) {
				continue;
			}
			$fixes = [];
			if (in_array(self::MISSING_BIC, $missing, true)) {
				$fixes[] = $this->l10n->t('Tragen Sie die BIC im Mandat ein.');
			}
			if (array_diff($missing, [self::MISSING_BIC]) !== []) {
				$fixes[] = $this->l10n->t('Vervollständigen Sie die Anschrift in der Mitglieder-Akte.');
			}
			$fixes[] = $this->l10n->t('Oder sperren Sie das Mandat bis zur Klärung, dann kommt die Lastschrift nicht in den Lauf.');
			$issues[(int)$mandate->getId()] = $this->issue($memberId, (int)$mandate->getId(), $missing, $fixes);
		}
		return array_values($issues);
	}

	/**
	 * Störfälle eines freigegebenen Laufs: die BIC so, wie sie bei der Freigabe
	 * in die Datei eingefroren wurde, die Anschrift so, wie sie jetzt in der
	 * Akte steht (sie wird bei jedem Herunterladen frisch eingesetzt).
	 *
	 * @param DebitItem[] $items die Posten des Laufs
	 * @return list<array{severity:string,message:string,objectType:string,objectId:int}>
	 */
	public function issuesForItems(array $items): array {
		$issues = [];
		foreach ($items as $item) {
			$mandateId = $item->getMandateId();
			if (isset($issues[$mandateId]) || !SepaArea::isOutsideEea($item->getIban())) {
				continue;
			}
			$memberId = $this->mandates->findOrNull($mandateId)?->getMemberId();
			$missing = self::missing($item->getIban(), $item->getBic(), $memberId === null ? null : $this->members->findOrNull($memberId));
			if ($missing === []) {
				continue;
			}
			$fixes = [];
			if (in_array(self::MISSING_BIC, $missing, true)) {
				$fixes[] = $this->l10n->t('Tragen Sie die BIC im Mandat ein, verwerfen Sie den Lauf und geben Sie den Termin neu frei: Die Datei enthält die Bankdaten vom Tag der Freigabe.');
			}
			if (array_diff($missing, [self::MISSING_BIC]) !== []) {
				$fixes[] = $this->l10n->t('Vervollständigen Sie die Anschrift in der Mitglieder-Akte und laden Sie die Datei danach neu herunter.');
			}
			$fixes[] = $this->l10n->t('Soll die Lastschrift nicht eingezogen werden, verwerfen Sie den Lauf und sperren Sie das Mandat vor der neuen Freigabe.');
			$issues[$mandateId] = $this->issue($memberId, $mandateId, $missing, $fixes);
		}
		return array_values($issues);
	}

	/**
	 * @param list<string> $missing
	 * @param list<string> $fixes
	 * @return array{severity:string,message:string,objectType:string,objectId:int}
	 */
	private function issue(?int $memberId, int $mandateId, array $missing, array $fixes): array {
		$labels = array_map(fn (string $part): string => match ($part) {
			self::MISSING_BIC => $this->l10n->t('BIC'),
			self::MISSING_STREET => $this->l10n->t('Straße'),
			self::MISSING_POSTAL_CODE => $this->l10n->t('PLZ'),
			self::MISSING_CITY => $this->l10n->t('Ort'),
			default => $this->l10n->t('Land'),
		}, $missing);
		$name = $this->members->displayNameOr($memberId, $this->l10n->t('unbekanntes Mitglied'));
		return [
			'severity' => Task::SEVERITY_ACTION_REQUIRED,
			'message' => $this->l10n->t('%1$s: Konto in einem SEPA-Land außerhalb des EWR, fehlende Angaben: %2$s.', [$name, implode(', ', $labels)])
				. ' ' . $this->l10n->t('Die Bank weist die Lastschrift sonst voraussichtlich zurück.')
				. ' ' . implode(' ', $fixes),
			'objectType' => 'mandate',
			'objectId' => $mandateId,
		];
	}
}
