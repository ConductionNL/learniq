<?php

/**
 * Learniq CourseNoticeLines
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The lines a course provider's message to a company carries in the
 * company's Berichten (board warmtepompacademie/Berichten): who sent it in
 * which role ("Rob Maas, administratie"), the enrolment it is about
 * ("inschrijving I-2026-0412") and the address of that enrolment on the
 * portal. CourseNoticeStamp writes them on every save, so the portal reads
 * fields and holds no learniq logic.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

/**
 * Computes a course notice's sender line, its "about" line and its link.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
 */
final class CourseNoticeLines {

	/**
	 * The word before the enrolment number on the "about" line.
	 */
	public const ABOUT_PREFIX = 'inschrijving ';

	/**
	 * The employer's booking page; the booking's id follows.
	 */
	public const BOOKING_PAGE = '/mijn/learniq/employerBookings/';

	/**
	 * The notice with `senderLine`, `aboutLine` and `aboutLink` written from
	 * its own sender and enrolment fields. A value that cannot be computed
	 * is removed, so a stale or sent value never survives.
	 *
	 * @param array<string, mixed> $notice The notice as it is saved.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
	 */
	public function stamped(array $notice): array {
		$sender = $this->senderLine(name: self::text(value: ($notice['senderName'] ?? null)), role: self::text(value: ($notice['senderRole'] ?? null)));
		$lines  = [
			'senderLine' => $sender,
			'aboutLine' => $this->aboutLine(bookingNumber: self::text(value: ($notice['bookingNumber'] ?? null))),
			'aboutLink' => $this->aboutLink(bookingRef: self::text(value: ($notice['bookingRef'] ?? null))),
		];

		foreach ($lines as $field => $value) {
			unset($notice[$field]);
			if ($value !== null) {
				$notice[$field] = $value;
			}
		}

		return $notice;
	}//end stamped()

	/**
	 * Who sent it, in which role: "Rob Maas, administratie".
	 *
	 * @param string $name The sender's name.
	 * @param string $role The sender's role at the institute.
	 *
	 * @return string|null Null without a name.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
	 */
	public function senderLine(string $name, string $role): ?string {
		if ($name === '') {
			return null;
		}

		if ($role === '') {
			return $name;
		}

		return $name . ', ' . $role;
	}//end senderLine()

	/**
	 * The enrolment it is about: "inschrijving I-2026-0412".
	 *
	 * @param string $bookingNumber The enrolment's number.
	 *
	 * @return string|null Null without a number.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
	 */
	public function aboutLine(string $bookingNumber): ?string {
		if ($bookingNumber === '') {
			return null;
		}

		return self::ABOUT_PREFIX . $bookingNumber;
	}//end aboutLine()

	/**
	 * The address of the enrolment on the company's portal.
	 *
	 * @param string $bookingRef The enrolment's id.
	 *
	 * @return string|null Null when the id is missing or not a plain id.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-company-reads-the-institutes-messages-about-its-enrolments
	 */
	public function aboutLink(string $bookingRef): ?string {
		if (preg_match('/^[A-Za-z0-9-]+\z/', $bookingRef) !== 1) {
			return null;
		}

		return self::BOOKING_PAGE . $bookingRef;
	}//end aboutLink()

	/**
	 * A trimmed string, or '' for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return trim($value);
	}//end text()
}//end class
