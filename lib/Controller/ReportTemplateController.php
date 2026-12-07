<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Controller;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Service\Export\GliederungsberichtRenderer;
use OCA\Vereinsbuchhaltung\Service\Report\ReportTemplateService;
use OCA\Vereinsbuchhaltung\Service\Report\StructuredReportService;
use OCA\Vereinsbuchhaltung\Service\Report\VisualReportService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Gliederungsbericht: Vorlagen verwalten und eine Vorlage auswerten.
 *
 * Lesen dürfen alle mit Lesezugriff, ändern alle mit Schreibrecht – die
 * {@see \OCA\Vereinsbuchhaltung\Middleware\PermissionMiddleware} leitet das
 * aus dem HTTP-Verb ab.
 */
class ReportTemplateController extends Controller {

	use BookContext;

	public function __construct(
		IRequest $request,
		private ReportTemplateService $templates,
		private StructuredReportService $structured,
		private VisualReportService $visualReport,
		private GliederungsberichtRenderer $renderer,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Alle Vorlagen, dazu die Auswertungsgruppen des Kontenrahmens – der
	 * Editor braucht sie, um sie umzubenennen oder zusammenzufassen.
	 */
	#[NoAdminRequired]
	public function index(): DataResponse {
		$userId = $this->userId();
		return new DataResponse([
			'templates' => $this->templates->all($userId),
			'groups' => $this->structured->costCenterGroups($userId),
		]);
	}

	/**
	 * @param mixed $definition Definition als JSON-Objekt
	 */
	#[NoAdminRequired]
	public function create(string $name = '', mixed $definition = null): DataResponse {
		[$template, $errors] = $this->templates->create($this->userId(), $name, $definition);
		if ($template === null) {
			return $this->invalid($errors);
		}
		return new DataResponse($template, Http::STATUS_CREATED);
	}

	/**
	 * @param mixed $definition Definition als JSON-Objekt
	 */
	#[NoAdminRequired]
	public function update(string $id, string $name = '', mixed $definition = null): DataResponse {
		[$template, $errors] = $this->templates->update($this->userId(), $id, $name, $definition);
		if ($template !== null) {
			return new DataResponse($template);
		}
		return $errors !== [] ? $this->invalid($errors) : $this->notFound();
	}

	/**
	 * Die Standardvorlagen erneut anlegen – etwa nachdem sie gelöscht wurden
	 * oder um die Fassung eines neueren Updates zu bekommen.
	 */
	#[NoAdminRequired]
	public function addStandard(): DataResponse {
		[$templates, $duplicates] = $this->templates->addStandard($this->userId());
		return new DataResponse(['templates' => $templates, 'duplicateNames' => $duplicates], Http::STATUS_CREATED);
	}

	#[NoAdminRequired]
	public function destroy(string $id): DataResponse {
		return $this->templates->delete($this->userId(), $id)
			? new DataResponse(['status' => 'ok'])
			: $this->notFound();
	}

	/**
	 * Die Zeilenliste einer Vorlage für eine Periode.
	 *
	 * Quelle (#381): mit `source` (Dimensionswert) kommt das Ist aus dessen
	 * Zuordnungen, `unallocated` nennt den Rest des Zeitraums in Euro. Ohne
	 * `source` sind `source` und `unallocated` null; ein unbekannter Wert ergibt 404.
	 */
	#[NoAdminRequired]
	public function evaluate(string $template, ?int $period = null, ?int $source = null): DataResponse {
		$userId = $this->userId();
		$found = $this->templates->find($userId, $template);
		if ($found === null) {
			return $this->notFound();
		}
		try {
			$report = $this->structured->build($userId, $found, $period, null, null, $source);
		} catch (DoesNotExistException) {
			return new DataResponse(['message' => $this->l10n->t('Wert nicht gefunden')], Http::STATUS_NOT_FOUND);
		}
		$p = $report['period'];
		$un = $report['unallocated'] ?? null;
		return new DataResponse([
			'template' => $report['template'],
			'period' => ['id' => (int)$p->getId(), 'label' => $p->getLabel()],
			'columns' => $report['columns'],
			'rows' => $report['rows'],
			'warnings' => array_map(fn (array $w): array => $w + ['message' => $this->renderer->warning($w)], $report['warnings']),
			'hasSpheres' => $report['hasSpheres'],
			'source' => $report['source'] ?? null,
			'unallocated' => $un === null ? null : [
				'income' => $un['income'] / 100,
				'expense' => $un['expense'] / 100,
				'accounts' => array_map(static fn (array $a): array => [
					'accountId' => $a['accountId'],
					'number' => $a['number'],
					'name' => $a['name'],
					'type' => $a['type'],
					'amount' => $a['amount'] / 100,
				], $un['accounts']),
			],
			'hiddenColumns' => (int)($report['hiddenColumns'] ?? 0),
		]);
	}

	/**
	 * Die visuelle Auswertung (Plan gegen Ist bis zum gewählten Stand).
	 *
	 * @param ?string $asOf `YYYY-MM` oder `current`; leer = Vorgabe
	 */
	#[NoAdminRequired]
	public function visual(string $template, ?int $period = null, ?string $asOf = null): DataResponse {
		$userId = $this->userId();
		$found = $this->templates->find($userId, $template);
		if ($found === null) {
			return $this->notFound();
		}
		try {
			$report = $this->visualReport->build($userId, $found, $period, $asOf === '' ? null : $asOf);
		} catch (\InvalidArgumentException) {
			return new DataResponse(['message' => $this->l10n->t('Ungültiger Stand')], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
		$p = $report['period'];
		return new DataResponse([
			'template' => $report['template'],
			'period' => [
				'id' => (int)$p->getId(),
				'label' => $p->getLabel(),
				'startDate' => $p->getStartDate(),
				'endDate' => $p->getEndDate(),
			],
			'asOf' => $report['asOf'],
			'thresholds' => $report['thresholds'],
			'kpis' => $report['kpis'],
			'distribution' => $report['distribution'],
			'deviations' => $report['deviations'],
			'rows' => $report['rows'],
			'series' => $report['series'],
			'warnings' => array_map(fn (array $w): array => $w + ['message' => $this->renderer->warning($w)], $report['warnings']),
			'hasSpheres' => $report['hasSpheres'],
		]);
	}

	/** @param list<string> $errors */
	private function invalid(array $errors): DataResponse {
		return new DataResponse(['message' => $errors[0] ?? '', 'errors' => $errors], Http::STATUS_UNPROCESSABLE_ENTITY);
	}

	private function notFound(): DataResponse {
		return new DataResponse(['message' => $this->l10n->t('Vorlage nicht gefunden')], Http::STATUS_NOT_FOUND);
	}
}
