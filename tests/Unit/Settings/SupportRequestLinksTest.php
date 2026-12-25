<?php

/**
 * Unit tests for the links a support request keeps and the pages that list them.
 *
 * Asserts the `$ref` relations of `lib/Settings/learniq_register.json` and the
 * detail-page widgets of `src/manifest.d/learning.json` that read them back.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/learning-plan/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the support-request relations and the widgets that list them.
 */
class SupportRequestLinksTest extends TestCase {

	/**
	 * The schemas of the register.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas;

	/**
	 * The pages of the learning manifest fragment.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $pages;

	/**
	 * Load the register and the fragment once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$root     = __DIR__ . '/../../..';
		$register = json_decode((string) file_get_contents($root . '/lib/Settings/learniq_register.json'), true);
		$manifest = json_decode((string) file_get_contents($root . '/src/manifest.d/learning.json'), true);
		$this->assertIsArray($register);
		$this->assertIsArray($manifest);
		$this->schemas = $register['components']['schemas'];
		$this->pages   = $manifest['pages'];

	}//end setUp()

	/**
	 * Return the `$ref` target of one schema property.
	 *
	 * @param string $schema   Schema name.
	 * @param string $property Property name.
	 *
	 * @return string|null The referenced schema.
	 */
	private function ref(string $schema, string $property): ?string {
		return ($this->schemas[$schema]['properties'][$property]['$ref'] ?? null);
	}//end ref()

	/**
	 * Return the widget with this id from any page of the fragment.
	 *
	 * @param string $id Widget id.
	 *
	 * @return array<string, mixed> The widget.
	 */
	private function widget(string $id): array {
		foreach ($this->pages as $page) {
			foreach (($page['config']['widgets'] ?? []) as $widget) {
				if (($widget['id'] ?? null) === $id) {
					return $widget;
				}
			}
		}

		$this->fail("no widget $id in the learning fragment");
	}//end widget()

	/**
	 * A support request keeps the id of the learning plan it is raised for.
	 *
	 * @return void
	 * @spec   openspec/specs/learning-plan/spec.md#scenario-supportrequest-linked-to-an-existing-learningplan
	 */
	public function testASupportRequestLinksToTheLearningPlan(): void {
		$this->assertSame('LearningPlan', $this->ref('SupportRequest', 'learningPlanId'));
		$this->assertNotContains('learningPlanId', $this->schemas['SupportRequest']['required'], 'a pupil without a plan can still be referred');
	}//end testASupportRequestLinksToTheLearningPlan()

	/**
	 * A request raised from a subgroup carries its origin, and the subgroup page lists by it.
	 *
	 * @return void
	 * @spec   openspec/specs/learning-plan/spec.md#scenario-insufficient-group-level-differentiation-escalates-to-a-supportrequest-linked-back-to-its-origin
	 */
	public function testARequestFromASubgroupIsListedOnThatSubgroupsPage(): void {
		$this->assertSame('GroupPlanSubgroup', $this->ref('SupportRequest', 'originGroupPlanSubgroupId'));
		$this->assertArrayNotHasKey('supportRequestId', $this->schemas['GroupPlanSubgroup']['properties'], 'no schema change to GroupPlanSubgroup');

		$widget = $this->widget('gps-support-requests');
		$this->assertSame('object-list', $widget['type']);
		$this->assertSame('support-request', $widget['content']['schema']);
		$this->assertSame(['originGroupPlanSubgroupId' => '@objectId'], $widget['content']['filter']);
	}//end testARequestFromASubgroupIsListedOnThatSubgroupsPage()

	/**
	 * A TLV application keeps its support request, and that request's page lists it.
	 *
	 * @return void
	 * @spec   openspec/specs/learning-plan/spec.md#scenario-a-coordinator-applies-for-extra-support-from-a-support-request
	 */
	public function testATlvApplicationIsListedOnItsSupportRequestsPage(): void {
		$this->assertSame('SupportRequest', $this->ref('TlvApplication', 'supportRequestId'));

		$widget = $this->widget('sr-tlvs');
		$this->assertSame('tlv-application', $widget['content']['schema']);
		$this->assertSame(['supportRequestId' => '@objectId'], $widget['content']['filter']);
		$this->assertSame(['arrangementType', 'decision', 'validUntil'], array_column($widget['content']['columns'], 'key'));
	}//end testATlvApplicationIsListedOnItsSupportRequestsPage()
}//end class
