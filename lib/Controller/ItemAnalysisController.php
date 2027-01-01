<?php

/**
 * ItemAnalysisController: one answer for the item analysis page, read as the caller.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\Analytics\ItemAnalysis;
use OCA\Learniq\Service\SchemaRows;
use OCA\Learniq\Support\EntityRow;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Serves GET /api/items/{itemId}/analysis. Every read runs with the caller's rights, so the
 * staff-only item-statistics and assessment-reliability schemas answer a learner with nothing.
 *
 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
 */
class ItemAnalysisController extends Controller {

	private const REGISTER = 'learniq';
	private const PAGE_LIMIT = 200;

	/**
	 * Reads the rows of a schema as the caller, page by page.
	 *
	 * @var SchemaRows
	 */
	private readonly SchemaRows $schemaRows;

	/**
	 * Constructor.
	 *
	 * @param IRequest      $request       The request.
	 * @param ObjectService $objectService OpenRegister's object service.
	 * @param ItemAnalysis  $analysis      Shapes the rows into the answer.
	 * @param LoggerInterface $logger      Records a failed read.
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectService $objectService,
		private readonly ItemAnalysis $analysis,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->schemaRows = new SchemaRows(objectService: $objectService, limit: self::PAGE_LIMIT);
	}//end __construct()

	/**
	 * The item's title, its statistics per assessment, its distractor rows and, with assessmentId, that assessment's reliability.
	 *
	 * @param string $itemId       The item.
	 * @param string $assessmentId The assessment whose reliability to add, '' for none.
	 *
	 * @return JSONResponse 200 with the analysis, 404 when the caller cannot see the item, 500 when a read fails.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
	 */
	#[NoAdminRequired]
	public function show(string $itemId, string $assessmentId = ''): JSONResponse {
		try {
			$item = $this->item(itemId: $itemId);
			if ($item === []) {
				return new JSONResponse(data: ['message' => 'This item could not be found.'], statusCode: Http::STATUS_NOT_FOUND);
			}

			return new JSONResponse(data: ['title' => (string)($item['title'] ?? '')] + $this->analysisOf(itemId: $itemId, assessmentId: $assessmentId));
		} catch (Throwable $exception) {
			$this->logger->warning('Learniq: the item analysis could not be read.', ['exception' => $exception, 'itemId' => $itemId]);
			return new JSONResponse(data: ['message' => 'The item analysis could not be read.'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end show()

	/**
	 * The analysis answer for an item the caller can see, without its title.
	 *
	 * @param string $itemId       The item.
	 * @param string $assessmentId The assessment whose reliability to add, '' for none.
	 *
	 * @return array<string,mixed>
	 */
	private function analysisOf(string $itemId, string $assessmentId): array {
		$statistics  = $this->schemaRows->serialised(schema: 'item-statistics', filters: ['itemId' => $itemId]);
		$reliability = $this->reliability(assessmentId: $assessmentId);

		return [
			'itemId'          => $itemId,
			'statistics'      => $this->analysis->statisticsOf(statistics: $statistics, itemId: $itemId),
			'distractors'     => $this->analysis->distractorsOf(statistics: $statistics, scope: ['itemId' => $itemId, 'assessmentId' => $assessmentId]),
			'reliability'     => $reliability,
			'reliabilityRows' => array_values(array_filter([$reliability])),
		];
	}//end analysisOf()

	/**
	 * The reliability of the named assessment, or null when none is named or none was computed.
	 *
	 * @param string $assessmentId The assessment, '' for none.
	 *
	 * @return array<string,mixed>|null
	 */
	private function reliability(string $assessmentId): ?array {
		if ($assessmentId === '') {
			return null;
		}

		$rows = $this->schemaRows->serialised(schema: 'assessment-reliability', filters: ['assessmentId' => $assessmentId]);
		return $this->analysis->reliabilityOf(reliabilities: $rows, assessmentId: $assessmentId);
	}//end reliability()

	/**
	 * The item as the caller may see it, or [] when it does not exist or is hidden.
	 *
	 * @param string $itemId The item.
	 *
	 * @return array<string,mixed>
	 */
	private function item(string $itemId): array {
		try {
			$row = $this->objectService->find(id: $itemId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'item'));
		} catch (Throwable $exception) {
			unset($exception);
			return [];
		}

		if ($row === null) {
			return [];
		}

		return (new EntityRow())->asArray(row: $row);
	}//end item()
}//end class
