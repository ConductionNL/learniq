<?php

/**
 * Unit tests for ParentApplication: the portal page where a parent applies for a place.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ParentApplication;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ParentApplication.
 */
#[CoversClass(ParentApplication::class)]
class ParentApplicationTest extends TestCase {

	/**
	 * The page is out of the menu and holds one block: the application form.
	 *
	 * @return void
	 */
	public function testThePageHoldsTheApplicationFormOutOfTheMenu(): void {
		$page = (new ParentApplication())->page();

		$this->assertSame(expected: 'parentApplication', actual: $page['id']);
		$this->assertSame(expected: ParentApplication::PAGE_ID, actual: $page['id']);
		$this->assertFalse(condition: $page['menu']);
		$this->assertSame(
			expected: [['type' => 'action', 'action' => 'submitApplication']],
			actual: $page['blocks']
		);
	}//end testThePageHoldsTheApplicationFormOutOfTheMenu()

	/**
	 * The form posts to the portal applications endpoint and asks only low trust.
	 *
	 * @return void
	 */
	public function testTheFormPostsToTheApplicationsEndpoint(): void {
		$action = ParentApplication::ACTION;

		$this->assertSame(expected: 'endpoint-forward', actual: $action['type']);
		$this->assertSame(expected: '/apps/learniq/api/portal/applications', actual: $action['endpoint']);
		$this->assertSame(expected: 'POST', actual: $action['method']);
		$this->assertSame(expected: 'low', actual: $action['minTrust']);
	}//end testTheFormPostsToTheApplicationsEndpoint()

	/**
	 * Every field has its words, and a field is marked required exactly when the form requires it.
	 *
	 * @return void
	 */
	public function testEveryFieldIsConfiguredAndRequiredMatches(): void {
		$action = ParentApplication::ACTION;

		$this->assertSame(expected: $action['fields'], actual: array_keys($action['fieldConfigs']));
		$this->assertSame(
			expected: ['applicantGivenName', 'applicantFamilyName', 'applicantBirthDate'],
			actual: $action['requiredFields']
		);
		foreach ($action['fieldConfigs'] as $field => $config) {
			$this->assertNotSame(expected: '', actual: trim($config['label']), message: $field);
			$this->assertSame(
				expected: in_array($field, $action['requiredFields'], true),
				actual: $config['required'],
				message: $field
			);
		}
	}//end testEveryFieldIsConfiguredAndRequiredMatches()
}//end class
