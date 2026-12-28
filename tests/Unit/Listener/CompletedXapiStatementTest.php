<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\CompletedXapiStatement;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Only the creation of a Learniq xAPI statement with a completion verb is a follow-up.
 *
 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
 */
#[CoversClass(\OCA\Learniq\Listener\CompletedXapiStatement::class)]
class CompletedXapiStatementTest extends TestCase {

	private const COMPLETED = 'http://adlnet.gov/expapi/verbs/completed';

	/**
	 * A resolver answering the given slug for every entity.
	 *
	 * @param string $slug The guard slug.
	 *
	 * @return ListenerSchemaResolverInterface
	 */
	private function resolver(string $slug): ListenerSchemaResolverInterface {
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		$resolver->method('guardSchemaSlug')->willReturn($slug);

		return $resolver;
	}//end resolver()

	/**
	 * The statement row of a completed or passed verb is returned.
	 *
	 * @return void
	 */
	public function testCompletionVerbsReturnTheStatement(): void {
		foreach (['completed', 'passed'] as $verb) {
			$row   = ['id' => 's1', 'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/' . $verb]];
			$event = new ObjectCreatedEvent(OrEntityFactory::make($row, 'xapi-statement'));

			$statement = (new CompletedXapiStatement())->fromEvent(event: $event, schemaResolver: $this->resolver(slug: 'xapi-statement'));

			self::assertIsArray(actual: $statement);
			self::assertSame(expected: $row['verb'], actual: $statement['verb']);
		}
	}//end testCompletionVerbsReturnTheStatement()

	/**
	 * Another verb is no completion.
	 *
	 * @return void
	 */
	public function testOtherVerbIsIgnored(): void {
		$row   = ['id' => 's1', 'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/attempted']];
		$event = new ObjectCreatedEvent(OrEntityFactory::make($row, 'xapi-statement'));

		self::assertNull(actual: (new CompletedXapiStatement())->fromEvent(event: $event, schemaResolver: $this->resolver(slug: 'xapi-statement')));
	}//end testOtherVerbIsIgnored()

	/**
	 * A statement without a verb is ignored.
	 *
	 * @return void
	 */
	public function testMissingVerbIsIgnored(): void {
		$event = new ObjectCreatedEvent(OrEntityFactory::make(['id' => 's1'], 'xapi-statement'));

		self::assertNull(actual: (new CompletedXapiStatement())->fromEvent(event: $event, schemaResolver: $this->resolver(slug: 'xapi-statement')));
	}//end testMissingVerbIsIgnored()

	/**
	 * An object of another schema, or outside Learniq's register (empty slug), is ignored.
	 *
	 * @return void
	 */
	public function testOtherSchemaIsIgnored(): void {
		$row   = ['id' => 's1', 'verb' => ['id' => self::COMPLETED]];
		$event = new ObjectCreatedEvent(OrEntityFactory::make($row, 'enrolment'));

		self::assertNull(actual: (new CompletedXapiStatement())->fromEvent(event: $event, schemaResolver: $this->resolver(slug: 'enrolment')));
		self::assertNull(actual: (new CompletedXapiStatement())->fromEvent(event: $event, schemaResolver: $this->resolver(slug: '')));
	}//end testOtherSchemaIsIgnored()

	/**
	 * An event that is not an object creation is ignored without asking the resolver.
	 *
	 * @return void
	 */
	public function testOtherEventIsIgnored(): void {
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		$resolver->expects(self::never())->method('guardSchemaSlug');

		self::assertNull(actual: (new CompletedXapiStatement())->fromEvent(event: new Event(), schemaResolver: $resolver));
	}//end testOtherEventIsIgnored()

	/**
	 * The dedupe key joins the kind and the statement id, falling back to the uuid.
	 *
	 * @return void
	 */
	public function testDedupeKeyUsesIdThenUuid(): void {
		self::assertSame(expected: 'xp|s1', actual: (new CompletedXapiStatement())->dedupeKey(kind: 'xp', statement: ['id' => 's1', 'uuid' => 'u1']));
		self::assertSame(expected: 'xp|u1', actual: (new CompletedXapiStatement())->dedupeKey(kind: 'xp', statement: ['uuid' => 'u1']));
		self::assertNull(actual: (new CompletedXapiStatement())->dedupeKey(kind: 'xp', statement: ['id' => '']));
		self::assertNull(actual: (new CompletedXapiStatement())->dedupeKey(kind: 'xp', statement: []));
	}//end testDedupeKeyUsesIdThenUuid()
}//end class
