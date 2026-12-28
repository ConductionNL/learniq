<?php

/**
 * Learniq Course Store Publication
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Publishes one course to the course store: the checks made before a package
 * is built (a registry is configured, the plane has a publish path and takes a
 * publish from this user), then the package behind the sharing gate, then the
 * publish itself. StoreController's publish route and the `learniq.store-package`
 * flow node both go through here, so the two paths cannot drift.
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
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\CourseStore;

use OCA\Learniq\Exception\SharingBlockedException;
use OCA\Learniq\Kernel\Contracts\CourseShareExportServiceInterface;
use OCA\Learniq\Kernel\Contracts\CourseStorePublicationInterface;
use OCA\Learniq\Kernel\Contracts\CourseStorePublisherInterface;
use OCP\AppFramework\Http;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The checks, the sharing gate and the publish of one course.
 *
 * @spec openspec/specs/course-management/spec.md#requirement-publishing-sends-a-gated-package-to-the-registry
 */
class CourseStorePublication implements CourseStorePublicationInterface {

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
	 * Publish a course to the course store, behind the sharing gate.
	 *
	 * @param IUser  $user          The publishing user.
	 * @param string $courseId      UUID of the course.
	 * @param bool   $noPupilData   The user confirms the course holds no pupil data.
	 * @param bool   $rightsCleared The user confirms the rights are cleared.
	 *
	 * @return array{status: int, body: array<string, mixed>} `{outcome, slug}`; 403 `forbidden`; 422 with
	 *                                                      `blockers`; 501 `publish_not_supported`; see PUBLISH_STATUS.
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
	 * @spec openspec/specs/course-management/spec.md#requirement-publishing-sends-a-gated-package-to-the-registry
	 * @spec openspec/specs/course-management/spec.md#requirement-the-plane-decides-who-may-publish-before-a-package-is-built
	 */
	#[\Override]
	public function publish(IUser $user, string $courseId, bool $noPupilData, bool $rightsCleared): array {
		$blocked = $this->publishBlocked(user: $user);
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
		} catch (Throwable $e) {
			return $this->packageFailure(error: $e, courseId: $courseId);
		}

		$outcome = $this->publisher->publish(package: $package);

		return self::result(status: (self::PUBLISH_STATUS[$outcome['outcome']] ?? Http::STATUS_BAD_GATEWAY), body: $outcome);

	}//end publish()

	/**
	 * The answer for a package that could not be built: refused by the sharing gate, or an unexpected failure.
	 *
	 * @param Throwable $error    What stopped the build.
	 * @param string    $courseId The course being published.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private function packageFailure(Throwable $error, string $courseId): array {
		if ($error instanceof SharingBlockedException) {
			return self::result(
				status: Http::STATUS_UNPROCESSABLE_ENTITY,
				body: ['error' => $error->getMessage(), 'blockers' => $error->getBlockers()]
			);
		}

		$this->logger->error(message: 'Learniq course store: publish failed for ' . $courseId . ': ' . $error->getMessage());
		return self::result(
			status: Http::STATUS_INTERNAL_SERVER_ERROR,
			body: ['error' => 'The course could not be prepared for the store.']
		);
	}//end packageFailure()

	/**
	 * Why nothing is published for this caller before a package is built: no
	 * registry is configured, OpenRegister has no publish path, or the plane
	 * refuses the user; null when none of these. A refusal records no consent
	 * and builds no package.
	 *
	 * @param IUser $user The caller.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
	 */
	private function publishBlocked(IUser $user): ?array {
		// No registry, no gate run and no consent record: nothing would leave.
		if ($this->publisher->isConfigured() === false) {
			return self::outcome(status: Http::STATUS_OK, outcome: CourseStorePublisherInterface::OUTCOME_NOT_CONFIGURED);
		}

		if ($this->publisher->supportsPublish() === false) {
			return self::outcome(status: Http::STATUS_NOT_IMPLEMENTED, outcome: CourseStorePublisherInterface::OUTCOME_NOT_SUPPORTED);
		}

		if ($this->publisher->mayPublish(user: $user) === false) {
			return self::outcome(status: Http::STATUS_FORBIDDEN, outcome: CourseStorePublisherInterface::OUTCOME_FORBIDDEN);
		}

		return null;

	}//end publishBlocked()

	/**
	 * A refusal before anything was built: the outcome and an empty slug.
	 *
	 * @param int    $status  The HTTP status.
	 * @param string $outcome The outcome code.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private static function outcome(int $status, string $outcome): array {
		return self::result(status: $status, body: ['outcome' => $outcome, 'slug' => '']);

	}//end outcome()

	/**
	 * One result.
	 *
	 * @param int                  $status The HTTP status.
	 * @param array<string, mixed> $body   The response body.
	 *
	 * @return array{status: int, body: array<string, mixed>}
	 */
	private static function result(int $status, array $body): array {
		return ['status' => $status, 'body' => $body];

	}//end result()
}//end class
