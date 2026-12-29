<?php

/**
 * Learniq LearningRecordController: who gets their own record.
 *
 * @category Tests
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
 * @spec openspec/specs/portable-learning-record/spec.md#scenario-a-learner-opens-their-aggregate-record-and-sees-composed-read-only-data
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\LearningRecordController;
use OCA\Learniq\Kernel\Contracts\LearningRecordAggregationInterface;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * mine() over an aggregation double.
 */
#[CoversClass(\OCA\Learniq\Controller\LearningRecordController::class)]
class LearningRecordControllerTest extends TestCase {

	/**
	 * The controller for this caller (null: nobody) over this aggregation.
	 *
	 * @param string|null                                $uid         The caller.
	 * @param LearningRecordAggregationInterface $aggregation The aggregation.
	 *
	 * @return LearningRecordController
	 */
	private function controller(?string $uid, LearningRecordAggregationInterface $aggregation): LearningRecordController {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new LearningRecordController($this->createMock(IRequest::class), $session, $aggregation);
	}//end controller()

	/**
	 * Nobody signed in is 401 and nothing is composed.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$aggregation = $this->createMock(LearningRecordAggregationInterface::class);
		$aggregation->expects(self::never())->method('compose');

		$response = $this->controller(null, $aggregation)->mine();

		self::assertSame(401, $response->getStatus());
		self::assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testAnAnonymousCallerIsRefused()

	/**
	 * An account without a profile is 404.
	 *
	 * @return void
	 */
	public function testAnAccountWithoutAProfileIsNotFound(): void {
		$aggregation = $this->createMock(LearningRecordAggregationInterface::class);
		$aggregation->method('resolveLearnerRefForUser')->with('anna')->willReturn(null);
		$aggregation->expects(self::never())->method('compose');

		$response = $this->controller('anna', $aggregation)->mine();

		self::assertSame(404, $response->getStatus());
		self::assertSame(['error' => 'No LearnerProfile is bound to this account.'], $response->getData());
	}//end testAnAccountWithoutAProfileIsNotFound()

	/**
	 * A learner gets their composed record, led by their profile reference.
	 *
	 * @return void
	 */
	public function testALearnerGetsTheirComposedRecord(): void {
		$aggregation = $this->createMock(LearningRecordAggregationInterface::class);
		$aggregation->method('resolveLearnerRefForUser')->with('anna')->willReturn('lp-1');
		$aggregation->method('compose')->with('lp-1')->willReturn(['enrolments' => [['id' => 'e-1']]]);

		$response = $this->controller('anna', $aggregation)->mine();

		self::assertSame(200, $response->getStatus());
		self::assertSame(['learnerRef' => 'lp-1', 'enrolments' => [['id' => 'e-1']]], $response->getData());
	}//end testALearnerGetsTheirComposedRecord()
}//end class
