<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\AttachmentStorageService;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\ClubClock;
use OCA\Vereinsbuchhaltung\Service\MailInbox\ImapClient;
use OCA\Vereinsbuchhaltung\Service\MailInbox\ImapConnector;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxException;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxNotifier;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxService;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxSettings;
use OCA\Vereinsbuchhaltung\Service\RevisionService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\InvalidContentException;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use OCP\Security\ICrypto;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** Abruf des Rechnungspostfachs (#402): was geholt, gemerkt, übersprungen und gemeldet wird. */
class MailInboxServiceTest extends TestCase {

	private const LOGIN = ['enabled' => true, 'host' => 'imap.example.org', 'port' => 993, 'security' => 'tls', 'user' => 'kasse', 'mailbox' => 'INBOX', 'senders' => []];

	/** @var array<string, mixed> */
	private array $store = [];
	/** @var array<int, string> UID => Nachricht */
	private array $mails = [];
	private int $uidValidity = 7;
	/** @var list<string> abgelegte Dateien */
	private array $files = [];
	private int $now = 1_000_000;
	private bool $folderExists = true;
	private ?\Throwable $storeError = null;
	private ?\Throwable $connectError = null;
	/** @var list<string> Passwörter, mit denen verbunden wurde */
	private array $passwords = [];
	private MailInboxNotifier&MockObject $notifier;
	private ILockingProvider&MockObject $locks;
	private MailInboxSettings $settings;
	private MailInboxService $service;

	protected function setUp(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $a, string $k, string $d = ''): string => $this->store[$k] ?? $d);
		$config->method('getValueArray')->willReturnCallback(fn (string $a, string $k, array $d = []): array => $this->store[$k] ?? $d);
		$set = function (string $a, string $k, mixed $v): bool {
			$this->store[$k] = $v;
			return true;
		};
		$config->method('setValueString')->willReturnCallback($set);
		$config->method('setValueArray')->willReturnCallback($set);
		$crypto = $this->createMock(ICrypto::class);
		$crypto->method('encrypt')->willReturnCallback(static fn (string $s): string => 'enc:' . $s);
		$crypto->method('decrypt')->willReturnCallback(static fn (string $s): string => substr($s, 4));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $s, array $p = []): string => $p === [] ? $s : vsprintf($s, $p));
		$this->settings = new MailInboxSettings($config, $crypto, $l10n);

		$client = $this->createMock(ImapClient::class);
		$client->method('examine')->willReturnCallback(fn (): array => ['uidValidity' => $this->uidValidity, 'uidNext' => ($this->mails === [] ? 0 : max(array_keys($this->mails))) + 1]);
		$client->method('uidsAfter')->willReturnCallback(fn (int $last): array => array_values(array_filter(array_keys($this->mails), static fn (int $u): bool => $u > $last)));
		$client->method('size')->willReturnCallback(fn (int $uid): int => $this->mails[$uid] === 'RIESIG' ? MailInboxService::MAX_MESSAGE_BYTES + 1 : strlen($this->mails[$uid]));
		$client->method('message')->willReturnCallback(function (int $uid): string {
			if ($this->mails[$uid] === 'ABBRUCH') {
				throw new MailInboxException(MailInboxException::PROTOCOL);
			}
			return $this->mails[$uid];
		});
		$connector = $this->createMock(ImapConnector::class);
		$connector->method('open')->willReturnCallback(function (array $account, string $password) use ($client): ImapClient {
			$this->passwords[] = $password;
			if ($this->connectError !== null) {
				throw $this->connectError;
			}
			return $client;
		});

		$storage = $this->createMock(AttachmentStorageService::class);
		$storage->method('watchFolder')->willReturnCallback(fn (): ?Folder => $this->folderExists ? $this->createMock(Folder::class) : null);
		$storage->method('putInWatchFolder')->willReturnCallback(function (string $folder, string $name, string $content): File {
			if (str_contains($content, 'VIRUS')) {
				throw new InvalidContentException('Virus');
			}
			if (str_starts_with($name, 'aux')) {
				throw new \RuntimeException('verbotener Name');
			}
			if ($this->storeError !== null && str_contains($content, 'ZWEITE')) {
				throw $this->storeError;
			}
			$path = $folder . '/' . $name;
			$this->files[] = $path;
			$file = $this->createMock(File::class);
			$file->method('getName')->willReturn($name);
			$file->method('delete')->willReturnCallback(function () use ($path): void {
				$this->files = array_values(array_diff($this->files, [$path]));
			});
			return $file;
		});

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(fn (): int => $this->now);
		$this->notifier = $this->createMock(MailInboxNotifier::class);
		$this->locks = $this->createMock(ILockingProvider::class);
		$time->method('getDateTime')->willReturnCallback(fn (): \DateTime => new \DateTime('2026-12-23 12:00:00 +' . ($this->now - 1_000_000) . ' seconds'));
		$this->service = new MailInboxService(
			$this->settings, $connector, $storage, $this->notifier,
			$this->createMock(AuditService::class), $this->createMock(RevisionService::class),
			$this->locks, $time, new ClubClock($time), $l10n, $this->createMock(LoggerInterface::class),
		);
	}

	private static function mail(string $name, string $content = 'x', string $from = 'a@lieferant.de'): string {
		return "From: $from\r\nContent-Type: multipart/mixed; boundary=g\r\n\r\n--g\r\n" . self::pdf($name, $content) . "--g--\r\n";
	}

	private static function pdf(string $name, string $content): string {
		return "Content-Type: application/pdf\r\nContent-Disposition: attachment; filename=\"$name\"\r\n\r\n%PDF-1.4 $content" . str_repeat(' ', 200) . "\r\n";
	}

	private function enable(array $changes = []): void {
		$this->service->configure($changes + self::LOGIN, 'geheim');
	}

	public function testAbNachDemEinschaltenEintreffendeBelegeUndJederNurEinmal(): void {
		$this->mails = [1 => self::mail('alt.pdf')];
		$this->enable();
		$this->assertSame('enc:geheim', $this->store[MailInboxSettings::KEY_PASSWORD]);

		$this->mails += [2 => self::mail('neu.pdf'), 5 => self::mail('neuer.pdf')];
		$this->notifier->expects($this->once())->method('received');
		$this->assertSame(['neu.pdf', 'neuer.pdf'], $this->service->fetch()['files']);
		$this->assertSame(['E-Mail-Eingang/2026/neu.pdf', 'E-Mail-Eingang/2026/neuer.pdf'], $this->files);
		$this->assertSame([], $this->service->fetch()['files']);
		$this->assertSame(2, $this->settings->state()['received']);
	}

	public function testOhneErfolgreicheAnmeldungWirdNichtsGespeichert(): void {
		$this->connectError = new MailInboxException(MailInboxException::LOGIN);
		try {
			$this->enable();
			$this->fail('Ausnahme erwartet');
		} catch (MailInboxException $e) {
			$this->assertSame(MailInboxException::LOGIN, $e->reason);
		}
		$this->assertSame([], $this->store);
	}

	public function testGespeichertesPasswortGehtNieAnEinenAnderenServer(): void {
		$this->enable();
		$this->passwords = [];
		foreach ([['host' => 'imap.boese.example'], ['port' => 1993], ['security' => 'starttls'], ['user' => 'andere']] as $change) {
			try {
				$this->service->configure($change + self::LOGIN, '');
				$this->fail('Passwort hätte verlangt werden müssen');
			} catch (\InvalidArgumentException) {
				$this->assertSame([], $this->passwords);
			}
		}
		// Auch nicht über den Umweg „ausgeschaltet speichern, dann einschalten“.
		$this->service->configure(['enabled' => false, 'host' => 'imap.boese.example'] + self::LOGIN, '');
		$this->assertFalse($this->settings->hasPassword());
	}

	public function testUnveraenderterZugangKommtOhnePasswortAusUndMerktSichDenStand(): void {
		$this->enable();
		$this->mails = [1 => self::mail('a.pdf')];
		$this->service->configure(['senders' => ['@lieferant.de']] + self::LOGIN, '');
		$this->assertSame(['geheim', 'geheim'], $this->passwords);
		$this->assertSame(['a.pdf'], $this->service->fetch()['files']);
	}

	public function testPausierterAbrufHoltNach(): void {
		$this->enable();
		$this->service->configure(['enabled' => false] + self::LOGIN, '');
		$this->mails = [1 => self::mail('a.pdf')];
		$this->assertSame([], $this->service->fetch()['files']);
		$this->service->configure(self::LOGIN, '');
		$this->assertSame(['a.pdf'], $this->service->fetch()['files']);
	}

	public function testAbsenderliste(): void {
		$this->enable(['senders' => ['@lieferant.de', 'x@y.de']]);
		$this->mails = [
			1 => self::mail('1.pdf', from: 'egal@lieferant.de'),
			2 => self::mail('2.pdf', from: 'x@y.de'),
			3 => self::mail('3.pdf', from: 'z@y.de'),
			4 => self::mail('4.pdf', from: 'a@boeserlieferant.de'),
			5 => self::mail('5.pdf', from: 'a@lieferant.de, b@lieferant.de'),
		];
		$result = $this->service->fetch();
		$this->assertSame(['1.pdf', '2.pdf'], $result['files']);
		$this->assertSame(3, $result['rejected']);
	}

	public function testVirenscannerLehntEinenAnhangAb(): void {
		$this->enable();
		$this->mails = [1 => "From: a@b.de\r\nContent-Type: multipart/mixed; boundary=g\r\n\r\n--g\r\n" . self::pdf('gut.pdf', 'x') . "--g\r\n" . self::pdf('boese.pdf', 'VIRUS') . "--g--\r\n"];
		$result = $this->service->fetch();
		$this->assertSame(['gut.pdf'], $result['files']);
		$this->assertSame(['boese.pdf'], $result['blocked']);
		$this->assertSame(1, $this->settings->state()['lastUid']);
	}

	public function testVollerSpeicherVerliertNichtsUndVerdoppeltNichts(): void {
		$this->enable();
		$this->mails = [1 => "From: a@b.de\r\nContent-Type: multipart/mixed; boundary=g\r\n\r\n--g\r\n" . self::pdf('1.pdf', 'x') . "--g\r\n" . self::pdf('2.pdf', 'ZWEITE') . "--g--\r\n"];
		$this->storeError = new \RuntimeException('voll');
		for ($i = 0; $i < 5; $i++) {
			$this->assertFetchFails(MailInboxException::STORAGE);
			$this->assertSame([], $this->files);
		}
		$this->storeError = null;
		$this->assertSame(['1.pdf', '2.pdf'], $this->service->fetch()['files']);
	}

	public function testUnlesbareNachrichtHaeltDieFolgendenNichtFuerImmerAuf(): void {
		$this->enable();
		$this->mails = [1 => 'ABBRUCH', 2 => self::mail('danach.pdf')];
		for ($i = 0; $i < MailInboxService::MAX_TRIES; $i++) {
			$this->assertFetchFails(MailInboxException::PROTOCOL);
		}
		$result = $this->service->fetch();
		$this->assertSame(['danach.pdf'], $result['files']);
		$this->assertSame(1, $result['skipped']);
	}

	public function testTagesgrenzeLaesstDenRestImPostfachUndMeldetSichEinmal(): void {
		$this->enable();
		$perMail = 20;
		$needed = intdiv(MailInboxService::MAX_FILES_PER_DAY, $perMail);
		for ($uid = 1; $uid <= $needed + 2; $uid++) {
			$this->mails[$uid] = "From: a@b.de\r\nContent-Type: multipart/mixed; boundary=g\r\n\r\n" . str_repeat("--g\r\n" . self::pdf("$uid.pdf", 'x'), $perMail) . "--g--\r\n";
		}
		$this->notifier->expects($this->exactly(2))->method('limited');
		$first = $this->service->fetch();
		$this->assertCount(MailInboxService::MAX_FILES_PER_DAY, $first['files']);
		$this->assertTrue($first['limited']);
		$this->assertTrue($this->settings->view()['limited']);
		$this->assertSame([], $this->service->fetch()['files'], 'am selben Tag kommt nichts mehr');

		$this->now += 86400;
		$this->assertCount(2 * $perMail, $this->service->fetch()['files'], 'am nächsten Tag folgt der Rest');
		$this->assertFalse($this->settings->view()['limited']);

		// Auch die Datenmenge zählt, und jeder Tag mit erreichter Grenze meldet sich neu.
		$this->store[MailInboxSettings::KEY_STATE]['dayBytes'] = MailInboxService::MAX_BYTES_PER_DAY;
		$this->mails[99] = self::mail('spaeter.pdf');
		$this->assertTrue($this->service->fetch()['limited']);
		$this->now += 86400;
		$this->assertSame(['spaeter.pdf'], $this->service->fetch()['files']);
	}

	public function testZuGrosseNachrichtWirdUebersprungenUndGemeldet(): void {
		$this->enable();
		$this->mails = [1 => 'RIESIG'];
		$this->notifier->expects($this->once())->method('received')->with($this->callback(static fn (array $r): bool => $r['skipped'] === 1));
		$this->service->fetch();
	}

	public function testNeuNummeriertesPostfachBeginntAmEnde(): void {
		$this->enable();
		$this->uidValidity = 8;
		$this->notifier->expects($this->once())->method('gap')->with(1_000_000);
		$this->mails = [1 => self::mail('alt.pdf')];
		$this->assertSame([], $this->service->fetch()['files']);
		$this->mails[2] = self::mail('neu.pdf');
		$this->assertSame(['neu.pdf'], $this->service->fetch()['files']);
	}

	public function testDauerhafterFehlerWirdEinmalGemeldet(): void {
		$this->enable();
		$this->connectError = new MailInboxException(MailInboxException::LOGIN);
		$this->notifier->expects($this->once())->method('failing')->with(1_000_000);
		for ($i = 0; $i < 40; $i++) {
			$this->assertFetchFails(MailInboxException::LOGIN);
			$this->now += 900;
		}
		$this->assertStringContainsString('Anmeldung', (string)$this->settings->view()['error']);
		$this->connectError = null;
		$this->service->fetch();
		$this->assertNull($this->settings->view()['error']);
	}

	public function testOhneWaechterOrdner(): void {
		$this->folderExists = false;
		$this->expectException(MailInboxException::class);
		$this->enable();
	}

	public function testZweiterAbrufGleichzeitigWirdAbgelehnt(): void {
		$this->locks->method('acquireLock')->willThrowException(new LockedException('x'));
		$this->locks->expects($this->never())->method('releaseLock');
		$this->assertFetchFails(MailInboxException::BUSY);
	}

	public function testPasswortVerlaesstDenServerNicht(): void {
		$this->enable();
		$this->assertStringNotContainsString('geheim', json_encode($this->settings->view(), JSON_THROW_ON_ERROR));
		$this->assertTrue($this->settings->view()['hasPassword']);
	}

	public function testUngueltigeEingaben(): void {
		foreach ([['host' => 'https://imap.example.org/'], ['host' => 'a@b'], ['host' => ''], ['port' => 0], ['security' => 'keine'], ['user' => ''], ['user' => "a\r\nb"], ['senders' => ['kein absender']]] as $change) {
			try {
				$this->settings->normalize($change + self::LOGIN);
				$this->fail('Abgelehnt erwartet: ' . json_encode($change));
			} catch (\InvalidArgumentException) {
				$this->addToAssertionCount(1);
			}
		}
		$this->assertSame(['@firma.de', 'a@b.de'], $this->settings->normalize(['senders' => ['Firma.de', 'A@b.de', '@firma.de']] + self::LOGIN)['senders']);
	}

	private function assertFetchFails(string $reason): void {
		try {
			$this->service->fetch();
			$this->fail('Ausnahme erwartet');
		} catch (MailInboxException $e) {
			$this->assertSame($reason, $e->reason);
		}
	}

	public function testVerbotenerDateinameHaeltDenEingangNichtAuf(): void {
		$this->enable();
		$this->mails = [1 => self::mail('aux.pdf'), 2 => self::mail('danach.pdf')];
		$this->assertSame(['Beleg.pdf', 'danach.pdf'], $this->service->fetch()['files']);
	}

	public function testAndererPortIstDasselbePostfach(): void {
		$this->enable();
		$this->mails = [1 => self::mail('verpasst.pdf')];
		$this->enable(['port' => 143, 'security' => 'starttls']);
		$this->assertSame(['verpasst.pdf'], $this->service->fetch()['files']);

		$this->mails[2] = self::mail('anderswo.pdf');
		$this->enable(['host' => 'imap2.example.org']);
		$this->assertSame([], $this->service->fetch()['files']);
	}

	public function testUnvollstaendigLesbareNachrichtWirdGemeldet(): void {
		$this->enable();
		$this->mails = [1 => 'Content-Type: multipart/mixed' . str_repeat(';a=b', 10000) . "\r\n\r\nx"];
		$this->assertSame(1, $this->service->fetch()['skipped']);
	}
}
