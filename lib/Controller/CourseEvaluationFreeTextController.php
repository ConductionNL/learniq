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
	 * A `scoreId` query parameter names one row of the quality report's score
	 * trend instead: its course and teacher are read from that course-quality-score object.
	 *
	 * @param string $courseId  The course.
	 * @param string $teacherId One teacher, or empty for every teacher.
	 *
	 * @return JSONResponse `{ results, campaignId, courseId }`, 400 without a course, 404 for an unknown score, or 500 when a read fails.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
	 */
	#[NoAdminRequired]
	public function index(string $courseId = '', string $teacherId = ''): JSONResponse {
		$scope = $this->scopeOf(courseId: $courseId, teacherId: $teacherId);
		if ($scope === null) {
			return new JSONResponse(data: ['message' => 'This score row could not be found.'], statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($scope[0] === '') {
			return new JSONResponse(data: ['message' => 'A course is required.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return $this->answer(courseId: $scope[0], teacherId: $scope[1]);
	}//end index()

	/**
	 * The answer for a course: its free-text answers, or 500 when a read fails.
	 *
	 * @param string $courseId  The course.
	 * @param string $teacherId One teacher, or empty.
	 *
	 * @return JSONResponse
	 */
	private function answer(string $courseId, string $teacherId): JSONResponse {
		try {
			return new JSONResponse(data: $this->load(courseId: $courseId, teacherId: $teacherId));
		} catch (Throwable $exception) {
			unset($exception);
			return new JSONResponse(data: ['message' => 'The answers could not be read.'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end answer()

	/**
	 * The course and teacher to read: those given, or those of the `scoreId` query parameter's score row.
	 *
	 * @param string $courseId  The course given.
	 * @param string $teacherId The teacher given.
	 *
	 * @return array{0: string, 1: string}|null The course and teacher, or null when the named score row is not readable.
	 */
	private function scopeOf(string $courseId, string $teacherId): ?array {
		$scoreId = (string)$this->request->getParam('scoreId', '');
		if ($scoreId === '') {
			return [$courseId, $teacherId];
		}

		$score = $this->scoreData(scoreId: $scoreId);
		if ($score === []) {
			return null;
		}

		return [(string)($score['courseId'] ?? ''), (string)($score['teacherId'] ?? '')];
	}//end scopeOf()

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
	 * One score-trend row, read as the caller; empty when it is gone or not readable.
	 *
	 * @param string $scoreId The course-quality-score object.
	 *
	 * @return array<string,mixed>
	 */
	private function scoreData(string $scoreId): array {
		$data = [];
		try {
			$row = $this->objectService->find(id: $scoreId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'course-quality-score'));
			if ($row !== null) {
				$data = (new EntityRow())->asArray(row: $row);
			}
		} catch (Throwable $exception) {
			unset($exception);
		}

		return $data;
	}//end scoreData()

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
