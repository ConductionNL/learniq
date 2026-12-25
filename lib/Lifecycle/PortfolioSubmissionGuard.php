<?php

/**
 * Learniq Portfolio Submission Guard
 *
 * Lifecycle guard for the Portfolio schema's `submit` transition
 * (draft|active → submitted). When the transitioning Portfolio's `templateId`
 * is set, verifies that every PortfolioTemplate.sections[] entry has at least
 * one linked PortfolioEntry (matched by sectionId); blocks the transition
 * (HTTP 422) when any required section has no evidence. When `templateId` is
 * null, the guard allows the transition unconditionally — an untemplated
 * course task (or a personal portfolio, which never offers `submit` in the
 * UI but is not blocked here either) has no required-sections invariant to
 * enforce.
 *
 * Legitimate PHP per ADR-031: "Lifecycle guard — business rule that must run
 * before a state transition and cannot be expressed as a schema declaration."
 * Requires a cross-schema query (Portfolio → PortfolioTemplate →
 * PortfolioEntry). Mirrors SubmissionWindowGuard's `requires:` shape.
 * Referenced from the Portfolio schema's x-openregister-lifecycle.transitions.
 * submit.requires in learniq_register.json.
 *
 * @category Lifecycle
 * @package  OCA\Learniq\Lifecycle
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
 * @spec openspec/specs/eportfolio/spec.md#requirement-portfolio-submission-is-blocked-until-required-template-sections-have-evidence
 */

declare(strict_types=1);

namespace OCA\Learniq\Lifecycle;

use OCA\Learniq\Service\ObjectRowReader;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleTransitionGuardInterface;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;

/**
 * Guards the Portfolio `submit` transition.
 *
 * Behaviour matrix:
 * - templateId is null → always allow (untemplated task / personal portfolio).
 * - PortfolioTemplate not found → block (defensive; a dangling templateId is
 *   treated as "cannot verify coverage", not "nothing required").
 * - Every section has >=1 matching PortfolioEntry (by sectionId) → allow.
 * - Any section has zero matching entries → block.
 *
 * @spec openspec/specs/eportfolio/spec.md#requirement-portfolio-submission-is-blocked-until-required-template-sections-have-evidence
 */
class PortfolioSubmissionGuard implements LifecycleTransitionGuardInterface {
	use DecidesOnStoredOwnership;

	/**
	 * The fields that say whose object this is; read from the stored object, not the payload.
	 *
	 * @return array<int, string>
	 */
	#[\Override]
	protected function storedOwnershipFields(): array {
		return ['learnerId'];
	}//end storedOwnershipFields()

	/**
	 * OR schema slug for PortfolioTemplate.
	 */
	private const TEMPLATE_SCHEMA = 'portfolio-template';

	/**
	 * OR schema slug for PortfolioEntry.
	 */
	private const ENTRY_SCHEMA = 'portfolio-entry';

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OR object service for fetching the template + entries.
	 * @param LoggerInterface $logger PSR logger.
	 * @param LearnerCaller $learnerCaller Decides whether the caller is the portfolio's learner.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
		private readonly LearnerCaller $learnerCaller,
	) {
	}//end __construct()

	/**
	 * OpenRegister lifecycle guard entry-point for `submit`.
	 *
	 * Only the portfolio's learner hands it in (administrators and system calls
	 * are not refused), and only once every required section has evidence.
	 *
	 * @param array<string,mixed> $object The Portfolio as it would be saved.
	 * @param string $action The transition, `submit`.
	 * @param string $userId The caller, or '' without a session.
	 *
	 * @return GuardResult
	 *
	 * @spec openspec/specs/nextcloud-app/spec.md#requirement-a-learner-runs-the-transitions-on-their-own-rows
	 */
	#[\Override]
	public function check(array $object, string $action, string $userId): GuardResult {
		if ($this->learnerCaller->isNamed(userId: $userId, named: ($object['learnerId'] ?? null)) === false) {
			return GuardResult::deny(sprintf('Only the learner this portfolio belongs to can %s it.', $action));
		}

		if ($this->allows(portfolio: $object) === false) {
			return GuardResult::deny('Every required section needs at least one evidence entry.');
		}

		return GuardResult::allow();
	}//end check()

	/**
	 * Whether the portfolio's evidence covers its template.
	 *
	 * @param array<string,mixed> $portfolio The Portfolio data array.
	 *
	 * @return bool True to allow the transition; false blocks it.
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-portfolio-submission-is-blocked-until-required-template-sections-have-evidence
	 */
	private function allows(array $portfolio): bool {
		$templateId = $portfolio['templateId'] ?? null;
		if ($templateId === null || $templateId === '') {
			// No governing template — nothing to verify. Allow unconditionally.
			return true;
		}

		$template = $this->loadTemplate(portfolio: $portfolio, templateId: $templateId);
		if ($template === null) {
			return false;
		}

		return $this->coversRequiredSections(portfolio: $portfolio, sections: ($template['sections'] ?? []));
	}//end allows()

	/**
	 * The portfolio's template, or null (logged) when it can not be resolved.
	 *
	 * @param array<string,mixed> $portfolio  The Portfolio data array.
	 * @param string              $templateId The template it references.
	 *
	 * @return array<string,mixed>|null
	 */
	private function loadTemplate(array $portfolio, string $templateId): ?array {
		$template = $this->rows()->load(schema: self::TEMPLATE_SCHEMA, id: $templateId);
		if ($template === null) {
			$this->logger->warning(
				'[PortfolioSubmissionGuard] Portfolio {id} references PortfolioTemplate {templateId} '
				. 'which could not be resolved; blocking submit.',
				['id' => self::portfolioId(portfolio: $portfolio), 'templateId' => $templateId]
			);
		}

		return $template;
	}//end loadTemplate()

	/**
	 * Whether the portfolio has evidence for every section its template requires.
	 *
	 * @param array<string,mixed> $portfolio The Portfolio data array.
	 * @param mixed               $sections  The template's declared sections.
	 *
	 * @return bool
	 */
	private function coversRequiredSections(array $portfolio, mixed $sections): bool {
		if (empty($sections) === true) {
			// A template with no declared sections has nothing to require.
			return true;
		}

		$requiredSectionIds = $this->requiredSectionIds(sections: $sections);
		if (empty($requiredSectionIds) === true) {
			return true;
		}

		$portfolioId = self::portfolioId(portfolio: $portfolio);
		$coveredSectionIds = $this->coveredSectionIds(portfolioId: (string)$portfolioId);
		$missingSectionIds = array_values(
			array_filter(
				$requiredSectionIds,
				static fn (string $sectionId): bool => isset($coveredSectionIds[$sectionId]) === false
			)
		);

		return $this->coverageVerdict(portfolioId: $portfolioId, missingSectionIds: $missingSectionIds);
	}//end coversRequiredSections()

	/**
	 * Log and answer the coverage: refused while any required section lacks evidence.
	 *
	 * @param mixed             $portfolioId       The Portfolio id, as logged.
	 * @param array<int,string> $missingSectionIds Required sections without evidence.
	 *
	 * @return bool
	 */
	private function coverageVerdict(mixed $portfolioId, array $missingSectionIds): bool {
		if (empty($missingSectionIds) === false) {
			$this->logger->info(
				'[PortfolioSubmissionGuard] Portfolio {id} is missing evidence for required section(s) '
				. '{sections}; blocking submit.',
				['id' => $portfolioId, 'sections' => implode(', ', $missingSectionIds)]
			);
			return false;
		}

		$this->logger->info(
			'[PortfolioSubmissionGuard] Portfolio {id} has evidence for every required section — allowing submit.',
			['id' => $portfolioId]
		);

		return true;
	}//end coverageVerdict()

	/**
	 * The Portfolio's id, else its uuid, else ''.
	 *
	 * @param array<string,mixed> $portfolio The Portfolio data array.
	 *
	 * @return mixed
	 */
	private static function portfolioId(array $portfolio): mixed {
		return $portfolio['id'] ?? ($portfolio['uuid'] ?? '');
	}//end portfolioId()

	/**
	 * Collect the section ids a PortfolioTemplate declares as required.
	 *
	 * A section without a usable `sectionId` cannot be matched against evidence,
	 * so it is not treated as a requirement rather than as an unsatisfiable one.
	 *
	 * @param array<int,array<string,mixed>> $sections The template's declared sections.
	 *
	 * @return array<int,string> Required section ids, in template order.
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-portfolio-submission-is-blocked-until-required-template-sections-have-evidence
	 */
	private function requiredSectionIds(array $sections): array {
		$requiredSectionIds = [];
		foreach ($sections as $section) {
			$sectionId = $section['sectionId'] ?? null;
			if ($sectionId !== null && $sectionId !== '') {
				$requiredSectionIds[] = $sectionId;
			}
		}

		return $requiredSectionIds;
	}//end requiredSectionIds()

	/**
	 * Collect the set of section ids a Portfolio already has evidence for.
	 *
	 * @param string $portfolioId The Portfolio UUID.
	 *
	 * @return array<string,true> Set of covered section ids (keys).
	 *
	 * @spec openspec/specs/eportfolio/spec.md#requirement-portfolio-submission-is-blocked-until-required-template-sections-have-evidence
	 */
	private function coveredSectionIds(string $portfolioId): array {
		$coveredSectionIds = [];
		foreach ($this->rows()->rows(schema: self::ENTRY_SCHEMA, filters: ['portfolioId' => $portfolioId]) as $entryData) {
			$sectionId = $entryData['sectionId'] ?? null;
			if ($sectionId !== null && $sectionId !== '') {
				$coveredSectionIds[$sectionId] = true;
			}
		}

		return $coveredSectionIds;
	}//end coveredSectionIds()

	/**
	 * Reads Learniq rows as plain arrays.
	 *
	 * @return ObjectRowReader
	 */
	private function rows(): ObjectRowReader {
		return new ObjectRowReader(objectService: $this->objectService);
	}//end rows()
}//end class
