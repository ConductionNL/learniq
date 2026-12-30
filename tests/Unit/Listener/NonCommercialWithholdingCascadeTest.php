<?php

/**
 * Non-commercial withholding cascade tests.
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

use OCA\Learniq\BackgroundJob\NonCommercialWithholdingJob;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\NonCommercialWithholdingCascade;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A saved course, fee item or material queues the withheld-mark sync of its course.
 */
#[CoversClass(NonCommercialWithholdingCascade::class)]
class NonCommercialWithholdingCascadeTest extends TestCase {

	private const COURSE = 'cc010001-0000-4000-8000-000000000001';

	private const OTHER_COURSE = 'cc010001-0000-4000-8000-000000000002';

	/**
	 * What the listener queued.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $deferred = [];

	/**
	 * The listener over a recording deferral double.
	 *
	 * @param string|null $slug What the schema resolver answers; null makes it throw.
	 *
	 * @return NonCommercialWithholdingCascade
	 */
	private function makeCascade(?string $slug): NonCommercialWithholdingCascade {
		$this->deferred = [];
		$deferral = $this->createMock(ListenerDeferralService::class);
		$deferral->method('defer')->willReturnCallback(
			function (string $jobClass, array $entry, int $chunkSize = 50, ?string $dedupeKey = null): void {
				$this->deferred[] = ['jobClass' => $jobClass, 'entry' => $entry, 'dedupeKey' => $dedupeKey];
			}
		);

		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		if ($slug === null) {
			$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('unknown schema'));
		} else {
			$resolver->method('guardSchemaSlug')->willReturn($slug);
		}

		return new NonCommercialWithholdingCascade(schemaResolver: $resolver, deferral: $deferral);
	}//end makeCascade()

	/**
	 * The one entry a sync of $courseId queues.
	 *
	 * @param string $courseId The course UUID.
	 *
	 * @return array<string, mixed>
	 */
	private function queued(string $courseId): array {
		return [
			'jobClass' => NonCommercialWithholdingJob::class,
			'entry' => ['courseId' => $courseId],
			'dedupeKey' => 'nc-withholding:' . $courseId,
		];
	}//end queued()

	/**
	 * A saved course syncs itself, keyed on its own UUID.
	 *
	 * @return void
	 */
	public function testACreatedCourseQueuesItsOwnSync(): void {
		$entity = OrEntityFactory::make(['id' => self::COURSE], 'course', self::COURSE);

		$this->makeCascade(slug: 'course')->handle(new ObjectCreatedEvent($entity));

		$this->assertSame([$this->queued(self::COURSE)], $this->deferred);
	}//end testACreatedCourseQueuesItsOwnSync()

	/**
	 * A material and a fee item name their course in their own property.
	 *
	 * @return void
	 */
	public function testAMaterialAndAFeeItemQueueTheirCourse(): void {
		$material = OrEntityFactory::make(['courseId' => self::COURSE], 'material', 'aa000000-0000-4000-8000-000000000001');
		$this->makeCascade(slug: 'material')->handle(new ObjectDeletedEvent($material));
		$this->assertSame([$this->queued(self::COURSE)], $this->deferred);

		$fee = OrEntityFactory::make(['linkedCourseId' => self::OTHER_COURSE], 'fee-item', 'aa000000-0000-4000-8000-000000000002');
		$this->makeCascade(slug: 'fee-item')->handle(new ObjectCreatedEvent($fee));
		$this->assertSame([$this->queued(self::OTHER_COURSE)], $this->deferred);
	}//end testAMaterialAndAFeeItemQueueTheirCourse()

	/**
	 * Moving a material to another course syncs both, the new one and the old one,
	 * and a material that stays put syncs its course once.
	 *
	 * @return void
	 */
	public function testAMoveSyncsBothCoursesAndAStaySyncsOne(): void {
		$old = OrEntityFactory::make(['courseId' => self::COURSE], 'material', 'aa000000-0000-4000-8000-000000000003');
		$new = OrEntityFactory::make(['courseId' => self::OTHER_COURSE], 'material', 'aa000000-0000-4000-8000-000000000003');
		$this->makeCascade(slug: 'material')->handle(new ObjectUpdatedEvent($new, $old));
		$this->assertSame([$this->queued(self::OTHER_COURSE), $this->queued(self::COURSE)], $this->deferred);

		$same = OrEntityFactory::make(['courseId' => self::COURSE], 'material', 'aa000000-0000-4000-8000-000000000003');
		$this->makeCascade(slug: 'material')->handle(new ObjectUpdatedEvent($same, $old));
		$this->assertSame([$this->queued(self::COURSE)], $this->deferred);
	}//end testAMoveSyncsBothCoursesAndAStaySyncsOne()

	/**
	 * Nothing is queued for a material without a usable course id.
	 *
	 * @return void
	 */
	public function testAMissingOrNonStringCourseIdQueuesNothing(): void {
		$none = OrEntityFactory::make(['title' => 'No course'], 'material', 'aa000000-0000-4000-8000-000000000004');
		$this->makeCascade(slug: 'material')->handle(new ObjectCreatedEvent($none));
		$this->assertSame([], $this->deferred);

		$numeric = OrEntityFactory::make(['courseId' => 12], 'material', 'aa000000-0000-4000-8000-000000000005');
		$this->makeCascade(slug: 'material')->handle(new ObjectCreatedEvent($numeric));
		$this->assertSame([], $this->deferred);
	}//end testAMissingOrNonStringCourseIdQueuesNothing()

	/**
	 * Another event, an unresolvable schema and another schema queue nothing.
	 *
	 * @return void
	 */
	public function testGuardsQueueNothing(): void {
		$entity = OrEntityFactory::make(['id' => self::COURSE, 'courseId' => self::COURSE], 'course', self::COURSE);

		$this->makeCascade(slug: 'course')->handle(new Event());
		$this->assertSame([], $this->deferred);

		$this->makeCascade(slug: null)->handle(new ObjectCreatedEvent($entity));
		$this->assertSame([], $this->deferred);

		$this->makeCascade(slug: 'enrolment')->handle(new ObjectCreatedEvent($entity));
		$this->assertSame([], $this->deferred);
	}//end testGuardsQueueNothing()
}//end class
