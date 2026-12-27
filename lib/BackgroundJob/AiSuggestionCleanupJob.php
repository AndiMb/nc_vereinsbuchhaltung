<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\BackgroundJob;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Service\AiSuggestion\AiSuggestionService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Löscht täglich erledigte und alte KI-Anfragen aller Nutzer (Issue #5). Die
 * Oberfläche räumt nur die eigenen auf; die Anfragen von jemandem, der die App
 * nicht mehr öffnet, blieben sonst samt Namen monatelang in Nextcloud liegen.
 */
class AiSuggestionCleanupJob extends TimedJob {

	public function __construct(
		ITimeFactory $time,
		private AiSuggestionService $suggestions,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(86400);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
		$this->setAllowParallelRuns(false);
	}

	protected function run($argument): void {
		try {
			$this->suggestions->cleanUp(Application::BOOK);
		} catch (\Throwable $e) {
			$this->logger->error('Aufräumen der KI-Anfragen abgebrochen', ['app' => Application::APP_ID, 'exception' => $e]);
		}
	}
}
