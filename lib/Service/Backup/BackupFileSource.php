<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Backup;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use OCA\Vereinsbuchhaltung\Db\AttachmentMapper;
use OCA\Vereinsbuchhaltung\Db\MandateMapper;
use OCA\Vereinsbuchhaltung\Db\MemberDocumentMapper;
use OCA\Vereinsbuchhaltung\Db\ReductionProofMapper;
use OCA\Vereinsbuchhaltung\Db\ReimbursementFileMapper;
use OCA\Vereinsbuchhaltung\Service\AttachmentStorageService;
use OCA\Vereinsbuchhaltung\Service\BrandingService;
use OCA\Vereinsbuchhaltung\Service\DonationReceipt\DonationReceiptStorage;
use OCA\Vereinsbuchhaltung\Service\Invoice\InvoiceDocumentStorage;
use OCA\Vereinsbuchhaltung\Service\MandateDocumentService;
use OCA\Vereinsbuchhaltung\Service\MemberDocumentStorage;
use OCA\Vereinsbuchhaltung\Service\ReductionProofStorage;

/**
 * Die Dateien, die zu einem Bestand gehören (Issue #111): Buchungsbelege,
 * Belege der Auslagenanträge, Rechnungsdokumente, Mandats- und
 * Ermäßigungsnachweise, Dokumente der Mitglieder und das Logo. Gelesen wird über die Dienste, die die Dateien auch sonst ausliefern
 * – wo immer sie liegen (app-intern, Nutzerordner, Wächter-Ordner).
 *
 * Jede Datei wird erst beim Aufruf von `read` geladen, damit nie mehr als
 * eine im Speicher liegt.
 */
class BackupFileSource {

	public function __construct(
		private AttachmentMapper $attachments,
		private ReimbursementFileMapper $reimbursementFiles,
		private MandateMapper $mandates,
		private AttachmentStorageService $attachmentStorage,
		private InvoiceDocumentStorage $invoiceDocuments,
		private MandateDocumentService $mandateDocuments,
		private BrandingService $branding,
		private ?DonationReceiptStorage $donationReceipts = null,
		private ?ReductionProofMapper $reductionProofs = null,
		private ?ReductionProofStorage $reductionProofFiles = null,
		private ?MemberDocumentMapper $memberDocuments = null,
		private ?MemberDocumentStorage $memberDocumentFiles = null,
	) {
	}

	/**
	 * @return \Generator<int, array{kind: string, id: int, label: string, read: callable(): ?string}>
	 *                                                                                                 `label` ist der Name, unter dem ein Mensch die Datei kennt (Dateiname, Mandatsreferenz);
	 *                                                                                                 `read` liefert null, wenn die Datei fehlt oder nicht lesbar ist
	 */
	public function files(): \Generator {
		foreach ($this->attachments->findAllForUser(Application::BOOK) as $attachment) {
			yield ['kind' => 'attachments', 'id' => $attachment->getId(), 'label' => (string)$attachment->getFileName(), 'read' => fn (): ?string => $this->quiet(fn (): string => $this->attachmentStorage->contentOf($attachment))];
		}
		foreach ($this->reimbursementFiles->findAll() as $file) {
			$content = fn (): ?string => $this->quiet(fn (): string => $this->attachmentStorage->reimbursementContent($file));
			if ($file->isRemoved()) {
				// Ein entfernter Beleg darf fehlen – seine Datei ist meist schon gelöscht.
				$probe = $content();
				if ($probe === null) {
					continue;
				}
				$content = static fn (): string => $probe;
			}
			yield ['kind' => 'reimbursements', 'id' => $file->getId(), 'label' => (string)$file->getFileName(), 'read' => $content];
		}
		foreach ($this->invoiceDocuments->all() as $document) {
			yield ['kind' => 'invoices', 'id' => $document->getId(), 'label' => (string)$document->getFileName(), 'read' => fn (): ?string => $this->invoiceDocuments->readOrNull($document)];
		}
		foreach ($this->mandates->findAll() as $mandate) {
			if ($mandate->getDocumentFileId() === null) {
				continue;
			}
			yield ['kind' => 'mandates', 'id' => $mandate->getId(), 'label' => (string)$mandate->getMandateReference(), 'read' => fn (): ?string => $this->mandateDocuments->contentOrNull($mandate)];
		}
		$receipts = $this->donationReceipts;
		if ($receipts !== null) {
			foreach ($receipts->all() as $receipt) {
				yield ['kind' => DonationReceiptStorage::APPDATA_FOLDER, 'id' => $receipt->getId(), 'label' => $receipt->getFileName(), 'read' => fn (): ?string => $receipts->readOrNull($receipt)];
			}
		}
		yield from $this->reductionProofFiles();
		foreach ($this->memberDocuments?->findAll() ?? [] as $document) {
			yield ['kind' => MemberDocumentStorage::APPDATA_FOLDER, 'id' => (int)$document->getId(), 'label' => $document->getFileName(), 'read' => fn (): ?string => $this->memberDocumentFiles?->readOrNull($document)];
		}
	}

	/** @return \Generator<int, array{kind: string, id: int, label: string, read: callable(): ?string}> */
	private function reductionProofFiles(): \Generator {
		$storage = $this->reductionProofFiles;
		if ($storage === null) {
			return;
		}
		foreach ($this->reductionProofs?->findAll() ?? [] as $proof) {
			if ($proof->hasFile()) {
				yield ['kind' => ReductionProofStorage::APPDATA_FOLDER, 'id' => (int)$proof->getId(), 'label' => (string)$proof->getFileName(), 'read' => static fn (): ?string => $storage->readOrNull($proof)];
			}
		}
	}

	public function logo(): ?string {
		return $this->branding->getLogo()['content'] ?? null;
	}

	/**
	 * @param callable(): ?string $read
	 */
	private function quiet(callable $read): ?string {
		try {
			return $read();
		} catch (\Throwable) {
			return null;
		}
	}
}
