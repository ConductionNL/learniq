<?php

/**
 * Unit tests for BulkEnrolController.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\BulkEnrolController;
use OCA\Learniq\Kernel\Contracts\BulkEnrolServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * BulkEnrolController: a signed-in caller who may read the course and the group enrols the group.
 */
#[CoversClass(BulkEnrolController::class)]
class BulkEnrolControllerTest extends TestCase {

	/**
	 * A controller over the given parameters, readable objects (by schema) and enrol service.
	 *
	 * @param array<string, mixed>                $params    The request parameters.
	 * @param array<string, array<string, mixed>> $readable  The data the caller may read, by schema slug.
	 * @param BulkEnrolServiceInterface           $bulkEnrol The enrol service.
	 * @param bool                                $signedIn  Whether a user is signed in.
	 *
	 * @return BulkEnrolController
	 */
	private function controller(array $params, array $readable, BulkEnrolServiceInterface $bulkEnrol, bool $signedIn = true): BulkEnrolController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key) => ($params[$key] ?? null));

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $this->createMock(IUser::class) : null);

		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options) use ($readable): ObjectEntity {
				if (isset($readable[$options->schema]) === false) {
					throw new RuntimeException('not readable');
				}

				$entity = $this->createMock(ObjectEntity::class);
				$entity->method('jsonSerialize')->willReturn($readable[$options->schema]);
				return $entity;
			}
		);

		return new BulkEnrolController(request: $request, userSession: $session, objectService: $objects, bulkEnrol: $bulkEnrol);
	}//end controller()

	/**
	 * Without a signed-in user the call is refused with 401 and nobody is enrolled.
	 *
	 * @return void
	 */
	public function testWithoutAUserItIsUnauthorised(): void {
		$bulkEnrol = $this->createMock(BulkEnrolServiceInterface::class);
		$bulkEnrol->expects($this->never())->method('enrol');

		$response = $this->controller(['courseId' => 'c-1', 'cohortId' => 'g-1'], [], $bulkEnrol, false)->enrol();

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'unauthorized'], $response->getData());
	}//end testWithoutAUserItIsUnauthorised()

	/**
	 * A group the caller may not read answers 404 and nobody is enrolled.
	 *
	 * @return void
	 */
	public function testAnUnreadableGroupIsNotFound(): void {
		$bulkEnrol = $this->createMock(BulkEnrolServiceInterface::class);
		$bulkEnrol->expects($this->never())->method('enrol');

		$response = $this->controller(
			['courseId' => 'c-1', 'cohortId' => 'g-1'],
			['course' => ['id' => 'c-1']],
			$bulkEnrol
		)->enrol();

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'not_found'], $response->getData());
	}//end testAnUnreadableGroupIsNotFound()

	/**
	 * A readable course and group are handed to the enrol service, and its answer is the response.
	 *
	 * @return void
	 */
	public function testAReadableCourseAndGroupAreEnrolled(): void {
		$answer    = ['enrolled' => ['l-1'], 'skipped' => [], 'refused' => []];
		$bulkEnrol = $this->createMock(BulkEnrolServiceInterface::class);
		$bulkEnrol->expects($this->once())->method('enrol')
			->with(['id' => 'c-1', 'title' => 'Wiskunde'], ['id' => 'g-1', 'name' => 'Klas 3'])
			->willReturn($answer);

		$response = $this->controller(
			['courseId' => ' c-1 ', 'cohortId' => 'g-1'],
			['course' => ['id' => 'c-1', 'title' => 'Wiskunde'], 'cohort' => ['id' => 'g-1', 'name' => 'Klas 3']],
			$bulkEnrol
		)->enrol();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($answer, $response->getData());
	}//end testAReadableCourseAndGroupAreEnrolled()
}//end class
