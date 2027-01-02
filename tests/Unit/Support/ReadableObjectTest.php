<?php

/**
 * Unit tests for ReadableObject.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use PHPUnit\Framework\Attributes\CoversTrait;
use OCA\Learniq\Support\ReadableObject;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * ReadableObject.
 */
#[CoversTrait(\OCA\Learniq\Support\ReadableObject::class)]
class ReadableObjectTest extends TestCase {

	/**
	 * A host over the given object service, exposing the trait's private step.
	 *
	 * @param ObjectService $objectService The object service.
	 *
	 * @return object
	 */
	private static function host(ObjectService $objectService): object {
		return new class ($objectService) {
			use ReadableObject;

			public function __construct(private readonly ObjectService $objectService) {
			}

			public function read(string $id, string $schema): ?array {
				return $this->readable(id: $id, schema: $schema);
			}
		};
	}//end host()

	/**
	 * A found object is read from the learniq register and schema, as its data.
	 *
	 * @return void
	 */
	public function testAFoundObjectIsItsData(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'c-1', 'name' => 'Wiskunde']);
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('find')
			->with(
				'c-1',
				$this->callback(static fn (ObjectFindOptions $options): bool => $options->register === 'learniq' && $options->schema === 'course')
			)
			->willReturn($entity);

		$this->assertSame(['id' => 'c-1', 'name' => 'Wiskunde'], self::host($objectService)->read('c-1', 'course'));
	}//end testAFoundObjectIsItsData()

	/**
	 * An empty id reads nothing, and a failing read is null.
	 *
	 * @return void
	 */
	public function testAnEmptyIdOrAFailedReadIsNull(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('find')->willThrowException(new RuntimeException('denied'));
		$host = self::host($objectService);

		$this->assertNull($host->read('', 'course'));
		$this->assertNull($host->read('c-1', 'course'));
	}//end testAnEmptyIdOrAFailedReadIsNull()
}//end class
