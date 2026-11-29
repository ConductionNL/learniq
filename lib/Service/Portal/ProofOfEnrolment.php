<?php

/**
 * Learniq Proof Of Enrolment
 *
 * A learner asks the portal for a proof of her enrolment, for a side job or a
 * travel card. Her active enrolment for the current school year is rendered as
 * a PDF through filinq's render endpoint, as the report card is, and the PDF
 * is kept on that enrolment, so her documents list it under "Choices and
 * statements" from then on. Without an active enrolment the request is refused
 * in words; a render that fails changes nothing.
 *
 * The same flow keeps her overview of results ("Cijferoverzicht"): the final
 * grades of that enrolment with a value, rendered with their own template.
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

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\ProofOfEnrolmentInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;

/**
 * Renders a learner's proof of enrolment, or her overview of results, and
 * keeps it on the enrolment.
 *
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-pupil-asks-for-a-proof-of-enrolment
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */
class ProofOfEnrolment implements ProofOfEnrolmentInterface {

	private const ENROLMENT_SCHEMA = 'enrolment';

	/**
	 * The month a school year starts in: August.
	 */
	private const YEAR_START_MONTH = 8;

	/**
	 * The refusal reasons in words.
	 *
	 * @var array<string, string>
	 */
	private const TEXTS = [
		'no-active-enrolment' => 'You have no active enrolment this school year, so there is nothing to prove yet. Ask your school.',
		'render-failed' => 'The proof of enrolment could not be made just now. Try again later.',
		'no-account' => 'Your school account is not ready for this yet. Ask your school.',
		'no-results' => 'There are no results to list yet. Your overview can be made once your first final grade is in.',
		'results-render-failed' => 'Your overview of results could not be made just now. Try again later.',
	];

	/**
	 * Constructor.
	 *
	 * @param EnrolmentReads $reads       Her active enrolment.
	 * @param ResultLines    $results     The lines of her overview of results.
	 * @param RecordPdf      $pdf         Renders the document and keeps it on the enrolment.
	 * @param IFactory       $l10nFactory The learner's language.
	 * @param ITimeFactory   $time        Today, for the school year and the issue date.
	 */
	public function __construct(
		private readonly EnrolmentReads $reads,
		private readonly ResultLines $results,
		private readonly RecordPdf $pdf,
		private readonly IFactory $l10nFactory,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Render a proof of the learner's active enrolment and keep it with her documents.
	 *
	 * @param PortalLearner $learner The learner, as the portal proved her.
	 *
	 * @return PortalOutcome 201 `{status, title}`, 409 without an active enrolment, 502 when the render failed.
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-pupil-asks-for-a-proof-of-enrolment
	 */
	public function request(PortalLearner $learner): PortalOutcome {
		$enrolment = $this->reads->activeEnrolment(learnerRef: $learner->profileRef);
		if ($enrolment === null) {
			return $this->noEnrolment();
		}

		$data = [
			'leerjaar' => ($enrolment['leerjaar'] ?? null),
			'enrolledOn' => (string)($enrolment['inschrijvingDate'] ?? ''),
		];

		return $this->keep(learner: $learner, document: new EnrolmentDocument(kind: EnrolmentDocument::PROOF, enrolment: $enrolment, data: $data));
	}//end request()

	/**
	 * Render the final grades of the learner's active enrolment and keep the
	 * overview with her documents.
	 *
	 * @param PortalLearner $learner The learner, as the portal proved her.
	 *
	 * @return PortalOutcome 201 `{status, title, count}`; 409 without an active enrolment or results; 502 on a failed render.
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function requestResults(PortalLearner $learner): PortalOutcome {
		$enrolment = $this->reads->activeEnrolment(learnerRef: $learner->profileRef);
		if ($enrolment === null) {
			return $this->noEnrolment();
		}

		$lines = $this->results->forEnrolment(enrolment: $enrolment, l10n: $this->l10n(user: $learner->user));
		if ($lines === []) {
			return new PortalOutcome(status: Http::STATUS_CONFLICT, body: ['error' => 'no_results'], reason: 'no-results');
		}

		$outcome = $this->keep(
			learner: $learner,
			document: new EnrolmentDocument(kind: EnrolmentDocument::RESULTS, enrolment: $enrolment, data: ['results' => $lines])
		);
		if ($outcome->status === Http::STATUS_CREATED) {
			return new PortalOutcome(status: Http::STATUS_CREATED, body: $outcome->body + ['count' => count($lines)]);
		}

		return $outcome;
	}//end requestResults()

	/**
	 * A refusal reason in the learner's words.
	 *
	 * @param string     $reason The reason code.
	 * @param IUser|null $user   The learner, for her language; null for the default.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-pupil-asks-for-a-proof-of-enrolment
	 */
	public function message(string $reason, ?IUser $user): string {
		return $this->l10n(user: $user)->t((self::TEXTS[$reason] ?? self::TEXTS['render-failed']));
	}//end message()

	/**
	 * The current school year, "2026-2027": it starts on the first of August.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-pupil-asks-for-a-proof-of-enrolment
	 */
	public function schoolYear(): string {
		$now   = $this->time->getTime();
		$year  = (int)date('Y', $now);
		$first = $year;
		if ((int)date('n', $now) < self::YEAR_START_MONTH) {
			$first = ($year - 1);
		}

		return $first.'-'.($first + 1);
	}//end schoolYear()

	/**
	 * Render one document of the enrolment and keep it on the enrolment,
	 * titled for this school year.
	 *
	 * @param PortalLearner     $learner  The learner.
	 * @param EnrolmentDocument $document The kind, her active enrolment and what the template shows beyond the common fields.
	 *
	 * @return PortalOutcome 201 `{status, title}`, or 502 when the render failed.
	 */
	private function keep(PortalLearner $learner, EnrolmentDocument $document): PortalOutcome {
		$enrolment  = $document->enrolment;
		$schoolYear = $this->schoolYear();
		$title      = $this->l10n(user: $learner->user)->t($document->title(), [$schoolYear]);

		$made = $this->pdf->make(
			target: $this->pdf->target(
				templateSlug: $document->templateSlug(),
				schema: self::ENROLMENT_SCHEMA,
				recordId: (string)$enrolment['id'],
				fileName: $title.'.pdf'
			),
			data: [
				'title' => $title,
				'learnerName' => $learner->user->getDisplayName(),
				'cohortName' => (string)($enrolment['cohortName'] ?? ''),
				'programmeId' => (string)($enrolment['programmeId'] ?? ''),
				'schoolYear' => $schoolYear,
				'issuedOn' => date('Y-m-d', $this->time->getTime()),
			] + $document->data
		);
		if ($made === false) {
			return new PortalOutcome(status: Http::STATUS_BAD_GATEWAY, body: ['error' => 'render_failed'], reason: $document->failure());
		}

		return new PortalOutcome(status: Http::STATUS_CREATED, body: ['status' => 'created', 'title' => $title]);
	}//end keep()

	/**
	 * The refusal without an active enrolment.
	 *
	 * @return PortalOutcome
	 */
	private function noEnrolment(): PortalOutcome {
		return new PortalOutcome(status: Http::STATUS_CONFLICT, body: ['error' => 'no_active_enrolment'], reason: 'no-active-enrolment');
	}//end noEnrolment()

	/**
	 * The learner's words.
	 *
	 * @param IUser|null $user The learner, for her language; null for the default.
	 *
	 * @return IL10N
	 */
	private function l10n(?IUser $user): IL10N {
		return $this->l10nFactory->get(AppIdentity::APP_ID, $this->l10nFactory->getUserLanguage($user));
	}//end l10n()
}//end class
