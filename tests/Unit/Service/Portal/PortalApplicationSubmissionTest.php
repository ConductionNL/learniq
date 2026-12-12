<?php

/**
 * Tests for PortalApplicationSubmission, PortalApplicationRounds and PortalApplicationDraft.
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
 * @spec openspec/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use DateTimeImmutable;
use OCA\Learniq\Lifecycle\ApplicationRoundOpenGuard;
use OCA\Learniq\Portal\PortalTenant;
use OCA\Learniq\Portal\PortalTenants;
use OCA\Learniq\Service\Portal\PortalApplicationDraft;
use OCA\Learniq\Service\Portal\PortalApplicationRounds;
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
	 * The organisation of a portal slug: only "vaartveld" is known.
	 *
	 * @param string $slug The slug.
	 *
	 * @return PortalTenant|null
	 */
	public static function tenantOf(string $slug): ?PortalTenant {
		if ($slug !== 'vaartveld') {
			return null;
		}

		return new PortalTenant(slug: 'vaartveld', uuid: self::ORG);
	}//end tenantOf()

	/**
	 * The service under test, over the real round lookup and draft store.
	 *
	 * @return PortalApplicationSubmission
	 */
	private function service(): PortalApplicationSubmission {
		$tenants = $this->createMock(originalClassName: PortalTenants::class);
		$tenants->method('bySlug')->willReturnCallback(callback: [self::class, 'tenantOf']);
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(argumentIndex: 0);
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->willReturn($l10n);

		return new PortalApplicationSubmission(
			rounds: new PortalApplicationRounds(objectService: $this->objects, tenants: $tenants),
			drafts: new PortalApplicationDraft(objectService: $this->objects, transitionEngine: $this->transitions, logger: new NullLogger()),
			l10nFactory: $factory,
		);
	}//end service()

	/**
	 * The verified assertion of a guardian on the Vaartveld portal.
	 *
	 * @param string $organisation The portal's organisation slug.
	 *
	 * @return array<string, string>
	 */
	private static function claims(string $organisation='vaartveld'): array {
		return ['sub' => 'portal-subject-42', 'trust' => 'substantial', 'organisation' => $organisation];
	}//end claims()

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
	 * Let find() answer this round.
	 *
	 * @param array<string, mixed> $round The round.
	 *
	 * @return void
	 */
	private function namedRoundIs(array $round): void {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($round);
		$this->objects->method('find')->willReturn($entity);
	}//end namedRoundIs()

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
			claims: self::claims(),
			body: (self::form() + ['applicantSubjectRef' => 'someone-else']),
			now: new DateTimeImmutable('2026-11-29T10:00:00+00:00')
		);

		self::assertSame(expected: 201, actual: $outcome->status);
		self::assertSame(expected: ['applicationId' => 'application-uuid-1', 'state' => 'submitted'], actual: $outcome->body);
		self::assertSame(expected: [self::ORG], actual: $this->actedFor);
		self::assertSame(
			expected: [
				'applicantGivenName' => 'Noor',
				'applicantFamilyName' => 'Bakker',
				'priorSchool' => 'De Wilgenboom',
				'applicantBirthDate' => '2014-03-14',
				'admissionsRoundId' => self::ROUND,
				'programmeId' => 'programme-uuid-vig',
				'applicantSubjectRef' => 'portal-subject-42',
				'submittedAuthLevel' => 'substantial',
				'submittedAt' => '2026-11-29T10:00:00+00:00',
				'lifecycle' => 'draft',
				'tenant_id' => 'tenant-1',
			],
			actual: $this->saved[0]
		);
	}//end testAnApplicantAppliesToTheOpenRound()

	/**
	 * Scenario "The round has closed": a named closed round is refused before anything is stored.
	 *
	 * @return void
	 */
	public function testAClosedRoundIsRefusedWithItsMessage(): void {
		$this->namedRoundIs(round: self::round(lifecycle: 'closed'));
		$this->objects->expects(self::never())->method('saveObject');

		$outcome = $this->service()->submit(claims: self::claims(), body: (self::form() + ['admissionsRoundId' => self::ROUND]));

		self::assertSame(expected: 409, actual: $outcome->status);
		self::assertSame(expected: 'closed', actual: $outcome->body['error']);
		self::assertSame(expected: ApplicationRoundOpenGuard::DENIAL, actual: $outcome->body['message']);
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

		$outcome = $this->service()->submit(claims: self::claims(), body: self::form());

		self::assertSame(expected: [409, 'closed'], actual: [$outcome->status, $outcome->body['error']]);
	}//end testAGuardRefusalRemovesTheDraft()

	/**
	 * Any other refusal of the submit also removes the draft, with a general message.
	 *
	 * @return void
	 */
	public function testAnotherSubmitFailureRemovesTheDraftToo(): void {
		$this->openRoundsAre(rounds: [self::round(lifecycle: 'open')]);
		$this->transitions->method('transitionAsSystem')->willThrowException(new RuntimeException('Permission denied'));
		$this->objects->expects(self::once())->method('deleteObject');

		$outcome = $this->service()->submit(claims: self::claims(), body: self::form());

		self::assertSame(expected: [409, 'not-submitted'], actual: [$outcome->status, $outcome->body['error']]);
	}//end testAnotherSubmitFailureRemovesTheDraftToo()

	/**
	 * Another school's open round is not offered, and a named one reads as not found.
	 *
	 * @return void
	 */
	public function testAnotherSchoolsRoundIsNotAppliedTo(): void {
		$this->openRoundsAre(rounds: [self::round(lifecycle: 'open', organisation: 'org-uuid-other')]);
		$this->namedRoundIs(round: self::round(lifecycle: 'open', organisation: 'org-uuid-other'));
		$this->objects->expects(self::never())->method('saveObject');

		$none = $this->service()->submit(claims: self::claims(), body: self::form());
		$named = $this->service()->submit(claims: self::claims(), body: (self::form() + ['admissionsRoundId' => self::ROUND]));

		self::assertSame(expected: [409, 'no-round'], actual: [$none->status, $none->body['error']]);
		self::assertSame(expected: [404, 'not-found'], actual: [$named->status, $named->body['error']]);
	}//end testAnotherSchoolsRoundIsNotAppliedTo()

	/**
	 * Two open rounds and none named: the applicant is asked to choose.
	 *
	 * @return void
	 */
	public function testTwoOpenRoundsAskForAChoice(): void {
		$this->openRoundsAre(rounds: [self::round(lifecycle: 'open'), self::round(lifecycle: 'open', uuid: 'round-uuid-2')]);
		$this->objects->expects(self::never())->method('saveObject');

		$outcome = $this->service()->submit(claims: self::claims(), body: self::form());

		self::assertSame(expected: [422, 'choose-round'], actual: [$outcome->status, $outcome->body['error']]);
	}//end testTwoOpenRoundsAskForAChoice()

	/**
	 * Missing names, an impossible date or a date in the future are refused field by field.
	 *
	 * @return void
	 */
	public function testMissingOrMalformedFieldsAreNamed(): void {
		$this->objects->expects(self::never())->method('saveObject');

		$outcome = $this->service()->submit(
			claims: self::claims(),
			body: ['applicantGivenName' => 'Noor', 'applicantFamilyName' => '  ', 'applicantBirthDate' => '31-02-2014']
		);
		$future = $this->service()->submit(claims: self::claims(), body: (['applicantBirthDate' => '2099-01-01'] + self::form()));

		self::assertSame(expected: 422, actual: $outcome->status);
		self::assertSame(expected: ['applicantFamilyName', 'applicantBirthDate'], actual: $outcome->body['fields']);
		self::assertSame(expected: ['applicantBirthDate'], actual: $future->body['fields']);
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

		$unknown = $this->service()->submit(claims: self::claims(organisation: 'elsewhere'), body: self::form());
		$bare = $this->service()->submit(claims: self::claims(), body: self::form());

		self::assertSame(expected: 404, actual: $unknown->status);
		self::assertSame(expected: [409, 'no-programme'], actual: [$bare->status, $bare->body['error']]);
	}//end testAnUnknownPortalOrARoundWithoutProgrammeStoresNothing()

	/**
	 * A field longer than its limit, a birth date that is no text, or one written in no known way are named.
	 *
	 * @return void
	 */
	public function testOverlongFieldsAndUnreadableBirthDatesAreNamed(): void {
		$this->objects->expects(self::never())->method('saveObject');

		$long = $this->service()->submit(
			claims: self::claims(),
			body: (['priorSchool' => str_repeat('x', 201), 'applicantBirthDate' => 20140314] + self::form())
		);
		$words = $this->service()->submit(claims: self::claims(), body: (['applicantBirthDate' => 'March 14th 2014'] + self::form()));

		self::assertSame(expected: 422, actual: $long->status);
		self::assertSame(expected: ['priorSchool', 'applicantBirthDate'], actual: $long->body['fields']);
		self::assertSame(expected: ['applicantBirthDate'], actual: $words->body['fields']);
	}//end testOverlongFieldsAndUnreadableBirthDatesAreNamed()
}//end class
