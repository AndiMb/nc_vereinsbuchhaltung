<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\MemberPauseMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Mitglieder-Stammdaten (Spec §2.2/§3.1, docs/specs/beitraege-sepa-modul-spec.md):
 * Mitglieder unabhängig von einem Nextcloud-Konto, mit optionaler, nur per
 * menschlicher Bestätigung entstehender Kontoverknüpfung.
 */
class MemberService {

	public function __construct(
		private MemberMapper $mapper,
		private MandateMapper $mandateMapper,
		private AssignmentMapper $assignmentMapper,
		private OpenItemMapper $openItemMapper,
		private IUserManager $userManager,
		private IL10N $l10n,
		private ClubClock $clock,
		private MandateService $mandateService,
		private AuditService $audit,
		private MemberFieldService $memberFields,
		private ?ReimbursementDraftCleaner $drafts = null,
		private ?MemberPauseMapper $pauses = null,
		private ?ReductionService $reductions = null,
		private ?MemberDocumentService $documents = null,
	) {
	}

	/** @return Member[] */
	public function findAll(): array {
		return $this->mapper->findAll();
	}

	/** @throws DoesNotExistException wenn es das Mitglied nicht (mehr) gibt */
	public function find(int $id): Member {
		return $this->mapper->find($id);
	}

	/**
	 * @param array<string, mixed> $data
	 * @throws \InvalidArgumentException bei ungültigen Eingaben
	 */
	public function create(array $data): Member {
		$member = new Member();
		$this->applyStammdaten($member, $data);
		$member->setCreatedAt((new \DateTime())->format('Y-m-d H:i:s')); // UTC-Zeitstempel (#263)
		return $this->mapper->insert($member);
	}

	/**
	 * Ändert die Stammdaten. Bewusst ohne `leftAt`/`ncUserId`: Austritt und
	 * Kontoverknüpfung sind eigene Vorgänge mit eigener Audit-Spur (siehe
	 * {@see leave()}, {@see reactivate()}, {@see link()}, {@see unlink()}),
	 * keine beiläufige Feldänderung im großen Stammdatenformular.
	 *
	 * Nach einer DSGVO-Anonymisierung (Spec §3.8, Issue #78) gesperrt – sonst
	 * ließe sich ein gerade erst geschwärztes Mitglied über dasselbe Formular
	 * gleich wieder mit einem (ggf. frei erfundenen) Namen befüllen, was den
	 * ausdrücklich irreversiblen Anonymisierungs-Vorgang unterlaufen würde.
	 *
	 * @param array<string, mixed> $data
	 * @throws DoesNotExistException wenn es das Mitglied nicht (mehr) gibt
	 * @throws \InvalidArgumentException bei ungültigen Eingaben, oder wenn das Mitglied bereits anonymisiert ist
	 */
	public function update(int $id, array $data): Member {
		$member = $this->mapper->find($id);
		if ($member->isRedacted()) {
			throw new \InvalidArgumentException($this->l10n->t('Dieses Mitglied ist anonymisiert; Stammdaten können nicht mehr bearbeitet werden.'));
		}
		$oldEmail = $member->getEmail();
		$this->applyStammdaten($member, $data);
		if ($member->getEmail() !== $oldEmail) {
			$this->invalidateMailedLinks($member);
		}
		return $this->mapper->update($member);
	}

	/**
	 * Ändert sich die Mailadresse, werden die noch offenen Zustimmungslinks
	 * der Mandate und der offene Bestätigungslink der Kontoverknüpfung ungültig.
	 * Sie gingen an die ALTE Adresse; wer dort mitliest, könnte sonst im Namen
	 * des Mitglieds ein Mandat erteilen oder sein Konto mit der Akte verbinden.
	 * Ein neuer Link lässt sich jederzeit verschicken. Vor dem Speichern:
	 * scheitert es, fehlt höchstens ein Link, der sich neu anfordern lässt.
	 */
	private function invalidateMailedLinks(Member $member): void {
		if (!$member->isNcLinkConfirmed() && $member->getNcLinkTokenHash() !== null) {
			MemberLinkConfirmationService::reset($member);
			$this->audit->log('Bestätigungslink nach Adressänderung ungültig', 'member', (int)$member->getId());
		}
		$deleted = $this->mandateService->invalidateActivationLinksOfMember((int)$member->getId());
		if ($deleted > 0) {
			$this->audit->log('Zustimmungslinks nach Adressänderung ungültig', 'member', (int)$member->getId(), ['links' => $deleted]);
		}
	}

	/**
	 * Self-Service-Kontaktdatenpflege (Spec §2.2/§3.4: „Kontaktdaten pflegt
	 * das Mitglied, Vereinsdaten pflegt der Verein" – Hoheitsspalte der
	 * Feldtabelle). Anders als {@see update()} bewusst NUR die Felder mit
	 * Hoheit „Mitglied": Name (je nach bestehendem Typ), E-Mail, Telefon,
	 * Adresse. `memberType` (Diskriminator), `memberNumber`, `joinedAt`,
	 * `leftAt`, `ncUserId` und `internalNote` sind Vereinshoheit und bleiben
	 * unberührt – ein fehlender Schlüssel in $data überschreibt hier (anders
	 * als bei {@see applyStammdaten()}) NICHT mit einem Default, sondern
	 * behält den bisherigen Wert.
	 *
	 * `changed` meldet, ob sich überhaupt ein Feld geändert hat: nur dann
	 * schreibt die Methode und nur dann verschickt der Self-Service eine
	 * Quittung (#305).
	 *
	 * @param array<string, mixed> $data
	 * @return array{member: Member, changed: bool, emailChanged: bool, oldEmail: ?string}
	 * @throws DoesNotExistException wenn es das Mitglied nicht (mehr) gibt
	 * @throws \InvalidArgumentException bei ungültigen Eingaben
	 */
	public function updateOwnContactData(int $id, array $data): array {
		$member = $this->mapper->find($id);
		// Ein anonymisierter Datensatz bleibt leer (#296) – wie bei update().
		if ($member->isRedacted()) {
			throw new \InvalidArgumentException($this->l10n->t('Dieses Mitglied ist anonymisiert; Stammdaten können nicht mehr bearbeitet werden.'));
		}
		$oldEmail = $member->getEmail();
		$before = self::ownContactFields($member);

		if ($member->getMemberType() === Member::TYPE_PERSON) {
			$lastName = trim((string)($data['lastName'] ?? $member->getLastName()));
			if ($lastName === '') {
				throw new \InvalidArgumentException($this->l10n->t('Der Nachname darf nicht leer sein.'));
			}
			$member->setFirstName($this->nullIfEmpty($data['firstName'] ?? $member->getFirstName()));
			$member->setLastName($lastName);
		} else {
			$organizationName = trim((string)($data['organizationName'] ?? $member->getOrganizationName()));
			if ($organizationName === '') {
				throw new \InvalidArgumentException($this->l10n->t('Der Name darf nicht leer sein.'));
			}
			$member->setOrganizationName($organizationName);
		}

		$member->setEmail($this->normalizeEmail($data['email'] ?? $member->getEmail()));
		$member->setPhone($this->nullIfEmpty($data['phone'] ?? $member->getPhone()));
		$member->setStreet($this->nullIfEmpty($data['street'] ?? $member->getStreet()));
		$member->setPostalCode($this->nullIfEmpty($data['postalCode'] ?? $member->getPostalCode()));
		$member->setCity($this->nullIfEmpty($data['city'] ?? $member->getCity()));
		$member->setCountry($this->normalizeCountry($data['country'] ?? $member->getCountry()));

		$changed = self::ownContactFields($member) !== $before;
		$emailChanged = $member->getEmail() !== $oldEmail;
		if ($changed) {
			if ($emailChanged) {
				$this->invalidateMailedLinks($member);
			}
			$member = $this->mapper->update($member);
		}
		return [
			'member' => $member,
			'changed' => $changed,
			'emailChanged' => $emailChanged,
			'oldEmail' => $oldEmail,
		];
	}

	/** @return list<?string> die Felder mit Hoheit „Mitglied", siehe {@see updateOwnContactData()} */
	private static function ownContactFields(Member $member): array {
		return [
			$member->getFirstName(), $member->getLastName(), $member->getOrganizationName(),
			$member->getEmail(), $member->getPhone(), $member->getStreet(),
			$member->getPostalCode(), $member->getCity(), $member->getCountry(),
		];
	}

	/**
	 * @throws DoesNotExistException wenn es das Mitglied nicht (mehr) gibt
	 * @throws \InvalidArgumentException wenn das Mitglied nicht gelöscht werden darf
	 */
	public function delete(int $id): void {
		$member = $this->mapper->find($id);
		$reasons = $this->blockingReasons($id);
		if ($reasons !== []) {
			throw new \InvalidArgumentException($this->l10n->t('Das Mitglied lässt sich nicht löschen, es hängt noch daran: %s.', [implode(', ', $reasons)]));
		}
		// Entwürfe von Auslagen (#356) sind private Vorarbeit und blockieren nichts – sie gehen mit.
		$this->drafts?->deleteAllForMember($id);
		$this->pauses?->deleteByMember($id);
		$this->reductions?->deleteForMember($id);
		$this->documents?->deleteForMember($id);
		$this->mapper->delete($member);
	}

	/**
	 * Gründe, warum sich ein Mitglied (noch) nicht löschen lässt – die
	 * Oberfläche zeigt sie als erklärende Sperrmeldung statt den
	 * Löschen-Knopf einfach auszugrauen (Spec §3.1).
	 *
	 * Referenzielle Sicherheit, damit member_id in keiner der drei
	 * verweisenden Tabellen verwaist, solange es noch keine Kaskaden-Logik
	 * gibt: jedes SEPA-Mandat (vbh_mandates – auch ein Entwurf oder ein
	 * beendetes, es bleibt als Nachweis erhalten), jede Zuweisung
	 * (vbh_assignments) und jede Forderung (vbh_open_items mit gesetztem
	 * member_id) blockieren die Löschung. Für DSGVO-Fälle gibt es statt des
	 * Löschens die Anonymisierung (Spec §3.8).
	 *
	 * @return string[] leer = löschbar
	 */
	public function blockingReasons(int $id): array {
		return $this->blockingReasonsForIds([$id])[$id] ?? [];
	}

	/**
	 * Dasselbe wie {@see blockingReasons()}, aber für beliebig viele Mitglieder
	 * in wenigen Abfragen statt bis zu drei je Mitglied – wichtig, weil
	 * {@see \OCA\Vereinsbuchhaltung\Controller\MemberController::index()} das
	 * für die gesamte Mitgliederliste auf einmal braucht (sonst N+1).
	 *
	 * @param int[] $memberIds
	 * @return array<int, string[]> member_id => Sperrgründe (leer = löschbar)
	 */
	public function blockingReasonsForIds(array $memberIds): array {
		if ($memberIds === []) {
			return [];
		}
		// Nur die IDs per DISTINCT, nicht alle Mandate/Zuweisungen/Forderungen.
		$activeMandateIds = array_fill_keys($this->mandateMapper->memberIdsWithMandate($memberIds, true), true);
		$anyMandateIds = array_fill_keys($this->mandateMapper->memberIdsWithMandate($memberIds, false), true);
		$anyAssignmentIds = array_fill_keys($this->assignmentMapper->memberIdsWithAssignment($memberIds), true);
		$anyClaimIds = array_fill_keys($this->openItemMapper->memberIdsWithClaims($memberIds), true);

		$result = [];
		foreach ($memberIds as $id) {
			$reasons = [];
			if (isset($activeMandateIds[$id])) {
				$reasons[] = $this->l10n->t('Ein aktives SEPA-Mandat');
			} elseif (isset($anyMandateIds[$id])) {
				$reasons[] = $this->l10n->t('Ein SEPA-Mandat (Entwurf, ausgesetzt oder beendet)');
			}
			if (isset($anyAssignmentIds[$id])) {
				$reasons[] = $this->l10n->t('Eine Zuweisung zu einer Beitragsgruppe');
			}
			if (isset($anyClaimIds[$id])) {
				$reasons[] = $this->l10n->t('Eine Forderung');
			}
			$result[$id] = $reasons;
		}
		return $result;
	}

	/**
	 * Austritt: setzt left_at, auch auf ein Zukunftsdatum. Kein separates
	 * Archivfeld – left_at in der Vergangenheit *ist* der Status
	 * „ausgetreten" (Spec §2.2/§3.1). Kaskadierende Wirkung auf Zuweisungen/
	 * Mandate ist bewusst nicht Teil dieses Tickets.
	 *
	 * @throws DoesNotExistException wenn es das Mitglied nicht (mehr) gibt
	 */
	public function leave(int $id, string $leftAt): Member {
		$member = $this->mapper->find($id);
		$before = $member->getLeftAt();
		$member->setLeftAt($this->requireDate($leftAt, $this->l10n->t('Ungültiges Austrittsdatum (erwartet JJJJ-MM-TT).')));
		$member = $this->mapper->update($member);
		// Der Austritt beendet später Mandat und Zuweisungen im Namen des Systems;
		// wer ihn erklärt hat, steht nur hier.
		$this->audit->log('Austritt erklärt', 'member', $id, ['von' => $before, 'nach' => $member->getLeftAt()]);
		return $member;
	}

	/** Nimmt einen erklärten Austritt zurück, solange er noch nicht wirksam sein muss. */
	public function reactivate(int $id): Member {
		$member = $this->mapper->find($id);
		$before = $member->getLeftAt();
		$member->setLeftAt(null);
		$member = $this->mapper->update($member);
		if ($before !== null) {
			$this->audit->log('Austritt zurückgenommen', 'member', $id, ['von' => $before]);
		}
		return $member;
	}

	/**
	 * Vorschläge für eine NC-Kontoverknüpfung: alle Nextcloud-Konten mit
	 * genau der Mailadresse des Mitglieds. Mailadresse ist Vorschlagsschlüssel,
	 * nie Vollzug – bei mehreren Treffern werden alle gezeigt, keiner
	 * vorausgewählt (Spec §3.1). Ohne Mailadresse gibt es keinen Vorschlag.
	 *
	 * @return array<int, array{uid:string, displayName:string, email:?string}>
	 * @throws DoesNotExistException wenn es das Mitglied nicht (mehr) gibt
	 */
	public function findLinkSuggestions(int $id): array {
		$member = $this->mapper->find($id);
		if ($member->getEmail() === null || $member->getEmail() === '') {
			return [];
		}
		return array_map($this->describeUser(...), $this->userManager->getByEmail($member->getEmail()));
	}

	/** @return array{uid:string, displayName:string, email:?string} */
	private function describeUser(IUser $user): array {
		return [
			'uid' => $user->getUID(),
			'displayName' => $user->getDisplayName(),
			'email' => $user->getEMailAddress(),
		];
	}

	/**
	 * Die Verknüpfungsvorschläge für die Mitgliederliste, alle auf einmal: je Mitglied
	 * ohne Konto, aber mit Mailadresse, die Nextcloud-Konten mit genau dieser Adresse.
	 * Ein Konto, das schon ein Mitglied trägt, ist kein Vorschlag mehr (die Verknüpfung
	 * würde ohnehin abgelehnt, siehe {@see link()}). Wie in {@see findLinkSuggestions()}
	 * wählt das nie etwas aus: die Liste zeigt nur, was zur Bestätigung ansteht.
	 *
	 * Je Mailadresse wird das Benutzer-Backend nur einmal gefragt (Familien teilen sich oft eine).
	 *
	 * @param Member[] $members die vollständige Mitgliederliste – aus ihr ergibt sich, welche Konten schon vergeben sind
	 * @return array<int, list<array{uid:string, displayName:string, email:?string}>> Mitglieds-ID => Treffer
	 *                                                                                (nur Mitglieder mit mindestens einem)
	 */
	public function linkSuggestionsFor(array $members): array {
		$taken = [];
		foreach ($members as $member) {
			$uid = (string)$member->getNcUserId();
			if ($uid !== '') {
				$taken[$uid] = true;
			}
		}

		$byEmail = [];
		$result = [];
		foreach ($members as $member) {
			$email = (string)$member->getEmail();
			if ((string)$member->getNcUserId() !== '' || $email === '' || $member->isRedacted() || $member->isDonorOnly()) {
				continue;
			}
			$key = mb_strtolower($email);
			$byEmail[$key] ??= array_values(array_filter(
				array_map($this->describeUser(...), $this->userManager->getByEmail($email)),
				static fn (array $account): bool => !isset($taken[$account['uid']]),
			));
			if ($byEmail[$key] !== []) {
				$result[(int)$member->getId()] = $byEmail[$key];
			}
		}
		return $result;
	}

	/**
	 * Verknüpft ein Mitglied mit einem Nextcloud-Konto – ausschließlich nach
	 * menschlicher Bestätigung (Spec §3.1); diese Methode wählt nichts selbst
	 * aus. 1:1-Identität „NC-Konto ist dieses Mitglied", kein Zugriffsrecht.
	 *
	 * Die neue Verknüpfung ist zunächst nur ausstehend (#295): sie gilt erst,
	 * wenn das Konto den Einmal-Link an die Mailadresse des Mitglieds bestätigt
	 * hat ({@see MemberLinkConfirmationService}). Ohne Mailadresse gibt es
	 * deshalb keine Verknüpfung. Ausnahme `$freshAccount`: ein Konto, das die
	 * Verwaltung für das Mitglied neu angelegt hat ({@see AccountHandoverService}),
	 * gilt sofort.
	 *
	 * @throws DoesNotExistException wenn es das Mitglied nicht (mehr) gibt
	 * @throws \InvalidArgumentException wenn das Konto nicht existiert oder schon verknüpft ist,
	 *                                   das Mitglied anonymisiert ist oder keine Mailadresse hat
	 */
	public function link(int $id, string $ncUserId, bool $freshAccount = false): Member {
		$member = $this->mapper->find($id);
		if ($member->isRedacted()) {
			throw new \InvalidArgumentException($this->l10n->t('Ein anonymisiertes Mitglied lässt sich nicht verknüpfen.'));
		}
		if ($member->isDonorOnly()) {
			throw new \InvalidArgumentException($this->l10n->t('Externe Spender lassen sich nicht mit einem Nextcloud-Konto verknüpfen.'));
		}
		if (!$freshAccount && trim((string)$member->getEmail()) === '') {
			throw new \InvalidArgumentException($this->l10n->t('Für dieses Mitglied ist keine Mailadresse hinterlegt. Der Bestätigungslink geht an diese Adresse – bitte zuerst eine hinterlegen.'));
		}
		if (!$this->userManager->userExists($ncUserId)) {
			throw new \InvalidArgumentException($this->l10n->t('Dieses Nextcloud-Konto gibt es nicht: %s', [$ncUserId]));
		}
		$existing = $this->mapper->findByNcUserId($ncUserId);
		if ($existing !== null && $existing->getId() !== $member->getId()) {
			throw new \InvalidArgumentException($this->l10n->t('Dieses Nextcloud-Konto ist bereits mit einem anderen Mitglied verknüpft: %s', [$existing->displayName()]));
		}
		if ($member->getNcUserId() !== $ncUserId) {
			MemberLinkConfirmationService::reset($member);
		}
		$member->setNcUserId($ncUserId);
		if ($freshAccount && !$member->isNcLinkConfirmed()) {
			MemberLinkConfirmationService::reset($member);
			$member->setNcLinkConfirmedAt((new \DateTime())->format('Y-m-d H:i:s')); // UTC-Zeitstempel (#263), wie MemberLinkConfirmationService
			$member = $this->mapper->update($member);
			$this->audit->log('Kontoverknüpfung ohne Bestätigung: Konto neu angelegt', 'member', $id, ['konto' => $ncUserId]);
			return $member;
		}
		return $this->mapper->update($member);
	}

	/**
	 * Löst nur die Verknüpfung – das Mitglied und seine Historie bleiben
	 * bestehen (Spec §2.2: „NC-Konto-Löschung leert nur nc_user_id").
	 *
	 * @throws DoesNotExistException wenn es das Mitglied nicht (mehr) gibt
	 */
	public function unlink(int $id): Member {
		$member = $this->mapper->find($id);
		$member->setNcUserId(null);
		MemberLinkConfirmationService::reset($member);
		return $this->mapper->update($member);
	}

	/**
	 * Findet das mit diesem NC-Konto verknüpfte Mitglied oder legt eines neu
	 * an (Anzeigename des Kontos, am ersten Leerzeichen gesplittet – siehe
	 * {@see splitLabel()}). Idempotent über nc_user_id, deshalb sowohl für
	 * die Migration (Version000138, je distinctem member_uid genau einmal)
	 * als auch den CSV-Import (MemberImportService, wiederholte Einläufe
	 * derselben Zeile) geeignet.
	 */
	public function findOrCreateByNcUserId(string $ncUserId): Member {
		$existing = $this->mapper->findByNcUserId($ncUserId);
		if ($existing !== null) {
			return $existing;
		}
		$user = $this->userManager->get($ncUserId);
		$member = $this->newMemberFromLabel($user?->getDisplayName() ?? $ncUserId);
		$member->setEmail($user?->getEMailAddress());
		$member->setNcUserId($ncUserId);
		return $this->mapper->insert($member);
	}

	/**
	 * Legt für einen freien Zahlernamen immer ein neues Mitglied an – anders
	 * als {@see findOrCreateByNcUserId()} bewusst ohne Abgleich: „CSV-Import
	 * legt nur an, gleicht nie ab" (Spec §3.1) gilt für Freitext-Zahler ohne
	 * Konto, weil Namensgleichheit kein verlässlicher Schlüssel ist. Für die
	 * Migration (Version000138) ruft der Aufrufer diese Methode genau einmal
	 * je distinctem member_label auf (Dedup dort, nicht hier).
	 */
	public function createFromLabel(string $label): Member {
		return $this->mapper->insert($this->newMemberFromLabel($label));
	}

	/**
	 * Gemeinsamer Kern von {@see findOrCreateByNcUserId()} und
	 * {@see createFromLabel()}: ein frisches, noch nicht gespeichertes
	 * Mitglied mit den aus dem Namen gesplitteten Stammdaten und den
	 * Default-Feldern (Beitritt heute). Der Aufrufer ergänzt danach, was ihn
	 * unterscheidet (email/nc_user_id bei einem NC-Konto), und speichert.
	 */
	private function newMemberFromLabel(string $label): Member {
		$split = self::splitLabel($label);
		$member = new Member();
		$member->setMemberType($split['type']);
		$member->setFirstName($split['firstName']);
		$member->setLastName($split['lastName']);
		$member->setOrganizationName($split['organizationName']);
		$member->setJoinedAt($this->clock->today());
		$member->setCreatedAt((new \DateTime())->format('Y-m-d H:i:s')); // UTC-Zeitstempel (#263)
		return $member;
	}

	/**
	 * Rechtsformen und Vereinsbezeichnungen, an denen ein Freitextname als
	 * Organisation zu erkennen ist (GmbH, gGmbH, mbH, UG, AG, KG, OHG, GbR,
	 * e. V./e.V./eV, eG, Stiftung, Genossenschaft). Groß-/Kleinschreibung ist
	 * egal. Gemeint ist immer ein eigenes Wort: „Wagner" enthält kein „AG", „Egon"
	 * kein „eG". Nur „Stiftung" und „Genossenschaft" gelten auch als Wortende
	 * („Bürgerstiftung", „Baugenossenschaft"). „e. V." gilt nur mit Punkt nach dem
	 * „e" (oder zusammengeschrieben als „eV"); Initialen mit Punkten („Karl E. V.
	 * Müller") lassen sich davon nicht unterscheiden und werden zur Organisation.
	 */
	private const LEGAL_FORM_PATTERN = '/(?<![\p{L}\p{N}])(?:(?:gGmbH|GmbH|mbH|UG|AG|KG|OHG|GbR|eG|eV|e\.\s?V\.?)|\p{L}*(?:Stiftung|Genossenschaft))(?![\p{L}\p{N}])/iu';

	/**
	 * Ob ein Freitextname nach einer Organisation aussieht: er nennt eine
	 * Rechtsform (siehe {@see LEGAL_FORM_PATTERN}). Rein heuristisch – ob ein Name
	 * ohne Rechtsform und ohne Leerzeichen („Musikverein") eine Organisation ist,
	 * entscheidet {@see splitLabel()}.
	 */
	public static function looksLikeOrganization(string $name): bool {
		return preg_match(self::LEGAL_FORM_PATTERN, $name) === 1;
	}

	/**
	 * Split-Heuristik für einen Freitext-Zahlernamen (Spec §3.1 „Umbaupfad"):
	 * Nennt der Name eine Rechtsform (GmbH, e. V., Stiftung …, siehe
	 * {@see looksLikeOrganization()}) oder enthält er kein Leerzeichen, ist er eine
	 * Organisation; sonst eine Person (Split am ersten Leerzeichen in Vor-/Nachname).
	 * Bewusst eine reine, abhängigkeitsfreie Funktion – sowohl von der Migration
	 * als auch von {@see findOrCreateByNcUserId()}/{@see createFromLabel()} und dem
	 * CSV-Import genutzt, und direkt unit-testbar ohne Mock-Aufwand.
	 *
	 * @return array{type:string, firstName:?string, lastName:?string, organizationName:?string}
	 */
	public static function splitLabel(string $label): array {
		$label = trim($label);
		$space = strpos($label, ' ');
		if ($space === false || self::looksLikeOrganization($label)) {
			return ['type' => Member::TYPE_ORGANIZATION, 'firstName' => null, 'lastName' => null, 'organizationName' => $label];
		}
		return [
			'type' => Member::TYPE_PERSON,
			'firstName' => trim(substr($label, 0, $space)),
			'lastName' => trim(substr($label, $space + 1)),
			'organizationName' => null,
		];
	}

	/**
	 * @param array<string, mixed> $data
	 * @throws \InvalidArgumentException bei ungültigen Eingaben
	 */
	private function applyStammdaten(Member $member, array $data): void {
		$type = (string)($data['memberType'] ?? Member::TYPE_PERSON);
		if (!in_array($type, Member::TYPES, true)) {
			throw new \InvalidArgumentException($this->l10n->t('Ungültiger Mitgliedstyp: %s', [$type]));
		}
		$member->setMemberType($type);

		if ($type === Member::TYPE_PERSON) {
			$lastName = trim((string)($data['lastName'] ?? ''));
			if ($lastName === '') {
				throw new \InvalidArgumentException($this->l10n->t('Bei einer Person ist der Nachname Pflicht.'));
			}
			$member->setFirstName($this->nullIfEmpty($data['firstName'] ?? null));
			$member->setLastName($lastName);
			$member->setOrganizationName(null);
			$member->setBirthDate($this->normalizeBirthDate($data['birthDate'] ?? null));
		} else {
			$organizationName = trim((string)($data['organizationName'] ?? ''));
			if ($organizationName === '') {
				throw new \InvalidArgumentException($this->l10n->t('Bei einer Organisation ist der Name Pflicht.'));
			}
			$member->setFirstName(null);
			$member->setLastName(null);
			$member->setOrganizationName($organizationName);
			$member->setBirthDate(null);
		}

		$member->setEmail($this->normalizeEmail($data['email'] ?? null));
		$member->setPhone($this->nullIfEmpty($data['phone'] ?? null));
		$member->setStreet($this->nullIfEmpty($data['street'] ?? null));
		$member->setPostalCode($this->nullIfEmpty($data['postalCode'] ?? null));
		$member->setCity($this->nullIfEmpty($data['city'] ?? null));
		$member->setCountry($this->normalizeCountry($data['country'] ?? null));
		$member->setMemberNumber($this->normalizeMemberNumber($data['memberNumber'] ?? null, $member));
		$member->setJoinedAt($this->requireDate(
			(string)($data['joinedAt'] ?? $this->clock->today()),
			$this->l10n->t('Ungültiges Beitrittsdatum (erwartet JJJJ-MM-TT).'),
		));
		$member->setInternalNote($this->nullIfEmpty($data['internalNote'] ?? null));
		if (($data['donorOnly'] ?? null) !== null) {
			$this->applyDonorOnly($member, (bool)$data['donorOnly']);
		}
		// Zusatzfelder (#320): ohne Angabe bleiben die gespeicherten Werte stehen.
		if (is_array($data['customFields'] ?? null)) {
			$this->memberFields->applyValues($member, $data['customFields']);
		}
		$this->memberFields->assertMandatory($member);
	}

	/**
	 * Mitglied oder externer Spender (#406). Zum Spender wird nur, wer weder ein
	 * verknüpftes Konto (der Self-Service ist für Mitglieder) noch eine
	 * laufende Beitragszuweisung hat.
	 *
	 * @throws \InvalidArgumentException
	 */
	private function applyDonorOnly(Member $member, bool $donorOnly): void {
		if ($donorOnly && !$member->isDonorOnly() && $member->getId() !== null) {
			if ((string)$member->getNcUserId() !== '') {
				throw new \InvalidArgumentException($this->l10n->t('Bitte zuerst die Verknüpfung mit dem Nextcloud-Konto lösen: Externe Spender haben keinen Self-Service.'));
			}
			$today = $this->clock->today();
			foreach ($this->assignmentMapper->findByMember((int)$member->getId()) as $assignment) {
				if (!$assignment->isDonation() && ($assignment->getValidTo() === null || $assignment->getValidTo() >= $today)) {
					throw new \InvalidArgumentException($this->l10n->t('Bitte zuerst die laufende Beitragszuweisung beenden: Externe Spender zahlen keinen Beitrag.'));
				}
			}
		}
		$member->setDonorOnly($donorOnly ? 1 : 0);
	}

	/** @throws \InvalidArgumentException wenn es kein Datum ist oder in der Zukunft liegt */
	private function normalizeBirthDate(mixed $birthDate): ?string {
		$birthDate = $this->nullIfEmpty($birthDate);
		if ($birthDate === null) {
			return null;
		}
		$birthDate = $this->requireDate($birthDate, $this->l10n->t('Ungültiges Geburtsdatum (erwartet JJJJ-MM-TT).'));
		if ($birthDate > $this->clock->today()) {
			throw new \InvalidArgumentException($this->l10n->t('Das Geburtsdatum darf nicht in der Zukunft liegen.'));
		}
		return $birthDate;
	}

	private function nullIfEmpty(mixed $value): ?string {
		$value = trim((string)$value);
		return $value === '' ? null : $value;
	}

	/**
	 * Das Land als zweistelliger ISO-3166-1-Code („DE“), in Großbuchstaben; leer = kein Land.
	 * Die Oberfläche bietet eine Auswahl an, die Schnittstelle prüft trotzdem selbst
	 * (die Spalte fasst genau zwei Zeichen).
	 *
	 * @throws \InvalidArgumentException wenn der Wert kein zweistelliger Ländercode ist
	 */
	private function normalizeCountry(mixed $country): ?string {
		$country = $this->nullIfEmpty($country);
		if ($country === null) {
			return null;
		}
		$country = strtoupper($country);
		if (preg_match('/^[A-Z]{2}$/', $country) !== 1) {
			throw new \InvalidArgumentException($this->l10n->t('Das Land muss als zweistelliger Ländercode angegeben werden (z. B. DE).'));
		}
		return $country;
	}

	private function normalizeEmail(mixed $email): ?string {
		$email = trim((string)$email);
		if ($email === '') {
			return null;
		}
		if (!EmailValidator::isValid($email)) {
			throw new \InvalidArgumentException($this->l10n->t('Die E-Mail-Adresse ist ungültig: %s', [$email]));
		}
		return $email;
	}

	/**
	 * member_number wird nie automatisch vergeben (Spec §2.2) – hier wird nur
	 * geprüft und normalisiert, was der Verein eingegeben hat. Eindeutigkeit
	 * für "gesetzt" übernimmt bereits der Unique-Index auf der nullable
	 * Spalte (siehe Migration 000137); die Prüfung hier liefert nur die
	 * verständliche Fehlermeldung statt eines rohen DB-Fehlers.
	 */
	private function normalizeMemberNumber(mixed $memberNumber, Member $member): ?string {
		$memberNumber = trim((string)$memberNumber);
		if ($memberNumber === '') {
			return null;
		}
		$existing = $this->mapper->findByMemberNumber($memberNumber);
		if ($existing !== null && $existing->getId() !== $member->getId()) {
			throw new \InvalidArgumentException($this->l10n->t('Diese Mitgliedsnummer ist schon vergeben: %s', [$memberNumber]));
		}
		return $memberNumber;
	}

	private function requireDate(string $date, string $errorMessage): string {
		$date = trim($date);
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
			throw new \InvalidArgumentException($errorMessage);
		}
		return $date;
	}
}
