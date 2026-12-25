<?php

/**
 * Learniq AttendanceSummaryFacts
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Small reads of the values an attendance summary row carries.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Attendance
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/attendance/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Attendance;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Text, mentor and teacher values of a summary row.
 *
 * @spec openspec/specs/attendance/spec.md
 */
class AttendanceSummaryFacts {

	/**
	 * The mentor a summary row stores: the one just read, else, when the
	 * lookup failed, the one the row already holds; a new row gets nobody.
	 *
	 * @param string|null|false         $mentor The mentor read now, false when the lookup failed.
	 * @param array<string, mixed>|null $row    The stored row, null for a new one.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/attendance/spec.md
	 */
	public function rowMentor(string|null|false $mentor, ?array $row): ?string {
		if ($mentor === false) {
			return $this->text(value: ($row['mentorId'] ?? null));
		}

		return $mentor;
	}//end rowMentor()

	/**
	 * The teachers stored on a row; none for a new row, which never widens who reads it.
	 *
	 * @param array<string, mixed>|null $row The stored row.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/specs/attendance/spec.md
	 */
	public function storedTeachers(?array $row): array {
		if ($row === null) {
			return [];
		}

		return array_values(array_filter((array)($row['teacherIds'] ?? []), static fn ($id): bool => is_string($id) === true && $id !== ''));
	}//end storedTeachers()

	/**
	 * The first non-empty text value of a field across rows.
	 *
	 * @param array<int, array<string, mixed>> $rows  Rows.
	 * @param string                           $field Field name.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/attendance/spec.md
	 */
	public function firstText(array $rows, string $field): ?string {
		foreach ($rows as $row) {
			$value = $this->text(value: ($row[$field] ?? null));
			if ($value !== null) {
				return $value;
			}
		}

		return null;
	}//end firstText()

	/**
	 * A non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/attendance/spec.md
	 */
	public function text(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end text()

	/**
	 * The day a moment falls on in the server's time zone.
	 *
	 * @param int $timestamp Unix time.
	 *
	 * @return string Y-m-d.
	 *
	 * @spec openspec/specs/attendance/spec.md
	 */
	public function day(int $timestamp): string {
		return (new DateTimeImmutable('@' . $timestamp))
			->setTimezone(new DateTimeZone(date_default_timezone_get()))
			->format('Y-m-d');
	}//end day()

	/**
	 * A moment as an ATOM date-time in UTC.
	 *
	 * @param int $timestamp Unix time.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/attendance/spec.md
	 */
	public function moment(int $timestamp): string {
		return (new DateTimeImmutable('@' . $timestamp))->format(DATE_ATOM);
	}//end moment()
}//end class
