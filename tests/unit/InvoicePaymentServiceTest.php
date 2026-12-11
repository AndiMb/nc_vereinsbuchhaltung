<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\Invoice;
use OCA\Vereinsbuchhaltung\Db\InvoiceMapper;
use OCA\Vereinsbuchhaltung\Db\InvoicePayment;
use OCA\Vereinsbuchhaltung\Db\Journal;
use OCA\Vereinsbuchhaltung\Db\JournalMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\BookingService;
use OCA\Vereinsbuchhaltung\Service\Invoice\InvoiceReceiptLinker;
use OCA\Vereinsbuchhaltung\Service\InvoicePaymentLedger;
use OCA\Vereinsbuchhaltung\Service\InvoicePaymentService;
use OCA\Vereinsbuchhaltung\Service\JournalService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Zahlungen zu Rechnungen: Weg über den Bankumsatz und die Barzahlung.
 */
class InvoicePaymentServiceTest extends TestCase {

	private BookingService&MockObject $booking;
	private JournalService&MockObject $journals;
	private InvoicePaymentLedger&MockObject $ledger;
	private InvoiceReceiptLinker&MockObject $receipts;
	private Invoice $invoice;
	private OpenItem $item;
	private Journal $journal;
	/** Die stornierte Rechnung 2, aus der eine Zahlung übernommen wird (#398). */
	private Invoice $source;

	protected function setUp(): void {
		$this->invoice = new Invoice();
		$this->invoice->setId(1);
		$this->invoice->setKind(Invoice::KIND_INVOICE);
		$this->invoice->setStatus(Invoice::STATUS_SENT);
		$this->invoice->setNumber('RE-2026-0001');
		$this->invoice->setOpenItemId(10);
		$this->invoice->setDebtorSnapshot('{"name":"Muster GmbH"}');
		$this->item = new OpenItem();
		$this->item->setId(10);
		$this->item->setAmountCents(10000);
		$this->item->setSettledCents(0);
		$this->journal = new Journal();
		$this->journal->setId(55);
		$this->invoice->setDebtorId(5);
		$this->source = new Invoice();
		$this->source->setId(2);
		$this->source->setKind(Invoice::KIND_INVOICE);
		$this->source->setStatus(Invoice::STATUS_CANCELLED);
		$this->source->setNumber('RE-2026-0000');
		$this->source->setDebtorId(5);
	}

	private function service(bool $cashAccountIsBank = true): InvoicePaymentService {
		$this->booking = $this->createMock(BookingService::class);
		$this->journals = $this->createMock(JournalService::class);
		$this->ledger = $this->createMock(InvoicePaymentLedger::class);
		$this->receipts = $this->createMock(InvoiceReceiptLinker::class);
		$invoices = $this->createMock(InvoiceMapper::class);
		$invoices->method('find')->willReturnCallback(fn (int $id): Invoice => $id === 2 ? $this->source : $this->invoice);
		$openItems = $this->createMock(OpenItemMapper::class);
		$openItems->method('find')->willReturn($this->item);
		$journalMapper = $this->createMock(JournalMapper::class);
		$journalMapper->method('find')->willReturn($this->journal);
		$accounts = $this->createMock(AccountMapper::class);
		$accounts->method('find')->willReturnCallback(function (int $id) use ($cashAccountIsBank): Account {
			if ($id === 404) {
				throw new DoesNotExistException('');
			}
			$a = new Account();
			$a->setId($id);
			// 60: ein Rabattkonto, 61: ein stillgelegtes (#403).
			$a->setIsBank(in_array($id, [60, 61], true) ? false : $cashAccountIsBank);
			$a->setActive($id !== 61);
			return $a;
		});
		return new InvoicePaymentService(
			$this->booking,
			$this->journals,
			$this->ledger,
			$invoices,
			$openItems,
			$journalMapper,
			$this->createMock(BankTransactionMapper::class),
			$accounts,
			new TransactionRunner($this->createMock(IDBConnection::class)),
			$this->createMock(AuditService::class),
			$this->createMock(IUserSession::class),
			ClubCurrencyStub::of($this),
			null,
			$this->receipts,
		);
	}

	private function tx(int $amount, ?int $journalId = null): BankTransaction {
		$tx = new BankTransaction();
		$tx->setId(7);
		$tx->setAmountCents($amount);
		$tx->setCounterparty('Max Zahler');
		$tx->setJournalId($journalId);
		return $tx;
	}

	public function testZahlungEingangWirdMitAufteilungGebuchtUndImZahlungsbuchVermerkt(): void {
		$s = $this->service();
		$tx = $this->tx(10000);
		$this->ledger->method('allocate')->willReturn([10 => 6000, 11 => 4000]);
		$this->booking->expects($this->once())->method('assignParts')
			->with($tx, [['accountId' => 10, 'amountCents' => 6000], ['accountId' => 11, 'amountCents' => 4000]])
			->willReturnCallback(function (BankTransaction $t): BankTransaction {
				$t->setJournalId(55);
				return $t;
			});
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 10000, 7, 55, [10 => 6000, 11 => 4000], $this->anything());

		$s->payFromBankTransaction($tx, 1);

		$this->assertSame('RE-2026-0001', $this->journal->getDocumentRef());
		$this->assertSame('Rechnung RE-2026-0001 – Max Zahler', $this->journal->getDescription());
	}

	/** Issue #332: die Anteile der Kostenstellen reisen je Erlöskonto mit – das Umsatzsteuerkonto bleibt ohne. */
	public function testBankzahlungReichtAnteileDerKostenstellenJeTeilDurch(): void {
		$s = $this->service();
		$tx = $this->tx(10000);
		$shares = [10 => [['costCenterId' => 3, 'amountCents' => 5000], ['costCenterId' => 5, 'amountCents' => 3403]]];
		$this->ledger->method('allocate')->willReturn([10 => 8403, 90 => 1597]);
		$this->ledger->method('costCenterShares')->with($this->invoice, [10 => 8403, 90 => 1597])->willReturn($shares);
		$this->booking->expects($this->once())->method('assignParts')
			->with($tx, [
				['accountId' => 10, 'amountCents' => 8403, 'allocations' => $shares[10]],
				['accountId' => 90, 'amountCents' => 1597],
			])
			->willReturnCallback(function (BankTransaction $t): BankTransaction {
				$t->setJournalId(55);
				return $t;
			});
		// Das Zahlungsbuch hält weiter nur die Aufteilung auf die Konten fest.
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 10000, 7, 55, [10 => 8403, 90 => 1597], $this->anything());

		$s->payFromBankTransaction($tx, 1);
	}

	public function testBarzahlungReichtAnteileDerKostenstellenJeZeileDurch(): void {
		$s = $this->service();
		$shares = [10 => [['costCenterId' => 3, 'amountCents' => 10000]]];
		$this->ledger->method('allocate')->willReturn([10 => 10000]);
		$this->ledger->method('costCenterShares')->willReturn($shares);
		$this->journals->expects($this->once())->method('createBookingLines')
			->with($this->anything(), '2026-05-02', $this->anything(), 'RE-2026-0001', [
				['accountId' => 20, 'debitCents' => 10000, 'creditCents' => 0],
				['accountId' => 10, 'debitCents' => 0, 'creditCents' => 10000, 'allocations' => $shares[10]],
			])
			->willReturn($this->journal);

		$s->payManually(1, '2026-05-02', 20);
	}

	/** Issue #366: Die Zahlungsbuchung bekommt das Rechnungs-PDF als Beleg – über den Bankumsatz … */
	public function testBankzahlungVerknuepftDasRechnungsPdf(): void {
		$s = $this->service();
		$this->ledger->method('allocate')->willReturn([10 => 2500]);
		$this->booking->method('assignParts')->willReturnCallback(function (BankTransaction $t): BankTransaction {
			$t->setJournalId(55);
			return $t;
		});
		$this->receipts->expects($this->once())->method('linkToJournal')->with($this->invoice, 55);

		$s->payFromBankTransaction($this->tx(2500), 1);
	}

	/** … und bei der Barzahlung ohne Bankumsatz. */
	public function testBarzahlungVerknuepftDasRechnungsPdf(): void {
		$s = $this->service();
		$this->ledger->method('allocate')->willReturn([10 => 10000]);
		$this->journals->method('createBookingLines')->willReturn($this->journal);
		$this->receipts->expects($this->once())->method('linkToJournal')->with($this->invoice, 55);

		$s->payManually(1, '2026-05-02', 20);
	}

	/** Eine abgelehnte Zahlung bucht nichts und verknüpft auch nichts. */
	public function testAbgelehnteZahlungVerknuepftNichts(): void {
		$s = $this->service();
		$this->receipts->expects($this->never())->method('linkToJournal');
		$this->expectException(\InvalidArgumentException::class);

		$s->payFromBankTransaction($this->tx(20000), 1);
	}

	public function testTeilzahlungIstErlaubt(): void {
		$s = $this->service();
		$this->ledger->method('allocate')->willReturn([10 => 2500]);
		$this->booking->method('assignParts')->willReturnCallback(function (BankTransaction $t): BankTransaction {
			$t->setJournalId(55);
			return $t;
		});
		$this->ledger->expects($this->once())->method('record');

		$s->payFromBankTransaction($this->tx(2500), 1);
	}

	public function testZuvielWirdAbgelehntOhneZuBuchen(): void {
		$s = $this->service();
		$this->booking->expects($this->never())->method('assignParts');

		$this->expectException(\InvalidArgumentException::class);
		$s->payFromBankTransaction($this->tx(10001), 1);
	}

	public function testAusgangWirdAbgelehnt(): void {
		$s = $this->service();
		$this->booking->expects($this->never())->method('assignParts');

		$this->expectException(\InvalidArgumentException::class);
		$s->payFromBankTransaction($this->tx(-500), 1);
	}

	public function testBereitsBezahlteRechnungNimmtKeineZahlungMehrAn(): void {
		$this->item->setSettledCents(10000);
		$s = $this->service();

		$this->expectException(\InvalidArgumentException::class);
		$s->payFromBankTransaction($this->tx(500), 1);
	}

	/** @dataProvider nichtZahlbar */
	public function testEntwurfStornoUndStornierteRechnungSindNichtZahlbar(string $kind, string $status): void {
		$this->invoice->setKind($kind);
		$this->invoice->setStatus($status);
		$s = $this->service();

		$this->expectException(\InvalidArgumentException::class);
		$s->payFromBankTransaction($this->tx(500), 1);
	}

	/** @return array<string, array{string, string}> */
	public static function nichtZahlbar(): array {
		return [
			'Entwurf' => [Invoice::KIND_INVOICE, Invoice::STATUS_DRAFT],
			'storniert' => [Invoice::KIND_INVOICE, Invoice::STATUS_CANCELLED],
			'Stornorechnung' => [Invoice::KIND_CREDIT, Invoice::STATUS_ISSUED],
		];
	}

	public function testBereitsZugeordneterUmsatzWirdErstGeloest(): void {
		$s = $this->service();
		$assigned = $this->tx(10000, 99);
		$free = $this->tx(10000);
		$this->booking->expects($this->once())->method('unassign')->with($assigned)->willReturn($free);
		$this->ledger->method('allocate')->willReturn([10 => 10000]);
		$this->booking->method('assignParts')->willReturnCallback(function (BankTransaction $t): BankTransaction {
			$t->setJournalId(55);
			return $t;
		});

		$s->payFromBankTransaction($assigned, 1);
	}

	public function testBarzahlungBuchtGeldkontoAnErloeskonten(): void {
		$s = $this->service();
		$this->ledger->method('allocate')->willReturn([10 => 6000, 11 => 4000]);
		$this->journals->expects($this->once())->method('createBookingLines')
			->with(
				'__verein__',
				'2026-03-10',
				'Rechnung RE-2026-0001 – Muster GmbH',
				'RE-2026-0001',
				[
					['accountId' => 3, 'debitCents' => 10000, 'creditCents' => 0],
					['accountId' => 10, 'debitCents' => 0, 'creditCents' => 6000],
					['accountId' => 11, 'debitCents' => 0, 'creditCents' => 4000],
				],
			)
			->willReturn($this->journal);
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 10000, null, 55, [10 => 6000, 11 => 4000], $this->anything());

		$s->payManually(1, '2026-03-10', 3);
	}

	/** Issue #403: der Rabatt der Positionen wird in einer Begleitbuchung auf das Rabattkonto umgebucht. */
	public function testBankzahlungBuchtDenRabattInEinerBegleitbuchungUm(): void {
		$s = $this->service();
		$tx = $this->tx(8000);
		$tx->setBookingDate('2026-03-10');
		$this->item->setAmountCents(8000);
		$this->ledger->method('allocate')->willReturn([10 => 8000]);
		$this->ledger->method('discountParts')->willReturn(['accountId' => 60, 'parts' => [10 => 2000]]);
		$this->ledger->method('discountCostCenterShares')->with($this->invoice, 60, [10 => 2000])
			->willReturn([10 => [['costCenterId' => 3, 'amountCents' => 2000]]]);
		$this->booking->method('assignParts')->willReturnCallback(function (BankTransaction $t): BankTransaction {
			$t->setJournalId(55);
			return $t;
		});
		$companion = new Journal();
		$companion->setId(56);
		$this->journals->expects($this->once())->method('createBookingLines')
			->with('__verein__', '2026-03-10', 'Rabatt zu Rechnung RE-2026-0001 – Max Zahler', 'RE-2026-0001', [
				['accountId' => 60, 'debitCents' => 2000, 'creditCents' => 0],
				['accountId' => 10, 'debitCents' => 0, 'creditCents' => 2000, 'allocations' => [['costCenterId' => 3, 'amountCents' => 2000]]],
			])
			->willReturn($companion);
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 8000, 7, 55, [10 => 8000], $this->anything(), 56, [10 => 2000]);

		$s->payFromBankTransaction($tx, 1);
	}

	public function testBarzahlungBuchtDenRabattAmSelbenTagUm(): void {
		$s = $this->service();
		$this->ledger->method('allocate')->willReturn([10 => 10000]);
		$this->ledger->method('discountParts')->willReturn(['accountId' => 60, 'parts' => [10 => 1500, 11 => 500]]);
		$companion = new Journal();
		$companion->setId(56);
		$calls = [];
		$this->journals->method('createBookingLines')->willReturnCallback(function (string $user, string $date, string $text, ?string $ref, array $lines) use (&$calls, $companion): Journal {
			$calls[] = [$date, $text, $lines];
			return count($calls) === 1 ? $this->journal : $companion;
		});
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 10000, null, 55, [10 => 10000], $this->anything(), 56, [10 => 1500, 11 => 500]);

		$s->payManually(1, '2026-03-10', 2);

		$this->assertCount(2, $calls);
		$this->assertSame(['2026-03-10', 'Rabatt zu Rechnung RE-2026-0001 – Muster GmbH', [
			['accountId' => 60, 'debitCents' => 2000, 'creditCents' => 0],
			['accountId' => 10, 'debitCents' => 0, 'creditCents' => 1500],
			['accountId' => 11, 'debitCents' => 0, 'creditCents' => 500],
		]], $calls[1]);
	}

	public function testStillgelegtesRabattkontoLaesstDieZahlungOhneBegleitbuchungDurch(): void {
		$s = $this->service();
		$this->ledger->method('allocate')->willReturn([10 => 10000]);
		$this->ledger->method('discountParts')->willReturn(['accountId' => 61, 'parts' => [10 => 2000]]);
		$this->journals->expects($this->once())->method('createBookingLines')->willReturn($this->journal);
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 10000, null, 55, [10 => 10000], $this->anything(), null, []);

		$s->payManually(1, '2026-03-10', 2);
	}

	/** Issue #398: Fall aus #396 – 593,85 mit 7 % USt bezahlt, storniert, Ersatz über 555,00 ohne Steuer. */
	public function testZahlungAusStornierterRechnungBuchtNurDenUnterschiedDerKonten(): void {
		$s = $this->service();
		$this->item->setAmountCents(55500);
		$this->ledger->method('creditParts')->with(2)->willReturn([10 => 55500, 32 => 3885]);
		$this->ledger->method('allocate')->with($this->invoice, 55500)->willReturn([10 => 55500]);
		// 555,00 von 593,85: anteilig 518,69 Erlös und 36,31 Umsatzsteuer.
		$this->journals->expects($this->once())->method('createBookingLines')
			->with('__verein__', '2026-12-10', 'Rechnung RE-2026-0001 – Muster GmbH – Zahlung aus Rechnung RE-2026-0000', 'RE-2026-0001', [
				['accountId' => 32, 'debitCents' => 3631, 'creditCents' => 0],
				['accountId' => 10, 'debitCents' => 0, 'creditCents' => 3631],
			])
			->willReturn($this->journal);
		$payment = new InvoicePayment();
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 55500, null, 55, [10 => 55500], $this->anything())
			->willReturn($payment);
		$this->ledger->expects($this->once())->method('markTransfer')->with($payment, 2, [10 => 51869, 32 => 3631]);
		$this->receipts->expects($this->once())->method('linkToJournal')->with($this->invoice, 55);

		$s->payFromInvoice(1, 2, '2026-12-10');
	}

	public function testGleicheKontenBrauchenKeineUmbuchung(): void {
		$s = $this->service();
		$this->ledger->method('creditParts')->willReturn([10 => 6000, 11 => 4000]);
		$this->ledger->method('allocate')->willReturn([10 => 6000, 11 => 4000]);
		$this->journals->expects($this->never())->method('createBookingLines');
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 10000, null, null, [10 => 6000, 11 => 4000], $this->anything())
			->willReturn(new InvoicePayment());
		$this->ledger->expects($this->once())->method('markTransfer')->with($this->anything(), 2, [10 => 6000, 11 => 4000]);

		$s->payFromInvoice(1, 2, '2026-12-10');
	}

	/** Mit Rabattkonto (#403) bekommt auch die übernommene Zahlung ihre Begleitbuchung, selbst ohne Umbuchung. */
	public function testUebernommeneZahlungBuchtDenRabattDerNeuenRechnungUm(): void {
		$s = $this->service();
		$this->ledger->method('creditParts')->willReturn([10 => 10000]);
		$this->ledger->method('allocate')->willReturn([10 => 10000]);
		$this->ledger->method('discountParts')->willReturn(['accountId' => 60, 'parts' => [10 => 2000]]);
		$this->journal->setId(77);
		$this->journals->expects($this->once())->method('createBookingLines')
			->with('__verein__', '2026-12-10', $this->stringContains('Rabatt'), $this->anything(), [
				['accountId' => 60, 'debitCents' => 2000, 'creditCents' => 0],
				['accountId' => 10, 'debitCents' => 0, 'creditCents' => 2000],
			])
			->willReturn($this->journal);
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 10000, null, null, [10 => 10000], $this->anything(), 77, [10 => 2000])
			->willReturn(new InvoicePayment());

		$s->payFromInvoice(1, 2, '2026-12-10');
	}

	public function testUebernahmeNimmtHoechstensDasGuthaben(): void {
		$s = $this->service();
		$this->ledger->method('creditParts')->willReturn([10 => 4000]);
		$this->ledger->method('allocate')->with($this->invoice, 4000)->willReturn([11 => 4000]);
		$this->journals->method('createBookingLines')->willReturn($this->journal);
		$this->ledger->expects($this->once())->method('record')
			->with($this->invoice, $this->item, 4000, null, 55, [11 => 4000], $this->anything())
			->willReturn(new InvoicePayment());

		$s->payFromInvoice(1, 2, '2026-12-10');
	}

	/** @dataProvider unpassendeQuellen */
	public function testUebernahmeLehntUnpassendeQuelleAb(string $kind, string $status, int $debtorId, array $credit, ?int $amount): void {
		$s = $this->service();
		$this->source->setKind($kind);
		$this->source->setStatus($status);
		$this->source->setDebtorId($debtorId);
		$this->ledger->method('creditParts')->willReturn($credit);
		$this->ledger->expects($this->never())->method('record');
		$this->journals->expects($this->never())->method('createBookingLines');

		$this->expectException(\InvalidArgumentException::class);
		$s->payFromInvoice(1, 2, '2026-12-10', $amount);
	}

	/** @return array<string, array{string, string, int, array<int, int>, ?int}> */
	public static function unpassendeQuellen(): array {
		return [
			'nicht storniert' => [Invoice::KIND_INVOICE, Invoice::STATUS_PAID, 5, [10 => 5000], null],
			'Stornorechnung' => [Invoice::KIND_CREDIT, Invoice::STATUS_CANCELLED, 5, [10 => 5000], null],
			'anderer Empfänger' => [Invoice::KIND_INVOICE, Invoice::STATUS_CANCELLED, 6, [10 => 5000], null],
			'kein Guthaben' => [Invoice::KIND_INVOICE, Invoice::STATUS_CANCELLED, 5, [], null],
			'mehr als das Guthaben' => [Invoice::KIND_INVOICE, Invoice::STATUS_CANCELLED, 5, [10 => 5000], 6000],
		];
	}

	public function testUmbuchungSaldiertKontenAufBeidenSeiten(): void {
		$shares = [['costCenterId' => 3, 'amountCents' => 5000]];

		$this->assertSame([], InvoicePaymentService::transferLines([10 => 5000], [10 => 5000]));
		$this->assertSame([
			['accountId' => 10, 'debitCents' => 5000, 'creditCents' => 0, 'allocations' => $shares],
			['accountId' => 11, 'debitCents' => 0, 'creditCents' => 5000],
		], InvoicePaymentService::transferLines([10 => 5000], [11 => 5000], [10 => $shares]));
		// Konto 10 steht auf beiden Seiten: saldiert, ohne Kostenstellen.
		$this->assertSame([
			['accountId' => 32, 'debitCents' => 300, 'creditCents' => 0],
			['accountId' => 10, 'debitCents' => 0, 'creditCents' => 300],
		], InvoicePaymentService::transferLines([10 => 4700, 32 => 300], [10 => 5000], [10 => $shares], [10 => $shares]));
	}

	public function testBarzahlungNurAufGeldkonto(): void {
		$s = $this->service(false);
		$this->journals->expects($this->never())->method('createBookingLines');

		$this->expectException(\InvalidArgumentException::class);
		$s->payManually(1, '2026-03-10', 3);
	}

	/** @dataProvider ungueltigeBarzahlungen */
	public function testUngueltigeBarzahlungWirdAbgelehnt(string $date, int $account, ?int $amount): void {
		$s = $this->service();

		$this->expectException(\InvalidArgumentException::class);
		$s->payManually(1, $date, $account, $amount);
	}

	/** @return array<string, array{string, int, int|null}> */
	public static function ungueltigeBarzahlungen(): array {
		return [
			'Datum kaputt' => ['10.03.2026', 3, null],
			'Konto unbekannt' => ['2026-03-10', 404, null],
			'Betrag null' => ['2026-03-10', 3, 0],
			'Betrag zu hoch' => ['2026-03-10', 3, 10001],
		];
	}
}
