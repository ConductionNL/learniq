<?php

/**
 * The initials shown on a pupil's avatar, read from the profile or the full name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilInitials;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Pupil\PupilInitials::class)]
class PupilInitialsTest extends TestCase {

	/**
	 * Given name and a family name in the profile give the first letter of each, upper-cased.
	 *
	 * @return void
	 */
	public function testProfileNamePartsGiveTwoInitials(): void {
		$initials = (new PupilInitials())->initials(profile: ['givenName' => 'anna', 'familyName' => 'jansen'], name: 'Ignored Name');

		$this->assertSame('AJ', $initials);
	}//end testProfileNamePartsGiveTwoInitials()

	/**
	 * A family name of several parts contributes the last part, so a prefix is not the initial.
	 *
	 * @return void
	 */
	public function testTheLastFamilyNamePartIsUsed(): void {
		$initials = (new PupilInitials())->initials(profile: ['givenName' => 'Sem', 'familyName' => 'van  den Berg'], name: '');

		$this->assertSame('SB', $initials);
	}//end testTheLastFamilyNamePartIsUsed()

	/**
	 * Without usable profile parts the full name is read: first word and last word.
	 *
	 * @return void
	 */
	public function testTheFullNameIsReadWhenTheProfileLacksAPart(): void {
		$initials = new PupilInitials();

		$this->assertSame('PB', $initials->initials(profile: [], name: 'piet de Bruin'));
		$this->assertSame('MK', $initials->initials(profile: ['givenName' => 'Mo'], name: 'mo Karimi'));
		$this->assertSame('XY', $initials->initials(profile: ['givenName' => '  ', 'familyName' => 'Z'], name: 'Xavi Yilmaz'));
	}//end testTheFullNameIsReadWhenTheProfileLacksAPart()

	/**
	 * A one-word name gives one initial.
	 *
	 * @return void
	 */
	public function testAOneWordNameGivesOneInitial(): void {
		$this->assertSame('M', (new PupilInitials())->initials(profile: [], name: 'madonna'));
	}//end testAOneWordNameGivesOneInitial()

	/**
	 * No name at all gives no initials.
	 *
	 * @return void
	 */
	public function testNoNameGivesNoInitials(): void {
		$initials = new PupilInitials();

		$this->assertSame('', $initials->initials(profile: [], name: ''));
		$this->assertSame('', $initials->initials(profile: ['givenName' => 'A', 'familyName' => ' '], name: '   '));
	}//end testNoNameGivesNoInitials()

	/**
	 * Multibyte first letters are upper-cased as whole characters.
	 *
	 * @return void
	 */
	public function testAccentedLettersAreKeptWhole(): void {
		$initials = (new PupilInitials())->initials(profile: ['givenName' => 'élise', 'familyName' => 'öztürk'], name: '');

		$this->assertSame('ÉÖ', $initials);
	}//end testAccentedLettersAreKeptWhole()

	/**
	 * Spaces and tabs around or between the name parts do not count.
	 *
	 * @return void
	 */
	public function testSurroundingWhitespaceIsIgnored(): void {
		$initials = new PupilInitials();

		$this->assertSame('ES', $initials->initials(profile: ['givenName' => ' Eva ', 'familyName' => '  Smit  '], name: ''));
		$this->assertSame('PG', $initials->initials(profile: [], name: "  Priya \t Ganpat  "));
	}//end testSurroundingWhitespaceIsIgnored()
}//end class
