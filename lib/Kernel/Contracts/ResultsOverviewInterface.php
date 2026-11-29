<?php

/**
 * Learniq Results Overview contract
 *
 * A learner asks the portal for an overview of her results: the final grades
 * of her active enrolment, rendered as one PDF for the current school year
 * and kept with her documents.
 *
 * @category Contracts
 * @package  OCA\Learniq\Kernel\Contracts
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
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */

declare(strict_types=1);

namespace OCA\Learniq\Kernel\Contracts;

use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCP\IUser;

/**
 * Renders and keeps a learner's overview of her results.
 *
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */
interface ResultsOverviewInterface {

	/**
	 * Render the final grades of the learner's active enrolment and keep the
	 * PDF with that enrolment's documents.
	 *
	 * @param PortalLearner $learner The learner, as the portal proved her.
	 *
	 * @return PortalOutcome 201 with the document's title, or a refusal with its reason.
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function request(PortalLearner $learner): PortalOutcome;

	/**
	 * A refusal reason in the learner's words.
	 *
	 * @param string     $reason The reason code.
	 * @param IUser|null $user   The learner, for her language; null for the default.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function message(string $reason, ?IUser $user): string;
}//end interface
