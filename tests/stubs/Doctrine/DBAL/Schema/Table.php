<?php

declare(strict_types=1);

namespace Doctrine\DBAL\Schema;

/**
 * Lückenfüller für die Unit-Tests, kein Bestandteil der App.
 *
 * ISchemaWrapper::getTable() liefert eine Doctrine-Tabelle, das Stub-Paket
 * nextcloud/ocp bringt DBAL aber nicht mit. Nur die Methoden, die
 * Migrationstests mocken (Version000163MigrationTest, Version000172MigrationTest, Version000191MigrationTest), Signaturen wie in
 * DBAL 3.
 *
 * Wird ausschließlich vom Autoloader in tests/bootstrap.php eingebunden.
 */
class Table {
	public function hasColumn(string $name): bool {
		return false;
	}

	public function getColumn(string $name): Column {
		return new Column();
	}

	/** @param array<string, mixed> $options */
	public function changeColumn(string $name, array $options): self {
		return $this;
	}

	/** @param array<string, mixed> $options */
	public function addColumn(string $name, string $typeName, array $options = []): Column {
		return new Column();
	}

	/** @param list<string> $columnNames */
	public function setPrimaryKey(array $columnNames, ?string $indexName = null): self {
		return $this;
	}

	public function hasIndex(string $name): bool {
		return false;
	}

	/**
	 * @param list<string> $columnNames
	 * @param list<string> $flags
	 * @param array<string, mixed> $options
	 */
	public function addIndex(array $columnNames, ?string $indexName = null, array $flags = [], array $options = []): self {
		return $this;
	}

	/**
	 * @param list<string> $columnNames
	 * @param array<string, mixed> $options
	 */
	public function addUniqueIndex(array $columnNames, ?string $indexName = null, array $options = []): self {
		return $this;
	}
}
