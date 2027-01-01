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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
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
	 * A `scoreId` names one row of the quality report's score trend instead: its
	 * course and teacher are read from that course-quality-score object.
	 *
	 * @param string $courseId  The course.
	 * @param string $teacherId One teacher, or empty for every teacher.
	 * @param string $scoreId   A course-quality-score object, in place of the course and teacher.
	 *
	 * @return JSONResponse `{ results, campaignId, courseId }`, 400 without a course, 404 for an unknown score, or 500 when a read fails.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
	 */
	#[NoAdminRequired]
	public function index(string $courseId = '', string $teacherId = '', string $scoreId = ''): JSONResponse {
		if ($scoreId !== '') {
			$scope = $this->scopeOfScore(scoreId: $scoreId);
			if ($scope === null) {
				return new JSONResponse(data: ['message' => 'This score row could not be found.'], statusCode: Http::STATUS_NOT_FOUND);
			}

			[$courseId, $teacherId] = $scope;
		}

		if ($courseId === '') {
			return new JSONResponse(data: ['message' => 'A course is required.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		try {
			$body = $this->load(courseId: $courseId, teacherId: $teacherId);
		} catch (Throwable $exception) {
			unset($exception);
			return new JSONResponse(data: ['message' => 'The answers could not be read.'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $body);
	}//end index()

	/**
	 * The answer body: the course's free-text answers and its latest campaign, read as the caller.
	 *
	 * @param string $courseId  The course.
	 * @param string $teacherId One teacher, or empty.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
	 */
	private function load(string $courseId, string $teacherId): array {
		$responses = $this->read(schema: 'course-evaluation-response', filters: ['courseId' => $courseId]);
		$campaigns = $this->read(schema: 'evaluation-campaign', filters: []);

		return [
			'results'    => $this->answers->flatten(responses: $responses, teacherId: $teacherId),
			'campaignId' => $this->answers->latestCampaign(campaigns: $campaigns, courseId: $courseId),
			'courseId'   => $courseId,
		];
	}//end load()

	/**
	 * The course and teacher of one score-trend row, read as the caller.
	 *
	 * @param string $scoreId The course-quality-score object.
	 *
	 * @return array{0: string, 1: string}|null The course and teacher, or null when the row is not readable.
	 */
	private function scopeOfScore(string $scoreId): ?array {
		try {
			$row = $this->objectService->find(id: $scoreId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'course-quality-score'));
		} catch (Throwable $exception) {
			unset($exception);
			return null;
		}

		if ($row === null) {
			return null;
		}

		$data = (new EntityRow())->asArray(row: $row);
		return [(string)($data['courseId'] ?? ''), (string)($data['teacherId'] ?? '')];
	}//end scopeOfScore()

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
