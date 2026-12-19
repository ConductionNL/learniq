<?php

/**
 * Learniq ProgrammeRefs unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/grading/spec.md#requirement-the-final-grade-roll-up-writes-the-programme-it-belongs-to
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\ProgrammeRefs;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ProgrammeRefs::resolve() and ProgrammeRefs::idOf().
 */
class ProgrammeRefsTest extends TestCase {

	/**
	 * The programme the plan resolves to wins over the one already on the row.
	 *
	 * @return void
	 */
	public function testThePlansProgrammeReplacesTheStoredOne(): void {
		$this->assertSame(expected: 'programme-plan', actual: (new ProgrammeRefs())->resolve('programme-plan', 'programme-old'));
	}//end testThePlansProgrammeReplacesTheStoredOne()

	/**
	 * Without a programme from the plan, the row keeps the one it had.
	 *
	 * @return void
	 */
	public function testWithoutAPlanProgrammeTheRowKeepsItsOwn(): void {
		$this->assertSame(expected: 'programme-old', actual: (new ProgrammeRefs())->resolve(null, 'programme-old'));
	}//end testWithoutAPlanProgrammeTheRowKeepsItsOwn()

	/**
	 * An empty or non-string current value is no programme at all.
	 *
	 * @return void
	 */
	public function testAnEmptyOrNonStringCurrentValueResolvesToNull(): void {
		$refs = new ProgrammeRefs();

		$this->assertNull(actual: $refs->resolve(null, ''));
		$this->assertNull(actual: $refs->resolve(null, null));
		$this->assertNull(actual: $refs->resolve(null, 42));
		$this->assertNull(actual: $refs->resolve(null, ['id' => 'programme-old']));
	}//end testAnEmptyOrNonStringCurrentValueResolvesToNull()

	/**
	 * A programme row's id is read, preferring `id` over `uuid`.
	 *
	 * @return void
	 */
	public function testAnArrayRowsIdIsPreferredOverItsUuid(): void {
		$refs = new ProgrammeRefs();

		$this->assertSame(expected: 'p-id', actual: $refs->idOf(['id' => 'p-id', 'uuid' => 'p-uuid']));
		$this->assertSame(expected: 'p-uuid', actual: $refs->idOf(['uuid' => 'p-uuid']));
	}//end testAnArrayRowsIdIsPreferredOverItsUuid()

	/**
	 * A programme entity is serialised before its id is read.
	 *
	 * @return void
	 */
	public function testAnEntitysIdIsReadFromItsSerialisedForm(): void {
		$entity = OrEntityFactory::make(['id' => 'programme-entity', 'title' => 'Verpleegkunde'], 'programme');

		$this->assertSame(expected: 'programme-entity', actual: (new ProgrammeRefs())->idOf($entity));
	}//end testAnEntitysIdIsReadFromItsSerialisedForm()

	/**
	 * A missing, empty or non-string id gives null.
	 *
	 * @return void
	 */
	public function testAMissingOrEmptyIdGivesNull(): void {
		$refs = new ProgrammeRefs();

		$this->assertNull(actual: $refs->idOf(['title' => 'No id']));
		$this->assertNull(actual: $refs->idOf(['id' => '']));
		$this->assertNull(actual: $refs->idOf(['id' => 7]));
	}//end testAMissingOrEmptyIdGivesNull()
}//end class
