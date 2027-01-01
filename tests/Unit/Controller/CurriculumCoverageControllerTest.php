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
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The coverage endpoint answers the matrix and the gap list of a framework, and refuses a caller who cannot read it.
 */
#[CoversClass(\OCA\Learniq\Controller\CurriculumCoverageController::class)]
#[UsesClass(\OCA\Learniq\Service\CurriculumCoverageMatrixBuilder::class)]
#[UsesClass(\OCA\Learniq\Service\CurriculumGapList::class)]
#[UsesClass(\OCA\Learniq\Service\CurriculumGoalOutline::class)]
#[UsesClass(\OCA\Learniq\Service\CompetencyTree::class)]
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
		self::assertSame(['rows' => [], 'columns' => [], 'cells' => []], $response->getData());
	}//end testNoFrameworkAnswersAnEmptyMatrix()

	/**
	 * A framework's goals come back as rows under their domain with a word per year, and its gaps as groups of cards.
	 *
	 * @return void
	 */
	public function testAFrameworkAnswersItsMatrixAndGapGroups(): void {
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

		$gaps = $controller->gaps(frameworkId: 'fw-1')->getData();

		self::assertSame('No subject · groep 2', $gaps['groups'][0]['title']);
		self::assertSame([['key' => 'n-0-0', 'title' => 'D1.1 · Counting', 'meta' => 'Not covered']], $gaps['groups'][0]['items']);
	}//end testAFrameworkAnswersItsMatrixAndGapGroups()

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

	/**
	 * The framework picker lists each readable framework by name and edition.
	 *
	 * @return void
	 */
	public function testTheFrameworkPickerListsFrameworksByNameAndEdition(): void {
		$controller = $this->controller(
			bySchema: ['competency-framework' => [['id' => 'fw-1', 'name' => 'Kerndoelen', 'edition' => '2026'], ['id' => 'fw-2']]]
		);

		self::assertSame(
			[['value' => 'fw-1', 'label' => 'Kerndoelen · 2026'], ['value' => 'fw-2', 'label' => 'fw-2']],
			$controller->frameworks()->getData()
		);
	}//end testTheFrameworkPickerListsFrameworksByNameAndEdition()

	/**
	 * The subject picker starts with all subjects and ends with no subject when the coverage has such a row.
	 *
	 * @return void
	 */
	public function testTheSubjectPickerOffersAllSubjectsAndNoSubject(): void {
		$controller = $this->controller(
			bySchema: ['curriculum-coverage' => [['subjectScope' => 'none', 'year' => null]]]
		);

		self::assertSame(
			[['value' => 'all', 'label' => 'All subjects'], ['value' => 'none', 'label' => 'No subject']],
			$controller->subjects(frameworkId: 'fw-1')->getData()
		);
	}//end testTheSubjectPickerOffersAllSubjectsAndNoSubject()
}//end class
