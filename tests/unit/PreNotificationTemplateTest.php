<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\ContributionGroup;
use OCA\Vereinsbuchhaltung\Service\PreNotificationTemplate;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\AppConfigStub;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Vorlage der Vorabinfo (#405): Speichern, Prüfung und Vorrang der Beitragsgruppe. */
class PreNotificationTemplateTest extends TestCase {

	private const TEXT = 'Hallo {vorname},\n\n{positionen}\n\nbis {aenderungsfrist}';

	private function template(array $config = []): PreNotificationTemplate {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => vsprintf($text, $p));
		return new PreNotificationTemplate(AppConfigStub::create($this, $config), $l10n);
	}

	private function group(int $id, string $address = '', string $subject = '', string $body = ''): ContributionGroup {
		$group = new ContributionGroup();
		$group->setId($id);
		$group->setPrenotifyAddress($address ?: null);
		$group->setPrenotifySubject($subject ?: null);
		$group->setPrenotifyBody($body ?: null);
		return $group;
	}

	public function testOhneVorlageGiltDerStandardtextMitAllenPflichtangaben(): void {
		$settings = $this->template()->settings();

		$this->assertTrue($settings['isDefault']);
		$this->assertFalse($settings['bundle']);
		$this->assertSame(5, $settings['changeDays']);
		$this->assertStringContainsString('{positionen}', $settings['defaults']['body']);
		$this->assertStringContainsString('{mandatsreferenz}', $settings['defaults']['body']);
	}

	/** Der Standardtext besteht die eigene Prüfung, sonst ließe er sich nicht als Ausgangspunkt speichern. */
	public function testStandardtextIstGueltig(): void {
		$template = $this->template();
		$defaults = $template->settings()['defaults'];

		$this->assertSame(['du', $defaults['subject'], $defaults['body']], $template->validated('du', $defaults['subject'], $defaults['body']));
	}

	public function testSpeichernUndZuruecksetzen(): void {
		$template = $this->template();

		$template->save('du', ' Einzug ', "Hallo {vorname}\r\n{positionen}", true, 10);
		$settings = $template->settings();
		$this->assertSame(['du', 'Einzug', "Hallo {vorname}\n{positionen}", false, true, 10], [$settings['address'], $settings['subject'], $settings['body'], $settings['isDefault'], $settings['bundle'], $settings['changeDays']]);

		$template->save('', '', '', false, 0);
		$settings = $template->settings();
		$this->assertTrue($settings['isDefault']);
		$this->assertSame('', $settings['address']);
		$this->assertSame(0, $settings['changeDays']);
	}

	/** @return array<string, array{0: string, 1: string, 2: string, 3: int, 4: string}> */
	public static function ungueltig(): array {
		return [
			'Anrede' => ['ihr', '', '', 5, 'Anrede'],
			'nur Betreff' => ['', 'Einzug', '', 5, 'Betreff und Text'],
			'ohne Positionen' => ['', 'Einzug', 'Bald wird abgebucht.', 5, '{positionen}'],
			'Positionen im Betreff' => ['', '{positionen}', '{positionen}', 5, 'nicht in den Betreff'],
			'unbekannter Platzhalter' => ['', 'Einzug', '{positionen} {kontostand}', 5, '{kontostand}'],
			'Betreff zu lang' => ['', str_repeat('x', 201), '{positionen}', 5, 'zu lang'],
			'Frist zu groß' => ['', '', '', 61, 'zwischen 0 und 60'],
		];
	}

	#[DataProvider('ungueltig')]
	public function testUngueltigesWirdAbgelehnt(string $address, string $subject, string $body, int $days, string $message): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage($message);
		$this->template()->save($address, $subject, $body, false, $days);
	}

	public function testVorlageDerGruppeHatVorrang(): void {
		$template = $this->template([PreNotificationTemplate::KEY_SUBJECT => 'Allgemein', PreNotificationTemplate::KEY_BODY => 'Allgemein {positionen}']);

		$own = $template->forGroups([$this->group(1), $this->group(2, 'du', 'Jugend', self::TEXT)]);
		$this->assertSame(['address' => 'du', 'subject' => 'Jugend', 'body' => self::TEXT], $own);
		$this->assertSame('Allgemein', $template->forGroups([$this->group(1)])['subject']);
		$this->assertSame('Allgemein', $template->forGroups([])['subject']);
	}

	/** Zwei Gruppen mit verschiedenen Texten in einer Mail: keiner gewinnt zufällig. */
	public function testWidersprechendeGruppenNehmenDieAllgemeineVorlage(): void {
		$template = $this->template([PreNotificationTemplate::KEY_SUBJECT => 'Allgemein', PreNotificationTemplate::KEY_BODY => 'Allgemein {positionen}']);

		$this->assertSame('Allgemein', $template->forGroups([$this->group(1, '', 'A', 'A {positionen}'), $this->group(2, '', 'B', 'B {positionen}')])['subject']);
		$this->assertSame('A', $template->forGroups([$this->group(1, '', 'A', 'A {positionen}'), $this->group(2, '', 'A', 'A {positionen}')])['subject']);
	}
}
