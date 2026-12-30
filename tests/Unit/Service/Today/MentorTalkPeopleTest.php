<?php

/**
 * MentorTalkPeople unit tests: who comes to a mentor talk.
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

use OCA\Learniq\Service\Today\MentorTalkPeople;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The parent is found through the pupil's own list of guardians, never guessed.
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-her-mentor-talks-of-next-week-per-day
 */
#[CoversClass(MentorTalkPeople::class)]
class MentorTalkPeopleTest extends TestCase {

	private MentorTalkPeople $people;

	protected function setUp(): void {
		$this->people = new MentorTalkPeople();
	}//end setUp()

	/**
	 * A pupil with two guardians.
	 *
	 * @return array<string, mixed>
	 */
	private function pupil(): array {
		return [
			'guardianRefs' => ['g1', 'g2'],
			'parentIds'    => ['mother', 'father'],
		];
	}//end pupil()

	public function testParentIsFoundThroughTheGuardianPosition(): void {
		$profiles = [
			'mother' => ['givenName' => 'Anna', 'familyName' => 'Bakker'],
			'father' => ['givenName' => 'Tom', 'familyName' => 'Bakker'],
		];

		$name = $this->people->parentOf(['guardianRef' => 'g2', 'bookedBy' => 'parent'], $this->pupil(), $profiles);

		$this->assertSame('Tom Bakker', $name);
	}//end testParentIsFoundThroughTheGuardianPosition()

	public function testPupilWhoBookedItHerselfHasNoParentName(): void {
		$profiles = ['mother' => ['givenName' => 'Anna', 'familyName' => 'Bakker']];

		$name = $this->people->parentOf(['guardianRef' => 'g1', 'bookedBy' => 'pupil'], $this->pupil(), $profiles);

		$this->assertSame('', $name);
	}//end testPupilWhoBookedItHerselfHasNoParentName()

	public function testUnknownGuardianOrMissingRefGivesNoName(): void {
		$profiles = ['mother' => ['givenName' => 'Anna', 'familyName' => 'Bakker']];

		$this->assertSame('', $this->people->parentOf(['guardianRef' => 'g9'], $this->pupil(), $profiles));
		$this->assertSame('', $this->people->parentOf(['bookedBy' => 'parent'], $this->pupil(), $profiles));
	}//end testUnknownGuardianOrMissingRefGivesNoName()

	public function testParentWithoutProfileGivesNoName(): void {
		$name = $this->people->parentOf(['guardianRef' => 'g1', 'bookedBy' => 'parent'], $this->pupil(), []);

		$this->assertSame('', $name);
	}//end testParentWithoutProfileGivesNoName()

	public function testParentIdsAreListedOnceAndOnlyWhenTheGuardianMatches(): void {
		$profiles = [
			'p1' => $this->pupil(),
			'p2' => $this->pupil(),
			'p3' => ['guardianRefs' => ['g1'], 'parentIds' => ['']],
		];
		$slots = [
			['learnerId' => 'p1', 'guardianRef' => 'g1'],
			['learnerId' => 'p2', 'guardianRef' => 'g1'],
			['learnerId' => 'p1', 'guardianRef' => 'g2'],
			['learnerId' => 'p2', 'guardianRef' => 'unknown'],
			['learnerId' => 'p3', 'guardianRef' => 'g1'],
			['learnerId' => 'nobody', 'guardianRef' => 'g1'],
		];

		$this->assertSame(['mother', 'father'], $this->people->parentIdsOf($slots, $profiles));
	}//end testParentIdsAreListedOnceAndOnlyWhenTheGuardianMatches()

	public function testNameOfTrimsPartsAndFallsBackWhenEmpty(): void {
		$this->assertSame('Anna', $this->people->nameOf(['givenName' => ' Anna ', 'familyName' => ''], 'x'));
		$this->assertSame('Bakker', $this->people->nameOf(['familyName' => 'Bakker'], 'x'));
		$this->assertSame('x', $this->people->nameOf([], 'x'));
		$this->assertSame('', $this->people->nameOf(['givenName' => '  '], ''));
	}//end testNameOfTrimsPartsAndFallsBackWhenEmpty()
}//end class
