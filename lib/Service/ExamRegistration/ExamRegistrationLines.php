<?php

/**
 * Learniq ExamRegistrationLines
 *
 * The rules of an exam registration list, without any reads: which fields an
 * examining body requires, which of them a participant still lacks, the line
 * the administration's Today reads, when the employer was told, and the CSV
 * of a closed list in the body's column order.
 *
 * @category Service
 * @package  OCA\Learniq\Service\ExamRegistration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-an-exam-registration-list-closes-at-its-moment-and-names-who-is-incomplete
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\ExamRegistration;

use OCA\Learniq\Service\CsvCellSanitizer;

/**
 * Pure rules of an exam registration list.
 *
 * @spec openspec/specs/certification/spec.md#requirement-an-exam-registration-list-closes-at-its-moment-and-names-who-is-incomplete
 */
final class ExamRegistrationLines {

	/**
	 * The fields a body may require, with their export column and their name in a sentence.
	 *
	 * @var array<string, array{column: string, noun: string}>
	 */
	public const FIELDS = [
		'fullName' => ['column' => 'Naam', 'noun' => 'naam'],
		'birthDate' => ['column' => 'Geboortedatum', 'noun' => 'geboortedatum'],
		'placeOfBirth' => ['column' => 'Geboorteplaats', 'noun' => 'geboorteplaats'],
	];

	/**
	 * What a body requires when the list names nothing.
	 *
	 * @var list<string>
	 */
	public const DEFAULT_REQUIRED = ['fullName', 'birthDate', 'placeOfBirth'];

	/**
	 * The zone the list's moments are read in.
	 *
	 * @var string
	 */
	public const ZONE = 'Europe/Amsterdam';

	/**
	 * The fields a list requires: the known ones it names, in its order, else the default.
	 *
	 * @param mixed $required The list's `requiredFields`.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-an-exam-registration-list-closes-at-its-moment-and-names-who-is-incomplete
	 */
	public function required(mixed $required): array {
		$fields = [];
		foreach ((array)$required as $field) {
			$field = (string)$field;
			if (isset(self::FIELDS[$field]) === true && in_array($field, $fields, true) === false) {
				$fields[] = $field;
			}
		}

		if ($fields === []) {
			return self::DEFAULT_REQUIRED;
		}

		return $fields;
	}//end required()

	/**
	 * The value of a required field on a learner profile, '' when it is empty.
	 *
	 * @param array<string, mixed> $profile The learner profile.
	 * @param string               $field   The field.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-an-exam-registration-list-closes-at-its-moment-and-names-who-is-incomplete
	 */
	public function value(array $profile, string $field): string {
		if ($field === 'fullName') {
			return $this->fullName(profile: $profile);
		}

		return trim((string)($profile[$field] ?? ''));
	}//end value()

	/**
	 * The given and family name as one line; the profile's readable copy when it has no parts.
	 *
	 * @param array<string, mixed> $profile The learner profile.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-an-exam-registration-list-closes-at-its-moment-and-names-who-is-incomplete
	 */
	public function fullName(array $profile): string {
		$name = trim(trim((string)($profile['givenName'] ?? '')) . ' ' . trim((string)($profile['familyName'] ?? '')));
		if ($name !== '' && trim((string)($profile['givenName'] ?? '')) !== '' && trim((string)($profile['familyName'] ?? '')) !== '') {
			return $name;
		}

		// A name needs both parts for the body; a one-part name counts as missing.
		return '';
	}//end fullName()

	/**
	 * One participant's line: who, which company, which required fields are
	 * missing, and the task the employer's portal gives for it. The employer
	 * has a task when the enrolment carries one (`openTask`, written by the
	 * company booking's projection, for example "Vul de geboortedatum van
	 * Youssef El Amrani in"). The result, the moment the employer was told and
	 * the certificate of an earlier line for the same enrolment are kept; the
	 * moment the employer was told is set the first time the task is seen and
	 * cleared once the line is complete.
	 *
	 * @param array<string, mixed>      $enrolment    The enrolment.
	 * @param array<string, mixed>      $profile      The learner profile ([] when unknown).
	 * @param array<string, mixed>      $organisation The employer ([] when none).
	 * @param array<string, mixed>      $state        `required` (the required fields), `previous` (the
	 *                                                line the list held for this enrolment, or null) and
	 *                                                `now` (ISO 8601, the moment a new task is given).
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-an-exam-registration-list-closes-at-its-moment-and-names-who-is-incomplete
	 */
	public function line(array $enrolment, array $profile, array $organisation, array $state): array {
		$previous = self::previousLine(state: $state);
		$missing  = $this->missingFields(profile: $profile, required: (array)($state['required'] ?? []));
		$name     = $this->learnerName(enrolment: $enrolment, profile: $profile);
		$task     = null;
		if ($missing !== []) {
			$task = $this->textOrNull(value: ($enrolment['openTask'] ?? null));
		}

		$notifiedAt = self::notifiedAt(task: $task, state: $state);

		return [
			'enrolmentId' => (string)($enrolment['id'] ?? ''),
			'learnerRef' => $this->textOrNull(value: ($profile['id'] ?? ($enrolment['learnerRef'] ?? null))),
			'learnerName' => $this->textOrNull(value: $name),
			'organisationRef' => $this->textOrNull(value: ($organisation['id'] ?? ($enrolment['organisationRef'] ?? null))),
			'organisationName' => $this->textOrNull(value: ($organisation['name'] ?? null)),
			'contactName' => $this->textOrNull(value: ($organisation['contactName'] ?? null)),
			'missing' => $missing,
			'complete' => $missing === [],
			'employerTask' => $task,
			'employerNotifiedAt' => $notifiedAt,
			'result' => ($previous['result'] ?? null),
			'resultBy' => ($previous['resultBy'] ?? null),
			'credentialId' => ($previous['credentialId'] ?? null),
		];
	}//end line()

	/**
	 * The line the list held for this enrolment, [] when none.
	 *
	 * @param array<string, mixed> $state The line state (`previous`).
	 *
	 * @return array<string, mixed>
	 */
	private static function previousLine(array $state): array {
		if (is_array($state['previous'] ?? null) === true) {
			return $state['previous'];
		}

		return [];
	}//end previousLine()

	/**
	 * The required fields the learner profile leaves empty.
	 *
	 * @param array<string, mixed> $profile  The learner profile.
	 * @param array<int, mixed>    $required The required fields.
	 *
	 * @return list<string>
	 */
	private function missingFields(array $profile, array $required): array {
		$missing = [];
		foreach (array_values(array_map('strval', $required)) as $field) {
			if ($this->value(profile: $profile, field: $field) === '') {
				$missing[] = $field;
			}
		}

		return $missing;
	}//end missingFields()

	/**
	 * The learner's name: from the profile's name parts, else its full name or the enrolment's.
	 *
	 * @param array<string, mixed> $enrolment The enrolment.
	 * @param array<string, mixed> $profile   The learner profile.
	 *
	 * @return string
	 */
	private function learnerName(array $enrolment, array $profile): string {
		$name = $this->fullName(profile: $profile);
		if ($name !== '') {
			return $name;
		}

		return trim((string)($profile['fullName'] ?? ($enrolment['learnerName'] ?? '')));
	}//end learnerName()

	/**
	 * When the employer was told of an open task: kept from the previous line, else now; null without a task.
	 *
	 * @param string|null          $task  The employer's open task, null when none.
	 * @param array<string, mixed> $state The line state (`previous`, `now`).
	 *
	 * @return string|null
	 */
	private static function notifiedAt(?string $task, array $state): ?string {
		if ($task === null) {
			return null;
		}

		return (self::previousLine(state: $state)['employerNotifiedAt'] ?? (string)($state['now'] ?? ''));
	}//end notifiedAt()

	/**
	 * "10 van de 11 deelnemers zijn compleet."
	 *
	 * @param list<array<string, mixed>> $lines The lines.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-youssefs-birth-date
	 */
	public function summary(array $lines): string {
		$total    = count($lines);
		$complete = $this->completeCount(lines: $lines);
		if ($total === 1) {
			if ($complete === 1) {
				return 'De deelnemer is compleet.';
			}

			return 'De deelnemer is nog niet compleet.';
		}

		if ($complete === $total) {
			return 'Alle ' . $total . ' deelnemers zijn compleet.';
		}

		$verb = 'zijn';
		if ($complete === 1) {
			$verb = 'is';
		}

		return $complete . ' van de ' . $total . ' deelnemers ' . $verb . ' compleet.';
	}//end summary()

	/**
	 * How many lines are complete.
	 *
	 * @param list<array<string, mixed>> $lines The lines.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-youssefs-birth-date
	 */
	public function completeCount(array $lines): int {
		return count(array_filter($lines, static fn (array $line): bool => ($line['complete'] ?? false) === true));
	}//end completeCount()

	/**
	 * "Van Youssef El Amrani (Jansen Installatietechniek) ontbreekt de geboortedatum."
	 *
	 * @param array<string, mixed> $line A line with something missing.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-youssefs-birth-date
	 */
	public function missingSentence(array $line): string {
		$nouns = array_map(static fn (string $field): string => self::FIELDS[$field]['noun'], (array)($line['missing'] ?? []));
		$who   = trim((string)($line['learnerName'] ?? ''));
		if ($who === '') {
			$who = 'een deelnemer';
		}

		$company = trim((string)($line['organisationName'] ?? ''));
		if ($company !== '') {
			$who .= ' (' . $company . ')';
		}

		$what = 'de ' . array_pop($nouns);
		if ($nouns !== []) {
			$what = 'de ' . implode(', de ', $nouns) . ' en ' . $what;
		}

		return 'Van ' . $who . ' ontbreekt ' . $what . '.';
	}//end missingSentence()

	/**
	 * The CSV of a closed list: a header of the body's columns, then one row
	 * per participant with the values read from the profiles. Cells are
	 * guarded against spreadsheet formulas.
	 *
	 * @param list<string>                        $required The required fields, in column order.
	 * @param list<array<string, mixed>>          $lines    The list's lines.
	 * @param array<string, array<string, mixed>> $profiles The profiles by learner ref.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-an-exam-registration-list-closes-at-its-moment-and-names-who-is-incomplete
	 */
	public function csv(array $required, array $lines, array $profiles): string {
		$sanitizer = new CsvCellSanitizer();
		$rows      = [array_map(static fn (string $field): string => self::FIELDS[$field]['column'], $required)];
		foreach ($lines as $line) {
			$profile = ($profiles[(string)($line['learnerRef'] ?? '')] ?? []);
			$row     = [];
			foreach ($required as $field) {
				$value = $this->value(profile: $profile, field: $field);
				if ($field === 'fullName' && $value === '') {
					$value = (string)($line['learnerName'] ?? '');
				}

				$row[] = $sanitizer->sanitize(value: $value);
			}

			$rows[] = $row;
		}

		return implode("\r\n", array_map(fn (array $row): string => implode(';', array_map($this->cell(...), $row)), $rows)) . "\r\n";
	}//end csv()

	/**
	 * One CSV cell, quoted when it holds a separator, a quote or a line break.
	 *
	 * @param string $value The value.
	 *
	 * @return string
	 */
	private function cell(string $value): string {
		if (strpbrk($value, ";\"\r\n") === false) {
			return $value;
		}

		return '"' . str_replace('"', '""', $value) . '"';
	}//end cell()

	/**
	 * A trimmed text, or null when empty.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private function textOrNull(mixed $value): ?string {
		$text = '';
		if (is_scalar($value) === true) {
			$text = trim((string)$value);
		}

		if ($text === '') {
			return null;
		}

		return $text;
	}//end textOrNull()
}//end class
