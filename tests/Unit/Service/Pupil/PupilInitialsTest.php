<?php

/**
 * The initials on the round avatar of a pupil's page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilInitials;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Pupil\PupilInitials::class)]
class PupilInitialsTest extends TestCase {

	/**
	 * The profile's name parts win over the full name.
	 *
	 * @return void
	 */
	public function testProfileNamePartsWinOverTheFullName(): void {
		$initials = (new PupilInitials())->initials(
			profile: ['givenName' => 'anna', 'familyName' => 'de Vries'],
			name: 'Zed Other'
		);

		$this->assertSame(expected: 'AV', actual: $initials);
	}

	/**
	 * Only the last family name part counts, however many there are.
	 *
	 * @return void
	 */
	public function testTheLastFamilyNamePartIsUsed(): void {
		$initials = (new PupilInitials())->initials(
			profile: ['givenName' => 'Jan', 'familyName' => "van   der\tBerg"],
			name: ''
		);

		$this->assertSame(expected: 'JB', actual: $initials);
	}

	/**
	 * A profile missing either part falls back to the words of the full name.
	 *
	 * @param array<string, mixed> $profile The profile.
	 * @param string               $name    The full name.
	 * @param string               $expect  The expected initials.
	 *
	 * @return void
	 */
	#[DataProvider('fallbackCases')]
	public function testTheFullNameIsReadWhenThePartsAreMissing(array $profile, string $name, string $expect): void {
		$this->assertSame(expected: $expect, actual: (new PupilInitials())->initials(profile: $profile, name: $name));
	}

	/**
	 * The profiles that make the initials come from the full name.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function fallbackCases(): array {
		return [
			'empty profile'          => [[], 'sanne Jansen de Boer', 'SB'],
			'no family name'         => [['givenName' => 'Piet'], 'Karel Smit', 'KS'],
			'no given name'          => [['familyName' => 'Smit'], 'Karel Smit', 'KS'],
			'blank parts'            => [['givenName' => '  ', 'familyName' => ' '], 'Eva Bakker', 'EB'],
			'one word has no family' => [[], 'madonna', 'M'],
			'accented letters'       => [[], 'émile Ørsted', 'ÉØ'],
		];
	}

	/**
	 * Nothing to read gives no initials.
	 *
	 * @return void
	 */
	public function testNoNameGivesNoInitials(): void {
		$this->assertSame(expected: '', actual: (new PupilInitials())->initials(profile: [], name: ''));
		$this->assertSame(expected: '', actual: (new PupilInitials())->initials(profile: [], name: "  \t "));
	}
}
