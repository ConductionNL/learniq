<?php

/**
 * Learniq Course Package Object Writer
 *
 * Owns every OpenRegister write a course-package import performs — Course,
 * Lesson, Material, LtiToolPlacement, ItemBank and the remaining
 * schema-generic rows — and resolves the created object's UUID. Extracted out
 * of `CoursePackageImportService` so the three format importers share one
 * persistence seam instead of each carrying an `ObjectService` dependency and
 * its own payload shapes.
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
 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#data-model
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CoursePackage;

use OCA\Learniq\Kernel\Contracts\SegmentServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Creates the Learniq objects a course-package import materialises.
 */
class CoursePackageObjectWriter {

	private const LEARNIQ_REGISTER = 'learniq';

	/**
	 * The Course `level` an imported course gets, per instance segment.
	 *
	 * The Course schema allows po, vo, mbo, hbo, wo and corporate. An imported
	 * package names no level, so the course takes the one of the school this
	 * instance runs as: higher education maps to hbo, a training institute to
	 * corporate.
	 *
	 * @var array<string, string>
	 */
	private const LEVEL_BY_SEGMENT = [
		'po'        => 'po',
		'vo'        => 'vo',
		'mbo'       => 'mbo',
		'he'        => 'hbo',
		'corporate' => 'corporate',
		'training'  => 'corporate',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectService                $objectService OR object service for creating/persisting objects.
	 * @param SegmentServiceInterface|null $segments      The instance segment an imported course takes its level from.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly ?SegmentServiceInterface $segments=null,
	) {
	}//end __construct()

	/**
	 * Create a `Course` object.
	 *
	 * `$metadata` carries what a copy keeps from its source course (level,
	 * language, description, licence, author, subject, NL-LOM levels); only
	 * values {@see CourseMetadataFilter} accepts are written, over the import
	 * defaults. The code is always new and the course always starts as a draft.
	 *
	 * @param string               $title          Course display name.
	 * @param string|null          $parentCourseId Parent Course UUID for nested organization folders.
	 * @param string               $tenantId       Tenant UUID.
	 * @param array<string, mixed> $metadata       Source course row whose metadata the copy keeps.
	 *
	 * @return string|null Created Course UUID.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#data-model
	 * @spec openspec/specs/course-management/spec.md#requirement-installing-a-shared-course-creates-an-independent-copy-that-keeps-the-credit
	 */
	public function createCourse(string $title, ?string $parentCourseId, string $tenantId, array $metadata=[]): ?string {
		$object = [
			'code' => 'IMPORT-' . substr(md5($title . microtime()), 0, 8),
			'name' => $title,
			'level' => $this->importLevel(),
			'language' => 'en',
			'parentCourseId' => $parentCourseId,
			'lifecycle' => 'draft',
			'tenant_id' => $tenantId,
		];

		return $this->create(
			schema: 'course',
			object: array_merge($object, (new CourseMetadataFilter())->filter(course: $metadata))
		);
	}//end createCourse()

	/**
	 * The level an imported course starts with: the instance segment's.
	 *
	 * Before this the writer wrote `other`, which the Course schema refuses,
	 * so every SCORM, Common Cartridge and Moodle import failed on its course.
	 *
	 * @return string One of the Course schema's levels.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-import-a-common-cartridge-or-moodle-course-package-into-the-courselessonmaterial-hierarchy
	 * @spec openspec/specs/course-management/spec.md#requirement-the-package-import-accepts-a-scorm-zip
	 */
	private function importLevel(): string {
		$segment = $this->segments?->currentSegment() ?? SegmentServiceInterface::DEFAULT_SEGMENT;

		return self::LEVEL_BY_SEGMENT[$segment] ?? 'corporate';
	}//end importLevel()

	/**
	 * Create a draft Lesson.
	 *
	 * @param array{courseId: string|null, title: string, order: int, contentType: string, contentRef: string} $lesson   The lesson.
	 * @param string                                                                                            $tenantId Tenant id.
	 *
	 * @return string|null The new Lesson's UUID, or null when it was not created.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#data-model
	 */
	public function createLesson(array $lesson, string $tenantId): ?string {
		return $this->create(
			schema: 'lesson',
			object: [
				'courseId' => $lesson['courseId'],
				'name' => $lesson['title'],
				'order' => $lesson['order'],
				'contentType' => $lesson['contentType'],
				'contentRef' => $lesson['contentRef'],
				'lifecycle' => 'draft',
				'tenant_id' => $tenantId,
			]
		);
	}//end createLesson()

	/**
	 * Create a Material.
	 *
	 * @param array{title: string, kind: string, fileRef: string|null, url: string|null, courseId: string|null} $material The material.
	 * @param string                                                                                              $tenantId Tenant id.
	 *
	 * @return string|null The new Material's UUID, or null when it was not created.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	public function createMaterial(array $material, string $tenantId): ?string {
		return $this->create(
			schema: 'material',
			object: [
				'title' => $material['title'],
				'kind' => $material['kind'],
				'fileRef' => $material['fileRef'] ?? '',
				'url' => $material['url'],
				'courseId' => $material['courseId'],
				'tenant_id' => $tenantId,
			]
		);
	}//end createMaterial()

	/**
	 * Create an `LtiToolPlacement` for an embedded `basiclti` resource.
	 *
	 * @param string|null $courseId Enclosing Course UUID.
	 * @param string $tenantId Tenant UUID.
	 *
	 * @return string|null Created LtiToolPlacement UUID.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-an-lti-resource-becomes-a-placement-not-an-inline-link
	 */
	public function createLtiPlacement(?string $courseId, string $tenantId): ?string {
		return $this->create(
			schema: 'lti-tool-placement',
			object: [
				// Left blank: the package carries no live OpenConnector deployment binding.
				// An admin configures this before the placement can launch — reported as
				// `degraded`, never a silent success.
				'openconnectorDeploymentId' => '',
				'launchMode' => 'resource-link',
				'courseId' => $courseId,
				'lifecycle' => 'draft',
				'tenant_id' => $tenantId,
			]
		);
	}//end createLtiPlacement()

	/**
	 * Create an `ItemBank` to hold a package's imported assessment items.
	 *
	 * @param string $name Item bank display name.
	 * @param string $tenantId Tenant UUID.
	 *
	 * @return string|null Created ItemBank UUID.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#data-model
	 */
	public function createItemBank(string $name, string $tenantId): ?string {
		return $this->create(
			schema: 'item-bank',
			object: ['name' => $name, 'tenant_id' => $tenantId, 'lifecycle' => 'draft']
		);
	}//end createItemBank()

	/**
	 * Create an arbitrary Learniq object in the `learniq` register and return its UUID.
	 *
	 * @param string $schema Target schema slug.
	 * @param array<string, mixed> $object Object payload.
	 *
	 * @return string|null Created object UUID.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#data-model
	 */
	public function create(string $schema, array $object): ?string {
		$saved = $this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: $schema))
		);

		return $this->extractUuid(saved: $saved);
	}//end create()

	/**
	 * Delete a Learniq object from the `learniq` register.
	 *
	 * @param string $schema Schema slug.
	 * @param string $uuid   Object UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#data-model
	 */
	public function delete(string $schema, string $uuid): void {
		$this->objectService->deleteObject(
			new ObjectDeletion(uuid: $uuid, target: new ObjectFindTarget(register: self::LEARNIQ_REGISTER, schema: $schema))
		);
	}//end delete()

	/**
	 * Extract a created object's UUID from an `ObjectService::saveObject()` return value.
	 *
	 * @param mixed $saved Return value of `saveObject()` (array or an ObjectEntity-like object).
	 *
	 * @return string|null The UUID, or null if it could not be resolved.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#data-model
	 */
	private function extractUuid(mixed $saved): ?string {
		if (is_array($saved) === true) {
			return self::stringOrNull(value: ($saved['uuid'] ?? null));
		}

		// `is_callable()`, NOT `method_exists()`. ObjectEntity::getUuid() is
		// OCP\AppFramework\Db\Entity::__call magic, so method_exists() is FALSE
		// for it on a real entity — this branch never fired and extractUuid()
		// returned null for every save, leaving createCourse() with no course
		// id and skipping the whole QTI item-bank import.
		if (is_object($saved) === true && is_callable([$saved, 'getUuid']) === true) {
			return self::stringOrNull(value: $saved->getUuid());
		}

		return null;
	}//end extractUuid()

	/**
	 * The value when it is a string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function stringOrNull(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end stringOrNull()
}//end class
