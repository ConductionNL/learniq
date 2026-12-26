<?php

/**
 * Unit tests for PupilNames
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.learniq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\PupilNames;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Looking up pupil names by learner id and by Nextcloud user.
 */
class PupilNamesTest extends TestCase {

	private ObjectService&MockObject $objects;

	private PupilNames $names;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectService::class);
		$this->names   = new PupilNames($this->objects);
	}

	private function entity(array $row): object {
		return new class ($row) implements \JsonSerializable {
			public function __construct(private array $row) {
			}

			public function jsonSerialize(): array {
				return $this->row;
			}
		};
	}

	public function testNoIdsAsksNothingAndReturnsNothing(): void {
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $this->names->pupilNamesOf(['', 7, null]));
		$this->assertSame([], $this->names->pupilNamesByUser([]));
	}

	public function testNamesAreKeyedByIdAndRowsOfOtherIdsAreDropped(): void {
		$this->objects->expects($this->once())->method('findAll')->willReturnCallback(function (array $config): array {
			$this->assertSame(['a', 'b'], $config['ids']);
			$this->assertSame(2, $config['limit']);
			$this->assertSame('learner-profile', $config['filters']['schema']);

			return [
				$this->entity(['id' => 'a', 'fullName' => 'Ada Lovelace', 'givenName' => 'Ada', 'familyName' => 'Lovelace', 'groupLabel' => '4B']),
				['uuid' => 'b', 'fullName' => 'Bo Berg'],
				['id' => 'stranger', 'fullName' => 'Not Asked'],
				'not a row',
			];
		});

		$names = $this->names->pupilNamesOf(['a', 'a', 'b']);

		$this->assertSame(['a', 'b'], array_keys($names));
		$this->assertSame(
			['fullName' => 'Ada Lovelace', 'givenName' => 'Ada', 'familyName' => 'Lovelace', 'groupLabel' => '4B'],
			$names['a']
		);
		$this->assertSame(['fullName' => 'Bo Berg', 'givenName' => '', 'familyName' => '', 'groupLabel' => ''], $names['b']);
	}

	public function testTheIdFallsBackToTheSelfBlock(): void {
		$this->objects->method('findAll')->willReturn([['@self' => ['id' => 'x'], 'fullName' => 'Xena']]);

		$this->assertSame('Xena', $this->names->pupilNamesOf(['x'])['x']['fullName']);
	}

	public function testNamesByUserKeepTheFirstProfileOfAUser(): void {
		$this->objects->method('findAll')->willReturn([
			['ncUserId' => 'ann', 'fullName' => 'Ann First'],
			['ncUserId' => 'ann', 'fullName' => 'Ann Second'],
			['ncUserId' => 'other', 'fullName' => 'Other'],
			['fullName' => 'No User'],
		]);

		$names = $this->names->pupilNamesByUser(['ann', 'ann']);

		$this->assertSame(['ann'], array_keys($names));
		$this->assertSame('Ann First', $names['ann']['fullName']);
	}
}
