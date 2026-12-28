<?php

/**
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit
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

namespace OCA\Learniq\Tests\Unit\Service\ExamRegistration;

use DateTime;
use OCA\Learniq\Kernel\Contracts\CredentialSigningServiceInterface;
use OCA\Learniq\Kernel\Contracts\EuropassIssuerInterface;
use OCA\Learniq\Service\CourseDay\CourseDayException;
use OCA\Learniq\Service\ExamRegistration\CertificateIssueService;
use OCA\Learniq\Service\ExamRegistration\CertificateSigners;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * "Certificaten uitgeven" for Thursday 8 October's F-gassen day.
 */
#[CoversClass(\OCA\Learniq\Service\ExamRegistration\CertificateIssueService::class)]
#[UsesClass(\OCA\Learniq\Service\CourseDay\CourseDayException::class)]
#[UsesClass(\OCA\Learniq\Support\SerialisedRow::class)]
#[UsesClass(\OCA\Learniq\Service\ExamRegistration\CertificateIssueOutcome::class)]
#[UsesClass(\OCA\Learniq\Service\ExamRegistration\CertificateSigners::class)]
class CertificateIssueServiceTest extends TestCase {

	/**
	 * Rows per schema.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Every save as [schema, object, uuid].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>, 2: string|null}>
	 */
	private array $saves = [];

	/**
	 * Enrolments whose certificate cannot be signed.
	 *
	 * @var list<string>
	 */
	private array $unsignable = [];

	protected function setUp(): void {
		$lines      = [];
		$enrolments = [];
		for ($i = 1; $i <= 10; $i++) {
			$enrolments[] = [
				'id' => 'e-' . $i,
				'cohortId' => 'c-8',
				'learnerId' => 'user' . $i,
				'learnerRef' => 'p-' . $i,
				'learnerName' => 'Deelnemer ' . sprintf('%02d', $i),
				'courseId' => 'fgas',
				'lifecycle' => 'active',
				'tenant_id' => 't-1'
			];
			$lines[]      = ['enrolmentId' => 'e-' . $i, 'learnerName' => 'Deelnemer ' . sprintf('%02d', $i), 'result' => 'pass'];
		}

		$enrolments[] = [
			'id' => 'e-sanne',
			'cohortId' => 'c-8',
			'learnerRef' => 'p-sanne',
			'learnerName' => 'Sanne de Wit',
			'lifecycle' => 'active',
			'tenant_id' => 't-1'
		];
		$lines[]      = ['enrolmentId' => 'e-sanne', 'learnerName' => 'Sanne de Wit', 'result' => null];
		$enrolments[] = [
			'id' => 'e-gone',
			'cohortId' => 'c-8',
			'learnerRef' => 'p-gone',
			'learnerName' => 'Weg',
			'lifecycle' => 'withdrawn',
			'tenant_id' => 't-1'
		];

		$this->rows = [
			'cohort' => [
				['id' => 'c-8', 'name' => 'F-gassen 8 okt', 'courseId' => 'fgas', 'dayStatus' => 'rounding-off', 'tenant_id' => 't-1'],
				['id' => 'c-22', 'name' => 'Hybride 22 okt', 'courseId' => 'hybride', 'dayStatus' => 'goes-ahead', 'tenant_id' => 't-1'],
				['id' => 'c-old', 'name' => 'Old', 'courseId' => 'hybride', 'dayStatus' => 'rounding-off', 'tenant_id' => 't-1'],
			],
			'course' => [
				['id' => 'fgas', 'title' => 'F-gassen', 'defaultExpiresAfterDays' => 1825],
				['id' => 'hybride', 'title' => 'Hybride warmtepomp', 'regulationSlug' => 'brl-100'],
			],
			'regulation' => [['id' => 'r-1', 'slug' => 'brl-100', 'tenant_id' => 't-1', 'lifecycle' => 'published', 'renewalCycleMonths' => 36]],
			'school' => [['id' => 's-1', 'name' => 'Warmtepompacademie', 'tenant_id' => 't-1']],
			'enrolment' => $enrolments,
			'exam-registration' => [['id' => 'l-8', 'cohortId' => 'c-8', 'lifecycle' => 'sent', 'lines' => $lines]],
			'credential' => [],
		];
	}//end setUp()

	private function service(): CertificateIssueService {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config): array {
				$filters = $config['filters'];
				$schema  = $filters['schema'];
				unset($filters['register'], $filters['schema']);

				return array_values(
					array_filter(
						($this->rows[$schema] ?? []),
						static fn (array $row): bool => (isset($config['ids']) === false || in_array($row['id'], $config['ids'], true) === true)
							&& array_intersect_assoc($filters, $row) === $filters
					)
				);
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				$this->saves[] = [$options->target->schema, $object, $options->uuid];
				$object['id']  = $options->uuid;
				$this->rows[$options->target->schema][] = $object;
				$entity = $this->createMock(originalClassName: ObjectEntity::class);
				$entity->method('jsonSerialize')->willReturn($object);

				return $entity;
			}
		);
		$signing = $this->createMock(originalClassName: CredentialSigningServiceInterface::class);
		$signing->method('sign')->willReturnCallback(
			fn (array $credential): ?array => in_array($credential['enrolmentId'], $this->unsignable, true) === true
				? null
				: array_merge($credential, ['id' => 'cred-' . $credential['enrolmentId'], 'signature' => 'jws'])
		);
		$europass = $this->createMock(originalClassName: EuropassIssuerInterface::class);
		$europass->method('withEuropass')->willReturnCallback(
			static fn (array $credential): array => array_merge($credential, ['edciPayload' => ['ok' => true]])
		);
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getDateTime')->willReturnCallback(static fn (): DateTime => new DateTime('2026-10-12T10:00:00+02:00'));

		return new CertificateIssueService(
			objectService: $objects,
			time: $time,
			signers: new CertificateSigners(signing: $signing, europass: $europass),
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end service()

	/**
	 * The credentials saved.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function credentials(): array {
		return array_values(
			array_map(
				static fn (array $save): array => $save[1],
				array_filter($this->saves, static fn (array $save): bool => $save[0] === 'credential')
			)
		);
	}//end credentials()

	public function testRobIssuesTenCertificatesAndTheParticipantWithoutAResultIsNamed(): void {
		$outcome = $this->service()->issue(cohortId: 'c-8', userId: 'rob');

		self::assertCount(expectedCount: 10, haystack: $outcome['issued']);
		self::assertSame(expected: 0, actual: $outcome['alreadyIssued']);
		self::assertSame(
			expected: [
				['enrolmentId' => 'e-sanne', 'learnerName' => 'Sanne de Wit', 'reason' => 'no-result', 'sentence' => 'Sanne de Wit: geen uitslag.']
			],
			actual: $outcome['skipped']
		);
		self::assertSame(expected: '10 certificaten uitgegeven. Niet uitgegeven: Sanne de Wit (geen uitslag).', actual: $outcome['summary']);

		$credentials = $this->credentials();
		self::assertCount(expectedCount: 10, haystack: $credentials);
		$first = $credentials[0];
		self::assertSame(expected: 'p-1', actual: $first['learnerId']);
		self::assertSame(expected: 'user1', actual: $first['learnerUserId']);
		self::assertSame(expected: 'e-1', actual: $first['enrolmentId']);
		self::assertSame(expected: 'certificate', actual: $first['kind']);
		self::assertSame(expected: 'manual', actual: $first['source']);
		self::assertSame(expected: 'rob', actual: $first['issuedByUserId'], message: 'who issued');
		self::assertSame(expected: '2026-10-12T10:00:00+02:00', actual: $first['issuedAt'], message: 'and when');
		self::assertSame(expected: '2031-10-11T10:00:00+02:00', actual: $first['expiresAt'], message: 'the course is valid 1825 days');
		self::assertSame(expected: 'Warmtepompacademie', actual: $first['issuedBy']);
		self::assertSame(expected: ['ok' => true], actual: $first['edciPayload']);
		self::assertArrayNotHasKey(key: 'id', array: $first, message: 'saved under the signed uuid, not with an id field');
		self::assertSame(expected: 'cred-e-1', actual: $this->saves[0][2]);

		// The certificates are written onto their lines of the day's list.
		$list = array_values(array_filter($this->saves, static fn (array $save): bool => $save[0] === 'exam-registration'));
		self::assertCount(expectedCount: 1, haystack: $list);
		self::assertSame(expected: 'cred-e-1', actual: $list[0][1]['lines'][0]['credentialId']);
		self::assertNull(actual: $list[0][1]['lines'][10]['credentialId'] ?? null);
	}//end testRobIssuesTenCertificatesAndTheParticipantWithoutAResultIsNamed()

	public function testASecondIssueIssuesNothingTwice(): void {
		$this->service()->issue(cohortId: 'c-8', userId: 'rob');
		$this->saves = [];

		$outcome = $this->service()->issue(cohortId: 'c-8', userId: 'rob');

		self::assertSame(expected: [], actual: $outcome['issued']);
		self::assertSame(expected: 10, actual: $outcome['alreadyIssued']);
		self::assertSame(expected: [], actual: $this->credentials());
		self::assertSame(
			expected: '0 certificaten uitgegeven. 10 had al een certificaat. Niet uitgegeven: Sanne de Wit (geen uitslag).',
			actual: $outcome['summary']
		);
	}//end testASecondIssueIssuesNothingTwice()

	public function testAFailedResultAndAnUnsignableCertificateAreSkipped(): void {
		$this->rows['exam-registration'][0]['lines'][1]['result'] = 'fail';
		$this->unsignable = ['e-3'];

		$outcome = $this->service()->issue(cohortId: 'c-8', userId: 'rob');

		self::assertCount(expectedCount: 8, haystack: $outcome['issued']);
		self::assertSame(
			expected: ['e-2' => 'failed', 'e-3' => 'unsigned', 'e-sanne' => 'no-result'],
			actual: array_column($outcome['skipped'], 'reason', 'enrolmentId')
		);
		self::assertCount(expectedCount: 8, haystack: $this->credentials());
	}//end testAFailedResultAndAnUnsignableCertificateAreSkipped()

	public function testADayWithoutResultsOnAListReadsTheCompletedEnrolments(): void {
		$this->rows['exam-registration'] = [];
		$this->rows['enrolment'] = [
			[
				'id' => 'h-1',
				'cohortId' => 'c-old',
				'learnerId' => 'u1',
				'learnerRef' => 'p-1',
				'learnerName' => 'Anna',
				'courseId' => 'hybride',
				'lifecycle' => 'completed',
				'tenant_id' => 't-1'
			],
			[
				'id' => 'h-2',
				'cohortId' => 'c-old',
				'learnerRef' => 'p-2',
				'learnerName' => 'Bas',
				'courseId' => 'hybride',
				'lifecycle' => 'failed',
				'tenant_id' => 't-1'
			],
			[
				'id' => 'h-3',
				'cohortId' => 'c-old',
				'learnerRef' => 'p-3',
				'learnerName' => 'Cor',
				'courseId' => 'hybride',
				'lifecycle' => 'active',
				'tenant_id' => 't-1'
			],
		];

		$outcome = $this->service()->issue(cohortId: 'c-old', userId: 'rob');

		self::assertSame(expected: ['h-1'], actual: array_column($outcome['issued'], 'enrolmentId'));
		self::assertSame(expected: ['h-2' => 'failed', 'h-3' => 'no-result'], actual: array_column($outcome['skipped'], 'reason', 'enrolmentId'));
		self::assertSame(
			expected: '2029-10-12T10:00:00+02:00',
			actual: $this->credentials()[0]['expiresAt'],
			message: 'the published rule renews every 36 months'
		);
		self::assertSame(
			expected: '1 certificaat uitgegeven. Niet uitgegeven: Bas (niet geslaagd), Cor (geen uitslag).',
			actual: $outcome['summary']
		);
	}//end testADayWithoutResultsOnAListReadsTheCompletedEnrolments()

	public function testOnlyACourseDayInRoundingOffIssues(): void {
		try {
			$this->service()->issue(cohortId: 'c-22', userId: 'rob');
			self::fail(message: 'a day still to come does not issue');
		} catch (CourseDayException $exception) {
			self::assertSame(expected: 409, actual: $exception->getStatus());
		}

		self::assertSame(expected: [], actual: $this->saves);
		$this->expectException(exception: CourseDayException::class);
		$this->expectExceptionMessage(message: 'This is not a course day.');
		$this->service()->issue(cohortId: 'nope', userId: 'rob');
	}//end testOnlyACourseDayInRoundingOffIssues()

	/**
	 * A completed enrolment without an id or tenant is issued without an expiry
	 * or issuer; a rule still in draft and a tenant without a school give neither either.
	 *
	 * @return void
	 */
	public function testNoExpiryOrIssuerWithoutATenantARuleOrASchool(): void {
		$this->rows['exam-registration'] = [];
		$this->rows['enrolment'] = [
			['cohortId' => 'c-old', 'learnerRef' => 'p-1', 'learnerName' => 'Anna', 'courseId' => 'hybride', 'lifecycle' => 'completed', 'tenant_id' => ''],
		];

		$outcome = $this->service()->issue(cohortId: 'c-old', userId: 'rob');

		self::assertSame([''], array_column($outcome['issued'], 'enrolmentId'));
		self::assertNull($this->credentials()[0]['expiresAt']);
		self::assertSame('', $this->credentials()[0]['issuedBy']);

		$this->saves = [];
		$this->rows['enrolment'][0] = ['id' => 'h-1', 'tenant_id' => 't-1'] + $this->rows['enrolment'][0];
		$this->rows['regulation'][0]['lifecycle'] = 'draft';
		$this->rows['school'] = [];
		$this->rows['credential'] = [];

		$this->service()->issue(cohortId: 'c-old', userId: 'rob');

		self::assertNull($this->credentials()[0]['expiresAt']);
		self::assertSame('', $this->credentials()[0]['issuedBy']);
	}//end testNoExpiryOrIssuerWithoutATenantARuleOrASchool()

	/**
	 * An enrolment without a course of its own is certified for the course day's course,
	 * and the certificate names the course's regulation, the issuer and the time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-thursdays-f-gassen-day
	 */
	public function testACertificateNamesTheDaysCourseItsRegulationAndWhoIssuedIt(): void {
		$this->rows['exam-registration'] = [];
		$this->rows['enrolment'] = [
			['id' => 'h-1', 'cohortId' => 'c-old', 'learnerRef' => 'p-1', 'learnerId' => 'anna', 'learnerName' => 'Anna', 'lifecycle' => 'completed', 'tenant_id' => 't-1'],
		];

		$this->service()->issue(cohortId: 'c-old', userId: 'rob');

		$credential = $this->credentials()[0];
		self::assertSame(
			['p-1', 'anna', 'hybride', 'h-1', 'certificate', 'rob', 'manual', 'brl-100', 't-1'],
			[
				$credential['learnerId'],
				$credential['learnerUserId'],
				$credential['courseId'],
				$credential['enrolmentId'],
				$credential['kind'],
				$credential['issuedByUserId'],
				$credential['source'],
				$credential['regulationSlug'],
				$credential['tenant_id'],
			]
		);
	}//end testACertificateNamesTheDaysCourseItsRegulationAndWhoIssuedIt()

	/**
	 * A list of the day that holds none of the issued participants is not rewritten.
	 *
	 * @return void
	 */
	public function testAListWithoutIssuedLinesIsNotRewritten(): void {
		$this->rows['exam-registration'][] = ['id' => 'l-other', 'cohortId' => 'c-8', 'lifecycle' => 'sent', 'lines' => [['enrolmentId' => 'e-sanne', 'result' => null]]];

		$this->service()->issue(cohortId: 'c-8', userId: 'rob');

		$listSaves = array_values(array_filter($this->saves, static fn (array $save): bool => $save[0] === 'exam-registration'));
		self::assertSame(['l-8'], array_column($listSaves, 2));
	}//end testAListWithoutIssuedLinesIsNotRewritten()
}//end class
