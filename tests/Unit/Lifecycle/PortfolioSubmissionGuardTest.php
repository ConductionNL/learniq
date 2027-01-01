<?php

/**
 * Learniq PortfolioSubmissionGuard unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Lifecycle\LearnerCaller;
use OCA\Learniq\Lifecycle\PortfolioSubmissionGuard;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for the PortfolioSubmissionGuard lifecycle guard (Portfolio `submit`, draft|active
 * → submitted).
 *
 * @spec openspec/specs/eportfolio/spec.md#requirement-portfolio-submission-is-blocked-until-required-template-sections-have-evidence
 */
class PortfolioSubmissionGuardTest extends TestCase {

	/**
	 * Build a guard backed by an ObjectService stub.
	 *
	 * @param array<string, mixed>|null $template The PortfolioTemplate returned for
	 *                                            portfolio-template lookups, or null when
	 *                                            the template cannot be resolved.
	 * @param array<int, array<string, mixed>> $entries PortfolioEntry rows returned for
	 *                                                  portfolio-entry lookups.
	 *
	 * @return PortfolioSubmissionGuard
	 */
	private function makeGuard(?array $template, array $entries = []): PortfolioSubmissionGuard {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($template, $entries) {
				if ($config['filters']['schema'] === 'portfolio-template') {
					return ($template === null) ? [] : [$template];
				}

				if ($config['filters']['schema'] === 'portfolio-entry') {
					return $entries;
				}

				return [];
			}
		);

		return new PortfolioSubmissionGuard($objectService, $this->createMock(LoggerInterface::class), new LearnerCaller($this->createMock(IGroupManager::class)));
	}//end makeGuard()

	/**
	 * A null templateId always allows the transition unconditionally — an untemplated course
	 * task (or a personal portfolio) has no required-sections invariant to enforce.
	 *
	 * @return void
	 */
	public function testNoTemplateAllowsUnconditionally(): void {
		$guard = $this->makeGuard(null);
		$context = ['object' => ['id' => 'portfolio-1', 'templateId' => null]];

		$this->assertTrue($guard->check($context['object'], 'submit', '')->isAllowed());

	}//end testNoTemplateAllowsUnconditionally()

	/**
	 * Scenario: "Submission is refused when a required section has no evidence" — a
	 * two-section template where the learner only covered one section blocks submit.
	 *
	 * @return void
	 * @spec   openspec/specs/eportfolio/spec.md#scenario-submission-is-refused-when-a-required-section-has-no-evidence
	 */
	public function testMissingSectionEvidenceRefused(): void {
		$template = [
			'id' => 'template-1',
			'sections' => [
				['sectionId' => 'section-a', 'label' => 'Section A'],
				['sectionId' => 'section-b', 'label' => 'Section B'],
			],
		];
		$entries = [
			['id' => 'entry-1', 'portfolioId' => 'portfolio-1', 'sectionId' => 'section-a'],
		];

		$guard = $this->makeGuard($template, $entries);
		$context = ['object' => ['id' => 'portfolio-1', 'templateId' => 'template-1']];

		$this->assertFalse($guard->check($context['object'], 'submit', '')->isAllowed());

	}//end testMissingSectionEvidenceRefused()

	/**
	 * Scenario: "Submission succeeds once every required section has evidence" — every
	 * declared section has at least one matching PortfolioEntry.
	 *
	 * @return void
	 */
	public function testEverySectionCoveredAllowed(): void {
		$template = [
			'id' => 'template-1',
			'sections' => [
				['sectionId' => 'section-a', 'label' => 'Section A'],
				['sectionId' => 'section-b', 'label' => 'Section B'],
			],
		];
		$entries = [
			['id' => 'entry-1', 'portfolioId' => 'portfolio-1', 'sectionId' => 'section-a'],
			['id' => 'entry-2', 'portfolioId' => 'portfolio-1', 'sectionId' => 'section-b'],
		];

		$guard = $this->makeGuard($template, $entries);
		$context = ['object' => ['id' => 'portfolio-1', 'templateId' => 'template-1']];

		$this->assertTrue($guard->check($context['object'], 'submit', '')->isAllowed());

	}//end testEverySectionCoveredAllowed()

	/**
	 * A dangling templateId (the referenced PortfolioTemplate cannot be resolved) is treated
	 * defensively — "cannot verify coverage" blocks the transition rather than allowing it.
	 *
	 * @return void
	 */
	public function testUnresolvableTemplateBlocksDefensively(): void {
		$guard = $this->makeGuard(null);
		$context = ['object' => ['id' => 'portfolio-1', 'templateId' => 'missing-template']];

		$this->assertFalse($guard->check($context['object'], 'submit', '')->isAllowed());

	}//end testUnresolvableTemplateBlocksDefensively()

	/**
	 * A template with no declared sections has nothing to require — allow unconditionally.
	 *
	 * @return void
	 */
	public function testTemplateWithNoSectionsAllows(): void {
		$template = ['id' => 'template-1', 'sections' => []];
		$guard = $this->makeGuard($template, []);
		$context = ['object' => ['id' => 'portfolio-1', 'templateId' => 'template-1']];

		$this->assertTrue($guard->check($context['object'], 'submit', '')->isAllowed());

	}//end testTemplateWithNoSectionsAllows()

	/**
	 * Through checkTransition() the learner is read from the stored portfolio, so a
	 * payload that renames the learner cannot let someone else hand it in.
	 *
	 * @return void
	 */
	public function testTheStoredLearnerDecidesWhoSubmits(): void {
		$stored = new \OCA\OpenRegister\Db\ObjectEntity();
		$stored->setObject(['id' => 'portfolio-1', 'learnerId' => 'pupil-1', 'templateId' => null]);
		$payload = ['id' => 'portfolio-1', 'learnerId' => 'intruder', 'templateId' => null];
		$guard = $this->makeGuard(null);

		$byIntruder = $guard->checkTransition(
			new \OCA\OpenRegister\Lifecycle\LifecycleGuardContext(object: $payload, stored: $stored, action: 'submit', userId: 'intruder')
		);
		$byPupil = $guard->checkTransition(
			new \OCA\OpenRegister\Lifecycle\LifecycleGuardContext(object: $payload, stored: $stored, action: 'submit', userId: 'pupil-1')
		);

		$this->assertSame('Only the learner this portfolio belongs to can submit it.', $byIntruder->getMessage());
		$this->assertTrue($byPupil->isAllowed());
	}//end testTheStoredLearnerDecidesWhoSubmits()
}//end class
