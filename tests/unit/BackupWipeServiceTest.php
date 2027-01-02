<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Service\Backup\BackupSchema;
use OCA\Vereinsbuchhaltung\Service\Backup\BackupWipeService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\AppConfigStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\BackupTestKit;
use PHPUnit\Framework\TestCase;

/**
 * „Bestand vollständig leeren“ (Issue #111): die Vorstufe zum Einspielen
 * einer Sicherung. Anders als „Alle Daten löschen“ gehen auch Mitglieder,
 * Mandate und die Einstellungen.
 */
class BackupWipeServiceTest extends TestCase {
	use BackupTestKit;

	public function testLeerenLaesstProtokollUndRollenStehen(): void {
		$inst = $this->instance('quelle', true);
		$audit = $inst['tables']->all('vbh_audit_log');
		$permissions = $inst['tables']->all('vbh_permissions');

		$inst['wipe']->wipe();

		$this->assertSame($audit, $inst['tables']->all('vbh_audit_log'));
		$this->assertSame($permissions, $inst['tables']->all('vbh_permissions'));
		foreach (array_merge(array_keys(BackupSchema::tables()), BackupSchema::excludedTables()) as $table) {
			if (!in_array($table, BackupSchema::keptOnWipe(), true)) {
				$this->assertSame([], $inst['tables']->all($table), $table);
			}
		}
		$this->assertTrue($inst['wipe']->isEmpty());
	}

	/** Neubeginn (Issue #497): das Protokoll geht mit, ein Eintrag darüber bleibt. */
	public function testLeerenMitProtokollHinterlaesstEinenEintrag(): void {
		$inst = $this->instance('quelle', true);
		$inst['tables']->data['vbh_audit_log'] = [
			3 => ['id' => 3, 'ts' => '2026-11-05 10:00:00', 'user_id' => 'alice', 'action' => 'Konto angelegt', 'object_type' => null, 'object_id' => null, 'details' => null],
			7 => ['id' => 7, 'ts' => '2026-10-01 10:00:00', 'user_id' => 'alice', 'action' => 'Konto gelöscht', 'object_type' => null, 'object_id' => null, 'details' => null],
		];
		$permissions = $inst['tables']->all('vbh_permissions');

		$inst['wipe']->wipe('bob');

		$rows = $inst['tables']->all('vbh_audit_log');
		$this->assertCount(1, $rows);
		$this->assertSame([8, 'bob', BackupWipeService::ACTION_AUDIT_CLEARED], [$rows[0]['id'], $rows[0]['user_id'], $rows[0]['action']]);
		$details = json_decode($rows[0]['details'], true);
		$this->assertSame([2, '2026-10-01', '2026-11-05'], [$details['protokoll_geloescht'], $details['protokoll_von'], $details['protokoll_bis']]);
		$this->assertSame(2, $details['vbh_accounts'], 'Der Eintrag nennt auch, was vom Bestand wegfiel.');
		$this->assertContains('vbh_audit_log', $inst['tables']->synced);
		$this->assertSame($permissions, $inst['tables']->all('vbh_permissions'));
		$this->assertTrue($inst['wipe']->isEmpty());
	}

	/** Ein zweites Leeren darf die Spur des ersten nicht verwischen. */
	public function testErneutesLeerenBehaeltDenFrueherenEintrag(): void {
		$inst = $this->instance('quelle', true);
		$inst['wipe']->wipe('mallory');
		$first = $inst['tables']->all('vbh_audit_log')[0];

		$inst['wipe']->wipe('bob');

		$rows = $inst['tables']->all('vbh_audit_log');
		$this->assertSame($first, $rows[0]);
		$this->assertSame(['mallory', 'bob'], array_column($rows, 'user_id'));
		$this->assertSame(0, json_decode($rows[1]['details'], true)['protokoll_geloescht']);
		$this->assertSame(2, $inst['wipe']->auditEntries());
	}

	public function testLeerenEntferntEinstellungenAusserInstanzgebundenen(): void {
		$inst = $this->instance('quelle', true);
		$before = AppConfigStub::values($inst['config'])['data_revision'];

		$inst['wipe']->wipe();

		$values = AppConfigStub::values($inst['config']);
		$this->assertArrayNotHasKey('club_name', $values);
		$this->assertArrayNotHasKey('fiscal_period_rule', $values);
		$this->assertArrayNotHasKey('brand_logo_mime', $values);
		$this->assertSame('alice', $values['storage_user']);
		$this->assertSame('watch', $values['storage_mode']);
		$this->assertSame('Wachordner', $values['statement_watch_path']);
		$this->assertSame('0.53.0', $values['installed_version']);
		$this->assertSame('yes', $values['enabled']);
		$this->assertNotSame($before, $values['data_revision'], 'Offene Sitzungen müssen den neuen Stand bemerken.');
	}

	/** Welche Dateien zu löschen sind, steht nur in den Tabellen – also vorher merken, nach dem Commit löschen. */
	public function testDateienWerdenVorherGemerktUndDanachGeloescht(): void {
		$inst = $this->instance('quelle', true);
		$inst['sink']->store('attachments', 5, 'x');

		$inst['wipe']->wipe();

		$this->assertSame(['prepareWipe', 'wipeFiles'], $inst['sink']->calls);
		$this->assertSame([], $inst['sink']->stored);
	}

	public function testFehlendeAlttabelleStoertNicht(): void {
		$inst = $this->instance('quelle', true);
		unset($inst['tables']->data['vbh_sepa_batches'], $inst['tables']->data['vbh_membership_fees']);

		$inst['wipe']->wipe();

		$this->assertArrayNotHasKey('vbh_sepa_batches', $inst['tables']->data);
		$this->assertTrue($inst['wipe']->isEmpty());
	}

	/** Eine frisch geöffnete App hat schon ein Geschäftsjahr, Vorlagen und Rollen – sie ist trotzdem leer. */
	public function testIstLeerTrotzAutomatischAngelegtem(): void {
		$inst = $this->instance('ziel', false);
		$inst['tables']->data['vbh_periods'][1] = ['id' => 1, 'name' => '2026'];
		$inst['tables']->data['vbh_report_templates'][1] = ['id' => 1, 'name' => 'Standard'];
		$inst['tables']->data['vbh_number_ranges'][1] = ['id' => 1];
		$inst['tables']->data['vbh_permissions'][1] = ['id' => 1, 'principal_type' => 'user', 'principal_id' => 'bob', 'role' => 'verwalter'];
		$inst['tables']->data['vbh_audit_log'][1] = ['id' => 1, 'action' => 'x'];

		$this->assertTrue($inst['wipe']->isEmpty());
		$this->assertSame(0, array_sum($inst['wipe']->counts()));
	}

	public function testNichtLeerMitEinemEintrag(): void {
		foreach (BackupSchema::substantiveTables() as $table) {
			$inst = $this->instance('ziel', false);
			$inst['tables']->data[$table][1] = ['id' => 1];
			$this->assertFalse($inst['wipe']->isEmpty(), $table);
			$this->assertSame(1, $inst['wipe']->counts()[$table]);
		}
	}

	public function testZaehltDieInhaltstabellen(): void {
		$inst = $this->instance('quelle', true);
		$counts = $inst['wipe']->counts();

		$this->assertSame(BackupSchema::substantiveTables(), array_keys($counts));
		$this->assertSame(2, $counts['vbh_accounts']);
		$this->assertSame(3, $counts['vbh_mandates']);
		$this->assertSame(0, $counts['vbh_invoices']);
	}
}
