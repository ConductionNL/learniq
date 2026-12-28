<?php

/**
 * The LearnerProfile archival retention declaration of the shipped register.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Reads the `x-openregister-archival` block of the LearnerProfile schema.
 */
#[CoversNothing]
class LearnerProfileRetentionTest extends TestCase {

	/**
	 * LearnerProfile declares a five-year default retention that destroys the
	 * row afterwards; added to a creation date the declared period lands on the
	 * date OpenRegister's archival defaults write as `archiefactiedatum`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-learnerprofile-rows-archiefactiedatum-is-calculated-from-its-retention-period
	 */
	public function testALearnerProfileRetainsForFiveYearsThenIsDestroyed(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);
		$archival = $register['components']['schemas']['LearnerProfile']['x-openregister-archival'];

		self::assertSame('P5Y', $archival['retention']['default']);
		self::assertSame('destroy', $archival['action']);

		$created = new DateTimeImmutable('2026-03-02');
		$due     = $created->add(new DateInterval($archival['retention']['default']));
		self::assertSame('2031-03-02', $due->format('Y-m-d'));
	}//end testALearnerProfileRetainsForFiveYearsThenIsDestroyed()
}//end class
