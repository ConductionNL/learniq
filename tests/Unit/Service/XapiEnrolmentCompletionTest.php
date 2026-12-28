<?php

/**
 * Unit tests for XapiEnrolmentCompletion.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\XapiEnrolmentCompletion;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The edges of the final-lesson and enrolment lookups.
 */
#[CoversClass(\OCA\Learniq\Service\XapiEnrolmentCompletion::class)]
class XapiEnrolmentCompletionTest extends TestCase {

	/**
	 * A passed statement for lesson l-2.
	 *
	 * @var array<string, mixed>
	 */
	private const STATEMENT = [
		'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/passed'],
		'lessonId' => 'l-2',
		'verified_actor_id' => 'learner-1',
		'tenant_id' => 'tenant-1',
	];

	/**
	 * The mandatory lesson the statement names.
	 *
	 * @var array<string, mixed>
	 */
	private const LESSON = ['uuid' => 'l-2', 'courseId' => 'c-1', 'mandatoryTraining' => true, 'order' => 2];

	/**
	 * The transition engine.
	 *
	 * @var TransitionEngine&MockObject
	 */
	private TransitionEngine&MockObject $engine;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The work over rows per schema; the lesson lookup (by ids) answers the lesson.
	 *
	 * @param array<int, mixed> $published  The published lessons of the course.
	 * @param array<int, mixed> $enrolments The active enrolments found.
	 *
	 * @return XapiEnrolmentCompletion
	 */
	private function completion(array $published, array $enrolments=[]): XapiEnrolmentCompletion {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use ($published, $enrolments): array {
				self::assertSame('tenant-1', $config['filters']['tenant_id']);
				if (isset($config['ids']) === true) {
					// An entity, so the row is read through jsonSerialize().
					return [OrEntityFactory::make(self::LESSON, 'lesson')];
				}

				self::assertSame('c-1', $config['filters']['courseId']);
				if ($config['filters']['schema'] === 'lesson') {
					self::assertSame('published', $config['filters']['lifecycle']);
					return $published;
				}

				self::assertSame('active', $config['filters']['lifecycle']);
				self::assertSame('learner-1', $config['filters']['learnerId']);
				self::assertSame(1, $config['limit']);

				return $enrolments;
			}
		);
		$this->engine = $this->createMock(TransitionEngine::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		return new XapiEnrolmentCompletion($objects, $this->engine, $this->logger);
	}//end completion()

	/**
	 * A course without published lessons completes nothing.
	 *
	 * @return void
	 */
	public function testNoPublishedLessonsCompletesNothing(): void {
		$completion = $this->completion(published: []);
		$this->engine->expects($this->never())->method('transition');

		$completion->complete(self::STATEMENT);
	}//end testNoPublishedLessonsCompletesNothing()

	/**
	 * Published lessons that all sit below order zero have no final lesson.
	 *
	 * @return void
	 */
	public function testLessonsWithOnlyNegativeOrderHaveNoFinalLesson(): void {
		$completion = $this->completion(
			published: [['uuid' => 'l-2', 'order' => -3]],
			enrolments: [['uuid' => 'en-1', 'learnerId' => 'learner-1']]
		);
		$this->engine->expects($this->never())->method('transition');

		$completion->complete(self::STATEMENT);
	}//end testLessonsWithOnlyNegativeOrderHaveNoFinalLesson()

	/**
	 * An enrolment of another learner is refused with a warning.
	 *
	 * @return void
	 */
	public function testAnEnrolmentOfAnotherLearnerIsRejected(): void {
		$completion = $this->completion(
			published: [['uuid' => 'l-1', 'order' => 1], ['uuid' => 'l-2', 'order' => 2]],
			enrolments: [['uuid' => 'en-9', 'learnerId' => 'learner-9']]
		);
		$this->engine->expects($this->never())->method('transition');
		$this->logger->expects($this->once())
			->method('warning')
			->with(
				'[XapiEnrolmentCompletion] Enrolment learnerId mismatch — actor claim rejected.',
				['claimed' => 'learner-1', 'enrolled' => 'learner-9']
			);

		$completion->complete(self::STATEMENT);
	}//end testAnEnrolmentOfAnotherLearnerIsRejected()

	/**
	 * The learner's own enrolment on the final lesson is completed.
	 *
	 * @return void
	 */
	public function testTheOwnEnrolmentIsCompleted(): void {
		$completion = $this->completion(
			published: [['uuid' => 'l-1', 'order' => 1], OrEntityFactory::make(['uuid' => 'l-2', 'order' => 2], 'lesson')],
			enrolments: [['uuid' => 'en-1', 'learnerId' => 'learner-1']]
		);
		$this->engine->expects($this->once())->method('transition')->with('en-1', 'complete');

		$completion->complete(self::STATEMENT);
	}//end testTheOwnEnrolmentIsCompleted()
}//end class
