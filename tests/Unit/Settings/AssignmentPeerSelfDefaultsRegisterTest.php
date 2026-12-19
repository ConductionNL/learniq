<?php

/**
 * Unit tests for the peer-review and self-assessment defaults of Assignment.
 *
 * A newly created Assignment must neither allocate reviewers nor prompt for a
 * self-assessment unless a teacher turns the option on, and the two options
 * must be switchable one without the other.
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
 * @spec openspec/specs/assignments/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the Assignment schema's peer-review and self-assessment properties.
 */
class AssignmentPeerSelfDefaultsRegisterTest extends TestCase {

	/**
	 * Properties of the Assignment schema.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $properties;

	/**
	 * Load the Assignment properties once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$config = json_decode($raw, true);
		$this->assertIsArray($config);

		$properties = $config['components']['schemas']['Assignment']['properties'] ?? null;
		$this->assertIsArray($properties, 'the Assignment schema MUST exist');
		$this->properties = $properties;
	}//end setUp()

	/**
	 * Both options are booleans that default to off.
	 *
	 * @return void
	 * @spec   openspec/specs/assignments/spec.md#scenario-peer-review-and-self-assessment-default-to-disabled
	 */
	public function testPeerReviewAndSelfAssessmentDefaultToDisabled(): void {
		foreach (['peerReviewEnabled', 'selfAssessmentEnabled'] as $name) {
			$this->assertArrayHasKey($name, $this->properties);
			$this->assertSame('boolean', $this->properties[$name]['type'], "$name MUST be a boolean");
			$this->assertFalse($this->properties[$name]['default'], "$name MUST default to false");
		}
	}//end testPeerReviewAndSelfAssessmentDefaultToDisabled()

	/**
	 * Self-assessment is its own option, with a timing, and does not require peer review.
	 *
	 * @return void
	 * @spec   openspec/specs/assignments/spec.md#scenario-an-assignment-enables-self-assessment-without-peer-review
	 */
	public function testSelfAssessmentIsIndependentOfPeerReviewAndHasATiming(): void {
		$this->assertArrayNotHasKey('required', $this->properties['selfAssessmentEnabled']);
		$this->assertArrayNotHasKey('dependsOn', $this->properties['selfAssessmentEnabled']);

		$timing = $this->properties['selfAssessmentTiming'];
		$this->assertEqualsCanonicalizing(['before-submission', 'after-submission', 'both'], $timing['enum']);
		$this->assertSame('after-submission', $timing['default']);
	}//end testSelfAssessmentIsIndependentOfPeerReviewAndHasATiming()
}//end class
