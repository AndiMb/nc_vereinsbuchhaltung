<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BudgetMapper;
use OCA\Vereinsbuchhaltung\Db\JournalLineMapper;
use OCA\Vereinsbuchhaltung\Db\Period;
use OCA\Vereinsbuchhaltung\Service\BrandingService;
use OCA\Vereinsbuchhaltung\Service\Export\KurzberichtRenderer;
use OCA\Vereinsbuchhaltung\Service\PeriodService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\AppConfigStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubClockStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\TestCase;

class KurzberichtRendererTest extends TestCase {

	/** Die Bezeichnung des Geschäftsjahres ist frei wählbar und landet in der Überschrift des Finanzplans. */
	public function testBezeichnungDesGeschaeftsjahresWirdMaskiert(): void {
		$period = new Period();
		$period->setId(3);
		$period->setLabel('<img src=x onerror=alert(1)>');
		$period->setStartDate('2026-01-01');
		$period->setEndDate('2026-12-31');
		$periods = $this->createMock(PeriodService::class);
		$periods->method('current')->willReturn($period);
		$budgets = $this->createMock(BudgetMapper::class);
		$budgets->method('findByPeriod')->willReturn([1 => ['amount' => 10000, 'note' => null]]);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $p = []): string => $p === [] ? $text : vsprintf($text, $p));

		$html = (new KurzberichtRenderer(
			$this->createMock(AccountMapper::class),
			$this->createMock(JournalLineMapper::class),
			$budgets,
			$periods,
			$this->createMock(BrandingService::class),
			AppConfigStub::create($this, []),
			$this->createMock(IURLGenerator::class),
			$l10n,
			ClubClockStub::at('2026-11-24 10:00:00'),
			ClubCurrencyStub::of($this),
		))->render('__verein__');

		$this->assertStringContainsString('Finanzplan &lt;img src=x onerror=alert(1)&gt; (Kurzfassung)', $html);
		$this->assertStringNotContainsString('<img src=x', $html);
	}
}
