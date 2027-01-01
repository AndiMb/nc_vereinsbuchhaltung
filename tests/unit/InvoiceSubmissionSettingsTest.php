<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\ReimbursementMapper;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionAccess;
use OCA\Vereinsbuchhaltung\Service\InvoiceSubmissionSettings;
use OCA\Vereinsbuchhaltung\Service\ReimbursementSettings;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/** Wer Rechnungen einreichen darf (#498): nur ausdrücklich freigeschaltete Konten. */
class InvoiceSubmissionSettingsTest extends TestCase {

	/** @var array<string, string> */
	private array $config = [];
	/** @var list<string> */
	private array $approvers = ['vera', 'viktor'];

	private function settings(): InvoiceSubmissionSettings {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => $this->config[$key] ?? $default);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});
		$reimbursements = $this->createMock(ReimbursementSettings::class);
		$reimbursements->method('approverUids')->willReturnCallback(fn (): array => $this->approvers);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturnCallback(static fn (string $gid): bool => $gid === 'projekte');
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $gid): bool => $uid === 'paul' && $gid === 'projekte');
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => in_array($uid, ['petra', 'paul', 'vera', '123'], true));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => vsprintf($text, $p));
		return new InvoiceSubmissionSettings($config, $reimbursements, $groups, $users, $l10n);
	}

	public function testAbWerkDarfNiemandEinreichen(): void {
		$this->assertFalse($this->settings()->maySubmit('petra'));
		$this->assertSame(1, $this->settings()->requiredApprovals());
	}

	public function testNurFreigeschalteteNutzerUndGruppen(): void {
		$settings = $this->settings();
		$settings->save(true, 1, ['petra', '123'], ['projekte']);

		$this->assertTrue($settings->maySubmit('petra'));
		$this->assertTrue($settings->maySubmit('paul'), 'über die Gruppe');
		$this->assertTrue($settings->maySubmit('123'), 'Kennung nur aus Ziffern');
		$this->assertFalse($settings->maySubmit('vera'), 'auch ein Verwalter nur mit Freischaltung');
		$this->assertFalse($settings->maySubmit(''));

		$settings->save(false, 1, ['petra'], ['projekte']);
		$this->assertFalse($settings->maySubmit('petra'));
		$this->assertSame(['petra'], $settings->users(), 'Ausschalten vergisst die Auswahl nicht');
	}

	public function testUnbekannteKennungWirdNichtGespeichert(): void {
		$this->expectException(\InvalidArgumentException::class);
		try {
			$this->settings()->save(true, 1, ['tippfehler'], []);
		} finally {
			$this->assertSame([], $this->config);
		}
	}

	public function testEinschaltenBrauchtEinenVerwalterMehrAlsFreigaben(): void {
		$this->approvers = ['vera'];
		$this->expectException(\InvalidArgumentException::class);
		$this->settings()->save(true, 1, ['petra'], []);
	}

	public function testGeloeschterNutzerVerliertDieFreischaltung(): void {
		$settings = $this->settings();
		$settings->save(true, 1, ['petra', 'paul'], ['projekte']);

		$this->assertTrue($settings->forgetPrincipal('user', 'petra'));
		$this->assertFalse($settings->forgetPrincipal('user', 'petra'));
		$this->assertSame(['paul'], $settings->users());
		$this->assertFalse($settings->maySubmit('petra'));
		$this->assertTrue($settings->forgetPrincipal('group', 'projekte'));
		$this->assertSame([], $settings->groups());
	}

	private function access(InvoiceSubmissionSettings $settings, ?string $uid, int $own): InvoiceSubmissionAccess {
		$session = $this->createMock(IUserSession::class);
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}
		$mapper = $this->createMock(ReimbursementMapper::class);
		$mapper->method('countInvoicesBySubmitter')->willReturn($own);
		return new InvoiceSubmissionAccess($settings, $mapper, $session);
	}

	public function testEntzogeneFreischaltungLaesstDieEigenenEinreichungenLesbar(): void {
		$settings = $this->settings();

		$former = $this->access($settings, 'petra', 2);
		$this->assertSame('petra', $former->currentUid());
		$this->assertFalse($former->canSubmit());

		$this->assertNull($this->access($settings, 'petra', 0)->currentUid());
		$this->assertNull($this->access($settings, null, 5)->currentUid());
	}
}
