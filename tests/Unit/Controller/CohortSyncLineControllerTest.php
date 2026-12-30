<?php

/**
 * CohortSyncLineController unit tests: the note under the class list about the last student-administration sync.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use DateTimeZone;
use OCA\Learniq\Controller\CohortSyncLineController;
use OCA\Learniq\Service\Attendance\RollCallAccess;
use OCA\Learniq\Service\Cohort\CohortSyncLine;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The note is empty when there is nothing to say, and says why when it cannot be read.
 *
 * @spec openspec/changes/archive/2026-11-29-enrolment-sync-classes-from-student-administration/tasks.md#3-screen
 */
#[CoversClass(CohortSyncLineController::class)]
#[UsesClass(CohortSyncLine::class)]
class CohortSyncLineControllerTest extends TestCase {

	private RollCallAccess&MockObject $access;

	private IL10N&MockObject $l10n;

	private IUserSession&MockObject $session;

	private CohortSyncLineController $controller;

	protected function setUp(): void {
		$this->access     = $this->createMock(RollCallAccess::class);
		$this->l10n       = $this->createMock(IL10N::class);
		$this->session    = $this->createMock(IUserSession::class);
		$this->controller = new CohortSyncLineController($this->createMock(IRequest::class), $this->access, $this->l10n, $this->session);
	}//end setUp()

	public function testSignedOutAnswersUnauthorizedWithNoNote(): void {
		$this->session->method('getUser')->willReturn(null);

		$response = $this->controller->show();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['line' => ''], $response->getData());
	}//end testSignedOutAnswersUnauthorizedWithNoNote()

	public function testNoSyncedCohortGivesNoNote(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->access->method('cohortsFor')->willReturn([['name' => 'Hand made class']]);
		$this->l10n->expects($this->never())->method('n');

		$response = $this->controller->show();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['line' => ''], $response->getData());
	}//end testNoSyncedCohortGivesNoNote()

	public function testLastRunIsSummedPerSourceAndMinuteAndTimedInTheSchoolsZone(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->access->method('cohortsFor')->willReturn([
			['externalSource' => 'magister', 'syncedAt' => '2026-06-15T05:00:10+00:00', 'syncChanges' => 2],
			['externalSource' => 'magister', 'syncedAt' => '2026-06-15T05:00:40+00:00', 'syncChanges' => 3],
			['externalSource' => 'somtoday', 'syncedAt' => '2026-06-14T05:00:00+00:00', 'syncChanges' => 9],
		]);
		$this->access->method('zone')->willReturn(new DateTimeZone('Europe/Amsterdam'));
		$arguments = null;
		$this->l10n->expects($this->once())->method('n')->willReturnCallback(
			function (string $singular, string $plural, int $count, array $args) use (&$arguments): string {
				$arguments = [$count, $args];
				return 'the note';
			}
		);

		$response = $this->controller->show();

		$this->assertSame(['line' => 'the note'], $response->getData());
		$this->assertSame([5, ['Magister', '07.00', '5']], $arguments);
	}//end testLastRunIsSummedPerSourceAndMinuteAndTimedInTheSchoolsZone()

	public function testAFailureLeavesTheNoteOutAndAnswersUnavailable(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->access->method('cohortsFor')->willThrowException(new RuntimeException('down'));

		$response = $this->controller->show();

		$this->assertSame(Http::STATUS_SERVICE_UNAVAILABLE, $response->getStatus());
		$this->assertSame(['line' => ''], $response->getData());
	}//end testAFailureLeavesTheNoteOutAndAnswersUnavailable()
}//end class
