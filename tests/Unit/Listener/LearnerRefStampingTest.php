<?php
/**
 * Learniq LearnerRefStamping tests
 *
 * The notes of one migrated privacy request: the marker line, an unmapped
 * kind, the description and the audit trail.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/grading/spec.md
 */

declare(strict_types=1);


declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\LearnerRefResolverInterface;
use OCA\Learniq\Listener\LearnerRefStamping;
use OCA\Learniq\Listener\SchemaWrite;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for the server-stamped learnerRef.
 *
 * @spec openspec/specs/grading/spec.md
 */
#[CoversClass(LearnerRefStamping::class)]
#[UsesClass(\OCA\Learniq\Listener\LearnerRefLookup::class)]
#[UsesClass(\OCA\Learniq\Listener\SchemaWrite::class)]
#[UsesClass(\OCA\Learniq\Listener\WrittenObject::class)]
class LearnerRefStampingTest extends TestCase {

	/**
	 * An entity whose stored object is the given data.
	 *
	 * @param array<string, mixed> $data The object.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($data);

		return $entity;
	}//end entity()

	/**
	 * A create write.
	 *
	 * @param array<string, mixed> $object   The object being created.
	 * @param array<string, mixed> $modified What earlier listeners already changed.
	 *
	 * @return SchemaWrite
	 */
	private function create(array $object, array $modified=[]): SchemaWrite {
		$event = new ObjectCreatingEvent($this->entity($object));
		$event->setModifiedData($modified);

		return new SchemaWrite($event, 'grade-entry');
	}//end create()

	/**
	 * An update write over an old and a new state.
	 *
	 * @param array<string, mixed>|null $old The old object, or null for none.
	 * @param array<string, mixed>      $new The new object.
	 *
	 * @return SchemaWrite
	 */
	private function update(?array $old, array $new): SchemaWrite {
		$event = new ObjectUpdatingEvent($this->entity($new), ($old === null ? null : $this->entity($old)));

		return new SchemaWrite($event, 'grade-entry');
	}//end update()

	/**
	 * The stamper over a resolver and logger.
	 *
	 * @param LearnerRefResolverInterface $resolver The resolver.
	 * @param LoggerInterface|null        $logger   The logger.
	 *
	 * @return LearnerRefStamping
	 */
	private function stamper(LearnerRefResolverInterface $resolver, ?LoggerInterface $logger=null): LearnerRefStamping {
		return new LearnerRefStamping($resolver, ($logger ?? $this->createMock(LoggerInterface::class)), 'GradeEntry');
	}//end stamper()

	/**
	 * The resolved profile uuid is stamped, keeping what earlier listeners set.
	 *
	 * @return void
	 */
	public function testStampResolvesInTheSessionTenant(): void {
		$resolver = $this->createMock(LearnerRefResolverInterface::class);
		$resolver->expects($this->once())->method('resolve')->with('lea')->willReturn('uuid-lea');
		$resolver->expects($this->never())->method('resolveInTenant');
		$write = $this->create(['learnerId' => 'lea', 'tenant_id' => 't1'], ['grade' => 7]);

		$this->stamper($resolver)->stamp($write);

		$this->assertSame(['grade' => 7, 'learnerRef' => 'uuid-lea'], $write->event->getModifiedData());
	}//end testStampResolvesInTheSessionTenant()

	/**
	 * No profile means a null learnerRef.
	 *
	 * @return void
	 */
	public function testStampWritesNullWhenNoProfileResolves(): void {
		$resolver = $this->createMock(LearnerRefResolverInterface::class);
		$resolver->method('resolve')->willReturn(null);
		$write = $this->create(['learnerId' => 'ghost']);

		$this->stamper($resolver)->stamp($write);

		$this->assertArrayHasKey('learnerRef', $write->event->getModifiedData());
		$this->assertNull($write->event->getModifiedData()['learnerRef']);
	}//end testStampWritesNullWhenNoProfileResolves()

	/**
	 * A learnerId a listener changed wins over the stored object's; a missing or non-string one is empty.
	 *
	 * @return void
	 */
	public function testStampPrefersTheModifiedLearnerIdAndTreatsNonStringsAsEmpty(): void {
		$resolver = $this->createMock(LearnerRefResolverInterface::class);
		$resolver->expects($this->exactly(3))->method('resolve')->willReturnCallback(
			static fn (string $id): ?string => ($id === '' ? null : 'ref-' . $id)
		);
		$stamper = $this->stamper($resolver);

		$first = $this->create(['learnerId' => 'old'], ['learnerId' => 'new']);
		$stamper->stamp($first);
		$this->assertSame('ref-new', $first->event->getModifiedData()['learnerRef']);

		$second = $this->create(['learnerId' => 42]);
		$stamper->stamp($second);
		$this->assertNull($second->event->getModifiedData()['learnerRef']);

		$third = new SchemaWrite(new ObjectCreatingEvent($this->entity([])), 'grade-entry');
		$stamper->stamp($third);
		$this->assertNull($third->event->getModifiedData()['learnerRef']);
	}//end testStampPrefersTheModifiedLearnerIdAndTreatsNonStringsAsEmpty()

	/**
	 * Stamping in the object's own tenant resolves there; without a tenant, in the session's.
	 *
	 * @return void
	 */
	public function testStampInOwnTenantUsesTheObjectsTenant(): void {
		$resolver = $this->createMock(LearnerRefResolverInterface::class);
		$resolver->expects($this->once())->method('resolveInTenant')->with('lea', 't9')->willReturn('uuid-t9');
		$resolver->expects($this->once())->method('resolve')->with('bob')->willReturn('uuid-bob');
		$stamper = $this->stamper($resolver);

		$own = $this->create(['learnerId' => 'lea', 'tenant_id' => 't9']);
		$stamper->stampInOwnTenant($own);
		$this->assertSame('uuid-t9', $own->event->getModifiedData()['learnerRef']);

		$none = $this->create(['learnerId' => 'bob']);
		$stamper->stampInOwnTenant($none);
		$this->assertSame('uuid-bob', $none->event->getModifiedData()['learnerRef']);
	}//end testStampInOwnTenantUsesTheObjectsTenant()

	/**
	 * A failing lookup on an update keeps the stored ref and logs a warning.
	 *
	 * @return void
	 */
	public function testFailedLookupOnUpdateKeepsTheStoredRefAndWarns(): void {
		$resolver = $this->createMock(LearnerRefResolverInterface::class);
		$resolver->method('resolve')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('[GradeEntry] Could not resolve'),
			['kept' => 'old-ref', 'msg' => 'db down']
		);
		$write = $this->update(['learnerId' => 'lea', 'learnerRef' => 'old-ref'], ['learnerId' => 'lea']);

		$this->stamper($resolver, $logger)->stamp($write);

		$this->assertSame('old-ref', $write->event->getModifiedData()['learnerRef']);
	}//end testFailedLookupOnUpdateKeepsTheStoredRefAndWarns()

	/**
	 * A failing lookup fails closed: on create, for a moved learner, and for an unusable stored ref.
	 *
	 * @return void
	 */
	public function testFailedLookupFailsClosedWhenNothingTrustworthyIsStored(): void {
		$resolver = $this->createMock(LearnerRefResolverInterface::class);
		$resolver->method('resolve')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(5))->method('warning')->with(
			$this->anything(),
			$this->callback(static fn (array $ctx): bool => ($ctx['kept'] === 'null'))
		);
		$stamper = $this->stamper($resolver, $logger);

		$writes = [
			$this->create(['learnerId' => 'lea']),
			$this->update(['learnerId' => 'lea', 'learnerRef' => 'old-ref'], ['learnerId' => 'other']),
			$this->update(['learnerId' => 'lea', 'learnerRef' => ''], ['learnerId' => 'lea']),
			$this->update(['learnerId' => 'lea', 'learnerRef' => 7], ['learnerId' => 'lea']),
			$this->update(null, ['learnerId' => 'lea']),
		];
		foreach ($writes as $write) {
			$stamper->stamp($write);
			$this->assertNull($write->event->getModifiedData()['learnerRef']);
		}
	}//end testFailedLookupFailsClosedWhenNothingTrustworthyIsStored()

	/**
	 * The own-tenant lookup failing also keeps the stored ref.
	 *
	 * @return void
	 */
	public function testFailedOwnTenantLookupKeepsTheStoredRef(): void {
		$resolver = $this->createMock(LearnerRefResolverInterface::class);
		$resolver->method('resolveInTenant')->willThrowException(new RuntimeException('nope'));
		$write = $this->update(
			['learnerId' => 'lea', 'learnerRef' => 'kept-ref'],
			['learnerId' => 'lea', 'tenant_id' => 't1']
		);

		$this->stamper($resolver)->stampInOwnTenant($write);

		$this->assertSame('kept-ref', $write->event->getModifiedData()['learnerRef']);
	}//end testFailedOwnTenantLookupKeepsTheStoredRef()
}//end class
