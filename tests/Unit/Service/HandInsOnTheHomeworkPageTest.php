<?php

/**
 * A hand-in names its assignment and subject, and the homework page lists her own hand-ins (vaartveld/HandIn).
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-hand-in-names-its-assignment-and-subject
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-homework-page-lists-her-own-hand-ins
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Portal\StudentHomework;
use OCA\Learniq\Service\ReadableCopies;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Fenna's draft of "Leesverslag inleveren" for Nederlands.
 */
#[CoversClass(\OCA\Learniq\Service\ReadableCopies::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
class HandInsOnTheHomeworkPageTest extends TestCase {

	private const NEDERLANDS = 'ee020005-0000-4000-8000-000000000004';

	private const LEESVERSLAG = 'ee02002b-0000-4000-8000-000000000001';

	/**
	 * The copies over a store with the course Nederlands and its leesverslag.
	 *
	 * @return ReadableCopies
	 */
	private function copies(): ReadableCopies {
		$store = new RegisterFaithfulStore();
		$store->rows = [
			'course'     => [['id' => self::NEDERLANDS, 'name' => 'Nederlands']],
			'assignment' => [['id' => self::LEESVERSLAG, 'title' => 'Leesverslag inleveren', 'courseId' => self::NEDERLANDS]],
		];
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $store->findAll($config, $_rbac, $_multitenancy)
		);

		return new ReadableCopies(objectService: $objectService, users: $this->createMock(originalClassName: IUserManager::class));
	}//end copies()

	/**
	 * A submission is covered and reads its assignment's title and subject.
	 *
	 * @return void
	 */
	public function testASubmissionNamesItsAssignmentAndSubject(): void {
		$copies = $this->copies();

		self::assertTrue(condition: $copies->covers('submission'));
		self::assertSame(expected: ['assignmentTitle', 'courseName'], actual: $copies->fields(slug: 'submission'));
		self::assertSame(
			expected: ['assignmentTitle' => 'Leesverslag inleveren', 'courseName' => 'Nederlands'],
			actual: $copies->derive(slug: 'submission', row: ['assignmentId' => self::LEESVERSLAG, 'lifecycle' => 'draft'])
		);
	}//end testASubmissionNamesItsAssignmentAndSubject()

	/**
	 * Without an assignment, or with one that cannot be read, both copies are empty.
	 *
	 * @return void
	 */
	public function testASubmissionWithoutAnAssignmentNamesNone(): void {
		$copies = $this->copies();
		$none = ['assignmentTitle' => null, 'courseName' => null];

		self::assertSame(expected: $none, actual: $copies->derive(slug: 'submission', row: ['lifecycle' => 'draft']));
		self::assertSame(
			expected: $none,
			actual: $copies->derive(slug: 'submission', row: ['assignmentId' => 'ee02002b-0000-4000-8000-000000000999'])
		);
	}//end testASubmissionWithoutAnAssignmentNamesNone()

	/**
	 * "Je inleveringen": her submissions as rows, newest first, subject above the title, the stage as the pill.
	 *
	 * @return void
	 */
	public function testTheHandInsBlockFollowsTheBoard(): void {
		$block = StudentHomework::HAND_INS;

		self::assertSame(expected: 'studentSubmissions', actual: $block['collection']);
		self::assertSame(expected: 'rows', actual: $block['display']);
		self::assertSame(expected: ['assignmentTitle'], actual: $block['titleFields']);
		self::assertSame(expected: ['courseName'], actual: $block['overlineFields']);
		self::assertSame(expected: 'lifecycle', actual: $block['statusField']);
		self::assertSame(expected: ['draft', 'submitted', 'late', 'returned'], actual: array_keys($block['statusLabels']));
		self::assertSame(expected: 'Draft', actual: $block['statusLabels']['draft']);
		self::assertSame(expected: ['field' => 'submittedAt', 'direction' => 'desc'], actual: $block['sort']);
	}//end testTheHandInsBlockFollowsTheBoard()
}//end class
