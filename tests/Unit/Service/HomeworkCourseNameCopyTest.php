<?php

/**
 * A homework assignment carries its course's name, for the line above it on the pupil's overview.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-homework-assignment-names-its-subject
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ReadableCopies;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Fenna's "Leesverslag inleveren" for Nederlands.
 */
#[CoversClass(\OCA\Learniq\Service\ReadableCopies::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
#[UsesClass(\OCA\Learniq\Service\SubjectTeacher::class)]
class HomeworkCourseNameCopyTest extends TestCase {

	private const NEDERLANDS = 'ee020005-0000-4000-8000-000000000004';

	/**
	 * The copies over a store with the course Nederlands.
	 *
	 * @return ReadableCopies
	 */
	private function copies(): ReadableCopies {
		$store = new RegisterFaithfulStore();
		$store->rows = [
			'course' => [['id' => self::NEDERLANDS, 'name' => 'Nederlands']],
		];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $store->findAll($config, $_rbac, $_multitenancy)
		);

		return new ReadableCopies(objectService: $objectService, users: $this->createMock(IUserManager::class));
	}//end copies()

	/**
	 * The assignment is covered and reads its course's name.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-the-leesverslag-for-nederlands
	 */
	public function testTheAssignmentReadsItsCourseName(): void {
		$copies = $this->copies();

		self::assertTrue($copies->covers('assignment'));
		self::assertSame(expected: ['courseName'], actual: $copies->fields(slug: 'assignment'));
		self::assertSame(
			expected: ['courseName' => 'Nederlands'],
			actual: $copies->derive(slug: 'assignment', row: ['title' => 'Leesverslag inleveren', 'courseId' => self::NEDERLANDS])
		);
	}//end testTheAssignmentReadsItsCourseName()

	/**
	 * Without a course, or with one that cannot be read, the copy is empty.
	 *
	 * @return void
	 */
	public function testAnAssignmentWithoutACourseNamesNone(): void {
		$copies = $this->copies();

		self::assertSame(expected: ['courseName' => null], actual: $copies->derive(slug: 'assignment', row: ['title' => 'Losse opdracht']));
		self::assertSame(
			expected: ['courseName' => null],
			actual: $copies->derive(slug: 'assignment', row: ['courseId' => 'ee020005-0000-4000-8000-000000000999'])
		);
	}//end testAnAssignmentWithoutACourseNamesNone()
}//end class
