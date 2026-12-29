<?php

/**
 * The pupil name reader: names by profile id and by user id, read without rights, four fields only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\PupilNames;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PupilNames::class)]
class PupilNamesTest extends TestCase {

	/**
	 * No profile ids: nothing read.
	 *
	 * @return void
	 */
	public function testPupilNamesOfNoIdsReadsNothing(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::never())->method('findAll');
		$today = new PupilNames(objectService: $objects);

		self::assertSame(expected: [], actual: $today->pupilNamesOf(ids: ['', 7]));
		self::assertSame(expected: [], actual: $today->pupilNamesByUser(userIds: ['', null]));
	}//end testPupilNamesOfNoIdsReadsNothing()

	/**
	 * The pupils' names by profile id are read without rights, for those ids only, and carry only four fields.
	 *
	 * @return void
	 */
	public function testPupilNamesOfReadsOnlyTheNamesOfThoseProfiles(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(
				['filters' => ['register' => 'learniq', 'schema' => 'learner-profile'], 'ids' => ['p-1', 'p-2', 'p-3'], 'limit' => 3],
				false
			)
			->willReturn(
				[
					['id' => 'p-1', 'fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b', 'address' => 'Kade 1'],
					$this->entity(row: ['uuid' => 'p-2', 'fullName' => 'Sami Amrani']),
					['@self' => ['id' => 'p-3'], 'givenName' => 'Noor'],
					['id' => 'p-9', 'fullName' => 'Not asked'],
					['fullName' => 'No id'],
					'junk',
				]
			);

		self::assertSame(
			expected: [
				'p-1' => ['fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b'],
				'p-2' => ['fullName' => 'Sami Amrani', 'givenName' => '', 'familyName' => '', 'groupLabel' => ''],
				'p-3' => ['fullName' => '', 'givenName' => 'Noor', 'familyName' => '', 'groupLabel' => ''],
			],
			actual: (new PupilNames(objectService: $objects))->pupilNamesOf(ids: ['p-1', 'p-2', 'p-1', '', 'p-3'])
		);
	}//end testPupilNamesOfReadsOnlyTheNamesOfThoseProfiles()

	/**
	 * The pupils' names by user id are read without rights, the first profile per user, and carry only four fields.
	 *
	 * @return void
	 */
	public function testPupilNamesByUserReadsOnlyTheNamesOfThoseUsers(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects(self::once())->method('findAll')
			->with(
				['filters' => ['register' => 'learniq', 'schema' => 'learner-profile', 'ncUserId' => ['vera', 'sami']], 'limit' => 2],
				false
			)
			->willReturn(
				[
					['ncUserId' => 'vera', 'fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b', 'medical' => 'x'],
					['ncUserId' => 'vera', 'fullName' => 'Second profile'],
					$this->entity(row: ['ncUserId' => 'sami', 'givenName' => 'Sami']),
					['ncUserId' => 'lotte', 'fullName' => 'Not asked'],
					['fullName' => 'No user'],
					'junk',
				]
			);

		self::assertSame(
			expected: [
				'vera' => ['fullName' => 'Vera de Vries', 'givenName' => 'Vera', 'familyName' => 'de Vries', 'groupLabel' => '3b'],
				'sami' => ['fullName' => '', 'givenName' => 'Sami', 'familyName' => '', 'groupLabel' => ''],
			],
			actual: (new PupilNames(objectService: $objects))->pupilNamesByUser(userIds: ['vera', 'sami', 'vera', ''])
		);
	}//end testPupilNamesByUserReadsOnlyTheNamesOfThoseUsers()

	/**
	 * An entity that serialises to a row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return object
	 */
	private function entity(array $row): object {
		return new class($row) {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $row The row.
			 *
			 * @return void
			 */
			public function __construct(private readonly array $row) {
			}//end __construct()

			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->row;
			}//end jsonSerialize()
		};
	}//end entity()
}//end class
