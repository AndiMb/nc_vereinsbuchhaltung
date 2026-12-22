<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\DebitBatch;
use OCA\Vereinsbuchhaltung\Db\DebitBatchMapper;
use OCA\Vereinsbuchhaltung\Db\DebitItem;
use OCA\Vereinsbuchhaltung\Db\DebitItemMapper;
use OCA\Vereinsbuchhaltung\Db\Mandate;
use OCA\Vereinsbuchhaltung\Db\MandateAmendment;
use OCA\Vereinsbuchhaltung\Db\MandateAmendmentMapper;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\Member;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\OpenItem;
use OCA\Vereinsbuchhaltung\Db\OpenItemMapper;
use OCA\Vereinsbuchhaltung\Db\ReturnedDebitMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCA\Vereinsbuchhaltung\Service\DebitBatchService;
use OCA\Vereinsbuchhaltung\Service\DebitBatchStateMachine;
use OCA\Vereinsbuchhaltung\Service\DebitBatchXmlStorageService;
use OCA\Vereinsbuchhaltung\Service\DebitRunQueryService;
use OCA\Vereinsbuchhaltung\Service\MandateService;
use OCA\Vereinsbuchhaltung\Service\NonEeaDebtorService;
use OCA\Vereinsbuchhaltung\Service\Sepa\PainXmlBuilder;
use OCA\Vereinsbuchhaltung\Service\SepaDebtorAccountService;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubClockStub;
use OCA\Vereinsbuchhaltung\Tests\Unit\Support\ClubCurrencyStub;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Freigabe-Gate des Einzugszyklus (Spec §2.2/§3.5, Issue #71): Snapshot +
 * pain.008 entstehen bei {@see DebitBatchService::release()} gemeinsam,
 * Einreichung ist ein zweiter Schritt. Schwerpunkt dieses Tests: die
 * Statusmaschine im Zusammenspiel mit echten Daten, byte-identisches
 * Nachrendern und XSD-Validierung der erzeugten pain.008-Datei.
 *
 * {@see DebitRunQueryService}/{@see MandateService} sind gemockt (deren
 * eigenes Verhalten prüfen {@see \OCA\Vereinsbuchhaltung\Tests\Unit\MandateServiceTest}
 * und die künftigen DebitRunQueryService-Tests aus Issue #70) –
 * DebitBatchService orchestriert nur, siehe Klassendoc dort.
 */
class DebitBatchServiceTest extends TestCase {
	/** Vereinswährung des Dienstes (#202). */
	private string $currencyCode = 'EUR';

	private const SCHEMA = __DIR__ . '/../schema/pain.008.001.02.xsd';

	private DebitBatchMapper&MockObject $batchMapper;
	private DebitItemMapper&MockObject $itemMapper;
	private OpenItemMapper&MockObject $openItems;
	private DebitRunQueryService&MockObject $runQuery;
	private MandateMapper&MockObject $mandateMapper;
	private MandateAmendmentMapper&MockObject $amendmentMapper;
	private MandateService&MockObject $mandateService;
	private MemberMapper&MockObject $memberMapper;
	private AccountMapper&MockObject $accountMapper;
	private SepaDebtorAccountService&MockObject $debtorAccount;
	private DebitBatchXmlStorageService&MockObject $xmlStorage;
	private TransactionRunner&MockObject $transaction;
	private AuditService&MockObject $audit;
	private IAppConfig&MockObject $config;
	private ReturnedDebitMapper&MockObject $returnedDebits;

	/** @var array<int, MandateAmendment[]> siehe amendmentMapper-Stub in setUp() */
	private array $openAmendmentsByMandate = [];
	/** false = eine andere Anfrage hat den Lauf seit dem Laden eingereicht, verworfen oder verschoben */
	private bool $stillReleased = true;

	protected function setUp(): void {
		$this->batchMapper = $this->createMock(DebitBatchMapper::class);
		$this->itemMapper = $this->createMock(DebitItemMapper::class);
		$this->openItems = $this->createMock(OpenItemMapper::class);
		$this->runQuery = $this->createMock(DebitRunQueryService::class);
		$this->mandateMapper = $this->createMock(MandateMapper::class);
		$this->amendmentMapper = $this->createMock(MandateAmendmentMapper::class);
		$this->mandateService = $this->createMock(MandateService::class);
		$this->memberMapper = $this->createMock(MemberMapper::class);
		$this->accountMapper = $this->createMock(AccountMapper::class);
		$this->debtorAccount = $this->createMock(SepaDebtorAccountService::class);
		$this->xmlStorage = $this->createMock(DebitBatchXmlStorageService::class);
		$this->xmlStorage->method('isEnabled')->willReturn(false);
		$this->transaction = $this->createMock(TransactionRunner::class);
		$this->transaction->method('run')->willReturnCallback(static fn (callable $fn) => $fn());
		$this->transaction->method('runWithRetry')->willReturnCallback(static fn (callable $fn) => $fn());
		$this->audit = $this->createMock(AuditService::class);
		$this->config = $this->createMock(IAppConfig::class);
		$this->returnedDebits = $this->createMock(ReturnedDebitMapper::class);

		// Callback statt zweier method()->with()-Stubs: mehrere with()-Varianten
		// auf demselben Methodennamen werden von PHPUnit in Registrierungs-
		// reihenfolge geprueft, ein spaeter im Testfall registriertes,
		// spezifischeres with(3) wuerde vom hier zuerst registrierten
		// "matcht immer"-Stub verdeckt (siehe openAmendmentsByMandate unten).
		$this->amendmentMapper->method('findOpenByMandate')->willReturnCallback(
			fn (int $mandateId) => $this->openAmendmentsByMandate[$mandateId] ?? [],
		);
		$this->batchMapper->method('insert')->willReturnCallback(static function (DebitBatch $b): DebitBatch {
			if ($b->getId() === null) {
				$b->setId(random_int(1000, 9999));
			}
			return $b;
		});
		$this->batchMapper->method('update')->willReturnArgument(0);
		$this->batchMapper->method('claimTransition')->willReturnCallback(fn (): bool => $this->stillReleased);
		$this->batchMapper->method('claimDueDate')->willReturnCallback(fn (): bool => $this->stillReleased);
		$this->itemMapper->method('insert')->willReturnCallback(static function (DebitItem $i): DebitItem {
			if ($i->getId() === null) {
				$i->setId(random_int(1000, 9999));
			}
			return $i;
		});
	}

	private function service(): DebitBatchService {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('kassenwart');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(static function (string $singular, string $plural, int $count, array $parameters = []): string {
			$text = str_replace('%n', (string)$count, $count === 1 ? $singular : $plural);
			return vsprintf($text, $parameters);
		});

		return new DebitBatchService(
			$this->batchMapper,
			$this->itemMapper,
			$this->openItems,
			$this->runQuery,
			$this->mandateMapper,
			$this->amendmentMapper,
			$this->mandateService,
			$this->memberMapper,
			new DebitBatchStateMachine($this->createMock(IL10N::class)),
			$this->accountMapper,
			$this->debtorAccount,
			new PainXmlBuilder(),
			$this->xmlStorage,
			$this->transaction,
			$this->audit,
			$userSession,
			$this->config,
			$l10n,
			$this->returnedDebits,
			ClubClockStub::system(),
			ClubCurrencyStub::of($this, $this->currencyCode),
			new NonEeaDebtorService($this->mandateMapper, $this->memberMapper, $l10n),
		);
	}

	/** Grundeinstellungen, die release() vor jeder Freigabe prüft. */
	private function configureBaseSettings(string $iban = 'DE12500105170648489890'): void {
		$this->config->method('getValueString')->willReturnCallback(static function (string $app, string $key, string $default = ''): string {
			return match ($key) {
				'sepa_creditor_id' => 'DE98ZZZ09999999999',
				'club_name' => 'Testverein e. V.',
				default => $default,
			};
		});
		$this->debtorAccount->method('getAccountId')->willReturn(5);
		$account = new Account();
		$account->setId(5);
		$account->setIban($iban);
		$this->accountMapper->method('find')->with(5, \OCA\Vereinsbuchhaltung\AppInfo\Application::BOOK)->willReturn($account);
	}

	private function claim(int $id, int $memberId, int $amountCents, string $dueDate = '2026-10-01', string $description = 'Vereinsbeitrag'): OpenItem {
		$item = new OpenItem();
		$item->setId($id);
		$item->setMemberId($memberId);
		$item->setType(OpenItem::TYPE_CONTRIBUTION);
		$item->setAmountCents($amountCents);
		$item->setDueDate($dueDate);
		$item->setDescription($description);
		$item->setStatus('open');
		$item->setDebtor('Katrin Brunner');
		$item->setCreatedAt('2026-01-01T00:00:00+00:00');
		return $item;
	}

	private function mandate(int $id, int $memberId, string $iban = 'DE02120300000000202051', ?string $bic = 'BYLADEM1001', string $holder = 'Katrin Brunner', string $reference = 'M20260101-ABCDEF', string $signedAt = '2024-01-01'): Mandate {
		$m = new Mandate();
		$m->setId($id);
		$m->setMemberId($memberId);
		$m->setIban($iban);
		$m->setBic($bic);
		$m->setAccountHolder($holder);
		$m->setMandateReference($reference);
		$m->setSignedAt($signedAt);
		$m->setStatus(Mandate::STATUS_ACTIVE);
		$m->setCreatedAt('2024-01-01T00:00:00+00:00');
		return $m;
	}

	// --- Freigabe (Schritt 1) ------------------------------------------------------

	public function testReleaseErzeugtBatchUndItemMitSnapshot(): void {
		$this->configureBaseSettings();
		$claim = $this->claim(10, 1, 4250, '2026-10-01', 'Vereinsbeitrag');
		$this->runQuery->method('preview')->with('2026-10-01')->willReturn([$claim]);
		$mandate = $this->mandate(3, 1);
		$this->mandateMapper->method('findLiveByMember')->with(1)->willReturn([$mandate]);

		/** @var DebitItem|null $createdItem */
		$createdItem = null;
		$this->itemMapper->method('insert')->willReturnCallback(function (DebitItem $item) use (&$createdItem): DebitItem {
			$item->setId(99);
			$createdItem = $item;
			return $item;
		});

		$batch = $this->service()->release('2026-10-01');

		$this->assertSame(DebitBatch::STATUS_RELEASED, $batch->getStatus());
		$this->assertSame('2026-10-01', $batch->getDueDate());
		$this->assertSame('kassenwart', $batch->getReleasedBy());
		$this->assertNotNull($batch->getReleasedAt());
		$this->assertNotNull($batch->getMsgId());
		$this->assertNotNull($batch->getCreationDateTime());
		$this->assertSame('DE98ZZZ09999999999', $batch->getCreditorId());
		$this->assertSame('Testverein e. V.', $batch->getCreditorName());
		$this->assertSame('DE12500105170648489890', $batch->getCreditorIban());
		$this->assertNull($batch->getCreditorBic());

		$this->assertNotNull($createdItem);
		$this->assertSame(10, $createdItem->getOpenItemId());
		// #301: der Unique-Index auf live_open_item_id hält die Forderung für diesen Lauf.
		$this->assertSame(10, $createdItem->getLiveOpenItemId());
		$this->assertSame(3, $createdItem->getMandateId());
		$this->assertSame(4250, $createdItem->getAmountCents());
		$this->assertSame('DE02120300000000202051', $createdItem->getIban());
		$this->assertSame('BYLADEM1001', $createdItem->getBic());
		$this->assertSame('Katrin Brunner', $createdItem->getAccountHolder());
		$this->assertSame('M20260101-ABCDEF', $createdItem->getMandateReference());
		$this->assertSame('2024-01-01', $createdItem->getSignedDate());
		$this->assertSame('RCUR', $createdItem->getSequenceType());
		$this->assertSame('Vereinsbeitrag', $createdItem->getRemittanceInfo());
		$this->assertNotNull($createdItem->getEndToEndId());
		$this->assertFalse($createdItem->getAmendmentIndicator());
		$this->assertNull($createdItem->getOriginalDebtorAccount());
	}

	public function testReleaseMitOffenemKontowechselAmendmentSetztSmnda(): void {
		$this->configureBaseSettings();
		$claim = $this->claim(10, 1, 1000);
		$this->runQuery->method('preview')->willReturn([$claim]);
		$this->mandateMapper->method('findLiveByMember')->willReturn([$this->mandate(3, 1)]);

		$amendment = new MandateAmendment();
		$amendment->setId(7);
		$amendment->setMandateId(3);
		$amendment->setType(MandateAmendment::TYPE_ACCOUNT);
		$amendment->setStatus(MandateAmendment::STATUS_OPEN);
		$amendment->setCreatedAt('2026-01-01T00:00:00+00:00');
		$this->openAmendmentsByMandate[3] = [$amendment];

		/** @var DebitItem|null $createdItem */
		$createdItem = null;
		$this->itemMapper->method('insert')->willReturnCallback(function (DebitItem $item) use (&$createdItem): DebitItem {
			$item->setId(99);
			$createdItem = $item;
			return $item;
		});

		$this->service()->release('2026-10-01');

		$this->assertTrue($createdItem->getAmendmentIndicator());
		$this->assertSame('SMNDA', $createdItem->getOriginalDebtorAccount());
	}

	/**
	 * #301: Die Auswahl läuft innerhalb der wiederholbaren Transaktion. Verliert
	 * die Freigabe den Wettlauf am Unique-Index, wählt der nächste Versuch neu –
	 * und findet nichts mehr, statt dieselbe Forderung ein zweites Mal zu nehmen.
	 */
	public function testReleaseWaehltBeiWiederholungNeuAus(): void {
		$this->configureBaseSettings();
		$claim = $this->claim(10, 1, 4250, '2026-10-01', 'Vereinsbeitrag');
		// Erster Versuch sieht die Forderung, der zweite (nach dem Commit des anderen Requests) nicht mehr.
		$this->runQuery->expects($this->exactly(2))->method('preview')->willReturnOnConsecutiveCalls([$claim], []);
		$this->mandateMapper->method('findLiveByMember')->willReturn([$this->mandate(3, 1)]);
		$transaction = $this->createMock(TransactionRunner::class);
		$transaction->method('runWithRetry')->willReturnCallback(static function (callable $fn) {
			$fn(); // erster Versuch – angenommen, er scheitert beim Commit am Unique-Index
			return $fn();
		});
		$this->transaction = $transaction;

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->release('2026-10-01');
	}

	public function testReleaseWirftWennNichtsFaelligIst(): void {
		$this->configureBaseSettings();
		$this->runQuery->method('preview')->willReturn([]);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->release('2026-10-01');
	}

	public function testReleaseWirftWennGlaeubigerIdFehlt(): void {
		$this->config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => $default);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->release('2026-10-01');
	}

	public function testReleaseWirftBeiUngueltigemDatum(): void {
		$this->configureBaseSettings();
		$this->expectException(\InvalidArgumentException::class);
		$this->service()->release('nicht-ein-datum');
	}

	// --- Byte-identisches Nachrendern + XSD-Validierung -----------------------------

	public function testRenderXmlIstByteIdentischUndSchemakonform(): void {
		$this->configureBaseSettings();
		$claim = $this->claim(10, 1, 4250);
		$this->runQuery->method('preview')->willReturn([$claim]);
		$this->mandateMapper->method('findLiveByMember')->willReturn([$this->mandate(3, 1)]);

		$service = $this->service();
		$batch = $service->release('2026-10-01');

		// findByBatch() liefert ab jetzt konsistent denselben (eingefrorenen)
		// Datensatz zurueck - genau das simuliert eine zweite Anfrage an die
		// bereits gespeicherten Zeilen.
		$storedItem = new DebitItem();
		$storedItem->setId(99);
		$storedItem->setBatchId((int)$batch->getId());
		$storedItem->setOpenItemId(10);
		$storedItem->setMandateId(3);
		$storedItem->setAmountCents(4250);
		$storedItem->setIban('DE02120300000000202051');
		$storedItem->setBic('BYLADEM1001');
		$storedItem->setAccountHolder('Katrin Brunner');
		$storedItem->setMandateReference('M20260101-ABCDEF');
		$storedItem->setSignedDate('2024-01-01');
		$storedItem->setSequenceType('RCUR');
		$storedItem->setEndToEndId('E2E-20260101-000000-AABBCCDD');
		$storedItem->setRemittanceInfo('Vereinsbeitrag');
		$storedItem->setAmendmentIndicator(false);
		$storedItem->setCreatedAt('2026-01-01T00:00:00+00:00');

		$this->batchMapper->method('find')->with((int)$batch->getId())->willReturn($batch);
		$this->itemMapper->method('findByBatch')->with((int)$batch->getId())->willReturn([$storedItem]);

		$firstRender = $service->renderXml((int)$batch->getId());
		$secondRender = $service->renderXml((int)$batch->getId());

		$this->assertSame($firstRender, $secondRender, 'Zwei Rendervorgaenge desselben Laufs muessen byte-identisch sein.');

		$doc = new \DOMDocument();
		$this->assertTrue($doc->loadXML($firstRender));
		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$valid = $doc->schemaValidate(self::SCHEMA);
		$errors = array_map(static fn (\LibXMLError $e): string => trim($e->message), libxml_get_errors());
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		$this->assertTrue($valid, "Verstoss gegen pain.008.001.02:\n" . implode("\n", $errors));
	}

	// --- Einreichung (Schritt 2) -----------------------------------------------------

	private function releasedBatch(int $id = 1, string $dueDate = '2026-10-01'): DebitBatch {
		$b = new DebitBatch();
		$b->setId($id);
		$b->setDueDate($dueDate);
		$b->setStatus(DebitBatch::STATUS_RELEASED);
		$b->setReleasedAt('2026-09-01 00:00:00');
		$b->setMsgId('MSG-1');
		$b->setCreationDateTime('2026-09-01T00:00:00');
		$b->setCreditorId('DE98ZZZ09999999999');
		$b->setCreditorName('Testverein e. V.');
		$b->setCreditorIban('DE12500105170648489890');
		return $b;
	}

	private function debitItem(int $id, int $batchId, int $mandateId, bool $amendmentIndicator = false): DebitItem {
		$item = new DebitItem();
		$item->setId($id);
		$item->setBatchId($batchId);
		$item->setOpenItemId($id);
		$item->setMandateId($mandateId);
		$item->setAmountCents(1000);
		$item->setIban('DE02120300000000202051');
		$item->setAccountHolder('Katrin Brunner');
		$item->setMandateReference('M-1');
		$item->setSignedDate('2024-01-01');
		$item->setEndToEndId('E2E-' . $id);
		$item->setRemittanceInfo('Vereinsbeitrag');
		$item->setAmendmentIndicator($amendmentIndicator);
		$item->setCreatedAt('2026-09-01T00:00:00');
		return $item;
	}

	public function testSubmitSetztStatusUndMarkiertJedesBeteiligteMandatNurEinmal(): void {
		$batch = $this->releasedBatch();
		$this->batchMapper->method('find')->with(1)->willReturn($batch);
		// Zwei Posten desselben Mandats (z.B. Beitrag + separate manuelle
		// Forderung) - markPresented() darf trotzdem nur EINMAL laufen.
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([
			$this->debitItem(10, 1, 3),
			$this->debitItem(11, 1, 3),
		]);

		$this->mandateMapper->method('findOrNull')->willReturnCallback(fn (int $id) => $this->mandate($id, 1));
		$this->mandateService->expects($this->once())->method('markPresented')->with(3, '2026-10-01');
		$this->mandateService->expects($this->never())->method('markAmendmentTransmitted');

		$submitted = $this->service()->submit(1);

		$this->assertSame(DebitBatch::STATUS_SUBMITTED, $submitted->getStatus());
		$this->assertSame('kassenwart', $submitted->getSubmittedBy());
		$this->assertNotNull($submitted->getSubmittedAt());
	}

	public function testSubmitMitAmendmentMarkiertEsAlsTransmitted(): void {
		$batch = $this->releasedBatch();
		$this->batchMapper->method('find')->with(1)->willReturn($batch);
		$item = $this->debitItem(10, 1, 3, amendmentIndicator: true);
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$item]);

		$amendment = new MandateAmendment();
		$amendment->setId(7);
		$amendment->setMandateId(3);
		$amendment->setType(MandateAmendment::TYPE_ACCOUNT);
		$amendment->setStatus(MandateAmendment::STATUS_OPEN);
		$amendment->setCreatedAt('2026-01-01T00:00:00+00:00');
		$this->openAmendmentsByMandate[3] = [$amendment];

		$this->mandateMapper->method('findOrNull')->willReturnCallback(fn (int $id) => $this->mandate($id, 1));
		$this->mandateService->expects($this->once())->method('markAmendmentTransmitted')->with(7, 10);
		$this->mandateService->expects($this->once())->method('markPresented')->with(3, '2026-10-01');

		$this->service()->submit(1);
	}

	// --- #302: Mandat nach der Freigabe widerrufen oder gesperrt ---------------------

	private function revokedMandate(int $id): Mandate {
		$m = $this->mandate($id, 1);
		$m->setStatus(Mandate::STATUS_ENDED);
		$m->setEndReason(Mandate::END_REASON_REVOKED);
		return $m;
	}

	public function testWiderrufenesMandatZaehltAlsAbweichungMitEigenerWarnung(): void {
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$this->debitItem(10, 1, 3), $this->debitItem(11, 1, 4)]);
		$this->mandateMapper->method('findOrNull')->willReturnCallback(fn (int $id) => $id === 3
			? $this->revokedMandate(3)
			: $this->mandate(4, 1, iban: 'DE00000000000000000000', bic: null));

		$drift = $this->service()->findDrift(1);

		$this->assertContains(['itemId' => 10, 'mandateId' => 3, 'field' => 'status', 'snapshot' => Mandate::STATUS_ACTIVE, 'current' => Mandate::STATUS_ENDED], $drift);
		$this->assertSame(1, $this->service()->nonCollectibleCount(1));
		$this->assertSame(
			'1 Posten hat kein einzugsfähiges Mandat mehr (widerrufen, gesperrt oder beendet). 1 Posten weicht von den aktuellen Mandatsdaten ab.',
			$this->service()->driftWarning(1),
		);
	}

	public function testSubmitMitWiderrufenemMandatVerlangtEineBestaetigung(): void {
		$this->batchMapper->method('find')->with(1)->willReturn($this->releasedBatch());
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$this->debitItem(10, 1, 3)]);
		$this->mandateMapper->method('findOrNull')->willReturnCallback(fn (int $id) => $this->revokedMandate($id));
		$this->mandateService->expects($this->never())->method('markPresented');
		$this->batchMapper->expects($this->never())->method('update');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->submit(1);
	}

	public function testSubmitMitWiderrufenemMandatGehtNachBestaetigungDurch(): void {
		$this->batchMapper->method('find')->with(1)->willReturn($this->releasedBatch());
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$this->debitItem(10, 1, 3)]);
		$this->mandateMapper->method('findOrNull')->willReturnCallback(fn (int $id) => $this->revokedMandate($id));

		$submitted = $this->service()->submit(1, true);

		$this->assertSame(DebitBatch::STATUS_SUBMITTED, $submitted->getStatus());
	}

	public function testSubmitWirftWennBereitsEingereicht(): void {
		$batch = $this->releasedBatch();
		$batch->setStatus(DebitBatch::STATUS_SUBMITTED);
		$this->batchMapper->method('find')->willReturn($batch);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->submit(1);
	}

	// --- Verwerfen -----------------------------------------------------------------

	public function testDiscardSetztStatusUndBegruendungOhneDieZeilenAnzufassen(): void {
		$batch = $this->releasedBatch();
		$this->batchMapper->method('find')->with(1)->willReturn($batch);
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$this->debitItem(10, 1, 3)]);
		$this->itemMapper->expects($this->never())->method('update');
		$this->itemMapper->expects($this->never())->method('delete');
		// #301: die Posten bleiben, geben ihre Forderungen aber für einen neuen Lauf frei.
		$this->itemMapper->expects($this->once())->method('releaseClaimsOfBatch')->with(1);

		$discarded = $this->service()->discard(1, 'Falsches Faelligkeitsdatum erwischt');

		$this->assertSame(DebitBatch::STATUS_DISCARDED, $discarded->getStatus());
		$this->assertSame('Falsches Faelligkeitsdatum erwischt', $discarded->getDiscardReason());
		$this->assertSame('kassenwart', $discarded->getDiscardedBy());
		$this->assertNotNull($discarded->getDiscardedAt());
	}

	public function testDiscardOhneBegruendungWirftUndFasstNichtsAn(): void {
		$this->batchMapper->expects($this->never())->method('find');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->discard(1, '   ');
	}

	public function testDiscardEinesBereitsEingereichtenLaufsWirft(): void {
		$batch = $this->releasedBatch();
		$batch->setStatus(DebitBatch::STATUS_SUBMITTED);
		$this->batchMapper->method('find')->willReturn($batch);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->discard(1, 'Versehen');
	}

	// --- Zwei Anfragen zugleich --------------------------------------------------------

	/** Zwischen Laden und Schreiben hat eine zweite Anfrage den Lauf eingereicht: nichts mehr anfassen. */
	public function testDiscardNachZwischenzeitlicherEinreichungGibtKeineForderungFrei(): void {
		$this->stillReleased = false;
		$this->batchMapper->method('find')->willReturn($this->releasedBatch());
		$this->batchMapper->expects($this->never())->method('update');
		$this->itemMapper->expects($this->never())->method('releaseClaimsOfBatch');
		$this->audit->expects($this->never())->method('log');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->discard(1, 'Versehen');
	}

	public function testSubmitNachZwischenzeitlichemVerwerfenMarkiertKeinMandat(): void {
		$this->stillReleased = false;
		$this->batchMapper->method('find')->willReturn($this->releasedBatch());
		$this->itemMapper->method('findByBatch')->willReturn([$this->debitItem(10, 1, 3)]);
		$this->batchMapper->expects($this->never())->method('update');
		$this->mandateService->expects($this->never())->method('markPresented');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->submit(1, true);
	}

	public function testRescheduleNachZwischenzeitlicherEinreichungSchreibtNichts(): void {
		$this->stillReleased = false;
		$this->batchMapper->method('find')->willReturn($this->releasedBatch(1, '2026-10-01'));
		$this->batchMapper->expects($this->never())->method('update');
		$this->audit->expects($this->never())->method('log');

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->rescheduleDueDate(1, '2026-10-08');
	}

	// --- Terminverschiebung ----------------------------------------------------------

	public function testRescheduleVerschiebtNurNachHinten(): void {
		$batch = $this->releasedBatch(1, '2026-10-01');
		$this->batchMapper->method('find')->with(1)->willReturn($batch);

		$rescheduled = $this->service()->rescheduleDueDate(1, '2026-10-08');

		$this->assertSame('2026-10-08', $rescheduled->getDueDate());
	}

	public function testRescheduleNachVornWirft(): void {
		$batch = $this->releasedBatch(1, '2026-10-01');
		$this->batchMapper->method('find')->willReturn($batch);

		$this->expectException(\InvalidArgumentException::class);
		$this->service()->rescheduleDueDate(1, '2026-09-24');
	}

	// --- Abweichungs-Warnung (Freigabe->Einreichung-Fenster) -------------------------

	public function testFindDriftErkenntAbweichendeIban(): void {
		$item = $this->debitItem(10, 1, 3);
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$item]);
		// Nur die IBAN weicht ab - bic bleibt wie im Schnappschuss (null, siehe
		// debitItem()-Fixture), sonst zaehlte der Test faelschlich zwei
		// Abweichungen statt einer.
		$currentMandate = $this->mandate(3, 1, iban: 'DE00000000000000000000', bic: null);
		$this->mandateMapper->method('findOrNull')->with(3)->willReturn($currentMandate);

		$drift = $this->service()->findDrift(1);

		$this->assertCount(1, $drift);
		$this->assertSame('iban', $drift[0]['field']);
		$this->assertNotNull($this->service()->driftWarning(1));
	}

	public function testFindDriftOhneAbweichungIstLeer(): void {
		$item = $this->debitItem(10, 1, 3);
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$item]);
		// Dieselben Werte wie im Schnappschuss (debitItem()-Fixture oben).
		$currentMandate = $this->mandate(3, 1, iban: 'DE02120300000000202051', bic: null, holder: 'Katrin Brunner');
		$this->mandateMapper->method('findOrNull')->with(3)->willReturn($currentMandate);

		$this->assertSame([], $this->service()->findDrift(1));
		$this->assertNull($this->service()->driftWarning(1));
	}

	// --- Lauf-Detail: abgeleiteter Forderungszustand (Issue #102) ----------------------

	public function testFindItemsLeitetDenForderungszustandAusLaufUndRuecklastschriftAb(): void {
		$batch = $this->releasedBatch(1, '2026-10-01');
		$batch->setStatus(DebitBatch::STATUS_SUBMITTED);
		$this->batchMapper->method('find')->with(1)->willReturn($batch);
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([
			$this->debitItem(10, 1, 3),
			$this->debitItem(11, 1, 3),
			$this->debitItem(12, 1, 3),
		]);
		// Posten 11 kam zurueck; Forderung 12 hat einen Erlass-Vermerk.
		$this->returnedDebits->method('findReceivedAtByBatch')->with(1)->willReturn([11 => '2026-10-04']);
		$erlassen = $this->claim(12, 7, 1000);
		$erlassen->setStatus('waived');
		$erlassen->setSettledAt('2026-10-02T10:00:00+00:00');
		$this->openItems->method('findByIds')->willReturnCallback(function (array $ids) use ($erlassen): array {
			$found = [];
			foreach ($ids as $id) {
				$found[$id] = $id === 12 ? $erlassen : $this->claim($id, 7, 1000);
			}
			return $found;
		});
		$this->memberMapper->method('displayNameOr')->willReturn('Katrin Brunner');

		$rows = $this->service()->findItems(1, '2026-10-05');

		$this->assertSame('eingezogen', $rows[0]['claimState']);
		$this->assertNull($rows[0]['returnedAt']);
		$this->assertSame('zurueckgegeben', $rows[1]['claimState']);
		$this->assertSame('2026-10-04', $rows[1]['returnedAt']);
		$this->assertSame('erledigt', $rows[2]['claimState']);
		$this->assertSame('waived', $rows[2]['settlementType']);
		$this->assertSame('Katrin Brunner', $rows[0]['memberDisplayName']);
		// IBAN bleibt maskiert, der Rücklastschrift-Code wird nicht ausgeliefert.
		$this->assertStringContainsString('•', $rows[0]['iban']);
		$this->assertArrayNotHasKey('reasonCode', $rows[1]);
	}

	public function testFindItemsVorDemTerminImEinzugUndOhneForderungMitLaufzustand(): void {
		$batch = $this->releasedBatch(1, '2026-10-01');
		$this->batchMapper->method('find')->with(1)->willReturn($batch);
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$this->debitItem(10, 1, 3)]);
		$this->returnedDebits->method('findReceivedAtByBatch')->willReturn([]);
		$this->openItems->method('findByIds')->willReturn([]);

		$rows = $this->service()->findItems(1, '2026-10-05');

		$this->assertSame('im_einzug', $rows[0]['claimState']);
		$this->assertSame('(Forderung gelöscht)', $rows[0]['memberDisplayName']);
	}

	/** Vereinswährung (#202): ohne Euro gibt es keinen Sammeleinzug. */
	public function testOhneEuroGibtEsKeinenSammeleinzug(): void {
		$this->currencyCode = 'CHF';
		$this->configureBaseSettings();
		$this->batchMapper->expects($this->never())->method('insert');

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('nur in Euro');
		$this->service()->release('2026-10-01');
	}

	// --- Konten außerhalb des EWR (Issue #407) ------------------------------------------

	private const SWISS_SNAPSHOT = '{"street":"Bahnhofstrasse 12","postalCode":"8001","city":"Zürich","country":"CH"}';

	/** Ein Schweizer Zahler mit vollständiger Akte (Mitglied 7); die Akte bleibt veränderbar. */
	private function swissMember(): Member {
		$member = new Member();
		$member->setId(7);
		$member->setStreet('Bahnhofstrasse 12');
		$member->setPostalCode('8001');
		$member->setCity('Zürich');
		$member->setCountry('CH');
		$this->memberMapper->method('findOrNull')->willReturnCallback(static fn (int $id): ?Member => $id === 7 ? $member : null);
		return $member;
	}

	private function swissItem(int $id, ?string $bic = 'UBSWCHZH80A', ?string $snapshot = self::SWISS_SNAPSHOT): DebitItem {
		$item = $this->debitItem($id, 1, 3);
		$item->setIban('CH9300762011623852957');
		$item->setBic($bic);
		$item->setDebtorAddress($snapshot);
		return $item;
	}

	/** Die Freigabe friert die Anschrift ein – nur für das Konto außerhalb des EWR. */
	public function testReleaseFriertDieAnschriftNurAusserhalbDesEwrEin(): void {
		$this->configureBaseSettings();
		$this->swissMember();
		$this->runQuery->method('preview')->willReturn([$this->claim(10, 7, 4250), $this->claim(11, 1, 3000)]);
		$this->mandateMapper->method('findLiveByMember')->willReturnCallback(fn (int $memberId): array => $memberId === 7
			? [$this->mandate(3, 7, iban: 'CH9300762011623852957', bic: 'UBSWCHZH80A')]
			: [$this->mandate(4, 1)]);
		/** @var array<int, DebitItem> $created */
		$created = [];
		$this->itemMapper->method('insert')->willReturnCallback(function (DebitItem $item) use (&$created): DebitItem {
			$item->setId(90 + count($created));
			$created[$item->getOpenItemId()] = $item;
			return $item;
		});

		$this->service()->release('2026-10-01');

		$this->assertSame(self::SWISS_SNAPSHOT, $created[10]->getDebtorAddress());
		$this->assertNull($created[11]->getDebtorAddress());
	}

	/**
	 * Die Datei liest nur den Schnappschuss: eine danach geänderte Akte ändert
	 * kein Byte (Spec §3.5). EWR-Posten derselben Datei bleiben ohne Anschrift.
	 */
	public function testRenderXmlSchreibtDieEingefroreneAnschriftByteIdentisch(): void {
		$member = $this->swissMember();
		$this->batchMapper->method('find')->with(1)->willReturn($this->releasedBatch());
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$this->swissItem(10), $this->debitItem(11, 1, 4)]);

		$first = $this->service()->renderXml(1);
		$member->setStreet('Neue Gasse 1');
		$member->setCity('Basel');
		$member->setPostalCode('4001');
		$second = $this->service()->renderXml(1);

		$this->assertSame($first, $second);
		$doc = new \DOMDocument();
		$this->assertTrue($doc->loadXML($first));
		$this->assertTrue($doc->schemaValidate(self::SCHEMA));
		$xpath = new \DOMXPath($doc);
		$xpath->registerNamespace('p', 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.02');
		$this->assertSame('CH', $xpath->query('//p:DrctDbtTxInf[1]/p:Dbtr/p:PstlAdr/p:Ctry')->item(0)->textContent);
		$this->assertSame('Bahnhofstrasse 12', $xpath->query('//p:DrctDbtTxInf[1]/p:Dbtr/p:PstlAdr/p:AdrLine')->item(0)->textContent);
		$this->assertSame('8001 Zuerich', $xpath->query('//p:DrctDbtTxInf[1]/p:Dbtr/p:PstlAdr/p:AdrLine')->item(1)->textContent);
		$this->assertSame('UBSWCHZH80A', $xpath->query('//p:DrctDbtTxInf[1]/p:DbtrAgt/p:FinInstnId/p:BIC')->item(0)->textContent);
		$this->assertSame(0, $xpath->query('//p:DrctDbtTxInf[2]/p:Dbtr/p:PstlAdr')->length);
	}

	/** Posten aus der Zeit vor #407 haben keinen Schnappschuss: keine Anschrift, auch wenn die Akte eine hat. */
	public function testRenderXmlOhneSchnappschussSchreibtKeineAnschrift(): void {
		$this->swissMember();
		$this->batchMapper->method('find')->with(1)->willReturn($this->releasedBatch());
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$this->swissItem(10, snapshot: null)]);

		$xml = $this->service()->renderXml(1);

		$this->assertStringNotContainsString('<PstlAdr>', $xml);
	}

	/** Im freigegebenen Lauf zählen die eingefrorene BIC und die eingefrorene Anschrift des Postens. */
	public function testDebtorIssuesMeldetPostenAusserhalbDesEwrOhneBic(): void {
		$this->swissMember();
		$this->mandateMapper->method('findOrNull')->with(3)->willReturn($this->mandate(3, 7, iban: 'CH9300762011623852957', bic: 'UBSWCHZH80A'));
		$this->memberMapper->method('displayNameOr')->willReturn('Heidi Muster');
		$this->itemMapper->method('findByBatch')->with(1)->willReturn([$this->swissItem(10, bic: null), $this->debitItem(11, 1, 4)]);

		$issues = $this->service()->debtorIssues(1);

		$this->assertCount(1, $issues);
		$this->assertSame('handlungsbedarf', $issues[0]['severity']);
		$this->assertStringStartsWith('Heidi Muster: Konto in einem SEPA-Land außerhalb des EWR, fehlende Angaben: BIC.', $issues[0]['message']);
	}
}
