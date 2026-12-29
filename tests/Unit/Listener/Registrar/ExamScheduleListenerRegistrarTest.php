<?php
/**
 * ExamScheduleListenerRegistrar test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/exam-schedule/spec.md#requirement-exam-periods-and-sittings
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\ExamPeriodNoticeHandler;
use OCA\Learniq\Listener\Registrar\ExamScheduleListenerRegistrar;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * The exam schedule registrar wires the published-test-week notice and nothing else.
 */
class ExamScheduleListenerRegistrarTest extends TestCase {

	/**
	 * Registering adds exactly one listener: the exam period notice handler on object transitions.
	 *
	 * @return void
	 */
	public function testRegistersTheExamPeriodNoticeHandlerOnTransitions(): void {
		$registered = [];

		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = [$event, $listener];
			}
		);

		(new ExamScheduleListenerRegistrar())->register(context: $context);

		$this->assertSame(
			expected: [[ObjectTransitionedEvent::class, ExamPeriodNoticeHandler::class]],
			actual: $registered
		);
	}//end testRegistersTheExamPeriodNoticeHandlerOnTransitions()
}//end class
