<?php

/**
 * Tests for SavesInSchema: the save variants differ in RBAC, tenancy, uuid and actor.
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
 * @spec openspec/specs/course-evaluation-answering/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use OCA\Learniq\Support\SavesInSchema;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SavesInSchema.
 */
#[CoversTrait(\OCA\Learniq\Support\SavesInSchema::class)]
class SavesInSchemaTest extends TestCase {

	/**
	 * The last save the probe made: object, options, rbac and multitenancy flags.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved = [];

	/**
	 * A probe exposing the trait over an object service that records each save.
	 *
	 * @return object
	 */
	private function probe(): object {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options, bool $_rbac=true, bool $_multitenancy=true): ObjectEntity {
				$this->saved = ['object' => $object, 'options' => $options, 'rbac' => $_rbac, 'tenancy' => $_multitenancy];

				return new ObjectEntity();
			}
		);

		return new class($objects) {
			use SavesInSchema;

			public function __construct(public ObjectService $objectService) {
			}

			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end probe()

	/**
	 * Every variant saves into the named register and schema.
	 *
	 * @return void
	 */
	public function testEveryVariantTargetsTheNamedRegisterAndSchema(): void {
		$probe = $this->probe();

		foreach (['saveInSchema', 'saveInSchemaUnchecked', 'saveInSchemaAsSystem', 'storeInSchemaAsSystem'] as $method) {
			$probe->call($method, ['a' => 1], 'learniq', 'course');

			self::assertSame(['a' => 1], $this->saved['object'], $method);
			self::assertSame('learniq', $this->saved['options']->target->register, $method);
			self::assertSame('course', $this->saved['options']->target->schema, $method);
		}
	}//end testEveryVariantTargetsTheNamedRegisterAndSchema()

	/**
	 * The plain save keeps RBAC and tenancy on; unchecked turns RBAC off only; system turns both off.
	 *
	 * @return void
	 */
	public function testVariantsDifferInRbacAndTenancy(): void {
		$probe = $this->probe();

		$probe->call('saveInSchema', [], 'learniq', 'course');
		self::assertTrue($this->saved['rbac']);
		self::assertTrue($this->saved['tenancy']);

		$probe->call('saveInSchemaUnchecked', [], 'learniq', 'course');
		self::assertFalse($this->saved['rbac']);
		self::assertTrue($this->saved['tenancy']);

		$probe->call('saveInSchemaAsSystem', [], 'learniq', 'course');
		self::assertFalse($this->saved['rbac']);
		self::assertFalse($this->saved['tenancy']);

		$probe->call('storeInSchemaAsSystem', [], 'learniq', 'course');
		self::assertFalse($this->saved['rbac']);
		self::assertFalse($this->saved['tenancy']);
	}//end testVariantsDifferInRbacAndTenancy()

	/**
	 * The uuid variants pass the uuid; the unowned one also marks the actor unowned and skips tenancy.
	 *
	 * @return void
	 */
	public function testUuidVariantsPassTheUuid(): void {
		$probe = $this->probe();

		$probe->call('saveInSchemaWithUuidUnchecked', [], 'learniq', 'course', 'u-1');
		self::assertSame('u-1', $this->saved['options']->uuid);
		self::assertFalse($this->saved['rbac']);
		self::assertTrue($this->saved['tenancy']);

		$probe->call('storeUnownedWithUuidAsSystem', [], 'learniq', 'course', 'u-2');
		self::assertSame('u-2', $this->saved['options']->uuid);
		self::assertTrue($this->saved['options']->actor->unowned);
		self::assertFalse($this->saved['rbac']);
		self::assertFalse($this->saved['tenancy']);
	}//end testUuidVariantsPassTheUuid()

	/**
	 * The plain variants carry no uuid and an owned actor.
	 *
	 * @return void
	 */
	public function testPlainVariantsCarryNoUuid(): void {
		$this->probe()->call('saveInSchema', [], 'learniq', 'course');

		self::assertNull($this->saved['options']->uuid);
		self::assertFalse($this->saved['options']->actor->unowned);
	}//end testPlainVariantsCarryNoUuid()
}//end class
