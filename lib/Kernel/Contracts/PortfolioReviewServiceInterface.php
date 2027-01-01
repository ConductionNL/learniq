<?php

/**
 * Learniq Portfolio Review Service contract
 *
 * @category Kernel
 * @package  OCA\Learniq\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Kernel\Contracts;

/**
 * Contract of PortfolioReviewService.
 *
 * @category Kernel
 * @package  OCA\Learniq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface PortfolioReviewServiceInterface {

	/**
	 * A portfolio with its entries, each reference resolved to a label.
	 *
	 * @param string $portfolioId The Portfolio.
	 *
	 * @return array{id: string, title: string, kind: string, lifecycle: string, gradeValue: mixed, canGrade: bool,
	 *     entries: array<int, array{id: string, evidenceKind: string, title: string, detail: string}>}|null
	 *         Null when the portfolio does not exist.
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
	 */
	public function read(string $portfolioId): ?array;
}//end interface
