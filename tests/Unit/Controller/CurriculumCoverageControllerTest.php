<?php

/**
 * Tests for CurriculumCoverageController
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\CurriculumCoverageController;
use OCA\Learniq\Service\CompetencyTree;
use OCA\Learniq\Service\CurriculumCoverageMatrixBuilder;
use OCA\Learniq\Service\CurriculumGapList;
use OCA\Learniq\Service\CurriculumGoalOutline;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The coverage endpoint answers the matrix and the gap list of a framework, and refuses a caller who cannot read it.
 */
#[CoversClass(\OCA\Learniq\Controller\CurriculumCoverageController::class)]
class CurriculumCoverageControllerTest extends TestCase {

	/**
	 * A controller over an object service that answers the given rows per schema, or throws.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $bySchema Rows per schema slug.
	 * @param bool                                             $refuse   Whether every read throws.
	 *
	 * @return CurriculumCoverageController
	 */
	private function controller(array $bySchema, bool $refuse = false): CurriculumCoverageController {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config) use ($bySchema, $refuse): array {
				if ($refuse === true) {
					throw new \RuntimeException('forbidden');
				}

				return $bySchema[$config['filters']['schema']] ?? [];
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$outline = new CurriculumGoalOutline(new CompetencyTree());

		return new CurriculumCoverageController(
			$this->createMock(IRequest::class),
			$objects,
			new CurriculumCoverageMatrixBuilder($outline),
			new CurriculumGapList($outline),
			$l10n
		);
	}//end controller()

	/**
	 * Without a framework the page gets an empty matrix and no read happens.
	 *
	 * @return void
	 */
	public function testNoFrameworkAnswersAnEmptyMatrix(): void {
		$response = $this->controller(bySchema: [], refuse: true)->show();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['rows' => [], 'columns' => [], 'cells' => [], 'gaps' => []], $response->getData());
	}//end testNoFrameworkAnswersAnEmptyMatrix()

	/**
	 * A framework's goals come back as rows under their domain, with a word per year and the gap list.
	 *
	 * @return void
	 */
	public function testAFrameworkAnswersItsMatrixAndGapList(): void {
		$controller = $this->controller(
			bySchema: [
				'competency'          => [
					['id' => 'dom', 'code' => 'D1', 'title' => 'Numbers', 'order' => 1],
					['id' => 'g1', 'code' => 'D1.1', 'title' => 'Counting', 'parentId' => 'dom', 'order' => 1],
				],
				'curriculum-coverage' => [
					['subjectScope' => 'all', 'year' => null, 'goals' => [['competencyId' => 'g1', 'planned' => true, 'assessed' => false]]],
					['subjectScope' => 'all', 'year' => 'groep 2', 'goals' => [['competencyId' => 'g1', 'planned' => true, 'assessed' => false]]],
					['subjectScope' => 'none', 'year' => 'groep 2', 'uncoveredIds' => ['g1'], 'plannedNotAssessedIds' => []],
				],
			]
		);

		$data = $controller->show(frameworkId: 'fw-1')->getData();

		self::assertSame([['id' => 'g1', 'label' => 'D1.1 · Counting', 'group' => 'D1 · Numbers']], $data['rows']);
		self::assertSame([['key' => 'y:groep 2', 'label' => 'groep 2']], $data['columns']);
		self::assertSame(['y:groep 2' => 'Planned'], $data['cells']['g1']);
		self::assertSame('No subject', $data['gaps'][0]['subject']);
		self::assertSame(['D1.1 · Counting'], $data['gaps'][0]['notCovered']);
	}//end testAFrameworkAnswersItsMatrixAndGapList()

	/**
	 * A caller who may not read the framework's rows is refused, and no matrix is answered.
	 *
	 * @return void
	 */
	public function testAnUnreadableFrameworkIsRefused(): void {
		$response = $this->controller(bySchema: [], refuse: true)->show(frameworkId: 'fw-1');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		self::assertSame(['error' => 'unreadable'], $response->getData());
	}//end testAnUnreadableFrameworkIsRefused()
}//end class
