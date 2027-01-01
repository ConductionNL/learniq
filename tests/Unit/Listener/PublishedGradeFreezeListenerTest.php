<?php

/**
 * PublishedGradeFreezeListener unit tests: a published grade in a locked report period cannot be changed.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\ReportPeriodLocksInterface;
use OCA\Learniq\Listener\PublishedGradeFreezeListener;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Only a changed grade field of a published entry in a locked period is refused.
 *
 * @spec openspec/specs/governance-four-eyes/spec.md#requirement-second-approver-for-changes-to-approved-data
 */
#[CoversClass(PublishedGradeFreezeListener::class)]
class PublishedGradeFreezeListenerTest extends TestCase {

	private ListenerSchemaResolverInterface&MockObject $schemas;

	private ReportPeriodLocksInterface&MockObject $locks;

	private IUserSession&MockObject $session;

	private LoggerInterface&MockObject $logger;

	private PublishedGradeFreezeListener $listener;

	protected function setUp(): void {
		$this->schemas = $this->createMock(ListenerSchemaResolverInterface::class);
		$this->locks   = $this->createMock(ReportPeriodLocksInterface::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$user          = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('teacher');
		$this->session->method('getUser')->willReturn($user);
		$this->schemas->method('guardSchemaSlug')->willReturn('grade-entry');
		$this->listener = new PublishedGradeFreezeListener($this->schemas, $this->locks, $this->session, $this->logger);
	}//end setUp()

	/**
	 * An update of a stored grade entry.
	 *
	 * @param array<string, mixed> $stored  The stored entry.
	 * @param array<string, mixed> $changes What the update changes.
	 *
	 * @return ObjectUpdatingEvent
	 */
	private function update(array $stored, array $changes): ObjectUpdatingEvent {
		$old = OrEntityFactory::make($stored, 'grade-entry', 'learniq', 'g1');
		$new = OrEntityFactory::make($changes + $stored, 'grade-entry', 'learniq', 'g1');
		return new ObjectUpdatingEvent($new, $old);
	}//end update()

	public function testChangedValueOfAPublishedGradeInALockedPeriodIsRefused(): void {
		$this->locks->method('lockedPeriodFor')->willReturn(['id' => 'period-1']);
		$this->logger->expects($this->once())->method('info');
		$event = $this->update(['lifecycle' => 'published', 'value' => 6.5, 'period' => 'p1'], ['value' => 8]);

		$this->listener->handle($event);

		$this->assertSame('grade-entry-locked', $event->getErrors()['reason']);
		$this->assertTrue($event->isPropagationStopped());
	}//end testChangedValueOfAPublishedGradeInALockedPeriodIsRefused()

	public function testNumericallyEqualValueIsNoChange(): void {
		$this->locks->expects($this->never())->method('lockedPeriodFor');
		$event = $this->update(['lifecycle' => 'published', 'value' => '6.5'], ['value' => 6.5]);

		$this->listener->handle($event);

		$this->assertSame([], $event->getErrors());
		$this->assertFalse($event->isPropagationStopped());
	}//end testNumericallyEqualValueIsNoChange()

	public function testChangeOutsideTheGradeFieldsIsAllowed(): void {
		$this->locks->expects($this->never())->method('lockedPeriodFor');
		$event = $this->update(['lifecycle' => 'published', 'value' => 7, 'remark' => 'a'], ['remark' => 'b']);

		$this->listener->handle($event);

		$this->assertSame([], $event->getErrors());
	}//end testChangeOutsideTheGradeFieldsIsAllowed()

	public function testDraftGradeAndOpenPeriodAreAllowed(): void {
		$draft = $this->update(['lifecycle' => 'draft', 'value' => 5], ['value' => 9]);
		$this->listener->handle($draft);
		$this->assertSame([], $draft->getErrors());

		$this->locks->method('lockedPeriodFor')->willReturn(null);
		$open = $this->update(['lifecycle' => 'published', 'value' => 5], ['value' => 9]);
		$this->listener->handle($open);
		$this->assertSame([], $open->getErrors());
	}//end testDraftGradeAndOpenPeriodAreAllowed()

	public function testOtherEventsAndCreatesAreIgnored(): void {
		$this->locks->expects($this->never())->method('lockedPeriodFor');
		$this->listener->handle(new Event());

		$create = new ObjectUpdatingEvent(OrEntityFactory::make(['value' => 5], 'grade-entry'), null);
		$this->listener->handle($create);

		$this->assertSame([], $create->getErrors());
	}//end testOtherEventsAndCreatesAreIgnored()

	public function testUnknownSchemaNeverBreaksAnotherAppsWrite(): void {
		$schemas = $this->createMock(ListenerSchemaResolverInterface::class);
		$schemas->method('guardSchemaSlug')->willThrowException(new RuntimeException('no schema'));
		$locks = $this->createMock(ReportPeriodLocksInterface::class);
		$locks->expects($this->never())->method('lockedPeriodFor');
		$listener = new PublishedGradeFreezeListener($schemas, $locks, $this->session, $this->logger);
		$event    = $this->update(['lifecycle' => 'published', 'value' => 5], ['value' => 9]);

		$listener->handle($event);

		$this->assertSame([], $event->getErrors());
	}//end testUnknownSchemaNeverBreaksAnotherAppsWrite()
}//end class
