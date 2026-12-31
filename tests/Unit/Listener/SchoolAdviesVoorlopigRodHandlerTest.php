<?php

/**
 * Learniq SchoolAdviesVoorlopigRodHandler unit tests.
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
 * @spec openspec/specs/data-exchange/spec.md#requirement-the-voorlopig-school-advice-goes-to-rod-when-it-is-given
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\BackgroundJob\SchoolAdviesVoorlopigRodJob;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\SchoolAdviesRodTimingInterface;
use OCA\Learniq\Listener\SchoolAdviesVoorlopigRodHandler;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A saved school advice is queued for ROD once its voorlopig advice is due, and
 * only then; any other event, register, schema or advice is ignored.
 */
class SchoolAdviesVoorlopigRodHandlerTest extends TestCase {

	/**
	 * The handler with a resolver naming the given register and schema.
	 *
	 * @param ListenerDeferralService&MockObject $deferral The deferral.
	 * @param bool                               $due      Whether the timing says the advice is due.
	 * @param string                             $register The saved object's register slug.
	 * @param string                             $schema   The saved object's schema slug.
	 *
	 * @return SchoolAdviesVoorlopigRodHandler
	 */
	private function handler(ListenerDeferralService $deferral, bool $due = true, string $register = 'learniq', string $schema = 'school-advies'): SchoolAdviesVoorlopigRodHandler {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		$resolver->method('registerSlug')->willReturn($register);
		$resolver->method('schemaSlug')->willReturn($schema);

		$timing = $this->createMock(SchoolAdviesRodTimingInterface::class);
		$timing->method('voorlopigDue')->willReturn($due);

		return new SchoolAdviesVoorlopigRodHandler($deferral, $resolver, $timing);
	}//end handler()

	/**
	 * An object entity whose JSON form is the given advice.
	 *
	 * @param array<string, mixed> $advies The advice data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $advies): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($advies);

		return $entity;
	}//end entity()

	/**
	 * A created or updated advice that is due is queued once, keyed on its id.
	 *
	 * @return void
	 */
	public function testADueAdviceIsQueuedWithItsIdAndADedupeKey(): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class] as $eventClass) {
			$deferral = $this->createMock(ListenerDeferralService::class);
			$deferral->expects(self::once())->method('defer')->with(
				SchoolAdviesVoorlopigRodJob::class,
				['schoolAdviesId' => 'adv-1'],
				self::anything(),
				'voorlopig|adv-1'
			);

			$event = $this->createMock($eventClass);
			$event->method('getObject')->willReturn($this->entity(['id' => 'adv-1']));
			$this->handler($deferral)->handle($event);
		}
	}//end testADueAdviceIsQueuedWithItsIdAndADedupeKey()

	/**
	 * The uuid stands in for a missing id.
	 *
	 * @return void
	 */
	public function testTheUuidIsUsedWhenThereIsNoId(): void {
		$deferral = $this->createMock(ListenerDeferralService::class);
		$deferral->expects(self::once())->method('defer')->with(
			SchoolAdviesVoorlopigRodJob::class,
			['schoolAdviesId' => 'uuid-9'],
			self::anything(),
			'voorlopig|uuid-9'
		);

		$event = $this->createMock(ObjectCreatedEvent::class);
		$event->method('getObject')->willReturn($this->entity(['uuid' => 'uuid-9']));
		$this->handler($deferral)->handle($event);
	}//end testTheUuidIsUsedWhenThereIsNoId()

	/**
	 * An advice that is not due, or has no identifier, is not queued.
	 *
	 * @return void
	 */
	public function testNothingIsQueuedWhenNotDueOrWithoutAnId(): void {
		$deferral = $this->createMock(ListenerDeferralService::class);
		$deferral->expects(self::never())->method('defer');

		$notDue = $this->createMock(ObjectUpdatedEvent::class);
		$notDue->method('getObject')->willReturn($this->entity(['id' => 'adv-1']));
		$this->handler($deferral, due: false)->handle($notDue);

		$noId = $this->createMock(ObjectUpdatedEvent::class);
		$noId->method('getObject')->willReturn($this->entity(['title' => 'no identifier']));
		$this->handler($deferral)->handle($noId);
	}//end testNothingIsQueuedWhenNotDueOrWithoutAnId()

	/**
	 * Other registers, other schemas and other events are ignored.
	 *
	 * @return void
	 */
	public function testOtherRegistersSchemasAndEventsAreIgnored(): void {
		$deferral = $this->createMock(ListenerDeferralService::class);
		$deferral->expects(self::never())->method('defer');

		$other = $this->createMock(ObjectCreatedEvent::class);
		$other->method('getObject')->willReturn($this->entity(['id' => 'adv-1']));
		$this->handler($deferral, register: 'other-app')->handle($other);
		$this->handler($deferral, schema: 'lesson')->handle($other);

		$this->handler($deferral)->handle(new Event());

		$deleted = $this->createMock(ObjectDeletedEvent::class);
		$this->handler($deferral)->handle($deleted);
	}//end testOtherRegistersSchemasAndEventsAreIgnored()
}//end class
