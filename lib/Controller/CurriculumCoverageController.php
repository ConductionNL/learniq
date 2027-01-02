<?php

/**
 * Learniq Curriculum Coverage Controller
 *
 * Answers the curriculum coverage page: the matrix of one framework's goals by year and the gap list, read as the caller.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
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

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Service\CurriculumCoverageMatrixBuilder;
use OCA\Learniq\Service\CurriculumGapList;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;

/**
 * Reads a framework's goals and coverage rows as the caller and lays them out as a matrix and a gap list.
 *
 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
 */
class CurriculumCoverageController extends Controller {

	private const REGISTER = 'learniq';

	private const LIMIT = 5000;

	/**
	 * Constructor.
	 *
	 * @param IRequest                        $request The request.
	 * @param ObjectService                   $objects OpenRegister object access; every read runs with the caller's rights.
	 * @param CurriculumCoverageMatrixBuilder $matrix  Lays the coverage out as a matrix.
	 * @param CurriculumGapList               $gaps    Lists what is not covered.
	 * @param IL10N                           $l10n    Translations.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly ObjectService $objects,
		private readonly CurriculumCoverageMatrixBuilder $matrix,
		private readonly CurriculumGapList $gaps,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The matrix of one framework, narrowed to a subject.
	 *
	 * @param string $frameworkId The competency framework.
	 * @param string $subject     'all' (default), 'none' or a Course uuid.
	 *
	 * @return JSONResponse The matrix: `rows`, `columns` and `cells`.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
	 */
	#[NoAdminRequired]
	public function show(string $frameworkId = '', string $subject = 'all'): JSONResponse {
		if ($frameworkId === '') {
			return new JSONResponse(data: ['rows' => [], 'columns' => [], 'cells' => []]);
		}

		$goals    = $this->rows(schema: 'competency', frameworkId: $frameworkId);
		$coverage = $this->rows(schema: 'curriculum-coverage', frameworkId: $frameworkId);
		if ($goals === null || $coverage === null) {
			return new JSONResponse(data: ['error' => 'unreadable'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$result = $this->matrix->matrix(goals: $goals, coverageRows: $coverage, subjectKey: $subject, labels: $this->labels());

		return new JSONResponse(data: $result);
	}//end show()

	/**
	 * The gap list of one framework as groups of cards: per subject and year, what nothing covers and what is taught but never tested.
	 *
	 * @param string $frameworkId The competency framework.
	 *
	 * @return JSONResponse `{ groups: [{ id, title, items: [{ key, title, meta }] }] }`.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
	 */
	#[NoAdminRequired]
	public function gaps(string $frameworkId = ''): JSONResponse {
		if ($frameworkId === '') {
			return new JSONResponse(data: ['groups' => []]);
		}

		$goals    = $this->rows(schema: 'competency', frameworkId: $frameworkId);
		$coverage = $this->rows(schema: 'curriculum-coverage', frameworkId: $frameworkId);
		if ($goals === null || $coverage === null) {
			return new JSONResponse(data: ['error' => 'unreadable'], statusCode: Http::STATUS_FORBIDDEN);
		}

		$labels   = $this->labels();
		$sections = $this->gaps->build(goals: $goals, coverageRows: $coverage, subjectNames: $this->subjectNames(coverage: $coverage), labels: $labels);

		$groups = [];
		foreach ($sections as $index => $section) {
			$items = [];
			foreach ($section['notCovered'] as $text) {
				$items[] = ['key' => 'n-'.$index.'-'.count($items), 'title' => $text, 'meta' => $labels['notCovered']];
			}

			foreach ($section['plannedNotAssessed'] as $text) {
				$items[] = ['key' => 'p-'.$index.'-'.count($items), 'title' => $text, 'meta' => $labels['planned']];
			}

			$groups[] = ['id' => (string) $index, 'title' => $section['subject'].' · '.$section['year'], 'items' => $items];
		}

		return new JSONResponse(data: ['groups' => $groups]);
	}//end gaps()

	/**
	 * The frameworks the caller may read, as picker options.
	 *
	 * @return JSONResponse A list of `{ value, label }`, the framework's name and edition as the label.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
	 */
	#[NoAdminRequired]
	public function frameworks(): JSONResponse {
		$options = [];
		foreach ($this->schemaRows(schema: 'competency-framework') ?? [] as $framework) {
			$label = trim(implode(' · ', array_filter([(string) ($framework['name'] ?? ''), (string) ($framework['edition'] ?? '')])));
			if ($label === '') {
				$label = $framework['id'];
			}

			$options[] = ['value' => $framework['id'], 'label' => $label];
		}

		return new JSONResponse(data: $options);
	}//end frameworks()

	/**
	 * The subjects a framework's coverage names, as picker options: all subjects, each named course, and no subject.
	 *
	 * @param string $frameworkId The competency framework.
	 *
	 * @return JSONResponse A list of `{ value, label }`.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-curriculum-coverage-matrix/specs/declarative-pages/spec.md
	 */
	#[NoAdminRequired]
	public function subjects(string $frameworkId = ''): JSONResponse {
		$labels   = $this->labels();
		$coverage = [];
		if ($frameworkId !== '') {
			$coverage = $this->rows(schema: 'curriculum-coverage', frameworkId: $frameworkId) ?? [];
		}

		$options = [['value' => 'all', 'label' => $labels['allSubjects']]];
		foreach ($this->subjectNames(coverage: $coverage) as $id => $name) {
			$options[] = ['value' => $id, 'label' => $name];
		}

		foreach ($coverage as $row) {
			if (($row['subjectScope'] ?? '') === 'none') {
				$options[] = ['value' => 'none', 'label' => $labels['noSubject']];
				break;
			}
		}

		return new JSONResponse(data: $options);
	}//end subjects()

	/**
	 * Every row of one schema, read with the caller's rights.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>>|null The rows, or null when the caller may not read them.
	 */
	private function schemaRows(string $schema): ?array {
		try {
			$filters = ['register' => self::REGISTER, 'schema' => $schema];
			$found   = $this->objects->findAll(config: ['filters' => $filters, 'limit' => 500]);
		} catch (\Throwable) {
			return null;
		}

		return array_map(fn (mixed $row): array => $this->toArray(value: $row), array_values((array) $found));
	}//end schemaRows()

	/**
	 * A framework's rows of one schema, read with the caller's rights.
	 *
	 * @param string $schema      The schema slug.
	 * @param string $frameworkId The framework.
	 *
	 * @return array<int, array<string, mixed>>|null The rows, or null when the caller may not read them.
	 */
	private function rows(string $schema, string $frameworkId): ?array {
		try {
			$filters = ['register' => self::REGISTER, 'schema' => $schema, 'frameworkId' => $frameworkId];
			$found   = $this->objects->findAll(config: ['filters' => $filters, 'limit' => self::LIMIT]);
		} catch (\Throwable) {
			return null;
		}

		return array_map(fn (mixed $row): array => $this->toArray(value: $row), array_values((array) $found));
	}//end rows()

	/**
	 * Course uuid to name for the subjects the coverage rows name; an unreadable course keeps its id.
	 *
	 * @param array<int, array<string, mixed>> $coverage The CurriculumCoverage rows.
	 *
	 * @return array<string, string>
	 */
	private function subjectNames(array $coverage): array {
		$names = [];
		foreach ($coverage as $row) {
			$id = (string) ($row['subjectId'] ?? '');
			if (($row['subjectScope'] ?? '') !== 'subject' || $id === '' || isset($names[$id]) === true) {
				continue;
			}

			$names[$id] = $id;
			try {
				$course = $this->toArray(value: $this->objects->find(id: $id, options: new ObjectFindOptions(register: self::REGISTER, schema: 'course')));
				foreach (['name', 'code'] as $field) {
					if (($course[$field] ?? '') !== '') {
						$names[$id] = (string) $course[$field];
						break;
					}
				}
			} catch (\Throwable) {
				continue;
			}
		}

		return $names;
	}//end subjectNames()

	/**
	 * The translated words the builders use.
	 *
	 * @return array<string, string>
	 */
	private function labels(): array {
		return [
			'plannedAssessed' => $this->l10n->t('Planned and assessed'),
			'planned'         => $this->l10n->t('Planned'),
			'assessed'        => $this->l10n->t('Assessed'),
			'notCovered'      => $this->l10n->t('Not covered'),
			'allYears'        => $this->l10n->t('All years'),
			'allSubjects'     => $this->l10n->t('All subjects'),
			'noSubject'       => $this->l10n->t('No subject'),
		];
	}//end labels()

	/**
	 * An OpenRegister result as an array with a string `id`.
	 *
	 * @param mixed $value An array or an entity.
	 *
	 * @return array<string, mixed>
	 */
	private function toArray(mixed $value): array {
		if (is_object($value) === true && method_exists($value, 'jsonSerialize') === true) {
			$value = $value->jsonSerialize();
		}

		if (is_array($value) === false) {
			return ['id' => ''];
		}

		$value['id'] = (string) ($value['id'] ?? ($value['@self']['id'] ?? ''));

		return $value;
	}//end toArray()
}//end class
