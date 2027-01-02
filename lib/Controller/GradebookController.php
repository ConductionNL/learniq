<?php

/**
 * Learniq Gradebook Controller
 *
 * The gradebook of one cohort and plan as rows, columns and cells, and the save
 * of one typed mark as a concept GradeEntry. Every read and write runs with the
 * caller's own OpenRegister rights.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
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
 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\GradebookEntryBody;
use OCA\Learniq\Service\GradebookMatrix;
use OCA\Learniq\Support\FindOrNull;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * The gradebook page's data and its one write.
 *
 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
 */
class GradebookController extends Controller {
	use FindOrNull;

	private const REGISTER = 'learniq';
	private const ENTRY_LIMIT = 2000;

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request     The request.
	 * @param IUserSession      $userSession The signed-in user.
	 * @param IUserManager      $users       Learner display names.
	 * @param ObjectService     $objects     OpenRegister object access.
	 * @param GradebookMatrix   $matrix      Rows, columns and cells.
	 * @param GradebookEntryBody $entryBody  The GradeEntry body of a typed mark.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IUserManager $users,
		private readonly ObjectService $objects,
		private readonly GradebookMatrix $matrix,
		private readonly GradebookEntryBody $entryBody,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The rows, columns and cells of one cohort and plan.
	 *
	 * @param string $cohortId The cohort's uuid.
	 * @param string $planId   The curriculum plan's uuid.
	 *
	 * @return JSONResponse 200 with the matrix, or 401 / 404.
	 *
	 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
	 */
	#[NoAdminRequired]
	public function cells(string $cohortId, string $planId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'unauthorized'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$cohort = $this->read(schema: 'cohort', id: $cohortId);
		$plan = $this->read(schema: 'curriculum-plan', id: $planId);
		if ($cohort === null || $plan === null) {
			return new JSONResponse(data: ['error' => 'not_found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$learnerIds = array_values(array_filter(($cohort['learnerIds'] ?? []), 'is_string'));
		$names = [];
		foreach ($learnerIds as $learnerId) {
			$names[$learnerId] = (string)($this->users->getDisplayName(uid: $learnerId) ?? '');
		}

		return new JSONResponse(
			data: $this->matrix->build(
				learnerIds: $learnerIds,
				components: array_values(array_filter(($plan['components'] ?? []), 'is_array')),
				entries: $this->entries(cohortId: $cohortId, planId: $planId),
				names: $names,
			)
		);
	}//end cells()

	/**
	 * Save one typed mark as a concept GradeEntry; a published mark is refused.
	 * Body: `row` (learner id), `column` (component id), `value` (the mark).
	 *
	 * @param string $cohortId The cohort's uuid.
	 * @param string $planId   The curriculum plan's uuid.
	 *
	 * @return JSONResponse 200 with the saved entry, or 401 / 404 / 409 / 422.
	 *
	 * @spec openspec/changes/declarative-pages-mixed-gradebook-view/specs/grading/spec.md
	 */
	#[NoAdminRequired]
	public function save(string $cohortId, string $planId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'unauthorized'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		$cohort = $this->read(schema: 'cohort', id: $cohortId);
		$plan = $this->read(schema: 'curriculum-plan', id: $planId);
		if ($cohort === null || $plan === null) {
			return new JSONResponse(data: ['error' => 'not_found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$learnerId = (string)$this->request->getParam('row', '');
		$component = $this->entryBody->component(plan: $plan, componentId: (string)$this->request->getParam('column', ''));
		$mark = $this->entryBody->parseMark(raw: $this->request->getParam('value', ''));
		if ($mark === null || $component === null || in_array($learnerId, ($cohort['learnerIds'] ?? []), true) === false) {
			return new JSONResponse(data: ['error' => 'invalid_mark'], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$entries = $this->entries(cohortId: $cohortId, planId: $planId);
		$existing = $this->existing(entries: $entries, learnerId: $learnerId, componentId: (string)$component['componentId']);
		if ($existing !== null && ($existing['lifecycle'] ?? '') === 'published') {
			return new JSONResponse(data: ['error' => 'published'], statusCode: Http::STATUS_CONFLICT);
		}

		$body = $this->entryBody->build(
			plan: $plan,
			component: $component,
			cohortId: $cohortId,
			learnerId: $learnerId,
			value: $mark,
			grader: $user->getUID(),
			gradedAt: (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
		);
		$uuid = null;
		if ($existing !== null) {
			$uuid = (string)$existing['id'];
		}

		$saved = $this->objects->saveObject(
			object: $body,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: 'grade-entry'),
				uuid: $uuid
			),
			_rbac: true
		);

		return new JSONResponse(data: (array)$saved->jsonSerialize());
	}//end save()

	/**
	 * One learniq object as an array with its id, read with the caller's rights.
	 *
	 * @param string $schema Schema slug.
	 * @param string $id     The object's uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function read(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		$find = fn () => $this->objects->find(
			id: $id,
			options: new ObjectFindOptions(register: self::REGISTER, schema: $schema, render: false),
			_rbac: true
		);
		return $this->findRowWithIdOrNull(find: $find, id: $id);
	}//end read()

	/**
	 * The grade entries of one cohort and plan, with their ids.
	 *
	 * @param string $cohortId The cohort's uuid.
	 * @param string $planId   The curriculum plan's uuid.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function entries(string $cohortId, string $planId): array {
		$rows = $this->objects->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => 'grade-entry', 'curriculumPlanId' => $planId, 'cohortId' => $cohortId],
				'limit' => self::ENTRY_LIMIT,
			],
			_rbac: true
		);

		$entries = [];
		foreach ($rows as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$row['id'] = (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
				$entries[] = $row;
			}
		}

		return $entries;
	}//end entries()

	/**
	 * The live entry of a learner and component, or null.
	 *
	 * @param list<array<string, mixed>> $entries     The grade entries.
	 * @param string                     $learnerId   The learner.
	 * @param string                     $componentId The component.
	 *
	 * @return array<string, mixed>|null
	 */
	private function existing(array $entries, string $learnerId, string $componentId): ?array {
		$found = null;
		foreach ($entries as $entry) {
			$superseded = in_array(($entry['lifecycle'] ?? ''), ['invalidated', 'revised'], true);
			if ($superseded === false && ($entry['learnerId'] ?? '') === $learnerId && ($entry['componentId'] ?? '') === $componentId) {
				$found = $entry;
			}
		}

		return $found;
	}//end existing()
}//end class
