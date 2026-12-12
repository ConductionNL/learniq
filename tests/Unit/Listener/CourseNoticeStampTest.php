<?php

/**
 * CourseNoticeStamp test.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\CourseNoticeStamp;
use OCA\Learniq\Listener\Registrar\IntegrityListenerRegistrar;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The stamp writes the computed lines on a course notice, and on nothing else.
 */
class CourseNoticeStampTest extends TestCase {

	private const NOTICE = [
		'id' => 'notice-1',
		'senderName' => 'Rob Maas',
		'senderRole' => 'administratie',
		'bookingNumber' => 'I-2026-0412',
		'bookingRef' => 'booking-0412',
		'senderLine' => 'Sent by the client',
	];

	/**
	 * The stamp over a resolver that names the written object's schema.
	 *
	 * @param string $slug The schema slug the resolver answers.
	 *
	 * @return CourseNoticeStamp
	 */
	private function stamp(string $slug): CourseNoticeStamp {
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolver::class);
		$resolver->method('guardSchemaSlug')->willReturn(value: $slug);

		return new CourseNoticeStamp(schemaResolver: $resolver);
	}//end stamp()

	/**
	 * A new notice gets its lines.
	 *
	 * @return void
	 */
	public function testANewNoticeGetsItsLines(): void {
		$event = new ObjectCreatingEvent(object: OrEntityFactory::make(data: self::NOTICE, schema: 'course-notice'));

		$this->stamp(slug: 'course-notice')->handle(event: $event);

		$stored = $event->getObject()->getObject();
		self::assertSame(expected: 'Rob Maas, administratie', actual: $stored['senderLine']);
		self::assertSame(expected: 'inschrijving I-2026-0412', actual: $stored['aboutLine']);
		self::assertSame(expected: '/mijn/learniq/employerBookings/booking-0412', actual: $stored['aboutLink']);
	}//end testANewNoticeGetsItsLines()

	/**
	 * An edited notice follows its new sender.
	 *
	 * @return void
	 */
	public function testAnEditedNoticeFollowsItsSender(): void {
		$edited = array_merge(self::NOTICE, ['senderName' => 'Sophie van Dam', 'senderRole' => 'planning']);
		$event  = new ObjectUpdatingEvent(
			newObject: OrEntityFactory::make(data: $edited, schema: 'course-notice'),
			oldObject: OrEntityFactory::make(data: self::NOTICE, schema: 'course-notice')
		);

		$this->stamp(slug: 'course-notice')->handle(event: $event);

		self::assertSame(expected: 'Sophie van Dam, planning', actual: $event->getNewObject()->getObject()['senderLine']);
	}//end testAnEditedNoticeFollowsItsSender()

	/**
	 * Another schema's write is left alone, as is a write whose schema cannot be read.
	 *
	 * @return void
	 */
	public function testOtherWritesAreLeftAlone(): void {
		$event = new ObjectCreatingEvent(object: OrEntityFactory::make(data: self::NOTICE, schema: 'course-booking'));
		$this->stamp(slug: 'course-booking')->handle(event: $event);
		self::assertSame(expected: 'Sent by the client', actual: $event->getObject()->getObject()['senderLine']);

		$resolver = $this->createMock(originalClassName: ListenerSchemaResolver::class);
		$resolver->method('guardSchemaSlug')->willThrowException(exception: new RuntimeException(message: 'unknown'));
		$unknown = new ObjectCreatingEvent(object: OrEntityFactory::make(data: self::NOTICE, schema: 'course-notice'));
		(new CourseNoticeStamp(schemaResolver: $resolver))->handle(event: $unknown);
		self::assertSame(expected: 'Sent by the client', actual: $unknown->getObject()->getObject()['senderLine']);

		$stopped = new ObjectCreatingEvent(object: OrEntityFactory::make(data: self::NOTICE, schema: 'course-notice'));
		$stopped->stopPropagation();
		$this->stamp(slug: 'course-notice')->handle(event: $stopped);
		self::assertSame(expected: 'Sent by the client', actual: $stopped->getObject()->getObject()['senderLine'], message: 'a write another listener stopped is not stamped');
		$this->stamp(slug: 'course-notice')->handle(event: new \OCP\EventDispatcher\Event());
	}//end testOtherWritesAreLeftAlone()

	/**
	 * The stamp listens to both writes.
	 *
	 * @return void
	 */
	public function testTheStampIsRegisteredOnCreateAndUpdate(): void {
		$source = (string)file_get_contents((new \ReflectionClass(IntegrityListenerRegistrar::class))->getFileName());
		self::assertMatchesRegularExpression(pattern: '/ObjectCreatingEvent::class,\s*listener: CourseNoticeStamp::class/', string: $source);
		self::assertMatchesRegularExpression(pattern: '/ObjectUpdatingEvent::class,\s*listener: CourseNoticeStamp::class/', string: $source);
	}//end testTheStampIsRegisteredOnCreateAndUpdate()
}//end class
