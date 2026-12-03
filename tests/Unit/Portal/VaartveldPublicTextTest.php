<?php

/**
 * Zuiddrecht College's public website reads finished on any demo day: no
 * bracketed placeholder where a phone number or an address belongs, and no
 * holiday named after a season, since a load moves every date by whole
 * weeks and an autumn break would land in December.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use PHPUnit\Framework\TestCase;

/**
 * The vo portal declaration's visible texts.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-load-moves-every-date-to-the-week-it-runs-in
 */
class VaartveldPublicTextTest extends TestCase {

	/**
	 * Every string in the vo portal declaration.
	 *
	 * @var array<int, string>
	 */
	private array $texts = [];

	/**
	 * Read the vo portal declaration's strings.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$vo = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/portals/vo.json'), true, 512, JSON_THROW_ON_ERROR);
		array_walk_recursive(
			$vo,
			function (mixed $value): void {
				if (is_string($value) === true) {
					$this->texts[] = $value;
				}
			}
		);
	}//end setUp()

	/**
	 * No "[telefoonnummer]" or "[e-mailadres]". A markdown link's
	 * "[text](href)" is not a placeholder, and the lead photo's "[FOTO: ...]"
	 * is the board's own marking (the homes mark the lead photo).
	 *
	 * @return void
	 */
	public function testNoTextHoldsABracketedPlaceholder(): void {
		foreach ($this->texts as $text) {
			if (str_starts_with($text, '[FOTO: ') === true) {
				continue;
			}

			self::assertDoesNotMatchRegularExpression(pattern: '/\[[^\]]+\](?!\()/u', string: $text, message: $text);
		}
	}//end testNoTextHoldsABracketedPlaceholder()

	/**
	 * No holiday is named after its season: its dates move with the demo day.
	 *
	 * @return void
	 */
	public function testNoHolidayIsNamedAfterItsSeason(): void {
		foreach ($this->texts as $text) {
			self::assertDoesNotMatchRegularExpression(pattern: '/(herfst|kerst|voorjaars|mei|zomer)vakantie/iu', string: $text, message: $text);
		}
	}//end testNoHolidayIsNamedAfterItsSeason()

	/**
	 * The footer gives a way to reach the school.
	 *
	 * @return void
	 */
	public function testTheFooterGivesAPhoneNumberAndAnAddress(): void {
		$vo    = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/portals/vo.json'), true, 512, JSON_THROW_ON_ERROR);
		$lines = array_column($vo['portal']['footer']['contact']['lines'], 'text');

		self::assertContains(needle: 'Telefoon: 0180 000 400', haystack: $lines);
		self::assertContains(needle: 'E-mail: info@zuiddrecht-college.example', haystack: $lines);
	}//end testTheFooterGivesAPhoneNumberAndAnAddress()
}//end class
