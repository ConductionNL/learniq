<?php

/**
 * Tests for CourseEvaluationFreeTextController
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://github.com/ConductionNL/learniq
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\CourseEvaluationFreeTextController;
use OCA\Learniq\Service\Analytics\FreeTextAnswers;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The free-text endpoint, by course and by score-trend row.
 */
class CourseEvaluationFreeTextControllerTest extends TestCase {

	/**
	 * The filters each findAll was called with.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $reads = [];

	/**
	 * The controller over a store with two responses, one campaign and one score row.
	 *
	 * @param string $scoreId The scoreId query parameter.
	 *
	 * @return CourseEvaluationFreeTextController
	 */
	private function controller(string $scoreId=''): CourseEvaluationFreeTextController {
		$responses = [
			['id' => 'r1', 'courseId' => 'course-1', 'teacherId' => 't1', 'answers' => [['textValue' => 'Clear lectures'], ['numericValue' => 4]]],
			['id' => 'r2', 'courseId' => 'course-1', 'teacherId' => 't2', 'answers' => [['textValue' => 'Too fast']]],
		];
		$campaigns = [['id' => 'c1', 'courseIds' => ['course-1'], 'closesAt' => '2027-01-01']];

		$objects = $this->createStub(type: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($responses, $campaigns): array {
				$this->reads[] = $config['filters'];
				if ($config['filters']['schema'] === 'course-evaluation-response') {
					return $responses;
				}

				return $campaigns;
			}
		);
		$objects->method('find')->willReturnCallback(
			static fn ($id) => match ($id) {
				'score-1' => OrEntityFactory::make(data: ['id' => 'score-1', 'courseId' => 'course-1', 'teacherId' => 't2'], schema: 'course-quality-score'),
				'boom'    => throw new RuntimeException('database gone'),
				default   => null,
			}
		);

		$request = $this->createStub(type: IRequest::class);
		$request->method('getParam')->willReturnMap([['scoreId', '', $scoreId]]);

		return new CourseEvaluationFreeTextController(
			request: $request,
			objectService: $objects,
			answers: new FreeTextAnswers()
		);
	}//end controller()

	/**
	 * A course gives every teacher's free-text answers and the course's campaign.
	 *
	 * @return void
	 */
	public function testACourseGivesItsAnswers(): void {
		$response = $this->controller()->index(courseId: 'course-1');

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$data = $response->getData();
		self::assertSame(expected: ['Clear lectures', 'Too fast'], actual: array_column($data['results'], 'text'));
		self::assertSame(expected: 'c1', actual: $data['campaignId']);
		self::assertSame(expected: 'course-1', actual: $data['courseId']);
		self::assertSame(expected: 'course-1', actual: $this->reads[0]['courseId']);
	}//end testACourseGivesItsAnswers()

	/**
	 * A score-trend row gives the answers of its own course and teacher.
	 *
	 * @return void
	 */
	public function testAScoreRowGivesTheAnswersOfItsCourseAndTeacher(): void {
		$response = $this->controller(scoreId: 'score-1')->index();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$data = $response->getData();
		self::assertSame(expected: ['Too fast'], actual: array_column($data['results'], 'text'));
		self::assertSame(expected: 'course-1', actual: $data['courseId']);
		self::assertSame(expected: 'course-1', actual: $this->reads[0]['courseId']);
	}//end testAScoreRowGivesTheAnswersOfItsCourseAndTeacher()

	/**
	 * A score row the caller cannot read, or that is gone, answers 404 and reads no answers.
	 *
	 * @return void
	 */
	public function testAnUnknownScoreRowAnswers404(): void {
		foreach (['missing', 'boom'] as $id) {
			$response = $this->controller(scoreId: $id)->index();
			self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		}

		self::assertSame(expected: [], actual: $this->reads);
	}//end testAnUnknownScoreRowAnswers404()

	/**
	 * Without a course or a score row the endpoint refuses with 400.
	 *
	 * @return void
	 */
	public function testNoCourseAnswers400(): void {
		self::assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $this->controller()->index()->getStatus());
	}//end testNoCourseAnswers400()
}//end class
