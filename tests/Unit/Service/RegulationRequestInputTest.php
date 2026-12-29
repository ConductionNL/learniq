<?php

/**
 * Tests for RegulationRequestInput: the audience and due date of an assignment request.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-an-assignment-can-be-narrowed-to-one-audience
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\RegulationAudienceResolver;
use OCA\Learniq\Service\RegulationRequestInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RegulationRequestInput.
 */
#[CoversClass(RegulationRequestInput::class)]
class RegulationRequestInputTest extends TestCase {

	public function testNoAudienceNamedMeansNone(): void {
		$this->assertNull((new RegulationRequestInput())->audienceOf('', ''));
		$this->assertNull((new RegulationRequestInput())->audienceOf('  ', ' '));
	}//end testNoAudienceNamedMeansNone()

	public function testEveryKnownKindWithAValueIsAnAudienceAndIsTrimmed(): void {
		foreach (RegulationAudienceResolver::AUDIENCE_KINDS as $kind) {
			$this->assertSame(
				['kind' => $kind, 'value' => 'ops'],
				(new RegulationRequestInput())->audienceOf(' '.$kind.' ', ' ops ')
			);
		}
	}//end testEveryKnownKindWithAValueIsAnAudienceAndIsTrimmed()

	public function testAnUnknownKindOrAKindWithoutAValueIsNotValid(): void {
		$input = new RegulationRequestInput();

		$this->assertFalse($input->audienceOf('department', 'ops'));
		$this->assertFalse($input->audienceOf('', 'ops'));
		$this->assertFalse($input->audienceOf('team', ''));
		$this->assertFalse($input->audienceOf('team', '   '));
	}//end testAnUnknownKindOrAKindWithoutAValueIsNotValid()

	public function testAnEmptyDueDateMeansNone(): void {
		$this->assertNull((new RegulationRequestInput())->dueDateOf(''));
		$this->assertNull((new RegulationRequestInput())->dueDateOf('  '));
	}//end testAnEmptyDueDateMeansNone()

	public function testAValidYmdDueDateIsKeptAndTrimmed(): void {
		$this->assertSame('2026-12-31', (new RegulationRequestInput())->dueDateOf(' 2026-12-31 '));
		$this->assertSame('2028-02-29', (new RegulationRequestInput())->dueDateOf('2028-02-29'));
	}//end testAValidYmdDueDateIsKeptAndTrimmed()

	public function testADueDateThatIsNotARealYmdDateIsNotValid(): void {
		$input = new RegulationRequestInput();

		foreach (['31-12-2026', '2026-13-01', '2027-02-29', '2026-1-5', 'tomorrow', '2026-12-31T10:00'] as $value) {
			$this->assertFalse($input->dueDateOf($value), $value);
		}
	}//end testADueDateThatIsNotARealYmdDateIsNotValid()
}//end class
