<?php

/**
 * Learniq Catalogue Sign-up Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A learner signs up for a course or a whole programme from the catalogue,
 * or withdraws their own sign-up (enrolment-catalogue-self-signup). The rules
 * are checked here before anything is written, and every write is for the
 * caller only:
 *
 * - sign up: the course (or programme) is `published` and its `selfEnrolment`
 *   is `open` or `on-request`; the learner has no pending or active enrolment
 *   for the course. One Enrolment is created with `source: self`, `active` at
 *   once for an open course and `pending` for one on request (created in its
 *   state, so no `activate` transition fires and the mandatory-course message
 *   is never sent for a chosen course). EnrolmentPrerequisiteListener still
 *   runs on the create and its refusal is returned in its own words.
 * - programme: one enrolment per course of the programme the learner is not
 *   already on, each with `programmeId` and `mandatory` from the programme's
 *   default for that part (ProgrammeRequirements); a course the prerequisite check
 *   refuses is reported, the others are created.
 * - withdraw: the enrolment is the learner's own, `source: self`, `pending`
 *   or `active`, and has no progress.
 *
 * The object API does not let a learner create or update enrolments, or they
 * could enrol someone else; so the writes skip that check, after these rules,
 * and run inside `ObjectService::runAs()` for the learner so the audit trail
 * names them (the receiver pattern of learniq #1096 and #1142, for the app and
 * the portal alike).
 *
 * @category Service
 * @package  OCA\Learniq\Service\Catalogue
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-from-the-catalogue
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Catalogue;

use OCA\Learniq\Kernel\Contracts\CatalogueSignUpServiceInterface;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCA\Learniq\Service\Programme\ProgrammeRequirements;
use OCA\Learniq\Support\SystemRowRead;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use Throwable;

/**
 * Sign-up and withdraw on the learner's own behalf.
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-from-the-catalogue
 */
class CatalogueSignUpService implements CatalogueSignUpServiceInterface {
	private const REGISTER = 'learniq';
	private const ENROLMENT = 'enrolment';

	/**
	 * Constructor.
	 *
	 * @param ObjectService         $objects      OpenRegister object access.
	 * @param CatalogueReader       $reader       The learner's enrolments per course.
	 * @param ProgrammeRequirements $requirements Which programme parts are mandatory.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objects,
		private readonly CatalogueReader $reader,
		private readonly ProgrammeRequirements $requirements,
	) {
	}//end __construct()

	/**
	 * The catalogue for the learner.
	 *
	 * @param PortalLearner $learner The learner.
	 * @param string        $search  Free text, '' for all.
	 *
	 * @return PortalOutcome 200 `{courses, programmes}`.
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-from-the-catalogue
	 */
	#[\Override]
	public function catalogue(PortalLearner $learner, string $search): PortalOutcome {
		return new PortalOutcome(status: Http::STATUS_OK, body: $this->reader->entries(userId: $learner->ncUserId, search: $search));
	}//end catalogue()

	/**
	 * Sign the learner up for one course.
	 *
	 * @param PortalLearner $learner  The learner (in the app: the session user and their profile).
	 * @param string        $courseId The course uuid.
	 *
	 * @return PortalOutcome 200 `{enrolmentId, lifecycle}`, or 404 / 409 / 422 with a reason.
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-learner-signs-up-for-an-open-course
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-prerequisite-blocks-a-sign-up
	 */
	#[\Override]
	public function signUpCourse(PortalLearner $learner, string $courseId): PortalOutcome {
		$course = $this->openEntry(schema: 'course', id: $courseId);
		if ($course instanceof PortalOutcome) {
			return $course;
		}

		$mine = $this->reader->enrolmentsByCourse(userId: $learner->ncUserId);
		if (in_array(($mine[$courseId]['lifecycle'] ?? ''), CatalogueReader::LIVE_STATES, true) === true) {
			return new PortalOutcome(status: Http::STATUS_CONFLICT, body: ['error' => 'already_signed_up'], reason: 'already-signed-up');
		}

		return $this->create(
			learner: $learner,
			target: [
				'courseId' => $courseId,
				'mode' => (string)$course['selfEnrolment'],
				'programmeId' => null,
				'mandatory' => false,
				'tenantId' => (string)($course['tenant_id'] ?? ''),
			]
		);
	}//end signUpCourse()

	/**
	 * Sign the learner up for every course of a programme they are not on yet.
	 *
	 * @param PortalLearner $learner     The learner.
	 * @param string        $programmeId The programme uuid.
	 *
	 * @return PortalOutcome 200 `{created: [...], refused: [...]}`, or 404 / 422.
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-learner-signs-up-for-a-track
	 */
	#[\Override]
	public function signUpProgramme(PortalLearner $learner, string $programmeId): PortalOutcome {
		$programme = $this->openEntry(schema: 'programme', id: $programmeId);
		if ($programme instanceof PortalOutcome) {
			return $programme;
		}

		$enrolment = new ProgrammeEnrolment(programme: $programme, programmeId: $programmeId);
		return new PortalOutcome(status: Http::STATUS_OK, body: $this->enrolEachCourse(learner: $learner, enrolment: $enrolment));
	}//end signUpProgramme()

	/**
	 * Enrol the learner in each course of the programme they are not on yet, in order.
	 *
	 * @param PortalLearner      $learner   The learner.
	 * @param ProgrammeEnrolment $enrolment The programme and its requested id.
	 *
	 * @return array{created: array<int, mixed>, refused: array<int, array{courseId: string, message: string}>}
	 */
	private function enrolEachCourse(PortalLearner $learner, ProgrammeEnrolment $enrolment): array {
		$created = [];
		$refused = [];
		foreach ($this->pendingCourseIds(enrolment: $enrolment, userId: $learner->ncUserId) as $courseId) {
			$outcome = $this->create(learner: $learner, target: $this->programmeTarget(enrolment: $enrolment, courseId: $courseId));
			if ($outcome->status === Http::STATUS_OK) {
				$created[] = $outcome->body;
				continue;
			}

			$refused[] = ['courseId' => $courseId, 'message' => (string)($outcome->body['message'] ?? '')];
		}

		return ['created' => $created, 'refused' => $refused];
	}//end enrolEachCourse()

	/**
	 * The programme's distinct course ids the learner holds no live enrolment for.
	 *
	 * @param ProgrammeEnrolment $enrolment The programme and its requested id.
	 * @param string             $userId    The learner's Nextcloud user id.
	 *
	 * @return array<int, string>
	 */
	private function pendingCourseIds(ProgrammeEnrolment $enrolment, string $userId): array {
		$mine = $this->reader->enrolmentsByCourse(userId: $userId);
		$pending = [];
		foreach (array_unique(array_map('strval', (array)($enrolment->programme['courseIds'] ?? []))) as $courseId) {
			if ($courseId === '' || in_array(($mine[$courseId]['lifecycle'] ?? ''), CatalogueReader::LIVE_STATES, true) === true) {
				continue;
			}

			$pending[] = $courseId;
		}

		return $pending;
	}//end pendingCourseIds()

	/**
	 * The enrolment target for one course of the programme.
	 *
	 * @param ProgrammeEnrolment $enrolment The programme and its requested id.
	 * @param string             $courseId  The course uuid.
	 *
	 * @return array<string, mixed>
	 */
	private function programmeTarget(ProgrammeEnrolment $enrolment, string $courseId): array {
		return [
			'courseId' => $courseId,
			'mode' => (string)$enrolment->programme['selfEnrolment'],
			'programmeId' => $enrolment->programmeId,
			'mandatory' => $this->requirements->mandatoryFor(programme: $enrolment->programme, courseId: $courseId),
			'tenantId' => (string)($enrolment->programme['tenant_id'] ?? ''),
		];
	}//end programmeTarget()

	/**
	 * Withdraw the learner's own sign-up.
	 *
	 * @param PortalLearner $learner     The learner.
	 * @param string        $enrolmentId The enrolment uuid.
	 *
	 * @return PortalOutcome 200 `{enrolmentId, lifecycle}`, or 404 / 422.
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-learner-changes-their-mind
	 */
	#[\Override]
	public function withdraw(PortalLearner $learner, string $enrolmentId): PortalOutcome {
		$enrolment = $this->read(schema: self::ENROLMENT, id: $enrolmentId);
		if ($enrolment === null || ($enrolment['learnerId'] ?? '') !== $learner->ncUserId) {
			return new PortalOutcome(status: Http::STATUS_NOT_FOUND, body: ['error' => 'not_found'], reason: 'not-found');
		}

		if ($this->isWithdrawable(enrolment: $enrolment) === false) {
			return new PortalOutcome(status: Http::STATUS_UNPROCESSABLE_ENTITY, body: ['error' => 'not_withdrawable'], reason: 'not-withdrawable');
		}

		$row = $enrolment;
		unset($row['@self']);
		$row['lifecycle'] = 'withdrawn';
		$this->objects->runAs(
			user: $learner->user,
			operation: fn () => $this->objects->saveObject(
				object: $row,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::ENROLMENT), uuid: $enrolmentId),
				_rbac: false
			)
		);

		return new PortalOutcome(status: Http::STATUS_OK, body: ['enrolmentId' => $enrolmentId, 'lifecycle' => 'withdrawn']);
	}//end withdraw()

	/**
	 * Withdraw every live enrolment the caller made through a programme sign-up.
	 * Nothing is withdrawn unless every one of them may be.
	 *
	 * @param PortalLearner $learner     The caller.
	 * @param string        $programmeId The programme uuid.
	 *
	 * @return PortalOutcome 200 with the withdrawn ids, 404 when there is none, 422 when one may not be.
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-learner-changes-their-mind
	 */
	#[\Override]
	public function withdrawProgramme(PortalLearner $learner, string $programmeId): PortalOutcome {
		$ids = $this->reader->programmeEnrolmentIds(userId: $learner->ncUserId, programmeId: $programmeId);
		if ($ids === []) {
			return new PortalOutcome(status: Http::STATUS_NOT_FOUND, body: ['error' => 'not_found'], reason: 'not-found');
		}

		if ($this->allWithdrawable(ids: $ids) === false) {
			return new PortalOutcome(status: Http::STATUS_UNPROCESSABLE_ENTITY, body: ['error' => 'not_withdrawable'], reason: 'not-withdrawable');
		}

		foreach ($ids as $id) {
			$this->withdraw(learner: $learner, enrolmentId: $id);
		}

		return new PortalOutcome(status: Http::STATUS_OK, body: ['programmeId' => $programmeId, 'withdrawn' => $ids, 'lifecycle' => 'withdrawn']);
	}//end withdrawProgramme()

	/**
	 * Whether every one of these enrolments exists and may be withdrawn.
	 *
	 * @param array<int, string> $ids The enrolment uuids.
	 *
	 * @return bool
	 */
	private function allWithdrawable(array $ids): bool {
		foreach ($ids as $id) {
			$enrolment = $this->read(schema: self::ENROLMENT, id: $id);
			if ($enrolment === null || $this->isWithdrawable(enrolment: $enrolment) === false) {
				return false;
			}
		}

		return true;
	}//end allWithdrawable()

	/**
	 * Whether an enrolment is the learner's own live self sign-up with no progress.
	 *
	 * @param array<string, mixed> $enrolment The enrolment row.
	 *
	 * @return bool
	 */
	private function isWithdrawable(array $enrolment): bool {
		return ($enrolment['source'] ?? '') === 'self'
			&& in_array(($enrolment['lifecycle'] ?? ''), CatalogueReader::LIVE_STATES, true) === true
			&& (float)($enrolment['progressPercent'] ?? 0) <= 0.0;
	}//end isWithdrawable()

	/**
	 * Whether the enrolment exists and is the learner's own: the per-object
	 * predicate the controllers call before a withdraw.
	 *
	 * @param PortalLearner $learner     The learner.
	 * @param string        $enrolmentId The enrolment uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-withdraws-their-own-sign-up
	 */
	#[\Override]
	public function requireOwnEnrolment(PortalLearner $learner, string $enrolmentId): bool {
		$enrolment = $this->read(schema: self::ENROLMENT, id: $enrolmentId);

		return $enrolment !== null && ($enrolment['learnerId'] ?? '') === $learner->ncUserId;
	}//end requireOwnEnrolment()

	/**
	 * Whether a course or programme is published and open to learners for
	 * sign-up: the per-object predicate the controllers call before a
	 * sign-up. A closed or unpublished one is not the learner's to touch.
	 *
	 * @param string $schema `course` or `programme`.
	 * @param string $id     The uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-a-course-or-programme-says-whether-learners-may-sign-up
	 */
	#[\Override]
	public function requireOpenForSignUp(string $schema, string $id): bool {
		return is_array($this->openEntry(schema: $schema, id: $id)) === true;
	}//end requireOpenForSignUp()

	/**
	 * Create one self enrolment, active for `open`, pending for `on-request`.
	 *
	 * The target names the course uuid, the mode (`open` or `on-request`), the
	 * programme it came from (null for a single course), the part's default
	 * from the programme (false for a single course) and the tenant of the
	 * course or programme.
	 *
	 * @param PortalLearner                                                                                    $learner The learner.
	 * @param array{courseId: string, mode: string, programmeId: ?string, mandatory: bool, tenantId: string} $target  What to enrol in.
	 *
	 * @return PortalOutcome
	 */
	private function create(PortalLearner $learner, array $target): PortalOutcome {
		$enrolment = $this->enrolmentRow(learner: $learner, target: $target);

		try {
			$saved = $this->objects->runAs(
				user: $learner->user,
				operation: fn () => $this->objects->saveObject(
					object: $enrolment,
					options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::ENROLMENT)),
					_rbac: false
				)
			);
		} catch (Throwable $exception) {
			$message = $this->vetoMessage(exception: $exception);
			if ($message === null) {
				throw $exception;
			}

			return new PortalOutcome(status: Http::STATUS_UNPROCESSABLE_ENTITY, body: ['error' => 'prerequisite_missing', 'message' => $message]);
		}

		return new PortalOutcome(
			status: Http::STATUS_OK,
			body: ['enrolmentId' => $this->savedUuid(saved: $saved), 'courseId' => $target['courseId'], 'lifecycle' => $enrolment['lifecycle']]
		);
	}//end create()

	/**
	 * The self enrolment to save: active for `open`, pending for `on-request`,
	 * in the tenant of the course or programme, else the learner's own.
	 *
	 * @param PortalLearner                                                                                    $learner The learner.
	 * @param array{courseId: string, mode: string, programmeId: ?string, mandatory: bool, tenantId: string} $target  What to enrol in.
	 *
	 * @return array<string, mixed> The enrolment, without the fields that have no value.
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-a-course-or-programme-says-whether-learners-may-sign-up
	 */
	private function enrolmentRow(PortalLearner $learner, array $target): array {
		$profile = $this->read(schema: 'learner-profile', id: $learner->profileRef);
		$row = $this->targetFields(target: $target, learner: $learner) + [
			'learnerId' => $learner->ncUserId,
			'learnerRef' => $profile['id'] ?? null,
			'source' => 'self',
			'managerId' => $profile['managerId'] ?? null,
			'requestedAt' => date(DATE_ATOM),
		];

		return array_filter($row, static fn (mixed $value): bool => $value !== null);
	}//end enrolmentRow()

	/**
	 * The enrolment fields that come from what is enrolled in: the course and
	 * programme, whether it is mandatory, the lifecycle its sign-up mode gives
	 * and the tenant (the target's, else the learner's own).
	 *
	 * @param array{courseId: string, mode: string, programmeId: ?string, mandatory: bool, tenantId: string} $target  What to enrol in.
	 * @param PortalLearner                                                                                    $learner The learner.
	 *
	 * @return array<string, mixed>
	 */
	private function targetFields(array $target, PortalLearner $learner): array {
		$tenantId = $target['tenantId'];
		if ($tenantId === '') {
			$tenantId = $learner->tenantId;
		}

		return [
			'courseId' => $target['courseId'],
			'programmeId' => $target['programmeId'],
			'mandatory' => $target['mandatory'],
			'lifecycle' => match ($target['mode']) { 'open' => 'active', default => 'pending' },
			'tenant_id' => $tenantId,
		];
	}//end targetFields()

	/**
	 * The uuid of the saved enrolment, or '' when the save returned no entity.
	 *
	 * @param mixed $saved What saveObject() returned.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-a-course-or-programme-says-whether-learners-may-sign-up
	 */
	private function savedUuid(mixed $saved): string {
		if (is_object($saved) === true && method_exists($saved, 'getUuid') === true) {
			return (string)$saved->getUuid();
		}

		return '';
	}//end savedUuid()

	/**
	 * A published course or programme open for sign-up, or the refusal.
	 *
	 * @param string $schema `course` or `programme`.
	 * @param string $id     The uuid.
	 *
	 * @return array<string, mixed>|PortalOutcome
	 */
	private function openEntry(string $schema, string $id): array|PortalOutcome {
		$row = $this->read(schema: $schema, id: $id);
		if ($row === null || ($row['lifecycle'] ?? '') !== 'published') {
			return new PortalOutcome(status: Http::STATUS_NOT_FOUND, body: ['error' => 'not_found'], reason: 'not-found');
		}

		if (in_array(($row['selfEnrolment'] ?? 'closed'), CatalogueReader::OPEN_VALUES, true) === false) {
			return new PortalOutcome(status: Http::STATUS_UNPROCESSABLE_ENTITY, body: ['error' => 'closed'], reason: 'closed');
		}

		return $row;
	}//end openEntry()

	/**
	 * The listener's message when an exception is a create veto (OpenRegister's
	 * HookStoppedException carrying `errors.message`), else null.
	 *
	 * @param Throwable $exception The exception from the create.
	 *
	 * @return string|null
	 */
	private function vetoMessage(Throwable $exception): ?string {
		if (method_exists($exception, 'getErrors') === false) {
			return null;
		}

		$errors = $exception->getErrors();
		if (is_array($errors) === false || is_string($errors['message'] ?? null) === false) {
			return null;
		}

		return $errors['message'];
	}//end vetoMessage()

	/**
	 * One learniq object by uuid as an array, or null.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function read(string $schema, string $id): ?array {
		return (new SystemRowRead(objects: $this->objects))->byId(schema: $schema, id: $id);
	}//end read()
}//end class
