<?php

/**
 * Contract of PageBootReads
 *
 * The public surface of PageBootReads that other components call, so they depend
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
 * Contract of PageBootReads.
 *
 * @category Kernel
 * @package  OCA\Learniq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PageBootReadsInterface {

	/**
	 * The `completionConfigKey` of the manifest's walkthrough block.
	 *
	 * @var string
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_completed_version';

	/**
	 * The setup status document `GET /api/setup/status` answers, for a user who may read it.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array<string, mixed>|null The document, or null when the page should not carry it.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
	 */
	public function setupStatus(IUser $user): ?array;

	/**
	 * The two walkthrough preferences `GET /api/preferences/{key}` answers: the last-seen version and the saved progress.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array{seen: string|null, progress: string|null} Each stored value, or null when unset.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
	 */
	public function walkthroughPreferences(IUser $user): array;

	/**
	 * Every preference the user stored for learniq, as nextcloud-vue reads them
	 * from the page: `{values: {<stored key>: <value>}}`, each key as
	 * `GET /api/preferences/{key}` stores it (`pref_` stripped). A key never
	 * set is absent; `values` is always a JSON object, an empty one too.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array{values: object}
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-page-carries-the-reader-s-stored-preferences
	 */
	public function userPreferences(IUser $user): array;
}//end interface
