<?php

/**
 * Learniq Course Evaluation Free-text Controller
 *
 * `GET /api/course-evaluation/free-text` answers the free-text answers of one course's evaluation responses and the campaign an
 * improvement action would be drafted for, read as the caller.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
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
 *
 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\Analytics\FreeTextAnswers;
use OCA\Learniq\Support\EntityRow;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Throwable;

/**
 * The free-text answers of a course.
 *
 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
 */
class CourseEvaluationFreeTextController extends Controller {

	private const REGISTER = 'learniq';
	private const LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param IRequest         $request       HTTP request.
	 * @param ObjectService    $objectService Reads the responses and campaigns as the caller.
	 * @param FreeTextAnswers  $answers       Flattens the answers.
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectService $objectService,
		private readonly FreeTextAnswers $answers,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The free-text answers of a course, and its latest campaign.
	 *
	 * @param string $courseId  The course.
	 * @param string $teacherId One teacher, or empty for every teacher.
	 *
	 * @return JSONResponse `{ results, campaignId }`, 400 without a course, or 500 when a read fails.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
	 */
	#[NoAdminRequired]
	public function index(string $courseId = '', string $teacherId = ''): JSONResponse {
		if ($courseId === '') {
			return new JSONResponse(data: ['message' => 'A course is required.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		try {
			$responses = $this->read(schema: 'course-evaluation-response', filters: ['courseId' => $courseId]);
			$campaigns = $this->read(schema: 'evaluation-campaign', filters: []);
		} catch (Throwable $exception) {
			unset($exception);
			return new JSONResponse(data: ['message' => 'The answers could not be read.'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $this->answer(responses: $responses, campaigns: $campaigns, courseId: $courseId, teacherId: $teacherId));
	}//end index()

	/**
	 * The answer body.
	 *
	 * @param array<int,array<string,mixed>> $responses The course's responses.
	 * @param array<int,array<string,mixed>> $campaigns The campaigns.
	 * @param string                         $courseId  The course.
	 * @param string                         $teacherId One teacher, or empty.
	 *
	 * @return array<string,mixed>
	 */
	private function answer(array $responses, array $campaigns, string $courseId, string $teacherId): array {
		return [
			'results'    => $this->answers->flatten(responses: $responses, teacherId: $teacherId),
			'campaignId' => $this->answers->latestCampaign(campaigns: $campaigns, courseId: $courseId),
		];
	}//end answer()

	/**
	 * Every row of a schema the caller may read.
	 *
	 * @param string               $schema  The schema.
	 * @param array<string,string> $filters Extra filters.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function read(string $schema, array $filters): array {
		$rows = $this->objectService->findAll(
			[
				'filters' => ['register' => self::REGISTER, 'schema' => $schema] + $filters,
				'limit' => self::LIMIT,
			]
		);

		return array_map(static fn (mixed $row): array => (new EntityRow())->asArray(row: $row), $rows);
	}//end read()
}//end class
