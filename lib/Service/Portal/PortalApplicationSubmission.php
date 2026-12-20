<?php

/**
 * Learniq Portal Application Submission
 *
 * An applicant's own application to an open admissions round, sent from the
 * school portal after a DigiD sign-in (capability-rows-say-what-they-do 2.2,
 * decision 28 Nov 2026 option a).
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Lifecycle\ApplicationRoundOpenGuard;
use OCP\AppFramework\Http;
use OCP\L10N\IFactory;

/**
 * Checks an applicant's form and sends it to the round of the portal's
 * organisation.
 *
 * The applicant is the portal subject portaliq signed into the forward: it is
 * written into `applicantSubjectRef`, never taken from the form. The round
 * comes from {@see PortalApplicationRounds}; storing and submitting from
 * {@see PortalApplicationDraft}.
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */
class PortalApplicationSubmission {

	/**
	 * The text fields an applicant fills in, with their maximum length.
	 */
	public const TEXT_FIELDS = [
		'applicantGivenName' => 100,
		'applicantFamilyName' => 100,
		'priorSchool' => 200,
		'guardianGivenName' => 100,
		'guardianFamilyName' => 100,
		'guardianEmail' => 254,
		'guardianPhone' => 30,
	];

	/**
	 * The fields an application needs.
	 */
	public const REQUIRED_FIELDS = ['applicantGivenName', 'applicantFamilyName', 'applicantBirthDate'];

	/**
	 * The portal session's trust, as the application's eIDAS assurance level.
	 */
	private const AUTH_LEVELS = ['low' => 'basic', 'substantial' => 'substantial', 'high' => 'high'];

	/**
	 * What the applicant reads for each refusal.
	 */
	public const TEXTS = [
		'invalid' => 'Fill in the marked fields.',
		'no-round' => 'There is no admissions round open for applications at the moment.',
		'choose-round' => 'Several admissions rounds are open. Choose the round you apply for.',
		'not-found' => 'This admissions round could not be found.',
		'closed' => ApplicationRoundOpenGuard::DENIAL,
		'no-programme' => 'This admissions round names no programme yet. Ask the school.',
		'not-submitted' => 'Your application could not be submitted.',
	];

	/**
	 * The HTTP status of each refusal; any other is a 409.
	 */
	private const STATUSES = [
		'invalid' => Http::STATUS_UNPROCESSABLE_ENTITY,
		'choose-round' => Http::STATUS_UNPROCESSABLE_ENTITY,
		'not-found' => Http::STATUS_NOT_FOUND,
	];

	/**
	 * Constructor.
	 *
	 * @param PortalApplicationRounds $rounds      The round applied for.
	 * @param PortalApplicationDraft  $drafts      Stores and submits the application.
	 * @param IFactory                $l10nFactory Translates the applicant's message.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PortalApplicationRounds $rounds,
		private readonly PortalApplicationDraft $drafts,
		private readonly IFactory $l10nFactory,
	) {
	}//end __construct()

	/**
	 * Store and submit the applicant's application.
	 *
	 * @param array<string, mixed>   $claims The verified assertion: `sub` (the applicant), `trust`, `organisation`.
	 * @param array<string, mixed>   $body   The form's fields.
	 * @param DateTimeImmutable|null $now    The moment of the submission.
	 *
	 * @return PortalOutcome 201 with the application id, or a refusal.
	 *
	 * @spec openspec/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
	 */
	public function submit(array $claims, array $body, ?DateTimeImmutable $now=null): PortalOutcome {
		$now = ($now ?? new DateTimeImmutable());
		$fields = $this->checkedFields(body: $body);
		if ($fields['missing'] !== []) {
			return $this->refusal(reason: 'invalid', extra: ['fields' => $fields['missing']]);
		}

		$found = $this->rounds->forPortal(
			organisation: (string)($claims['organisation'] ?? ''),
			roundId: (string)($body['admissionsRoundId'] ?? '')
		);
		if (is_string($found) === true) {
			return $this->refusal(reason: $found);
		}

		$round = $found['round'];
		$programmeId = trim((string)($round['programmeId'] ?? ''));
		if ($programmeId === '') {
			return $this->refusal(reason: 'no-programme');
		}

		$application = array_merge(
			$fields['values'],
			$this->roundLinks(round: $round),
			$this->submissionStamp(claims: $claims, now: $now),
			['tenant_id' => (string)($round['tenant_id'] ?? '')]
		);

		$submitted = $this->drafts->submit(application: $application, organisationUuid: $found['tenant']->uuid);
		if (is_string($submitted) === true) {
			return $this->refusal(reason: $submitted);
		}

		return new PortalOutcome(status: Http::STATUS_CREATED, body: ['applicationId' => $submitted['id'], 'state' => 'submitted']);
	}//end submit()

	/**
	 * The round and programme a submitted application belongs to.
	 *
	 * @param array<string, mixed> $round The open admissions round.
	 *
	 * @return array<string, string> The application's links.
	 */
	private function roundLinks(array $round): array {
		return [
			'admissionsRoundId' => (string)($round['id'] ?? ($round['uuid'] ?? ($round['@self']['id'] ?? ''))),
			'programmeId' => trim((string)($round['programmeId'] ?? '')),
		];
	}//end roundLinks()

	/**
	 * Who submitted the application, at which trust level and when.
	 *
	 * @param array<string, mixed> $claims The verified assertion.
	 * @param DateTimeImmutable    $now    The moment of the submission.
	 *
	 * @return array<string, string> The submission stamp.
	 */
	private function submissionStamp(array $claims, DateTimeImmutable $now): array {
		return [
			'applicantSubjectRef' => (string)($claims['sub'] ?? ''),
			'submittedAuthLevel' => (self::AUTH_LEVELS[(string)($claims['trust'] ?? '')] ?? 'basic'),
			// Required by the schema; ApplicationSubmittedAtStamp writes the submit's own moment.
			'submittedAt' => $now->format(DateTimeInterface::ATOM),
			'lifecycle' => 'draft',
		];
	}//end submissionStamp()

	/**
	 * The form's fields, trimmed and limited, and the required ones that are missing or malformed.
	 *
	 * @param array<string, mixed> $body The form's fields.
	 *
	 * @return array{values: array<string, string>, missing: array<int, string>}
	 */
	private function checkedFields(array $body): array {
		$values = [];
		$missing = [];
		foreach (self::TEXT_FIELDS as $field => $maxLength) {
			$value = ($body[$field] ?? null);
			if (is_string($value) === false || trim($value) === '') {
				continue;
			}

			$value = trim($value);

			if (mb_strlen($value) > $maxLength) {
				$missing[] = $field;
				continue;
			}

			$values[$field] = $value;
		}

		$birthDate = self::birthDate(value: ($body['applicantBirthDate'] ?? null));
		if ($birthDate !== null) {
			$values['applicantBirthDate'] = $birthDate;
		}

		foreach (self::REQUIRED_FIELDS as $field) {
			if (isset($values[$field]) === false && in_array($field, $missing, true) === false) {
				$missing[] = $field;
			}
		}

		return ['values' => $values, 'missing' => $missing];
	}//end checkedFields()

	/**
	 * A date of birth as YYYY-MM-DD, or null when it is no real date in the past.
	 *
	 * The form is a text field, so the Dutch way of writing it (31-12-2014,
	 * or with slashes) is read too.
	 *
	 * @param mixed $value What the form sent.
	 *
	 * @return string|null
	 */
	private static function birthDate(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$parts = self::dateParts(value: trim($value));
		if ($parts === null || checkdate($parts[1], $parts[2], $parts[0]) === false) {
			return null;
		}

		$date = sprintf('%04d-%02d-%02d', $parts[0], $parts[1], $parts[2]);
		if ($date > (new DateTimeImmutable('today'))->format('Y-m-d')) {
			return null;
		}

		return $date;
	}//end birthDate()

	/**
	 * Year, month and day of a written date, or null when it is not written as one.
	 *
	 * @param string $value The trimmed text.
	 *
	 * @return array{0: int, 1: int, 2: int}|null
	 */
	private static function dateParts(string $value): ?array {
		$matches = [];
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) === 1) {
			return [(int)$matches[1], (int)$matches[2], (int)$matches[3]];
		}

		if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', $value, $matches) === 1) {
			return [(int)$matches[3], (int)$matches[2], (int)$matches[1]];
		}

		return null;
	}//end dateParts()

	/**
	 * A refusal with the applicant's message, in the instance's language (the
	 * forward carries no signed-in Nextcloud user to take a language from).
	 *
	 * @param string               $reason The reason key.
	 * @param array<string, mixed> $extra  More keys for the body.
	 *
	 * @return PortalOutcome
	 */
	private function refusal(string $reason, array $extra=[]): PortalOutcome {
		$message = $this->l10nFactory->get(AppIdentity::APP_ID)->t(self::TEXTS[$reason] ?? self::TEXTS['not-submitted']);

		return new PortalOutcome(
			status: (self::STATUSES[$reason] ?? Http::STATUS_CONFLICT),
			body: array_merge(['error' => $reason, 'message' => $message], $extra),
			reason: $reason
		);
	}//end refusal()
}//end class
