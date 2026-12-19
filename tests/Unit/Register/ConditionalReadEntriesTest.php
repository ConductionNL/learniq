<?php

/**
 * The conditional read entries of the rbac-groups spec, evaluated over the
 * shipped authorization blocks with OpenRegister's own condition matcher.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-groups/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use OCA\Learniq\Tests\Support\OrReadVerdict;
use PHPUnit\Framework\TestCase;

/**
 * A care-team member reads a dossier note they did not write; a reporter
 * reads the incident they recorded.
 */
class ConditionalReadEntriesTest extends TestCase {
	use OrReadVerdict;

	/**
	 * A dossier note by mentor-1 that names coordinator-3 in its care team.
	 *
	 * @return array<string, mixed>
	 */
	private static function note(): array {
		return [
			'id'              => 'note-1',
			'authorId'        => 'mentor-1',
			'careTeamUserIds' => ['coordinator-3'],
			'learnerId'       => 'pupil-noor',
			'body'            => 'Noor had a hard week.',
			'tenant_id'       => 'school',
		];
	}//end note()

	/**
	 * Coordinator-3 is not the author and in none of the staff groups, and
	 * still reads the note through the care-team entry. A colleague who is
	 * not named does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-groups/spec.md#scenario-a-named-care-team-member-can-read-a-note-they-did-not-author
	 */
	public function testANamedCareTeamMemberReadsANoteTheyDidNotAuthor(): void {
		$authorization = self::shippedAuthorization(slug: 'dossier-note');

		self::assertTrue($this->canRead(authorization: $authorization, object: self::note(), userId: 'coordinator-3', groups: ['authenticated'], owner: 'mentor-1'));
		self::assertFalse($this->canRead(authorization: $authorization, object: self::note(), userId: 'coordinator-4', groups: ['authenticated'], owner: 'mentor-1'));
	}//end testANamedCareTeamMemberReadsANoteTheyDidNotAuthor()

	/**
	 * A colleague in no staff group who reported a first-aid incident reads
	 * it back through the reporter entry; another colleague does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-the-reporter-reads-the-incident-they-recorded
	 */
	public function testTheReporterReadsTheIncidentTheyRecorded(): void {
		$authorization = self::shippedAuthorization(slug: 'first-aid-incident');
		$incident = ['id' => 'inc-1', 'reportedBy' => 'medewerker-007', 'learnerId' => 'pupil-noor', 'severity' => 'medium', 'tenant_id' => 'school'];

		self::assertTrue($this->canRead(authorization: $authorization, object: $incident, userId: 'medewerker-007', groups: ['authenticated'], owner: null));
		self::assertFalse($this->canRead(authorization: $authorization, object: $incident, userId: 'medewerker-008', groups: ['authenticated'], owner: null));
	}//end testTheReporterReadsTheIncidentTheyRecorded()

	/**
	 * hr and team leads read every learner's attainment; a learner reads
	 * only the rows that carry their own user id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/competency/spec.md#scenario-a-manager-reads-team-attainment-a-learner-reads-only-their-own
	 */
	public function testAManagerReadsTeamAttainmentAndALearnerOnlyTheirOwn(): void {
		$authorization = self::shippedAuthorization(slug: 'competency-attainment');
		$rows = [
			['id' => 'att-1', 'learnerId' => 'anna', 'competencyId' => 'comp-1', 'tenant_id' => 'org'],
			['id' => 'att-2', 'learnerId' => 'bram', 'competencyId' => 'comp-1', 'tenant_id' => 'org'],
			['id' => 'att-3', 'learnerId' => 'cas', 'competencyId' => 'comp-2', 'tenant_id' => 'org'],
		];
		$visible = function (string $userId, array $groups) use ($authorization, $rows): array {
			return array_values(
				array_map(
					static fn (array $row): string => $row['id'],
					array_filter($rows, fn (array $row): bool => $this->canRead(authorization: $authorization, object: $row, userId: $userId, groups: $groups, owner: null))
				)
			);
		};

		self::assertSame(['att-1', 'att-2', 'att-3'], $visible('lead-1', ['authenticated', 'team-leads']));
		self::assertSame(['att-1', 'att-2', 'att-3'], $visible('hr-1', ['authenticated', 'hr']));
		self::assertSame(['att-2'], $visible('bram', ['authenticated']));
	}//end testAManagerReadsTeamAttainmentAndALearnerOnlyTheirOwn()

	/**
	 * A learner whose own cohort's lesson is in a conflict cannot read the
	 * conflict; a coordinator can.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#scenario-a-learner-cannot-see-the-raw-conflict-queue
	 */
	public function testALearnerCannotSeeTheRawConflictQueue(): void {
		$authorization = self::shippedAuthorization(slug: 'timetable-conflict');
		$conflict = ['id' => 'conf-1', 'kind' => 'room-double-booked', 'sessionIds' => ['ses-7a-1', 'ses-7b-1'], 'cohortIds' => ['coh-7a'], 'lifecycle' => 'open', 'tenant_id' => 'school'];

		self::assertFalse($this->canRead(authorization: $authorization, object: $conflict, userId: 'pupil-noor', groups: ['authenticated', 'learners', 'coh-7a'], owner: null));
		self::assertTrue($this->canRead(authorization: $authorization, object: $conflict, userId: 'coord-1', groups: ['authenticated', 'coordinators'], owner: null));
	}//end testALearnerCannotSeeTheRawConflictQueue()

	/**
	 * A concern report a teacher filed about a pupil is not read by that
	 * pupil, a guardian of the pupil or another teacher of the pupil: naming
	 * the pupil grants nobody a read. The counsellors and the reporter read it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/confidential-counsel/spec.md#scenario-naming-the-pupil-opens-the-report-to-nobody-new
	 */
	public function testNamingThePupilOpensTheReportToNobodyNew(): void {
		$authorization = self::shippedAuthorization(slug: 'concern-report');
		$report = ['id' => 'cr-1', 'reporterId' => 'docent-03', 'learnerId' => 'lp-12', 'learnerUserId' => 'lrn-12', 'description' => 'Zorgen over lrn-12.', 'tenant_id' => 'school'];

		foreach ([['lrn-12', ['authenticated', 'learners']], ['ouder-12', ['authenticated', 'guardians']], ['docent-07', ['authenticated', 'instructors']]] as [$userId, $groups]) {
			self::assertFalse($this->canRead(authorization: $authorization, object: $report, userId: $userId, groups: $groups, owner: 'docent-03'), $userId . ' read the report.');
		}

		self::assertTrue($this->canRead(authorization: $authorization, object: $report, userId: 'docent-03', groups: ['authenticated', 'instructors'], owner: null));
		self::assertTrue($this->canRead(authorization: $authorization, object: $report, userId: 'vp-1', groups: ['authenticated', 'confidential-counsellors'], owner: null));
	}//end testNamingThePupilOpensTheReportToNobodyNew()
}//end class
