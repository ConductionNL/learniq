<?php

/**
 * Tests for GuardedObjectLookup: resolving an object row and mapping lookup failures.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use OCA\Learniq\Support\FindOrNull;
use OCA\Learniq\Support\GuardedObjectLookup;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for GuardedObjectLookup.
 */
#[CoversClass(\OCA\Learniq\Support\GuardedObjectLookup::class)]
#[UsesClass(\OCA\Learniq\Support\FindOrNull::class)]
class GuardedObjectLookupTest extends TestCase {

	/**
	 * A probe class that exposes the trait's private methods over the given object service.
	 *
	 * @param ObjectService $objects The service the lookup reads through.
	 *
	 * @return object
	 */
	private function probe(ObjectService $objects): object {
		return new class($objects) {
			use FindOrNull;
			use GuardedObjectLookup;

			public function __construct(public ObjectService $objectService) {
			}

			public function resolve(string $id, string $schema): ?array {
				return $this->resolveObject(id: $id, schema: $schema);
			}

			public function asArray(mixed $object): array {
				return $this->toArray(object: $object);
			}

			public function item(string $id, string $schema): array|JSONResponse|null {
				return $this->itemOrBadGateway(itemId: $id, itemSchema: $schema);
			}
		};
	}//end probe()

	/**
	 * An object service whose find throws the given exception.
	 *
	 * @param \Throwable $exception What find throws.
	 *
	 * @return ObjectService
	 */
	private function failing(\Throwable $exception): ObjectService {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willThrowException($exception);

		return $objects;
	}//end failing()

	/**
	 * toArray passes arrays through, serialises entities and gives [] for anything else.
	 *
	 * @return void
	 */
	public function testToArrayHandlesArraysEntitiesAndOtherValues(): void {
		$probe = $this->probe($this->createMock(ObjectService::class));

		self::assertSame(['a' => 1], $probe->asArray(['a' => 1]));
		self::assertSame([], $probe->asArray('text'));
		self::assertSame([], $probe->asArray(null));
		self::assertIsArray($probe->asArray(new ObjectEntity()));
	}//end testToArrayHandlesArraysEntitiesAndOtherValues()

	/**
	 * A missing object resolves to null.
	 *
	 * @return void
	 */
	public function testMissingObjectResolvesToNull(): void {
		$probe = $this->probe($this->failing(new DoesNotExistException('gone')));

		self::assertNull($probe->resolve('x-1', 'course'));
	}//end testMissingObjectResolvesToNull()

	/**
	 * A found object resolves to its row.
	 *
	 * @return void
	 */
	public function testFoundObjectResolvesToItsRow(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn(new ObjectEntity());

		self::assertIsArray($this->probe($objects)->item('x-1', 'course'));
	}//end testFoundObjectResolvesToItsRow()

	/**
	 * A lookup failure becomes a 502 JSON response without leaking the cause.
	 *
	 * @return void
	 */
	public function testLookupFailureBecomesBadGateway(): void {
		$result = $this->probe($this->failing(new RuntimeException('db down')))->item('x-1', 'course');

		self::assertInstanceOf(JSONResponse::class, $result);
		self::assertSame(Http::STATUS_BAD_GATEWAY, $result->getStatus());
		self::assertSame(['error' => 'Failed to resolve the requested item'], $result->getData());
	}//end testLookupFailureBecomesBadGateway()

	/**
	 * An ambiguous lookup is rethrown, not hidden behind the 502.
	 *
	 * @return void
	 */
	public function testAmbiguousLookupIsRethrown(): void {
		$probe = $this->probe($this->failing(new MultipleObjectsReturnedException('two')));

		$this->expectException(MultipleObjectsReturnedException::class);
		$probe->item('x-1', 'course');
	}//end testAmbiguousLookupIsRethrown()
}//end class
