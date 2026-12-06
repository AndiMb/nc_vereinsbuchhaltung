<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\AccountRequiredDimensionMapper;
use OCA\Vereinsbuchhaltung\Db\BookingCostCenterMapper;
use OCA\Vereinsbuchhaltung\Db\Dimension;
use OCA\Vereinsbuchhaltung\Db\DimensionMapper;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\DimensionService;
use OCA\Vereinsbuchhaltung\Service\CostCenterSettings;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Dimensionen verwalten (#354): anlegen, umbenennen, (de)aktivieren, ordnen
 * und löschen; die Standarddimension bleibt immer und darf unbenannt sein.
 */
class DimensionServiceTest extends TestCase {

	private DimensionMapper&MockObject $mapper;
	private BookingCostCenterMapper&MockObject $values;
	private AuditService&MockObject $audit;
	private AccountRequiredDimensionMapper&MockObject $required;
	private bool $enabled = true;
	/** @var list<Dimension> */
	private array $stored = [];

	protected function setUp(): void {
		$this->enabled = true;
		$this->stored = [$this->dimension(1, null, null, 0, true)];
		$this->mapper = $this->createMock(DimensionMapper::class);
		$this->values = $this->createMock(BookingCostCenterMapper::class);
		$this->audit = $this->createMock(AuditService::class);
		$this->required = $this->createMock(AccountRequiredDimensionMapper::class);
		$this->mapper->method('findDefaults')->willReturnCallback(
			fn (): array => array_values(array_filter($this->stored, static fn (Dimension $d): bool => $d->isDefault())),
		);
		$this->mapper->method('findAll')->willReturnCallback(fn (): array => $this->stored);
		$this->mapper->method('find')->willReturnCallback(function (int $id): Dimension {
			foreach ($this->stored as $d) {
				if ($d->getId() === $id) {
					return $d;
				}
			}
			throw new \OCP\AppFramework\Db\DoesNotExistException('weg');
		});
		$this->mapper->method('insert')->willReturnCallback(function (Dimension $d): Dimension {
			$d->setId(count($this->stored) + 1);
			$this->stored[] = $d;
			return $d;
		});
		$this->mapper->method('update')->willReturnArgument(0);
	}

	private function service(): DimensionService {
		$settings = $this->createMock(CostCenterSettings::class);
		$settings->method('isEnabled')->willReturnCallback(fn (): bool => $this->enabled);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));
		return new DimensionService($this->mapper, $this->values, $l10n, $settings, $this->audit, $this->required);
	}

	private function dimension(int $id, ?string $name, ?string $singular, int $sort, bool $default = false, bool $active = true): Dimension {
		$d = new Dimension();
		$d->setId($id);
		$d->setUserId('u');
		$d->setName($name);
		$d->setSingular($singular);
		$d->setSortOrder($sort);
		$d->setActive($active);
		$d->setIsDefault($default);
		return $d;
	}

	/** Füllt den Bestand auf $count Dimensionen (Standarddimension eingerechnet). */
	private function fillTo(int $count): void {
		for ($i = 2; $i <= $count; $i++) {
			$this->stored[] = $this->dimension($i, 'Dim' . $i, 'Dimension' . $i, $i - 1);
		}
	}

	public function testCreateHaengtHintenAn(): void {
		$this->stored[] = $this->dimension(2, 'Kostenträger', 'Kostenträger', 4);
		$this->audit->expects($this->once())->method('log')->with('Dimension angelegt', 'dimension');
		$d = $this->service()->create('u', ' Projekte ', ' Projekt ');
		$this->assertSame(5, $d->getSortOrder());
		$this->assertSame('Projekte', $d->getName());
		$this->assertSame('Projekt', $d->getSingular());
		$this->assertTrue($d->isActive());
		$this->assertFalse($d->isDefault());
	}

	public function testCreateOhneEinzahlWirdAbgelehnt(): void {
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Bitte eine Bezeichnung in Mehrzahl und Einzahl angeben.');
		$this->service()->create('u', 'Projekte', '  ');
	}

	public function testCreateDoppelterNameOhneGrossKleinschreibung(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Eine Dimension mit dieser Bezeichnung gibt es schon.');
		$this->service()->create('u', ' PROJEKTE ', 'Vorhaben');
	}

	public function testCreateNameDerUnbenanntenStandarddimensionIstBelegt(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Eine Dimension mit dieser Bezeichnung gibt es schon.');
		$this->service()->create('u', 'kostenstellen', 'Stelle');
	}

	public function testCreateUeberDerGrenze(): void {
		$this->fillTo(6);
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Mehr als 6 Dimensionen sind nicht möglich.');
		$this->service()->create('u', 'Neu', 'Neu');
	}

	public function testCreateBeiAusgeschaltetemModul(): void {
		$this->enabled = false;
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Kostenstellen sind in den Einstellungen ausgeschaltet.');
		$this->service()->create('u', 'Projekte', 'Projekt');
	}

	public function testUpdateBenenntStandarddimensionUm(): void {
		$service = $this->service();
		$d = $service->update(1, 'u', 'Abteilungen', 'Abteilung', true);
		$this->assertSame('Abteilungen', $d->getName());
		$this->assertSame('Abteilung', $d->getSingular());
		// Kein alter Stand aus dem Zwischenspeicher nach dem Schreiben.
		$this->assertSame('Abteilungen', $service->label($service->ensureDefault('u')));
	}

	public function testUpdateStandarddimensionOhneNamenBleibtUnbenannt(): void {
		$d = $this->service()->update(1, 'u', null, '', true);
		$this->assertNull($d->getName());
		$this->assertNull($d->getSingular());
	}

	public function testUpdateAndereDimensionOhneNamenWirdAbgelehnt(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->mapper->expects($this->never())->method('update');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Bitte eine Bezeichnung in Mehrzahl und Einzahl angeben.');
		$this->service()->update(2, 'u', null, null, true);
	}

	public function testUpdateDeaktiviert(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->audit->expects($this->once())->method('log')->with('Dimension geändert', 'dimension', 2);
		$d = $this->service()->update(2, 'u', 'Projekte', 'Projekt', false);
		$this->assertFalse($d->isActive());
		$this->assertSame(1, $d->getSortOrder());
	}

	public function testUpdateSetztReihenfolge(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$d = $this->service()->update(2, 'u', 'Projekte', 'Projekt', true, 7);
		$this->assertSame(7, $d->getSortOrder());
	}

	public function testDeleteMitWertenWirdAbgelehnt(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->values->method('countByDimension')->with(2, 'u')->willReturn(3);
		$this->mapper->expects($this->never())->method('delete');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Die Dimension hat noch Einträge.');
		$this->service()->delete(2, 'u');
	}

	public function testDeleteStandarddimensionWirdAbgelehnt(): void {
		$this->mapper->expects($this->never())->method('delete');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Diese Dimension lässt sich nicht löschen, nur umbenennen oder deaktivieren.');
		$this->service()->delete(1, 'u');
	}

	public function testDeleteOhneWerte(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->values->method('countByDimension')->willReturn(0);
		$this->mapper->expects($this->once())->method('delete');
		$this->audit->expects($this->once())->method('log')->with('Dimension gelöscht', 'dimension', 2);
		$this->service()->delete(2, 'u');
	}

	public function testDeleteEntferntPflichteintraege(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->values->method('countByDimension')->willReturn(0);
		$this->required->expects($this->once())->method('deleteByDimension')->with(2);
		$this->service()->delete(2, 'u');
	}

	public function testListWithCountsLiefertAnzahlJeDimension(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		// Werte ohne Dimension (NULL, etwa aus einer Sicherung) zählen bei der Standarddimension mit.
		$this->values->method('countByDimension')->willReturnCallback(
			static fn (int $id, string $userId, bool $withUnassigned = false): int => $id * 5 + ($withUnassigned ? 100 : 0),
		);
		$rows = $this->service()->listWithCounts('u');
		$this->assertSame([
			['id' => 1, 'name' => null, 'singular' => null, 'sortOrder' => 0, 'active' => true, 'isDefault' => true, 'valueCount' => 105],
			['id' => 2, 'name' => 'Projekte', 'singular' => 'Projekt', 'sortOrder' => 1, 'active' => true, 'isDefault' => false, 'valueCount' => 10],
		], $rows);
	}

	// ---- Letzte aktive Dimension bleibt ----

	public function testLetzteAktiveDimensionLaesstSichNichtDeaktivieren(): void {
		$this->mapper->expects($this->never())->method('update');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Mindestens eine Dimension muss aktiv bleiben.');
		$this->service()->update(1, 'u', null, null, false);
	}

	public function testLetzteAktiveNebenInaktivenLaesstSichNichtDeaktivieren(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1, false, false);
		$this->mapper->expects($this->never())->method('update');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Mindestens eine Dimension muss aktiv bleiben.');
		$this->service()->update(1, 'u', null, null, false);
	}

	public function testDeaktivierenGehtSolangeEineAndereAktivBleibt(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->assertFalse($this->service()->update(1, 'u', null, null, false)->isActive());
	}

	/** Eine schon inaktive Dimension umbenennen bleibt möglich, auch wenn sonst keine aktiv ist. */
	public function testInaktiveUmbenennenOhneAktiveDimensionIstErlaubt(): void {
		$this->stored[0]->setActive(false);
		$d = $this->service()->update(1, 'u', 'Abteilungen', 'Abteilung', false);
		$this->assertSame('Abteilungen', $d->getName());
	}

	public function testLoeschenDerLetztenAktivenWirdAbgelehnt(): void {
		$this->stored[0]->setActive(false);
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->values->method('countByDimension')->willReturn(0);
		$this->mapper->expects($this->never())->method('delete');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Mindestens eine Dimension muss aktiv bleiben.');
		$this->service()->delete(2, 'u');
	}

	public function testLoeschenEinerInaktivenNebenDerLetztenAktivenGeht(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1, false, false);
		$this->values->method('countByDimension')->willReturn(0);
		$this->mapper->expects($this->once())->method('delete');
		$this->service()->delete(2, 'u');
	}

	// ---- Namenslänge und Reihenfolge ----

	public function testNameUeber64ZeichenWirdAbgelehnt(): void {
		$this->mapper->expects($this->never())->method('insert');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Eine Bezeichnung darf höchstens 64 Zeichen lang sein.');
		$this->service()->create('u', str_repeat('a', 65), 'Projekt');
	}

	public function testEinzahlUeber64ZeichenWirdBeimUmbenennenAbgelehnt(): void {
		$this->mapper->expects($this->never())->method('update');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Eine Bezeichnung darf höchstens 64 Zeichen lang sein.');
		$this->service()->update(1, 'u', 'Abteilungen', str_repeat('b', 65), true);
	}

	/** Gezählt werden Zeichen, nicht Bytes: 64 Umlaute (128 Bytes) passen. */
	public function testGrenzeZaehltZeichenNichtBytes(): void {
		$name = str_repeat('ä', 64);
		$d = $this->service()->create('u', '  ' . $name . '  ', 'Ä');
		$this->assertSame($name, $d->getName());
	}

	public function testReihenfolgeAusserhalbDesBereichsWirdAbgelehnt(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->mapper->expects($this->never())->method('update');
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Die Reihenfolge ist ungültig.');
		$this->service()->update(2, 'u', 'Projekte', 'Projekt', true, 2147483647);
	}

	/** „Nach oben“ kann bei gleichem Rang unter 0 rutschen (siehe swapWithNeighbour); das bleibt erlaubt. */
	public function testKleineNegativeReihenfolgeIstErlaubt(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 0);
		$this->assertSame(-1, $this->service()->update(2, 'u', 'Projekte', 'Projekt', true, -1)->getSortOrder());
	}

	public function testSehrKleineReihenfolgeWirdAbgelehnt(): void {
		$this->stored[] = $this->dimension(2, 'Projekte', 'Projekt', 1);
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Die Reihenfolge ist ungültig.');
		$this->service()->update(2, 'u', 'Projekte', 'Projekt', true, -2147483648);
	}
}
