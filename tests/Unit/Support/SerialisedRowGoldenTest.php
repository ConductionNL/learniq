<?php

/**
 * Learniq serialised-row conversion golden tests.
 *
 * Pins how each of these classes turns one OpenRegister result into an
 * array: an array as is, a serialisable object as its serialised data when
 * that is an array, and anything else as an empty array.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Support;

use JsonSerializable;
use OCA\Learniq\Listener\HourWeekSubmissionStamp;
use OCA\Learniq\Listener\WerkprocesAssessmentLearnerStamp;
use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Service\LearningRecordAggregationService;
use OCA\Learniq\Service\LearningRecordImportIntakeService;
use OCA\Learniq\Service\Portal\EmployerBookingProjection;
use OCA\Learniq\Service\Portal\PortalHourWeekApproval;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use stdClass;

/**
 * Golden tests for the row conversion of each class.
 */
class SerialisedRowGoldenTest extends TestCase {

	/**
	 * The classes and the method that converts a row.
	 *
	 * @return array<string, array{0: class-string, 1: string}>
	 */
	public static function converters(): array {
		return [
			'HourWeekSubmissionStamp' => [HourWeekSubmissionStamp::class, 'row'],
			'WerkprocesAssessmentLearnerStamp' => [WerkprocesAssessmentLearnerStamp::class, 'row'],
			'LearnerRefResolver' => [LearnerRefResolver::class, 'toRow'],
			'EmployerBookingProjection' => [EmployerBookingProjection::class, 'toRow'],
			'PortalHourWeekApproval' => [PortalHourWeekApproval::class, 'toRow'],
			'LearningRecordAggregationService' => [LearningRecordAggregationService::class, 'toArray'],
			'LearningRecordImportIntakeService' => [LearningRecordImportIntakeService::class, 'toArray'],
		];
	}//end converters()

	/**
	 * A serialisable object answering $data.
	 *
	 * @param mixed $data What jsonSerialize() answers.
	 *
	 * @return JsonSerializable
	 */
	private static function serialisable(mixed $data): JsonSerializable {
		return new class ($data) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param mixed $data What jsonSerialize() answers.
			 */
			public function __construct(private readonly mixed $data) {
			}//end __construct()

			/**
			 * The data.
			 *
			 * @return mixed
			 */
			public function jsonSerialize(): mixed {
				return $this->data;
			}//end jsonSerialize()
		};
	}//end serialisable()

	/**
	 * Build the class through its constructor, with a double for every
	 * collaborator.
	 *
	 * @param class-string $class The class.
	 *
	 * @return object
	 */
	private function instance(string $class): object {
		$args = [];
		foreach (((new ReflectionClass($class))->getConstructor()?->getParameters() ?? []) as $parameter) {
			$type = $parameter->getType();
			if ($parameter->isDefaultValueAvailable() === true) {
				continue;
			}

			$args[$parameter->getName()] = $this->createMock(($type instanceof ReflectionNamedType) ? $type->getName() : 'stdClass');
		}

		return new $class(...$args);
	}//end instance()

	/**
	 * Arrays stay, serialisable objects become their array data, the rest is empty.
	 *
	 * @param class-string $class The class.
	 * @param string $method The converting method.
	 *
	 * @return void
	 */
	#[DataProvider('converters')]
	public function testARowIsReadTheSameWay(string $class, string $method): void {
		$instance = $this->instance(class: $class);
		$convert = new ReflectionMethod($class, $method);
		$read = static fn (mixed $value): mixed => $convert->invoke($instance, $value);

		self::assertSame(['id' => 'r-1', 'n' => 2], $read(['id' => 'r-1', 'n' => 2]));
		self::assertSame([], $read([]));
		self::assertSame(['id' => 'r-2'], $read(self::serialisable(data: ['id' => 'r-2'])));
		self::assertSame([], $read(self::serialisable(data: 'scalar')));
		self::assertSame([], $read(self::serialisable(data: null)));
		self::assertSame([], $read(new stdClass()));
		self::assertSame([], $read('a string'));
		self::assertSame([], $read(null));
		self::assertSame([], $read(42));
	}//end testARowIsReadTheSameWay()
}//end class

