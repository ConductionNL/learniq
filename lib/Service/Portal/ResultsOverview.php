<?php

/**
 * Learniq ResultsOverview
 *
 * A learner's overview of her results ("Cijferoverzicht"), for a job
 * application or a next school: the final grades of her active enrolment
 * that already carry a value, per course with whether it is passed, rendered
 * through filinq as one PDF and kept on that enrolment, so it joins her
 * documents on the portal. One per school year: a new request replaces it,
 * because it carries the same name. Without an active enrolment, or without
 * any final grade with a value, nothing is rendered and nothing is kept.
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

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\ResultsOverviewInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Renders a learner's final grades onto her active enrolment.
 *
 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */
class ResultsOverview implements ResultsOverviewInterface {

	private const REGISTER = 'learniq';

	private const ENROLMENT_SCHEMA = 'enrolment';

	private const GRADE_SCHEMA = 'final-grade';

	/**
	 * The render template of the overview, in filinq.
	 */
	public const TEMPLATE_SLUG = 'results-overview';

	/**
	 * At most this many final grades are read for one learner.
	 */
	private const LIMIT = 500;

	/**
	 * The refusals, in English; translated for the learner.
	 */
	private const TEXTS = [
		'no-active-enrolment' => 'You have no active enrolment this school year, so there are no results to list yet. Ask your school.',
		'no-results' => 'There are no results to list yet. Your overview can be made once your first final grade is in.',
		'render-failed' => 'Your overview of results could not be made just now. Try again later.',
		'no-account' => 'Your school account is not ready for this yet. Ask your school.',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectService    $objectService Reads her final grades and their courses.
	 * @param ProofOfEnrolment $enrolments    Her active enrolment and the school year.
	 * @param RecordPdf        $pdf           Renders the overview and keeps it on the enrolment.
	 * @param IFactory         $l10nFactory   The learner's language.
	 * @param ITimeFactory     $time          Today.
	 * @param LoggerInterface  $logger        Logs a read that fails.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly ProofOfEnrolment $enrolments,
		private readonly RecordPdf $pdf,
		private readonly IFactory $l10nFactory,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Render her final grades and keep the PDF on her active enrolment.
	 *
	 * @param PortalLearner $learner The learner, as the portal proved her.
	 *
	 * @return PortalOutcome
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function request(PortalLearner $learner): PortalOutcome {
		$enrolment = $this->enrolments->activeEnrolment(learnerRef: $learner->profileRef);
		if ($enrolment === null) {
			return new PortalOutcome(status: Http::STATUS_CONFLICT, body: ['error' => 'no_active_enrolment'], reason: 'no-active-enrolment');
		}

		$l10n    = $this->l10nFactory->get(AppIdentity::APP_ID, $this->l10nFactory->getUserLanguage($learner->user));
		$results = $this->results(learnerRef: $learner->profileRef, programmeId: (string)($enrolment['programmeId'] ?? ''), l10n: $l10n);
		if ($results === []) {
			return new PortalOutcome(status: Http::STATUS_CONFLICT, body: ['error' => 'no_results'], reason: 'no-results');
		}

		$schoolYear = $this->enrolments->schoolYear();
		$title      = $l10n->t('Results overview, school year %s', [$schoolYear]);

		$made = $this->pdf->make(
			target: $this->pdf->target(
				templateSlug: self::TEMPLATE_SLUG,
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
				'results' => $results,
			]
		);
		if ($made === false) {
			return new PortalOutcome(status: Http::STATUS_BAD_GATEWAY, body: ['error' => 'render_failed'], reason: 'render-failed');
		}

		return new PortalOutcome(status: Http::STATUS_CREATED, body: ['status' => 'created', 'title' => $title, 'count' => count($results)]);
	}//end request()

	/**
	 * A refusal reason in the learner's words.
	 *
	 * @param string     $reason The reason code.
	 * @param IUser|null $user   The learner, for her language.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/school-documents-on-the-portal/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
	 */
	public function message(string $reason, ?IUser $user): string {
		$text = (self::TEXTS[$reason] ?? self::TEXTS['render-failed']);

		return $this->l10nFactory->get(AppIdentity::APP_ID, $this->l10nFactory->getUserLanguage($user))->t($text);
	}//end message()

	/**
	 * Her final grades with a value, as lines of the overview, by subject.
	 *
	 * A grade of another programme than the enrolment's is left out; a
	 * course-level grade (no programme) is kept.
	 *
	 * @param string $learnerRef  Her learner profile uuid.
	 * @param string $programmeId The enrolment's programme, or ''.
	 * @param IL10N  $l10n        Her words for passed and not passed.
	 *
	 * @return array<int, array{subject: string, value: float, passed: bool|null, passedText: string}>
	 */
	private function results(string $learnerRef, string $programmeId, IL10N $l10n): array {
		$lines = [];
		foreach ($this->grades(learnerRef: $learnerRef) as $grade) {
			$own = (string)($grade['programmeId'] ?? '');
			if ($programmeId !== '' && $own !== '' && $own !== $programmeId) {
				continue;
			}

			$passed  = $this->passed(grade: $grade);
			$lines[] = [
				'subject' => $this->subject(grade: $grade),
				'value' => (float)$grade['value'],
				'passed' => $passed,
				'passedText' => $this->passedText(passed: $passed, l10n: $l10n),
			];
		}

		usort($lines, static fn (array $a, array $b): int => strcmp($a['subject'], $b['subject']));

		return $lines;
	}//end results()

	/**
	 * Her final grades as stored, hers and with a numeric value only.
	 *
	 * @param string $learnerRef Her learner profile uuid.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function grades(string $learnerRef): array {
		try {
			$found = $this->objectService->findAll(
				config: [
					'filters' => ['register' => self::REGISTER, 'schema' => self::GRADE_SCHEMA, 'learnerRef' => $learnerRef],
					'limit' => self::LIMIT,
				],
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('Learniq: the final grades for a results overview could not be read', ['reason' => $e->getMessage()]);
			return [];
		}

		// Whatever the store answered: hers, and with a value.
		return array_values(
			array_filter(
				array_map(static fn ($row): array => self::toArray(row: $row), (array)$found),
				static fn (array $row): bool => (string)($row['learnerRef'] ?? '') === $learnerRef
					&& is_numeric($row['value'] ?? null) === true
			)
		);
	}//end grades()

	/**
	 * Whether the grade is passed; null when the formula has not said so yet.
	 *
	 * @param array<string, mixed> $grade The final grade.
	 *
	 * @return bool|null
	 */
	private function passed(array $grade): ?bool {
		if (is_bool($grade['passed'] ?? null) === false) {
			return null;
		}

		return $grade['passed'];
	}//end passed()

	/**
	 * Passed or not, in her words; '' when not known yet.
	 *
	 * @param bool|null $passed Whether the grade is passed.
	 * @param IL10N     $l10n   Her words.
	 *
	 * @return string
	 */
	private function passedText(?bool $passed, IL10N $l10n): string {
		if ($passed === null) {
			return '';
		}

		if ($passed === true) {
			return $l10n->t('Achieved');
		}

		return $l10n->t('Not achieved');
	}//end passedText()

	/**
	 * The subject a grade is for: its course's name, else its programme's.
	 *
	 * @param array<string, mixed> $grade The final grade.
	 *
	 * @return string The name, or '' when neither can be read.
	 */
	private function subject(array $grade): string {
		$courseId = (string)($grade['courseId'] ?? '');
		if ($courseId !== '') {
			return $this->title(schema: 'course', id: $courseId);
		}

		return $this->title(schema: 'programme', id: (string)($grade['programmeId'] ?? ''));
	}//end subject()

	/**
	 * The name of one course or programme, or '' when it cannot be read.
	 *
	 * @param string $schema `course` or `programme`.
	 * @param string $id     Its uuid.
	 *
	 * @return string
	 */
	private function title(string $schema, string $id): string {
		if ($id === '') {
			return '';
		}

		try {
			$found = $this->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: self::REGISTER, schema: $schema),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('Learniq: a subject for a results overview could not be read', ['reason' => $e->getMessage()]);
			return '';
		}

		$row = self::toArray(row: $found);

		return trim((string)($row['name'] ?? ''));
	}//end title()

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
