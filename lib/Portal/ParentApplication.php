<?php

/**
 * Learniq Parent Application
 *
 * The guardian's application for a place, on the school portal: the
 * `submitApplication` action and the page that holds its form
 * (capability-rows-say-what-they-do 2.2, decision 28 Nov 2026 option a).
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * The application form a guardian fills in after signing in with DigiD.
 *
 * The form posts to learniq's endpoint, which takes the applicant from the
 * signed portal subject and refuses a round that is not open, so the action
 * declares no scope claim and no schema. The page is out of the menu: the
 * school's public "Aanmelden" page links to it, the drawn menu stays as it is.
 *
 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */
final class ParentApplication {

	/**
	 * The page's id; its address is /mijn/learniq/parentApplication.
	 */
	public const PAGE_ID = 'parentApplication';

	/**
	 * The action.
	 *
	 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
	 */
	public const ACTION = [
		'id' => 'submitApplication',
		'type' => 'endpoint-forward',
		'label' => 'Apply for a place',
		'endpoint' => '/apps/learniq/api/portal/applications',
		'method' => 'POST',
		'minTrust' => 'low',
		'fields' => [
			'applicantGivenName',
			'applicantFamilyName',
			'applicantBirthDate',
			'priorSchool',
			'guardianEmail',
			'guardianPhone',
		],
		'requiredFields' => ['applicantGivenName', 'applicantFamilyName', 'applicantBirthDate'],
		'fieldConfigs' => [
			'applicantGivenName' => ['label' => 'First name of your child', 'required' => true],
			'applicantFamilyName' => ['label' => 'Last name of your child', 'required' => true],
			'applicantBirthDate' => ['label' => 'Date of birth (dd-mm-yyyy)', 'required' => true],
			'priorSchool' => ['label' => 'Current school', 'required' => false],
			'guardianEmail' => ['label' => 'Your email address', 'required' => false],
			'guardianPhone' => ['label' => 'Your phone number', 'required' => false],
		],
		'submitLabel' => 'Send the application',
		'confirmation' => [
			'title' => 'Your application has been sent',
			'body' => 'The school invites you for an intake conversation when it is needed.',
		],
	];

	/**
	 * The page with the form, out of the menu.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
	 */
	public function page(): array {
		return [
			'id' => self::PAGE_ID,
			'label' => 'Apply for a place',
			'menu' => false,
			'blocks' => [
				['type' => 'action', 'action' => self::ACTION['id']],
			],
		];
	}//end page()
}//end class
