<?php

/**
 * Learniq ReadsAsSystem unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared lookup helper: it carries the not-found reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use JsonSerializable;
use OCA\Learniq\Support\FindOrNull;
use OCA\Learniq\Support\ReadsAsSystem;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * A system read asks OpenRegister for one row without RBAC or rendering, and
 * answers null when it does not exist.
 */
class ReadsAsSystemTest extends TestCase {

	/**
	 * A reader over a fake object service.
	 *
	 * @param object $objectService The object service double.
	 *
	 * @return object
	 */
	private function reader(object $objectService): object {
		return new class($objectService) {
			use FindOrNull;
			use ReadsAsSystem;

			/**
			 * @param object $objectService The object service.
			 */
			public function __construct(private object $objectService) {
			}

			/**
			 * @param string $register The register.
			 * @param string $schema   The schema.
			 * @param string $id       The object id.
			 *
			 * @return array|null
			 */
			public function read(string $register, string $schema, string $id): ?array {
				return $this->readRowAsSystem(register: $register, schema: $schema, id: $id);
			}
		};
	}//end reader()

	/**
	 * An object service double answering with the given row or exception.
	 *
	 * @param array|null $row   The row, or null for not found.
	 * @param array      $calls The calls, by reference.
	 *
	 * @return object
	 */
	private function service(?array $row, array &$calls): object {
		return new class($row, $calls) {
			/**
			 * @param array|null $row   The row.
			 * @param array      $calls The calls.
			 */
			public function __construct(private ?array $row, private array &$calls) {
			}

			/**
			 * @param string            $id      The id.
			 * @param ObjectFindOptions $options The options.
			 * @param bool              $_rbac   Whether RBAC applies.
			 *
			 * @return JsonSerializable
			 */
			public function find(string $id, ObjectFindOptions $options, bool $_rbac=true): JsonSerializable {
				$this->calls[] = [$id, $options, $_rbac];
				if ($this->row === null) {
					throw new DoesNotExistException('none');
				}

				$row = $this->row;
				return new class($row) implements JsonSerializable {
					/**
					 * @param array $row The row.
					 */
					public function __construct(private array $row) {
					}

					/**
					 * @return array
					 */
					public function jsonSerialize(): array {
						return $this->row;
					}
				};
			}
		};
	}//end service()

	/**
	 * The read goes to the register and schema without RBAC or rendering, and the row carries its id.
	 *
	 * @return void
	 */
	public function testReadsTheRowWithoutRbacOrRendering(): void {
		$calls = [];
		$row   = $this->reader(objectService: $this->service(row: ['@self' => ['id' => 'uuid-1'], 'name' => 'Europass'], calls: $calls))
			->read(register: 'learniq', schema: 'credential', id: 'cred-1');

		$this->assertSame(expected: ['@self' => ['id' => 'uuid-1'], 'name' => 'Europass', 'id' => 'uuid-1'], actual: $row);
		$this->assertCount(expectedCount: 1, haystack: $calls);
		[$id, $options, $rbac] = $calls[0];
		$this->assertSame(expected: 'cred-1', actual: $id);
		$this->assertFalse(condition: $rbac);
		$this->assertSame(expected: 'learniq', actual: $options->register);
		$this->assertSame(expected: 'credential', actual: $options->schema);
		$this->assertFalse(condition: $options->render);
	}//end testReadsTheRowWithoutRbacOrRendering()

	/**
	 * A row without an id takes the asked id; a missing row is null.
	 *
	 * @return void
	 */
	public function testFallsBackToTheAskedIdAndAnswersNullWhenMissing(): void {
		$calls = [];
		$this->assertSame(
			expected: ['name' => 'X', 'id' => 'cred-2'],
			actual: $this->reader(objectService: $this->service(row: ['name' => 'X'], calls: $calls))->read(register: 'learniq', schema: 'credential', id: 'cred-2')
		);
		$this->assertNull(actual: $this->reader(objectService: $this->service(row: null, calls: $calls))->read(register: 'learniq', schema: 'credential', id: 'gone'));
	}//end testFallsBackToTheAskedIdAndAnswersNullWhenMissing()
}//end class
