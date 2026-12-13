<?php

declare(strict_types=1);

namespace OCA\Vereinsbuchhaltung\Service\Sepa;

use OCA\Vereinsbuchhaltung\Service\ClubClock;

/**
 * Erzeugt eine SEPA-Lastschrift-Einreichungsdatei (pain.008.001.02, „SEPA
 * Core Direct Debit"). Deckt den in Deutschland üblichen Normalfall ab:
 * eine Fälligkeit pro Datei, Zahlungen gruppiert nach Sequenztyp (FRST/RCUR/
 * OOFF – die Spezifikation erlaubt SeqTp nur auf PmtInf-Ebene, nicht je
 * Transaktion, daher ein eigener PmtInf-Block je Sequenztyp).
 *
 * Nicht abgedeckt: B2B-Lastschriften, mehrere Fälligkeitstage in einer
 * Datei, Sammelbuchungs-Abwahl (BtchBookg immer „true"). Vor dem ersten
 * echten Einzug unbedingt mit dem Prüftool der Hausbank gegentesten – das
 * exakt erwartete Subformat (001.02 vs. 001.08/09) unterscheidet sich je
 * nach Bank.
 *
 * Alle Freitexte laufen durch {@see SepaText}: Umlaute werden aufgelöst und
 * Feldlängen eingehalten, sonst weist die Bank die Datei zurück.
 *
 * Die Klasse kennt bewusst weder Nextcloud noch die Datenbank – sie bekommt
 * ein {@see SepaCreditor} und einfache Zeilen. Nur so lässt sich das erzeugte
 * XML im Test gegen das amtliche Schema prüfen (siehe tests/unit/PainXmlBuilderTest).
 *
 * @phpstan-type Row array{
 *     endToEndId: string, amountCents: int, sequenceType: string,
 *     mandateReference: string, signedDate: string, debtorIban: ?string,
 *     debtorBic: ?string, debtorName: string, remittanceInfo: string,
 *     amendmentIndicator?: bool, originalDebtorAccount?: ?string,
 *     debtorAddress?: ?array{street: ?string, postalCode: ?string, city: ?string, country: ?string},
 * }
 *
 * `debtorAddress` (Issue #407) landet nur bei einem Zahlerkonto außerhalb des
 * EWR ({@see SepaArea}) als `Dbtr/PstlAdr` in der Datei, siehe
 * {@see buildDebtorAddress()}.
 *
 * `debtorIban` ist seit Issue #78 (DSGVO-Anonymisierung, Spec §3.8) nullable:
 * ein Jahrzehnte alter, anonymisierter Einzugsposten lässt sich weiterhin
 * neu rendern, nur eben ohne IBAN (leeres `<IBAN/>`-Element statt eines
 * PHP-Fehlers) – siehe {@see DebitItem}-Klassendoc.
 */
class PainXmlBuilder {

	/** @param Row[] $rows */
	public function build(SepaCreditor $creditor, array $rows): string {
		$doc = new \DOMDocument('1.0', 'UTF-8');
		$doc->formatOutput = true;

		$root = $doc->createElementNS('urn:iso:std:iso:20022:tech:xsd:pain.008.001.02', 'Document');
		$doc->appendChild($root);
		$init = $doc->createElement('CstmrDrctDbtInitn');
		$root->appendChild($init);

		$this->buildGroupHeader($doc, $init, $creditor, $rows);

		foreach ($this->groupBySequenceType($rows) as $sequenceType => $groupRows) {
			$this->buildPaymentInfo($doc, $init, $creditor, $sequenceType, $groupRows);
		}

		return $doc->saveXML();
	}

	/** @param Row[] $rows */
	private function buildGroupHeader(\DOMDocument $doc, \DOMElement $parent, SepaCreditor $creditor, array $rows): void {
		$grpHdr = $doc->createElement('GrpHdr');
		$parent->appendChild($grpHdr);
		$this->el($doc, $grpHdr, 'MsgId', $creditor->messageId);
		// Issue #71: ein bei der Freigabe eingefrorener Zeitpunkt macht die Datei
		// byte-identisch nachrenderbar (Spec §3.5) - ohne Angabe der
		// tatsächliche Erzeugungszeitpunkt.
		$this->el($doc, $grpHdr, 'CreDtTm', $creditor->creationDateTime ?? (new \DateTimeImmutable('now', ClubClock::zone()))->format('Y-m-d\TH:i:s'));
		$this->el($doc, $grpHdr, 'NbOfTxs', (string)count($rows));
		$this->el($doc, $grpHdr, 'CtrlSum', $this->formatAmount($this->sumCents($rows)));
		$initgPty = $doc->createElement('InitgPty');
		$grpHdr->appendChild($initgPty);
		$this->el($doc, $initgPty, 'Nm', SepaText::name($creditor->name));
	}

	/** @param Row[] $rows */
	private function buildPaymentInfo(\DOMDocument $doc, \DOMElement $parent, SepaCreditor $creditor, string $sequenceType, array $rows): void {
		$pmtInf = $doc->createElement('PmtInf');
		$parent->appendChild($pmtInf);
		$this->el($doc, $pmtInf, 'PmtInfId', mb_substr($creditor->messageId . '-' . $sequenceType, 0, SepaText::MAX_ID));
		$this->el($doc, $pmtInf, 'PmtMtd', 'DD');
		$this->el($doc, $pmtInf, 'BtchBookg', 'true');
		$this->el($doc, $pmtInf, 'NbOfTxs', (string)count($rows));
		$this->el($doc, $pmtInf, 'CtrlSum', $this->formatAmount($this->sumCents($rows)));

		$pmtTpInf = $doc->createElement('PmtTpInf');
		$pmtInf->appendChild($pmtTpInf);
		$svcLvl = $doc->createElement('SvcLvl');
		$pmtTpInf->appendChild($svcLvl);
		$this->el($doc, $svcLvl, 'Cd', 'SEPA');
		$lclInstrm = $doc->createElement('LclInstrm');
		$pmtTpInf->appendChild($lclInstrm);
		$this->el($doc, $lclInstrm, 'Cd', 'CORE');
		$this->el($doc, $pmtTpInf, 'SeqTp', $sequenceType);

		$this->el($doc, $pmtInf, 'ReqdColltnDt', $creditor->executionDate);

		$cdtr = $doc->createElement('Cdtr');
		$pmtInf->appendChild($cdtr);
		$this->el($doc, $cdtr, 'Nm', SepaText::name($creditor->name));

		$cdtrAcct = $doc->createElement('CdtrAcct');
		$pmtInf->appendChild($cdtrAcct);
		$cdtrAcctId = $doc->createElement('Id');
		$cdtrAcct->appendChild($cdtrAcctId);
		$this->el($doc, $cdtrAcctId, 'IBAN', $creditor->iban);

		$this->buildAgent($doc, $pmtInf, 'CdtrAgt', $creditor->bic);

		// Gebührenregelung: bei SEPA immer geteilt (SLEV). Laut Schema optional,
		// etliche deutsche Institute erwarten das Feld aber ausdrücklich.
		// Position ist vorgeschrieben: nach CdtrAgt, vor CdtrSchmeId.
		$this->el($doc, $pmtInf, 'ChrgBr', 'SLEV');

		$cdtrSchmeId = $doc->createElement('CdtrSchmeId');
		$pmtInf->appendChild($cdtrSchmeId);
		$schmeId = $doc->createElement('Id');
		$cdtrSchmeId->appendChild($schmeId);
		$prvtId = $doc->createElement('PrvtId');
		$schmeId->appendChild($prvtId);
		$othr = $doc->createElement('Othr');
		$prvtId->appendChild($othr);
		$this->el($doc, $othr, 'Id', $creditor->creditorId);
		$schmeNm = $doc->createElement('SchmeNm');
		$othr->appendChild($schmeNm);
		$this->el($doc, $schmeNm, 'Prtry', 'SEPA');

		foreach ($rows as $row) {
			$this->buildTransaction($doc, $pmtInf, $row);
		}
	}

	/** @param Row $row */
	private function buildTransaction(\DOMDocument $doc, \DOMElement $pmtInf, array $row): void {
		$txInf = $doc->createElement('DrctDbtTxInf');
		$pmtInf->appendChild($txInf);

		$pmtId = $doc->createElement('PmtId');
		$txInf->appendChild($pmtId);
		$this->el($doc, $pmtId, 'EndToEndId', $row['endToEndId']);

		$instdAmt = $doc->createElement('InstdAmt', $this->formatAmount($row['amountCents']));
		$instdAmt->setAttribute('Ccy', 'EUR');
		$txInf->appendChild($instdAmt);

		$ddTx = $doc->createElement('DrctDbtTx');
		$txInf->appendChild($ddTx);
		$mndtRltdInf = $doc->createElement('MndtRltdInf');
		$ddTx->appendChild($mndtRltdInf);
		$this->el($doc, $mndtRltdInf, 'MndtId', $row['mandateReference']);
		$this->el($doc, $mndtRltdInf, 'DtOfSgntr', $row['signedDate']);
		$this->buildAmendment($doc, $mndtRltdInf, $row['amendmentIndicator'] ?? false, $row['originalDebtorAccount'] ?? null);

		$this->buildAgent($doc, $txInf, 'DbtrAgt', $row['debtorBic']);

		$dbtr = $doc->createElement('Dbtr');
		$txInf->appendChild($dbtr);
		$this->el($doc, $dbtr, 'Nm', SepaText::name($row['debtorName']));
		if (SepaArea::isOutsideEea($row['debtorIban'])) {
			$this->buildDebtorAddress($doc, $dbtr, $row['debtorAddress'] ?? null);
		}

		$dbtrAcct = $doc->createElement('DbtrAcct');
		$txInf->appendChild($dbtrAcct);
		$dbtrAcctId = $doc->createElement('Id');
		$dbtrAcct->appendChild($dbtrAcctId);
		$this->el($doc, $dbtrAcctId, 'IBAN', $row['debtorIban']);

		$rmtInf = $doc->createElement('RmtInf');
		$txInf->appendChild($rmtInf);
		$this->el($doc, $rmtInf, 'Ustrd', SepaText::convert($row['remittanceInfo'], SepaText::MAX_REMITTANCE));
	}

	/**
	 * Amendment-Angaben bei Kontowechsel (Issue #71, Compliance-Anhang Spec §8:
	 * „IBAN-/Kontowechsel: Amendment AmdmntInd=true + OrgnlDbtrAcct=SMNDA, DK
	 * empfiehlt SMNDA für jeden Kontowechsel … OrgnlDbtrAgt leer"). Ohne
	 * gesetzten Indikator wird gar nichts geschrieben – `AmdmntInd`/
	 * `AmdmntInfDtls` sind laut Schema optional (`minOccurs="0"`) und dürfen bei
	 * einer normalen, unveränderten Lastschrift nicht auftauchen.
	 *
	 * `OrgnlDbtrAgt` bleibt bewusst immer weg: die DK-Empfehlung SMNDA deckt
	 * laut Schema-Doku ausdrücklich auch einen Bankwechsel ab („If changes
	 * occur in debtor agent and SMNDA is NOT used in OrgnlDbtrAcct") – wird
	 * SMNDA verwendet, entfällt `OrgnlDbtrAgt` unabhängig davon, ob sich auch
	 * die Bank geändert hat.
	 */
	private function buildAmendment(\DOMDocument $doc, \DOMElement $mndtRltdInf, bool $amendmentIndicator, ?string $originalDebtorAccount): void {
		if (!$amendmentIndicator) {
			return;
		}
		$this->el($doc, $mndtRltdInf, 'AmdmntInd', 'true');
		$amdmntInfDtls = $doc->createElement('AmdmntInfDtls');
		$mndtRltdInf->appendChild($amdmntInfDtls);
		$orgnlDbtrAcct = $doc->createElement('OrgnlDbtrAcct');
		$amdmntInfDtls->appendChild($orgnlDbtrAcct);
		$id = $doc->createElement('Id');
		$orgnlDbtrAcct->appendChild($id);
		$othr = $doc->createElement('Othr');
		$id->appendChild($othr);
		$this->el($doc, $othr, 'Id', $originalDebtorAccount ?? 'SMNDA');
	}

	/**
	 * Anschrift des Zahlers (`Dbtr/PstlAdr`, Issue #407) – nur für Konten in
	 * SEPA-Ländern außerhalb des EWR, bei denen das Regelwerk sie verlangt; für
	 * EWR-Konten ändert sich an der Datei nichts. Form laut `PostalAddressSEPA`
	 * des Schemas: `Ctry` (ISO-Code des Landes der ANSCHRIFT, nicht der IBAN),
	 * danach höchstens zwei `AdrLine` (Max70Text): Straße mit Hausnummer, dann
	 * PLZ und Ort.
	 *
	 * Geschrieben wird, was da ist: ein fehlender oder unbrauchbarer
	 * Ländereintrag bleibt weg, statt ihn zu raten; ohne jede Angabe entfällt
	 * das Element. Ob die Anschrift vollständig ist, meldet der Lauf als
	 * Störfall ({@see \OCA\Vereinsbuchhaltung\Service\NonEeaDebtorService}).
	 *
	 * @param array{street: ?string, postalCode: ?string, city: ?string, country: ?string}|null $address
	 */
	private function buildDebtorAddress(\DOMDocument $doc, \DOMElement $dbtr, ?array $address): void {
		if ($address === null) {
			return;
		}
		$country = strtoupper(trim((string)$address['country']));
		$country = preg_match('/^[A-Z]{2}$/', $country) === 1 ? $country : null;
		$lines = array_values(array_filter([
			SepaText::convert($address['street'], SepaText::MAX_ADDRESS_LINE),
			SepaText::convert(trim(($address['postalCode'] ?? '') . ' ' . ($address['city'] ?? '')), SepaText::MAX_ADDRESS_LINE),
		], static fn (string $line): bool => $line !== ''));
		if ($country === null && $lines === []) {
			return;
		}
		$pstlAdr = $this->el($doc, $dbtr, 'PstlAdr', null);
		if ($country !== null) {
			$this->el($doc, $pstlAdr, 'Ctry', $country);
		}
		foreach ($lines as $line) {
			$this->el($doc, $pstlAdr, 'AdrLine', $line);
		}
	}

	/**
	 * Bank des Gläubigers bzw. des Zahlers. Ohne BIC gilt seit der IBAN-only-
	 * Umstellung „NOTPROVIDED" – die Bank ermittelt sie selbst aus der IBAN.
	 * Dasselbe gilt für eine gespeicherte BIC, die dem Schema nicht entspricht:
	 * sie würde sonst die Datei für alle Zahler ungültig machen.
	 */
	private function buildAgent(\DOMDocument $doc, \DOMElement $parent, string $tag, ?string $bic): void {
		$agt = $doc->createElement($tag);
		$parent->appendChild($agt);
		$finInstn = $doc->createElement('FinInstnId');
		$agt->appendChild($finInstn);
		$bic = Bic::normalize($bic);
		if ($bic !== null) {
			$this->el($doc, $finInstn, 'BIC', $bic);
		} else {
			$othr = $this->el($doc, $finInstn, 'Othr', null);
			$this->el($doc, $othr, 'Id', 'NOTPROVIDED');
		}
	}

	/**
	 * @param Row[] $rows
	 * @return array<string, Row[]> gruppiert nach Sequenztyp, in fester Reihenfolge FRST/RCUR/OOFF
	 */
	private function groupBySequenceType(array $rows): array {
		$grouped = [];
		foreach (['FRST', 'RCUR', 'OOFF'] as $type) {
			$matching = array_values(array_filter($rows, static fn (array $r): bool => $r['sequenceType'] === $type));
			if ($matching !== []) {
				$grouped[$type] = $matching;
			}
		}
		return $grouped;
	}

	/** @param Row[] $rows */
	private function sumCents(array $rows): int {
		return array_sum(array_column($rows, 'amountCents'));
	}

	private function formatAmount(int $cents): string {
		return number_format($cents / 100, 2, '.', '');
	}

	/**
	 * Erzeugt das Element über createTextNode() statt createElement($name,
	 * $value): IBAN, Name und Verwendungszweck kommen aus Nutzereingaben.
	 * DOMDocument::createElement() interpretiert seinen zweiten Parameter als
	 * (potenziell) Markup – ein "&" darin wirft eine DOMException oder,
	 * schlimmer, ließe sich zur XML-Injektion missbrauchen. Ein Textknoten
	 * wird dagegen beim Serialisieren immer sicher escaped.
	 *
	 * Die Regel gilt ohne Ausnahme, auch für feste Werte wie "NOTPROVIDED":
	 * eine Regel mit Ausnahmen lädt dazu ein, die nächste Ausnahme mit einem
	 * Variablenwert zu machen.
	 */
	private function el(\DOMDocument $doc, \DOMElement $parent, string $name, ?string $value): \DOMElement {
		$el = $doc->createElement($name);
		if ($value !== null) {
			$el->appendChild($doc->createTextNode($value));
		}
		$parent->appendChild($el);
		return $el;
	}
}
