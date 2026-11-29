<?php

/**
 * Contract of HourDayPhoto
 *
 * The public surface of HourDayPhoto that other components call, so they depend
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

use OCA\Learniq\Service\Portal\PortalOutcome;

/**
 * Contract of HourDayPhoto.
 *
 * @category Kernel
 * @package  OCA\Learniq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface HourDayPhotoInterface {

	/**
	 * The one photo of an upload, or null when none was sent.
	 *
	 * @param mixed $uploaded What `IRequest::getUploadedFile('photo')` gave.
	 *
	 * @return array{name: string, type: string, tmp_name: string, size: int, count: int}|null
	 *
	 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
	 */
	public function photoOf(mixed $uploaded): ?array;

	/**
	 * Why the photo is refused before the day is written, or null.
	 *
	 * @param array{name: string, type: string, tmp_name: string, size: int, count: int}|null $photo The photo.
	 *
	 * @return PortalOutcome|null
	 *
	 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
	 */
	public function refusal(?array $photo): ?PortalOutcome;

	/**
	 * Keep the photo of a written day on its week and name it on the day line.
	 *
	 * @param PortalOutcome                                                                    $written The day's write.
	 * @param array{name: string, type: string, tmp_name: string, size: int, count: int}|null $photo   The checked photo.
	 * @param string                                                                           $date    The day.
	 *
	 * @return PortalOutcome
	 *
	 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
	 */
	public function keep(PortalOutcome $written, ?array $photo, string $date): PortalOutcome;
}//end interface
