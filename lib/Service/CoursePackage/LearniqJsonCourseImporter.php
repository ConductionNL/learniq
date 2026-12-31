<?php

/**
 * Learniq Native JSON Course Importer
 *
 * Reads and re-imports a scholiq-native JSON export
 * (`CoursePackageExportService::exportScholiqJson()`'s own output) — the
 * lossless round-trip path the design's format-support matrix describes.
 *
 * The Course, its direct child Courses (re-parented onto the newly created
 * Course, not the stale exported id), Lessons, Materials (with
 * `contentBase64` bytes written back into `nc:files`), and Rubrics all
 * round-trip cleanly. Assessments are recreated as shells — their `itemRefs`
 * are source-tenant UUIDs that do not resolve in the destination tenant, so
 * they are reported `degraded` rather than silently relinked to the wrong
 * Items; LtiToolPlacements degrade the same way import from a CC package does
 * (no live OpenConnector deployment carried).
 *
 * @category Service
 * @package  OCA\Learniq\Service\CoursePackage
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
 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-lossless-scholiq-native-json-tree
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CoursePackage;

/**
 * Re-imports a scholiq-native JSON course export.
 */
class LearniqJsonCourseImporter {

	private const SOURCE_FORMAT = 'scholiq-json';

	/**
	 * Constructor.
	 *
	 * @param CoursePackageObjectWriter $objectWriter Creates the learniq objects the export materialises.
	 * @param CoursePackageFileWriter $fileWriter Writes `contentBase64` Material bytes into nc:files.
	 * @param CoursePackageImportReporter $reporter Builds and persists the import report.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CoursePackageObjectWriter $objectWriter,
		private readonly CoursePackageFileWriter $fileWriter,
		private readonly CoursePackageImportReporter $reporter,
	) {
	}//end __construct()

	/**
	 * Read a scholiq-native JSON package and persist its import report.
	 *
	 * @param string       $packagePath Absolute path to the uploaded JSON file.
	 * @param ImportOrigin $origin      Who imported which file, when, for which tenant (stamped on every created object).
	 *
	 * @return array<string, mixed> The persisted `CoursePackageImportReport`.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-lossless-scholiq-native-json-tree
	 */
	public function importPackage(string $packagePath, ImportOrigin $origin): array {
		$raw = (string)file_get_contents($packagePath);
		$tree = json_decode($raw, associative: true);

		if (is_array($tree) === false || isset($tree['course']) === false) {
			return $this->reporter->persistReport(
				origin: $origin,
				outcome: new ImportReportOutcome(
					sourceFormat: self::SOURCE_FORMAT,
					courseId: null,
					entries: [],
					errorMessage: 'File is not a valid scholiq-native course export (missing top-level "course" object).',
				),
			);
		}

		$imported = $this->importTree(tree: $tree, origin: $origin);

		return $this->reporter->persistReport(
			origin: $origin,
			outcome: new ImportReportOutcome(
				sourceFormat: self::SOURCE_FORMAT,
				courseId: $imported['courseId'],
				entries: $imported['entries'],
				errorMessage: null
			),
		);
	}//end importPackage()

	/**
	 * Materialise a scholiq-native JSON export's object graph.
	 *
	 * @param array<string, mixed> $tree   The decoded scholiq-native JSON tree.
	 * @param ImportOrigin         $origin Who imported the package (nc:files owner for resolved Material bytes), and the tenant.
	 *
	 * @return array{courseId: string|null, entries: array<int, array<string, mixed>>} The re-created top-level Course and the report entries.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-lossless-scholiq-native-json-tree
	 */
	private function importTree(array $tree, ImportOrigin $origin): array {
		$courseData = (array)($tree['course'] ?? []);
		// The copy keeps the source course's metadata, so a CC BY licence and
		// its author survive an install from the course store
		// (lesson-sharing-via-store-plane); invalid values are dropped.
		$courseId = $this->objectWriter->createCourse(
			title: (string)($courseData['name'] ?? 'Imported course'),
			parentCourseId: null,
			tenantId: $origin->tenantId,
			metadata: $courseData
		);
		$course = $this->courseEntry(courseData: $courseData, courseId: $courseId);
		$scope = ['courseId' => $courseId, 'importedBy' => $origin->importedBy, 'tenantId' => $origin->tenantId];

		return [
			'courseId' => $courseId,
			'entries' => array_merge(
				[$course],
				$this->importChildCourses(tree: $tree, scope: $scope),
				$this->importLessons(tree: $tree, scope: $scope),
				$this->importMaterials(tree: $tree, scope: $scope),
				$this->importRubrics(tree: $tree, scope: $scope),
				$this->importAssessments(tree: $tree, scope: $scope),
				$this->importLtiPlacements(tree: $tree, scope: $scope),
			),
		];
	}//end importTree()

	/**
	 * The report entry of the re-created top-level Course.
	 *
	 * @param array<string, mixed> $courseData The exported course.
	 * @param string|null          $courseId   The re-created course.
	 *
	 * @return array<string, mixed>
	 */
	private function courseEntry(array $courseData, ?string $courseId): array {
		return $this->reporter->entry(
			resourceIdentifier: $this->sourceIdentifier(row: $courseData, fallback: 'course'),
			resourceType: 'course',
			title: (string)($courseData['name'] ?? ''),
			result: ['outcome' => 'imported', 'targetType' => 'course', 'targetId' => $courseId, 'reason' => null]
		);
	}//end courseEntry()

	/**
	 * Re-create the export's direct child Courses under the new Course.
	 *
	 * @param array<string, mixed>                                            $tree  The decoded scholiq-native JSON tree.
	 * @param array{courseId: string|null, importedBy: string, tenantId: string} $scope The re-created Course, the nc:files owner and the tenant.
	 *
	 * @return array<int, array<string, mixed>> The report entries.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-lossless-scholiq-native-json-tree
	 */
	private function importChildCourses(array $tree, array $scope): array {
		$entries = [];
		foreach ((array)($tree['childCourses'] ?? []) as $child) {
			$child = (array)$child;
			$childCourseId = $this->objectWriter->createCourse(
				title: (string)($child['name'] ?? 'Imported module'),
				parentCourseId: $scope['courseId'],
				tenantId: $scope['tenantId']
			);
			$entries[] = $this->reporter->entry(
				resourceIdentifier: $this->sourceIdentifier(row: $child, fallback: 'child-course'),
				resourceType: 'course',
				title: (string)($child['name'] ?? ''),
				result: ['outcome' => 'imported', 'targetType' => 'course', 'targetId' => $childCourseId, 'reason' => null]
			);
		}

		return $entries;
	}//end importChildCourses()

	/**
	 * Re-create the export's Lessons under the new Course.
	 *
	 * @param array<string, mixed>                                            $tree  The decoded scholiq-native JSON tree.
	 * @param array{courseId: string|null, importedBy: string, tenantId: string} $scope The re-created Course, the nc:files owner and the tenant.
	 *
	 * @return array<int, array<string, mixed>> The report entries.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-lossless-scholiq-native-json-tree
	 */
	private function importLessons(array $tree, array $scope): array {
		$entries = [];
		foreach ((array)($tree['lessons'] ?? []) as $lesson) {
			$lesson = (array)$lesson;
			$lessonId = $this->objectWriter->createLesson(
				lesson: [
					'courseId' => $scope['courseId'],
					'title' => (string)($lesson['name'] ?? ''),
					'order' => (int)($lesson['order'] ?? 0),
					'contentType' => (string)($lesson['contentType'] ?? 'text'),
					'contentRef' => (string)($lesson['contentRef'] ?? ''),
				],
				tenantId: $scope['tenantId']
			);
			$entries[] = $this->reporter->entry(
				resourceIdentifier: $this->sourceIdentifier(row: $lesson, fallback: 'lesson'),
				resourceType: 'lesson',
				title: (string)($lesson['name'] ?? ''),
				result: ['outcome' => 'imported', 'targetType' => 'lesson', 'targetId' => $lessonId, 'reason' => null]
			);
		}

		return $entries;
	}//end importLessons()

	/**
	 * Re-create the export's Materials, writing any `contentBase64` bytes back
	 * into `nc:files` so the destination tenant can resolve them.
	 *
	 * @param array<string, mixed>                                            $tree  The decoded scholiq-native JSON tree.
	 * @param array{courseId: string|null, importedBy: string, tenantId: string} $scope The re-created Course, the nc:files owner and the tenant.
	 *
	 * @return array<int, array<string, mixed>> The report entries.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-lossless-scholiq-native-json-tree
	 */
	private function importMaterials(array $tree, array $scope): array {
		$entries = [];
		foreach ((array)($tree['materials'] ?? []) as $material) {
			$material = (array)$material;
			$fileRef = $this->materialFileRef(material: $material, scope: $scope);
			$materialId = $this->objectWriter->createMaterial(
				material: [
					'title' => (string)($material['title'] ?? ''),
					'kind' => (string)($material['kind'] ?? 'document'),
					'fileRef' => $fileRef,
					'url' => $material['url'] ?? null,
					'courseId' => $scope['courseId'],
				],
				tenantId: $scope['tenantId']
			);
			$entries[] = $this->reporter->entry(
				resourceIdentifier: $this->sourceIdentifier(row: $material, fallback: 'material'),
				resourceType: 'material',
				title: (string)($material['title'] ?? ''),
				result: ['outcome' => 'imported', 'targetType' => 'material', 'targetId' => $materialId, 'reason' => null]
			);
		}//end foreach

		return $entries;
	}//end importMaterials()

	/**
	 * Write a Material's `contentBase64` bytes into `nc:files`; null when it carries none.
	 *
	 * @param array<string, mixed>                                            $material The exported Material.
	 * @param array{courseId: string|null, importedBy: string, tenantId: string} $scope    The re-created Course, the nc:files owner and the tenant.
	 *
	 * @return string|null The file reference the writer returns, or null.
	 */
	private function materialFileRef(array $material, array $scope): ?string {
		if (empty($material['contentBase64']) === true) {
			return null;
		}

		return $this->fileWriter->writeBase64ToFiles(
			base64Content: (string)$material['contentBase64'],
			title: (string)($material['title'] ?? 'material'),
			importedBy: $scope['importedBy'],
			tenantId: $scope['tenantId'],
		);
	}//end materialFileRef()

	/**
	 * Re-create the export's Rubrics.
	 *
	 * @param array<string, mixed>                                            $tree  The decoded scholiq-native JSON tree.
	 * @param array{courseId: string|null, importedBy: string, tenantId: string} $scope The re-created Course, the nc:files owner and the tenant.
	 *
	 * @return array<int, array<string, mixed>> The report entries.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-lossless-scholiq-native-json-tree
	 */
	private function importRubrics(array $tree, array $scope): array {
		$entries = [];
		foreach ((array)($tree['rubrics'] ?? []) as $rubric) {
			$rubric = (array)$rubric;
			$rubricId = $this->objectWriter->create(
				schema: 'rubric',
				object: [
					'name' => $rubric['name'] ?? '',
					'criteria' => $rubric['criteria'] ?? [],
					'maxPoints' => $rubric['maxPoints'] ?? 100,
					'lifecycle' => 'draft',
					'tenant_id' => $scope['tenantId'],
				]
			);
			$entries[] = $this->reporter->entry(
				resourceIdentifier: $this->sourceIdentifier(row: $rubric, fallback: 'rubric'),
				resourceType: 'rubric',
				title: (string)($rubric['name'] ?? ''),
				result: ['outcome' => 'imported', 'targetType' => 'rubric', 'targetId' => $rubricId, 'reason' => null]
			);
		}//end foreach

		return $entries;
	}//end importRubrics()

	/**
	 * Re-create the export's Assessments as degraded shells — their `itemRefs`
	 * are source-tenant UUIDs that do not resolve here.
	 *
	 * @param array<string, mixed>                                            $tree  The decoded scholiq-native JSON tree.
	 * @param array{courseId: string|null, importedBy: string, tenantId: string} $scope The re-created Course, the nc:files owner and the tenant.
	 *
	 * @return array<int, array<string, mixed>> The report entries.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-exporting-a-course-produces-a-lossless-scholiq-native-json-tree
	 */
	private function importAssessments(array $tree, array $scope): array {
		$entries = [];
		foreach ((array)($tree['assessments'] ?? []) as $assessment) {
			$assessment = (array)$assessment;
			$assessmentId = $this->objectWriter->create(
				schema: 'exam',
				object: [
					'title' => $assessment['title'] ?? '',
					'courseId' => $scope['courseId'],
					'lifecycle' => 'draft',
					'tenant_id' => $scope['tenantId'],
				]
			);
			$entries[] = $this->assessmentEntry(assessment: $assessment, assessmentId: $assessmentId);
		}//end foreach

		return $entries;
	}//end importAssessments()

	/**
	 * The report entry of a re-created Assessment shell: degraded, its item references do not resolve.
	 *
	 * @param array<string, mixed> $assessment   The exported Assessment.
	 * @param string|null          $assessmentId The re-created exam.
	 *
	 * @return array<string, mixed>
	 */
	private function assessmentEntry(array $assessment, ?string $assessmentId): array {
		return $this->reporter->entry(
			resourceIdentifier: $this->sourceIdentifier(row: $assessment, fallback: 'assessment'),
			resourceType: 'assessment',
			title: (string)($assessment['title'] ?? ''),
			result: [
				'outcome' => 'degraded',
				'targetType' => 'assessment',
				'targetId' => $assessmentId,
				'reason' => 'Item references are source-tenant UUIDs and do not resolve here; '
				. 're-import the ItemBank via QTI package import to relink.',
			]
		);
	}//end assessmentEntry()

	/**
	 * Re-create the export's LtiToolPlacements as degraded placements — no
	 * live OpenConnector deployment binding travels in the package.
	 *
	 * @param array<string, mixed>                                            $tree  The decoded scholiq-native JSON tree.
	 * @param array{courseId: string|null, importedBy: string, tenantId: string} $scope The re-created Course, the nc:files owner and the tenant.
	 *
	 * @return array<int, array<string, mixed>> The report entries.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-an-lti-resource-becomes-a-placement-not-an-inline-link
	 */
	private function importLtiPlacements(array $tree, array $scope): array {
		$entries = [];
		foreach ((array)($tree['ltiPlacements'] ?? []) as $placement) {
			$placement = (array)$placement;
			$placementId = $this->objectWriter->createLtiPlacement(courseId: $scope['courseId'], tenantId: $scope['tenantId']);
			$entries[] = $this->reporter->entry(
				resourceIdentifier: $this->sourceIdentifier(row: $placement, fallback: 'lti-placement'),
				resourceType: 'lti-tool-placement',
				title: 'LTI tool placement',
				result: [
					'outcome' => 'degraded',
					'targetType' => 'lti-tool-placement',
					'targetId' => $placementId,
					'reason' => 'LTI placement re-created without a configured OpenConnector deployment; '
					. 'an admin must bind a deployment before this tool can be launched.',
				]
			);
		}

		return $entries;
	}//end importLtiPlacements()

	/**
	 * Resolve the source identifier a re-imported row is reported under.
	 *
	 * @param array<string, mixed> $row One decoded export row.
	 * @param string $fallback Identifier to use when the row carries neither `id` nor `uuid`.
	 *
	 * @return string The source identifier.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-every-course-package-import-produces-a-coursepackageimportreport-naming-every-resources-outcome
	 */
	private function sourceIdentifier(array $row, string $fallback): string {
		return (string)($row['id'] ?? $row['uuid'] ?? $fallback);
	}//end sourceIdentifier()
}//end class
