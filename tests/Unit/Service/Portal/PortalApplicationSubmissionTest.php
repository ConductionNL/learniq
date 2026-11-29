<?php

/**
 * Tests for PortalApplicationSubmission.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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
 *
 * @spec openspec/changes/capability-rows-say-what-they-do/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Lifecycle\ApplicationRoundOpenGuard;
use OCA\Learniq\Portal\PortalTenant;
use OCA\Learniq\Portal\PortalTenants;
use OCA\Learniq\Service\Portal\PortalApplicationSubmission;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\L10N\IFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * An applicant applies to an open round of her own school's portal, never to a closed or foreign one.
 */
class PortalApplicationSubmissionTest extends TestCase {

	private const ORG = 'org-uuid-vaartveld';

	private const ROUND = 'round-uuid-open';

	/**
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * @var TransitionEngine&MockObject
	 */
	private TransitionEngine $transitions;

	/**
	 * @var PortalTenants&MockObject
	 */
	private PortalTenants $tenants;

	/**
	 * The rows saveObject() was given.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * The organisations runForOrganisation() acted for.
	 *
	 * @var array<int, string>
	 */
	private array $actedFor = [];

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$this->transitions = $this->createMock(originalClassName: TransitionEngine::class);
		$this->tenants = $this->createMock(originalClassName: PortalTenants::class);
		$this->tenants->method('bySlug')->willReturnCallback(
			static fn (string $slug): ?PortalTenant => ($slug === 'vaartveld') ? new PortalTenant(slug: 'vaartveld', uuid: self::ORG) : null
		);
		$this->objects->method('runForOrganisation')->willReturnCallback(
			function (string $organisationUuid, callable $operation): mixed {
				$this->actedFor[] = $organisationUuid;
				return $operation();
			}
		);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object): ObjectEntity {
				$this->saved[] = $object;
				$entity = $this->createMock(originalClassName: ObjectEntity::class);
				$entity->method('getUuid')->willReturn('application-uuid-1');
				return $entity;
			}
		);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return PortalApplicationSubmission
	 */
	private function service(): PortalApplicationSubmission {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->willReturn($l10n);

		return new PortalApplicationSubmission(
			objectService: $this->objects,
			transitionEngine: $this->transitions,
			tenants: $this->tenants,
			logger: new NullLogger(),
			l10nFactory: $factory,
		);
	}//end service()

	/**
	 * A round row as OpenRegister answers it.
	 *
	 * @param string $lifecycle    The round's state.
	 * @param string $organisation The organisation it belongs to.
	 * @param string $uuid         Its uuid.
	 *
	 * @return array<string, mixed>
	 */
	private static function round(string $lifecycle, string $organisation=self::ORG, string $uuid=self::ROUND): array {
		return [
			'id' => $uuid,
			'name' => 'Verzorgende IG 2027-2028',
			'programmeId' => 'programme-uuid-vig',
			'lifecycle' => $lifecycle,
			'tenant_id' => 'tenant-1',
			'@self' => ['id' => $uuid, 'organisation' => $organisation],
		];
	}//end round()

	/**
	 * The form an applicant fills in.
	 *
	 * @return array<string, mixed>
	 */
	private static function form(): array {
		return [
			'applicantGivenName' => ' Noor ',
			'applicantFamilyName' => 'Bakker',
			'applicantBirthDate' => '14-03-2014',
			'priorSchool' => 'De Wilgenboom',
		];
	}//end form()

	/**
	 * Let findAll() answer these rounds.
	 *
	 * @param array<int, array<string, mixed>> $rounds The rounds.
	 *
	 * @return void
	 */
	private function openRoundsAre(array $rounds): void {
		$this->objects->method('findAll')->willReturn($rounds);
	}//end openRoundsAre()

	/**
	 * Scenario "An applicant applies before the deadline": the application is
	 * stored for the round and submitted through the guarded transition.
	 *
	 * @return void
	 */
	public function testAnApplicantAppliesToTheOpenRound(): void {
		$this->openRoundsAre(rounds: [self::round(lifecycle: 'open')]);
		$this->transitions->expects(self::once())->method('transitionAsSystem')
			->with('application-uuid-1', 'submit', 'learniq');
		$this->objects->expects(self::never())->method('deleteObject');

		$outcome = $this->service()->submit(
			subjectRef: 'portal-subject-42',
			trust: 'substantial',
			organisation: 'vaartveld',
			body: self::form() + ['applicantSubjectRef' => 'someone-else'],
			now: new DateTimeImmutable('2026-11-29T10:00:00+00:00')
		);

		self::assertSame(201, $outcome->status);
		self::assertSame(['applicationId' => 'application-uuid-1', 'state' => 'submitted'], $outcome->body);
		self::assertSame([self::ORG], $this->actedFor);
		$row = $this->saved[0];
		self::assertSame(self::ROUND, $row['admissionsRoundId']);
		self::assertSame('programme-uuid-vig', $row['programmeId']);
		self::assertSame('Noor', $row['applicantGivenName']);
		self::assertSame('2014-03-14', $row['applicantBirthDate']);
		self::assertSame('De Wilgenboom', $row['priorSchool']);
		self::assertSame('portal-subject-42', $row['applicantSubjectRef']);
		self::assertSame('substantial', $row['submittedAuthLevel']);
		self::assertSame('draft', $row['lifecycle']);
		self::assertSame('2026-11-29T10:00:00+00:00', $row['submittedAt']);
	}//end testAnApplicantAppliesToTheOpenRound()

	/**
	 * Scenario "The round has closed": a named closed round is refused before anything is stored.
	 *
	 * @return void
	 */
	public function testAClosedRoundIsRefusedWithItsMessage(): void {
		$closed = $this->createMock(originalClassName: ObjectEntity::class);
		$closed->method('jsonSerialize')->willReturn(self::round(lifecycle: 'closed'));
		$this->objects->method('find')->willReturn($closed);
		$this->objects->expects(self::never())->method('saveObject');

		$outcome = $this->service()->submit(
			subjectRef: 'portal-subject-42',
			trust: 'low',
			organisation: 'vaartveld',
			body: self::form() + ['admissionsRoundId' => self::ROUND]
		);

		self::assertSame(409, $outcome->status);
		self::assertSame('closed', $outcome->body['error']);
		self::assertSame(ApplicationRoundOpenGuard::DENIAL, $outcome->body['message']);
	}//end testAClosedRoundIsRefusedWithItsMessage()

	/**
	 * A round that closes between the check and the submit: the guard refuses,
	 * the draft is removed again and the applicant reads that the round closed.
	 *
	 * @return void
	 */
	public function testAGuardRefusalRemovesTheDraft(): void {
		$this->openRoundsAre(rounds: [self::round(lifecycle: 'open')]);
		$this->transitions->method('transitionAsSystem')->willThrowException(
			new RuntimeException('Transition refused: ' . ApplicationRoundOpenGuard::DENIAL)
		);
		$this->objects->expects(self::once())->method('deleteObject');

		$outcome = $this->service()->submit(subjectRef: 'portal-subject-42', trust: 'low', organisation: 'vaartveld', body: self::form());

		self::assertSame(409, $outcome->status);
		self::assertSame('closed', $outcome->body['error']);
	}//end testAGuardRefusalRemovesTheDraft()

	/**
	 * Another school's open round is not offered, and a named one reads as not found.
	 *
	 * @return void
	 */
	public function testAnotherSchoolsRoundIsNotAppliedTo(): void {
		$this->openRoundsAre(rounds: [self::round(lifecycle: 'open', organisation: 'org-uuid-other')]);
		$foreign = $this->createMock(originalClassName: ObjectEntity::class);
		$foreign->method('jsonSerialize')->willReturn(self::round(lifecycle: 'open', organisation: 'org-uuid-other'));
		$this->objects->method('find')->willReturn($foreign);
		$this->objects->expects(self::never())->method('saveObject');

		$none = $this->service()->submit(subjectRef: 'portal-subject-42', trust: 'low', organisation: 'vaartveld', body: self::form());
		$named = $this->service()->submit(
			subjectRef: 'portal-subject-42',
			trust: 'low',
			organisation: 'vaartveld',
			body: self::form() + ['admissionsRoundId' => self::ROUND]
		);

		self::assertSame([409, 'no-round'], [$none->status, $none->body['error']]);
		self::assertSame([404, 'not-found'], [$named->status, $named->body['error']]);
	}//end testAnotherSchoolsRoundIsNotAppliedTo()

	/**
	 * Two open rounds and none named: the applicant is asked to choose.
	 *
	 * @return void
	 */
	public function testTwoOpenRoundsAskForAChoice(): void {
		$this->openRoundsAre(rounds: [self::round(lifecycle: 'open'), self::round(lifecycle: 'open', uuid: 'round-uuid-2')]);
		$this->objects->expects(self::never())->method('saveObject');

		$outcome = $this->service()->submit(subjectRef: 'portal-subject-42', trust: 'low', organisation: 'vaartveld', body: self::form());

		self::assertSame([422, 'choose-round'], [$outcome->status, $outcome->body['error']]);
	}//end testTwoOpenRoundsAskForAChoice()

	/**
	 * Missing names, a date in the future or no date at all are refused field by field.
	 *
	 * @return void
	 */
	public function testMissingOrMalformedFieldsAreNamed(): void {
		$this->objects->expects(self::never())->method('saveObject');

		$outcome = $this->service()->submit(
			subjectRef: 'portal-subject-42',
			trust: 'low',
			organisation: 'vaartveld',
			body: ['applicantGivenName' => 'Noor', 'applicantFamilyName' => '  ', 'applicantBirthDate' => '31-02-2014']
		);
		$future = $this->service()->submit(
			subjectRef: 'portal-subject-42',
			trust: 'low',
			organisation: 'vaartveld',
			body: ['applicantBirthDate' => '2099-01-01'] + self::form()
		);

		self::assertSame(422, $outcome->status);
		self::assertSame(['applicantFamilyName', 'applicantBirthDate'], $outcome->body['fields']);
		self::assertSame(['applicantBirthDate'], $future->body['fields']);
	}//end testMissingOrMalformedFieldsAreNamed()

	/**
	 * A portal whose organisation is unknown, or a round without a programme, stores nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownPortalOrARoundWithoutProgrammeStoresNothing(): void {
		$round = self::round(lifecycle: 'open');
		$round['programmeId'] = null;
		$this->openRoundsAre(rounds: [$round]);
		$this->objects->expects(self::never())->method('saveObject');

		$unknown = $this->service()->submit(subjectRef: 'portal-subject-42', trust: 'low', organisation: 'elsewhere', body: self::form());
		$bare = $this->service()->submit(subjectRef: 'portal-subject-42', trust: 'low', organisation: 'vaartveld', body: self::form());

		self::assertSame(404, $unknown->status);
		self::assertSame([409, 'no-programme'], [$bare->status, $bare->body['error']]);
	}//end testAnUnknownPortalOrARoundWithoutProgrammeStoresNothing()
}//end class
