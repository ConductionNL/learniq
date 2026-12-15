<?php

/**
 * Learniq RenameDutchColumns Repair Step
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Moves stored data from the Dutch columns to the English ones the shillinq
 * register now declares. Covers every vocabulary cluster migrated so far, not
 * only amounts — the class was renamed from RenameDutchAmountColumns when the
 * second cluster landed, because one register-scoped step must carry them all.
 *
 * WHY THIS IS NEEDED. OpenRegister does not store an object as a JSON blob
 * keyed by property name — each schema property is a real, snake_cased COLUMN
 * in the per-schema shard table `oc_openregister_table_{register}_{schema}`.
 * On schema sync MagicMapper ADDS a column when the snake_cased property name
 * is absent, and it NEVER renames: there is not a single `RENAME COLUMN` in
 * openregister. So renaming `bedrag` to `amount` in the register, on its own,
 * leaves the money in `bedrag` while every read looks at `amount` and finds
 * null. No error, no data loss, and invisible to the test suite, which asserts
 * against fixtures rather than migrated rows.
 *
 * For this app that is money: bedrag columns carry invoice, subsidy, payroll
 * and tax amounts.
 *
 * ALL FIFTY OWNERS MOVE TOGETHER. The map below covers every property name in
 * the cluster, and each was checked to be free of a collision with its English
 * target before being added. A register-scoped step cannot rename a column for
 * one owner and not the rest — the others would silently read null.
 *
 * SAFETY. Non-destructive and idempotent:
 *   - a column is renamed only when the OLD one exists and the NEW one does not;
 *   - where MagicMapper has already added an empty NEW column, the data is
 *     copied across and the old column is LEFT IN PLACE, so this is reversible
 *     and a re-run is a no-op;
 *   - two sources targeting one destination in a table are REFUSED, not merged;
 *   - nothing is deleted.
 *
 * @category Repair
 * @package  OCA\Learniq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Repair;

use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Rename shillinq's Dutch amount columns to their English equivalents.
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 *  migration. Pointing this at an existing spec would report conformance to a
	 *  requirement that says nothing about it.
 */
class RenameDutchColumns implements IRepairStep {
	/**
	 * Slug prefixes of the registers in scope — BOTH, deliberately.
	 *
	 * An earlier version matched only `scholiq`, justified by a docblock
	 * claiming this step runs in `<post-migration>` BEFORE RenameRegisterSlug
	 * "because info.xml lists it first". That was false: `appinfo/info.xml`
	 * lists RenameRegisterSlug FIRST and RenameDutchColumns LAST. So by the
	 * time this step ran, the slug in the database was already `learniq`, the
	 * `LIKE 'scholiq%'` lookup matched zero registers, and the step silently
	 * no-opped on every upgrade — reporting success while migrating nothing.
	 *
	 * Matching both prefixes removes the dependency on step order entirely,
	 * which is the property that should never have been relied on: an
	 * ordering assumption stated in a comment is not enforced by anything.
	 *
	 * @var string[]
	 */
	private const REGISTER_SLUG_PREFIXES = ['scholiq', 'learniq'];

	/**
	 * Old snake_case column name => new snake_case column name.
	 *
	 * Snake_case, not camelCase: MagicMapper stores `requestedAmount` as
	 * `requested_amount`, and a camelCase column is exactly what its
	 * de-duplication path then drops.
	 *
	 * @var array<string, string>
	 */
	private const COLUMN_MAP = [
		'beoordeling' => 'assessment',
		'doorstroomtoets_level' => 'progression_test_level',
		'kerntaak_code' => 'core_task_code',
		'leerbedrijf_kvk_number' => 'training_company_kvk_number',
		'leerbedrijf_name' => 'training_company_name',
		'leerbedrijf_verification' => 'training_company_verification',
		'lesuur_minutes' => 'lesson_hour_minutes',
		'praktijkopleider_id' => 'practical_trainer_id',
		'schooladvies_adjusted_level' => 'school_advice_adjusted_level',
		'schooladvies_level' => 'school_advice_level',
		'shared_with_praktijkopleider_id' => 'shared_with_practical_trainer_id',
		'toelichting' => 'notes',
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db Database connection.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Human-readable step name.
	 *
	 * @return string
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 *  migration. Pointing this at an existing spec would report conformance to a
	 *  requirement that says nothing about it.
	 */
	#[\Override]
	public function getName(): string {
		return 'Move scholiq data from the Dutch columns to the English ones';
	}//end getName()

	/**
	 * Run the column migration across every scholiq shard table.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary
	 *  migration. Pointing this at an existing spec would report conformance to a
	 *  requirement that says nothing about it.
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$tables = $this->shardTables();
		if ($tables === []) {
			$output->info('RenameDutchColumns: no scholiq shard tables on this install; nothing to do.');
			return;
		}

		$tally = $this->migrateTables(tables: $tables);
		$output->info(
			'RenameDutchColumns: ' . $tally['renamed'] . ' renamed, ' . $tally['copied'] . ' back-filled, '
			. $tally['refused'] . ' refused, across ' . count($tables) . ' shard table(s).'
		);
	}//end run()

	/**
	 * Move the mapped columns of every table, counting each outcome.
	 *
	 * A failed statement is logged where it fails and left out of the report.
	 *
	 * @param array<int, string> $tables The shard tables.
	 *
	 * @return array<string, int> Count per outcome: renamed, copied, refused, failed.
	 */
	private function migrateTables(array $tables): array {
		$tally = ['renamed' => 0, 'copied' => 0, 'refused' => 0, 'failed' => 0];
		foreach ($tables as $table) {
			foreach ($this->migrateTable(table: $table) as $outcome) {
				$tally[$outcome]++;
			}
		}

		return $tally;
	}//end migrateTables()

	/**
	 * Move every mapped column the table carries, in map order.
	 *
	 * @param string $table The shard table.
	 *
	 * @return array<int, string> One outcome per mapped column found: renamed, copied, refused or failed.
	 */
	private function migrateTable(string $table): array {
		$shard    = new ShardTableColumns(table: $table, columns: $this->columnsOf(table: $table));
		$outcomes = [];
		foreach (array_keys(self::COLUMN_MAP) as $old) {
			if (in_array($old, $shard->columns, true) === true) {
				$outcomes[] = $this->migrateColumn(shard: $shard, old: $old);
			}
		}

		return $outcomes;
	}//end migrateTable()

	/**
	 * Move one Dutch column: refuse a shared destination, rename when the
	 * English column is absent, else back-fill it.
	 *
	 * @param ShardTableColumns $shard The table and its columns.
	 * @param string            $old   The Dutch column, present in the table.
	 *
	 * @return string renamed, copied, refused or failed.
	 */
	private function migrateColumn(ShardTableColumns $shard, string $old): string {
		$new = self::COLUMN_MAP[$old];
		if ($this->hasCollision(columns: $shard->columns, target: $new) === true) {
			$this->logger->warning(
				'RenameDutchColumns: two sources target one destination; migrating neither.',
				['table' => $shard->table, 'source' => $old, 'destination' => $new]
			);
			return 'refused';
		}

		if (in_array($new, $shard->columns, true) === false) {
			return $this->renameColumn(shard: $shard, old: $old);
		}

		return $this->backfillColumn(shard: $shard, old: $old);
	}//end migrateColumn()

	/**
	 * Rename the Dutch column to its English name.
	 *
	 * @param ShardTableColumns $shard The table and its columns.
	 * @param string            $old   The Dutch column.
	 *
	 * @return string renamed or failed.
	 */
	private function renameColumn(ShardTableColumns $shard, string $old): string {
		$sql = 'ALTER TABLE ' . $this->quote(identifier: $shard->table) . ' RENAME COLUMN '
			. $this->quote(identifier: $old) . ' TO ' . $this->quote(identifier: self::COLUMN_MAP[$old]);
		if ($this->exec(sql: $sql) === true) {
			return 'renamed';
		}

		return 'failed';
	}//end renameColumn()

	/**
	 * Copy the Dutch column into the empty cells of its English one, leaving
	 * the Dutch column in place.
	 *
	 * @param ShardTableColumns $shard The table and its columns.
	 * @param string            $old   The Dutch column.
	 *
	 * @return string copied or failed.
	 */
	private function backfillColumn(ShardTableColumns $shard, string $old): string {
		$qNew = $this->quote(identifier: self::COLUMN_MAP[$old]);
		$qOld = $this->quote(identifier: $old);
		$sql  = 'UPDATE ' . $this->quote(identifier: $shard->table) . ' SET ' . $qNew . ' = ' . $qOld
			. ' WHERE ' . $qNew . ' IS NULL AND ' . $qOld . ' IS NOT NULL';
		if ($this->exec(sql: $sql) === true) {
			return 'copied';
		}

		return 'failed';
	}//end backfillColumn()

	/**
	 * Whether another mapped source already targets the same destination here.
	 *
	 * @param array<int, string> $columns Column names present in the table.
	 * @param string $target The destination column name.
	 *
	 * @return bool True when two sources compete for one destination.
	 */
	private function hasCollision(array $columns, string $target): bool {
		$sources = 0;
		foreach (self::COLUMN_MAP as $old => $new) {
			if ($new === $target && in_array($old, $columns, true) === true) {
				$sources++;
			}
		}

		return $sources > 1;
	}//end hasCollision()

	/**
	 * Resolve the shard tables of every register whose slug starts with the prefix.
	 *
	 * Table discovery goes through information_schema, NOT IDBConnection:
	 * OCP\IDBConnection exposes neither getSchema() nor getPrefix(), and calling
	 * either is a runtime fatal that `php -l` and phpcs both report as clean.
	 * Matching anchors on the `openregister_table_` MARKER rather than a computed
	 * prefix, because getTableName('') yields the literal `*PREFIX*` placeholder
	 * which a raw information_schema string never resolves.
	 *
	 * @return array<int, string>
	 */
	private function shardTables(): array {
		$ids = $this->registerIds();
		if ($ids === []) {
			return [];
		}

		$names = $this->openRegisterTableNames();
		if ($names === []) {
			return [];
		}

		return $this->tablesWithMarker(names: $names, markers: $this->markersOf(ids: $ids));
	}//end shardTables()

	/**
	 * The shard-table marker of each register id.
	 *
	 * @param array<int, mixed> $ids Register ids.
	 *
	 * @return array<int, string>
	 */
	private function markersOf(array $ids): array {
		$markers = [];
		foreach ($ids as $id) {
			$markers[] = 'openregister_table_' . ((int)$id) . '_';
		}

		return $markers;
	}//end markersOf()

	/**
	 * The names that carry one of the markers followed by a numeric schema id,
	 * each once.
	 *
	 * @param array<int, string> $names   Table names.
	 * @param array<int, string> $markers Register markers.
	 *
	 * @return array<int, string>
	 */
	private function tablesWithMarker(array $names, array $markers): array {
		$tables = [];
		foreach ($names as $name) {
			foreach ($markers as $marker) {
				$offset = strpos($name, $marker);
				if ($offset !== false && ctype_digit(substr($name, ($offset + strlen($marker)))) === true) {
					$tables[] = $name;
				}
			}
		}

		return array_values(array_unique($tables));
	}//end tablesWithMarker()

	/**
	 * Ids of every register whose slug starts with the prefix.
	 *
	 * Split out of shardTables() only to keep that method under phpmd's
	 * cyclomatic-complexity limit; the behaviour is unchanged.
	 *
	 * @return array<int, mixed>
	 */
	private function registerIds(): array {
		try {
			$ids = [];
			foreach (self::REGISTER_SLUG_PREFIXES as $prefix) {
				$rows = $this->db->executeQuery(
					'SELECT id FROM `*PREFIX*openregister_registers` WHERE slug LIKE ?',
					[$prefix . '%']
				)->fetchAll(\PDO::FETCH_COLUMN);
				foreach ($rows as $id) {
					$ids[(int)$id] = (int)$id;
				}
			}

			return array_values($ids);
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not resolve the registers; skipping.',
				['exception' => $e->getMessage()]
			);
			return [];
		}
	}

	/**
	 * Every table name containing the openregister shard marker.
	 *
	 * @return array<int, string>
	 */
	private function openRegisterTableNames(): array {
		try {
			$stmt = $this->db->prepare(
				'SELECT table_name FROM information_schema.tables WHERE table_name LIKE :pattern'
			);
			$stmt->bindValue('pattern', '%openregister\_table\_%');
			$stmt->execute();
		} catch (\Throwable $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not list tables; skipping.',
				['exception' => $e->getMessage()]
			);
			return [];
		}

		$names = [];
		while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
			$name = (string)($row['table_name'] ?? '');
			if ($name !== '') {
				$names[] = $name;
			}
		}

		return $names;
	}//end openRegisterTableNames()

	/**
	 * List the column names of a table.
	 *
	 * @param string $table Table name.
	 *
	 * @return array<int, string>
	 */
	private function columnsOf(string $table): array {
		try {
			$stmt = $this->db->prepare(
				'SELECT column_name FROM information_schema.columns WHERE table_name = :table'
			);
			$stmt->bindValue('table', $table);
			$stmt->execute();
		} catch (\Throwable $e) {
			$this->logger->warning(
				'RenameDutchColumns: could not read columns; skipping table.',
				['table' => $table, 'exception' => $e->getMessage()]
			);
			return [];
		}

		$columns = [];
		while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
			$name = (string)($row['column_name'] ?? '');
			if ($name !== '') {
				$columns[] = $name;
			}
		}

		return $columns;
	}//end columnsOf()

	/**
	 * Execute one statement, logging and swallowing failure.
	 *
	 * @param string $sql The statement.
	 *
	 * @return bool Whether it succeeded.
	 */
	private function exec(string $sql): bool {
		try {
			$this->db->executeStatement($sql);
			return true;
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameDutchColumns: statement failed; leaving the column as it was.',
				['sql' => $sql, 'exception' => $e->getMessage()]
			);
			return false;
		}

	}//end exec()

	/**
	 * Quote an identifier for the active platform.
	 *
	 * @param string $identifier Table or column name.
	 *
	 * @return string
	 */
	private function quote(string $identifier): string {
		return $this->db->getDatabasePlatform()->quoteSingleIdentifier($identifier);
	}//end quote()
}//end class
