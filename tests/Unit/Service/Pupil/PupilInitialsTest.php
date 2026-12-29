<?php

/**
 * Learniq PupilInitials unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Pupil
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-learner-list-and-page-follow-the-boards/tasks.md#T3
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Pupil;

use OCA\Learniq\Service\Pupil\PupilInitials;
use PHPUnit\Framework\TestCase;

/**
 * The initials of a pupil come from the profile's name parts, or from the full
 * name when the profile lacks a given or family name.
 */
class PupilInitialsTest extends TestCase {

	/**
	 * The initials from a profile.
	 *
	 * @param array<string, mixed> $profile  The profile.
	 * @param string               $name     The full name.
	 * @param string               $expected The initials.
	 *
	 * @return void
	 *
	 * @dataProvider initialsProvider
	 */
	public function testInitials(array $profile, string $name, string $expected): void {
		self::assertSame($expected, (new PupilInitials())->initials(profile: $profile, name: $name));
	}//end testInitials()

	/**
	 * Profiles, names and the initials they give.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: string}>
	 */
	public static function initialsProvider(): array {
		return [
			'given and family name'              => [['givenName' => 'anna', 'familyName' => 'de Vries'], 'ignored name', 'AV'],
			'the last family name part counts'   => [['givenName' => 'Jan', 'familyName' => 'van der Berg'], '', 'JB'],
			'family name is trimmed'             => [['givenName' => ' Eva ', 'familyName' => '  Smit  '], '', 'ES'],
			'no profile, a full name'            => [[], 'Fatima El Amrani', 'FA'],
			'profile without family, full name'  => [['givenName' => 'Noor'], 'Noor Yilmaz', 'NY'],
			'profile without given, full name'   => [['familyName' => 'Bakker'], 'Henk Bakker', 'HB'],
			'a one word name has one initial'    => [[], 'Sem', 'S'],
			'a multibyte letter is upper cased'  => [[], 'élodie ångström', 'ÉÅ'],
			'extra spaces in the name'           => [[], "  Priya \t Ganpat  ", 'PG'],
			'nothing to read'                    => [[], '   ', ''],
			'blank profile and empty name'       => [['givenName' => '', 'familyName' => ' '], '', ''],
		];
	}//end initialsProvider()
}//end class
