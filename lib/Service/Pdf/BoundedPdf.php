<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Pdf;

use OCA\Vereinsbuchhaltung\AppInfo\Application;
use PrinsFrank\PdfParser\Document\Dictionary\DictionaryKey\DictionaryKey;
use PrinsFrank\PdfParser\Document\Dictionary\DictionaryValue\Reference\ReferenceValueArray;
use PrinsFrank\PdfParser\Document\Document;
use PrinsFrank\PdfParser\Document\Object\Decorator\GenericObject;
use PrinsFrank\PdfParser\Document\Object\Decorator\Page;
use PrinsFrank\PdfParser\Document\Object\Decorator\Pages;
use PrinsFrank\PdfParser\PdfParser;

/**
 * Liest PDFs aus fremder Hand – seit dem Rechnungseingang per E-Mail (#402)
 * kann sie jeder schicken. Ein wenige Kilobyte großes PDF kann den Parser
 * sonst endlos rechnen lassen oder den Speicher füllen; beides beendet den
 * ganzen Prozess, im Cron auch die Jobs anderer Apps. Hier wird daraus eine
 * {@see PdfLimitException}, die sich abfangen lässt.
 */
final class BoundedPdf {

	/** Zweimal nacheinander (E-Rechnung, Text) bleibt unter ReceiptReader::MAX_READ_SECONDS. */
	public const MAX_SECONDS = 9.0;
	/** Größe eines gelesenen Teils, roh und entpackt. Bilder liest der Parser für den Text nicht. */
	public const MAX_STREAM_BYTES = 4 * 1024 * 1024;
	public const MAX_PAGES = 2000;
	private const MAX_PAGE_TREE_DEPTH = 50;

	private Document $document;

	public function __construct(string $bytes, float $maxSeconds = self::MAX_SECONDS) {
		// pdfparser liegt in vendor/, das Nextcloud nicht selbst lädt (#265).
		Application::loadComposerAutoloader();
		$this->document = (new PdfParser())->parse(new BoundedPdfStream($bytes, microtime(true) + $maxSeconds, self::MAX_STREAM_BYTES));
	}

	/** Text aller Seiten, höchstens $maxChars Zeichen. */
	public function text(int $maxChars): string {
		$text = '';
		foreach ($this->pages() as $i => $page) {
			$text .= ($i > 0 ? "\n" : '') . $page->getText();
			// Ein Zeichen hat in UTF-8 höchstens vier Bytes.
			if (strlen($text) >= $maxChars * 4) {
				break;
			}
		}
		return mb_substr($text, 0, $maxChars);
	}

	/**
	 * Inhalt der eingebetteten Dateien mit einem dieser Namen. Andere werden
	 * nicht entpackt.
	 *
	 * @param list<string> $names in Kleinbuchstaben
	 * @return \Generator<int, string>
	 */
	public function attachments(array $names): \Generator {
		$seen = [];
		foreach ($this->document->getCatalog()->getFileSpecifications() as $file) {
			if (isset($seen[$file->objectNumber])) {
				continue;
			}
			$seen[$file->objectNumber] = true;
			if (in_array(strtolower((string)$file->getFileSpecificationString()), $names, true)) {
				$content = $file->getEmbeddedFile()?->getStream()->toString();
				if ($content !== null) {
					yield $content;
				}
			}
		}
	}

	/**
	 * Die Seiten in ihrer Reihenfolge. Nicht über Document::getPages(): das
	 * durchläuft einen Teilbaum so oft, wie auf ihn verwiesen wird, und
	 * verdoppelt die Arbeit damit auf jeder Ebene. In einem gültigen PDF hat
	 * jeder Knoten genau einen Platz.
	 *
	 * @return list<Page>
	 */
	private function pages(): array {
		$pages = [];
		$seen = [];
		$this->collect($this->document->getCatalog()->getPagesRoot(), 0, $seen, $pages);
		return $pages;
	}

	/**
	 * @param array<int, true> $seen
	 * @param list<Page> $pages
	 * @param-out array<int, true> $seen
	 * @param-out list<Page> $pages
	 */
	private function collect(Pages $node, int $depth, array &$seen, array &$pages): void {
		if ($depth > self::MAX_PAGE_TREE_DEPTH) {
			throw new PdfLimitException('Seitenbaum zu tief');
		}
		$seen[$node->objectNumber] = true;
		$kids = $node->getDictionary()->getValueForKey($this->document, DictionaryKey::KIDS, ReferenceValueArray::class)->referenceValues ?? [];
		foreach ($kids as $reference) {
			$number = $reference->objectNumber;
			if (isset($seen[$number])) {
				throw new PdfLimitException('Seitenbaum verweist mehrfach auf denselben Teil');
			}
			$seen[$number] = true;
			if (count($seen) > 2 * self::MAX_PAGES) {
				throw new PdfLimitException('Zu viele Seiten');
			}
			$kid = $this->document->getObject($number);
			if ($kid instanceof Pages) {
				$this->collect($kid, $depth + 1, $seen, $pages);
			} elseif ($kid instanceof Page) {
				$pages[] = $kid;
			} elseif ($kid instanceof GenericObject) {
				// Seite ohne /Type
				$pages[] = new Page($number, $kid->objectItem, $this->document);
			}
		}
	}
}
