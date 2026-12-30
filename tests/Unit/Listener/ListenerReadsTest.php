<?php

/**
 * The shared listener reads: the schema slug of an entity and one register object as a row
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\ListenerReads;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The reads say which flags each read and write passes, and never break another app's write.
 */
class ListenerReadsTest extends TestCase {

	/**
	 * A listener that holds the three collaborators the trait expects, exposing its private reads.
	 *
	 * @param ObjectService                 $objects  The object service.
	 * @param ListenerSchemaResolverInterface $resolver The schema resolver.
	 * @param LoggerInterface               $logger   The logger.
	 *
	 * @return object The listener.
	 */
	private function listener(ObjectService $objects, ListenerSchemaResolverInterface $resolver, LoggerInterface $logger): object {
		return new class($objects, $resolver, $logger) {
			use ListenerReads;

			/**
			 * Constructor.
			 *
			 * @param ObjectService                   $objectService The object service.
			 * @param ListenerSchemaResolverInterface $schemaResolver The schema resolver.
			 * @param LoggerInterface                 $logger        The logger.
			 */
			public function __construct(
				private readonly ObjectService $objectService,
				private readonly ListenerSchemaResolverInterface $schemaResolver,
				private readonly LoggerInterface $logger,
			) {
			}//end __construct()

			/**
			 * Call a private read of the trait by name.
			 *
			 * @param string $method The method.
			 * @param mixed  ...$args The arguments.
			 *
			 * @return mixed
			 */
			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}//end call()
		};
	}//end listener()

	/**
	 * A listener over mocks the test can tune.
	 *
	 * @param ObjectService|null                   $objects  The object service.
	 * @param ListenerSchemaResolverInterface|null $resolver The schema resolver.
	 * @param LoggerInterface|null                 $logger   The logger.
	 *
	 * @return object The listener.
	 */
	private function over(?ObjectService $objects=null, ?ListenerSchemaResolverInterface $resolver=null, ?LoggerInterface $logger=null): object {
		return $this->listener(
			objects: ($objects ?? $this->createStub(type: ObjectService::class)),
			resolver: ($resolver ?? $this->createStub(type: ListenerSchemaResolverInterface::class)),
			logger: ($logger ?? $this->createStub(type: LoggerInterface::class))
		);
	}//end over()

	/**
	 * The slug is the resolver's, as text.
	 *
	 * @return void
	 */
	public function testTheGuardSlugIsTheResolversAnswer(): void {
		$entity   = OrEntityFactory::make(data: ['id' => 'x'], schema: 'course');
		$resolver = $this->createMock(type: ListenerSchemaResolverInterface::class);
		$resolver->expects($this->once())->method('guardSchemaSlug')->with($entity)->willReturn('course');

		$this->assertSame(expected: 'course', actual: $this->over(resolver: $resolver)->call('guardSlugOrEmpty', $entity));
	}//end testTheGuardSlugIsTheResolversAnswer()

	/**
	 * A resolver that fails means the schema is unknown, and the write goes on.
	 *
	 * @return void
	 */
	public function testAFailingResolverGivesAnEmptySlug(): void {
		$resolver = $this->createStub(type: ListenerSchemaResolverInterface::class);
		$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('no schema'));

		$this->assertSame(expected: '', actual: $this->over(resolver: $resolver)->call('guardSlugOrEmpty', OrEntityFactory::make(data: ['id' => 'x'])));
	}//end testAFailingResolverGivesAnEmptySlug()

	/**
	 * A checked read asks with the register and schema and gives the object as a row; a missing one gives null.
	 *
	 * @return void
	 */
	public function testFindRowReadsWithRightsAndGivesTheRow(): void {
		$seen    = [];
		$objects = $this->createStub(type: ObjectService::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, $options = null, bool $_rbac = true, bool $_multitenancy = true) use (&$seen): ?ObjectEntity {
				$seen[] = [$id, $options->register, $options->schema, $_rbac, $_multitenancy];
				if ($id === 'gone') {
					return null;
				}

				return OrEntityFactory::make(data: ['id' => 'c-1', 'name' => 'Maths']);
			}
		);
		$listener = $this->over(objects: $objects);

		$row = $listener->call('findRow', 'learniq', 'course', 'c-1');
		$this->assertSame(expected: 'Maths', actual: $row['name']);
		$this->assertNull(actual: $listener->call('findRow', 'learniq', 'course', 'gone'));
		$this->assertSame(expected: ['c-1', 'learniq', 'course', true, true], actual: $seen[0]);
	}//end testFindRowReadsWithRightsAndGivesTheRow()

	/**
	 * An unchecked read skips rights only, and a failing read is logged under the caller's label and gives null.
	 *
	 * @return void
	 */
	public function testFindRowUncheckedSkipsRightsAndSurvivesAFailure(): void {
		$flags   = [];
		$objects = $this->createStub(type: ObjectService::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, $options = null, bool $_rbac = true, bool $_multitenancy = true) use (&$flags): ?ObjectEntity {
				$flags[] = [$_rbac, $_multitenancy];
				if ($id === 'boom') {
					throw new RuntimeException('denied');
				}

				return OrEntityFactory::make(data: ['id' => $id]);
			}
		);
		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'[Gate] {schema} {id} not readable: {msg}',
			['schema' => 'course', 'id' => 'boom', 'msg' => 'denied']
		);
		$listener = $this->over(objects: $objects, logger: $logger);

		$this->assertSame(expected: 'ok', actual: $listener->call('findRowUnchecked', 'learniq', 'course', 'ok', 'Gate')['id']);
		$this->assertNull(actual: $listener->call('findRowUnchecked', 'learniq', 'course', 'boom', 'Gate'));
		$this->assertSame(expected: [false, true], actual: $flags[0]);
	}//end testFindRowUncheckedSkipsRightsAndSurvivesAFailure()

	/**
	 * A system read skips rights and tenancy, and an empty id is not even looked up.
	 *
	 * @return void
	 */
	public function testFindRowAsSystemSkipsRightsAndTenancyAndRefusesAnEmptyId(): void {
		$flags   = [];
		$objects = $this->createStub(type: ObjectService::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, $options = null, bool $_rbac = true, bool $_multitenancy = true) use (&$flags): ?ObjectEntity {
				$flags[] = [$id, $_rbac, $_multitenancy];
				if ($id === 'none') {
					return null;
				}

				return OrEntityFactory::make(data: ['id' => $id]);
			}
		);
		$listener = $this->over(objects: $objects);

		$this->assertNull(actual: $listener->call('findRowAsSystem', 'learniq', 'course', ''));
		$this->assertSame(expected: [], actual: $flags);
		$this->assertNull(actual: $listener->call('findRowAsSystem', 'learniq', 'course', 'none'));
		$this->assertSame(expected: 'c-9', actual: $listener->call('findRowAsSystem', 'learniq', 'course', 'c-9')['id']);
		$this->assertSame(expected: [['none', false, false], ['c-9', false, false]], actual: $flags);
	}//end testFindRowAsSystemSkipsRightsAndTenancyAndRefusesAnEmptyId()

	/**
	 * An unchecked entity read gives the entity itself and skips rights only.
	 *
	 * @return void
	 */
	public function testFindEntityUncheckedGivesTheEntity(): void {
		$entity  = OrEntityFactory::make(data: ['id' => 'e-1']);
		$objects = $this->createMock(type: ObjectService::class);
		$objects->expects($this->once())->method('find')->willReturnCallback(
			function (int|string $id, $options = null, bool $_rbac = true, bool $_multitenancy = true) use ($entity): ObjectEntity {
				$this->assertFalse(condition: $_rbac);
				$this->assertTrue(condition: $_multitenancy);
				return $entity;
			}
		);

		$this->assertSame(expected: $entity, actual: $this->over(objects: $objects)->call('findEntityUnchecked', 'learniq', 'course', 'e-1'));
	}//end testFindEntityUncheckedGivesTheEntity()

	/**
	 * Every write names its register and schema, and each variant skips exactly the checks it names.
	 *
	 * @return void
	 */
	public function testTheWritesNameTheirTargetAndSkipOnlyTheirChecks(): void {
		$saves   = [];
		$objects = $this->createStub(type: ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, $options = null, bool $_rbac = true, bool $_multitenancy = true) use (&$saves): ObjectEntity {
				$saves[] = [$options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy];
				return OrEntityFactory::make(data: ['id' => 'saved', 'saved' => true]);
			}
		);
		$listener = $this->over(objects: $objects);

		$listener->call('saveRow', ['a' => 1], 'learniq', 'course');
		$listener->call('saveRowAsSystem', ['a' => 1], 'learniq', 'course');
		$listener->call('saveRowWithUuidUnchecked', ['a' => 1], 'learniq', 'course', 'u-1');

		$this->assertSame(expected: [
				['learniq', 'course', null, true, true],
				['learniq', 'course', null, false, false],
				['learniq', 'course', 'u-1', false, true],
			], actual: $saves);
	}//end testTheWritesNameTheirTargetAndSkipOnlyTheirChecks()

	/**
	 * A returning save gives the saved object as a row.
	 *
	 * @return void
	 */
	public function testSaveRowReturningGivesTheSavedRow(): void {
		$objects = $this->createStub(type: ObjectService::class);
		$objects->method('saveObject')->willReturn(OrEntityFactory::make(data: ['id' => 'saved', 'saved' => true]));

		$row = $this->over(objects: $objects)->call('saveRowReturning', ['a' => 1], 'learniq', 'course');

		$this->assertTrue(condition: $row['saved']);
	}//end testSaveRowReturningGivesTheSavedRow()
}//end class
