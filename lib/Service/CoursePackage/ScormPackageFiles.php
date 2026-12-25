<?php

/**
 * Learniq SCORM Package Files
 *
 * Reads one file of a SCORM lesson's unpacked package for the lesson player
 * (content-scorm-package-upload). The package was unpacked into the importing
 * user's Files under `Learniq/<tenant>/<courseId>/scorm` (ScormCourseImporter);
 * a learner has no access to those Files, so the file is read here, from the
 * importer's folder, after the caller's own read of the lesson succeeded.
 * A path that would leave the package folder (`..`, an absolute path, a drive
 * letter, a NUL byte) is never read.
 *
 * @category Service
 * @package  OCA\Learniq\Service\CoursePackage
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-content-scorm-package-upload/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CoursePackage;

use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Throwable;

/**
 * Resolves a lesson's package folder and reads one file of it.
 *
 * @spec openspec/specs/course-management/spec.md#requirement-the-package-import-accepts-a-scorm-zip
 */
class ScormPackageFiles {

	/**
	 * The lesson content types whose `contentRef` names an unpacked package file.
	 */
	private const PACKAGE_TYPES = ['scorm12', 'scorm2004'];

	/**
	 * The register holding the import reports.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The import report schema (who imported which course).
	 */
	private const REPORT_SCHEMA = 'course-package-import-report';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService Reads the course's import report.
	 * @param IRootFolder   $rootFolder    The importer's Files.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly IRootFolder $rootFolder,
	) {
	}//end __construct()

	/**
	 * The package folder of a `contentRef`: `Learniq/<tenant>/<courseId>/scorm`.
	 *
	 * @param string $contentRef The lesson's contentRef.
	 *
	 * @return array{root: string, courseId: string, launch: string}|null Null when it names no package file.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The unpacker's path rule is the one rule for what stays inside a package.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-the-package-import-accepts-a-scorm-zip
	 */
	public static function packageOf(string $contentRef): ?array {
		$matched = preg_match('#^/?(Learniq/[^/]+/([^/]+)/scorm)/(.+)$#', $contentRef, $parts);
		if ($matched !== 1 || (new ScormEntryName())->staysInside(name: $parts[3]) === false) {
			return null;
		}

		return ['root' => $parts[1], 'courseId' => $parts[2], 'launch' => $parts[3]];
	}//end packageOf()

	/**
	 * Read one file of the lesson's package.
	 *
	 * The caller MUST have read `$lesson` with its own rights first; this
	 * method only locates the importer's copy of the files.
	 *
	 * @param array<string, mixed> $lesson The lesson, as the caller read it.
	 * @param string               $path   The file's path inside the package folder.
	 *
	 * @return array{content: string, mimeType: string, name: string}|null Null when there is no such file.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The unpacker's path rule is the one rule for what stays inside a package.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-the-package-import-accepts-a-scorm-zip
	 */
	public function read(array $lesson, string $path): ?array {
		$package = $this->packageFor(lesson: $lesson, path: $path);
		if ($package === null) {
			return null;
		}

		$importedBy = $this->importerOf(courseId: $package['courseId']);
		if ($importedBy === null) {
			return null;
		}

		return $this->fileOf(importedBy: $importedBy, file: $package['root'] . '/' . ltrim($path, './'));
	}//end read()

	/**
	 * The package a lesson's file belongs to, when the lesson and the path may be read.
	 *
	 * @param array<string, mixed> $lesson The lesson.
	 * @param string               $path   The file's path inside the package folder.
	 *
	 * @return array{courseId: string, root: string}|null
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The unpacker's path rule is the one rule for what stays inside a package.
	 */
	private function packageFor(array $lesson, string $path): ?array {
		if ($this->isPackageFile(lesson: $lesson, path: $path) === false) {
			return null;
		}

		$package = self::packageOf(contentRef: (string)($lesson['contentRef'] ?? ''));
		if ($package === null || (string)($lesson['courseId'] ?? '') !== $package['courseId']) {
			return null;
		}

		return $package;
	}//end packageFor()

	/**
	 * Whether the lesson holds a package and the path stays inside it.
	 *
	 * @param array<string, mixed> $lesson The lesson.
	 * @param string               $path   The file's path inside the package folder.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) The unpacker's path rule is the one rule for what stays inside a package.
	 */
	private function isPackageFile(array $lesson, string $path): bool {
		return in_array($lesson['contentType'] ?? null, self::PACKAGE_TYPES, true) === true
			&& (new ScormEntryName())->staysInside(name: $path) === true;
	}//end isPackageFile()

	/**
	 * One file out of the importer's Files, or null when it is absent or not a file.
	 *
	 * @param string $importedBy The importing user.
	 * @param string $file       The path under that user's folder.
	 *
	 * @return array{content: string, mimeType: string, name: string}|null
	 */
	private function fileOf(string $importedBy, string $file): ?array {
		try {
			$node = $this->rootFolder->getUserFolder($importedBy)->get($file);
			if (($node instanceof File) === false) {
				return null;
			}

			return ['content' => (string)$node->getContent(), 'mimeType' => $node->getMimetype(), 'name' => $node->getName()];
		} catch (Throwable $e) {
			return null;
		}
	}//end fileOf()

	/**
	 * Who imported a course: the user whose Files hold its package. Read as
	 * the system, after the caller's read of the lesson.
	 *
	 * @param string $courseId The course.
	 *
	 * @return string|null
	 */
	private function importerOf(string $courseId): ?string {
		try {
			$rows = $this->objectService->findAll(
				config: [
					'filters' => ['register' => self::REGISTER, 'schema' => self::REPORT_SCHEMA, 'courseId' => $courseId],
					'limit' => 1,
				],
				_rbac: false
			);
		} catch (Throwable $e) {
			return null;
		}

		foreach ($rows as $row) {
			$importedBy = $this->importedByOf(row: $row);
			if ($importedBy !== '') {
				return $importedBy;
			}
		}

		return null;
	}//end importerOf()

	/**
	 * The importing user a report row names, or an empty string.
	 *
	 * @param mixed $row A row as the object service returned it.
	 *
	 * @return string
	 */
	private function importedByOf(mixed $row): string {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		return (string)($row['importedBy'] ?? '');
	}//end importedByOf()
}//end class
