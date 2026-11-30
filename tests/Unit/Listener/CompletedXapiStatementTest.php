<?php

/**
 * Tests for CompletedXapiStatement's schema match.
 *
 * A real ObjectCreatedEvent carries numeric register and schema ids. The
 * gated schemaSlug()/registerSlug() hand those ids back while the default-off
 * listener_slug_contract gate is closed, so the match has to go through
 * guardSchemaSlug(), which resolves them whatever the gate says.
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

use OCA\Learniq\Listener\CompletedXapiStatement;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CompletedXapiStatement::fromEvent().
 */
class CompletedXapiStatementTest extends TestCase {

	/**
	 * A created event carrying a statement.
	 *
	 * @param array<string,mixed> $statement The statement.
	 *
	 * @return ObjectCreatedEvent
	 */
	private function created(array $statement): ObjectCreatedEvent {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($statement);
		$event = $this->createMock(ObjectCreatedEvent::class);
		$event->method('getObject')->willReturn($entity);

		return $event;
	}//end created()

	/**
	 * With the slug contract off, a completed statement still matches: the
	 * gated lookups answer the raw ids, the guard lookup answers the slug.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
	 */
	public function testACompletedStatementMatchesWhileTheSlugContractIsOff(): void {
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('registerSlug')->willReturn('27');
		$resolver->method('schemaSlug')->willReturn('52');
		$resolver->method('guardSchemaSlug')->willReturn('xapi-statement');

		$statement = ['id' => 'st-1', 'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed']];

		self::assertSame($statement, CompletedXapiStatement::fromEvent(event: $this->created($statement), schemaResolver: $resolver));
	}//end testACompletedStatementMatchesWhileTheSlugContractIsOff()

	/**
	 * Another register's object, for which the guard lookup answers '', and
	 * another learniq schema both match nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
	 */
	public function testOtherRegistersAndSchemasMatchNothing(): void {
		$statement = ['id' => 'st-1', 'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/completed']];
		foreach (['', 'lesson'] as $slug) {
			$resolver = $this->createMock(ListenerSchemaResolver::class);
			$resolver->method('guardSchemaSlug')->willReturn($slug);

			self::assertNull(CompletedXapiStatement::fromEvent(event: $this->created($statement), schemaResolver: $resolver), "guard slug '$slug'");
		}
	}//end testOtherRegistersAndSchemasMatchNothing()
}//end class
