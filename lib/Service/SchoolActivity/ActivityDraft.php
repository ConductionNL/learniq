<?php

/**
 * Learniq ActivityDraft
 *
 * Checks and cleans a new school activity before it is saved as a draft. The
 * rules are the ones portaliq's admin applied when it still created
 * activities: a title, a known kind, a target, the first day of the term and
 * a capacity of at least one are required; optional fields are kept only when
 * well formed.
 *
 * @category Service
 * @package  OCA\Learniq\Service\SchoolActivity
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
 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\SchoolActivity;

/**
 * Builds a draft activity from a request body, or refuses it.
 *
 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
 */
class ActivityDraft {

	/**
	 * The kinds of activity.
	 */
	public const KINDS = ['club', 'sport', 'culture', 'trip', 'course', 'other'];

	/**
	 * Optional text fields, kept when a non-empty string.
	 */
	private const TEXTS = ['termEnd', 'signupDeadline', 'description', 'location', 'consentStatement'];

	/**
	 * Optional switches, stored as booleans.
	 */
	private const SWITCHES = ['waitlistEnabled', 'paymentRequested', 'consentRequired', 'photosTaken'];

	/**
	 * The draft for a request body, or null when a required field is missing.
	 *
	 * @param array<string, mixed> $params    The request body.
	 * @param string               $authorRef Who creates it.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-staff-must-be-able-to-create-a-draft-activity
	 */
	public function build(array $params, string $authorRef): ?array {
		$required = self::required(params: $params);
		if ($required === null) {
			return null;
		}

		return array_merge(
			$this->optionalFields(params: $params),
			$required,
			['status' => 'draft', 'authorRef' => $authorRef]
		);
	}//end build()

	/**
	 * The required fields, or null when one is missing or out of range.
	 *
	 * @param array<string, mixed> $params The request body.
	 *
	 * @return array{title: string, kind: string, target: array<string, mixed>, termStart: string, capacity: int}|null
	 */
	private static function required(array $params): ?array {
		$title     = trim(self::text(value: ($params['title'] ?? null)));
		$kind      = self::text(value: ($params['kind'] ?? null));
		$termStart = self::text(value: ($params['termStart'] ?? null));
		$capacity  = ($params['capacity'] ?? 0);
		$target    = ($params['target'] ?? null);
		if ($title === '' || $termStart === '' || is_numeric($capacity) === false || (int)$capacity < 1
			|| in_array($kind, self::KINDS, true) === false
			|| is_array($target) === false || self::hasAnyTarget(target: $target) === false
		) {
			return null;
		}

		return ['title' => $title, 'kind' => $kind, 'target' => $target, 'termStart' => $termStart, 'capacity' => (int)$capacity];
	}//end required()

	/**
	 * The optional fields that are well formed.
	 *
	 * @param array<string, mixed> $params The request body.
	 *
	 * @return array<string, mixed>
	 */
	private function optionalFields(array $params): array {
		$fields = [];
		foreach (self::TEXTS as $key) {
			if (self::text(value: ($params[$key] ?? null)) !== '') {
				$fields[$key] = $params[$key];
			}
		}

		foreach (self::SWITCHES as $key) {
			$fields[$key] = in_array(($params[$key] ?? null), [true, 'true', 1, '1'], true);
		}

		$fields['childrenPerSupervisor'] = max(0, (int)($params['childrenPerSupervisor'] ?? 0));
		$fields['supervisorRefs']        = $this->refs(refs: (array)($params['supervisorRefs'] ?? []));
		$fields['sessions']              = self::sessions(declared: (array)($params['sessions'] ?? []));

		return $fields;
	}//end optionalFields()

	/**
	 * Distinct non-empty string references, in order.
	 *
	 * @param array<int|string, mixed> $refs The references given.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/school-activities-create-close-supervise/specs/school-activities/spec.md#requirement-changing-the-supervisors-must-give-new-places-to-the-children-who-waited-longest
	 */
	public function refs(array $refs): array {
		$kept = [];
		foreach ($refs as $ref) {
			if (is_string($ref) === true && $ref !== '') {
				$kept[$ref] = $ref;
			}
		}

		return array_values($kept);
	}//end refs()

	/**
	 * The well-formed sessions, the first of each id, with id, start and the
	 * optional end and location.
	 *
	 * @param array<int|string, mixed> $declared The sessions given.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function sessions(array $declared): array {
		$kept = [];
		foreach ($declared as $session) {
			if (is_array($session) === false || self::text(value: ($session['id'] ?? null)) === ''
				|| self::text(value: ($session['start'] ?? null)) === '' || isset($kept[$session['id']]) === true
			) {
				continue;
			}

			$entry = ['id' => $session['id'], 'start' => $session['start']];
			foreach (['end', 'location'] as $key) {
				if (self::text(value: ($session[$key] ?? null)) !== '') {
					$entry[$key] = $session[$key];
				}
			}

			$kept[$session['id']] = $entry;
		}

		return array_values($kept);
	}//end sessions()

	/**
	 * Whether the target names the school, a group or a child.
	 *
	 * @param array<string, mixed> $target The target.
	 *
	 * @return bool
	 */
	private static function hasAnyTarget(array $target): bool {
		if (self::text(value: ($target['schoolRef'] ?? null)) !== '') {
			return true;
		}

		return (is_array($target['groupRefs'] ?? null) === true && count($target['groupRefs']) > 0)
			|| (is_array($target['childRefs'] ?? null) === true && count($target['childRefs']) > 0);
	}//end hasAnyTarget()

	/**
	 * A value as a string, or an empty string when it is not one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 */
	private static function text(mixed $value): string {
		if (is_string($value) === true) {
			return $value;
		}

		return '';
	}//end text()
}//end class
