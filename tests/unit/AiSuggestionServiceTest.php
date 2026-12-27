<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Tests\Unit;

use OCA\Vereinsbuchhaltung\Db\Account;
use OCA\Vereinsbuchhaltung\Db\AccountMapper;
use OCA\Vereinsbuchhaltung\Db\BankTransaction;
use OCA\Vereinsbuchhaltung\Db\BankTransactionMapper;
use OCA\Vereinsbuchhaltung\Service\AiSuggestion\AiSuggestionService;
use OCA\Vereinsbuchhaltung\Service\AiSuggestion\AiSuggestionSettings;
use OCA\Vereinsbuchhaltung\Service\AiSuggestion\AiUnavailableException;
use OCA\Vereinsbuchhaltung\Service\AuditService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\TaskProcessing\IManager;
use OCP\TaskProcessing\Task;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/** KI-Kontovorschläge (#5): Freigabe, Anfragen, Auswertung und Aufräumen der Aufgaben. */
class AiSuggestionServiceTest extends TestCase {

	private const ANSWER = '{"suggestions":[{"ref":1,"account":"5100"},{"ref":2,"account":null}]}';

	/** @var array<string, string> */
	private array $store = [];
	/** @var array<int, Task> */
	private array $tasks = [];
	/** @var list<string> */
	private array $types = [AiSuggestionService::TASK_TYPE];
	/** @var array<int, BankTransaction> */
	private array $transactions = [];
	/** @var list<int> */
	private array $cancelled = [];
	private AuditService&MockObject $audit;
	private AiSuggestionService $service;

	protected function setUp(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(fn (string $a, string $k, string $d = ''): string => $this->store[$k] ?? $d);
		$config->method('setValueString')->willReturnCallback(function (string $a, string $k, string $v): bool {
			$this->store[$k] = $v;
			return true;
		});
		$config->method('deleteKey')->willReturnCallback(function (string $a, string $k): void {
			unset($this->store[$k]);
		});

		$manager = $this->createMock(IManager::class);
		$manager->method('getAvailableTaskTypeIds')->willReturnCallback(fn (): array => $this->types);
		$manager->method('scheduleTask')->willReturnCallback(function (Task $task): void {
			$this->addTask($task, Task::STATUS_SCHEDULED);
		});
		$manager->method('getUserTasksByApp')->willReturnCallback(fn (?string $uid): array => array_values(array_filter($this->tasks, static fn (Task $t): bool => $t->getUserId() === $uid)));
		$manager->method('getTasks')->willReturnCallback(fn (?string $uid): array => $uid === '' ? array_values($this->tasks) : []);
		$manager->method('deleteTask')->willReturnCallback(function (Task $task): void {
			unset($this->tasks[$task->getId()]);
		});
		$manager->method('cancelTask')->willReturnCallback(function (int $id): void {
			$this->cancelled[] = $id;
		});

		$txMapper = $this->createMock(BankTransactionMapper::class);
		$txMapper->method('findByIds')->willReturnCallback(fn (string $book, array $ids): array => array_intersect_key($this->transactions, array_flip($ids)));
		foreach (range(1, 25) as $id) {
			$tx = new BankTransaction();
			$tx->setId($id);
			$tx->setCounterparty('Partner ' . $id);
			$tx->setAmountCents(-100);
			$this->transactions[$id] = $tx;
		}

		$accounts = $this->createMock(AccountMapper::class);
		$accounts->method('findAll')->willReturn([
			self::account(1, '1200', isBank: true),
			self::account(7, '5100'),
			self::account(8, '5200', active: false),
			self::account(9, '5300'),
			self::account(10, '5300'),
		]);

		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturnCallback(static fn (): int => time());
		$time->method('getDateTime')->willReturnCallback(static fn (): \DateTime => new \DateTime('2026-12-27T10:00:00+00:00'));
		$this->audit = $this->createMock(AuditService::class);
		$this->service = new AiSuggestionService(new AiSuggestionSettings($config), $manager, $txMapper, $accounts, $this->audit, $time, new NullLogger());
	}

	private static function account(int $id, string $number, bool $isBank = false, bool $active = true): Account {
		$account = new Account();
		$account->setId($id);
		$account->setNumber($number);
		$account->setName('Konto ' . $number);
		$account->setType('expense');
		$account->setIsBank($isBank);
		$account->setActive($active);
		return $account;
	}

	/** @param Task::STATUS_* $status */
	private function addTask(Task $task, int $status, ?string $output = null): Task {
		$task->setId(count($this->tasks) + 100);
		$task->setStatus($status);
		$task->setOutput($output === null ? null : ['output' => $output]);
		$this->tasks[(int)$task->getId()] = $task;
		return $task;
	}

	/** @param Task::STATUS_* $status */
	private function task(string $ids, int $status, ?string $output = null, string $uid = 'kasse'): Task {
		return $this->addTask(new Task(AiSuggestionService::TASK_TYPE, ['input' => 'x'], 'vereinsbuchhaltung', $uid, 'accounts:' . $ids), $status, $output);
	}

	public function testAbWerkAusUndOhneFreigabeGehtNichtsAnDieKi(): void {
		$this->assertFalse($this->service->overview('b', 'kasse')['active']);
		$this->expectException(AiUnavailableException::class);
		$this->service->request('b', 'kasse', [1]);
	}

	public function testOhneAnbieterGehtNichtsAnDieKi(): void {
		$this->service->enable('chefin');
		$this->types = [];
		$this->assertFalse($this->service->overview('b', 'kasse')['active']);
		$this->expectException(AiUnavailableException::class);
		$this->service->request('b', 'kasse', [1]);
	}

	public function testEinschaltenHaeltFestWerBestaetigtHat(): void {
		$this->audit->expects($this->once())->method('log');
		$this->service->enable('chefin');
		$this->service->enable('andere');
		$this->assertSame(['by' => 'chefin', 'at' => '2026-12-27T10:00:00+00:00'], $this->service->settingsView()['consent']);
	}

	public function testBuendeltUmsaetzeUndLaesstZugeordneteUndWartendeWeg(): void {
		$this->service->enable('chefin');
		$this->transactions[1]->setStatus('assigned');
		$this->task('2', Task::STATUS_RUNNING);

		$this->assertSame(23, $this->service->request('b', 'kasse', [...range(1, 25), 25, 999]));

		$sent = array_slice($this->tasks, 1);
		$this->assertCount(2, $sent);
		$this->assertSame('accounts:' . implode(',', range(3, 22)), $sent[0]->getCustomId());
		$this->assertSame('accounts:23,24,25', $sent[1]->getCustomId());
		$input = $sent[0]->getInput()['input'];
		$this->assertStringContainsString('"5100"', $input);
		foreach (['1200' => 'Geldkonto', '5200' => 'inaktiv', '5300' => 'doppelte Nummer'] as $number => $why) {
			$this->assertStringNotContainsString('"' . $number . '"', $input, $why);
		}
	}

	public function testUebersichtJeZustand(): void {
		$this->service->enable('chefin');
		$this->task('1,2', Task::STATUS_SUCCESSFUL, self::ANSWER);
		$this->task('3', Task::STATUS_SCHEDULED);
		$this->task('4', Task::STATUS_FAILED);
		$this->task('5', Task::STATUS_SUCCESSFUL, 'Tut mir leid.');
		$this->task('6', Task::STATUS_SUCCESSFUL, self::ANSWER, 'andere');

		$overview = $this->service->overview('b', 'kasse');

		$this->assertTrue($overview['active']);
		$this->assertSame([1 => 7], $overview['suggestions']);
		$this->assertSame([2], $overview['unanswered']);
		$this->assertSame([3], $overview['pending']);
		$this->assertEqualsCanonicalizing([4, 5], $overview['failed']);
	}

	public function testNeuereAnfrageGewinntUndZuordnungBleibtNachReihenfolge(): void {
		$this->service->enable('chefin');
		$this->task('1', Task::STATUS_FAILED);
		// Umsatz 1 ist zugeordnet: die Nummer 2 der Antwort meint trotzdem Umsatz 3.
		$this->transactions[1]->setStatus('assigned');
		$this->task('3', Task::STATUS_FAILED);
		$this->task('1,3', Task::STATUS_SUCCESSFUL, '{"suggestions":[{"ref":2,"account":"5100"}]}');

		$overview = $this->service->overview('b', 'kasse');

		$this->assertSame([3 => 7], $overview['suggestions']);
		$this->assertSame([], $overview['failed']);
		$this->assertCount(1, $this->tasks, 'überholte und erledigte Anfragen sind gelöscht');
	}

	public function testAusschaltenBrichtAllesAbUndLoescht(): void {
		$this->service->enable('chefin');
		$waiting = $this->task('1', Task::STATUS_SCHEDULED, null, 'andere');
		$this->task('2', Task::STATUS_SUCCESSFUL, self::ANSWER);

		$this->service->disable();

		$this->assertSame([$waiting->getId()], $this->cancelled);
		$this->assertSame([], $this->tasks);
		$this->assertFalse($this->service->settingsView()['enabled']);
	}

	public function testAufraeumenLoeschtErledigteUndAlteAnfragenAllerNutzer(): void {
		$this->service->enable('chefin');
		$this->transactions[1]->setStatus('assigned');
		$this->task('1', Task::STATUS_SUCCESSFUL, self::ANSWER, 'andere');
		$old = $this->task('2', Task::STATUS_SUCCESSFUL, self::ANSWER, 'andere');
		$old->setLastUpdated(time() - 15 * 86400);
		$kept = $this->task('1,3', Task::STATUS_SUCCESSFUL, self::ANSWER, 'andere');

		$this->service->cleanUp('b');

		$this->assertSame([$kept->getId()], array_keys($this->tasks));
	}
}
