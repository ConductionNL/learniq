<?php

/**
 * Tests for ItemAnalysisController.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\ItemAnalysisController;
use OCA\Learniq\Service\Analytics\ItemAnalysis;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The analysis endpoint answers the page in one read, 404 for an item the caller cannot see.
 *
 * @spec openspec/changes/declarative-pages-g3-1-item-analysis-view/specs/navigation/spec.md#requirement-the-item-analysis-page-is-a-declared-reports-page
 */
class ItemAnalysisControllerTest extends TestCase {

	/**
	 * Filters of every findAll call.
	 *
	 * @var array<int,array<string,string>>
	 */
	private array $reads = [];

	/**
	 * Messages logged at warning level.
	 *
	 * @var array<int,string>
	 */
	private array $warnings = [];

	/**
	 * A controller over one visible item, its statistics and one reliability row.
	 *
	 * @param bool $failReads Whether findAll throws.
	 *
	 * @return ItemAnalysisController
	 */
	private function controller(bool $failReads=false): ItemAnalysisController {
		$objects = $this->createStub(type: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($failReads): array {
				if ($failReads === true) {
					throw new RuntimeException('database gone');
				}

				$this->reads[] = $config['filters'];
				if ($config['filters']['schema'] === 'item-statistics') {
					return [['itemId' => 'item-1', 'assessmentId' => 'a', 'sampleSize' => 30, 'pValue' => 0.5, 'distractorAnalysis' => [['optionId' => 'A', 'selectedByHighGroup' => 4, 'selectedByLowGroup' => 6]]]];
				}

				return [['assessmentId' => 'a', 'cronbachAlpha' => 0.7, 'sampleSize' => 30, 'itemCount' => 10]];
			}
		);
		$objects->method('find')->willReturnCallback(
			static fn ($id) => match ($id) {
				'item-1' => OrEntityFactory::make(data: ['id' => 'item-1', 'title' => 'Photosynthesis'], schema: 'item'),
				'boom'   => throw new RuntimeException('not allowed'),
				default  => null,
			}
		);

		$logger = $this->createStub(type: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message): void {
				$this->warnings[] = (string)$message;
			}
		);

		return new ItemAnalysisController(request: $this->createStub(type: IRequest::class), objectService: $objects, analysis: new ItemAnalysis(), logger: $logger);
	}//end controller()

	/**
	 * A visible item gets its title, statistics, distractors and the asked reliability.
	 *
	 * @return void
	 */
	public function testAVisibleItemGetsTheWholeAnalysis(): void {
		$response = $this->controller()->show(itemId: 'item-1', assessmentId: 'a');
		$data     = $response->getData();

		self::assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		self::assertSame(expected: 'Photosynthesis', actual: $data['title']);
		self::assertSame(expected: 'a', actual: $data['statistics'][0]['assessmentId']);
		self::assertSame(expected: ['assessmentId' => 'a', 'option' => 'A', 'highGroup' => 4, 'lowGroup' => 6], actual: $data['distractors'][0]);
		self::assertSame(expected: 0.7, actual: $data['reliability']['cronbachAlpha']);
		self::assertSame(expected: [$data['reliability']], actual: $data['reliabilityRows']);
		self::assertEqualsCanonicalizing(expected: ['register' => 'learniq', 'schema' => 'item-statistics', 'itemId' => 'item-1'], actual: $this->reads[0]);
		self::assertEqualsCanonicalizing(expected: ['register' => 'learniq', 'schema' => 'assessment-reliability', 'assessmentId' => 'a'], actual: $this->reads[1]);
	}//end testAVisibleItemGetsTheWholeAnalysis()

	/**
	 * Without an assessment no reliability is read or returned.
	 *
	 * @return void
	 */
	public function testNoAssessmentReadsNoReliability(): void {
		$data = $this->controller()->show(itemId: 'item-1')->getData();

		self::assertNull($data['reliability']);
		self::assertSame(expected: [], actual: $data['reliabilityRows']);
		self::assertCount(expectedCount: 1, haystack: $this->reads);
	}//end testNoAssessmentReadsNoReliability()

	/**
	 * A missing item, or one whose read is refused, answers 404 without reading statistics.
	 *
	 * @return void
	 */
	public function testAnUnknownOrHiddenItemIsNotFound(): void {
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller()->show(itemId: 'nope')->getStatus());
		self::assertSame(expected: Http::STATUS_NOT_FOUND, actual: $this->controller()->show(itemId: 'boom')->getStatus());
		self::assertSame(expected: [], actual: $this->reads);
	}//end testAnUnknownOrHiddenItemIsNotFound()

	/**
	 * A failing read answers 500 with a message, not an exception.
	 *
	 * @return void
	 */
	public function testAFailingReadIsAServerError(): void {
		$response = $this->controller(failReads: true)->show(itemId: 'item-1');

		self::assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		self::assertSame(expected: 'The item analysis could not be read.', actual: $response->getData()['message']);
		self::assertSame(expected: ['Learniq: the item analysis could not be read.'], actual: $this->warnings);
	}//end testAFailingReadIsAServerError()
}//end class
