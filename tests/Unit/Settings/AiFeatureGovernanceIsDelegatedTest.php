<?php

/**
 * The app keeps no AI-feature governance of its own (ai-surface REQ-SAI-006).
 *
 * The EU AI Act feature register, its pages and its DPO guard live in Hermiq.
 * What stays here is the AVG Art. 30 processing declaration of the AiFeature
 * schema. These tests read the shipped files, so a page, a guard or a
 * governance property that comes back fails them.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Settings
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
 * @spec openspec/specs/ai-surface/spec.md#requirement-req-sai-006-the-system-shall-delegate-ai-feature-governance-to-hermiq
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Governance of AI features is delegated to Hermiq.
 */
class AiFeatureGovernanceIsDelegatedTest extends TestCase {

	/**
	 * The page ids the base manifest and its fragments declare.
	 *
	 * @return array<int, string>
	 */
	private function pageIds(): array {
		$root  = __DIR__ . '/../../../src/';
		$files = array_merge([$root . 'manifest.json'], (array)glob($root . 'manifest.d/*.json'));

		$ids = [];
		foreach ($files as $file) {
			$manifest = json_decode((string)file_get_contents($file), true);
			foreach (($manifest['pages'] ?? []) as $page) {
				$ids[] = (string)($page['id'] ?? '');
			}
		}

		return $ids;

	}//end pageIds()

	/**
	 * The AiFeature schema of the shipped register.
	 *
	 * @return array<string, mixed>
	 */
	private function aiFeatureSchema(): array {
		$register = json_decode(
			(string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'),
			true
		);

		return $register['components']['schemas']['AiFeature'];

	}//end aiFeatureSchema()

	/**
	 * No local AI-feature list or detail page is declared.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-surface/spec.md#scenario-local-ai-feature-governance-pages-are-absent
	 */
	public function testNoLocalAiFeaturePagesAreDeclared(): void {
		$ids = $this->pageIds();

		self::assertNotEmpty($ids, 'the manifest declares pages, so the absence below is a decision');
		self::assertNotContains('AiFeatures', $ids);
		self::assertNotContains('AiFeatureDetail', $ids);

	}//end testNoLocalAiFeaturePagesAreDeclared()

	/**
	 * The DPO-acknowledgement guard is gone and the schema carries no governance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-surface/spec.md#scenario-the-dpo-acknowledgement-guard-is-removed
	 */
	public function testTheDpoAcknowledgementGuardIsRemovedAndTheSchemaHoldsNoGovernance(): void {
		self::assertDirectoryExists(__DIR__ . '/../../../lib/Lifecycle');
		self::assertFileDoesNotExist(__DIR__ . '/../../../lib/Lifecycle/AiFeatureDpoAckGuard.php');

		$schema = $this->aiFeatureSchema();
		self::assertArrayNotHasKey('x-openregister-lifecycle', $schema);
		self::assertSame(['slug', 'name', 'description'], array_keys($schema['properties']));

	}//end testTheDpoAcknowledgementGuardIsRemovedAndTheSchemaHoldsNoGovernance()

	/**
	 * The AVG Art. 30 processing declaration stays on the schema.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-surface/spec.md#scenario-the-avg-art-30-processing-carrier-is-retained
	 * @spec   openspec/specs/ai-surface/spec.md#scenario-settings-still-shows-the-avg-art-30-ai-processing-block
	 */
	public function testTheProcessingDeclarationIsRetained(): void {
		$processing = $this->aiFeatureSchema()['x-openregister-processing'];

		self::assertSame('scholiq-ai-features', $processing['code']);
		foreach (['naam', 'doelbinding', 'rechtsgrond', 'dataCategories', 'retentionReference'] as $field) {
			self::assertNotEmpty($processing[$field], "the Art. 30 field {$field} is filled");
		}

	}//end testTheProcessingDeclarationIsRetained()

}//end class
