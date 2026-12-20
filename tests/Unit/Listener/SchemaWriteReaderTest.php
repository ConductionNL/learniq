<?php

/**
 * Learniq SchemaWriteReader tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\SchemaWriteReader;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * SchemaWriteReader reads open object writes and returns null for the rest.
 */
final class SchemaWriteReaderTest extends TestCase {

	private function resolver(?string $slug): ListenerSchemaResolverInterface {
		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		if ($slug === null) {
			$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('unknown'));
		} else {
			$resolver->method('guardSchemaSlug')->willReturn($slug);
		}

		return $resolver;
	}

	public function testCreateEventYieldsTheSlugAndEntity(): void {
		$entity = new ObjectEntity();
		$write  = (new SchemaWriteReader())->read(new ObjectCreatingEvent($entity), $this->resolver('course'));

		self::assertNotNull($write);
		self::assertSame('course', $write->slug);
		self::assertSame($entity, $write->entity());
	}

	public function testUpdateEventUsesTheNewState(): void {
		$old   = new ObjectEntity();
		$new   = new ObjectEntity();
		$write = (new SchemaWriteReader())->read(new ObjectUpdatingEvent($new, $old), $this->resolver('course'));

		self::assertNotNull($write);
		self::assertSame($new, $write->entity());
	}

	public function testOtherEventsAreIgnored(): void {
		self::assertNull((new SchemaWriteReader())->read(new Event(), $this->resolver('course')));
	}

	public function testUnresolvableSchemaIsIgnored(): void {
		self::assertNull((new SchemaWriteReader())->read(new ObjectCreatingEvent(new ObjectEntity()), $this->resolver(null)));
	}

	public function testStoppedWriteIsIgnored(): void {
		$event = new ObjectCreatingEvent(new ObjectEntity());
		$event->stopPropagation();

		self::assertNull((new SchemaWriteReader())->read($event, $this->resolver('course')));
	}
}
