<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\BackgroundJob;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxException;
use OCA\Vereinsbuchhaltung\Service\MailInbox\MailInboxService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/** Holt alle 15 Minuten neue Belege aus dem Rechnungspostfach (#402), sofern eingeschaltet. */
class MailInboxJob extends TimedJob {

	public function __construct(
		ITimeFactory $time,
		private MailInboxService $inbox,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(900);
		$this->setAllowParallelRuns(false);
	}

	protected function run($argument): void {
		if (!$this->inbox->isEnabled()) {
			return;
		}
		try {
			$this->inbox->fetch();
		} catch (MailInboxException) {
			// Schon protokolliert und als Stand gespeichert (MailInboxService::finish()).
		} catch (\Throwable $e) {
			$this->logger->error('E-Mail-Eingang: Lauf abgebrochen: {error} in {file}:{line}', ['app' => Application::APP_ID, 'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
		}
	}
}
