<?php

/**
 * Learniq schema write value object tests.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Learniq\Listener\SchemaWrite;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A write carries the event and the slug of the schema being written, and
 * hands over the object the event writes.
 */
#[CoversClass(\OCA\Learniq\Listener\SchemaWrite::class)]
class SchemaWriteTest extends TestCase {

	/**
	 * The event and the slug come back as they were given.
	 *
	 * @return void
	 */
	public function testTheEventAndSlugComeBackAsGiven(): void {
		$event = new ObjectCreatingEvent(OrEntityFactory::make(['id' => 'new-1'], 'lesson'));

		$write = new SchemaWrite(event: $event, slug: 'lesson');

		$this->assertSame($event, $write->event);
		$this->assertSame('lesson', $write->slug);
	}//end testTheEventAndSlugComeBackAsGiven()

	/**
	 * A create hands over the object being created.
	 *
	 * @return void
	 */
	public function testACreateHandsOverItsObject(): void {
		$entity = OrEntityFactory::make(['id' => 'new-1', 'title' => 'Created'], 'lesson');

		$write = new SchemaWrite(event: new ObjectCreatingEvent($entity), slug: 'lesson');

		$this->assertSame($entity, $write->entity());
	}//end testACreateHandsOverItsObject()

	/**
	 * An update hands over the new state, never the old one.
	 *
	 * @return void
	 */
	public function testAnUpdateHandsOverTheNewStateNotTheOld(): void {
		$before = OrEntityFactory::make(['id' => 'obj-1', 'title' => 'Before'], 'lesson');
		$after  = OrEntityFactory::make(['id' => 'obj-1', 'title' => 'After'], 'lesson');

		$write = new SchemaWrite(event: new ObjectUpdatingEvent($after, $before), slug: 'lesson');

		$this->assertSame($after, $write->entity());
		$this->assertNotSame($before, $write->entity());
	}//end testAnUpdateHandsOverTheNewStateNotTheOld()
}//end class
