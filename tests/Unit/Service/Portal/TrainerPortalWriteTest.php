<?php
/**
 * Learniq TrainerPortalWrite tests
 *
 * The shared reads, writes and assurance checks behind a trainer portal write.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/bpv/spec.md
 */

declare(strict_types=1);


declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\PortalOutcome;
use OCA\Learniq\Service\Portal\Support\TrainerPortalWrite;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for the shared trainer portal write helpers.
 *
 * @spec openspec/specs/bpv/spec.md
 */
#[CoversClass(TrainerPortalWrite::class)]
#[UsesClass(\OCA\Learniq\Service\Portal\PortalOutcome::class)]
#[UsesClass(\OCA\Learniq\Support\ObjectRow::class)]
class TrainerPortalWriteTest extends TestCase {

	/**
	 * A concrete write that exposes the protected helpers.
	 *
	 * @param ObjectService   $objects The object service.
	 * @param LoggerInterface $logger  The logger.
	 *
	 * @return TrainerPortalWrite
	 */
	private function sut(ObjectService $objects, LoggerInterface $logger): TrainerPortalWrite {
		return new class($objects, $this->createMock(IAppConfig::class), $logger) extends TrainerPortalWrite {

			public function assurance(string $trust): string {
				return $this->assuranceOf($trust);
			}

			public function floor(string $assurance, string $floor): ?PortalOutcome {
				return $this->belowFloor($assurance, $floor);
			}

			public function save(string $schema, array $object): array {
				return $this->store($schema, $object);
			}

			public function list(string $schema, array $config): array {
				return $this->rows($schema, $config);
			}

			public function one(string $schema, string $id): ?array {
				return $this->row($schema, $id);
			}

			public function fail(\Throwable $e): PortalOutcome {
				return $this->downstream($e);
			}
		};
	}//end sut()

	/**
	 * A portal trust maps onto the eIDAS ladder; anything unknown is basic.
	 *
	 * @return void
	 */
	public function testAssuranceOfMapsTrustToTheLadder(): void {
		$sut = $this->sut($this->createMock(ObjectService::class), $this->createMock(LoggerInterface::class));

		$this->assertSame('basic', $sut->assurance('low'));
		$this->assertSame('substantial', $sut->assurance('substantial'));
		$this->assertSame('high', $sut->assurance('high'));
		$this->assertSame('basic', $sut->assurance('martian'));
	}//end testAssuranceOfMapsTrustToTheLadder()

	/**
	 * A session at or above the floor passes; below it, 403 naming the required level.
	 *
	 * @return void
	 */
	public function testBelowFloorRefusesOnlyBelowTheFloor(): void {
		$sut = $this->sut($this->createMock(ObjectService::class), $this->createMock(LoggerInterface::class));

		$this->assertNull($sut->floor('substantial', 'substantial'));
		$this->assertNull($sut->floor('high', 'basic'));
		$this->assertNull($sut->floor('basic', 'none'));

		$refusal = $sut->floor('basic', 'substantial');
		$this->assertInstanceOf(PortalOutcome::class, $refusal);
		$this->assertSame(403, $refusal->status);
		$this->assertSame(['error' => 'assurance_too_low', 'required' => 'substantial'], $refusal->body);
		$this->assertSame('assurance-too-low', $refusal->reason);

		$this->assertSame(403, $sut->floor('none', 'basic')?->status);
	}//end testBelowFloorRefusesOnlyBelowTheFloor()

	/**
	 * An unknown floor counts as basic, an unknown assurance as none.
	 *
	 * @return void
	 */
	public function testUnknownLevelsFallBackToBasicFloorAndNoneAssurance(): void {
		$sut = $this->sut($this->createMock(ObjectService::class), $this->createMock(LoggerInterface::class));

		$this->assertNull($sut->floor('basic', 'galactic'));
		$this->assertSame(403, $sut->floor('mystery', 'galactic')?->status);
	}//end testUnknownLevelsFallBackToBasicFloorAndNoneAssurance()

	/**
	 * rows() adds the register and schema to the caller's filters, as the system.
	 *
	 * @return void
	 */
	public function testRowsScopesTheFiltersAndReturnsPlainRows(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('findAll')->with(
			config: ['filters' => ['status' => 'open', 'register' => 'learniq', 'schema' => 'pok'], 'limit' => 5],
			_rbac: false,
			_multitenancy: false
		)->willReturn([['id' => 'a'], new class implements \JsonSerializable {

			public function jsonSerialize(): array {
				return ['id' => 'b'];
			}
		}, 'junk']);

		$rows = $this->sut($objects, $this->createMock(LoggerInterface::class))->list('pok', ['filters' => ['status' => 'open'], 'limit' => 5]);

		$this->assertSame([['id' => 'a'], ['id' => 'b'], []], $rows);
	}//end testRowsScopesTheFiltersAndReturnsPlainRows()

	/**
	 * A caller's own register or schema filter cannot widen the read.
	 *
	 * @return void
	 */
	public function testRowsOverridesACallersRegisterAndSchemaFilter(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('findAll')->with(
			config: ['filters' => ['register' => 'learniq', 'schema' => 'pok']],
			_rbac: false,
			_multitenancy: false
		)->willReturn([]);

		$this->sut($objects, $this->createMock(LoggerInterface::class))->list('pok', ['filters' => ['register' => 'other', 'schema' => 'secret']]);
	}//end testRowsOverridesACallersRegisterAndSchemaFilter()

	/**
	 * row() asks for one id and returns only the row whose id or uuid matches.
	 *
	 * @return void
	 */
	public function testRowReturnsTheMatchingRowByIdOrUuidElseNull(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config): array {
				return ($config['ids'] === ['u-2']) ? [['uuid' => 'u-2', 'n' => 1]] : [['id' => 'other']];
			}
		);
		$sut = $this->sut($objects, $this->createMock(LoggerInterface::class));

		$this->assertSame(['uuid' => 'u-2', 'n' => 1], $sut->one('pok', 'u-2'));
		$this->assertNull($sut->one('pok', 'u-9'));
	}//end testRowReturnsTheMatchingRowByIdOrUuidElseNull()

	/**
	 * store() saves as the system into the learniq register and returns the row.
	 *
	 * @return void
	 */
	public function testStoreSavesAsTheSystemAndReturnsTheRow(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'saved']);
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('saveObject')->with(
			$this->identicalTo(['x' => 1]),
			$this->callback(
				static fn ($options): bool => (
					$options->target->register === 'learniq' && $options->target->schema === 'pok'
				)
			),
			false,
			false
		)->willReturn($entity);

		$this->assertSame(['id' => 'saved'], $this->sut($objects, $this->createMock(LoggerInterface::class))->save('pok', ['x' => 1]));
	}//end testStoreSavesAsTheSystemAndReturnsTheRow()

	/**
	 * A refused write is logged and answered 502 without OpenRegister's detail.
	 *
	 * @return void
	 */
	public function testDownstreamLogsAndHidesTheDetail(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('A portal trainer write failed'),
			$this->callback(static fn (array $ctx): bool => ($ctx['msg'] === 'secret detail'))
		);

		$outcome = $this->sut($this->createMock(ObjectService::class), $logger)->fail(new RuntimeException('secret detail'));

		$this->assertSame(502, $outcome->status);
		$this->assertSame(['error' => 'downstream_error'], $outcome->body);
		$this->assertSame('downstream', $outcome->reason);
	}//end testDownstreamLogsAndHidesTheDetail()
}//end class
