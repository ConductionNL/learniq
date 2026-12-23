<?php

/**
 * Learniq ReadableCopies
 *
 * Derives the readable copies a portal shows instead of a uuid: the course
 * name on a grade, the group name on an enrolment, and the portfolio title and
 * learner name on a portfolio share, and the teacher's display name on a
 * teacher availability. The portal joins one hop at most and
 * never reads a course, a cohort or a learner profile for these readers, so
 * the server writes the names on the row itself (site-guardian-portal-design,
 * site-external-assessor-portal-design); the course name on a homework
 * assignment too, for the pupil's overview. A Nextcloud user is no register
 * object a list can resolve, so the teacher's name is written on the
 * availability too (teacher-availability-reads-words).
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-a-grade-names-its-subject-and-its-weight
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\ReadableCopiesInterface;
use OCA\Learniq\Support\ObjectRow;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUserManager;

/**
 * Names the objects a row points at, for the schemas that carry a readable copy.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-a-grade-names-its-subject-and-its-weight
 */
class ReadableCopies implements ReadableCopiesInterface {

	private const REGISTER = 'learniq';

	/**
	 * The copies each schema carries, empty when nothing is known.
	 *
	 * @var array<string, array<string, null>>
	 */
	private const EMPTY = [
		// The test's own name beside the mark ("SO hoofdstuk 1"), from the curriculum plan (vaartveld/Detail).
		'grade-entry'     => ['courseName' => null, 'componentLabel' => null],
		// The subject a final grade is for, on the pupil's subject page (vaartveld/Detail),
		// with who teaches it her, for "Stuur {teacherName} een bericht".
		'final-grade'     => ['courseName' => null, 'teacherName' => null, 'teacherRef' => null],
		// The subject above a homework row on the pupil's overview (vaartveld/MyOverview).
		'assignment'      => ['courseName' => null],
		// What a hand-in is for, on the pupil's list of her hand-ins (vaartveld/HandIn).
		'submission'      => ['assignmentTitle' => null, 'courseName' => null],
		// The employer's portal reads a participant's name, course and company on the row (employer-portal-audience).
		'enrolment'       => ['cohortName' => null, 'learnerName' => null, 'courseName' => null, 'organisationRef' => null],
		// The wholePortfolioId copy: the portfolio a share opens whole, for the assessor portal's second join (site-external-assessor-portal-design T3).
		'portfolio-share' => ['portfolioTitle' => null, 'learnerName' => null, 'wholePortfolioId' => null],
		// The assessor's exam list reads time, candidate and exam off the row (practical-exam-assessment);
		// his day also reads when the sitting ends and its room.
		'exam-assessor-assignment' => [
			'learnerName'     => null,
			'sittingStartsAt' => null,
			'examTitle'       => null,
			'sittingEndsAt'   => null,
			'sittingRoom'     => null,
		],
		'teacher-availability' => ['teacherName' => null],
		// The line under a child's name in the guardian's menu (school-portals-use-the-new-blocks).
		// With the group's teacher for the child page's "Bericht aan {teacherName}" (wilgenboom/Detail).
		'learner-profile' => ['groupLabel' => null, 'fullName' => null, 'teacherName' => null, 'teacherRef' => null],
		// The certificate lists of the employer's and the participant's portal (portal-certificates).
		'credential'      => ['learnerName' => null, 'courseName' => null, 'organisationRef' => null, 'validUntilLabel' => null, 'renewalLine' => null],
		// Whose week it is and which days, for the workplace trainer (trainer-reads-whose-week-it-is).
		'bpv-hour-week'   => ['learnerName' => null, 'weekLabel' => null],
	];

	/**
	 * The schemas named by their course: a homework assignment and a final grade.
	 *
	 * @var array<int, string>
	 */
	private const COURSE_NAMED = ['assignment', 'final-grade'];

	/**
	 * Turns one OpenRegister result into a plain array.
	 *
	 * @var ObjectRow
	 */
	private readonly ObjectRow $objectRow;

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService Reads the named objects.
	 * @param IUserManager  $users         Names a Nextcloud user.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly IUserManager $users,
	) {
		$this->objectRow = new ObjectRow();
	}//end __construct()

	/**
	 * Whether a schema carries readable copies.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-a-grade-names-its-subject-and-its-weight
	 */
	#[\Override]
	public function covers(string $slug): bool {
		return array_key_exists($slug, self::EMPTY);
	}//end covers()

	/**
	 * The copy field names of a schema.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-a-grade-names-its-subject-and-its-weight
	 */
	#[\Override]
	public function fields(string $slug): array {
		return array_keys((self::EMPTY[$slug] ?? []));
	}//end fields()

	/**
	 * The readable copies for one row of a covered schema.
	 *
	 * A pointer that is empty or names nothing gives null for its copy.
	 *
	 * @param string               $slug The schema slug.
	 * @param array<string, mixed> $row  The row as it will be stored.
	 *
	 * @return array<string, string|null>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-a-grade-names-its-subject-and-its-weight
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-the-child-switcher-shows-the-childs-group
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-a-share-names-its-candidate-and-portfolio
	 * @spec openspec/changes/teacher-availability-reads-words/specs/parent-conferences/spec.md#requirement-the-teacher-availability-list-reads-words
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-menu-lists-each-child-with-its-group-and-teacher
	 * @spec openspec/specs/bpv/spec.md#requirement-the-trainer-reads-whose-week-it-is
	 */
	#[\Override]
	public function derive(string $slug, array $row): array {
		if ($slug === 'grade-entry') {
			return [
				'courseName' => $this->nameOf(schema: 'course', id: $row['courseId'] ?? null, field: 'name'),
				'componentLabel' => (new SubjectStandingReader(objectService: $this->objectService))->componentLabel(
					planId: ($row['curriculumPlanId'] ?? null),
					componentId: ($row['componentId'] ?? null)
				),
			];
		}

		if (in_array($slug, self::COURSE_NAMED, true) === true) {
			// A final grade also names who teaches the pupil the subject.
			return array_merge(
				['courseName' => $this->nameOf(schema: 'course', id: $row['courseId'] ?? null, field: 'name')],
				(new SubjectTeacher(objectService: $this->objectService, users: $this->users))->copies(slug: $slug, row: $row)
			);
		}

		if ($slug === 'enrolment') {
			return array_merge(
				['cohortName' => $this->nameOf(schema: 'cohort', id: $row['cohortId'] ?? null, field: 'name')],
				$this->participantCopies(row: $row)
			);
		}

		if ($slug === 'portfolio-share') {
			return array_merge(
				$this->shareCopies(portfolioId: $row['portfolioId'] ?? null),
				['wholePortfolioId' => self::wholePortfolioOf(share: $row)]
			);
		}

		if ($slug === 'exam-assessor-assignment') {
			return $this->assignmentCopies(row: $row);
		}

		return $this->otherCopies(slug: $slug, row: $row);
	}//end derive()

	/**
	 * The copies of the schemas derive() does not handle itself; split off so
	 * neither method grows past phpmd's NPath threshold.
	 *
	 * @param string               $slug The schema slug.
	 * @param array<string, mixed> $row  The row as it will be stored.
	 *
	 * @return array<string, string|null>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-certificate-names-its-holder-its-course-and-its-renewal
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-menu-lists-each-child-with-its-group-and-teacher
	 * @spec openspec/specs/bpv/spec.md#requirement-the-trainer-reads-whose-week-it-is
	 */
	private function otherCopies(string $slug, array $row): array {
		if ($slug === 'submission') {
			return $this->submissionCopies(assignmentId: ($row['assignmentId'] ?? null));
		}

		if ($slug === 'teacher-availability') {
			return ['teacherName' => $this->userName(uid: $row['teacherId'] ?? null)];
		}

		if ($slug === 'credential') {
			return $this->credentialCopies(row: $row);
		}

		if ($slug === 'bpv-hour-week') {
			return $this->hourWeekCopies(row: $row);
		}

		if ($slug === 'learner-profile') {
			return $this->learnerProfileCopies(row: $row);
		}

		return [];
	}//end otherCopies()

	/**
	 * The copies of a credential: its holder, course and renewal.
	 *
	 * @param array<string, mixed> $row The credential as it will be stored.
	 *
	 * @return array<string, string|null>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-certificate-names-its-holder-its-course-and-its-renewal
	 */
	private function credentialCopies(array $row): array {
		$copies = new CertificateCopies(
			rows: fn (string $schema, mixed $id): ?array => $this->read(schema: $schema, id: $id),
			sessions: fn (string $cohortId): array => $this->sessionsOf(cohortId: $cohortId)
		);

		return $copies->derive(credential: $row);
	}//end credentialCopies()

	/**
	 * The copies of a BPV hour week.
	 *
	 * @param array<string, mixed> $row The hour week as it will be stored.
	 *
	 * @return array<string, string|null>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/bpv/spec.md#requirement-the-trainer-reads-whose-week-it-is
	 */
	private function hourWeekCopies(array $row): array {
		$copies = new HourWeekCopies(
			rows: fn (string $schema, mixed $id): ?array => $this->read(schema: $schema, id: $id),
			names: fn (?array $profile): ?string => $this->personName(profile: $profile)
		);

		return $copies->derive(week: $row);
	}//end hourWeekCopies()

	/**
	 * The copies of a learner profile: its group, full name and teacher.
	 *
	 * @param array<string, mixed> $row The profile as it will be stored.
	 *
	 * @return array<string, string|null>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-menu-lists-each-child-with-its-group-and-teacher
	 */
	private function learnerProfileCopies(array $row): array {
		$group = new LearnerGroupLabel(objectService: $this->objectService, users: $this->users);

		return array_merge(
			['groupLabel' => $group->derive(profile: $row), 'fullName' => $this->personName(profile: $row)],
			$group->teacher(profile: $row)
		);
	}//end learnerProfileCopies()

	/**
	 * The participant's name, the course's name and the participant's employer, for an enrolment.
	 *
	 * @param array<string, mixed> $row The enrolment as it will be stored.
	 *
	 * @return array{learnerName: string|null, courseName: string|null, organisationRef: string|null}
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-reads-only-her-own-companys-people-and-bookings
	 */
	private function participantCopies(array $row): array {
		$learner = $this->read(schema: 'learner-profile', id: $row['learnerRef'] ?? null);
		$organisation = null;
		$name = null;
		if ($learner !== null) {
			$organisation = $this->orNull(value: $this->text(value: $learner['organisationRef'] ?? null));
			$name = $this->personName(profile: $learner);
		}

		return [
			'learnerName'     => $name,
			'courseName'      => $this->nameOf(schema: 'course', id: $row['courseId'] ?? null, field: 'name'),
			'organisationRef' => $organisation,
		];
	}//end participantCopies()

	/**
	 * The sessions of a cohort.
	 *
	 * @param string $cohortId The cohort.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function sessionsOf(string $cohortId): array {
		if ($cohortId === '') {
			return [];
		}

		$objects = $this->objectService->findAll(
			config: ['filters' => ['register' => self::REGISTER, 'schema' => 'session', 'cohortId' => $cohortId], 'limit' => 100],
			_rbac: false,
			_multitenancy: false
		);

		return array_map(fn (mixed $object): array => $this->toRow(object: $object), $objects);
	}//end sessionsOf()

	/**
	 * Given and family name as one line, or null.
	 *
	 * @param array<string, mixed>|null $profile A learner profile, or null when none was found.
	 *
	 * @return string|null
	 */
	private function personName(?array $profile): ?string {
		if ($profile === null) {
			return null;
		}

		return $this->orNull(value: trim($this->text(value: $profile['givenName'] ?? null) . ' ' . $this->text(value: $profile['familyName'] ?? null)));
	}//end personName()

	/**
	 * The portfolio a share opens as a whole, or null when it selects entries.
	 *
	 * A share without a selection (entryIds null or empty) opens the whole
	 * portfolio, as PortfolioShareGrantHandler reads it too. The copy lets a
	 * portal join on it without telling the two kinds apart by a condition.
	 *
	 * @param array<string, mixed> $share The share as written.
	 *
	 * @return string|null The portfolio UUID, or null.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-new-an-external-assessor-opens-the-shared-entries-and-only-those
	 */
	public static function wholePortfolioOf(array $share): ?string {
		return (new SharedPortfolioScope())->wholePortfolioOf(share: $share);
	}//end wholePortfolioOf()

	/**
	 * The portfolio title and the learner's name for a share.
	 *
	 * @param mixed $portfolioId The share's portfolio pointer.
	 *
	 * @return array{portfolioTitle: string|null, learnerName: string|null}
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function shareCopies(mixed $portfolioId): array {
		$portfolio = $this->read(schema: 'portfolio', id: $portfolioId);
		if ($portfolio === null) {
			return ['portfolioTitle' => null, 'learnerName' => null];
		}

		$name = $this->personName(profile: $this->read(schema: 'learner-profile', id: $portfolio['learnerRef'] ?? null));

		return [
			'portfolioTitle' => $this->orNull(value: trim($this->text(value: $portfolio['title'] ?? null))),
			'learnerName'    => $name,
		];
	}//end shareCopies()

	/**
	 * The title of the assignment a hand-in is for and its subject, for the
	 * pupil's list of her hand-ins (vaartveld/HandIn: "Nederlands" above
	 * "Leesverslag Het diner"). The subject is read from the assignment's
	 * course, not from its own copy, so a hand-in saved right after its
	 * assignment names it too.
	 *
	 * @param mixed $assignmentId The submission's assignment.
	 *
	 * @return array{assignmentTitle: string|null, courseName: string|null}
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-hand-in-names-its-assignment-and-subject
	 */
	private function submissionCopies(mixed $assignmentId): array {
		$assignment = $this->read(schema: 'assignment', id: $assignmentId);
		if ($assignment === null) {
			return ['assignmentTitle' => null, 'courseName' => null];
		}

		return [
			'assignmentTitle' => $this->orNull(value: trim($this->text(value: $assignment['title'] ?? null))),
			'courseName'      => $this->nameOf(schema: 'course', id: ($assignment['courseId'] ?? null), field: 'name'),
		];
	}//end submissionCopies()

	/**
	 * The candidate's name, the sitting's start, end and rooms and the exam's title, for an assessor assignment.
	 *
	 * @param array<string, mixed> $row The assignment as it will be stored.
	 *
	 * @return array<string, string|null> learnerName, sittingStartsAt, examTitle, sittingEndsAt and sittingRoom.
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/exam-board/spec.md#requirement-an-assessor-is-linked-to-an-exam-sitting-by-a-record
	 */
	private function assignmentCopies(array $row): array {
		$name = $this->personName(profile: $this->read(schema: 'learner-profile', id: $row['learnerRef'] ?? null));

		$sitting = $this->read(schema: 'exam-sitting', id: $row['examSittingId'] ?? null);
		if ($sitting === null) {
			return ['learnerName' => $name, 'sittingStartsAt' => null, 'examTitle' => null, 'sittingEndsAt' => null, 'sittingRoom' => null];
		}

		return [
			'learnerName'     => $name,
			'sittingStartsAt' => $this->orNull(value: trim($this->text(value: $sitting['startsAt'] ?? null))),
			'examTitle'       => $this->nameOf(schema: 'exam', id: $sitting['assessmentId'] ?? null, field: 'title'),
			'sittingEndsAt'   => $this->orNull(value: trim($this->text(value: $sitting['endsAt'] ?? null))),
			'sittingRoom'     => $this->roomNames(roomIds: $sitting['roomIds'] ?? null),
		];
	}//end assignmentCopies()

	/**
	 * The names of a sitting's rooms in the sitting's order, joined by a comma, or null.
	 *
	 * A room that cannot be read, or that has no name, is left out.
	 *
	 * @param mixed $roomIds The sitting's room pointers.
	 *
	 * @return string|null
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 *
	 * @spec openspec/specs/exam-board/spec.md#requirement-an-assessor-is-linked-to-an-exam-sitting-by-a-record
	 */
	private function roomNames(mixed $roomIds): ?string {
		if (is_array($roomIds) === false) {
			return null;
		}

		$names = [];
		foreach ($roomIds as $roomId) {
			$name = $this->nameOf(schema: 'room', id: $roomId, field: 'name');
			if ($name !== null) {
				$names[] = $name;
			}
		}

		return $this->orNull(value: implode(', ', $names));
	}//end roomNames()

	/**
	 * A Nextcloud user's display name, or null for an empty or unknown uid.
	 *
	 * @param mixed $uid The user id.
	 *
	 * @return string|null
	 */
	private function userName(mixed $uid): ?string {
		if (is_string($uid) === false || $uid === '') {
			return null;
		}

		return $this->orNull(value: trim((string)$this->users->getDisplayName($uid)));
	}//end userName()

	/**
	 * One text field of the object a pointer names, or null.
	 *
	 * @param string $schema The schema slug of the named object.
	 * @param mixed  $id     The pointer.
	 * @param string $field  The field to read.
	 *
	 * @return string|null
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function nameOf(string $schema, mixed $id, string $field): ?string {
		$object = $this->read(schema: $schema, id: $id);
		if ($object === null) {
			return null;
		}

		return $this->orNull(value: trim($this->text(value: $object[$field] ?? null)));
	}//end nameOf()

	/**
	 * The object with this uuid in a learniq schema, or null.
	 *
	 * @param string $schema The schema slug.
	 * @param mixed  $id     The uuid.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \Throwable When OpenRegister cannot be read.
	 */
	private function read(string $schema, mixed $id): ?array {
		if (is_string($id) === false || $id === '') {
			return null;
		}

		$objects = $this->objectService->findAll(
			config: [
				'filters' => [
					'register' => self::REGISTER,
					'schema'   => $schema,
				],
				'ids'     => [$id],
				'limit'   => 1,
			],
			_rbac: false,
			_multitenancy: false
		);

		foreach ($objects as $object) {
			$row = $this->toRow(object: $object);
			if (($row['id'] ?? ($row['uuid'] ?? null)) === $id) {
				return $row;
			}
		}

		return null;
	}//end read()

	/**
	 * An OpenRegister result as an array.
	 *
	 * @param mixed $object An array or a serialisable entity.
	 *
	 * @return array<string, mixed>
	 */
	private function toRow(mixed $object): array {
		return $this->objectRow->asArray(object: $object);
	}//end toRow()

	/**
	 * A string value, or '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return $value;
	}//end text()

	/**
	 * The text, or null when it is empty.
	 *
	 * @param string $value The text.
	 *
	 * @return string|null
	 */
	private function orNull(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end orNull()
}//end class
