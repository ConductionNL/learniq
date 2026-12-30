<?php

/**
 * PupilNames unit tests: the name fields a head reads for the pupils a record points at.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\PupilNames;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Only the four name fields leave, read without the caller's rights, and only for the ids asked.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */
#[CoversClass(PupilNames::class)]
class PupilNamesTest extends TestCase {

	/**
	 * No usable id means no read at all.
	 *
	 * @return void
	 */
	public function testNoUsableIdReadsNothing(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::never())->method('findAll');

		$names = new PupilNames(objectService: $objects);

		self::assertSame(expected: [], actual: $names->pupilNamesOf(ids: []));
		self::assertSame(expected: [], actual: $names->pupilNamesOf(ids: ['', 12]));
		self::assertSame(expected: [], actual: $names->pupilNamesByUser(userIds: ['']));
	}//end testNoUsableIdReadsNothing()

	/**
	 * Profiles come back keyed by id with only the four fields, and unasked profiles are dropped.
	 *
	 * @return void
	 */
	public function testNamesOfKeepsOnlyTheFourFieldsOfTheAskedIds(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())
			->method('findAll')
			->with(['filters' => ['register' => 'learniq', 'schema' => 'learner-profile'], 'ids' => ['p1', 'p2'], 'limit' => 2])
			->willReturn(
				[
					['id' => 'p1', 'fullName' => 'Eva Jansen', 'givenName' => 'Eva', 'familyName' => 'Jansen', 'groupLabel' => '2A', 'address' => 'secret'],
					['uuid' => 'p2', 'fullName' => 'Sam Bos'],
					['id' => 'other', 'fullName' => 'Not Asked'],
					'not a row',
				]
			);

		$result = (new PupilNames(objectService: $objects))->pupilNamesOf(ids: ['p1', 'p2', 'p1', '']);

		self::assertSame(expected: ['p1', 'p2'], actual: array_keys($result));
		self::assertSame(
			expected: ['fullName' => 'Eva Jansen', 'givenName' => 'Eva', 'familyName' => 'Jansen', 'groupLabel' => '2A'],
			actual: $result['p1']
		);
		self::assertSame(
			expected: ['fullName' => 'Sam Bos', 'givenName' => '', 'familyName' => '', 'groupLabel' => ''],
			actual: $result['p2']
		);
	}//end testNamesOfKeepsOnlyTheFourFieldsOfTheAskedIds()

	/**
	 * A profile whose id sits in the `@self` block is still found by that id.
	 *
	 * @return void
	 */
	public function testTheIdFallsBackToTheSelfBlock(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturn([['@self' => ['id' => 'x'], 'fullName' => 'Xena']]);

		$result = (new PupilNames(objectService: $objects))->pupilNamesOf(ids: ['x']);

		self::assertSame(expected: ['x'], actual: array_keys($result));
		self::assertSame(expected: 'Xena', actual: $result['x']['fullName']);
	}//end testTheIdFallsBackToTheSelfBlock()

	/**
	 * Profiles by user id are keyed by user id, the first profile of a user wins, and objects serialise.
	 *
	 * @return void
	 */
	public function testNamesByUserKeysByUserIdAndKeepsTheFirst(): void {
		$serialisable = new class () implements \JsonSerializable {
			/**
			 * The row.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['ncUserId' => 'sam', 'fullName' => 'Sam Bos', 'groupLabel' => '3B'];
			}
		};

		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturn(
			[
				['ncUserId' => 'eva', 'fullName' => 'Eva First'],
				['ncUserId' => 'eva', 'fullName' => 'Eva Second'],
				$serialisable,
				['ncUserId' => 'stranger', 'fullName' => 'Stranger'],
				['fullName' => 'No user'],
			]
		);

		$result = (new PupilNames(objectService: $objects))->pupilNamesByUser(userIds: ['eva', 'sam']);

		self::assertSame(expected: ['eva', 'sam'], actual: array_keys($result));
		self::assertSame(expected: 'Eva First', actual: $result['eva']['fullName']);
		self::assertSame(expected: '3B', actual: $result['sam']['groupLabel']);
	}//end testNamesByUserKeysByUserIdAndKeepsTheFirst()
}//end class
