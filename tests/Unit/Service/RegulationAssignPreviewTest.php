<?php

/**
 * What assigning a regulation would do, shown before it is done.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-the-assignment-is-previewed-per-audience
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\RegulationAssignmentService;
use OCA\Learniq\Service\RegulationAssignPreview;
use OCA\Learniq\Service\RegulationAudienceResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\RegulationAssignPreview::class)]
class RegulationAssignPreviewTest extends TestCase {

	/**
	 * The assignment service mock.
	 *
	 * @var MockObject&RegulationAssignmentService
	 */
	private MockObject $assignment;

	/**
	 * Build a preview over a mocked assignment service and an audience resolver reading `team` and `function`.
	 *
	 * @param array<int, array<string, mixed>> $courses  The published courses.
	 * @param array<int, array<string, mixed>> $learners The learners in scope.
	 *
	 * @return RegulationAssignPreview
	 */
	private function preview(array $courses, array $learners): RegulationAssignPreview {
		$this->assignment = $this->createMock(originalClassName: RegulationAssignmentService::class);
		$this->assignment->method('publishedCourses')->willReturn($courses);
		$this->assignment->method('learnersInScope')->willReturn($learners);

		$audience = $this->createMock(originalClassName: RegulationAudienceResolver::class);
		$audience->method('audienceValues')->willReturnCallback(
			static fn (string $kind, array $profile): array => match ($kind) {
				'team' => ($profile['teams'] ?? []),
				'hr-function' => ($profile['functions'] ?? []),
				default => [],
			}
		);

		return new RegulationAssignPreview($this->assignment, $audience);
	}//end preview()

	/**
	 * Without an audience the preview names the course and lists the audiences the learners offer, sorted.
	 *
	 * @return void
	 */
	public function testWithoutAnAudienceThePreviewOffersTheAudiences(): void {
		$learners = [
			['ncUserId' => 'u1', 'teams' => ['Zeta', 'Alpha'], 'functions' => ['Nurse']],
			['ncUserId' => 'u2', 'teams' => ['Alpha'], 'functions' => ['Cook']],
		];
		$preview = $this->preview([['name' => 'Fire safety', 'code' => 'FS1']], $learners)->preview(['id' => 'r1']);

		$this->assertSame('Fire safety (FS1)', $preview['courseName']);
		$this->assertSame(['Alpha', 'Zeta'], array_column($preview['audiences']['team'], 'value'));
		$this->assertSame(['Cook', 'Nurse'], array_column($preview['audiences']['hr-function'], 'label'));
		$this->assertSame([], $preview['audiences']['section']);
		$this->assertArrayNotHasKey('rows', $preview);
	}//end testWithoutAnAudienceThePreviewOffersTheAudiences()

	/**
	 * A course without a code is named alone, and no course gives no name.
	 *
	 * @return void
	 */
	public function testTheCourseNameLeavesOutAMissingCode(): void {
		$this->assertSame('Fire safety', $this->preview([['name' => 'Fire safety']], [])->preview([])['courseName']);
		$this->assertNull($this->preview([], [])->preview([])['courseName']);
	}//end testTheCourseNameLeavesOutAMissingCode()

	/**
	 * With an audience each learner is a row: already enrolled when on every course, otherwise to enrol.
	 *
	 * @return void
	 */
	public function testAnAudienceListsWhoIsEnrolledAndWhoIsNot(): void {
		$learners = [
			['id' => 'l1', 'ncUserId' => 'u1', 'fullName' => 'Ann Smith', 'functions' => ['Nurse']],
			['uuid' => 'l2', 'ncUserId' => 'u2', 'fullName' => ' ', 'givenName' => 'Bo', 'familyName' => 'Lee'],
		];
		$preview = $this->preview([['id' => 'c1', 'name' => 'Fire safety']], $learners);
		$this->assignment->method('liveEnrolledUsers')->willReturn(['u1' => true]);

		$result = $preview->preview(['id' => 'r1'], ['team' => ['Alpha']]);

		$this->assertSame(2, $result['total']);
		$this->assertSame(1, $result['alreadyEnrolled']);
		$this->assertSame(1, $result['toEnrol']);
		$this->assertSame(
			[
				['id' => 'l1', 'name' => 'Ann Smith', 'role' => 'Nurse', 'outcome' => 'enrolled'],
				['id' => 'l2', 'name' => 'Bo Lee', 'role' => '', 'outcome' => 'enrol'],
			],
			$result['rows']
		);
	}//end testAnAudienceListsWhoIsEnrolledAndWhoIsNot()

	/**
	 * With no published course everyone is still to enrol, and the rows are capped.
	 *
	 * @return void
	 */
	public function testWithoutACourseEveryoneIsToEnrolAndRowsAreCapped(): void {
		$learners = [];
		for ($i = 1; $i <= (RegulationAssignPreview::ROW_LIMIT + 5); $i++) {
			$learners[] = ['id' => 'l' . $i, 'ncUserId' => 'u' . $i, 'fullName' => 'Learner ' . $i];
		}

		$result = $this->preview([], $learners)->preview(['id' => 'r1'], ['team' => ['Alpha']]);

		$this->assertSame(55, $result['total']);
		$this->assertSame(0, $result['alreadyEnrolled']);
		$this->assertSame(55, $result['toEnrol']);
		$this->assertCount(RegulationAssignPreview::ROW_LIMIT, $result['rows']);
		$this->assertSame('enrol', $result['rows'][0]['outcome']);
	}//end testWithoutACourseEveryoneIsToEnrolAndRowsAreCapped()
}//end class
