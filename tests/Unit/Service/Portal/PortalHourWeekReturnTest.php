<?php

/**
 * Unit tests for PortalHourWeekReturn
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\PortalHourWeekReturn;
use OCA\Learniq\Service\Portal\PortalOutcome;
use PHPUnit\Framework\TestCase;

/**
 * When a supervisor returns a week of hours with a question, and what the portal answers.
 */
class PortalHourWeekReturnTest extends TestCase {

	private function week(): array {
		return ['days' => [['date' => '2026-12-14', 'hours' => 8], ['date' => '2026-12-15', 'hours' => 6]]];
	}

	public function testAWeekThatIsNotReturnedGivesNull(): void {
		$result = (new PortalHourWeekReturn())->returnFor($this->week(), ['outcome' => 'approved', 'hoursApproved' => 14]);

		$this->assertNull($result);
	}

	public function testZeroHoursOnAWeekWithoutDaysIsNotAReturn(): void {
		$result = (new PortalHourWeekReturn())->returnFor(['days' => []], ['hoursApproved' => 0]);

		$this->assertNull($result);
	}

	public function testApprovingZeroHoursOfAWeekWithDaysCountsAsAReturn(): void {
		$result = (new PortalHourWeekReturn())->returnFor($this->week(), ['hoursApproved' => 0]);

		$this->assertInstanceOf(PortalOutcome::class, $result);
		$this->assertSame(422, $result->status);
		$this->assertSame('return-incomplete', $result->reason);
	}

	public function testAReturnWithoutAQuestionIsRefused(): void {
		$result = (new PortalHourWeekReturn())->returnFor($this->week(), ['outcome' => 'returned', 'returnedDate' => '2026-12-14', 'question' => '  ']);

		$this->assertInstanceOf(PortalOutcome::class, $result);
		$this->assertSame('return_needs_day_and_question', $result->body['error']);
	}

	public function testAReturnOfAWeekWithDaysNeedsTheDay(): void {
		$result = (new PortalHourWeekReturn())->returnFor($this->week(), ['outcome' => 'returned', 'question' => 'Why 8 hours?']);

		$this->assertInstanceOf(PortalOutcome::class, $result);
		$this->assertSame('return-incomplete', $result->reason);
	}

	public function testAReturnNamingADayOutsideTheWeekIsRefused(): void {
		$result = (new PortalHourWeekReturn())->returnFor($this->week(), ['outcome' => 'returned', 'question' => 'Why?', 'returnedDate' => '2026-12-22']);

		$this->assertInstanceOf(PortalOutcome::class, $result);
		$this->assertSame(422, $result->status);
		$this->assertSame('returned_day_unknown', $result->body['error']);
		$this->assertSame('return-day-unknown', $result->reason);
	}

	public function testTheQuestionIsAttachedToTheNamedDayOnly(): void {
		$result = (new PortalHourWeekReturn())->returnFor($this->week(), ['outcome' => 'returned', 'question' => ' Why 6? ', 'returnedDate' => '2026-12-15']);

		$this->assertIsArray($result);
		$this->assertSame('Why 6?', $result['question']);
		$this->assertSame('2026-12-15', $result['date']);
		$this->assertArrayNotHasKey('returnedQuestion', $result['days'][0]);
		$this->assertSame('Why 6?', $result['days'][1]['returnedQuestion']);
	}

	public function testAWeekWithoutDaysIsReturnedWithTheQuestionAlone(): void {
		$result = (new PortalHourWeekReturn())->returnFor(['days' => []], ['outcome' => 'returned', 'question' => 'Where are the hours?']);

		$this->assertSame(['days' => null, 'question' => 'Where are the hours?', 'date' => ''], $result);
	}
}
