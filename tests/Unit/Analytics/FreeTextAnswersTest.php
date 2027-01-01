<?php

/**
 * Tests for FreeTextAnswers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Analytics
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Analytics;

use OCA\Learniq\Controller\CourseEvaluationFreeTextController;
use OCA\Learniq\Service\Analytics\FreeTextAnswers;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * Flat free-text answers and the campaign to prefill.
 */
class FreeTextAnswersTest extends TestCase {

	/**
	 * Only non-empty text answers come out, one entry each.
	 *
	 * @return void
	 */
	public function testFlattensTextAnswersAndSkipsEmptyOnes(): void {
		$result = (new FreeTextAnswers())->flatten(
			responses: [
				['id' => 'r1', 'teacherId' => 't1', 'answers' => [['textValue' => ' Clear '], ['textValue' => ''], ['score' => 4]]],
				['id' => 'r2', 'answers' => [['textValue' => 'Too fast']]],
			],
			teacherId: ''
		);

		$this->assertSame(['Clear', 'Too fast'], array_column($result, 'text'));
		$this->assertSame(['r1-0', 'r2-0'], array_column($result, 'id'));
	}

	/**
	 * A teacher narrows the answers to the responses that name that teacher.
	 *
	 * @return void
	 */
	public function testNarrowsToOneTeacher(): void {
		$result = (new FreeTextAnswers())->flatten(
			responses: [
				['id' => 'r1', 'teacherId' => 't1', 'answers' => [['textValue' => 'One']]],
				['id' => 'r2', 'teacherId' => 't2', 'answers' => [['textValue' => 'Two']]],
				['id' => 'r3', 'answers' => [['textValue' => 'Course level']]],
			],
			teacherId: 't2'
		);

		$this->assertSame(['Two'], array_column($result, 'text'));
	}

	/**
	 * The campaign that scopes the course and closes last wins; none gives an empty id.
	 *
	 * @return void
	 */
	public function testPicksTheLatestClosingCampaignOfTheCourse(): void {
		$campaigns = [
			['id' => 'old', 'courseIds' => ['c1'], 'closesAt' => '2026-03-01'],
			['id' => 'new', 'courseIds' => ['c1', 'c2'], 'closesAt' => '2026-09-01'],
			['uuid' => 'other', 'courseIds' => ['c2'], 'closesAt' => '2027-01-01'],
		];
		$service = new FreeTextAnswers();

		$this->assertSame('new', $service->latestCampaign(campaigns: $campaigns, courseId: 'c1'));
		$this->assertSame('other', $service->latestCampaign(campaigns: [$campaigns[2]], courseId: 'c2'));
		$this->assertSame('', $service->latestCampaign(campaigns: $campaigns, courseId: 'c9'));
	}

	/**
	 * The controller answers the answers and the campaign, 400 without a course, 500 when a read fails.
	 *
	 * @return void
	 */
	public function testControllerAnswersAndRefuses(): void {
		$objectService = $this->createStub(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config): array => match ($config['filters']['schema']) {
				'evaluation-campaign' => [['id' => 'camp', 'courseIds' => ['c1'], 'closesAt' => '2026-09-01']],
				default => [['id' => 'r1', 'teacherId' => 't1', 'answers' => [['textValue' => 'Clear']]]],
			}
		);
		$controller = new CourseEvaluationFreeTextController($this->createStub(IRequest::class), $objectService, new FreeTextAnswers());

		$response = $controller->index(courseId: 'c1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('camp', $response->getData()['campaignId']);
		$this->assertSame(['Clear'], array_column($response->getData()['results'], 'text'));
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->index(courseId: '')->getStatus());

		$failing = $this->createStub(ObjectService::class);
		$failing->method('findAll')->willThrowException(new \RuntimeException('down'));
		$failed = (new CourseEvaluationFreeTextController($this->createStub(IRequest::class), $failing, new FreeTextAnswers()))->index(courseId: 'c1');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $failed->getStatus());
	}
}
