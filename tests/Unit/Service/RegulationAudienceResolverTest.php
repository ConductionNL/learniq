<?php

/**
 * The audience predicate of a regulation and its department path helpers.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-an-assignment-can-be-narrowed-to-one-audience
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\RegulationAudienceResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\RegulationAudienceResolver::class)]
class RegulationAudienceResolverTest extends TestCase {

	/**
	 * A department path without any level is [''], and a profile without a
	 * department is in no department-scoped regulation.
	 *
	 * @return void
	 */
	public function testAnEmptyDepartmentIsInNoDepartment(): void {
		$resolver   = new RegulationAudienceResolver();
		$regulation = ['audienceScope' => 'department', 'audienceDepartments' => ['Operations']];

		self::assertSame([''], $resolver->departmentLevels(department: ' / / '));
		self::assertSame(['Operations', 'Operations/Infra'], $resolver->departmentLevels(department: 'Operations / Infra'));
		self::assertFalse($resolver->covers(regulation: $regulation, profile: ['department' => '']));
		self::assertTrue($resolver->covers(regulation: $regulation, profile: ['department' => 'Operations/Infra']));
	}//end testAnEmptyDepartmentIsInNoDepartment()

	/**
	 * A list field that is not a list scopes to nobody.
	 *
	 * @return void
	 */
	public function testANonListAudienceMatchesNobody(): void {
		$resolver = new RegulationAudienceResolver();

		self::assertFalse($resolver->covers(regulation: ['audienceScope' => 'role-specific', 'audienceRoles' => 'teacher'], profile: ['roles' => ['teacher']]));
		self::assertTrue($resolver->covers(regulation: ['audienceScope' => 'role-specific', 'audienceRoles' => ['teacher']], profile: ['roles' => ['teacher']]));
		self::assertSame([], $resolver->audienceValues(kind: 'hr-function', profile: ['roles' => 'teacher']));
	}//end testANonListAudienceMatchesNobody()
}//end class
