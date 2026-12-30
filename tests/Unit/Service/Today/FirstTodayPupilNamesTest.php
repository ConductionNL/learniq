<?php

/**
 * FirstTodayPupilNames unit tests: pupil names read by profile id or by Nextcloud user id.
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

use OCA\Learniq\Service\Today\FirstTodayPupilNames;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Names are read once per pupil, for the ids asked for and no others.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-leave-requests-to-decide
 */
#[CoversClass(FirstTodayPupilNames::class)]
class FirstTodayPupilNamesTest extends TestCase {

	private ObjectService&MockObject $objects;

	private FirstTodayPupilNames $names;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectService::class);
		$this->names   = new FirstTodayPupilNames($this->objects);
	}//end setUp()

	public function testNoIdsReadsNothing(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->names->pupilNamesOf(['', 7, null]));
		$this->assertSame([], $this->names->pupilNamesByUser([]));
	}//end testNoIdsReadsNothing()

	public function testNamesByProfileIdAreKeyedByIdAndStrangersAreDropped(): void {
		$this->objects->expects($this->once())->method('findAll')->willReturnCallback(
			function (array $config): array {
				$this->assertSame(['p1', 'p2'], $config['ids'], 'duplicates and blanks are removed');
				$this->assertSame(2, $config['limit']);
				$this->assertSame('learner-profile', $config['filters']['schema']);
				return [
					OrEntityFactory::make(['fullName' => 'Anna Bakker', 'givenName' => 'Anna', 'familyName' => 'Bakker', 'groupLabel' => '2A'], 'learner-profile', 'learniq', 'p1'),
					['uuid' => 'p2', 'fullName' => 'Tom Jansen'],
					['id' => 'stranger', 'fullName' => 'Not asked for'],
					'not a row',
				];
			}
		);

		$result = $this->names->pupilNamesOf(['p1', 'p2', 'p1', '']);

		$this->assertSame(['p1', 'p2'], array_keys($result));
		$this->assertSame(
			['fullName' => 'Anna Bakker', 'givenName' => 'Anna', 'familyName' => 'Bakker', 'groupLabel' => '2A'],
			$result['p1']
		);
		$this->assertSame(
			['fullName' => 'Tom Jansen', 'givenName' => '', 'familyName' => '', 'groupLabel' => ''],
			$result['p2']
		);
	}//end testNamesByProfileIdAreKeyedByIdAndStrangersAreDropped()

	public function testNamesByUserKeepTheFirstProfileOfAUser(): void {
		$this->objects->expects($this->once())->method('findAll')->willReturnCallback(
			function (array $config): array {
				$this->assertSame(['anna'], $config['filters']['ncUserId']);
				return [
					['ncUserId' => 'anna', 'fullName' => 'Anna First'],
					['ncUserId' => 'anna', 'fullName' => 'Anna Second'],
					['ncUserId' => 'other', 'fullName' => 'Not asked for'],
					['fullName' => 'No user'],
				];
			}
		);

		$result = $this->names->pupilNamesByUser(['anna', 'anna']);

		$this->assertSame(['anna'], array_keys($result));
		$this->assertSame('Anna First', $result['anna']['fullName']);
	}//end testNamesByUserKeepTheFirstProfileOfAUser()
}//end class
