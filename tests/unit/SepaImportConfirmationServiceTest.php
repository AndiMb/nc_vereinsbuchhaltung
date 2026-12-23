<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Db\BankTxSepaDetail;
use OCA\Vereinsbuchhaltung\Db\BankTxSepaDetailMapper;
use OCA\Vereinsbuchhaltung\Db\DebitItem;
use OCA\Vereinsbuchhaltung\Db\DebitItemMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\ReturnedDebit;
use OCA\Vereinsbuchhaltung\Db\ReturnedDebitMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Exception\SettlementBlockedException;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\BookingService;
use OCA\Vereinsbuchhaltung\Service\ClaimService;
use OCA\Vereinsbuchhaltung\Service\CostCenter\CostCenterDefaults;
use OCA\Vereinsbuchhaltung\Service\DunningLadderService;
use OCA\Vereinsbuchhaltung\Service\MandateService;
use OCA\Vereinsbuchhaltung\Service\Sepa\ContributionCostCenterResolver;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaImportConfirmationService;
use OCA\Vereinsbuchhaltung\Service\Sepa\SepaImportSettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Verbuchung nach dem Bestätigungsvorgang (Spec §3.10/§5, Issue #72) -
 * Schwerpunkt: die Rücklastschrift-Buchung mit zwei Gegenkonto-Zeilen und die
 * Sammelbuchung des erfolgreichen Einzugs, beide über den wiederverwendeten
 * `BookingService::assignParts()`-Pfad (hier gemockt, siehe Klassendoc dort).
 */
class SepaImportConfirmationServiceTest extends TestCase {

	private BankTxSepaDetailMapper&MockObject $details;
	private BankTransactionMapper&MockObject $txMapper;
	private DebitItemMapper&MockObject $debitItems;
	private OpenItemMapper&MockObject $openItems;
	private ReturnedDebitMapper&MockObject $returnedDebits;
	private ClaimService&MockObject $claims;
	private BookingService&MockObject $bookingService;
	private SepaImportSettingsService&MockObject $settings;
	private MandateService&MockObject $mandates;
	private DunningLadderService&MockObject $dunningLadder;
	private AuditService&MockObject $audit;
	/** Vorgabe-Kostenstellen der Beitragsgruppen (Issue #333); null = Dienst ohne sie, wie vor der Funktion. */
	private (ContributionCostCenterResolver&MockObject)|null $resolver = null;
	private (CostCenterDefaults&MockObject)|null $costCenterDefaults = null;

	/**
	 * @var array<int, ReturnedDebit> DebitItem-Id => bereits vorhandene
	 *                                Rücklastschrift. Callback statt mehrerer with()-Stubs auf derselben
	 *                                Methode, siehe DebitBatchServiceTest/SepaMatchingServiceTest für
	 *                                dieselbe Begründung (Registrierungsreihenfolge verdeckt sonst
	 *                                spätere, spezifischere Stubs).
	 */
	private array $existingReturnedDebits = [];

	protected function setUp(): void {
		$this->details = $this->createMock(BankTxSepaDetailMapper::class);
		$this->txMapper = $this->createMock(BankTransactionMapper::class);
		$this->debitItems = $this->createMock(DebitItemMapper::class);
		$this->openItems = $this->createMock(OpenItemMapper::class);
		$this->returnedDebits = $this->createMock(ReturnedDebitMapper::class);
		$this->returnedDebits->method('findByDebitItem')->willReturnCallback(
			fn (int $debitItemId) => $this->existingReturnedDebits[$debitItemId] ?? null,
		);
		$this->claims = $this->createMock(ClaimService::class);
		$this->bookingService = $this->createMock(BookingService::class);
		$this->settings = $this->createMock(SepaImportSettingsService::class);
		$this->mandates = $this->createMock(MandateService::class);
		$this->dunningLadder = $this->createMock(DunningLadderService::class);
		$this->audit = $this->createMock(AuditService::class);

		$this->details->method('update')->willReturnArgument(0);
		$this->openItems->method('update')->willReturnArgument(0);
		$this->returnedDebits->method('insert')->willReturnCallback(static function (ReturnedDebit $r): ReturnedDebit {
			$r->setId(random_int(1000, 9999));
			return $r;
		});
	}

	private function service(): SepaImportConfirmationService {
		$transaction = $this->createMock(TransactionRunner::class);
		$transaction->method('run')->willReturnCallback(static fn (callable $fn) => $fn());

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('kassenwart');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-10-10 10:00:00'));

		return new SepaImportConfirmationService(
			$this->details,
			$this->txMapper,
			$this->debitItems,
			$this->openItems,
			$this->returnedDebits,
			$this->claims,
			$this->bookingService,
			$this->settings,
			$this->mandates,
			$this->dunningLadder,
			$transaction,
			$this->audit,
			$userSession,
			$time,
			$l10n,
			$this->resolver,
			$this->costCenterDefaults,
		);
	}

	/**
	 * Schaltet die Vorgabe-Kostenstellen ein.
	 *
	 * @param array<int, list<int>|int|null> $byOpenItem Forderung => Werte ihrer Beitragsgruppe
	 * @param list<int> $carryingAccounts Konten, die eine Kostenstelle tragen
	 * @param array<int, list<int>|int|null> $byReturn Forderung => Werte, die ihr Einzug trug
	 */
	private function withCostCenters(array $byOpenItem, array $carryingAccounts = [42], array $byReturn = [], array $usable = [3, 5]): void {
		$list = static fn (mixed $v): array => $v === null ? [] : (array)$v;
		$this->resolver = $this->createMock(ContributionCostCenterResolver::class);
		$this->resolver->method('forReturn')->willReturnCallback(static fn (OpenItem $item): array => $list($byReturn[(int)$item->getId()] ?? null));
		$this->resolver->method('forOpenItem')->willReturnCallback(static fn (OpenItem $item): array => $list($byOpenItem[(int)$item->getId()] ?? null));
		$this->costCenterDefaults = $this->createMock(CostCenterDefaults::class);
		$this->costCenterDefaults->method('usableIds')->willReturn($usable);
		$this->costCenterDefaults->method('fullAllocations')->willReturnCallback(
			static function (string $userId, array $valueIds, int $accountId, int $amountCents) use ($usable, $carryingAccounts): ?array {
				$allocations = [];
				foreach ($valueIds as $valueId) {
					if (in_array($valueId, $usable, true)) {
						$allocations[] = ['costCenterId' => $valueId, 'amountCents' => $amountCents];
					}
				}
				return $allocations !== [] && $amountCents > 0 && in_array($accountId, $carryingAccounts, true) ? $allocations : null;
			},
		);
	}

	private function tx(int $id, int $amountCents, ?int $journalId = null): BankTransaction {
		$tx = new BankTransaction();
		$tx->setId($id);
		$tx->setAmountCents($amountCents);
		$tx->setBookingDate('2026-10-10');
		$tx->setJournalId($journalId);
		return $tx;
	}

	private function detail(int $id, int $bankTxId, int $debitItemId, int $amountCents, bool $isReturn, string $status = BankTxSepaDetail::STATUS_ASSIGNED, ?int $chargesCents = null, ?string $returnReasonCode = null): BankTxSepaDetail {
		$d = new BankTxSepaDetail();
		$d->setId($id);
		$d->setBankTxId($bankTxId);
		$d->setDebitItemId($debitItemId);
		$d->setAmountCents($amountCents);
		$d->setIsReturn($isReturn);
		$d->setChargesCents($chargesCents);
		$d->setReturnReasonCode($returnReasonCode);
		$d->setStatus($status);
		if ($status !== BankTxSepaDetail::STATUS_OPEN) {
			$d->setDecidedAt('2026-10-10 09:00:00');
		}
		return $d;
	}

	private function debitItem(int $id, int $openItemId, int $amountCents, string $iban = 'DE02120300000000202051'): DebitItem {
		$item = new DebitItem();
		$item->setId($id);
		$item->setOpenItemId($openItemId);
		$item->setAmountCents($amountCents);
		$item->setIban($iban);
		return $item;
	}

	private function openItem(int $id, int $memberId, int $amountCents, ?int $accountId): OpenItem {
		$item = new OpenItem();
		$item->setId($id);
		$item->setMemberId($memberId);
		$item->setType(OpenItem::TYPE_CONTRIBUTION);
		$item->setAmountCents($amountCents);
		$item->setAccountId($accountId);
		$item->setStatus('open');
		return $item;
	}

	// --- Guard: alle Detail-Zeilen muessen beurteilt sein ------------------------------

	public function testSettleWirftWennNichtAlleDetailsBeurteiltSind(): void {
		$this->txMapper->method('find')->willReturn($this->tx(1, -5000));
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -5000, true, BankTxSepaDetail::STATUS_OPEN),
		]);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->settle(1);
	}

	// --- Rücklastschrift-Buchung: zwei Gegenkonto-Zeilen (Spec §3.10) ------------------

	public function testRuecklastschriftBuchtZweiGegenkontoZeilen(): void {
		$tx = $this->tx(1, -5000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -5000, true, BankTxSepaDetail::STATUS_ASSIGNED, chargesCents: 500),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(99);
		$this->settings->method('isReturnFeeRechargeEnabled')->willReturn(false);

		$capturedParts = null;
		$this->bookingService->method('assignParts')->willReturnCallback(function (BankTransaction $t, array $parts) use (&$capturedParts): BankTransaction {
			$capturedParts = $parts;
			$t->setJournalId(555);
			return $t;
		});

		$result = $this->service()->settle(1);

		$this->assertSame(['settled' => 0, 'returned' => 1], $result);
		$this->assertCount(2, $capturedParts, 'Erwartet: OAMT-Zeile aufs Erlöskonto + COAM-Zeile aufs Gebührenkonto');
		$this->assertSame(['accountId' => 42, 'amountCents' => 4500], $capturedParts[0]);
		$this->assertSame(['accountId' => 99, 'amountCents' => 500], $capturedParts[1]);
	}

	/** Ohne bekannte Bankgebühr entfällt die zweite Zeile - eine Zeile reicht dann aus. */
	public function testRuecklastschriftOhneGebuehrBuchtNurEineZeile(): void {
		$tx = $this->tx(1, -4500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -4500, true, BankTxSepaDetail::STATUS_ASSIGNED, chargesCents: null),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(null);
		$this->settings->method('isReturnFeeRechargeEnabled')->willReturn(false);

		$capturedParts = null;
		$this->bookingService->method('assignParts')->willReturnCallback(function (BankTransaction $t, array $parts) use (&$capturedParts): BankTransaction {
			$capturedParts = $parts;
			$t->setJournalId(556);
			return $t;
		});

		$this->service()->settle(1);

		$this->assertCount(1, $capturedParts);
		$this->assertSame(['accountId' => 42, 'amountCents' => 4500], $capturedParts[0]);
	}

	public function testRuecklastschriftMitGebuehrOhneEingestelltesKontoWirft(): void {
		$this->txMapper->method('find')->willReturn($this->tx(1, -5000));
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -5000, true, BankTxSepaDetail::STATUS_ASSIGNED, chargesCents: 500),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(null);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->settle(1);
	}

	/** Öffnet die Forderung wieder ("zurückgegeben -> wieder offen", Spec §2.2). */
	public function testRuecklastschriftOeffnetForderungWiederUndLegtReturnedDebitAn(): void {
		$tx = $this->tx(1, -5000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -5000, true, BankTxSepaDetail::STATUS_ASSIGNED, chargesCents: 500),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$openItem = $this->openItem(100, 7, 4500, 42);
		$openItem->setStatus('paid');
		$openItem->setPaidJournalId(321);
		$openItem->setSettledAt('2026-10-05 00:00:00');
		$this->openItems->method('find')->with(100)->willReturn($openItem);
		$this->settings->method('returnFeeAccountId')->willReturn(99);
		$this->settings->method('isReturnFeeRechargeEnabled')->willReturn(false);
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(555);
			return $t;
		});

		$updatedOpenItem = null;
		$this->openItems->method('update')->willReturnCallback(function (OpenItem $o) use (&$updatedOpenItem): OpenItem {
			$updatedOpenItem = $o;
			return $o;
		});
		$createdReturn = null;
		$this->returnedDebits->method('insert')->willReturnCallback(function (ReturnedDebit $r) use (&$createdReturn): ReturnedDebit {
			$r->setId(1);
			$createdReturn = $r;
			return $r;
		});

		$this->service()->settle(1);

		$this->assertSame('open', $updatedOpenItem->getStatus());
		$this->assertNull($updatedOpenItem->getPaidJournalId());
		$this->assertNull($updatedOpenItem->getSettledAt());
		$this->assertSame(10, $createdReturn->getDebitItemId());
		$this->assertSame(500, $createdReturn->getChargesCents());
		$this->assertSame(555, $createdReturn->getJournalId());
	}

	/** Posten-Guard (Spec §3.6/§5): eine Dublette verpufft still statt zu buchen. */
	public function testDoppelteRuecklastschriftDesselbenPostensVerpufftStill(): void {
		$tx = $this->tx(1, -4500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -4500, true, BankTxSepaDetail::STATUS_ASSIGNED),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->existingReturnedDebits[10] = new ReturnedDebit();
		$this->bookingService->expects($this->never())->method('assignParts');

		$result = $this->service()->settle(1);

		$this->assertSame(['settled' => 0, 'returned' => 0], $result);
	}

	// --- Gebühren-Weiterbelastung (Opt-in) ----------------------------------------------

	/** insufficient_funds (AM04) ist eine der beiden Klassen mit automatischer Gebühren-Weiterbelastung (Spec §3.6, Issue #73). */
	public function testGebuehrenWeiterbelastungLegtNeueForderungAn(): void {
		$tx = $this->tx(1, -5000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -5000, true, BankTxSepaDetail::STATUS_ASSIGNED, chargesCents: 500, returnReasonCode: 'AM04'),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(99);
		$this->settings->method('isReturnFeeRechargeEnabled')->willReturn(true);
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(555);
			return $t;
		});

		$feeClaim = new OpenItem();
		$feeClaim->setId(200);
		$this->claims->expects($this->once())->method('createManual')
			->with(7, OpenItem::TYPE_FEE, 500, $this->anything(), '2026-10-10', 99)
			->willReturn($feeClaim);

		$createdReturn = null;
		$this->returnedDebits->method('insert')->willReturnCallback(function (ReturnedDebit $r) use (&$createdReturn): ReturnedDebit {
			$r->setId(1);
			$createdReturn = $r;
			return $r;
		});

		$this->service()->settle(1);

		$this->assertTrue($createdReturn->getFeeRechargeTriggered());
		$this->assertSame(200, $createdReturn->getFeeOpenItemId());
	}

	public function testOhneOptInWirdKeineGebuehrenforderungAngelegt(): void {
		$tx = $this->tx(1, -5000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -5000, true, BankTxSepaDetail::STATUS_ASSIGNED, chargesCents: 500, returnReasonCode: 'AM04'),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(99);
		$this->settings->method('isReturnFeeRechargeEnabled')->willReturn(false);
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(555);
			return $t;
		});
		$this->claims->expects($this->never())->method('createManual');

		$this->service()->settle(1);
	}

	/** Verfeinerung aus #72 (Spec §3.6/Issue #73): "disputed" (hier MD06) belastet die Gebühr nie automatisch, auch nicht bei aktiviertem Opt-in. */
	public function testGebuehrenWeiterbelastungGreiftNichtBeiDisputed(): void {
		$tx = $this->tx(1, -5000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -5000, true, BankTxSepaDetail::STATUS_ASSIGNED, chargesCents: 500, returnReasonCode: 'MD06'),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(99);
		$this->settings->method('isReturnFeeRechargeEnabled')->willReturn(true);
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(555);
			return $t;
		});
		$this->claims->expects($this->never())->method('createManual');

		$this->service()->settle(1);
	}

	// --- Rückgabe-Klassen-Folgen (Spec §3.6, Issue #73): Mandats-Sperre + Zahlungsaufforderung ---

	public function testAccountUnusableSperrtDasMandatUndLoestZahlungsaufforderungAus(): void {
		$tx = $this->tx(1, -4500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -4500, true, BankTxSepaDetail::STATUS_ASSIGNED, returnReasonCode: 'AC01'),
		]);
		$debitItem = $this->debitItem(10, 100, 4500);
		$debitItem->setMandateId(55);
		$this->debitItems->method('find')->with(10)->willReturn($debitItem);
		$openItem = $this->openItem(100, 7, 4500, 42);
		$this->openItems->method('find')->with(100)->willReturn($openItem);
		$this->settings->method('returnFeeAccountId')->willReturn(null);
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(555);
			return $t;
		});

		$this->mandates->expects($this->once())->method('suspendDueToReturnedDebit')->with(55, $this->isType('int'), $this->isType('string'));
		$this->dunningLadder->expects($this->once())->method('triggerPaymentRequest')->with($this->callback(fn (OpenItem $i) => $i->getId() === 100), $this->isInstanceOf(\Closure::class));

		$this->service()->settle(1);
	}

	public function testDeceasedSperrtMandatAberLoestKeineZahlungsaufforderungAus(): void {
		$tx = $this->tx(1, -4500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -4500, true, BankTxSepaDetail::STATUS_ASSIGNED, returnReasonCode: 'MD07'),
		]);
		$debitItem = $this->debitItem(10, 100, 4500);
		$debitItem->setMandateId(55);
		$this->debitItems->method('find')->with(10)->willReturn($debitItem);
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(null);
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(555);
			return $t;
		});

		$this->mandates->expects($this->once())->method('suspendDueToReturnedDebit');
		$this->dunningLadder->expects($this->never())->method('triggerPaymentRequest');

		$this->service()->settle(1);
	}

	public function testInsufficientFundsLoestNurZahlungsaufforderungOhneMandatsSperreAus(): void {
		$tx = $this->tx(1, -4500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -4500, true, BankTxSepaDetail::STATUS_ASSIGNED, returnReasonCode: 'AM04'),
		]);
		$debitItem = $this->debitItem(10, 100, 4500);
		$debitItem->setMandateId(55);
		$this->debitItems->method('find')->with(10)->willReturn($debitItem);
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(null);
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(555);
			return $t;
		});

		$this->mandates->expects($this->never())->method('suspendDueToReturnedDebit');
		$this->dunningLadder->expects($this->once())->method('triggerPaymentRequest');

		$this->service()->settle(1);
	}

	public function testTechnicalLoestWederSperreNochZahlungsaufforderungAus(): void {
		$tx = $this->tx(1, -4500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -4500, true, BankTxSepaDetail::STATUS_ASSIGNED, returnReasonCode: 'AG02'),
		]);
		$debitItem = $this->debitItem(10, 100, 4500);
		$debitItem->setMandateId(55);
		$this->debitItems->method('find')->with(10)->willReturn($debitItem);
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(null);
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(555);
			return $t;
		});

		$this->mandates->expects($this->never())->method('suspendDueToReturnedDebit');
		$this->dunningLadder->expects($this->never())->method('triggerPaymentRequest');

		$this->service()->settle(1);
	}

	/** Best effort (Klassendoc reactToReturn()): eine geworfene Sperre darf die bereits korrekt gebuchte Rücklastschrift nicht scheitern lassen. */
	public function testFehlerBeiDerAutomatischenSperreLaesstDieVerbuchungNichtScheitern(): void {
		$tx = $this->tx(1, -4500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -4500, true, BankTxSepaDetail::STATUS_ASSIGNED, returnReasonCode: 'AC01'),
		]);
		$debitItem = $this->debitItem(10, 100, 4500);
		$debitItem->setMandateId(55);
		$this->debitItems->method('find')->with(10)->willReturn($debitItem);
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(null);
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(555);
			return $t;
		});
		$this->mandates->method('suspendDueToReturnedDebit')->willThrowException(new \RuntimeException('DB weg'));

		$result = $this->service()->settle(1);

		$this->assertSame(['settled' => 0, 'returned' => 1], $result);
	}

	// --- Sammelbuchung des erfolgreichen Einzugs (Spec §3.10) --------------------------

	public function testSammelbuchungGruppiertNachErloeskontoUndSchliesstForderungenAb(): void {
		$tx = $this->tx(1, 9500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, 4500, false, BankTxSepaDetail::STATUS_ASSIGNED),
			$this->detail(2, 1, 11, 5000, false, BankTxSepaDetail::STATUS_ASSIGNED),
		]);
		$this->debitItems->method('find')->willReturnMap([
			[10, $this->debitItem(10, 100, 4500)],
			[11, $this->debitItem(11, 101, 5000)],
		]);
		$this->openItems->method('find')->willReturnMap([
			[100, $this->openItem(100, 7, 4500, 42)],
			[101, $this->openItem(101, 8, 5000, 42)], // dasselbe Erlöskonto - muss summiert werden
		]);

		$capturedParts = null;
		$this->bookingService->method('assignParts')->willReturnCallback(function (BankTransaction $t, array $parts) use (&$capturedParts): BankTransaction {
			$capturedParts = $parts;
			$t->setJournalId(777);
			return $t;
		});

		$updated = [];
		$this->openItems->method('update')->willReturnCallback(function (OpenItem $o) use (&$updated): OpenItem {
			$updated[(int)$o->getId()] = $o;
			return $o;
		});

		$result = $this->service()->settle(1);

		$this->assertSame(['settled' => 2, 'returned' => 0], $result);
		$this->assertCount(1, $capturedParts, 'Beide Posten teilen sich dasselbe Erlöskonto - eine gemeinsame Zeile');
		$this->assertSame(['accountId' => 42, 'amountCents' => 9500], $capturedParts[0]);
		$this->assertSame('paid', $updated[100]->getStatus());
		$this->assertSame(777, $updated[100]->getPaidJournalId());
		$this->assertSame('paid', $updated[101]->getStatus());
	}

	/** Issue #333: jeder Posten bringt die Kostenstelle seiner Beitragsgruppe mit; der Teil je Erlöskonto trägt die Summen. */
	public function testSammelbuchungTraegtDieKostenstellenDerBeitragsgruppen(): void {
		$this->withCostCenters([100 => 3, 101 => null, 102 => 5]);
		$tx = $this->tx(1, 6500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, 3000, false, BankTxSepaDetail::STATUS_ASSIGNED),
			$this->detail(2, 1, 11, 2000, false, BankTxSepaDetail::STATUS_ASSIGNED),
			$this->detail(3, 1, 12, 1500, false, BankTxSepaDetail::STATUS_ASSIGNED),
		]);
		$this->debitItems->method('find')->willReturnMap([
			[10, $this->debitItem(10, 100, 3000)],
			[11, $this->debitItem(11, 101, 2000)],
			[12, $this->debitItem(12, 102, 1500)],
		]);
		$this->openItems->method('find')->willReturnMap([
			[100, $this->openItem(100, 7, 3000, 42)],
			[101, $this->openItem(101, 8, 2000, 42)],
			[102, $this->openItem(102, 9, 1500, 42)],
		]);
		$capturedParts = null;
		$this->bookingService->method('assignParts')->willReturnCallback(function (BankTransaction $t, array $parts) use (&$capturedParts): BankTransaction {
			$capturedParts = $parts;
			$t->setJournalId(777);
			return $t;
		});

		$this->service()->settle(1);

		$this->assertSame([
			['accountId' => 42, 'amountCents' => 6500, 'allocations' => [
				['costCenterId' => 3, 'amountCents' => 3000],
				['costCenterId' => 5, 'amountCents' => 1500],
			]],
		], $capturedParts);
	}

	/** Vorgaben je Dimension (#354): jeder Wert der Gruppe bekommt den Betrag des Postens. */
	public function testSammelbuchungMitVorgabenInZweiDimensionen(): void {
		$this->withCostCenters([100 => [11, 21], 101 => [12]], usable: [11, 12, 21]);
		$tx = $this->tx(1, 5000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, 3000, false, BankTxSepaDetail::STATUS_ASSIGNED),
			$this->detail(2, 1, 11, 2000, false, BankTxSepaDetail::STATUS_ASSIGNED),
		]);
		$this->debitItems->method('find')->willReturnMap([
			[10, $this->debitItem(10, 100, 3000)],
			[11, $this->debitItem(11, 101, 2000)],
		]);
		$this->openItems->method('find')->willReturnMap([
			[100, $this->openItem(100, 7, 3000, 42)],
			[101, $this->openItem(101, 8, 2000, 42)],
		]);
		$capturedParts = null;
		$this->bookingService->method('assignParts')->willReturnCallback(function (BankTransaction $t, array $parts) use (&$capturedParts): BankTransaction {
			$capturedParts = $parts;
			$t->setJournalId(777);
			return $t;
		});

		$this->service()->settle(1);

		$this->assertSame([
			['accountId' => 42, 'amountCents' => 5000, 'allocations' => [
				['costCenterId' => 11, 'amountCents' => 3000],
				['costCenterId' => 21, 'amountCents' => 3000],
				['costCenterId' => 12, 'amountCents' => 2000],
			]],
		], $capturedParts);
	}

	public function testZahlungseingangMitVorgabenInZweiDimensionen(): void {
		$this->withCostCenters([100 => [11, 21]], usable: [11, 21]);
		$this->txMapper->method('find')->willReturn($this->tx(1, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->bookingService->expects($this->once())->method('assign')
			->with($this->anything(), 42, [['costCenterId' => 11, 'amountCents' => 4500], ['costCenterId' => 21, 'amountCents' => 4500]])
			->willReturnCallback(static function (BankTransaction $t) {
				$t->setJournalId(900);
				return $t;
			});

		$this->service()->confirmIncomingPayment(1, 100);
	}

	/** Ein Erlöskonto, das keine Kostenstelle trägt, darf die Verbuchung nicht scheitern lassen: der Teil bleibt ohne. */
	public function testSammelbuchungAufNichtTragendemKontoBleibtOhneKostenstelle(): void {
		$this->withCostCenters([100 => 3], carryingAccounts: []);
		$tx = $this->tx(1, 3000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([$this->detail(1, 1, 10, 3000, false, BankTxSepaDetail::STATUS_ASSIGNED)]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 3000));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 3000, 42));
		$capturedParts = null;
		$this->bookingService->method('assignParts')->willReturnCallback(function (BankTransaction $t, array $parts) use (&$capturedParts): BankTransaction {
			$capturedParts = $parts;
			$t->setJournalId(777);
			return $t;
		});

		$this->service()->settle(1);

		$this->assertSame([['accountId' => 42, 'amountCents' => 3000]], $capturedParts);
	}

	/** Die Rückgabe nimmt den Erlös der Kostenstelle wieder heraus; die Bankgebühr gehört keiner Kostenstelle. */
	public function testRuecklastschriftTraegtDieZuordnungUndDieGebuehrKeine(): void {
		// Die heutige Vorgabe (5) zählt nicht – maßgeblich ist, was der Einzug trug (3).
		$this->withCostCenters([100 => 5], byReturn: [100 => 3]);
		$tx = $this->tx(1, -5000);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -5000, true, BankTxSepaDetail::STATUS_ASSIGNED, chargesCents: 500),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(99);
		$this->settings->method('isReturnFeeRechargeEnabled')->willReturn(false);
		$capturedParts = null;
		$this->bookingService->method('assignParts')->willReturnCallback(function (BankTransaction $t, array $parts) use (&$capturedParts): BankTransaction {
			$capturedParts = $parts;
			$t->setJournalId(555);
			return $t;
		});

		$this->service()->settle(1);

		$this->assertSame([
			['accountId' => 42, 'amountCents' => 4500, 'allocations' => [['costCenterId' => 3, 'amountCents' => 4500]]],
			['accountId' => 99, 'amountCents' => 500],
		], $capturedParts);
	}

	public function testZahlungseingangTraegtDieKostenstelleDerBeitragsgruppe(): void {
		$this->withCostCenters([100 => 3]);
		$this->txMapper->method('find')->willReturn($this->tx(1, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->bookingService->expects($this->once())->method('assign')
			->with($this->anything(), 42, [['costCenterId' => 3, 'amountCents' => 4500]])
			->willReturnCallback(static function (BankTransaction $t) {
				$t->setJournalId(900);
				return $t;
			});

		$this->service()->confirmIncomingPayment(1, 100);
	}

	/**
	 * Liegt die Vorgabe nicht unter den nutzbaren Werten (etwa weil die
	 * Standarddimension inaktiv ist oder der Wert zu einer anderen Dimension
	 * gehört), bucht der Zahlungseingang ohne Zuordnung und wirft nichts.
	 */
	public function testStandarddimensionInaktivBuchtOhneZuordnung(): void {
		$this->withCostCenters([100 => 3], usable: [5]);
		$this->txMapper->method('find')->willReturn($this->tx(1, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->bookingService->expects($this->once())->method('assign')
			->with($this->anything(), 42, null)
			->willReturnCallback(static function (BankTransaction $t) {
				$t->setJournalId(900);
				return $t;
			});

		$this->service()->confirmIncomingPayment(1, 100);
	}

	/** Ohne Vorgabe sagt der Aufruf nichts zur Kostenstelle – wie vor der Funktion. */
	public function testZahlungseingangOhneVorgabeSagtNichtsZurKostenstelle(): void {
		$this->withCostCenters([]);
		$this->txMapper->method('find')->willReturn($this->tx(1, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->bookingService->expects($this->once())->method('assign')
			->with($this->anything(), 42, null)
			->willReturnCallback(static function (BankTransaction $t) {
				$t->setJournalId(900);
				return $t;
			});

		$this->service()->confirmIncomingPayment(1, 100);
	}

	public function testSammelbuchungOhneErloeskontoWirft(): void {
		$tx = $this->tx(1, 4500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, 4500, false, BankTxSepaDetail::STATUS_ASSIGNED),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, null));
		$this->settings->method('contributionDefaultAccountId')->willReturn(null);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->settle(1);
	}

	public function testSammelbuchungFaelltAufStandardErloeskontoZurueck(): void {
		$tx = $this->tx(1, 4500);
		$this->txMapper->method('find')->willReturn($tx);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, 4500, false, BankTxSepaDetail::STATUS_ASSIGNED),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, null));
		$this->settings->method('contributionDefaultAccountId')->willReturn(77);

		$capturedParts = null;
		$this->bookingService->method('assignParts')->willReturnCallback(function (BankTransaction $t, array $parts) use (&$capturedParts): BankTransaction {
			$capturedParts = $parts;
			$t->setJournalId(778);
			return $t;
		});

		$this->service()->settle(1);

		$this->assertSame(['accountId' => 77, 'amountCents' => 4500], $capturedParts[0]);
	}

	// --- Vorschau-Rechnung und Schutz vor doppelter Verbuchung (Bankabgleich, Issue #105) ---

	/** Dieselbe Rechnung wie die Verbuchung, ohne zu schreiben: die Vorschau des Bankabgleichs baut darauf. */
	public function testPlanLiefertAufteilungUndPostenOhneZuBuchen(): void {
		$tx = $this->tx(1, 9500);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, 4500, false, BankTxSepaDetail::STATUS_ASSIGNED),
			$this->detail(2, 1, 11, 5000, false, BankTxSepaDetail::STATUS_ASSIGNED),
		]);
		$this->debitItems->method('find')->willReturnMap([
			[10, $this->debitItem(10, 100, 4500)],
			[11, $this->debitItem(11, 101, 5000)],
		]);
		$this->openItems->method('find')->willReturnMap([
			[100, $this->openItem(100, 7, 4500, 42)],
			[101, $this->openItem(101, 8, 5000, 43)],
		]);
		$this->bookingService->expects($this->never())->method('assignParts');
		$this->openItems->expects($this->never())->method('update');

		$plan = $this->service()->plan($tx);

		$this->assertSame(SepaImportConfirmationService::DIRECTION_COLLECTION, $plan['direction']);
		$this->assertSame([['accountId' => 42, 'amountCents' => 4500], ['accountId' => 43, 'amountCents' => 5000]], $plan['parts']);
		$this->assertCount(2, $plan['rows']);
		$this->assertSame(0, $plan['chargesCents']);
	}

	public function testPlanDerRuecklastschriftTrenntGebuehrAbUndNenntDasKonto(): void {
		$tx = $this->tx(1, -5000);
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, -5000, true, BankTxSepaDetail::STATUS_ASSIGNED, chargesCents: 500),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->settings->method('returnFeeAccountId')->willReturn(99);

		$plan = $this->service()->plan($tx);

		$this->assertSame(SepaImportConfirmationService::DIRECTION_RETURN, $plan['direction']);
		$this->assertSame([['accountId' => 42, 'amountCents' => 4500], ['accountId' => 99, 'amountCents' => 500]], $plan['parts']);
		$this->assertSame(500, $plan['chargesCents']);
		$this->assertSame(99, $plan['feeAccountId']);
	}

	/** Eine zweite Verbuchung würde die erste still ersetzen (doAssign() nimmt die Zuordnung zurück): Doppelklick und veraltete Ansicht scheitern stattdessen. */
	public function testBereitsGebuchterUmsatzWirdNichtErneutVerbucht(): void {
		$this->txMapper->method('find')->willReturn($this->tx(1, 4500, 321));
		$this->bookingService->expects($this->never())->method('assignParts');

		try {
			$this->service()->settle(1);
			$this->fail('Erwartet: SettlementBlockedException');
		} catch (SettlementBlockedException $e) {
			$this->assertSame(SettlementBlockedException::REASON_ALREADY_BOOKED, $e->reason);
		}
	}

	/** @return array<string, array{0:list<array{0:int,1:string}>, 1:string}> */
	public static function blockerProvider(): array {
		return [
			'noch nicht alles beurteilt' => [[[1, BankTxSepaDetail::STATUS_OPEN]], SettlementBlockedException::REASON_UNDECIDED],
			'nichts zugeordnet' => [[[1, BankTxSepaDetail::STATUS_REJECTED], [2, BankTxSepaDetail::STATUS_UNMATCHED]], SettlementBlockedException::REASON_NOTHING_ASSIGNED],
		];
	}

	/**
	 * @param list<array{0:int,1:string}> $rows Detail-ID und Status
	 * @dataProvider blockerProvider
	 */
	public function testPlanNenntDenGrundDesHindernissesAlsCode(array $rows, string $reason): void {
		$details = array_map(fn (array $row): BankTxSepaDetail => $this->detail($row[0], 1, 10, 4500, false, $row[1]), $rows);
		$this->details->method('findByBankTx')->with(1)->willReturn($details);

		try {
			$this->service()->plan($this->tx(1, 4500));
			$this->fail('Erwartet: SettlementBlockedException');
		} catch (SettlementBlockedException $e) {
			$this->assertSame($reason, $e->reason);
		}
	}

	public function testGemischteRichtungenSindEinHindernis(): void {
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, 4500, false, BankTxSepaDetail::STATUS_ASSIGNED),
			$this->detail(2, 1, 11, -4500, true, BankTxSepaDetail::STATUS_ASSIGNED),
		]);

		try {
			$this->service()->plan($this->tx(1, 0));
			$this->fail('Erwartet: SettlementBlockedException');
		} catch (SettlementBlockedException $e) {
			$this->assertSame(SettlementBlockedException::REASON_MIXED_DIRECTIONS, $e->reason);
		}
	}

	public function testFehlendesErloeskontoIstEinHindernisMitCode(): void {
		$this->details->method('findByBankTx')->with(1)->willReturn([
			$this->detail(1, 1, 10, 4500, false, BankTxSepaDetail::STATUS_ASSIGNED),
		]);
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 4500));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, null));
		$this->settings->method('contributionDefaultAccountId')->willReturn(null);

		try {
			$this->service()->plan($this->tx(1, 4500));
			$this->fail('Erwartet: SettlementBlockedException');
		} catch (SettlementBlockedException $e) {
			$this->assertSame(SettlementBlockedException::REASON_REVENUE_ACCOUNT_MISSING, $e->reason);
		}
	}

	// --- Zahlungseingang bestätigen -----------------------------------------------------

	public function testZahlungseingangBuchtAufDasErloeskontoUndSchliesstDieForderungAb(): void {
		$this->txMapper->method('find')->willReturn($this->tx(1, 4500));
		$openItem = $this->openItem(100, 7, 4500, 42);
		$this->openItems->method('find')->with(100)->willReturn($openItem);
		$this->bookingService->expects($this->once())->method('assign')->with($this->anything(), 42)->willReturnCallback(static function (BankTransaction $t) {
			$t->setJournalId(900);
			return $t;
		});

		$result = $this->service()->confirmIncomingPayment(1, 100);

		$this->assertSame('paid', $result->getStatus());
		$this->assertSame(900, $result->getPaidJournalId());
		$this->assertSame('kassenwart', $result->getSettledBy());
	}

	public function testZahlungseingangAufBereitsGebuchtenUmsatzWirdAbgelehnt(): void {
		$this->txMapper->method('find')->willReturn($this->tx(1, 4500, 321));
		$this->openItems->method('find')->with(100)->willReturn($this->openItem(100, 7, 4500, 42));
		$this->bookingService->expects($this->never())->method('assign');

		try {
			$this->service()->confirmIncomingPayment(1, 100);
			$this->fail('Erwartet: SettlementBlockedException');
		} catch (SettlementBlockedException $e) {
			$this->assertSame(SettlementBlockedException::REASON_ALREADY_BOOKED, $e->reason);
		}
	}

	public function testZahlungseingangAufNichtMehrOffeneForderungWirdAbgelehnt(): void {
		$this->txMapper->method('find')->willReturn($this->tx(1, 4500));
		$paid = $this->openItem(100, 7, 4500, 42);
		$paid->setStatus('paid');
		$paid->setSettledAt('2026-10-01 00:00:00');
		$this->openItems->method('find')->with(100)->willReturn($paid);
		$this->bookingService->expects($this->never())->method('assign');

		try {
			$this->service()->confirmIncomingPayment(1, 100);
			$this->fail('Erwartet: SettlementBlockedException');
		} catch (SettlementBlockedException $e) {
			$this->assertSame(SettlementBlockedException::REASON_CLAIM_NOT_OPEN, $e->reason);
		}
	}

	// --- Ein Posten gehört zu höchstens einer Zeile je Richtung (Einzelurteil) ---------

	/** Bei zwei Forderungen desselben Mandats mit gleichem Betrag passen zwei Zeilen auf dieselben Kandidaten – dieselbe Summe, aber eine Forderung doppelt abgeschlossen. */
	public function testEinPostenLaesstSichNichtZweiZeilenZuordnen(): void {
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 1000));
		$this->details->method('find')->with(2)->willReturn($this->detail(2, 1, 0, 1000, false, BankTxSepaDetail::STATUS_OPEN));
		$this->details->method('findAssignedToDebitItem')->with(10)->willReturn([$this->detail(1, 1, 10, 1000, false, BankTxSepaDetail::STATUS_ASSIGNED)]);
		$this->details->expects($this->never())->method('update');

		try {
			$this->service()->assign(2, 10);
			$this->fail('Erwartet: SettlementBlockedException');
		} catch (SettlementBlockedException $e) {
			$this->assertSame(SettlementBlockedException::REASON_ITEM_TAKEN, $e->reason);
		}
	}

	public function testDieselbeZeileDarfIhrUrteilAufDenselbenPostenWiederholen(): void {
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 1000));
		$this->details->method('find')->with(1)->willReturn($this->detail(1, 1, 10, 1000, false, BankTxSepaDetail::STATUS_ASSIGNED));
		$this->details->method('findAssignedToDebitItem')->with(10)->willReturn([$this->detail(1, 1, 10, 1000, false, BankTxSepaDetail::STATUS_ASSIGNED)]);

		$saved = $this->service()->assign(1, 10);

		$this->assertSame(10, $saved->getDebitItemId());
	}

	/** Gutschrift und Rückgabe sind verschiedene Richtungen: derselbe Posten kann erst eingezogen und später zurückgegeben werden. */
	public function testGutschriftUndRueckgabeDesselbenPostensSchliessenEinanderNichtAus(): void {
		$this->debitItems->method('find')->with(10)->willReturn($this->debitItem(10, 100, 1000));
		$this->details->method('find')->with(2)->willReturn($this->detail(2, 5, 0, -1000, true, BankTxSepaDetail::STATUS_OPEN));
		$this->details->method('findAssignedToDebitItem')->with(10)->willReturn([$this->detail(1, 1, 10, 1000, false, BankTxSepaDetail::STATUS_ASSIGNED)]);

		$saved = $this->service()->assign(2, 10);

		$this->assertSame(BankTxSepaDetail::STATUS_ASSIGNED, $saved->getStatus());
	}

	/** Spenden (#406) gehen auf das Spendenkonto, nie auf das Konto für Beiträge. */
	public function testSpendeOhneKontoNenntDasFehlendeSpendenkonto(): void {
		$this->txMapper->method('find')->willReturn($this->tx(1, 2500));
		$this->details->method('findByBankTx')->willReturn([$this->detail(1, 1, 10, 2500, false)]);
		$this->debitItems->method('find')->willReturn($this->debitItem(10, 100, 2500));
		$item = $this->openItem(100, 7, 2500, null);
		$item->setType(OpenItem::TYPE_DONATION);
		$this->openItems->method('find')->willReturn($item);
		$this->settings->method('contributionDefaultAccountId')->willReturn(42);
		$this->settings->method('donationDefaultAccountId')->willReturn(null);

		$this->expectException(SettlementBlockedException::class);
		$this->expectExceptionMessage('kein Konto für Spenden');
		$this->service()->settle(1);
	}

	public function testSpendeWirdAufDasSpendenkontoGebucht(): void {
		$this->txMapper->method('find')->willReturn($this->tx(1, 2500));
		$this->details->method('findByBankTx')->willReturn([$this->detail(1, 1, 10, 2500, false)]);
		$this->debitItems->method('find')->willReturn($this->debitItem(10, 100, 2500));
		$item = $this->openItem(100, 7, 2500, null);
		$item->setType(OpenItem::TYPE_DONATION);
		$this->openItems->method('find')->willReturn($item);
		$this->settings->method('contributionDefaultAccountId')->willReturn(42);
		$this->settings->method('donationDefaultAccountId')->willReturn(50);
		$captured = null;
		$this->bookingService->method('assignParts')->willReturnCallback(static function (BankTransaction $t, array $parts) use (&$captured): BankTransaction {
			$captured = $parts;
			$t->setJournalId(555);
			return $t;
		});

		$this->service()->settle(1);

		$this->assertSame([50], array_column($captured, 'accountId'));
	}
}
