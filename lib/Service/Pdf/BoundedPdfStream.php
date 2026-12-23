<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Pdf;

use PrinsFrank\PdfParser\Document\CMap\ToUnicode\ToUnicodeCMapOperator;
use PrinsFrank\PdfParser\Document\ContentStream\Command\Operator\Object\TextObjectOperator;
use PrinsFrank\PdfParser\Document\Generic\Character\DelimiterCharacter;
use PrinsFrank\PdfParser\Document\Generic\Character\WhitespaceCharacter;
use PrinsFrank\PdfParser\Document\Generic\Marker;
use PrinsFrank\PdfParser\Stream\InMemoryStream;

/**
 * Die Bytes eines PDFs mit Zeit- und Größengrenze, siehe {@see BoundedPdf}.
 *
 * Der Parser liest alles über diese Klasse. Wiederholt er Arbeit, etwa bei
 * ineinander verschachtelten Formularen, kommt er immer wieder hier vorbei.
 */
final class BoundedPdfStream extends InMemoryStream {

	/** So viel verarbeitet inflate_add() auf einmal; daraus werden höchstens gut 8 MB. */
	private const CHUNK = 8192;

	public function __construct(
		string $content,
		private float $deadline,
		private int $maxStreamBytes,
	) {
		parent::__construct($content);
	}

	#[\Override]
	public function read(int $from, int $nrOfBytes): string {
		$this->checkTime();
		if ($nrOfBytes > $this->maxStreamBytes) {
			throw new PdfLimitException('Teil des PDFs zu groß');
		}
		$data = parent::read($from, $nrOfBytes);
		$this->checkInflatedSize($data);
		return $data;
	}

	#[\Override]
	public function slice(int $startByteOffset, int $endByteOffset): string {
		$this->checkTime();
		return parent::slice($startByteOffset, $endByteOffset);
	}

	#[\Override]
	public function chars(int $from, int $nrOfBytes): iterable {
		$this->checkTime();
		return parent::chars($from, $nrOfBytes);
	}

	#[\Override]
	public function firstPos(WhitespaceCharacter|DelimiterCharacter|ToUnicodeCMapOperator|Marker|TextObjectOperator $needle, int $offsetFromStart, int $before): ?int {
		$this->checkTime();
		return parent::firstPos($needle, $offsetFromStart, $before);
	}

	#[\Override]
	public function lastPos(WhitespaceCharacter|DelimiterCharacter|ToUnicodeCMapOperator|Marker $needle, int $offsetFromEnd): ?int {
		$this->checkTime();
		return parent::lastPos($needle, $offsetFromEnd);
	}

	private function checkTime(): void {
		if (microtime(true) > $this->deadline) {
			throw new PdfLimitException('Lesen des PDFs dauert zu lange');
		}
	}

	/**
	 * Entpackt stückweise nur zum Messen: der Parser entpackt danach am Stück,
	 * und was dabei den Speicher sprengt, lässt sich nicht mehr abfangen.
	 */
	private function checkInflatedSize(string $data): void {
		// Kleiner als ein Tausendstel der Grenze kann Deflate nicht darüber hinaus wachsen (höchstens 1032:1).
		if (strlen($data) * 1032 <= $this->maxStreamBytes) {
			return;
		}
		// Kennung eines zlib-Stroms; alles andere entpackt der Parser nur ab Byte 2 als rohes Deflate.
		$isZlib = (ord($data[0]) & 0x0F) === 8 && ((ord($data[0]) << 8) | ord($data[1])) % 31 === 0;
		$context = inflate_init($isZlib ? ZLIB_ENCODING_DEFLATE : ZLIB_ENCODING_RAW);
		if ($context === false) {
			return;
		}
		$size = 0;
		for ($at = $isZlib ? 0 : 2, $length = strlen($data); $at < $length; $at += self::CHUNK) {
			$part = @inflate_add($context, substr($data, $at, self::CHUNK));
			if ($part === false) {
				return; // nicht so gepackt
			}
			$size += strlen($part);
			if ($size > $this->maxStreamBytes) {
				throw new PdfLimitException('Teil des PDFs entpackt zu groß');
			}
			if (inflate_get_status($context) === ZLIB_STREAM_END) {
				return;
			}
		}
	}
}
