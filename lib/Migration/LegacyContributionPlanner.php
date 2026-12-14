<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Migration;

use OCA\Vereinsbuchhaltung\Service\ContributionAmount;

/**
 * Plant die Übernahme des bisherigen flachen Beitrags- und SEPA-Moduls
 * (`vbh_sepa_mandates`, `vbh_membership_fees`) in das Mitglieder-Modell
 * (`vbh_mandates`, `vbh_assignments`). Reine Funktionen ohne Datenbank: die
 * Migration {@see Version000158Date20261010000000} liest die Alt-Zeilen, lässt
 * sie hier in Einfügezeilen übersetzen und schreibt sie.
 *
 * **Mandate.** Ein altes Mandat war entweder `active` oder `revoked`, und
 * wiederkehrend (`RCUR`) oder einmalig (`OOFF`). Je Mitglied wird das jüngste
 * aktive Dauermandat `aktiv`; weitere aktive Mandate desselben Mitglieds sind
 * `erloschen (ersetzt)`, widerrufene `erloschen (widerrufen)`, Einmalmandate
 * `erloschen (beendet)`. Das neue Modell kennt je Mitglied nur ein lebendes
 * Mandat. Die alte Mandatsreferenz bleibt erhalten – sie steht auf den
 * Unterschriften der Mitglieder und in den bereits eingezogenen Lastschriften.
 *
 * **Beiträge.** Ein alter Beitrag war ein Betrag je Zahlung mit einer
 * Häufigkeit. Das neue Modell rechnet in Monatsbeträgen mal Turnus; lässt
 * sich der Betrag ohne Rest auf Monate verteilen, wird er so übernommen.
 * Ein jährlicher Beitrag, bei dem das nicht aufgeht (50,00 € = 4,1666… € im
 * Monat), wird zum Jahresbetrag einer Jahresgruppe (Issue #447) – die gibt es
 * aber erst seit Migration 183. Migration 158 läuft davor und lässt solche
 * Beiträge deshalb liegen (`deferred`), Migration 198 übernimmt sie
 * ({@see planFees()} mit `$annualBasis`). Vierteljährliche und halbjährliche
 * Beiträge ohne ganzzahligen Monatsbetrag (20,00 € im Quartal) passen in
 * keine Gruppe: Jahresgruppen kennen nur den jährlichen Turnus, und ein
 * gerundeter Monatsbetrag würde stillschweigend eine andere Summe fordern.
 * Sie bleiben ausdrücklich unübernommen: der bisherige Betrag steht dann in
 * der Notiz der Akte, und eine Aufgabe nennt die Zahl.
 *
 * Die Zuweisung beginnt nie in der Vergangenheit (der Tageslauf holte sonst
 * Perioden nach, die das alte Modul längst abgerechnet hat), und nie in einem
 * Monat, den das alte Modul schon abgerechnet hat (Issue #448): siehe
 * {@see validFrom()}.
 */
final class LegacyContributionPlanner {

	/** Häufigkeiten des alten Moduls ({@see \OCA\Vereinsbuchhaltung\Service\BillingPeriod::FREQUENCY_MONTHS}). */
	public const FREQUENCY_MONTHS = [
		'monthly' => 1,
		'quarterly' => 3,
		'semiannual' => 6,
		'yearly' => 12,
	];

	/** Turnusse, die die übernommenen Beitragsgruppen erlauben (Teilmenge der gültigen {1,2,3,4,6,12}). */
	public const ALLOWED_INTERVALS = '1,3,6,12';

	/**
	 * @param list<array<string,mixed>> $mandates Zeilen aus vbh_sepa_mandates
	 * @param array<int,string> $holderByMember Mitglieds-ID => Anzeigename (nur bekannte Mitglieder)
	 * @param array<string,bool> $takenReferences schon vergebene Mandatsreferenzen im neuen Modell
	 * @return array{
	 *   inserts: list<array{legacyId:int, row:array<string,?string|int>, message:string}>,
	 *   skipped: list<array{id:int, reason:string}>,
	 *   activeMembers: array<int,true>
	 * }
	 */
	public static function planMandates(array $mandates, array $holderByMember, array $takenReferences): array {
		$byMember = [];
		$skipped = [];
		foreach ($mandates as $mandate) {
			$id = (int)$mandate['id'];
			$memberId = (int)($mandate['member_id'] ?? 0);
			if ($memberId === 0 || !isset($holderByMember[$memberId])) {
				$skipped[] = ['id' => $id, 'reason' => 'Mitglied unbekannt'];
				continue;
			}
			$byMember[$memberId][] = $mandate;
		}

		$inserts = [];
		$activeMembers = [];
		foreach ($byMember as $memberId => $rows) {
			usort($rows, static fn (array $a, array $b): int => (int)$a['id'] <=> (int)$b['id']);

			// Das jüngste aktive Dauermandat ist das lebende; ältere aktive sind ersetzt.
			$liveId = null;
			foreach ($rows as $row) {
				if (self::isLiveCandidate($row)) {
					$liveId = (int)$row['id'];
				}
			}

			foreach ($rows as $row) {
				$id = (int)$row['id'];
				$reference = trim((string)($row['mandate_reference'] ?? ''));
				if ($reference === '') {
					$reference = 'ALT-' . $id;
				}
				if (isset($takenReferences[$reference])) {
					$skipped[] = ['id' => $id, 'reason' => 'Referenz schon vorhanden: ' . $reference];
					continue;
				}
				$takenReferences[$reference] = true;

				$created = self::timestamp((string)($row['created_at'] ?? ''));
				$iban = strtoupper(str_replace(' ', '', (string)($row['iban'] ?? '')));
				$bic = trim((string)($row['bic'] ?? ''));
				$signed = trim((string)($row['signed_date'] ?? ''));
				$lastUsed = trim((string)($row['last_used_date'] ?? ''));

				$new = [
					'member_id' => $memberId,
					'mandate_reference' => $reference,
					'iban' => $iban !== '' ? $iban : null,
					'bic' => $bic !== '' ? $bic : null,
					'account_holder' => $holderByMember[$memberId] !== '' ? $holderByMember[$memberId] : '(unbekannt)',
					'signature_type' => 'papier',
					'signed_at' => $signed !== '' ? $signed : null,
					'last_presented_due_date' => $lastUsed !== '' ? $lastUsed : null,
					'created_at' => $created,
					'activated_at' => $created,
				];

				if ($id === $liveId) {
					$new += ['status' => 'aktiv', 'ended_at' => null, 'end_reason' => null];
					$activeMembers[$memberId] = true;
					$what = 'wirksam';
				} elseif (($row['status'] ?? '') === 'revoked') {
					$new += ['status' => 'erloschen', 'ended_at' => $created, 'end_reason' => 'widerrufen'];
					$what = 'widerrufen';
				} elseif (($row['mandate_type'] ?? 'RCUR') === 'OOFF') {
					$new += ['status' => 'erloschen', 'ended_at' => $created, 'end_reason' => 'beendet'];
					$what = 'ein Einmalmandat, beendet';
				} else {
					$new += ['status' => 'erloschen', 'ended_at' => $created, 'end_reason' => 'ersetzt'];
					$what = 'durch ein jüngeres Mandat ersetzt';
				}

				$inserts[] = [
					'legacyId' => $id,
					'row' => $new,
					'message' => sprintf(
						'Aus dem bisherigen Beitragsmodul übernommen (Referenz %s, unterschrieben am %s): %s.',
						$reference,
						$signed !== '' ? self::germanDate($signed) : 'unbekannt',
						$what,
					),
				];
			}
		}

		return ['inserts' => $inserts, 'skipped' => $skipped, 'activeMembers' => $activeMembers];
	}

	/**
	 * @param list<array<string,mixed>> $fees Zeilen aus vbh_membership_fees
	 * @param array<int,string> $knownMembers Mitglieds-ID => Anzeigename
	 * @param array<int,true> $membersWithAssignment Mitglieder, die schon eine Zuweisung haben (keine zweite anlegen)
	 * @param array<int,true> $membersWithLiveMandate Mitglieder mit einem wirksamen Mandat (Zahlart Lastschrift)
	 * @param string $today JJJJ-MM-TT
	 * @param array<int,true> $transferredFeeIds Alt-Beiträge, die ein früherer Lauf schon übernommen hat (still übergangen)
	 * @param bool $annualBasis Jahresgruppen gibt es schon (ab Migration 183): jährliche Beiträge ohne
	 *                          ganzzahligen Monatsbetrag werden Jahresbeträge statt `deferred`
	 * @return array{
	 *   assignments: list<array{legacyId:int, memberId:int, monthlyCents:int, annualCents:?int, intervalMonths:int, validFrom:string, paymentMethod:string, details:array<string,mixed>}>,
	 *   notTransferred: list<array{legacyId:int, memberId:int, note:string}>,
	 *   deferred: list<int>,
	 *   inactive: int
	 * }
	 */
	public static function planFees(array $fees, array $knownMembers, array $membersWithAssignment, array $membersWithLiveMandate, string $today, array $transferredFeeIds = [], bool $annualBasis = false): array {
		$assignments = [];
		$notTransferred = [];
		$deferred = [];
		$inactive = 0;
		$taken = $membersWithAssignment;

		usort($fees, static fn (array $a, array $b): int => (int)$a['id'] <=> (int)$b['id']);
		foreach ($fees as $fee) {
			$id = (int)$fee['id'];
			if (isset($transferredFeeIds[$id])) {
				continue;
			}
			if (!self::truthy($fee['active'] ?? true)) {
				$inactive++;
				continue;
			}
			$memberId = (int)($fee['member_id'] ?? 0);
			if ($memberId === 0 || !isset($knownMembers[$memberId])) {
				continue;
			}
			$amount = (int)($fee['amount_cents'] ?? 0);
			$frequency = (string)($fee['frequency'] ?? 'monthly');
			$months = self::FREQUENCY_MONTHS[$frequency] ?? null;
			$nextDue = trim((string)($fee['next_due_date'] ?? ''));
			if ($nextDue === '') {
				$nextDue = trim((string)($fee['start_date'] ?? ''));
			}

			// Jährlich, aber nicht in gleiche Monatsbeträge teilbar: ein Fall für eine Jahresgruppe (#447).
			$annual = $months === 12 && $amount > 0 && $amount % $months !== 0;
			if ($annual && !$annualBasis) {
				$deferred[] = $id;
				continue;
			}
			if (!$annual && ($months === null || $amount <= 0 || $amount % $months !== 0)) {
				$notTransferred[] = [
					'legacyId' => $id,
					'memberId' => $memberId,
					'note' => sprintf(
						'Bisheriger Beitrag (nicht übernommen): %s %s%s – der Betrag lässt sich nicht in gleiche Monatsbeträge teilen.',
						self::euro($amount),
						self::frequencyWord($frequency),
						$nextDue !== '' ? ', nächste Fälligkeit ' . self::germanDate($nextDue) : '',
					),
				];
				continue;
			}
			if (isset($taken[$memberId])) {
				$notTransferred[] = [
					'legacyId' => $id,
					'memberId' => $memberId,
					'note' => sprintf(
						'Bisheriger Beitrag (nicht übernommen, es gibt schon eine Zuweisung): %s %s.',
						self::euro($amount),
						self::frequencyWord($frequency),
					),
				];
				continue;
			}

			$taken[$memberId] = true;
			$assignments[] = [
				'legacyId' => $id,
				'memberId' => $memberId,
				// Bei Jahresbeträgen ein gerundeter Hilfswert, wie ihn ContributionGroupService/AssignmentService setzen.
				'monthlyCents' => $annual ? ContributionAmount::monthlyFromAnnual($amount) : intdiv($amount, $months),
				'annualCents' => $annual ? $amount : null,
				'intervalMonths' => $months,
				'validFrom' => self::validFrom($nextDue, $today),
				'paymentMethod' => isset($membersWithLiveMandate[$memberId]) || !empty($fee['mandate_id']) ? 'direct_debit' : 'ueberweisung',
				'details' => [
					'source' => 'beitragsmodul-alt',
					'legacyFeeId' => $id,
					'legacyAmountCents' => $amount,
					'legacyFrequency' => $frequency,
				],
			];
		}

		return ['assignments' => $assignments, 'notTransferred' => $notTransferred, 'deferred' => $deferred, 'inactive' => $inactive];
	}

	/**
	 * Erster Monat der neuen Zuweisung (Issue #448).
	 *
	 * Das alte Modul hat bis zum Tag vor der nächsten Fälligkeit abgerechnet.
	 * Das neue Modell rechnet angefangene Monate voll; begänne die Zuweisung im
	 * Monat einer Fälligkeit am 15., stünde dieser Monat ein zweites Mal in
	 * Rechnung. Deshalb beginnt sie im Monat der Fälligkeit nur, wenn die auf
	 * den Ersten fällt, sonst im Folgemonat – und nie vor dem laufenden Monat.
	 *
	 * @param string $nextDue nächste Fälligkeit im alten Modul (JJJJ-MM-TT) oder leer
	 * @param string $today JJJJ-MM-TT
	 * @return string JJJJ-MM-01
	 */
	public static function validFrom(string $nextDue, string $today): string {
		$currentMonth = substr($today, 0, 7) . '-01';
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextDue) !== 1) {
			return $currentMonth;
		}
		$start = substr($nextDue, 8, 2) === '01'
			? $nextDue
			: (new \DateTimeImmutable(substr($nextDue, 0, 7) . '-01'))->modify('+1 month')->format('Y-m-d');
		return max($start, $currentMonth);
	}

	/** Name der Beitragsgruppe zu einem Monatsbetrag („Beitrag 15,00 € im Monat (übernommen)“). */
	public static function groupName(int $monthlyCents): string {
		return sprintf('Beitrag %s im Monat (übernommen)', self::euro($monthlyCents));
	}

	/** Name der Jahresgruppe zu einem Jahresbetrag („Beitrag 50,00 € im Jahr (übernommen)“, Issue #447). */
	public static function annualGroupName(int $annualCents): string {
		return sprintf('Beitrag %s im Jahr (übernommen)', self::euro($annualCents));
	}

	public static function euro(int $cents): string {
		return number_format($cents / 100, 2, ',', '.') . ' €';
	}

	private static function frequencyWord(string $frequency): string {
		return match ($frequency) {
			'monthly' => 'monatlich',
			'quarterly' => 'vierteljährlich',
			'semiannual' => 'halbjährlich',
			'yearly' => 'jährlich',
			default => 'mit unbekannter Häufigkeit „' . $frequency . '“',
		};
	}

	private static function isLiveCandidate(array $row): bool {
		return ($row['status'] ?? '') === 'active' && ($row['mandate_type'] ?? 'RCUR') !== 'OOFF';
	}

	private static function truthy(mixed $value): bool {
		return in_array($value, [true, 1, '1', 't', 'true', 'TRUE'], true);
	}

	/** Alte Zeitstempel („JJJJ-MM-TT HH:MM:SS“ oder ISO) in das Format der neuen Tabellen. */
	private static function timestamp(string $value): string {
		if ($value === '') {
			return (new \DateTime())->format('Y-m-d H:i:s');
		}
		return $value;
	}

	private static function germanDate(string $iso): string {
		return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) === 1 ? $m[3] . '.' . $m[2] . '.' . $m[1] : $iso;
	}
}
