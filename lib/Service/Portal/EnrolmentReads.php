<?php

/**
 * Learniq EnrolmentReads
 *
 * The reads behind a learner's enrolment documents: her active enrolment, her
 * final grades and the name of the course or programme a grade is for. Every
 * read is done as the system and re-checked against what was asked, because
 * the portal learner has no Nextcloud session of her own.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-pupil-asks-for-a-proof-of-enrolment
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a learner's enrolments, final grades and their subjects.
 *
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */
class EnrolmentReads {

	private const REGISTER = 'learniq';

	/**
	 * The most rows one read holds.
	 */
	private const LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService OpenRegister object access.
	 * @param LoggerInterface $logger        PSR logger.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The learner's active enrolment, the most recent first; null when she has none.
	 *
	 * @param string $learnerRef The learner's ref.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-pupil-asks-for-a-proof-of-enrolment
	 */
	public function activeEnrolment(string $learnerRef): ?array {
		$active = array_values(
			array_filter(
				$this->hers(schema: 'enrolment', learnerRef: $learnerRef),
				static fn (array $row): bool => (string)($row['lifecycle'] ?? '') === 'active' && (string)($row['id'] ?? '') !== ''
			)
		);
		if ($active === []) {
			return null;
		}

		usort($active, static fn (array $a, array $b): int => strcmp((string)($b['inschrijvingDate'] ?? ''), (string)($a['inschrijvingDate'] ?? '')));

		return $active[0];
	}//end activeEnrolment()

	/**
	 * The learner's final grades that carry a numeric value.
	 *
	 * @param string $learnerRef The learner's ref.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function finalGrades(string $learnerRef): array {
		return array_values(
			array_filter(
				$this->hers(schema: 'final-grade', learnerRef: $learnerRef),
				static fn (array $row): bool => is_numeric($row['value'] ?? null) === true
			)
		);
	}//end finalGrades()

	/**
	 * The name of one course or programme, or '' when it cannot be read.
	 *
	 * @param string $schema `course` or `programme`.
	 * @param string $id     Its uuid.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function name(string $schema, string $id): string {
		if ($id === '') {
			return '';
		}

		try {
			$options = new ObjectFindOptions(register: self::REGISTER, schema: $schema);
			$row     = self::toArray(row: $this->objectService->find(id: $id, options: $options, _rbac: false, _multitenancy: false));
		} catch (Throwable $e) {
			$this->logger->warning('Learniq: the name of a '.$schema.' could not be read', ['reason' => $e->getMessage()]);
			return '';
		}

		return trim((string)($row['name'] ?? ''));
	}//end name()

	/**
	 * The rows of one schema that belong to the learner, whatever the store answered.
	 *
	 * @param string $schema     The schema slug.
	 * @param string $learnerRef The learner's ref.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function hers(string $schema, string $learnerRef): array {
		if (trim($learnerRef) === '') {
			return [];
		}

		try {
			$found = $this->objectService->findAll(
				config: [
					'filters' => ['register' => self::REGISTER, 'schema' => $schema, 'learnerRef' => $learnerRef],
					'limit' => self::LIMIT,
				],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('Learniq: the '.$schema.' rows of a learner could not be read', ['reason' => $e->getMessage()]);
			return [];
		}

		return array_values(
			array_filter(
				array_map(static fn ($row): array => self::toArray(row: $row), (array)$found),
				static fn (array $row): bool => (string)($row['learnerRef'] ?? '') === $learnerRef
			)
		);
	}//end hers()

	/**
	 * A store row as an array.
	 *
	 * @param mixed $row An object entity or an array.
	 *
	 * @return array<string, mixed>
	 */
	private static function toArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array)$row->jsonSerialize();
		}

		return (array)$row;
	}//end toArray()
}//end class
