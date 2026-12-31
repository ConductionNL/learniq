<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-an-mbo-student-chooses-a-keuzedeel-inside-its-window
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Keuzedeel;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;

/**
 * Reads the keuzedeel offers and choices a student's screens and line need.
 *
 * Reads without the caller's RBAC: the caller has already bound the student
 * to the signed-in user (the choose endpoint) or is the server (the restamp).
 *
 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
 */
class KeuzedeelStore {

	use \OCA\Learniq\Support\FilteredRegisterRows;

	/**
	 * The learniq register slug.
	 *
	 * @var string
	 */
	public const REGISTER = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param ObjectService  $objectService Reads the records.
	 * @param KeuzedeelRules $rules         Decides which offers are for the student.
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly KeuzedeelRules $rules = new KeuzedeelRules(),
	) {
	}//end __construct()

	/**
	 * The offered keuzedelen meant for this student.
	 *
	 * @param string $learnerUserId The student.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
	 */
	public function offersFor(string $learnerUserId): array {
		$active       = array_filter(
			$this->rows(schema: 'enrolment', filters: ['learnerId' => $learnerUserId]),
			static fn (array $enrolment): bool => in_array($enrolment['lifecycle'] ?? null, ['withdrawn', 'failed'], true) === false
		);
		$programmeIds = self::filledValues(rows: $active, key: 'programmeId');
		$cohortIds    = self::filledValues(rows: $active, key: 'cohortId');

		return array_values(
			array_filter(
				$this->rows(schema: 'keuzedeel-offer', filters: ['lifecycle' => 'offered']),
				fn (array $offer): bool => $this->rules->isFor(offer: $offer, programmeIds: $programmeIds, cohortIds: $cohortIds)
			)
		);
	}//end offersFor()

	/**
	 * One offer by id.
	 *
	 * @param string $offerId The offer.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
	 */
	public function offer(string $offerId): ?array {
		if ($offerId === '') {
			return null;
		}

		foreach ($this->rows(schema: 'keuzedeel-offer', filters: [], ids: [$offerId]) as $offer) {
			if ((string) ($offer['id'] ?? ($offer['uuid'] ?? '')) === $offerId) {
				return $offer;
			}
		}

		return null;
	}//end offer()

	/**
	 * The choices of a student, or of an offer.
	 *
	 * @param array<string, string> $filters learnerId or offerId.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
	 */
	public function choices(array $filters): array {
		return $this->rows(schema: 'keuzedeel-choice', filters: $filters);
	}//end choices()

	/**
	 * Save a student's choice; a refusal of the store throws.
	 *
	 * @param array<string, mixed> $choice The choice.
	 *
	 * @return array<string, mixed> The saved choice.
	 *
	 * @spec openspec/changes/archive/2026-11-25-exam-committee-today-and-keuzedelen/tasks.md#task-T5
	 */
	public function saveChoice(array $choice): array {
		$saved = $this->objectService->saveObject(
			object: $choice,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'keuzedeel-choice')),
			_rbac: false
		);

		return (array) $saved->jsonSerialize();
	}//end saveChoice()
}//end class
