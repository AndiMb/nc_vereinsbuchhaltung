// CSV-Dateien, die die Oberfläche selbst erzeugt: Semikolon, UTF-8 mit
// Byte-Order-Mark (so öffnet Excel die Umlaute richtig) und CRLF.

/** Dezimalzahl mit Komma – der einzige Zellinhalt, der mit einem Minus beginnen darf. */
const CSV_AMOUNT = /^-?\d+,\d{2}$/

/**
 * Beginnt ein freier Text mit einem Zeichen, das eine Tabellenkalkulation als
 * Formel liest, erzwingt ein Apostroph die Text-Deutung – wie in den
 * Server-Exporten (CsvFormatter::safeField()).
 *
 * @param {Array<string|number|null|undefined>} cells
 * @return {string}
 */
export function csvLine(cells) {
	return cells.map((cell) => {
		let value = cell === null || cell === undefined ? '' : String(cell)
		if (/^[=+\-@\t\r]/.test(value) && !CSV_AMOUNT.test(value)) { value = '\'' + value }
		return /[;"\r\n]/.test(value) ? '"' + value.replace(/"/g, '""') + '"' : value
	}).join(';')
}

/**
 * @param {Array<string>} lines fertige Zeilen aus csvLine()
 * @return {string}
 */
export function csvDocument(lines) {
	return '\uFEFF' + lines.join('\r\n') + '\r\n'
}

/** Eine CSV-Datei als Daten-URL: kein zusätzlicher Endpunkt nötig. */
export function csvDataUrl(text) {
	return 'data:text/csv;charset=utf-8,' + encodeURIComponent(text)
}
