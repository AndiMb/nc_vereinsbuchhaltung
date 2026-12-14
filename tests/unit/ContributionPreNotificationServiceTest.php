<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\AssignmentMapper;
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
		$recipient->method('forMember')->willReturn($l10n);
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
}
