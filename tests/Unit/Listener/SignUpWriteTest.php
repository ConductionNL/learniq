<?php

/**
 * SignUpWrite: how a sign-up write is refused or stamped.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/enrolment/spec.md#requirement-every-sign-up-obeys-the-same-rules-whoever-writes-it
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\SignUpWrite;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The sign-up write.
 */
#[CoversClass(SignUpWrite::class)]
class SignUpWriteTest extends TestCase {

	private const CALLER = ['uid' => 'u1', 'admin' => false, 'staff' => true, 'integration' => false, 'via' => 'ui'];

	/**
	 * A creating event for a sign-up.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function creating(): ObjectCreatingEvent {
		return new ObjectCreatingEvent(OrEntityFactory::make(['learnerId' => 'l1'], 'sign-up'));
	}//end creating()

	/**
	 * A create writes its own object.
	 *
	 * @return void
	 */
	public function testObjectOfACreateIsTheCreatedObject(): void {
		$event = $this->creating();

		self::assertSame($event->getObject(), (new SignUpWrite($event))->object());
	}//end testObjectOfACreateIsTheCreatedObject()

	/**
	 * An update writes its new object, not the old one.
	 *
	 * @return void
	 */
	public function testObjectOfAnUpdateIsTheNewObject(): void {
		$old = OrEntityFactory::make(['learnerId' => 'old'], 'sign-up');
		$new = OrEntityFactory::make(['learnerId' => 'new'], 'sign-up');
		$event = new ObjectUpdatingEvent($new, $old);

		self::assertSame($new, (new SignUpWrite($event))->object());
	}//end testObjectOfAnUpdateIsTheNewObject()

	/**
	 * A refusal sets the message, stops other listeners and stamps nothing.
	 *
	 * @return void
	 */
	public function testRefusalSetsMessageStopsPropagationAndStampsNothing(): void {
		$event = $this->creating();

		(new SignUpWrite($event))->settle('Course is full', self::CALLER);

		self::assertSame(['message' => 'Course is full'], $event->getErrors());
		self::assertTrue($event->isPropagationStopped());
		self::assertSame([], $event->getModifiedData());
	}//end testRefusalSetsMessageStopsPropagationAndStampsNothing()

	/**
	 * Without a refusal a new sign-up is stamped with who made it and how.
	 *
	 * @return void
	 */
	public function testAcceptedCreateIsStampedWithWriterAndRoute(): void {
		$event = $this->creating();

		(new SignUpWrite($event))->settle(null, self::CALLER);

		self::assertSame(['madeBy' => 'u1', 'madeVia' => 'ui'], $event->getModifiedData());
		self::assertFalse($event->isPropagationStopped());
		self::assertSame([], $event->getErrors());
	}//end testAcceptedCreateIsStampedWithWriterAndRoute()

	/**
	 * An accepted update is not stamped: the maker of a sign-up never changes.
	 *
	 * @return void
	 */
	public function testAcceptedUpdateIsNotStamped(): void {
		$event = new ObjectUpdatingEvent(OrEntityFactory::make(['learnerId' => 'n'], 'sign-up'), null);

		(new SignUpWrite($event))->settle(null, self::CALLER);

		self::assertSame([], $event->getModifiedData());
		self::assertFalse($event->isPropagationStopped());
	}//end testAcceptedUpdateIsNotStamped()
}//end class
