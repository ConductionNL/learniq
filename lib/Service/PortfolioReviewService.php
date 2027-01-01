<?php

/**
 * Learniq Portfolio Review Service
 *
 * The read-only review of one Portfolio: its entries, with the record each
 * reference-kind entry points at resolved to a label on the server, so the
 * review page is a detail page over one endpoint. Every read runs with the
 * caller's own rights: a reviewer sees what OpenRegister lets them see.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\Contracts\PortfolioReviewServiceInterface;
use OCA\Learniq\Support\SerialisedRow;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use Throwable;

/**
 * Reads a portfolio and its entries for review.
 *
 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
 */
class PortfolioReviewService implements PortfolioReviewServiceInterface {

	/**
	 * The register the schemas live in.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The most entries read for one portfolio.
	 */
	private const ENTRY_LIMIT = 100;

	/**
	 * Per evidence kind: the schema slug of the referenced record and the entry field naming it.
	 */
	private const REFERENCES = [
		'submission'               => ['schema' => 'submission', 'field' => 'submissionId'],
		'werkproces-assessment'    => ['schema' => 'werkproces-assessment', 'field' => 'werkprocesAssessmentId'],
		'external-training-record' => ['schema' => 'external-training-record', 'field' => 'externalTrainingRecordId'],
		'credential'               => ['schema' => 'credential', 'field' => 'credentialId'],
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectService $objectService OpenRegister object access.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
	) {
	}//end __construct()

	/**
	 * A portfolio with its entries, each reference resolved to a label.
	 *
	 * @param string $portfolioId The Portfolio.
	 *
	 * @return array{id: string, title: string, kind: string, lifecycle: string, gradeValue: mixed, canGrade: bool,
	 *     entries: array<int, array{id: string, evidenceKind: string, title: string, detail: string}>}|null
	 *
	 * @spec openspec/specs/eportfolio/spec.md#scenario-a-teacher-reviews-and-grades-a-submitted-course-bound-portfolio
	 */
	#[\Override]
	public function read(string $portfolioId): ?array {
		$portfolio = $this->readable(schema: 'portfolio', id: $portfolioId);
		if ($portfolio === null) {
			return null;
		}

		$entries = array_map(fn (array $entry): array => $this->entry(entry: $entry), $this->entriesOf(portfolioId: $portfolioId));

		return array_merge($this->summary(portfolioId: $portfolioId, portfolio: $portfolio), ['entries' => $entries]);
	}//end read()

	/**
	 * The portfolio's own fields the review shows, and whether it can be graded.
	 *
	 * @param string               $portfolioId The Portfolio.
	 * @param array<string, mixed> $portfolio   The Portfolio row.
	 *
	 * @return array{id: string, title: string, kind: string, lifecycle: string, gradeValue: mixed, canGrade: bool}
	 */
	private function summary(string $portfolioId, array $portfolio): array {
		$kind      = (string)($portfolio['kind'] ?? '');
		$lifecycle = (string)($portfolio['lifecycle'] ?? '');

		return [
			'id'         => $portfolioId,
			'title'      => (string)($portfolio['title'] ?? ''),
			'kind'       => $kind,
			'lifecycle'  => $lifecycle,
			'gradeValue' => $portfolio['gradeValue'] ?? null,
			// Only a submitted course-bound portfolio can move to graded (PortfolioGradeEmitHandler).
			'canGrade'   => $kind === 'course-bound' && $lifecycle === 'submitted',
		];
	}//end summary()

	/**
	 * The entries of a portfolio.
	 *
	 * @param string $portfolioId The Portfolio.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function entriesOf(string $portfolioId): array {
		$rows = $this->objectService->findAll(
			['filters' => ['register' => self::REGISTER, 'schema' => 'portfolio-entry', 'portfolioId' => $portfolioId], 'limit' => self::ENTRY_LIMIT],
			_rbac: true
		);

		return array_values(array_map(static fn ($row): array => (new SerialisedRow())->asArray(object: $row), $rows));
	}//end entriesOf()

	/**
	 * One entry as the review shows it.
	 *
	 * @param array<string, mixed> $entry The PortfolioEntry row.
	 *
	 * @return array{id: string, evidenceKind: string, title: string, detail: string}
	 */
	private function entry(array $entry): array {
		return [
			'id'           => (string)($entry['id'] ?? ($entry['uuid'] ?? '')),
			'evidenceKind' => (string)($entry['evidenceKind'] ?? ''),
			'title'        => (string)($entry['title'] ?? ''),
			'detail'       => $this->detail(entry: $entry),
		];
	}//end entry()

	/**
	 * The line under an entry: its reflection text, its file, or the label of the record it refers to.
	 *
	 * @param array<string, mixed> $entry The PortfolioEntry row.
	 *
	 * @return string Empty when there is nothing to show.
	 */
	private function detail(array $entry): string {
		$kind = (string)($entry['evidenceKind'] ?? '');
		if ($kind === 'reflection') {
			return (string)($entry['reflectionText'] ?? '');
		}

		if ($kind === 'file') {
			return (string)($entry['attachmentRef'] ?? '');
		}

		return $this->referenceLabel(kind: $kind, entry: $entry);
	}//end detail()

	/**
	 * The label of the record a reference-kind entry points at.
	 *
	 * @param string               $kind  The evidence kind.
	 * @param array<string, mixed> $entry The PortfolioEntry row.
	 *
	 * @return string The record's title, name or feedback text; its id when it has none; empty when it cannot be read.
	 */
	private function referenceLabel(string $kind, array $entry): string {
		$reference = self::REFERENCES[$kind] ?? null;
		if ($reference === null) {
			return '';
		}

		$refId = (string)($entry[$reference['field']] ?? '');
		if ($refId === '') {
			return '';
		}

		$record = $this->readable(schema: $reference['schema'], id: $refId);
		if ($record === null) {
			return '';
		}

		return (string)($record['title'] ?? ($record['name'] ?? ($record['feedbackText'] ?? $refId)));
	}//end referenceLabel()

	/**
	 * One object the caller may read, as an array; null for an empty id, one the caller may not read, or any failure.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readable(string $schema, string $id): ?array {
		if ($id === '') {
			return null;
		}

		try {
			$object = $this->objectService->find(id: $id, options: new ObjectFindOptions(register: self::REGISTER, schema: $schema), _rbac: true);
		} catch (Throwable $exception) {
			return null;
		}

		return $object?->jsonSerialize();
	}//end readable()
}//end class
