<?php

/**
 * Learniq CertificateIssueService
 *
 * "Certificaten uitgeven" for a course day in rounding off: issues the
 * certificate to every participant with a passing result in one action,
 * records who issued and when on each, and names who was skipped and why.
 *
 * @category Service
 * @package  OCA\Learniq\Service\ExamRegistration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-the-certificates-of-a-finished-course-day-are-issued-in-one-action
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\ExamRegistration;

use DateTimeImmutable;
use OCA\Learniq\Kernel\Contracts\CertificateIssueServiceInterface;
use OCA\Learniq\Service\CourseDay\CourseDayException;
use OCA\Learniq\Service\CourseDay\CourseDayRows;
use OCA\Learniq\Service\CourseDay\CourseDayStatus;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

/**
 * Issues the certificates of a finished course day.
 *
 * A participant passed when the examining body's result on the day's
 * registration list is `pass`; on a day without a result on any list, when
 * the enrolment is completed. A result `fail` and no result at all are both
 * skipped and named. A participant who already holds a certificate for the
 * enrolment is not issued a second one.
 *
 * @spec openspec/specs/certification/spec.md#requirement-the-certificates-of-a-finished-course-day-are-issued-in-one-action
 */
class CertificateIssueService implements CertificateIssueServiceInterface {
	use CourseDayRows;

	/**
	 * Months of validity a rule has when it sets none, as the Regulation schema defaults it.
	 *
	 * @var int
	 */
	private const DEFAULT_RENEWAL_CYCLE_MONTHS = 12;

	/**
	 * Constructor.
	 *
	 * @param ObjectService                     $objectService The OpenRegister object service.
	 * @param ITimeFactory                      $time          The clock.
	 * @param CertificateSigners                $signers       Signs each certificate and adds its Europass form.
	 * @param LoggerInterface                   $logger        Records a certificate that could not be signed.
	 * @param CertificateIssueOutcome $outcome The per-participant refusals and the summary.
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-the-certificates-of-a-finished-course-day-are-issued-in-one-action
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly ITimeFactory $time,
		private readonly CertificateSigners $signers,
		private readonly LoggerInterface $logger,
		private readonly CertificateIssueOutcome $outcome = new CertificateIssueOutcome(),
	) {
	}//end __construct()

	/**
	 * Issue the certificates of a course day in rounding off.
	 *
	 * @param string $cohortId The course day.
	 * @param string $userId   Who issues them.
	 *
	 * @return array<string, mixed> `issued` (enrolmentId, learnerName, credentialId), `skipped`
	 *                              (enrolmentId, learnerName, reason, sentence), `alreadyIssued` and `summary`.
	 *
	 * @throws CourseDayException When the day is no course day or not in rounding off.
	 * @throws \Throwable         When OpenRegister cannot be read or written.
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-thursdays-f-gassen-day
	 */
	#[\Override]
	public function issue(string $cohortId, string $userId): array {
		$cohort = $this->roundingOffDay(cohortId: $cohortId);
		$course = ($this->one(schema: 'course', id: (string)$cohort['courseId']) ?? []);
		$lists  = $this->many(schema: ExamRegistrationService::SCHEMA, filters: ['cohortId' => $cohortId]);
		$job    = [
			'results' => $this->outcome->results(lists: $lists),
			'day' => ['course' => $course, 'cohort' => $cohort, 'userId' => $userId, 'now' => $this->now()],
		];
		$tally  = ['issued' => [], 'skipped' => [], 'already' => []];
		foreach ($this->participants(cohortId: $cohortId) as $enrolment) {
			[$kind, $row]     = $this->issueFor(enrolment: $enrolment, job: $job);
			$tally[$kind][] = $row;
		}

		$this->linkCertificates(lists: $lists, issued: $tally['issued']);
		$already = count($tally['already']);

		return [
			'issued' => $tally['issued'],
			'skipped' => $tally['skipped'],
			'alreadyIssued' => $already,
			'summary' => $this->outcome->summary(issued: count($tally['issued']), skipped: $tally['skipped'], already: $already),
		];
	}//end issue()

	/**
	 * The course day, refused when it is no course day or not in rounding off.
	 *
	 * @param string $cohortId The course day.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws CourseDayException When the day is no course day or not in rounding off.
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-thursdays-f-gassen-day
	 */
	private function roundingOffDay(string $cohortId): array {
		$cohort = $this->one(schema: 'cohort', id: $cohortId);
		if ($cohort === null || (string)($cohort['courseId'] ?? '') === '') {
			throw new CourseDayException(message: 'This is not a course day.', status: 404);
		}

		if (($cohort['dayStatus'] ?? null) !== CourseDayStatus::ROUNDING_OFF) {
			throw new CourseDayException(message: 'Certificates are issued for a course day in rounding off.', status: 409);
		}

		return $cohort;
	}//end roundingOffDay()

	/**
	 * Issue one participant's certificate, or say why not.
	 *
	 * @param array<string, mixed> $enrolment The participant's enrolment.
	 * @param array<string, mixed> $job       The kept `results` by enrolment id and the issuing `day`.
	 *
	 * @return array{0: string, 1: mixed} `issued` with the issued row, `skipped` with the skip row,
	 *                                    or `already` with the enrolment id.
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-thursdays-f-gassen-day
	 */
	private function issueFor(array $enrolment, array $job): array {
		$enrolmentId = (string)($enrolment['id'] ?? ($enrolment['uuid'] ?? ''));
		$line        = ($job['results'][$enrolmentId] ?? null);
		$name        = $this->outcome->nameOf(enrolment: $enrolment, line: $line);
		$reason      = $this->outcome->refusal(enrolment: $enrolment, line: $line, resultsKept: $job['results'] !== []);
		if ($reason !== null) {
			return ['skipped', $this->outcome->skip(enrolmentId: $enrolmentId, name: $name, reason: $reason)];
		}

		return $this->issueAllowed(enrolment: $enrolment, job: $job + ['enrolmentId' => $enrolmentId, 'name' => $name]);
	}//end issueFor()

	/**
	 * Issue the certificate of a participant whose result allows it, unless one was issued already.
	 *
	 * @param array<string, mixed> $enrolment The participant's enrolment.
	 * @param array<string, mixed> $job       The issuing `day`, the `enrolmentId` and the learner's `name`.
	 *
	 * @return array{0: string, 1: mixed} As issueFor().
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-thursdays-f-gassen-day
	 */
	private function issueAllowed(array $enrolment, array $job): array {
		if ($this->hasCertificate(enrolmentId: $job['enrolmentId']) === true) {
			return ['already', $job['enrolmentId']];
		}

		$credentialId = $this->issueOne(enrolment: $enrolment, day: $job['day']);
		if ($credentialId === null) {
			return ['skipped', $this->outcome->skip(enrolmentId: $job['enrolmentId'], name: $job['name'], reason: 'unsigned')];
		}

		return ['issued', ['enrolmentId' => $job['enrolmentId'], 'learnerName' => $job['name'], 'credentialId' => $credentialId]];
	}//end issueAllowed()

	/**
	 * Whether the enrolment already led to a certificate.
	 *
	 * @param string $enrolmentId The enrolment.
	 *
	 * @return bool
	 */
	private function hasCertificate(string $enrolmentId): bool {
		if ($enrolmentId === '') {
			return false;
		}

		foreach ($this->many(schema: 'credential', filters: ['enrolmentId' => $enrolmentId]) as $credential) {
			if (($credential['lifecycle'] ?? 'issued') !== 'revoked') {
				return true;
			}
		}

		return false;
	}//end hasCertificate()

	/**
	 * Sign and save one certificate; null when it cannot be signed.
	 *
	 * @param array<string, mixed> $enrolment The enrolment.
	 * @param array<string, mixed> $day       The issuing context: `course`, `cohort` (the course day),
	 *                                        `userId` (who issues it) and `now` (ISO 8601).
	 *
	 * @return string|null The certificate's uuid.
	 */
	private function issueOne(array $enrolment, array $day): ?string {
		$credential = $this->credentialRow(enrolment: $enrolment, day: $day);
		$signed     = $this->signers->signing->sign(credential: $credential);
		if ($signed === null) {
			$this->logger->error(
				'[CertificateIssueService] No certificate issued for enrolment {enrolment}: it could not be signed.',
				['enrolment' => $credential['enrolmentId'], 'tenant' => $credential['tenant_id']]
			);
			return null;
		}

		return $this->saveSigned(signed: $this->signers->europass->withEuropass(credential: $signed));
	}//end issueOne()

	/**
	 * The certificate to sign: the learner's facts plus who issues it, when, until when, in which tenant.
	 *
	 * @param array<string, mixed> $enrolment The enrolment.
	 * @param array<string, mixed> $day       The issuing context, as issueOne().
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-thursdays-f-gassen-day
	 */
	private function credentialRow(array $enrolment, array $day): array {
		$cohort   = (array)$day['cohort'];
		$now      = (string)$day['now'];
		$tenantId = (string)($enrolment['tenant_id'] ?? ($cohort['tenant_id'] ?? ''));
		return self::learnerFacts(enrolment: $enrolment, cohort: $cohort) + [
			'kind' => 'certificate',
			'issuedAt' => $now,
			'expiresAt' => $this->expiresAt(course: (array)$day['course'], issuedAt: $now, tenantId: $tenantId),
			'issuedBy' => $this->issuerName(tenantId: $tenantId),
			'issuedByUserId' => (string)$day['userId'],
			'source' => 'manual',
			'regulationSlug' => ($day['course']['regulationSlug'] ?? null),
			'tenant_id' => $tenantId,
		];
	}//end credentialRow()

	/**
	 * Who the certificate is for and what it rounds off: learner, course and enrolment.
	 *
	 * @param array<string, mixed> $enrolment The enrolment.
	 * @param array<string, mixed> $cohort    The course day.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-thursdays-f-gassen-day
	 */
	private static function learnerFacts(array $enrolment, array $cohort): array {
		return [
			'learnerId' => (string)($enrolment['learnerRef'] ?? ''),
			'learnerUserId' => ($enrolment['learnerId'] ?? null),
			'courseId' => ($enrolment['courseId'] ?? ($cohort['courseId'] ?? null)),
			'enrolmentId' => (string)($enrolment['id'] ?? ($enrolment['uuid'] ?? '')),
		];
	}//end learnerFacts()

	/**
	 * Save the signed certificate under the id the signer gave it, if any; answers its uuid.
	 *
	 * @param array<string, mixed> $signed The signed certificate.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-thursdays-f-gassen-day
	 */
	private function saveSigned(array $signed): string {
		$id   = (string)($signed['id'] ?? '');
		$uuid = null;
		if ($id !== '') {
			$uuid = $id;
		}

		unset($signed['id']);
		$options = new ObjectSaveOptions(target: new ObjectFindTarget(register: 'learniq', schema: 'credential'), uuid: $uuid);
		$saved   = $this->objectService->saveObject(object: $signed, options: $options, _rbac: false, _multitenancy: false);
		return $this->outcome->savedId(saved: $saved, fallback: $id);
	}//end saveSigned()

	/**
	 * Write each issued certificate onto its line of the day's lists.
	 *
	 * @param list<array<string, mixed>>                       $lists  The day's lists.
	 * @param list<array{enrolmentId: string, credentialId: string}> $issued What was issued.
	 *
	 * @return void
	 */
	private function linkCertificates(array $lists, array $issued): void {
		$byEnrolment = array_column($issued, 'credentialId', 'enrolmentId');
		if ($byEnrolment === []) {
			return;
		}

		foreach ($lists as $list) {
			$moved = false;
			$lines = [];
			foreach ((array)($list['lines'] ?? []) as $line) {
				$credentialId = ($byEnrolment[(string)($line['enrolmentId'] ?? '')] ?? null);
				if ($credentialId !== null && ($line['result'] ?? null) === 'pass') {
					$line['credentialId'] = $credentialId;
					$moved = true;
				}

				$lines[] = $line;
			}

			if ($moved === false) {
				continue;
			}

			$this->objectService->saveObject(
				object: array_merge($list, ['lines' => $lines]),
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: 'learniq', schema: ExamRegistrationService::SCHEMA),
					uuid: (string)($list['id'] ?? ($list['uuid'] ?? ''))
				),
				_rbac: false,
				_multitenancy: false
			);
		}
	}//end linkCertificates()

	/**
	 * The participants still on the day.
	 *
	 * @param string $cohortId The course day.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function participants(string $cohortId): array {
		$rows = array_filter(
			$this->many(schema: 'enrolment', filters: ['cohortId' => $cohortId]),
			static fn (array $row): bool => ($row['lifecycle'] ?? 'pending') !== 'withdrawn'
		);
		usort($rows, static fn (array $one, array $two): int => strcmp((string)($one['learnerName'] ?? ''), (string)($two['learnerName'] ?? '')));

		return $rows;
	}//end participants()

	/**
	 * The certificate's expiry: the course's own validity, else the renewal
	 * cycle of its published rule, counted from the issue; null when neither applies.
	 *
	 * @param array<string, mixed> $course   The course.
	 * @param string               $issuedAt The issue moment.
	 * @param string               $tenantId The tenant.
	 *
	 * @return string|null
	 */
	private function expiresAt(array $course, string $issuedAt, string $tenantId): ?string {
		$from = new DateTimeImmutable($issuedAt);
		if (empty($course['defaultExpiresAfterDays']) === false) {
			return $from->modify('+' . (int)$course['defaultExpiresAfterDays'] . ' days')->format(DATE_ATOM);
		}

		$slug = (string)($course['regulationSlug'] ?? '');
		if ($slug === '' || $tenantId === '') {
			return null;
		}

		foreach ($this->many(schema: 'regulation', filters: ['slug' => $slug, 'tenant_id' => $tenantId]) as $rule) {
			$months = (int)($rule['renewalCycleMonths'] ?? self::DEFAULT_RENEWAL_CYCLE_MONTHS);
			if (($rule['lifecycle'] ?? '') === 'published' && $months > 0) {
				$first = $from->modify('first day of this month')->modify('+' . $months . ' months');
				$day   = min((int)$from->format('j'), (int)$first->format('t'));

				return $first->setDate((int)$first->format('Y'), (int)$first->format('n'), $day)->format(DATE_ATOM);
			}
		}

		return null;
	}//end expiresAt()

	/**
	 * The issuing organisation's name: the tenant's school.
	 *
	 * @param string $tenantId The tenant.
	 *
	 * @return string
	 */
	private function issuerName(string $tenantId): string {
		if ($tenantId === '') {
			return '';
		}

		foreach ($this->many(schema: 'school', filters: ['tenant_id' => $tenantId]) as $school) {
			return (string)($school['name'] ?? '');
		}

		return '';
	}//end issuerName()

	/**
	 * Now, as an ISO 8601 timestamp.
	 *
	 * @return string
	 */
	private function now(): string {
		return $this->time->getDateTime()->format(DATE_ATOM);
	}//end now()
}//end class
