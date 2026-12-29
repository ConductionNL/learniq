<?php

/**
 * Learniq WrittenObject unit tests.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\WrittenObject;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for WrittenObject.
 */
#[CoversClass(WrittenObject::class)]
class WrittenObjectTest extends TestCase {

	/**
	 * A create event hands back the object being created.
	 *
	 * @return void
	 */
	public function testACreateEventGivesTheObjectBeingCreated(): void {
		$created = OrEntityFactory::make(data: ['title' => 'new'], schema: 'course');

		$this->assertSame($created, (new WrittenObject())->entityOf(event: new ObjectCreatingEvent($created)));
	}//end testACreateEventGivesTheObjectBeingCreated()

	/**
	 * An update event hands back the new state, never the stored one.
	 *
	 * @return void
	 */
	public function testAnUpdateEventGivesTheNewStateNotTheOldOne(): void {
		$new = OrEntityFactory::make(data: ['title' => 'after'], schema: 'course');
		$old = OrEntityFactory::make(data: ['title' => 'before'], schema: 'course');

		$entity = (new WrittenObject())->entityOf(event: new ObjectUpdatingEvent(newObject: $new, oldObject: $old));

		$this->assertSame($new, $entity);
		$this->assertNotSame($old, $entity);
	}//end testAnUpdateEventGivesTheNewStateNotTheOldOne()
}//end class
