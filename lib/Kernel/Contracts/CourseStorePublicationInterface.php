<?php

/**
 * Contract of CourseStorePublication
 *
 * The public surface of CourseStorePublication that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Learniq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Kernel\Contracts;

use OCP\IUser;

/**
 * Contract of CourseStorePublication.
 *
 * @category Kernel
 * @package  OCA\Learniq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface CourseStorePublicationInterface {

	/**
	 * Publish a course to the course store, behind the sharing gate.
	 *
	 * Checks, in order, that a registry is configured, that the plane has a
	 * publish path and takes a publish from this user, then builds the
	 * course's package behind the sharing gate and publishes it.
	 *
	 * @param IUser  $user          The publishing user.
	 * @param string $courseId      UUID of the course.
	 * @param bool   $noPupilData   The user confirms the course holds no pupil data.
	 * @param bool   $rightsCleared The user confirms the rights are cleared.
	 *
	 * @return array{status: int, body: array<string, mixed>} The outcome and its HTTP status.
	 *
	 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
	 */
	public function publish(IUser $user, string $courseId, bool $noPupilData, bool $rightsCleared): array;
}//end interface
