<?php

/**
 * Learniq Course Store Publication
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Publishes one course to the course store for one person: the checks before
 * a package is built (a registry is configured, the plane can publish and lets
 * this person), the package behind the sharing gate with the two
 * confirmations, and the publish itself. Shared by the store route
 * (`POST /api/store/publish`) and the `learniq.store-package` flow node that
 * the course's declared `publish` action runs.
 *
 * @category Service
 * @package  OCA\Learniq\Service\CourseStore
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CourseStore;

use OCA\Learniq\Exception\SharingBlockedException;
use OCA\Learniq\Kernel\Contracts\CourseShareExportServiceInterface;
use OCA\Learniq\Kernel\Contracts\CourseStorePublisherInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One course to the store, as an outcome and its HTTP status.
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md
 */
class CourseStorePublication {

	/**
	 * Publish outcome => HTTP status.
	 */
	public const PUBLISH_STATUS = [
		CourseStorePublisherInterface::OUTCOME_OK              => Http::STATUS_OK,
		CourseStorePublisherInterface::OUTCOME_NOT_CONFIGURED  => Http::STATUS_OK,
		CourseStorePublisherInterface::OUTCOME_TOO_LARGE       => Http::STATUS_REQUEST_ENTITY_TOO_LARGE,
		CourseStorePublisherInterface::OUTCOME_RATE_LIMITED    => Http::STATUS_TOO_MANY_REQUESTS,
		CourseStorePublisherInterface::OUTCOME_UNREACHABLE     => Http::STATUS_BAD_GATEWAY,
		CourseStorePublisherInterface::OUTCOME_REJECTED        => Http::STATUS_BAD_GATEWAY,
		CourseStorePublisherInterface::OUTCOME_INVALID         => Http::STATUS_BAD_GATEWAY,
		// The descriptor did not opt in: a learniq defect, not the user's.
		CourseStorePublisherInterface::OUTCOME_NOT_PUBLISHABLE => Http::STATUS_INTERNAL_SERVER_ERROR,
		CourseStorePublisherInterface::OUTCOME_NOT_SUPPORTED   => Http::STATUS_NOT_IMPLEMENTED,
	];

	/**
	 * Constructor.
	 *
	 * @param CourseStorePublisherInterface     $publisher    Sends a gated package to the registry.
	 * @param CourseShareExportServiceInterface $shareService The sharing gate and consent record.
	 * @param LoggerInterface                   $logger       Server-side diagnostics only.
	 */
	public function __construct(
		private readonly CourseStorePublisherInterface $publisher,
		private readonly CourseShareExportServiceInterface $shareService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Publish a course for a person.
	 *
	 * @param IUser  $user          The publishing person.
	 * @param string $courseId      UUID of the course.
	 * @param bool   $noPupilData   The person confirms the course holds no pupil data.
	 * @param bool   $rightsCleared The person confirms the rights are cleared.
	 *
	 * @return array{status: int, body: array<string, mixed>} `{outcome, slug}`; 403 forbidden; 422 with `blockers`;
	 *   501 not supported; 500 when the package cannot be built; see PUBLISH_STATUS.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-publishing-sends-a-gated-package-to-the-registry
	 * @spec openspec/specs/course-management/spec.md#requirement-the-plane-decides-who-may-publish-before-a-package-is-built
	 */
	public function publish(IUser $user, string $courseId, bool $noPupilData, bool $rightsCleared): array {
		$blocked = $this->blocked(user: $user);
		if ($blocked !== null) {
			return $blocked;
		}

		try {
			$package = $this->shareService->buildPackage(
				courseId: $courseId,
				userId: $user->getUID(),
				noPupilData: $noPupilData,
				rightsCleared: $rightsCleared,
				purpose: CourseShareExportServiceInterface::PURPOSE_STORE
			);
		} catch (SharingBlockedException $e) {
			return ['status' => Http::STATUS_UNPROCESSABLE_ENTITY, 'body' => ['error' => $e->getMessage(), 'blockers' => $e->getBlockers()]];
		} catch (Throwable $e) {
			$this->logger->error(message: 'Learniq course store: publish failed for ' . $courseId . ': ' . $e->getMessage());
			return ['status' => Http::STATUS_INTERNAL_SERVER_ERROR, 'body' => ['error' => 'The course could not be prepared for the store.']];
		}

		$result = $this->publisher->publish(package: $package);

		return ['status' => (self::PUBLISH_STATUS[$result['outcome']] ?? Http::STATUS_BAD_GATEWAY), 'body' => $result];
	}//end publish()

	/**
	 * Why nothing is published for this person before a package is built, or
	 * null. Asked before the sharing gate runs, so a refusal records no
	 * consent and builds no package.
	 *
	 * @param IUser $user The person.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null
	 */
	private function blocked(IUser $user): ?array {
		// No registry, no gate run and no consent record: nothing would leave.
		if ($this->publisher->isConfigured() === false) {
			return ['status' => Http::STATUS_OK, 'body' => ['outcome' => CourseStorePublisherInterface::OUTCOME_NOT_CONFIGURED, 'slug' => '']];
		}

		if ($this->publisher->supportsPublish() === false) {
			return ['status' => Http::STATUS_NOT_IMPLEMENTED, 'body' => ['outcome' => CourseStorePublisherInterface::OUTCOME_NOT_SUPPORTED, 'slug' => '']];
		}

		if ($this->publisher->mayPublish(user: $user) === false) {
			return ['status' => Http::STATUS_FORBIDDEN, 'body' => ['outcome' => CourseStorePublisherInterface::OUTCOME_FORBIDDEN, 'slug' => '']];
		}

		return null;
	}//end blocked()
}//end class
