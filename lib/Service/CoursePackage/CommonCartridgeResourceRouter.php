<?php

/**
 * Learniq Common Cartridge Resource Router
 *
 * Routes one IMS Common Cartridge resource to its Learniq target (Material /
 * QTI item / LTI placement / dropped), appending exactly one report entry per
 * source resource — nothing is ever silently dropped (the structural
 * anti-Canvas promise, see the proposal's "Why").
 *
 * Legitimate PHP per ADR-031 §"External-format import": parsing ZIP/tar/XML
 * from an external interchange format cannot be expressed declaratively.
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
 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CoursePackage;

use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Maps a single Common Cartridge resource onto Learniq objects + a report entry.
 */
class CommonCartridgeResourceRouter {

	/**
	 * How the log names an object of each schema whose removal failed.
	 *
	 * @var array<string, string>
	 */
	private const DISCARD_LABELS = ['material' => 'Material', 'lti-tool-placement' => 'LTI placement'];

	/**
	 * Why an imported LTI placement is reported degraded: the package binds no deployment.
	 *
	 * @var string
	 */
	private const LTI_UNBOUND_REASON = 'LTI placement created without a configured OpenConnector deployment; '
		. 'an admin must bind a deployment before this tool can be launched.';

	/**
	 * Creates the Learniq objects the package materialises.
	 *
	 * @var CoursePackageObjectWriter
	 */
	private readonly CoursePackageObjectWriter $objectWriter;

	/**
	 * Resolves package-relative file bytes into nc:files.
	 *
	 * @var CoursePackageFileWriter
	 */
	private readonly CoursePackageFileWriter $fileWriter;

	/**
	 * Builds the report entry rows.
	 *
	 * @var CoursePackageImportReporter
	 */
	private readonly CoursePackageImportReporter $reporter;

	/**
	 * Constructor.
	 *
	 * @param CoursePackageOutput $output The object writer, file writer and report entry builder.
	 * @param PackageXmlValueReader $xmlReader Reads weblink side-car XML descriptors.
	 * @param LoggerInterface $logger PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		CoursePackageOutput $output,
		private readonly PackageXmlValueReader $xmlReader,
		private readonly LoggerInterface $logger,
	) {
		$this->objectWriter = $output->objectWriter;
		$this->fileWriter = $output->fileWriter;
		$this->reporter = $output->reporter;
	}//end __construct()

	/**
	 * Route one CC resource and return its one report entry (for QTI
	 * resources a `pending-qti` placeholder, resolved in bulk later by
	 * `CommonCartridgeCourseImporter::importQtiResources()`).
	 *
	 * @param ResourceSlot   $slot    The resource and its Course and Lesson slot.
	 * @param PackageContext $package The extracted package, its importer and tenant.
	 *
	 * @return array<string, mixed> The report entry for this resource.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	public function routeResource(ResourceSlot $slot, PackageContext $package): array {
		$resource = $slot->resource;
		if (str_contains(strtolower($resource['type']), 'scorm') === true) {
			return $this->droppedEntry(resource: $resource, reason: "requires ADR-002's lesson-content importer, not yet implemented");
		}

		try {
			return $this->buildResourceEntry(slot: $slot, package: $package);
		} catch (\Throwable $e) {
			// A per-resource failure never aborts the whole import — it becomes a
			// dropped entry so the report still names every resource (never a
			// silent absence, and never a partially-created object either).
			$this->logger->warning(
				'[CommonCartridgeResourceRouter] Resource {id} failed to import: {msg}',
				['id' => $resource['identifier'], 'msg' => $e->getMessage()]
			);
			return $this->droppedEntry(resource: $resource, reason: 'Import failed: ' . $e->getMessage());
		}//end try
	}//end routeResource()

	/**
	 * Materialise one resource by its manifest classification and return its report entry.
	 *
	 * @param ResourceSlot   $slot    The resource and its Course and Lesson slot.
	 * @param PackageContext $package The extracted package, its importer and tenant.
	 *
	 * @return array<string, mixed> The report entry for this resource.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	private function buildResourceEntry(ResourceSlot $slot, PackageContext $package): array {
		$resource = $slot->resource;
		$classification = $resource['classification'];

		if ($classification === 'webcontent') {
			return $this->importWebContent(slot: $slot, package: $package);
		}

		if ($classification === 'weblink') {
			return $this->importWebLink(slot: $slot, package: $package);
		}

		if ($classification === 'imsqti_item' || $classification === 'imsqti_test') {
			return $this->pendingQtiEntry(resource: $resource);
		}

		if ($classification === 'basiclti') {
			return $this->importBasicLti(slot: $slot, package: $package);
		}

		if ($classification === 'discussion') {
			return $this->droppedEntry(
				resource: $resource,
				reason: 'No Learniq schema represents discussion/forum content — migrate manually.'
			);
		}

		return $this->droppedEntry(resource: $resource, reason: "Resource type not supported: {$resource['type']}.");
	}//end buildResourceEntry()

	/**
	 * Build the `pending-qti` placeholder entry for a QTI/CC assessment resource.
	 *
	 * QTI/CC assessment items are imported in bulk (one ItemBank per package) by
	 * `CommonCartridgeCourseImporter::importQtiResources()`, called once after the
	 * resource walk; this placeholder only guards against double-handling and is
	 * rewritten to its final outcome there.
	 *
	 * @param array<string, mixed> $resource One `CommonCartridgeParser` resource row.
	 *
	 * @return array<string, mixed> The placeholder report entry for this resource.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	private function pendingQtiEntry(array $resource): array {
		return $this->reporter->entry(
			resourceIdentifier: $resource['identifier'],
			resourceType: $resource['type'],
			title: $resource['title'],
			result: ['outcome' => 'pending-qti', 'targetType' => null, 'targetId' => null, 'reason' => null]
		);
	}//end pendingQtiEntry()

	/**
	 * Materialise a `webcontent` resource as a Material plus its owning Lesson.
	 *
	 * @param ResourceSlot   $slot    The resource and its Course and Lesson slot.
	 * @param PackageContext $package The extracted package, its importer and tenant.
	 *
	 * @return array<string, mixed> The report entry for this resource.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	private function importWebContent(ResourceSlot $slot, PackageContext $package): array {
		$resource = $slot->resource;
		$materialId = $this->createWebMaterial(slot: $slot, package: $package);
		$owner = ['schema' => 'material', 'uuid' => $materialId, 'contentType' => 'text'];
		$this->createSlotLesson(slot: $slot, owner: $owner + ['tenantId' => $package->tenantId]);

		$result = ['outcome' => 'imported', 'targetType' => 'material', 'targetId' => $materialId, 'reason' => null];
		return $this->reporter->entry(
			resourceIdentifier: $resource['identifier'],
			resourceType: $resource['type'],
			title: $resource['title'],
			result: $result
		);
	}//end importWebContent()

	/**
	 * Create the document Material of a `webcontent` resource, its file copied out of the package.
	 *
	 * @param ResourceSlot   $slot    The resource and its Course and Lesson slot.
	 * @param PackageContext $package The extracted package, its importer and tenant.
	 *
	 * @return string|null The created Material UUID.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	private function createWebMaterial(ResourceSlot $slot, PackageContext $package): ?string {
		$resource = $slot->resource;
		$fileRef = $this->fileWriter->resolveFileRef(
			dir: $package->dir,
			href: $resource['href'],
			importedBy: $package->importedBy,
			tenantId: $package->tenantId
		);
		$material = ['title' => $slot->lessonTitle ?? $resource['title'], 'kind' => 'document', 'fileRef' => $fileRef];
		$material += ['url' => null, 'courseId' => $slot->courseId];

		return $this->objectWriter->createMaterial(material: $material, tenantId: $package->tenantId);
	}//end createWebMaterial()

	/**
	 * Create the Lesson that shows a resource's object; when it fails, remove that object and rethrow.
	 *
	 * The resource is then reported dropped, so the object it would have shown
	 * must not stay behind.
	 *
	 * @param ResourceSlot                                                                   $slot  The resource and its slot.
	 * @param array{schema: string, uuid: string|null, contentType: string, tenantId: string} $owner The shown object and tenant.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the shown object got no id or the Lesson cannot be saved.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-an-lti-resource-becomes-a-placement-not-an-inline-link
	 */
	private function createSlotLesson(ResourceSlot $slot, array $owner): void {
		if ($owner['uuid'] === null || $owner['uuid'] === '') {
			// A Lesson that points at nothing is never saved: the resource is reported dropped instead.
			throw new RuntimeException((self::DISCARD_LABELS[$owner['schema']] ?? $owner['schema']).' could not be created, so no Lesson shows it');
		}

		$lesson = ['courseId' => $slot->courseId, 'title' => $slot->lessonTitle ?? $slot->resource['title'], 'order' => $slot->lessonOrder ?? 0];
		$lesson += ['contentType' => $owner['contentType'], 'contentRef' => (string) $owner['uuid']];
		try {
			$this->objectWriter->createLesson(lesson: $lesson, tenantId: $owner['tenantId']);
		} catch (\Throwable $e) {
			$this->discardObject(schema: $owner['schema'], uuid: $owner['uuid']);
			throw $e;
		}
	}//end createSlotLesson()

	/**
	 * Remove an object whose Lesson could not be created; a failed removal is logged.
	 *
	 * @param string      $schema The object's schema slug (`material`, `lti-tool-placement`).
	 * @param string|null $uuid   The created object's UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	private function discardObject(string $schema, ?string $uuid): void {
		if ($uuid === null) {
			return;
		}

		try {
			$this->objectWriter->delete(schema: $schema, uuid: $uuid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[CommonCartridgeResourceRouter] '.(self::DISCARD_LABELS[$schema] ?? $schema)
				.' {id} of a dropped resource could not be removed: {msg}',
				['id' => $uuid, 'msg' => $e->getMessage()]
			);
		}
	}//end discardObject()

	/**
	 * Materialise a `weblink` resource as a `link`-kind Material.
	 *
	 * @param ResourceSlot   $slot    The resource and its Course and Lesson slot.
	 * @param PackageContext $package The extracted package, its importer and tenant.
	 *
	 * @return array<string, mixed> The report entry for this resource.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	private function importWebLink(ResourceSlot $slot, PackageContext $package): array {
		$resource = $slot->resource;
		$materialId = $this->objectWriter->createMaterial(
			material: [
				'title' => $slot->lessonTitle ?? $resource['title'],
				'kind' => 'link',
				'fileRef' => null,
				'url' => $this->resolveWeblinkUrl(dir: $package->dir, href: $resource['href']),
				'courseId' => $slot->courseId,
			],
			tenantId: $package->tenantId
		);

		return $this->reporter->entry(
			resourceIdentifier: $resource['identifier'],
			resourceType: $resource['type'],
			title: $resource['title'],
			result: ['outcome' => 'imported', 'targetType' => 'material', 'targetId' => $materialId, 'reason' => null]
		);
	}//end importWebLink()

	/**
	 * Materialise a `basiclti` resource as a degraded LtiToolPlacement plus the `lti` Lesson that shows it.
	 *
	 * The Lesson names the placement in `contentRef`, the shape a manually placed
	 * LTI tool has. When the Lesson cannot be saved the placement is removed again,
	 * so a dropped resource leaves nothing behind.
	 *
	 * @param ResourceSlot   $slot    The resource and its Course and Lesson slot.
	 * @param PackageContext $package The extracted package, its importer and tenant.
	 *
	 * @return array<string, mixed> The report entry for this resource.
	 *
	 * @spec openspec/specs/course-management/spec.md#scenario-an-lti-resource-becomes-a-placement-not-an-inline-link
	 */
	private function importBasicLti(ResourceSlot $slot, PackageContext $package): array {
		$resource    = $slot->resource;
		$placementId = $this->objectWriter->createLtiPlacement(courseId: $slot->courseId, tenantId: $package->tenantId);
		$owner       = ['schema' => 'lti-tool-placement', 'uuid' => $placementId, 'contentType' => 'lti'];
		$this->createSlotLesson(slot: $slot, owner: $owner + ['tenantId' => $package->tenantId]);

		$result = ['outcome' => 'degraded', 'targetType' => 'lti-tool-placement', 'targetId' => $placementId];
		return $this->reporter->entry(
			resourceIdentifier: $resource['identifier'],
			resourceType: $resource['type'],
			title: $resource['title'],
			result: $result + ['reason' => self::LTI_UNBOUND_REASON]
		);
	}//end importBasicLti()

	/**
	 * Build a `dropped` report entry for a resource.
	 *
	 * @param array<string, mixed> $resource One `CommonCartridgeParser` resource row.
	 * @param string|null $reason Human-readable drop reason.
	 *
	 * @return array<string, mixed> The report entry for this resource.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	private function droppedEntry(array $resource, ?string $reason): array {
		return $this->reporter->entry(
			resourceIdentifier: $resource['identifier'],
			resourceType: $resource['type'],
			title: $resource['title'],
			result: ['outcome' => 'dropped', 'targetType' => null, 'targetId' => null, 'reason' => $reason]
		);
	}//end droppedEntry()

	/**
	 * Resolve a CC weblink resource's actual target URL. A CC `imswl` resource's
	 * manifest `href` points at the local weblink XML file, not the target URL —
	 * the real URL lives inside that file as `<webLink><url href="..."/>`. Falls
	 * back to the manifest href itself when the file is missing or unparseable,
	 * so a Material is still created rather than left with no url at all.
	 *
	 * @param string $dir Extracted package directory.
	 * @param string|null $href Package-relative path to the weblink XML file.
	 *
	 * @return string|null The resolved target URL, or null when nothing could be resolved.
	 *
	 * @spec openspec/changes/archive/2026-07-16-course-package-import-export/design.md#fidelity--loss-table
	 */
	private function resolveWeblinkUrl(string $dir, ?string $href): ?string {
		if ($href === null) {
			return null;
		}

		$resolved = $this->xmlReader->readAttribute(path: $dir . '/' . $href, tagName: 'url', attribute: 'href');
		if ($resolved === null) {
			return $href;
		}

		return $resolved;
	}//end resolveWeblinkUrl()
}//end class
