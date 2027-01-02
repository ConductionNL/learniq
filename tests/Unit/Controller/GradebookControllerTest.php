<?php

/**
 * Learniq GradebookController tests
 *
 * Pins the gradebook cells and the save of one typed mark over a register-faithful store.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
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

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\GradebookController;
use OCA\Learniq\Service\GradebookEntryBody;
use OCA\Learniq\Service\GradebookMatrix;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The gradebook cells and the save of a typed mark.
 */
class GradebookControllerTest extends TestCase {

	/**
	 * The in-memory register.
	 *
	 * @var RegisterFaithfulStore
	 */
	private RegisterFaithfulStore $store;

	/**
	 * The controller for one caller and request body.
	 *
	 * @param string|null          $userId The caller, or null for no session.
	 * @param array<string, mixed> $params The request body.
	 *
	 * @return GradebookController
	 */
	private function controller(?string $userId, array $params = []): GradebookController {
		$this->store = new RegisterFaithfulStore();
		$this->store->rows['cohort'] = [['id' => 'co1', 'learnerIds' => ['anna', 'bob']]];
		$this->store->rows['curriculum-plan'] = [['id' => 'p1', 'gradeScaleId' => 's1', 'tenant_id' => 't1', 'components' => [['componentId' => 'c1', 'label' => 'Exam']]]];
		$this->store->rows['grade-entry'] = [
			['id' => 'g1', 'curriculumPlanId' => 'p1', 'cohortId' => 'co1', 'learnerId' => 'anna', 'componentId' => 'c1', 'value' => 8, 'lifecycle' => 'published'],
			['id' => 'g2', 'curriculumPlanId' => 'p1', 'cohortId' => 'co1', 'learnerId' => 'bob', 'componentId' => 'c1', 'value' => 5, 'lifecycle' => 'concept'],
		];

		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->store->findAll($config, $_rbac, $_multitenancy)
		);
		$objects->method('saveObject')->willReturnCallback(
			fn (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) => $this->store->save((string)($options->target->schema), $object, ($options->uuid))
		);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ObjectEntity {
				$schema = (string)$options?->schema;
				foreach (($this->store->rows[$schema] ?? []) as $row) {
					if ($row['id'] === $id) {
						return OrEntityFactory::make($row, $schema);
					}
				}

				throw new DoesNotExistException('gone');
			}
		);

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($userId !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($userId);
		}

		$session->method('getUser')->willReturn($user);
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): ?string => ($uid === 'anna' ? 'Anna de Vries' : null));
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default));

		return new GradebookController(
			request: $request,
			l10n: $l10n,
			userSession: $session,
			objects: $objects,
			matrix: new GradebookMatrix(users: $users),
			entryBody: new GradebookEntryBody(),
		);
	}//end controller()

	/**
	 * Signed out is 401, an unknown plan is 404.
	 *
	 * @return void
	 */
	public function testSignedOutIs401AndAnUnknownPlanIs404(): void {
		self::assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(userId: null)->cells(cohortId: 'co1', planId: 'p1')->getStatus());
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller(userId: 'teacher')->cells(cohortId: 'co1', planId: 'nope')->getStatus());
	}//end testSignedOutIs401AndAnUnknownPlanIs404()

	/**
	 * The cells carry the names and each learner's live mark.
	 *
	 * @return void
	 */
	public function testCellsCarryNamesAndMarks(): void {
		$data = $this->controller(userId: 'teacher')->cells(cohortId: 'co1', planId: 'p1')->getData();

		self::assertSame([['id' => 'anna', 'label' => 'Anna de Vries'], ['id' => 'bob', 'label' => 'bob']], $data['rows']);
		self::assertSame([['key' => 'c1', 'label' => 'Exam']], $data['columns']);
		self::assertSame(
			['anna' => ['c1' => 8.0], 'bob' => ['c1' => 5.0]],
			$data['cells']
		);
	}//end testCellsCarryNamesAndMarks()

	/**
	 * A typed mark on a concept entry updates that entry; the grader is the caller.
	 *
	 * @return void
	 */
	public function testAMarkOnAConceptEntryUpdatesIt(): void {
		$controller = $this->controller(userId: 'teacher', params: ['row' => 'bob', 'column' => 'c1', 'value' => '6,5']);
		$response = $controller->save(cohortId: 'co1', planId: 'p1');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertCount(2, $this->store->rows['grade-entry']);
		self::assertSame('g2', $this->store->rows['grade-entry'][1]['id']);
		self::assertSame(6.5, (float)$this->store->rows['grade-entry'][1]['value']);
		self::assertSame('teacher', $this->store->rows['grade-entry'][1]['grader']);
		self::assertSame('manual', $this->store->rows['grade-entry'][1]['sourceKind']);
	}//end testAMarkOnAConceptEntryUpdatesIt()

	/**
	 * A published mark is refused with 409 and stays as it was.
	 *
	 * @return void
	 */
	public function testAPublishedMarkIsRefused(): void {
		$controller = $this->controller(userId: 'teacher', params: ['row' => 'anna', 'column' => 'c1', 'value' => '3']);

		$response = $controller->save(cohortId: 'co1', planId: 'p1');
		self::assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		self::assertSame('This mark is published. Revise it on the grade itself.', $response->getData()['error']);
		self::assertSame(8, $this->store->rows['grade-entry'][0]['value']);
	}//end testAPublishedMarkIsRefused()

	/**
	 * A learner outside the cohort, an unknown component or a non-number is 422.
	 *
	 * @return void
	 */
	public function testAnInvalidCellIs422(): void {
		foreach ([['row' => 'zed', 'column' => 'c1', 'value' => '6'], ['row' => 'bob', 'column' => 'c9', 'value' => '6'], ['row' => 'bob', 'column' => 'c1', 'value' => 'six']] as $params) {
			$status = $this->controller(userId: 'teacher', params: $params)->save(cohortId: 'co1', planId: 'p1')->getStatus();
			self::assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $status);
		}
	}//end testAnInvalidCellIs422()
}//end class
