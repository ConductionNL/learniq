<?php

/**
 * RodSchoolAdviceComposer: the ROD school-advice record when the school, the
 * location or the advice itself is incomplete.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\RodPersonalNumberResolver;
use OCA\Learniq\Service\RodSchoolAdviceComposer;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The record a school advice becomes, around the gaps.
 */
#[CoversClass(\OCA\Learniq\Service\RodSchoolAdviceComposer::class)]
class RodSchoolAdviceComposerTest extends TestCase {

	/**
	 * The object service the composer reads.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The composer with a resolver that knows no personal number.
	 *
	 * @return RodSchoolAdviceComposer
	 */
	private function composer(): RodSchoolAdviceComposer {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$person = $this->createMock(originalClassName: RodPersonalNumberResolver::class);
		$person->method('forLearner')->willReturn(
			[RodPersonalNumberResolver::NUMBER_KEY => '123456789', RodPersonalNumberResolver::TYPE_KEY => 'BSN']
		);

		return new RodSchoolAdviceComposer(objectService: $this->objects, personalNumber: $person);
	}//end composer()

	/**
	 * Without a vestigingId the tenant's only location is used, a plain array row
	 * included; a school that cannot be read leaves its code empty.
	 *
	 * @return void
	 */
	public function testTheTenantsOnlyLocationIsUsedAndAnUnreadableSchoolIsEmpty(): void {
		$composer = $this->composer();
		$this->objects->expects($this->once())->method('findAll')
			->with(['filters' => ['register' => 'learniq', 'schema' => 'vestiging', 'tenant_id' => 't1'], 'limit' => 2], false, false)
			->willReturn([['schoolId' => 'sch-1', 'vestigingscode' => 'AB12CD', 'onderwijslocatiecode' => '123X456']]);
		$this->objects->expects($this->once())->method('find')->willThrowException(new RuntimeException('gone'));

		$record = $composer->compose(
			advice: ['id' => 'ab-cd', 'academicYear' => '2025-2026', 'definitiefAdviesLevel' => 'havo', 'definitiefAdviesDate' => '2026-03-01T10:00'],
			tenantId: 't1'
		);

		self::assertSame(expected: 'AB12CD', actual: $record['vestigingscode']);
		self::assertSame(expected: '123X456', actual: $record['onderwijslocatie']);
		self::assertNull(actual: $record['onderwijsaanbieder']);
		self::assertSame(expected: 'abcd', actual: $record['adviesvolgnummer']);
		self::assertSame(expected: '2026', actual: $record['adviesjaar']);
		self::assertSame(expected: 'HAVO', actual: $record['advies2']);
		self::assertSame(expected: '2026-03-01', actual: $record['advies2Datum']);
		self::assertSame(expected: '123456789', actual: $record['persoonsgebondenNummer']);
	}//end testTheTenantsOnlyLocationIsUsedAndAnUnreadableSchoolIsEmpty()

	/**
	 * A location search that fails gives no location; a malformed advice gives
	 * no sequence number, no year, and no half of the definitive pair.
	 *
	 * @return void
	 */
	public function testAFailedSearchAndAMalformedAdviceGiveNulls(): void {
		$composer = $this->composer();
		$this->objects->expects($this->once())->method('findAll')->willThrowException(new RuntimeException('down'));
		$this->objects->expects($this->never())->method('find');

		$record = $composer->compose(
			advice: ['id' => '--', 'academicYear' => '2025/26', 'definitiefAdviesLevel' => 'vwo', 'definitiefAdviesDate' => '1 maart'],
			tenantId: 't1'
		);

		self::assertNull(actual: $record['vestigingscode']);
		self::assertNull(actual: $record['adviesvolgnummer']);
		self::assertNull(actual: $record['adviesjaar']);
		self::assertNull(actual: $record['advies2'], message: 'advies2 goes as a pair or not at all');
		self::assertNull(actual: $record['advies2Datum']);
	}//end testAFailedSearchAndAMalformedAdviceGiveNulls()

	/**
	 * A location that is not found, or that belongs to another tenant, is empty.
	 *
	 * @return void
	 */
	public function testAMissingOrForeignLocationIsEmpty(): void {
		$composer = $this->composer();
		$foreign = OrEntityFactory::make(['id' => 'v-2', 'tenant_id' => 'other', 'vestigingscode' => 'ZZ99ZZ', 'schoolId' => 'sch-1'], 'vestiging');
		$this->objects->method('find')->willReturnOnConsecutiveCalls(null, $foreign);

		$missing = $composer->compose(advice: ['vestigingId' => 'v-1'], tenantId: 't1');
		$other = $composer->compose(advice: ['vestigingId' => 'v-2'], tenantId: 't1');

		self::assertNull(actual: $missing['vestigingscode']);
		self::assertNull(actual: $other['vestigingscode']);
		self::assertNull(actual: $other['onderwijsaanbieder']);
	}//end testAMissingOrForeignLocationIsEmpty()

	/**
	 * A tenant with two locations names none; a location of the tenant
	 * found by id gives its school's provider code.
	 *
	 * @return void
	 */
	public function testTwoLocationsNameNoneAndAnOwnLocationGivesItsSchool(): void {
		$composer = $this->composer();
		$this->objects->method('findAll')->willReturn([['vestigingscode' => 'AB12CD'], ['vestigingscode' => 'EF34GH']]);
		$this->objects->method('find')->willReturnCallback(
			static fn (int|string $id): \OCA\OpenRegister\Db\ObjectEntity => match ($id) {
				'v-1' => OrEntityFactory::make(['id' => 'v-1', 'tenant_id' => 't1', 'vestigingscode' => 'AB12CD', 'schoolId' => 'sch-1'], 'vestiging'),
				'sch-1' => OrEntityFactory::make(['id' => 'sch-1', 'tenant_id' => 't1', 'onderwijsaanbiedercode' => '123A456'], 'school'),
			}
		);

		$none = $composer->compose(advice: ['academicYear' => '2025-2026'], tenantId: 't1');
		self::assertNull(actual: $none['vestigingscode']);

		$own = $composer->compose(advice: ['vestigingId' => 'v-1'], tenantId: 't1');
		self::assertSame(expected: 'AB12CD', actual: $own['vestigingscode']);
		self::assertSame(expected: '123A456', actual: $own['onderwijsaanbieder']);
	}//end testTwoLocationsNameNoneAndAnOwnLocationGivesItsSchool()
}//end class
