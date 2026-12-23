<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Assignment;
use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Db\ContributionGroupMapper;
use OCA\Vereinsbuchhaltung\Db\Mandate;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Service\ClubMailBranding;
use OCA\Vereinsbuchhaltung\Service\ContributionCycleSettings;
use OCA\Vereinsbuchhaltung\Service\ContributionPreNotificationService;
use OCA\Vereinsbuchhaltung\Service\DirectDebitEligibilityResolver;
use OCA\Vereinsbuchhaltung\Service\PreNotificationTemplate;
use OCA\Vereinsbuchhaltung\Service\RecipientL10n;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use OCP\Mail\IEMailTemplate;
use OCP\Mail\IMailer;
use OCP\Mail\IMessage;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Die neue, gebündelte Vorabinfo (Spec §3.5/§3.11 T31, Issue #70) – siehe
 * Klassendoc von {@see ContributionPreNotificationService}: ein
 * Rendering-Pfad je Mitglied (auch bei nur einer Position), setzt
 * `prenotified_at` nur bei erfolgreichem Versand.
 */
class ContributionPreNotificationServiceTest extends TestCase {

	private OpenItemMapper&MockObject $openItems;
	private MandateMapper&MockObject $mandates;
	private MemberMapper&MockObject $members;
	private AssignmentMapper&MockObject $assignments;
	private ContributionGroupMapper&MockObject $groups;
	private IUserManager&MockObject $userManager;
	private IMailer&MockObject $mailer;
	/** @var array<string,string> */
	private array $configStore = [];
	/** @var array<int, string> vermerkte Vorabinfos je Forderung (prenotified_at in der Datenbank) */
	private array $updated = [];

	protected function setUp(): void {
		$this->configStore = [];
		$this->updated = [];
		$this->openItems = $this->createMock(OpenItemMapper::class);
		$this->mandates = $this->createMock(MandateMapper::class);
		$this->members = $this->createMock(MemberMapper::class);
		$this->assignments = $this->createMock(AssignmentMapper::class);
		$this->groups = $this->createMock(ContributionGroupMapper::class);
		$this->userManager = $this->createMock(IUserManager::class);
		$this->mailer = $this->createMock(IMailer::class);

		// Bedingter Vermerk wie in der Datenbank: nur, wenn noch keiner gesetzt ist (Issue #449).
		$this->openItems->method('claimPrenotification')->willReturnCallback(function (int $id, string $at): bool {
			if (isset($this->updated[$id])) {
				return false;
			}
			$this->updated[$id] = $at;
			return true;
		});
		$this->openItems->method('releasePrenotification')->willReturnCallback(function (int $id, string $at): void {
			if (($this->updated[$id] ?? null) === $at) {
				unset($this->updated[$id]);
			}
		});
	}

	/**
	 * Ob das Testmitglied ein einzugsfähiges Mandat hat - explizit pro Test
	 * aufzurufen (nicht in setUp()): mehrfach konfigurierte `method()`-Stubs
	 * ohne unterscheidendes `with()` lassen bei PHPUnit den ZUERST
	 * konfigurierten gewinnen, ein spaeteres Überschreiben in einem
	 * Einzeltest griffe also nicht.
	 */
	private function setMandateActive(bool $active): void {
		if (!$active) {
			$this->mandates->method('findLiveByMember')->willReturn([]);
			return;
		}
		$mandate = new Mandate();
		$mandate->setStatus(Mandate::STATUS_ACTIVE);
		$mandate->setMandateReference('M-1');
		$this->mandates->method('findLiveByMember')->willReturn([$mandate]);
	}

	private function member(int $id = 7, string $email = 'max@example.org'): Member {
		$m = new Member();
		$m->setId($id);
		$m->setFirstName('Max');
		$m->setLastName('Mustermann');
		$m->setEmail($email);
		return $m;
	}

	private function claim(int $id, int $memberId, string $dueDate, int $amountCents = 1000): OpenItem {
		$item = new OpenItem();
		$item->setId($id);
		$item->setMemberId($memberId);
		$item->setType(OpenItem::TYPE_CONTRIBUTION);
		$item->setStatus('open');
		$item->setDescription('Basisbeitrag');
		$item->setAmountCents($amountCents);
		$item->setDueDate($dueDate);
		$item->setPeriodStart('2026-01-01');
		$item->setPeriodEnd('2026-12-31');
		return $item;
	}

	/**
	 * @param array<string,string> $failedRecipients leer = erfolgreich zugestellt
	 * @return IMessage&MockObject
	 */
	private function stubMailer(array $failedRecipients = []): IMessage&MockObject {
		return $this->stubMailerWith(static fn (): array => $failedRecipients);
	}

	/**
	 * @param \Closure(): array<string,string> $send Ergebnis von IMailer::send()
	 * @return IMessage&MockObject
	 */
	private function stubMailerWith(\Closure $send): IMessage&MockObject {
		$template = $this->createMock(IEMailTemplate::class);
		$template->method('renderSubject')->willReturn('Bevorstehender Lastschrifteinzug von Verein');
		$this->mailer->method('createEMailTemplate')->willReturn($template);

		$message = $this->createMock(IMessage::class);
		$message->method('setTo')->willReturnSelf();
		$message->method('setSubject')->willReturnSelf();
		$message->method('useTemplate')->willReturnSelf();
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->method('send')->willReturnCallback($send);
		return $message;
	}

	private function service(string $today, ?RecipientL10n $recipientL10n = null): ContributionPreNotificationService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '') => array_key_exists($key, $this->configStore) ? $this->configStore[$key] : $default,
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		// Die Sprache des Empfängers ist hier immer die des Mocks: Du/Sie und Sprache prüft RecipientL10nTest.
		$recipient = $this->createMock(RecipientL10n::class);
		$recipient->method('forMemberAddressed')->willReturn($l10n);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime($today));

		return new ContributionPreNotificationService(
			$this->openItems,
			$this->mandates,
			$this->members,
			new DirectDebitEligibilityResolver($this->assignments, $this->mandates),
			$this->userManager,
			$this->mailer,
			$config,
			new ContributionCycleSettings($config),
			$time,
			$this->createMock(LoggerInterface::class),
			$recipientL10n ?? $recipient,
			$this->createMock(ClubMailBranding::class),
			new PreNotificationTemplate($config, $l10n),
			$this->assignments,
			$this->groups,
		);
	}

	public function testBuendeltMehrerePositionenDesselbenMitgliedsInEinerMail(): void {
		$this->setMandateActive(true);
		$claim1 = $this->claim(1, 7, '2026-01-15');
		$claim2 = $this->claim(2, 7, '2026-01-05'); // frueher faellig - muss trotzdem als erste Position erscheinen
		$this->openItems->method('findClaimsAwaitingPrenotification')->willReturn([$claim1, $claim2]);
		$this->members->method('findOrNull')->with(7)->willReturn($this->member());

		$this->mailer->expects($this->once())->method('createMessage');
		$this->stubMailer();

		$result = $this->service('2025-12-25')->sendDue();

		$this->assertSame(['sent' => 1, 'skipped' => 0, 'failed' => 0], $result);
		$this->assertSame([1, 2], array_keys($this->updated));
		$this->assertNotNull($claim1->getPrenotifiedAt());
		$this->assertNotNull($claim2->getPrenotifiedAt());
	}

	/** Issue #449: der Vermerk steht vor dem Versand – ein Abbruch dazwischen verschickt die Vorabinfo nicht doppelt. */
	public function testVermerkStehtVorDemVersand(): void {
		$this->setMandateActive(true);
		$this->openItems->method('findClaimsAwaitingPrenotification')->willReturn([$this->claim(1, 7, '2026-01-05')]);
		$this->members->method('findOrNull')->with(7)->willReturn($this->member());
		$this->stubMailerWith(function (): array {
			$this->assertArrayHasKey(1, $this->updated, 'beim Versand ist die Vorabinfo schon vermerkt');
			return [];
		});

		$this->assertSame(['sent' => 1, 'skipped' => 0, 'failed' => 0], $this->service('2025-12-25')->sendDue());
	}

	/** Hat ein paralleler Lauf die Forderung schon vermerkt, geht keine zweite Mail raus. */
	public function testParallelerLaufVerschicktNichtDoppelt(): void {
		$this->setMandateActive(true);
		$this->openItems->method('findClaimsAwaitingPrenotification')->willReturn([$this->claim(1, 7, '2026-01-05')]);
		$this->members->method('findOrNull')->with(7)->willReturn($this->member());
		$this->updated[1] = '2025-12-25T00:00:00+00:00';
		$this->mailer->expects($this->never())->method('send');

		$this->assertSame(['sent' => 0, 'skipped' => 1, 'failed' => 0], $this->service('2025-12-25')->sendDue());
	}

	/** Bricht der Versand mit einer Ausnahme ab, wird der Vermerk zurückgenommen. */
	public function testAusnahmeBeimVersandNimmtDenVermerkZurueck(): void {
		$this->setMandateActive(true);
		$this->openItems->method('findClaimsAwaitingPrenotification')->willReturn([$this->claim(1, 7, '2026-01-05')]);
		$this->members->method('findOrNull')->with(7)->willReturn($this->member());
		$this->stubMailerWith(static function (): array {
			throw new \RuntimeException('SMTP weg');
		});

		$this->assertSame(['sent' => 0, 'skipped' => 0, 'failed' => 1], $this->service('2025-12-25')->sendDue());
		$this->assertSame([], $this->updated);
	}

	public function testOhneEmpfaengerAdresseWirdUebersprungenOhneMarkierung(): void {
		$this->setMandateActive(true);
		$claim = $this->claim(1, 7, '2026-01-05');
		$this->openItems->method('findClaimsAwaitingPrenotification')->willReturn([$claim]);
		$this->members->method('findOrNull')->with(7)->willReturn($this->member(7, ''));
		$this->userManager->method('get')->willReturn(null);
		$this->mailer->expects($this->never())->method('createMessage');

		$result = $this->service('2025-12-25')->sendDue();

		$this->assertSame(['sent' => 0, 'skipped' => 1, 'failed' => 0], $result);
		$this->assertCount(0, $this->updated);
	}

	public function testFehlgeschlagenerVersandSetztKeinPrenotifiedAt(): void {
		$this->setMandateActive(true);
		$claim = $this->claim(1, 7, '2026-01-05');
		$this->openItems->method('findClaimsAwaitingPrenotification')->willReturn([$claim]);
		$this->members->method('findOrNull')->with(7)->willReturn($this->member());

		$this->stubMailer(['max@example.org' => 'abgelehnt']);

		$result = $this->service('2025-12-25')->sendDue();

		$this->assertSame(['sent' => 0, 'skipped' => 0, 'failed' => 1], $result);
		$this->assertCount(0, $this->updated);
	}

	public function testForderungOhneEinzugsfaehigesMandatBleibtAussenVor(): void {
		$this->setMandateActive(false);
		$claim = $this->claim(1, 7, '2026-01-05');
		$this->openItems->method('findClaimsAwaitingPrenotification')->willReturn([$claim]);
		$this->mailer->expects($this->never())->method('createMessage');

		$result = $this->service('2025-12-25')->sendDue();

		$this->assertSame(['sent' => 0, 'skipped' => 0, 'failed' => 0], $result);
	}

	// --- Sprache des Empfängers: Du, Sie oder Englisch (Issue #106, Spec §1.4/§3.11) --------------

	/** Ein IL10N, der wie Nextcloud aus l10n/<Sprache>.json übersetzt: Treffer aus dem Bündel, sonst der Quelltext. */
	private function bundleL10n(string $language): IL10N {
		$path = dirname(__DIR__, 2) . '/l10n/' . $language . '.json';
		$translations = is_file($path) ? (json_decode((string)file_get_contents($path), true)['translations'] ?? []) : [];
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($translations[$text] ?? $text, $parameters));
		return $l10n;
	}

	/** Das echte {@see RecipientL10n} über eine Factory mit den Bündeln von en, de (Du) und de_DE (Sie). */
	private function recipientWithAccountLanguage(?string $accountLanguage): RecipientL10n {
		$factory = $this->createMock(IFactory::class);
		$factory->method('languageExists')->willReturnCallback(static fn (?string $app, string $lang): bool => in_array($lang, ['en', 'de', 'de_DE'], true));
		$factory->method('get')->willReturnCallback(fn (string $app, ?string $lang = null): IL10N => $this->bundleL10n((string)$lang));
		$factory->method('getUserLanguage')->willReturn((string)$accountLanguage);
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($this->createMock(IUser::class));
		return new RecipientL10n($factory, $userManager);
	}

	/** @return list<string> die Absätze der verschickten Mail */
	private function sentBodyTexts(?string $accountLanguage): array {
		$this->setMandateActive(true);
		$this->openItems->method('findClaimsAwaitingPrenotification')->willReturn([$this->claim(1, 7, '2026-01-15')]);
		$member = $this->member();
		$member->setNcUserId($accountLanguage === null ? null : 'anna');
		// Bestätigte Verknüpfung (#295): nur sie zählt für Mail, Sprache und Activity.
		$member->setNcLinkConfirmedAt('2026-01-01 00:00:00');
		$this->members->method('findOrNull')->with(7)->willReturn($member);

		$bodies = [];
		$template = $this->createMock(IEMailTemplate::class);
		$template->method('addBodyText')->willReturnCallback(function (string $text) use (&$bodies): void {
			$bodies[] = $text;
		});
		$template->method('renderSubject')->willReturn('Betreff');
		$this->mailer->method('createEMailTemplate')->willReturn($template);
		$message = $this->createMock(IMessage::class);
		$message->method('setTo')->willReturnSelf();
		$message->method('setSubject')->willReturnSelf();
		$message->method('useTemplate')->willReturnSelf();
		$this->mailer->method('createMessage')->willReturn($message);
		$this->mailer->method('send')->willReturn([]);

		$this->service('2025-12-25', $this->recipientWithAccountLanguage($accountLanguage))->sendDue();
		return $bodies;
	}

	public function testMitgliedMitKontoAufInformellemDeutschBekommtDieDuFassung(): void {
		$bodies = $this->sentBodyTexts('de');

		$this->assertContains('Hallo Max Mustermann,', $bodies);
		$this->assertContains('Bitte sorge für ausreichende Deckung deines Kontos. Bei Fragen wende dich an den Vorstand.', $bodies);
		$this->assertDoesNotMatchRegularExpression('/\b(Sie|Ihr\w*|Ihnen)\b/', implode("\n", $bodies), 'in der Du-Fassung bleibt keine förmliche Anrede');
	}

	public function testMitgliedMitKontoAufFoermlichemDeutschBekommtSie(): void {
		$bodies = $this->sentBodyTexts('de_DE');

		$this->assertContains('Guten Tag Max Mustermann,', $bodies);
		$this->assertContains('Bitte sorgen Sie für ausreichende Deckung Ihres Kontos. Bei Fragen wenden Sie sich an den Vorstand.', $bodies);
	}

	public function testMitgliedOhneKontoBekommtSieAuchWennDieInstanzAufDuStehtUndImCronKeinNutzerAngemeldetIst(): void {
		// Ohne verknüpftes Konto gibt es keine Sprache des Empfängers; die Quelltexte sind Sie.
		$bodies = $this->sentBodyTexts(null);

		$this->assertContains('Guten Tag Max Mustermann,', $bodies);
		$this->assertContains('Bitte sorgen Sie für ausreichende Deckung Ihres Kontos. Bei Fragen wenden Sie sich an den Vorstand.', $bodies);
	}

	public function testMitgliedMitEnglischemKontoBekommtEnglisch(): void {
		$bodies = $this->sentBodyTexts('en');

		$this->assertContains('Hello Max Mustermann,', $bodies);
		$this->assertContains('Please make sure your account has sufficient funds. If you have any questions, contact the board.', $bodies);
		$this->assertDoesNotMatchRegularExpression('/[äöüß]|\bund\b|\bIhr\b/u', implode("\n", array_filter($bodies, static fn (string $text): bool => !str_starts_with($text, '– '))), 'ein englischer Empfänger sieht keine deutschen Reste');
	}

	// --- Eigene Vorlage und Bündelung (Issue #405) ------------------------------------------------

	/**
	 * Verschickt für die Forderungen und sammelt je Mail Empfänger, Betreff und Absätze.
	 *
	 * @param OpenItem[] $claims
	 * @param array<int, Member> $members
	 * @param array<int, Mandate> $mandates
	 * @return list<array{to:array<string,string>, subject:string, body:string}>
	 */
	private function sendAndCollect(array $claims, array $members, array $mandates): array {
		$this->openItems->method('findClaimsAwaitingPrenotification')->willReturn($claims);
		$this->members->method('findOrNull')->willReturnCallback(static fn (int $id): ?Member => $members[$id] ?? null);
		$this->mandates->method('findLiveByMember')->willReturnCallback(static fn (int $id): array => isset($mandates[$id]) ? [$mandates[$id]] : []);
		$mails = [];
		$current = -1;
		$this->mailer->method('createEMailTemplate')->willReturnCallback(function () use (&$mails, &$current): IEMailTemplate {
			$mails[++$current] = ['to' => [], 'subject' => '', 'body' => ''];
			$index = $current;
			$template = $this->createMock(IEMailTemplate::class);
			$template->method('setSubject')->willReturnCallback(function (string $s) use (&$mails, $index): void {
				$mails[$index]['subject'] = $s;
			});
			$template->method('addBodyText')->willReturnCallback(function (string $html, $plain = '') use (&$mails, $index): void {
				$mails[$index]['body'] .= ($plain !== '' ? $plain : $html) . "\n\n";
			});
			return $template;
		});
		$this->mailer->method('createMessage')->willReturnCallback(function () use (&$mails, &$current): IMessage {
			$message = $this->createMock(IMessage::class);
			$message->method('setTo')->willReturnCallback(function (array $to) use (&$mails, &$current, $message): IMessage {
				$mails[$current]['to'] = $to;
				return $message;
			});
			return $message;
		});
		$this->mailer->method('send')->willReturn([]);
		$this->service('2025-12-25', $this->recipientWithAccountLanguage(null))->sendDue();
		return $mails;
	}

	private function mandate(string $reference, string $iban, string $holder): Mandate {
		$mandate = new Mandate();
		$mandate->setStatus(Mandate::STATUS_ACTIVE);
		$mandate->setMandateReference($reference);
		$mandate->setIban($iban);
		$mandate->setAccountHolder($holder);
		return $mandate;
	}

	public function testEigeneVorlageMitAllenPlatzhaltern(): void {
		$this->configStore = [
			'club_name' => 'Turnverein',
			'sepa_creditor_id' => 'DE98ZZZ09999999999',
			PreNotificationTemplate::KEY_ADDRESS => 'du',
			PreNotificationTemplate::KEY_SUBJECT => 'Einzug am {faelligkeit}',
			PreNotificationTemplate::KEY_BODY => "Hallo {vorname},\n\nwir buchen ab:\n\n{positionen}\n\nZusammen {summe}, Mandat {mandatsreferenz}, {glaeubiger_id}, Konto {iban}. Änderungen bis {aenderungsfrist}.\n\nDein {verein}",
			PreNotificationTemplate::KEY_CHANGE_DAYS => '7',
		];
		$mails = $this->sendAndCollect(
			[$this->claim(1, 7, '2026-01-15', 1000), $this->claim(2, 7, '2026-01-20', 550)],
			[7 => $this->member()],
			[7 => $this->mandate('M-1', 'DE89370400440532013000', 'Max Mustermann')],
		);

		$this->assertCount(1, $mails);
		$this->assertSame('Einzug am 15.01.2026', $mails[0]['subject']);
		$this->assertStringContainsString('Hallo Max,', $mails[0]['body']);
		$this->assertStringContainsString('Zusammen 15,50 €, Mandat M-1, DE98ZZZ09999999999', $mails[0]['body']);
		$this->assertStringContainsString('Änderungen bis 08.01.2026.', $mails[0]['body']);
		$this->assertStringContainsString('3000', $mails[0]['body']);
		$this->assertStringNotContainsString('DE89370400440532013000', $mails[0]['body'], 'die IBAN erscheint nur maskiert');
		$this->assertStringNotContainsString('{', $mails[0]['body']);
		// Was der Text nennt, steht nicht doppelt da.
		$this->assertSame(1, substr_count($mails[0]['body'], 'DE98ZZZ09999999999'));
	}

	public function testFehlendePflichtangabenStehenTrotzdemInDerMail(): void {
		$this->configStore = [
			'sepa_creditor_id' => 'DE98ZZZ09999999999',
			PreNotificationTemplate::KEY_SUBJECT => 'Einzug',
			PreNotificationTemplate::KEY_BODY => "Guten Tag,\n\n{positionen}",
		];
		$mails = $this->sendAndCollect([$this->claim(1, 7, '2026-01-15')], [7 => $this->member()], [7 => $this->mandate('M-1', 'DE89370400440532013000', 'Max Mustermann')]);

		$this->assertStringContainsString('Mandatsreferenz: M-1', $mails[0]['body']);
		$this->assertStringContainsString('Gläubiger-Identifikationsnummer: DE98ZZZ09999999999', $mails[0]['body']);
	}

	public function testVorlageDerBeitragsgruppeGehtVor(): void {
		$this->configStore = [PreNotificationTemplate::KEY_SUBJECT => 'Allgemein', PreNotificationTemplate::KEY_BODY => '{positionen}'];
		$claim = $this->claim(1, 7, '2026-01-15');
		$claim->setAssignmentId(5);
		$assignment = new Assignment();
		$assignment->setGroupId(3);
		$assignment->setPaymentMethod(Assignment::PAYMENT_METHOD_DIRECT_DEBIT);
		$group = new ContributionGroup();
		$group->setPrenotifySubject('Jugendabteilung');
		$group->setPrenotifyBody('Liebe Eltern! {positionen}');
		$this->assignments->method('find')->willReturn($assignment);
		$this->groups->method('find')->with(3)->willReturn($group);

		$mails = $this->sendAndCollect([$claim], [7 => $this->member()], [7 => $this->mandate('M-1', 'DE89370400440532013000', 'Max Mustermann')]);

		$this->assertSame('Jugendabteilung', $mails[0]['subject']);
		$this->assertStringContainsString('Liebe Eltern!', $mails[0]['body']);
	}

	/** @return array{0: OpenItem[], 1: array<int, Member>, 2: array<int, Mandate>} Elternteil und Kind mit einem Konto */
	private function family(string $childEmail = 'MAX@example.org', string $childHolder = 'Max Mustermann'): array {
		$child = $this->member(8, $childEmail);
		$child->setFirstName('Lena');
		return [
			[$this->claim(1, 7, '2026-01-15', 1000), $this->claim(2, 8, '2026-01-15', 500)],
			[7 => $this->member(), 8 => $child],
			[7 => $this->mandate('M-1', 'DE89370400440532013000', 'Max Mustermann'), 8 => $this->mandate('M-2', 'DE89 3704 0044 0532 0130 00', $childHolder)],
		];
	}

	public function testBuendeltGleichesKontoUndGleicheAdresse(): void {
		$this->configStore = [PreNotificationTemplate::KEY_BUNDLE => '1'];
		$mails = $this->sendAndCollect(...$this->family());

		$this->assertCount(1, $mails);
		$this->assertStringContainsString('Max Mustermann (Mandatsreferenz M-1):', $mails[0]['body']);
		$this->assertStringContainsString('Lena Mustermann (Mandatsreferenz M-2):', $mails[0]['body']);
		$this->assertStringContainsString('Zusammen: 15,00 €', $mails[0]['body']);
		$this->assertSame([1, 2], array_keys($this->updated));
	}

	public function testOhneEinstellungKeineBuendelung(): void {
		$this->assertCount(2, $this->sendAndCollect(...$this->family()));
	}

	public function testAndereAdresseWirdNichtGebuendelt(): void {
		$this->configStore = [PreNotificationTemplate::KEY_BUNDLE => '1'];
		$this->assertCount(2, $this->sendAndCollect(...$this->family('lena@example.org')));
	}

	public function testAndererKontoinhaberWirdNichtGebuendelt(): void {
		$this->configStore = [PreNotificationTemplate::KEY_BUNDLE => '1'];
		$this->assertCount(2, $this->sendAndCollect(...$this->family(childHolder: 'Erika Beispiel')));
	}
}
