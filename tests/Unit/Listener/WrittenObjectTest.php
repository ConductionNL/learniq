<?php

/**
 * Learniq written-object picker tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * A listener reads the object a write event is writing: the new state on an
 * update, the object itself on a create.
 */
#[CoversClass(\OCA\Learniq\Listener\WrittenObject::class)]
class WrittenObjectTest extends TestCase {

	/**
	 * A create hands over the object being created.
	 *
	 * @return void
	 */
	public function testACreateHandsOverItsObject(): void {
		$entity = OrEntityFactory::make(['id' => 'new-1', 'title' => 'Created'], 'lesson');

		$this->assertSame($entity, (new WrittenObject())->entityOf(event: new ObjectCreatingEvent($entity)));
	}//end testACreateHandsOverItsObject()

	/**
	 * An update hands over the new state, never the old one.
	 *
	 * @return void
	 */
	public function testAnUpdateHandsOverTheNewStateNotTheOld(): void {
		$before = OrEntityFactory::make(['id' => 'obj-1', 'title' => 'Before'], 'lesson');
		$after  = OrEntityFactory::make(['id' => 'obj-1', 'title' => 'After'], 'lesson');

		$written = (new WrittenObject())->entityOf(event: new ObjectUpdatingEvent($after, $before));

		$this->assertSame($after, $written);
		$this->assertNotSame($before, $written);
	}//end testAnUpdateHandsOverTheNewStateNotTheOld()
}//end class
