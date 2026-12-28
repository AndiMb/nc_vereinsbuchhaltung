<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service;

use OCA\Vereinsbuchhaltung\Db\MemberDocument;
use OCA\Vereinsbuchhaltung\Db\MemberDocumentMapper;
use OCA\Vereinsbuchhaltung\Db\MemberMapper;
use OCA\Vereinsbuchhaltung\Db\TransactionRunner;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;

/**
 * Dokumente in der Akte eines Mitglieds (#320), etwa der Aufnahmeantrag. Sie
 * gehen beim Löschen und beim Anonymisieren des Mitglieds mit.
 */
class MemberDocumentService {
	private const MAX_TITLE_LENGTH = 128;

	public function __construct(
		private MemberDocumentMapper $mapper,
		private MemberMapper $members,
		private MemberDocumentStorage $storage,
		private TransactionRunner $transaction,
		private AuditService $audit,
		private IL10N $l10n,
	) {
	}

	/** @return list<MemberDocument> neueste zuerst */
	public function findByMember(int $memberId): array {
		return $this->mapper->findByMember($memberId);
	}

	/**
	 * @param string $title Bezeichnung; leer = Dateiname
	 * @throws DoesNotExistException wenn es das Mitglied nicht gibt
	 * @throws \InvalidArgumentException bei unzulässiger Datei oder anonymisiertem Mitglied
	 */
	public function upload(int $memberId, string $title, string $fileName, string $content, ?string $uploadedBy): MemberDocument {
		if ($this->members->find($memberId)->isRedacted()) {
			throw new \InvalidArgumentException($this->l10n->t('Dieses Mitglied ist anonymisiert; Dokumente lassen sich nicht mehr ablegen.'));
		}
		$title = trim($title);
		if (mb_strlen($title) > self::MAX_TITLE_LENGTH) {
			throw new \InvalidArgumentException($this->l10n->t('Die Bezeichnung ist zu lang (höchstens %d Zeichen).', [self::MAX_TITLE_LENGTH]));
		}
		$mime = ReceiptFile::assertValid($content, $this->l10n);
		$fileName = SafeFileName::of($fileName, 255);

		return $this->transaction->run(function () use ($memberId, $title, $fileName, $mime, $content, $uploadedBy): MemberDocument {
			$document = new MemberDocument();
			$document->setMemberId($memberId);
			$document->setTitle($title !== '' ? $title : mb_substr($fileName, 0, self::MAX_TITLE_LENGTH));
			$document->setFileName($fileName);
			$document->setMimeType($mime);
			$document->setUploadedBy($uploadedBy);
			$document->setUploadedAt((new \DateTime())->format(\DateTime::ATOM));
			$document = $this->mapper->insert($document);
			$id = (int)$document->getId();
			$this->transaction->afterRollback(fn () => $this->storage->delete($id));
			$this->storage->write($document, $content);
			// Ohne Bezeichnung: das Protokoll überdauert die Anonymisierung.
			$this->audit->log('Dokument abgelegt', 'member', $memberId);
			return $document;
		});
	}

	/**
	 * @return array{content: string, name: string, mimeType: string}|null null, wenn die Datei fehlt
	 * @throws DoesNotExistException
	 */
	public function content(int $id): ?array {
		$document = $this->mapper->find($id);
		$content = $this->storage->readOrNull($document);
		return $content !== null ? ['content' => $content, 'name' => $document->getFileName(), 'mimeType' => $document->getMimeType()] : null;
	}

	/** @throws DoesNotExistException */
	public function delete(int $id): void {
		$document = $this->mapper->find($id);
		$this->remove($document);
		$this->audit->log('Dokument gelöscht', 'member', $document->getMemberId());
	}

	/** Alle Dokumente eines Mitglieds, das gelöscht oder anonymisiert wird. */
	public function deleteForMember(int $memberId): void {
		foreach ($this->mapper->findByMember($memberId) as $document) {
			$this->remove($document);
		}
	}

	private function remove(MemberDocument $document): void {
		$this->mapper->delete($document);
		$id = (int)$document->getId();
		$this->transaction->afterCommit(fn () => $this->storage->delete($id));
	}
}
