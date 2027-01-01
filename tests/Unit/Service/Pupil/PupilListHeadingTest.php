<?php

/**
 * The pupil list's heading in words.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pupil-dossier/spec.md#scenario-the-mentor-opens-her-mentor-class-and-all-her-classes
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilList;
use OCA\Learniq\Service\Pupil\PupilListHeading;
use OCA\Learniq\Service\Pupil\PupilListService;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Pupil\PupilListHeading::class)]
class PupilListHeadingTest extends TestCase {

	/**
	 * The heading over an English catalogue that picks the plural form.
	 *
	 * @return PupilListHeading
	 */
	private function heading(): PupilListHeading {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $parameters=[]): string => vsprintf($text, $parameters));
		$l10n->method('n')->willReturnCallback(
			static fn (string $singular, string $plural, int $count): string => str_replace('%n', (string)$count, ($count === 1 ? $singular : $plural))
		);

		return new PupilListHeading(l10n: $l10n);
	}//end heading()

	/**
	 * Board vaartveld/LqList: "Uw mentorklas H4b: 27 leerlingen, 5 met een signaal".
	 *
	 * @return void
	 * @spec   openspec/specs/pupil-dossier/spec.md#scenario-the-mentors-list-of-a-vo-school-reads-as-board-vaartveldlqlist
	 */
	public function testTheMentorClass(): void {
		$list = ['cohortName' => 'H4b', 'mentor' => true, 'scope' => '', 'pupils' => 27, 'views' => [PupilList::VIEW_WITH_SIGNAL => 5]];

		$this->assertSame('Your mentor class H4b: 27 pupils, 5 with a signal', $this->heading()->forList(list: $list));
	}//end testTheMentorClass()

	/**
	 * Another group is named as a group, in the singular for one pupil.
	 *
	 * @return void
	 */
	public function testAnotherGroup(): void {
		$list = ['cohortName' => '1A', 'mentor' => false, 'scope' => '', 'pupils' => 1, 'views' => [PupilList::VIEW_WITH_SIGNAL => 0]];

		$this->assertSame('Group 1A: 1 pupil, 0 with a signal', $this->heading()->forList(list: $list));
	}//end testAnotherGroup()

	/**
	 * Every group counts all pupils listed.
	 *
	 * @return void
	 */
	public function testAllGroups(): void {
		$list = ['cohortName' => 'H4b', 'mentor' => true, 'scope' => PupilListService::SCOPE_ALL, 'pupils' => 102, 'views' => [PupilList::VIEW_WITH_SIGNAL => 9]];

		$this->assertSame('All your groups: 102 pupils, 9 with a signal', $this->heading()->forList(list: $list));
	}//end testAllGroups()

	/**
	 * An answer without counts reads zero.
	 *
	 * @return void
	 */
	public function testAnEmptyAnswer(): void {
		$this->assertSame('Group : 0 pupils, 0 with a signal', $this->heading()->forList(list: []));
	}//end testAnEmptyAnswer()
}//end class
