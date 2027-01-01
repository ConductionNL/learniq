<?php

/**
 * Tests for ActivityDraft.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\SchoolActivity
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
 * @spec openspec/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\SchoolActivity;

use OCA\Learniq\Service\SchoolActivity\ActivityDraft;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ActivityDraft::build().
 */
class ActivityDraftTest extends TestCase {

	/**
	 * The chess club, as a teacher fills it in.
	 *
	 * @param array<string, mixed> $extra Fields to add or override.
	 *
	 * @return array<string, mixed>
	 */
	private static function body(array $extra = []): array {
		return array_merge(
			['title' => ' Schaakclub ', 'kind' => 'club', 'target' => ['schoolRef' => 'school-1'], 'termStart' => '2026-09-07', 'capacity' => '20'],
			$extra
		);
	}//end body()

	/**
	 * A full body becomes a draft with its author; optional fields are cleaned.
	 *
	 * @return void
	 * @spec   openspec/specs/school-activities/spec.md#scenario-a-teacher-creates-the-chess-club
	 */
	public function testAFullBodyIsADraft(): void {
		$draft = (new ActivityDraft())->build(
			params: self::body(
				extra: [
					'description' => 'Elke woensdag',
					'location' => '',
					'photosTaken' => 'true',
					'waitlistEnabled' => 1,
					'childrenPerSupervisor' => '8',
					'supervisorRefs' => ['juf-a', 'juf-a', '', 7, 'meester-b'],
					'sessions' => [
						['id' => 'week-1', 'start' => '2026-09-09T14:00:00Z', 'end' => '2026-09-09T15:00:00Z', 'location' => ''],
						['id' => 'week-1', 'start' => '2026-09-16T14:00:00Z'],
						['id' => '', 'start' => '2026-09-23T14:00:00Z'],
						'not a session',
					],
					'status' => 'open',
				]
			),
			authorRef: 'juf-a'
		);

		self::assertNotNull(actual: $draft);
		self::assertSame(expected: 'Schaakclub', actual: $draft['title']);
		self::assertSame(expected: 20, actual: $draft['capacity']);
		self::assertSame(expected: 'draft', actual: $draft['status']);
		self::assertSame(expected: 'juf-a', actual: $draft['authorRef']);
		self::assertSame(expected: 'Elke woensdag', actual: $draft['description']);
		self::assertArrayNotHasKey(key: 'location', array: $draft);
		self::assertTrue(condition: $draft['photosTaken']);
		self::assertTrue(condition: $draft['waitlistEnabled']);
		self::assertFalse(condition: $draft['paymentRequested']);
		self::assertSame(expected: 8, actual: $draft['childrenPerSupervisor']);
		self::assertSame(expected: ['juf-a', 'meester-b'], actual: $draft['supervisorRefs']);
		self::assertSame(
			expected: [['id' => 'week-1', 'start' => '2026-09-09T14:00:00Z', 'end' => '2026-09-09T15:00:00Z']],
			actual: $draft['sessions']
		);
	}//end testAFullBodyIsADraft()

	/**
	 * Each missing or out-of-range required field refuses the draft.
	 *
	 * @param array<string, mixed> $extra The broken field.
	 *
	 * @return void
	 * @spec   openspec/specs/school-activities/spec.md#scenario-an-activity-without-a-capacity-is-refused
	 */
	#[DataProvider('brokenBodies')]
	public function testABrokenBodyIsRefused(array $extra): void {
		self::assertNull(actual: (new ActivityDraft())->build(params: self::body(extra: $extra), authorRef: 'juf-a'));
	}//end testABrokenBodyIsRefused()

	/**
	 * Bodies with one required field broken.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function brokenBodies(): array {
		return [
			'no title' => [['title' => '  ']],
			'unknown kind' => [['kind' => 'party']],
			'no target' => [['target' => []]],
			'target not a list' => [['target' => 'school-1']],
			'no term start' => [['termStart' => '']],
			'capacity zero' => [['capacity' => 0]],
			'capacity not a number' => [['capacity' => 'many']],
		];
	}//end brokenBodies()

	/**
	 * A target of groups or children is enough without the school.
	 *
	 * @return void
	 */
	public function testGroupsOrChildrenAreATarget(): void {
		$drafts = new ActivityDraft();

		self::assertNotNull(actual: $drafts->build(params: self::body(extra: ['target' => ['groupRefs' => ['groep-5']]]), authorRef: 'juf-a'));
		self::assertNotNull(actual: $drafts->build(params: self::body(extra: ['target' => ['childRefs' => ['kind-1']]]), authorRef: 'juf-a'));
	}//end testGroupsOrChildrenAreATarget()
}//end class
