<?php

/**
 * Unit tests for BulkEnrolController: enrolling a cohort in a course in one go.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\BulkEnrolController;
use OCA\Learniq\Kernel\Contracts\BulkEnrolServiceInterface;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for BulkEnrolController.
 */
#[CoversClass(BulkEnrolController::class)]
class BulkEnrolControllerTest extends TestCase {

	/**
	 * A controller for the given request parameters, signed in unless `$signedIn` is false.
	 *
	 * @param array<string, mixed>      $params   The request parameters.
	 * @param BulkEnrolServiceInterface $bulk     The bulk enrolment.
	 * @param bool                      $signedIn Whether someone is signed in.
	 *
	 * @return BulkEnrolController
	 */
	private function controller(array $params, BulkEnrolServiceInterface $bulk, bool $signedIn=true): BulkEnrolController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key): mixed => ($params[$key] ?? null));

		$session = $this->createMock(originalClassName: IUserSession::class);
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($user);

		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('find')->willReturnCallback(
			static function (int|string $id, ?ObjectFindOptions $options=null): ObjectEntity {
				$schema = $options?->schema;
				if ($schema === 'course' && $id === 'c-1') {
					return OrEntityFactory::make(['id' => 'c-1', 'title' => 'VCA basis'], 'course');
				}

				if ($schema === 'cohort' && $id === 'k-1') {
					return OrEntityFactory::make(['id' => 'k-1', 'name' => '4A'], 'cohort');
				}

				throw new DoesNotExistException('gone');
			}
		);

		return new BulkEnrolController(request: $request, userSession: $session, objectService: $objects, bulkEnrol: $bulk);
	}//end controller()

	/**
	 * The course and the cohort are read and handed to the bulk enrolment, whose answer is returned.
	 *
	 * @return void
	 */
	public function testEnrolsTheCohortInTheCourse(): void {
		$bulk = $this->createMock(originalClassName: BulkEnrolServiceInterface::class);
		$bulk->expects($this->once())->method('enrol')
			->with(
				$this->callback(callback: static fn (array $course): bool => ($course['id'] ?? null) === 'c-1'),
				$this->callback(callback: static fn (array $cohort): bool => ($cohort['id'] ?? null) === 'k-1')
			)
			->willReturn(['enrolled' => 3, 'skipped' => 1]);

		$response = $this->controller(params: ['courseId' => ' c-1 ', 'cohortId' => 'k-1'], bulk: $bulk)->enrol();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['enrolled' => 3, 'skipped' => 1], actual: $response->getData());
	}//end testEnrolsTheCohortInTheCourse()

	/**
	 * Without a signed-in user nothing is read or enrolled.
	 *
	 * @return void
	 */
	public function testRefusesWithoutASignedInUser(): void {
		$bulk = $this->createMock(originalClassName: BulkEnrolServiceInterface::class);
		$bulk->expects($this->never())->method('enrol');

		$response = $this->controller(params: ['courseId' => 'c-1', 'cohortId' => 'k-1'], bulk: $bulk, signedIn: false)->enrol();

		$this->assertSame(expected: 401, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'unauthorized'], actual: $response->getData());
	}//end testRefusesWithoutASignedInUser()

	/**
	 * A missing, empty, non-string or unknown course or cohort is not found, and nothing is enrolled.
	 *
	 * @return void
	 */
	public function testAnUnreadableCourseOrCohortIsNotFound(): void {
		$cases = [
			['cohortId' => 'k-1'],
			['courseId' => '  ', 'cohortId' => 'k-1'],
			['courseId' => ['c-1'], 'cohortId' => 'k-1'],
			['courseId' => 'c-1', 'cohortId' => 'gone'],
		];
		foreach ($cases as $params) {
			$bulk = $this->createMock(originalClassName: BulkEnrolServiceInterface::class);
			$bulk->expects($this->never())->method('enrol');

			$response = $this->controller(params: $params, bulk: $bulk)->enrol();

			$this->assertSame(expected: 404, actual: $response->getStatus());
			$this->assertSame(expected: ['error' => 'not_found'], actual: $response->getData());
		}
	}//end testAnUnreadableCourseOrCohortIsNotFound()
}//end class
