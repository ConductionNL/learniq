<?php

/**
 * Tests for LearnerGroupLabelCascade: what a saved enrolment queues for the label re-stamp.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Learniq\BackgroundJob\LearnerGroupLabelRestampJob;
use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\LearnerGroupLabelCascade;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A saved enrolment whose group fields changed queues one re-stamp per learner.
 */
class LearnerGroupLabelCascadeTest extends TestCase {

	/**
	 * What the listener queued.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $deferred = [];

	/**
	 * The listener over a recording deferral double.
	 *
	 * @param string|null $slug What the schema resolver answers, or null to make it throw.
	 *
	 * @return LearnerGroupLabelCascade
	 */
	private function makeCascade(?string $slug = 'enrolment'): LearnerGroupLabelCascade {
		$this->deferred = [];
		$deferral = $this->createMock(ListenerDeferralService::class);
		$deferral->method('defer')->willReturnCallback(
			function (string $jobClass, array $entry, int $chunkSize = 50, ?string $dedupeKey = null): void {
				$this->deferred[] = ['jobClass' => $jobClass, 'entry' => $entry, 'dedupeKey' => $dedupeKey];
			}
		);

		$resolver = $this->createMock(ListenerSchemaResolverInterface::class);
		if ($slug === null) {
			$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('no schema'));
		} else {
			$resolver->method('guardSchemaSlug')->willReturn($slug);
		}

		return new LearnerGroupLabelCascade(schemaResolver: $resolver, deferral: $deferral);
	}//end makeCascade()

	/**
	 * An enrolment object.
	 *
	 * @param array $data The stored fields.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity
	 */
	private function enrolment(array $data): \OCA\OpenRegister\Db\ObjectEntity {
		return OrEntityFactory::make($data, 'enrolment', 'learniq', 'enrolment-1');
	}//end enrolment()

	/**
	 * A new enrolment with a learner queues one re-stamp, deduplicated per learner.
	 *
	 * @return void
	 */
	public function testACreatedEnrolmentQueuesTheLearner(): void {
		$this->makeCascade()->handle(new ObjectCreatedEvent($this->enrolment(['learnerRef' => 'learner-7', 'cohortName' => 'Groep 6'])));

		self::assertSame(
			[[
				'jobClass' => LearnerGroupLabelRestampJob::class,
				'entry' => ['learnerRef' => 'learner-7'],
				'dedupeKey' => 'learner-group-label:learner-7',
			]],
			$this->deferred
		);
	}//end testACreatedEnrolmentQueuesTheLearner()

	/**
	 * An update that changes a watched field queues the learner; one that changes nothing watched does not.
	 *
	 * @return void
	 */
	public function testAnUpdateQueuesOnlyWhenAWatchedFieldChanged(): void {
		$old = $this->enrolment(['learnerRef' => 'learner-7', 'cohortName' => 'Groep 6', 'note' => 'a']);

		$renamed = $this->enrolment(['learnerRef' => 'learner-7', 'cohortName' => 'Groep 7', 'note' => 'a']);
		$this->makeCascade()->handle(new ObjectUpdatedEvent($renamed, $old));
		self::assertCount(1, $this->deferred);

		$noted = $this->enrolment(['learnerRef' => 'learner-7', 'cohortName' => 'Groep 6', 'note' => 'b']);
		$this->makeCascade()->handle(new ObjectUpdatedEvent($noted, $old));
		self::assertSame([], $this->deferred);
	}//end testAnUpdateQueuesOnlyWhenAWatchedFieldChanged()

	/**
	 * Another schema, a failing schema lookup, a missing learner and a foreign event queue nothing.
	 *
	 * @return void
	 */
	public function testNothingIsQueuedOutsideAnEnrolmentWithALearner(): void {
		$created = new ObjectCreatedEvent($this->enrolment(['learnerRef' => 'learner-7']));

		$this->makeCascade(slug: 'course')->handle($created);
		self::assertSame([], $this->deferred);

		$this->makeCascade(slug: null)->handle($created);
		self::assertSame([], $this->deferred);

		$this->makeCascade()->handle(new ObjectCreatedEvent($this->enrolment(['learnerRef' => ''])));
		self::assertSame([], $this->deferred);

		$this->makeCascade()->handle(new ObjectCreatedEvent($this->enrolment(['cohortName' => 'Groep 6'])));
		self::assertSame([], $this->deferred);

		$this->makeCascade()->handle(new Event());
		self::assertSame([], $this->deferred);
	}//end testNothingIsQueuedOutsideAnEnrolmentWithALearner()
}//end class
