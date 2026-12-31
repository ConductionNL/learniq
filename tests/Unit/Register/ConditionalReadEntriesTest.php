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

	/**
	 * Coordinators and directors read the absence reports of every group;
	 * only the coordinator may write, and so approve or reject, them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#scenario-coordinators-and-directors-see-every-report
	 */
	public function testCoordinatorsAndDirectorsSeeEveryReport(): void {
		$authorization = self::shippedAuthorization(slug: 'excuse-request');
		$reports = [
			['id' => 'er-7', 'learnerId' => 'pupil-1', 'teacherIds' => ['juf-7'], 'tenant_id' => 'school'],
			['id' => 'er-3', 'learnerId' => 'pupil-9', 'teacherIds' => ['meester-3'], 'tenant_id' => 'school'],
		];
		$writes = ['read' => $authorization['update']];

		foreach ($reports as $report) {
			self::assertTrue($this->canRead(authorization: $authorization, object: $report, userId: 'coord-1', groups: ['authenticated', 'coordinators'], owner: null), $report['id']);
			self::assertTrue($this->canRead(authorization: $authorization, object: $report, userId: 'dir-1', groups: ['authenticated', 'administration-managers'], owner: null), $report['id']);
			self::assertTrue($this->canRead(authorization: $writes, object: $report, userId: 'coord-1', groups: ['authenticated', 'coordinators'], owner: null), $report['id']);
			self::assertFalse($this->canRead(authorization: $writes, object: $report, userId: 'dir-1', groups: ['authenticated', 'administration-managers'], owner: null), $report['id']);
		}

		// A group teacher reads the report of their own group only.
		self::assertTrue($this->canRead(authorization: $authorization, object: $reports[0], userId: 'juf-7', groups: ['authenticated', 'instructors'], owner: null));
		self::assertFalse($this->canRead(authorization: $authorization, object: $reports[1], userId: 'juf-7', groups: ['authenticated', 'instructors'], owner: null));
	}//end testCoordinatorsAndDirectorsSeeEveryReport()

	/**
	 * The teacher of Groep 7 reads the attendance summaries of Groep 7's
	 * pupils, not those of another group.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/attendance/spec.md#scenario-a-teacher-reads-the-summaries-of-their-own-pupils
	 */
	public function testATeacherReadsTheSummariesOfTheirOwnPupils(): void {
		$authorization = self::shippedAuthorization(slug: 'attendance-summary');
		$own = ['id' => 'sum-1', 'learnerId' => 'pupil-1', 'teacherIds' => ['juf-7', 'duo-7'], 'mentorId' => null, 'tenant_id' => 'school'];
		$other = ['id' => 'sum-2', 'learnerId' => 'pupil-9', 'teacherIds' => ['meester-3'], 'mentorId' => null, 'tenant_id' => 'school'];

		self::assertTrue($this->canRead(authorization: $authorization, object: $own, userId: 'juf-7', groups: ['authenticated', 'instructors'], owner: null));
		self::assertFalse($this->canRead(authorization: $authorization, object: $other, userId: 'juf-7', groups: ['authenticated', 'instructors'], owner: null));
	}//end testATeacherReadsTheSummariesOfTheirOwnPupils()

	/**
	 * A learner's test result is read by the learner, the manager named on
	 * the profile and the course teacher; another learner of the course is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-a-manager-and-a-course-teacher-see-a-learners-result-a-peer-does-not
	 */
	public function testAManagerAndACourseTeacherSeeAResultAPeerDoesNot(): void {
		$authorization = self::shippedAuthorization(slug: 'assessment-result');
		$result = ['id' => 'res-1', 'learnerId' => 'anna', 'managerId' => 'boss-1', 'teacherIds' => ['trainer-1'], 'score' => 8, 'tenant_id' => 'org'];

		foreach (['anna', 'boss-1', 'trainer-1'] as $userId) {
			self::assertTrue($this->canRead(authorization: $authorization, object: $result, userId: $userId, groups: ['authenticated'], owner: null), $userId);
		}

		self::assertFalse($this->canRead(authorization: $authorization, object: $result, userId: 'bram', groups: ['authenticated', 'learners'], owner: null));
	}//end testAManagerAndACourseTeacherSeeAResultAPeerDoesNot()

	/**
	 * Learner B lists grade entries and reads only her own published entry,
	 * not learner A's.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-app/spec.md#scenario-a-learner-reads-their-own-grade-and-not-a-classmates
	 */
	public function testALearnerReadsTheirOwnGradeAndNotAClassmates(): void {
		$authorization = self::shippedAuthorization(slug: 'grade-entry');
		$entries = [
			['id' => 'ge-a', 'learnerId' => 'learner-a', 'value' => 7.5, 'lifecycle' => 'published', 'tenant_id' => 'school'],
			['id' => 'ge-b', 'learnerId' => 'learner-b', 'value' => 6.0, 'lifecycle' => 'published', 'tenant_id' => 'school'],
		];

		$read = array_values(
			array_map(
				static fn (array $entry): string => $entry['id'],
				array_filter($entries, fn (array $entry): bool => $this->canRead(authorization: $authorization, object: $entry, userId: 'learner-b', groups: ['authenticated', 'learners'], owner: null))
			)
		);

		self::assertSame(['ge-b'], $read);
	}//end testALearnerReadsTheirOwnGradeAndNotAClassmates()

	/**
	 * A conference report recorded by one group teacher is not returned to
	 * the teacher of another group.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-a-teacher-cannot-read-another-teachers-report
	 */
	public function testATeacherCannotReadAnotherTeachersReport(): void {
		$authorization = self::shippedAuthorization(slug: 'conference-report');
		$report = ['id' => 'rep-1', 'teacherId' => 'juf-7', 'learnerId' => 'pupil-1', 'summary' => 'Goed gesprek.', 'tenant_id' => 'school'];

		self::assertTrue($this->canRead(authorization: $authorization, object: $report, userId: 'juf-7', groups: ['authenticated', 'instructors'], owner: null));
		self::assertFalse($this->canRead(authorization: $authorization, object: $report, userId: 'meester-3', groups: ['authenticated', 'instructors'], owner: null));
	}//end testATeacherCannotReadAnotherTeachersReport()

	/**
	 * A colleague whose Staff object is tagged confidential counsellor, but
	 * whose account is in no confidential group, does not read a confidential
	 * note: only group membership (and authorship or participation) decides.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-tagging-someone-confidential-counsellor-does-not-open-confidential-notes
	 */
	public function testTaggingSomeoneConfidentialCounsellorDoesNotOpenConfidentialNotes(): void {
		$authorization = self::shippedAuthorization(slug: 'confidential-note');
		$note = ['id' => 'cn-1', 'authorId' => 'vp-1', 'participantIds' => ['pupil-noor'], 'body' => 'Vertrouwelijk.', 'tenant_id' => 'school'];

		// The tag lives on the Staff object and reaches the read check as nothing: no group, no id on the note.
		self::assertFalse($this->canRead(authorization: $authorization, object: $note, userId: 'juf-tagged', groups: ['authenticated', 'instructors', 'coordinators'], owner: null));
		self::assertFalse($this->canRead(authorization: $authorization, object: $note, userId: 'juf-tagged', groups: ['authenticated', 'confidential-counsellors'], owner: null), 'Group membership alone reads only her own notes.');
		self::assertTrue($this->canRead(authorization: $authorization, object: $note, userId: 'vp-1', groups: ['authenticated', 'confidential-counsellors'], owner: null));
	}//end testTaggingSomeoneConfidentialCounsellorDoesNotOpenConfidentialNotes()

	/**
	 * A confidential counsellor reads a report and may update it; a teacher
	 * may do neither, and the filing learner reads but cannot update it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/confidential-counsel/spec.md#scenario-a-counsellor-reads-and-updates-the-report
	 */
	public function testACounsellorReadsAndUpdatesTheReport(): void {
		$authorization = self::shippedAuthorization(slug: 'concern-report');
		$report = ['id' => 'cr-2', 'reporterId' => 'lrn-12', 'description' => 'Pesten.', 'tenant_id' => 'school'];
		$counsellor = ['authenticated', 'confidential-counsellors'];
		$updateOnly = ['read' => $authorization['update'] ?? []];

		self::assertNotSame([], $authorization['update'] ?? [], 'The report declares who may update it.');
		self::assertTrue($this->canRead(authorization: $authorization, object: $report, userId: 'vp-1', groups: $counsellor, owner: null));
		self::assertTrue($this->canRead(authorization: $updateOnly, object: $report, userId: 'vp-1', groups: $counsellor, owner: null), 'A counsellor updates the report.');
		self::assertFalse($this->canRead(authorization: $updateOnly, object: $report, userId: 'docent-07', groups: ['authenticated', 'instructors'], owner: null), 'A teacher does not.');
		self::assertTrue($this->canRead(authorization: $authorization, object: $report, userId: 'lrn-12', groups: ['authenticated', 'learners'], owner: 'lrn-12'), 'The filing learner sees the status.');
	}//end testACounsellorReadsAndUpdatesTheReport()

	/**
	 * A caller in the cohort's own Nextcloud group, and in no staff group,
	 * reads the cohort through the own-group entry; a learner of another
	 * group does not. A staff member reads every cohort.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-groups/spec.md#scenario-a-non-staff-member-of-the-cohorts-own-nextcloud-group-can-read-it
	 */
	public function testANonStaffMemberOfTheCohortsOwnGroupReadsIt(): void {
		$authorization = self::shippedAuthorization(slug: 'cohort');
		$cohort = ['id' => 'coh-7a', 'name' => '7A', 'ncGroupId' => 'cohort-7a-2026', 'tenant_id' => 'school'];

		self::assertTrue($this->canRead(authorization: $authorization, object: $cohort, userId: 'lrn-12', groups: ['learners', 'cohort-7a-2026'], owner: null));
		self::assertFalse($this->canRead(authorization: $authorization, object: $cohort, userId: 'lrn-31', groups: ['learners', 'cohort-7b-2026'], owner: null), 'A learner of another group is refused.');
		self::assertTrue($this->canRead(authorization: $authorization, object: $cohort, userId: 'docent-03', groups: ['instructors'], owner: null), 'Staff reads every cohort.');
	}//end testANonStaffMemberOfTheCohortsOwnGroupReadsIt()

	/**
	 * One learner-only actor: she reads a published course (the catalogue
	 * entry for every signed-in user) and is refused another learner's grade
	 * entry, both its read and its create. The register grants `learners` no
	 * group entry on either schema; the course reaches her through the
	 * published-catalogue entry, her own grades through the learnerId entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-groups/spec.md#scenario-a-learner-reads-the-catalogue-and-is-refused-another-learners-own-record-both-halves-on-the-same-actor
	 * @spec openspec/specs/rbac-groups/spec.md#scenario-a-learner-reads-the-catalogue-and-is-refused-another-learners-own-record--both-halves-on-the-same-actor
	 */
	public function testALearnerReadsTheCatalogueAndIsRefusedAnotherLearnersRecord(): void {
		$course = ['id' => 'c-1', 'title' => 'Rekenen 1', 'lifecycle' => 'published', 'tenant_id' => 'school'];
		$grade  = ['id' => 'ge-9', 'learnerId' => 'learner-a', 'value' => 6.5, 'lifecycle' => 'published', 'tenant_id' => 'school'];
		$gradeAuthorization = self::shippedAuthorization(slug: 'grade-entry');
		$learner = ['learners'];

		self::assertTrue($this->canRead(authorization: self::shippedAuthorization(slug: 'course'), object: $course, userId: 'learner-b', groups: $learner, owner: 'docent-03'), 'The catalogue reads.');
		self::assertFalse($this->canRead(authorization: $gradeAuthorization, object: $grade, userId: 'learner-b', groups: $learner, owner: 'docent-03'), 'Another learner\'s grade does not.');
		self::assertFalse($this->canRead(authorization: ['read' => $gradeAuthorization['create']], object: $grade, userId: 'learner-b', groups: $learner, owner: null), 'Nor may she create one.');
	}//end testALearnerReadsTheCatalogueAndIsRefusedAnotherLearnersRecord()
}//end class
