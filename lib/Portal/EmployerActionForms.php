<?php

/**
 * Learniq EmployerActionForms
 *
 * The forms of the employer portal's book-places, name-a-participant and
 * birth-date actions: their choices, labels and messages.
 *
 * @category Portal
 * @package  OCA\Learniq\Portal
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */

declare(strict_types=1);

namespace OCA\Learniq\Portal;

/**
 * Builds the `extra` part of the employer's three form actions.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
 */
final class EmployerActionForms {

	private const REGISTER = 'learniq';

	private const ENROL_EMPLOYEES_FIELD_CONFIGS = [
		'cohortId' => ['label' => 'Course and date', 'required' => true],
		// Portaliq's count stepper; an older portaliq drops the widget and asks for a number.
		'participantCount' => [
			'label' => 'Number of participants',
			'required' => true,
			'widget' => 'count',
			'min' => 1,
			'max' => 12,
			'unit' => ['one' => 'participant', 'other' => 'participants'],
			'help' => 'You fill in the names in the next step. Six participants or more? Ask for a day of your own.',
		],
	];

	private const SUPPLY_BIRTH_DATE_FIELD_CONFIGS = [
		'learnerRef' => ['label' => 'Participant', 'required' => true],
		'birthDate' => [
			'label' => 'Birth date',
			'required' => true,
			'help' => 'The exam institution uses the birth date to register the participant. We keep it only with this participant.',
		],
	];

	private const ADD_BOOKING_PARTICIPANT_FIELD_CONFIGS = [
		'bookingRef' => ['label' => 'Booking', 'required' => true],
		'learnerRef' => ['label' => 'Employee', 'required' => true],
	];

	/**
	 * The form of the book-places action.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function enrol(): array {
		return [
			'optionsProviders' => ['cohortId' => $this->options(schema: 'cohort', fields: ['labelField' => 'name', 'valueField' => 'id'])],
			'fieldConfigs' => self::ENROL_EMPLOYEES_FIELD_CONFIGS,
			'requiredFields' => ['cohortId', 'participantCount'],
			'submitLabel' => 'Book these places',
			'successMessage' => 'Your booking is received. Now fill in who takes each place.',
		];
	}//end enrol()

	/**
	 * The form of the name-a-participant action.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function addParticipant(): array {
		return [
			'optionsProviders' => [
				'bookingRef' => $this->options(schema: 'course-booking', fields: ['labelField' => 'bookingLabel', 'valueField' => 'id']),
				'learnerRef' => $this->options(schema: 'learner-profile', fields: ['labelField' => 'fullName', 'valueField' => 'id']),
			],
			'fieldConfigs' => self::ADD_BOOKING_PARTICIPANT_FIELD_CONFIGS,
			'requiredFields' => ['bookingRef', 'learnerRef'],
			'submitLabel' => 'Put on the booking',
			'successMessage' => 'The employee has a place on the booking.',
		];
	}//end addParticipant()

	/**
	 * The form of the birth-date action.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function birthDate(): array {
		return [
			'optionsProviders' => ['learnerRef' => $this->options(schema: 'enrolment', fields: ['labelField' => 'learnerName', 'valueField' => 'learnerRef'])],
			'fieldConfigs' => self::SUPPLY_BIRTH_DATE_FIELD_CONFIGS,
			'requiredFields' => ['learnerRef', 'birthDate'],
			'submitLabel' => 'Save',
			'successMessage' => 'The birth date is saved. The participant can take the exam.',
		];
	}//end birthDate()

	/**
	 * The options provider of a form field: the rows of a schema, labelled by one field.
	 *
	 * @param string                $schema The schema slug.
	 * @param array<string, string> $fields The `labelField` shown to the employer and the `valueField` stored.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-an-employer-books-places-and-names-her-participants
	 */
	public function options(string $schema, array $fields): array {
		return ['type' => 'collection', 'register' => self::REGISTER, 'schema' => $schema] + $fields;
	}//end options()
}//end class
