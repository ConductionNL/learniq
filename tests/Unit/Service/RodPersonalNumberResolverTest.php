<?php

/**
 * Learniq RodPersonalNumberResolver tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\RodPersonalNumberResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The personal number a school advice carries, read from the learner profile.
 */
#[CoversClass(\OCA\Learniq\Service\RodPersonalNumberResolver::class)]
class RodPersonalNumberResolverTest extends TestCase {

	private const NONE = ['persoonsgebondenNummer' => null, 'persoonsgebondenNummerType' => null];

	/**
	 * Valid and invalid numbers by type, including the eleven-proof edge cases.
	 *
	 * @return array<string, array{string, string, bool}>
	 */
	public static function numbers(): array {
		return [
			'valid bsn'                 => ['111222333', 'bsn', true],
			'bsn fails the eleven-proof' => ['111222334', 'bsn', false],
			'all-zero bsn'              => ['000000000', 'bsn', false],
			'valid onderwijsnummer'     => ['100000004', 'onderwijsnummer', true],
			'bsn is no onderwijsnummer' => ['111222333', 'onderwijsnummer', false],
			'onderwijsnummer is no bsn' => ['100000004', 'bsn', false],
			'too short'                 => ['11122233', 'bsn', false],
			'not digits'                => ['11122233a', 'bsn', false],
			'unknown type'              => ['111222333', 'passport', false],
		];
	}//end numbers()

	/**
	 * The check accepts exactly the numbers valid for their type.
	 *
	 * @param string $number   The number.
	 * @param string $type     The number type.
	 * @param bool   $expected Whether it is valid.
	 *
	 * @return void
	 */
	#[DataProvider('numbers')]
	public function testIsValid(string $number, string $type, bool $expected): void {
		self::assertSame($expected, RodPersonalNumberResolver::isValid($number, $type));
	}//end testIsValid()

	/**
	 * An empty profile id is answered without a read.
	 *
	 * @return void
	 */
	public function testEmptyProfileIdReadsNothing(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('find');

		self::assertSame(self::NONE, $this->resolver($objects)->forProfile('', 't1'));
	}//end testEmptyProfileIdReadsNothing()

	/**
	 * A profile with a valid bsn yields the number and the DUO type name.
	 *
	 * @return void
	 */
	public function testProfileWithValidBsn(): void {
		$objects = $this->createStub(ObjectService::class);
		$objects->method('find')->willReturn(OrEntityFactory::make(
			['personalNumber' => '111222333', 'tenant_id' => 't1'],
			'learner-profile'
		));

		self::assertSame(
			['persoonsgebondenNummer' => '111222333', 'persoonsgebondenNummerType' => 'burgerservicenummer'],
			$this->resolver($objects)->forProfile('p-1', 't1')
		);
	}//end testProfileWithValidBsn()

	/**
	 * The number type defaults to bsn and an onderwijsnummer maps to its DUO name.
	 *
	 * @return void
	 */
	public function testOnderwijsnummerTypeIsMapped(): void {
		$objects = $this->createStub(ObjectService::class);
		$objects->method('find')->willReturn(OrEntityFactory::make(
			['personalNumber' => '100000004', 'personalNumberType' => 'onderwijsnummer'],
			'learner-profile'
		));

		self::assertSame(
			['persoonsgebondenNummer' => '100000004', 'persoonsgebondenNummerType' => 'onderwijsnummer'],
			$this->resolver($objects)->forProfile('p-1', '')
		);
	}//end testOnderwijsnummerTypeIsMapped()

	/**
	 * A profile of another tenant, a missing profile and an invalid number all give none.
	 *
	 * @return void
	 */
	public function testForeignTenantMissingAndInvalidGiveNone(): void {
		$foreign = $this->createStub(ObjectService::class);
		$foreign->method('find')->willReturn(OrEntityFactory::make(
			['personalNumber' => '111222333', 'tenant_id' => 'other'],
			'learner-profile'
		));
		self::assertSame(self::NONE, $this->resolver($foreign)->forProfile('p-1', 't1'));

		$missing = $this->createStub(ObjectService::class);
		$missing->method('find')->willReturn(null);
		self::assertSame(self::NONE, $this->resolver($missing)->forProfile('p-1', 't1'));

		$invalid = $this->createStub(ObjectService::class);
		$invalid->method('find')->willReturn(OrEntityFactory::make(['personalNumber' => '123'], 'learner-profile'));
		self::assertSame(self::NONE, $this->resolver($invalid)->forProfile('p-1', ''));
	}//end testForeignTenantMissingAndInvalidGiveNone()

	/**
	 * A failing read is logged and answered with none.
	 *
	 * @return void
	 */
	public function testReadFailureIsLoggedAndGivesNone(): void {
		$objects = $this->createStub(ObjectService::class);
		$objects->method('find')->willThrowException(new RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');

		self::assertSame(self::NONE, (new RodPersonalNumberResolver($objects, $logger))->forProfile('p-1', ''));
	}//end testReadFailureIsLoggedAndGivesNone()

	/**
	 * An empty Nextcloud user id is answered without a read.
	 *
	 * @return void
	 */
	public function testEmptyLearnerIdReadsNothing(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->never())->method('findAll');

		self::assertSame(self::NONE, $this->resolver($objects)->forLearner('', 't1'));
	}//end testEmptyLearnerIdReadsNothing()

	/**
	 * The learner lookup filters on the user and tenant and reads a plain row.
	 *
	 * @return void
	 */
	public function testLearnerLookupFiltersAndReadsRow(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('findAll')
			->with($this->callback(static function (array $config): bool {
				return $config['limit'] === 1
					&& $config['filters']['ncUserId'] === 'alice'
					&& $config['filters']['tenant_id'] === 't1'
					&& $config['filters']['schema'] === 'learner-profile';
			}))
			->willReturn([['personalNumber' => '111222333', 'tenant_id' => 't1']]);

		self::assertSame(
			['persoonsgebondenNummer' => '111222333', 'persoonsgebondenNummerType' => 'burgerservicenummer'],
			$this->resolver($objects)->forLearner('alice', 't1')
		);
	}//end testLearnerLookupFiltersAndReadsRow()

	/**
	 * Without a tenant the filter carries none, and no rows or a failure give none.
	 *
	 * @return void
	 */
	public function testLearnerLookupWithoutTenantNoRowsAndFailure(): void {
		$noTenant = $this->createMock(ObjectService::class);
		$noTenant->expects($this->once())->method('findAll')
			->with($this->callback(static fn (array $config): bool => array_key_exists('tenant_id', $config['filters']) === false))
			->willReturn([]);
		self::assertSame(self::NONE, $this->resolver($noTenant)->forLearner('alice', ''));

		$failing = $this->createStub(ObjectService::class);
		$failing->method('findAll')->willThrowException(new RuntimeException('down'));
		self::assertSame(self::NONE, $this->resolver($failing)->forLearner('alice', ''));
	}//end testLearnerLookupWithoutTenantNoRowsAndFailure()

	/**
	 * A found entity result is serialised before the number is read.
	 *
	 * @return void
	 */
	public function testLearnerLookupReadsAnEntityResult(): void {
		$objects = $this->createStub(ObjectService::class);
		$objects->method('findAll')->willReturn([
			OrEntityFactory::make(['personalNumber' => '111222333'], 'learner-profile'),
		]);

		self::assertSame('111222333', $this->resolver($objects)->forLearner('alice', '')['persoonsgebondenNummer']);
	}//end testLearnerLookupReadsAnEntityResult()

	/**
	 * Build the resolver around a mocked object service.
	 *
	 * @param ObjectService $objects The object service.
	 *
	 * @return RodPersonalNumberResolver
	 */
	private function resolver(ObjectService $objects): RodPersonalNumberResolver {
		return new RodPersonalNumberResolver($objects, $this->createStub(LoggerInterface::class));
	}//end resolver()
}//end class
