<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Activity\MailInboxProvider;
use OCA\Vereinsbuchhaltung\Activity\MailInboxSetting;
use OCA\Vereinsbuchhaltung\Db\Permission;
use OCA\Vereinsbuchhaltung\Db\PermissionMapper;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxNotifier;
use OCP\Activity\Exceptions\UnknownActivityException;
use OCP\Activity\IEvent;
use OCP\Activity\IManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDateTimeFormatter;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/** Wer die Meldungen des E-Mail-Eingangs (#402) bekommt und was darin steht. */
class MailInboxNotificationTest extends TestCase {

	private function parse(string $subject, array $params, string $type = MailInboxSetting::TYPE): array {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $s, array $p = []): string => $p === [] ? $s : vsprintf($s, $p));
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$dates = $this->createMock(IDateTimeFormatter::class);
		$dates->method('formatDateTime')->willReturn('23.12.2026, 10:00');
		$seen = [];
		$event = $this->createMock(IEvent::class);
		$event->method('getApp')->willReturn('vereinsbuchhaltung');
		$event->method('getType')->willReturn($type);
		$event->method('getSubject')->willReturn($subject);
		$event->method('getSubjectParameters')->willReturn($params);
		foreach (['setParsedSubject', 'setRichSubject', 'setParsedMessage'] as $setter) {
			$event->method($setter)->willReturnCallback(function (string $text) use (&$seen, $setter, $event): IEvent {
				$seen[$setter] = $text;
				return $event;
			});
		}
		(new MailInboxProvider($factory, $this->createMock(IURLGenerator::class), $dates))->parse('de', $event);
		return $seen;
	}

	public function testNeueBelege(): void {
		$seen = $this->parse(MailInboxProvider::SUBJECT_RECEIVED, ['count' => 7, 'files' => ['a.pdf', '{b}.pdf'], 'senders' => ['x@y.de'], 'problems' => 1, 'problemFiles' => ['r.xml']]);
		$this->assertSame('7 neue Belege per E-Mail eingegangen', $seen['setParsedSubject']);
		$this->assertSame($seen['setParsedSubject'], $seen['setRichSubject'], 'ohne Rich Subject kommt keine Push-Nachricht an');
		$this->assertSame("a.pdf, {b}.pdf …\nAbsender: x@y.de\nNicht übernommen (1), bitte im Postfach ansehen: r.xml", $seen['setParsedMessage']);
	}

	public function testNurUnverwertbares(): void {
		$seen = $this->parse(MailInboxProvider::SUBJECT_RECEIVED, ['count' => 0, 'files' => [], 'senders' => [], 'problems' => 1, 'problemFiles' => []]);
		$this->assertSame('E-Mail-Eingang: Anhang bitte im Postfach ansehen', $seen['setParsedSubject']);
		$this->assertSame('Nicht übernommen (1), bitte im Postfach ansehen: –', $seen['setParsedMessage']);
	}

	public function testDauerhafterFehler(): void {
		$this->assertStringContainsString('seit 23.12.2026, 10:00 fehl', $this->parse(MailInboxProvider::SUBJECT_FAILING, ['since' => 1])['setRichSubject']);
	}

	public function testTagesgrenze(): void {
		$seen = $this->parse(MailInboxProvider::SUBJECT_LIMITED, []);
		$this->assertSame('Der Abruf des Rechnungspostfachs macht bis morgen Pause', $seen['setRichSubject']);
		$this->assertStringContainsString('bleiben im Postfach', $seen['setParsedMessage']);
	}

	public function testFremdeEreignisseBleibenDenAnderenProvidern(): void {
		$this->expectException(UnknownActivityException::class);
		$this->parse(MailInboxProvider::SUBJECT_RECEIVED, [], 'vereinsbuchhaltung_self_service');
	}

	/**
	 * @param list<array{0: string, 1: string, 2: string}> $permissions Art, ID, Rolle
	 * @param array<string, list<string>> $groups
	 */
	private function notifier(array $permissions, array $groups): MailInboxNotifier {
		$user = function (string $uid): IUser {
			$u = $this->createMock(IUser::class);
			$u->method('getUID')->willReturn($uid);
			$u->method('isEnabled')->willReturn($uid !== 'gesperrt');
			return $u;
		};
		$mapper = $this->createMock(PermissionMapper::class);
		$mapper->method('findAll')->willReturn(array_map(static function (array $p): Permission {
			$permission = new Permission();
			$permission->setPrincipalType($p[0]);
			$permission->setPrincipalId($p[1]);
			$permission->setRole($p[2]);
			return $permission;
		}, $permissions));
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturnCallback(function (string $id) use ($groups, $user): ?IGroup {
			if (!isset($groups[$id])) {
				return null;
			}
			$group = $this->createMock(IGroup::class);
			$group->method('getUsers')->willReturn(array_map($user, $groups[$id]));
			return $group;
		});
		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturnCallback(static fn (string $uid): ?IUser => $uid === 'weg' ? null : $user($uid));
		return new MailInboxNotifier($this->createMock(IManager::class), $mapper, $groupManager, $userManager, $this->createMock(ITimeFactory::class), $this->createMock(LoggerInterface::class));
	}

	public function testEmpfaengerSindDieBuchendenOhneDoppelteUndOhneGesperrte(): void {
		$notifier = $this->notifier([
			['user', 'kasse', 'buchhalter'], ['group', 'vorstand', 'verwalter'], ['user', 'pruefer', 'revisor'],
			['user', 'gesperrt', 'buchhalter'], ['user', 'weg', 'buchhalter'], ['group', 'gibtsnicht', 'buchhalter'],
		], ['vorstand' => ['kasse', 'chef'], 'admin' => ['root']]);
		$this->assertSame(['kasse', 'chef'], $notifier->recipients(['buchhalter', 'verwalter']));
		$this->assertSame(['kasse', 'chef'], $notifier->recipients(['verwalter']));
	}

	public function testOhneVergebeneRolleBekommenEsDieAdministratoren(): void {
		$this->assertSame(['root'], $this->notifier([], ['admin' => ['root']])->recipients(['buchhalter', 'verwalter']));
	}
}
