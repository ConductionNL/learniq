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
use OCA\Learniq\Portal\PortalTenant;
use OCA\Learniq\Portal\PortalTenants;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\L10N\IFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stores an applicant's application and submits it through the guarded
 * `submit` transition.
 *
 * The applicant is the portal subject portaliq signed into the forward: it is
 * written into `applicantSubjectRef`, never taken from the form. The round
 * must belong to the portal's own organisation and be `open`; the row is
 * saved unowned as the system in that organisation and moved to `submitted`
 * with TransitionEngine::transitionAsSystem(), so ApplicationRoundOpenGuard
 * still decides and ApplicationSubmittedAtStamp writes `submittedAt`. A
 * refused submit removes the draft it just wrote again, so no personal data
 * of a refused applicant stays behind.
 */
class PortalApplicationSubmission {

	private const REGISTER = 'learniq';

	private const APPLICATION_SCHEMA = 'admission';

	private const ROUND_SCHEMA = 'admissions-round';

	/**
	 * The app that approves the caller of the system submit.
	 */
	private const APP = 'learniq';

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
	 * Constructor.
	 *
	 * @param ObjectService    $objectService    Reads rounds and stores the application.
	 * @param TransitionEngine $transitionEngine Runs the guarded submit as the system.
	 * @param PortalTenants    $tenants          The portal's organisation by its slug.
	 * @param LoggerInterface  $logger           PSR logger.
	 * @param IFactory         $l10nFactory      Translates the applicant's message.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly TransitionEngine $transitionEngine,
		private readonly PortalTenants $tenants,
		private readonly LoggerInterface $logger,
		private readonly IFactory $l10nFactory,
	) {
	}//end __construct()

	/**
	 * Store and submit the applicant's application.
	 *
	 * @param string                 $subjectRef   The applicant's portal subject (the assertion's `sub`).
	 * @param string                 $trust        The session's trust: low, substantial or high.
	 * @param string                 $organisation The portal's organisation slug (the assertion's `organisation`).
	 * @param array<string, mixed>   $body         The form's fields.
	 * @param DateTimeImmutable|null $now          The moment of the submission.
	 *
	 * @return PortalOutcome 201 with the application id, or a refusal.
	 *
	 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
	 */
	public function submit(string $subjectRef, string $trust, string $organisation, array $body, ?DateTimeImmutable $now=null): PortalOutcome {
		$now = ($now ?? new DateTimeImmutable());
		$fields = $this->checkedFields(body: $body);
		if ($fields['missing'] !== []) {
			return $this->refusal(status: Http::STATUS_UNPROCESSABLE_ENTITY, reason: 'invalid', extra: ['fields' => $fields['missing']]);
		}

		$tenant = $this->tenants->bySlug(slug: $organisation);
		if ($tenant === null) {
			return $this->refusal(status: Http::STATUS_NOT_FOUND, reason: 'not-found');
		}

		$round = $this->round(tenant: $tenant, roundId: trim((string)($body['admissionsRoundId'] ?? '')));
		if (is_string($round) === true) {
			return $this->roundRefusal(reason: $round);
		}

		$programmeId = trim((string)($round['programmeId'] ?? ''));
		if ($programmeId === '') {
			return $this->refusal(status: Http::STATUS_CONFLICT, reason: 'no-programme');
		}

		$application = array_merge(
			$fields['values'],
			[
				'admissionsRoundId' => self::rowId(row: $round),
				'programmeId' => $programmeId,
				'applicantSubjectRef' => $subjectRef,
				'submittedAuthLevel' => (self::AUTH_LEVELS[$trust] ?? 'basic'),
				// Required by the schema; ApplicationSubmittedAtStamp writes the submit's own moment.
				'submittedAt' => $now->format(DateTimeInterface::ATOM),
				'lifecycle' => 'draft',
				'tenant_id' => (string)($round['tenant_id'] ?? ''),
			]
		);

		return $this->storeAndSubmit(application: $application, tenant: $tenant);
	}//end submit()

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
			$value = $body[$field] ?? null;
			if (is_string($value) === false || trim($value) === '') {
				continue;
			}

			if (mb_strlen(trim($value)) > $maxLength) {
				$missing[] = $field;
				continue;
			}

			$values[$field] = trim($value);
		}

		$birthDate = $this->birthDate(value: ($body['applicantBirthDate'] ?? null));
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
	private function birthDate(mixed $value): ?string {
		if (is_string($value) === false) {
			return null;
		}

		$parts = [];
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $parts) === 1) {
			[$year, $month, $day] = [(int)$parts[1], (int)$parts[2], (int)$parts[3]];
		} else if (preg_match('/^(\d{1,2})[-\/](\d{1,2})[-\/](\d{4})$/', trim($value), $parts) === 1) {
			[$day, $month, $year] = [(int)$parts[1], (int)$parts[2], (int)$parts[3]];
		} else {
			return null;
		}

		if (checkdate($month, $day, $year) === false) {
			return null;
		}

		$date = sprintf('%04d-%02d-%02d', $year, $month, $day);
		if ($date > (new DateTimeImmutable('today'))->format('Y-m-d')) {
			return null;
		}

		return $date;
	}//end birthDate()

	/**
	 * The round applied for: the one named, or the one open round of the
	 * portal's organisation; a refusal reason when there is none to apply to.
	 *
	 * A named round of another organisation reads as not found, so the form
	 * learns nothing of other schools' rounds.
	 *
	 * @param PortalTenant $tenant  The portal's organisation.
	 * @param string       $roundId The round the form named, or ''.
	 *
	 * @return array<string, mixed>|string The round, or 'not-found', 'closed', 'no-round' or 'choose-round'.
	 */
	private function round(PortalTenant $tenant, string $roundId): array|string {
		if ($roundId !== '') {
			$round = $this->readRound(roundId: $roundId);
			if ($round === null || $tenant->owns(row: $round) === false) {
				return 'not-found';
			}

			if (($round['lifecycle'] ?? '') !== 'open') {
				return 'closed';
			}

			return $round;
		}

		$open = array_values(
			array_filter(
				$this->openRounds(),
				static fn (array $round): bool => $tenant->owns(row: $round) === true
			)
		);

		return match (count($open)) {
			0 => 'no-round',
			1 => $open[0],
			default => 'choose-round',
		};
	}//end round()

	/**
	 * One round, as an array with its `@self`, or null when it cannot be read.
	 *
	 * @param string $roundId The round's uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readRound(string $roundId): ?array {
		try {
			$found = $this->objectService->find(
				id: $roundId,
				options: new ObjectFindOptions(register: self::REGISTER, schema: self::ROUND_SCHEMA),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $exception) {
			return null;
		}

		if ($found === null) {
			return null;
		}

		return (array)$found->jsonSerialize();
	}//end readRound()

	/**
	 * Every open round, as arrays with their `@self`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function openRounds(): array {
		$rows = $this->objectService->findAll(
			config: [
				'filters' => ['register' => self::REGISTER, 'schema' => self::ROUND_SCHEMA, 'lifecycle' => 'open'],
				'limit' => 50,
			],
			_rbac: false,
			_multitenancy: false
		);

		$rounds = [];
		foreach ($rows as $row) {
			$rounds[] = $this->asArray(row: $row);
		}

		return $rounds;
	}//end openRounds()

	/**
	 * A row as an array, whether OpenRegister answered an entity or an array.
	 *
	 * @param mixed $row The row.
	 *
	 * @return array<string, mixed>
	 */
	private function asArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return (array)$row->jsonSerialize();
		}

		return (array)$row;
	}//end asArray()

	/**
	 * Save the draft in the round's organisation and submit it as the system;
	 * a refused submit removes the draft again.
	 *
	 * @param array<string, mixed> $application The application row.
	 * @param PortalTenant         $tenant      The portal's organisation.
	 *
	 * @return PortalOutcome
	 */
	private function storeAndSubmit(array $application, PortalTenant $tenant): PortalOutcome {
		$target = new ObjectFindTarget(register: self::REGISTER, schema: self::APPLICATION_SCHEMA);
		$save = fn () => $this->objectService->saveObject(
			object: $application,
			options: new ObjectSaveOptions(target: $target, actor: new SaveActor(unowned: true)),
			_rbac: false,
			_multitenancy: false
		);
		$saved = $this->objectService->runForOrganisation(organisationUuid: $tenant->uuid, operation: $save);
		$applicationId = (string)($saved->getUuid() ?? '');

		try {
			$this->transitionEngine->transitionAsSystem(objectId: $applicationId, action: 'submit', app: self::APP);
		} catch (Throwable $exception) {
			$this->logger->warning(
				'[PortalApplicationSubmission] The submit of a portal application was refused; the draft is removed: {error}',
				['error' => $exception->getMessage(), 'exception' => $exception]
			);
			$this->objectService->deleteObject(new ObjectDeletion(uuid: $applicationId, target: $target), _rbac: false);
			$reason = 'not-submitted';
			if (str_contains($exception->getMessage(), ApplicationRoundOpenGuard::DENIAL) === true) {
				$reason = 'closed';
			}

			return $this->roundRefusal(reason: $reason);
		}//end try

		return new PortalOutcome(status: Http::STATUS_CREATED, body: ['applicationId' => $applicationId, 'state' => 'submitted']);
	}//end storeAndSubmit()

	/**
	 * A row's uuid, whichever key OpenRegister answered it under.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private static function rowId(array $row): string {
		return (string)($row['id'] ?? ($row['uuid'] ?? ($row['@self']['id'] ?? '')));
	}//end rowId()

	/**
	 * The refusal for a round that cannot be applied to.
	 *
	 * @param string $reason The reason.
	 *
	 * @return PortalOutcome
	 */
	private function roundRefusal(string $reason): PortalOutcome {
		$status = match ($reason) {
			'not-found' => Http::STATUS_NOT_FOUND,
			'choose-round' => Http::STATUS_UNPROCESSABLE_ENTITY,
			default => Http::STATUS_CONFLICT,
		};

		return $this->refusal(status: $status, reason: $reason);
	}//end roundRefusal()

	/**
	 * A refusal with the applicant's message, in the instance's language (the
	 * forward carries no signed-in Nextcloud user to take a language from).
	 *
	 * @param int                  $status The HTTP status.
	 * @param string               $reason The reason key.
	 * @param array<string, mixed> $extra  More keys for the body.
	 *
	 * @return PortalOutcome
	 */
	private function refusal(int $status, string $reason, array $extra=[]): PortalOutcome {
		return new PortalOutcome(
			status: $status,
			body: array_merge(['error' => $reason, 'message' => $this->l10nFactory->get(AppIdentity::APP_ID)->t(self::TEXTS[$reason])], $extra),
			reason: $reason
		);
	}//end refusal()
}//end class
