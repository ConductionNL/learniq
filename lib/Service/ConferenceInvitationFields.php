<?php

/**
 * Learniq ConferenceInvitationFields
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The fields a conference invitation row takes from its round.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/parent-conferences/spec.md#requirement-the-guardian-gets-one-task-per-child-per-open-conference-round
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

/**
 * Builds the round-derived fields of an invitation row.
 *
 * @spec openspec/specs/parent-conferences/spec.md#requirement-the-guardian-gets-one-task-per-child-per-open-conference-round
 */
final class ConferenceInvitationFields {

	/**
	 * The round fields an invitation copies, under its own name.
	 */
	private const COPIES = [
		'name' => 'roundName',
		'bookingClosesAt' => 'bookingClosesAt',
	];

	/**
	 * The round fields the invitation of a round pupils book themselves
	 * copies for her message in Berichten (board vaartveld/Berichten): its
	 * line, its text, who sends it, and when it reaches her.
	 */
	private const NOTICE_COPIES = [
		'invitationSubject' => 'noticeSubject',
		'invitationText' => 'noticeText',
		'invitationSender' => 'senderLine',
		'bookingOpensAt' => 'noticeAt',
	];

	/**
	 * The booking modes the schema accepts.
	 */
	private const MODES = ['direct', 'preference'];

	/**
	 * The fields an invitation takes from its round.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param string $learnerRef The invited child.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#requirement-the-guardian-gets-one-task-per-child-per-open-conference-round
	 */
	public function forRound(array $round, string $learnerRef): array {
		$fields = [
			'conferenceRoundId' => (string)$round['id'],
			'learnerRef' => $learnerRef,
		];
		$fields = array_merge($fields, $this->copiedFields(round: $round, copies: self::COPIES));
		// The pupil books the time herself: her portal's task and her
		// message read it (pupil-books-support-lessons-and-mentor-talks).
		// Written only for such a round, so every other invitation stays as
		// it was. A round without a message line names itself.
		if (($round['pupilMayBook'] ?? false) === true) {
			$fields['pupilMayBook'] = true;
			$fields = array_merge($fields, $this->copiedFields(round: $round, copies: self::NOTICE_COPIES));
			if (isset($fields['noticeSubject']) === false && isset($fields['roundName']) === true) {
				$fields['noticeSubject'] = $fields['roundName'];
			}
		}

		// An enum takes no null: a round without a mode leaves the key out.
		if (in_array(($round['bookingMode'] ?? null), self::MODES, true) === true) {
			$fields['bookingMode'] = $round['bookingMode'];
		}

		if ($this->isFilled(value: ($round['tenant_id'] ?? null)) === true) {
			$fields['tenant_id'] = $round['tenant_id'];
		}

		return $fields;
	}//end forRound()

	/**
	 * The round's filled fields of a copy map, under the invitation's names.
	 *
	 * @param array<string, mixed> $round The round.
	 * @param array<string, string> $copies Round field to invitation field.
	 *
	 * @return array<string, string>
	 */
	private function copiedFields(array $round, array $copies): array {
		$copied = [];
		foreach ($copies as $from => $to) {
			if ($this->isFilled(value: ($round[$from] ?? null)) === true) {
				$copied[$to] = $round[$from];
			}
		}

		return $copied;
	}//end copiedFields()

	/**
	 * Whether a value is a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true non-empty-string $value
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#requirement-the-guardian-gets-one-task-per-child-per-open-conference-round
	 */
	public function isFilled(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isFilled()

}//end class
