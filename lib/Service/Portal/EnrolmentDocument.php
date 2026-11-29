<?php

/**
 * Learniq EnrolmentDocument
 *
 * One document of an enrolment a learner asks for: which kind (a proof of
 * enrolment or an overview of results), the enrolment it is kept on and what
 * its template shows beyond the common fields. The kind fixes the render
 * template, the title for the school year (an English l10n source with `%s`
 * for the year) and the reason a failed render answers.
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
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

/**
 * One enrolment document to render and keep.
 *
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */
final class EnrolmentDocument {

	/**
	 * A proof of enrolment.
	 */
	public const PROOF = 'proof';

	/**
	 * An overview of results.
	 */
	public const RESULTS = 'results';

	/**
	 * Per kind: the render template in filinq, the title and the refusal reason of a failed render.
	 *
	 * @var array<string, array{template: string, title: string, failure: string}>
	 */
	private const KINDS = [
		self::PROOF => ['template' => 'proof-of-enrolment', 'title' => 'Proof of enrolment, school year %s', 'failure' => 'render-failed'],
		self::RESULTS => ['template' => 'results-overview', 'title' => 'Results overview, school year %s', 'failure' => 'results-render-failed'],
	];

	/**
	 * Constructor.
	 *
	 * @param string               $kind      self::PROOF or self::RESULTS.
	 * @param array<string, mixed> $enrolment Her active enrolment, with its id.
	 * @param array<string, mixed> $data      What the template shows beyond the common fields.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $kind,
		public readonly array $enrolment,
		public readonly array $data=[],
	) {
	}//end __construct()

	/**
	 * The render template's slug, in filinq.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function templateSlug(): string {
		return $this->facts()['template'];
	}//end templateSlug()

	/**
	 * The title's l10n source, with `%s` for the school year.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function title(): string {
		return $this->facts()['title'];
	}//end title()

	/**
	 * The refusal reason of a failed render.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function failure(): string {
		return $this->facts()['failure'];
	}//end failure()

	/**
	 * The fixed facts of this kind; an unknown kind is a proof.
	 *
	 * @return array{template: string, title: string, failure: string}
	 */
	private function facts(): array {
		return (self::KINDS[$this->kind] ?? self::KINDS[self::PROOF]);
	}//end facts()
}//end class
