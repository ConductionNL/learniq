<?php

/**
 * Learniq catalogue sign-up unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Catalogue
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-from-the-catalogue
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Catalogue;

use OCA\Learniq\Service\Catalogue\CatalogueReader;
use OCA\Learniq\Service\Catalogue\CatalogueSignUpService;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\Programme\ProgrammeRequirements;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\Learniq\Tests\Support\RegisterSchemaPayloads;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The real reader and sign-up service over a register-faithful store; the
 * prerequisite listener is played by a create that throws its veto.
 */
class CatalogueSignUpServiceTest extends TestCase {
	use RegisterSchemaPayloads;

	/**
	 * The in-memory register.
	 *
	 * @var RegisterFaithfulStore
	 */
	private RegisterFaithfulStore $store;

	/**
	 * Course ids whose create the prerequisite check refuses.
	 *
	 * @var array<int, string>
	 */
	private array $vetoed = [];

	/**
	 * Users every write ran as.
	 *
	 * @var array<int, string>
	 */
	private array $ranAs = [];

	/**
	 * A failure every new write throws instead of the prerequisite veto.
	 *
	 * @var \Throwable|null
	 */
	private ?\Throwable $failure = null;

	/**
	 * What runAs() answers instead of running the operation, or null to run it.
	 *
	 * @var mixed
	 */
	private mixed $runAsAnswer = null;

	/**
	 * The service over a store with courses, a programme and a profile.
	 *
	 * @return CatalogueSignUpService
	 */
	private function service(): CatalogueSignUpService {
		$this->store = new RegisterFaithfulStore();
		$this->store->rows['course'] = [
			['id' => 'c-excel', 'name' => 'Excel voor gevorderden', 'lifecycle' => 'published', 'selfEnrolment' => 'open', 'author' => 'Go1', 'tenant_id' => 't1'],
			['id' => 'c-lead', 'name' => 'Leidinggeven aan hybride teams', 'lifecycle' => 'published', 'selfEnrolment' => 'on-request', 'tenant_id' => 't1'],
			['id' => 'c-closed', 'name' => 'Gesloten', 'lifecycle' => 'published', 'selfEnrolment' => 'closed'],
			['id' => 'c-draft', 'name' => 'Concept', 'lifecycle' => 'draft', 'selfEnrolment' => 'open'],
			['id' => 'c-pm2', 'name' => 'Projectmanagement 2', 'lifecycle' => 'published'],
		];
		$this->store->rows['programme'] = [
			['id' => 'p-pm', 'name' => 'Basis projectmanagement', 'lifecycle' => 'published', 'selfEnrolment' => 'open', 'courseIds' => ['c-excel', 'c-lead', 'c-pm2'], 'tenant_id' => 't1'],
		];
		$this->store->rows['learner-profile'] = [['id' => 'lp-1', 'ncUserId' => 'p.ganpat', 'managerId' => 'm.visser']];

		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->store->findAll($config, $_rbac, $_multitenancy)
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): ObjectEntity {
				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				if ($this->failure !== null && $uuid === null) {
					throw $this->failure;
				}

				if (in_array(($object['courseId'] ?? ''), $this->vetoed, true) === true && $uuid === null) {
					throw new class('stopped') extends RuntimeException {
						/**
						 * The listener's errors.
						 *
						 * @return array<string, string>
						 */
						public function getErrors(): array {
							return ['message' => 'Complete the prerequisite course "Excel basis" first.'];
						}//end getErrors()
					};
				}

				return $this->store->save((string)$schema, $object, $uuid);
			}
		);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				foreach (($this->store->rows[(string)$schema] ?? []) as $row) {
					if ($row['id'] === $id) {
						return OrEntityFactory::make($row, (string)$schema);
					}
				}

				throw new DoesNotExistException('gone');
			}
		);
		$objects->method('runAs')->willReturnCallback(
			function (IUser $user, callable $operation): mixed {
				$this->ranAs[] = $user->getUID();
				if ($this->runAsAnswer !== null) {
					return $this->runAsAnswer;
				}

				return $operation();
			}
		);

		return new CatalogueSignUpService(objects: $objects, reader: new CatalogueReader(objects: $objects), requirements: new ProgrammeRequirements());
	}//end service()

	/**
	 * The learner p.ganpat.
	 *
	 * @return PortalLearner
	 */
	private function learner(): PortalLearner {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('p.ganpat');

		return new PortalLearner(profileRef: 'lp-1', ncUserId: 'p.ganpat', tenantId: 't1', user: $user);
	}//end learner()

	/**
	 * The enrolments stored.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function enrolments(): array {
		return ($this->store->rows['enrolment'] ?? []);
	}//end enrolments()

	/**
	 * An open course: one active self enrolment for the caller, created in
	 * that state, with the manager copied, written as the learner.
	 *
	 * @return void
	 */
	public function testAnOpenCourseEnrolsTheCallerActive(): void {
		$outcome = $this->service()->signUpCourse(learner: $this->learner(), courseId: 'c-excel');

		self::assertSame(200, $outcome->status);
		$enrolment = $this->enrolments()[0];
		self::assertSame(['p.ganpat', 'lp-1', 'c-excel', 'self', 'active', 'm.visser', false], [$enrolment['learnerId'], $enrolment['learnerRef'], $enrolment['courseId'], $enrolment['source'], $enrolment['lifecycle'], $enrolment['managerId'], $enrolment['mandatory']]);
		self::assertSame(['p.ganpat'], $this->ranAs);
	}//end testAnOpenCourseEnrolsTheCallerActive()

	/**
	 * The whole enrolment row a course and a programme sign-up write, but the
	 * request time: tenant, programme, part default and manager included.
	 *
	 * @return void
	 */
	public function testTheSignUpsWriteTheWholeEnrolmentRow(): void {
		$service = $this->service();
		$service->signUpCourse(learner: $this->learner(), courseId: 'c-lead');
		$service->signUpProgramme(learner: $this->learner(), programmeId: 'p-pm');

		$rows = array_map(
			static function (array $row): array {
				self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T/', (string)$row['requestedAt']);
				unset($row['requestedAt']);
				return $row;
			},
			$this->enrolments()
		);
		$expected = '[{"learnerId":"p.ganpat","learnerRef":"lp-1","courseId":"c-lead","source":"self","mandatory":false,"managerId":"m.visser","lifecycle":"pending","tenant_id":"t1","id":"new-1"},{"learnerId":"p.ganpat","learnerRef":"lp-1","courseId":"c-excel","programmeId":"p-pm","source":"self","mandatory":false,"managerId":"m.visser","lifecycle":"active","tenant_id":"t1","id":"new-2"},{"learnerId":"p.ganpat","learnerRef":"lp-1","courseId":"c-pm2","programmeId":"p-pm","source":"self","mandatory":false,"managerId":"m.visser","lifecycle":"active","tenant_id":"t1","id":"new-3"}]';
		// The fields are compared by name; their order in the row is not a contract.
		self::assertEquals(json_decode($expected, true), $rows);
	}//end testTheSignUpsWriteTheWholeEnrolmentRow()

	/**
	 * The enrolment takes the course's tenant, and the learner's only when the
	 * course names none.
	 *
	 * @return void
	 */
	public function testTheEnrolmentTakesTheCoursesTenantElseTheLearners(): void {
		$service = $this->service();
		$this->store->rows['course'][] = ['id' => 'c-other', 'name' => 'Elders', 'lifecycle' => 'published', 'selfEnrolment' => 'open', 'tenant_id' => 't2'];
		$this->store->rows['course'][] = ['id' => 'c-none', 'name' => 'Nergens', 'lifecycle' => 'published', 'selfEnrolment' => 'open'];

		$service->signUpCourse(learner: $this->learner(), courseId: 'c-other');
		$service->signUpCourse(learner: $this->learner(), courseId: 'c-none');

		self::assertSame(['c-other' => 't2', 'c-none' => 't1'], array_column($this->enrolments(), 'tenant_id', 'courseId'));
	}//end testTheEnrolmentTakesTheCoursesTenantElseTheLearners()

	/**
	 * A course on request waits pending; a second sign-up is refused.
	 *
	 * @return void
	 */
	public function testACourseOnRequestIsPendingAndOnlyOnce(): void {
		$service = $this->service();
		self::assertSame('pending', $service->signUpCourse(learner: $this->learner(), courseId: 'c-lead')->body['lifecycle']);
		self::assertSame('already-signed-up', $service->signUpCourse(learner: $this->learner(), courseId: 'c-lead')->reason);
		self::assertCount(1, $this->enrolments());
	}//end testACourseOnRequestIsPendingAndOnlyOnce()

	/**
	 * A closed, unpublished or unknown course is refused without a write.
	 *
	 * @return void
	 */
	public function testClosedAndUnpublishedCoursesAreRefused(): void {
		$service = $this->service();
		self::assertSame('closed', $service->signUpCourse(learner: $this->learner(), courseId: 'c-closed')->reason);
		self::assertSame('not-found', $service->signUpCourse(learner: $this->learner(), courseId: 'c-draft')->reason);
		self::assertSame('not-found', $service->signUpCourse(learner: $this->learner(), courseId: 'nope')->reason);
		self::assertSame([], $this->enrolments());
	}//end testClosedAndUnpublishedCoursesAreRefused()

	/**
	 * The prerequisite veto comes back in the listener's words, nothing stored.
	 *
	 * @return void
	 */
	public function testPrerequisiteVetoIsReturned(): void {
		$service = $this->service();
		$this->vetoed = ['c-excel'];
		$outcome = $service->signUpCourse(learner: $this->learner(), courseId: 'c-excel');

		self::assertSame(422, $outcome->status);
		self::assertStringContainsString('Excel basis', $outcome->body['message']);
		self::assertSame([], $this->enrolments());
	}//end testPrerequisiteVetoIsReturned()

	/**
	 * A programme makes one enrolment per course the learner is not on, each
	 * naming the programme; a vetoed course is reported, the rest created.
	 *
	 * @return void
	 */
	public function testAProgrammeEnrolsEveryCourseNamingTheProgramme(): void {
		$service = $this->service();
		$service->signUpCourse(learner: $this->learner(), courseId: 'c-excel');
		$this->vetoed = ['c-pm2'];

		$outcome = $service->signUpProgramme(learner: $this->learner(), programmeId: 'p-pm');

		self::assertSame(['c-lead'], array_column($outcome->body['created'], 'courseId'));
		self::assertSame('c-pm2', $outcome->body['refused'][0]['courseId']);
		$fromProgramme = array_values(array_filter($this->enrolments(), static fn (array $e): bool => ($e['programmeId'] ?? null) === 'p-pm'));
		self::assertCount(1, $fromProgramme);
		self::assertSame('active', $fromProgramme[0]['lifecycle']);
	}//end testAProgrammeEnrolsEveryCourseNamingTheProgramme()

	/**
	 * Each course of the programme once, skipping empty ids and courses the
	 * learner already holds live; the rest are created (a course the catalogue
	 * does not hold included) or refused in order, a refusal naming its course
	 * and message.
	 *
	 * @return void
	 */
	public function testAProgrammeEnrolsEachPendingCourseOnceInOrder(): void {
		$service = $this->service();
		$service->signUpCourse(learner: $this->learner(), courseId: 'c-lead');
		$this->store->rows['programme'][0]['courseIds'] = ['c-missing', 'c-excel', '', 'c-lead', 'c-excel', 'c-pm2'];
		$this->vetoed = ['c-pm2'];
		$writes = count($this->store->saves);

		$outcome = $service->signUpProgramme(learner: $this->learner(), programmeId: 'p-pm');

		self::assertSame(200, $outcome->status);
		self::assertSame(['c-missing', 'c-excel'], array_column($outcome->body['created'], 'courseId'));
		self::assertSame(['c-pm2'], array_column($outcome->body['refused'], 'courseId'));
		self::assertSame(['courseId', 'message'], array_keys($outcome->body['refused'][0]));
		self::assertNotSame('', $outcome->body['refused'][0]['message']);
		self::assertSame(2, (count($this->store->saves) - $writes));
		self::assertSame(['p-pm', 'p-pm'], array_column(array_column(array_slice($this->store->saves, $writes), 'object'), 'programmeId'));
	}//end testAProgrammeEnrolsEachPendingCourseOnceInOrder()

	/**
	 * A programme whose author marked parts mandatory: each course enrolment
	 * takes its part's default, and a programme without marks keeps every
	 * enrolment optional as before.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/enrolment-programme-mandatory-per-person/specs/programme-mandatory-parts/spec.md#scenario-an-author-marks-a-part-optional
	 * @spec   openspec/specs/programme-mandatory-parts/spec.md#scenario-an-author-marks-a-part-optional
	 */
	public function testAProgrammeSignUpTakesEachPartsDefault(): void {
		$service = $this->service();
		$this->store->rows['programme'][0]['mandatoryCourseIds'] = ['c-excel', 'c-pm2'];

		$service->signUpProgramme(learner: $this->learner(), programmeId: 'p-pm');

		$mandatory = array_column($this->enrolments(), 'mandatory', 'courseId');
		self::assertSame(['c-excel' => true, 'c-lead' => false, 'c-pm2' => true], $mandatory);
		foreach ($this->store->saves as $save) {
			// The fixture ids are short names; the register wants uuids there.
			$payload = array_merge($save['object'], array_fill_keys(array_intersect(['courseId', 'programmeId', 'learnerRef', 'tenant_id'], array_keys($save['object'])), '00000000-0000-4000-8000-00000000000a'));
			self::assertNull(self::schemaError(slug: 'enrolment', payload: $payload), 'the written enrolment fits the Enrolment schema');
		}

		$this->store->rows['enrolment'] = [];
		unset($this->store->rows['programme'][0]['mandatoryCourseIds']);
		$service->signUpProgramme(learner: $this->learner(), programmeId: 'p-pm');
		self::assertSame(['c-excel' => false, 'c-lead' => false, 'c-pm2' => false], array_column($this->enrolments(), 'mandatory', 'courseId'));
	}//end testAProgrammeSignUpTakesEachPartsDefault()

	/**
	 * A learner withdraws their own self sign-up without progress; not one
	 * made by staff, one with progress, or someone else's.
	 *
	 * @return void
	 */
	public function testALearnerWithdrawsOnlyTheirOwnUntouchedSignUp(): void {
		$service = $this->service();
		$this->store->rows['enrolment'] = [
			['id' => 'e-self', 'learnerId' => 'p.ganpat', 'courseId' => 'c-excel', 'source' => 'self', 'lifecycle' => 'active', 'progressPercent' => 0],
			['id' => 'e-hr', 'learnerId' => 'p.ganpat', 'courseId' => 'c-lead', 'source' => 'hr', 'lifecycle' => 'active', 'progressPercent' => 0],
			['id' => 'e-busy', 'learnerId' => 'p.ganpat', 'courseId' => 'c-pm2', 'source' => 'self', 'lifecycle' => 'active', 'progressPercent' => 40],
			['id' => 'e-other', 'learnerId' => 'someone', 'courseId' => 'c-excel', 'source' => 'self', 'lifecycle' => 'active'],
		];

		self::assertSame('withdrawn', $service->withdraw(learner: $this->learner(), enrolmentId: 'e-self')->body['lifecycle']);
		self::assertSame('not-withdrawable', $service->withdraw(learner: $this->learner(), enrolmentId: 'e-hr')->reason);
		self::assertSame('not-withdrawable', $service->withdraw(learner: $this->learner(), enrolmentId: 'e-busy')->reason);
		self::assertSame('not-found', $service->withdraw(learner: $this->learner(), enrolmentId: 'e-other')->reason);

		$byId = array_column($this->enrolments(), null, 'id');
		self::assertSame('withdrawn', $byId['e-self']['lifecycle']);
		self::assertSame('active', $byId['e-hr']['lifecycle']);
	}//end testALearnerWithdrawsOnlyTheirOwnUntouchedSignUp()

	/**
	 * A programme withdraw ends every live enrolment of that programme, and
	 * leaves the others alone.
	 *
	 * @return void
	 */
	public function testAProgrammeWithdrawEndsEveryLiveEnrolmentOfIt(): void {
		$service = $this->service();
		$this->store->rows['enrolment'] = [
			['id' => 'e-1', 'learnerId' => 'p.ganpat', 'courseId' => 'c-excel', 'programmeId' => 'p-pm', 'source' => 'self', 'lifecycle' => 'active', 'progressPercent' => 0],
			['id' => 'e-2', 'learnerId' => 'p.ganpat', 'courseId' => 'c-lead', 'programmeId' => 'p-pm', 'source' => 'self', 'lifecycle' => 'pending', 'progressPercent' => 0],
			['id' => 'e-3', 'learnerId' => 'p.ganpat', 'courseId' => 'c-pm2', 'source' => 'self', 'lifecycle' => 'active', 'progressPercent' => 0],
		];

		$outcome = $service->withdrawProgramme(learner: $this->learner(), programmeId: 'p-pm');

		self::assertSame(200, $outcome->status);
		self::assertSame(['e-1', 'e-2'], $outcome->body['withdrawn']);
		$byId = array_column($this->enrolments(), null, 'id');
		self::assertSame('withdrawn', $byId['e-1']['lifecycle']);
		self::assertSame('withdrawn', $byId['e-2']['lifecycle']);
		self::assertSame('active', $byId['e-3']['lifecycle']);
		self::assertSame('not-found', $service->withdrawProgramme(learner: $this->learner(), programmeId: 'p-pm')->reason);
	}//end testAProgrammeWithdrawEndsEveryLiveEnrolmentOfIt()

	/**
	 * One enrolment with progress keeps the whole programme signed up.
	 *
	 * @return void
	 */
	public function testAProgrammeWithdrawChangesNothingWhenOneEnrolmentHasProgress(): void {
		$service = $this->service();
		$this->store->rows['enrolment'] = [
			['id' => 'e-1', 'learnerId' => 'p.ganpat', 'courseId' => 'c-excel', 'programmeId' => 'p-pm', 'source' => 'self', 'lifecycle' => 'active', 'progressPercent' => 0],
			['id' => 'e-2', 'learnerId' => 'p.ganpat', 'courseId' => 'c-lead', 'programmeId' => 'p-pm', 'source' => 'self', 'lifecycle' => 'active', 'progressPercent' => 30],
		];

		$outcome = $service->withdrawProgramme(learner: $this->learner(), programmeId: 'p-pm');

		self::assertSame('not-withdrawable', $outcome->reason);
		self::assertSame(['active', 'active'], array_column($this->enrolments(), 'lifecycle'));
	}//end testAProgrammeWithdrawChangesNothingWhenOneEnrolmentHasProgress()

	/**
	 * The catalogue shows only published open courses, with the provider and
	 * the learner's own enrolment, and filters on provider and search.
	 *
	 * @return void
	 */
	public function testTheCatalogueListsOpenPublishedEntriesWithTheProvider(): void {
		$this->service();
		$this->store->rows['enrolment'] = [['id' => 'e-1', 'learnerId' => 'p.ganpat', 'courseId' => 'c-lead', 'source' => 'self', 'lifecycle' => 'pending']];
		$reader = new CatalogueReader(objects: $this->createConfiguredStoreDouble());

		$all = $reader->entries(userId: 'p.ganpat');
		self::assertSame(['c-excel', 'c-lead'], array_column($all['courses'], 'id'));
		self::assertSame('Go1', $all['courses'][0]['provider']);
		self::assertSame('pending', $all['courses'][1]['enrolment']['lifecycle']);
		self::assertSame(['p-pm'], array_column($all['programmes'], 'id'));

		self::assertSame(['c-excel'], array_column($reader->entries(userId: 'p.ganpat', filters: ['author' => 'go1'])['courses'], 'id'));
		self::assertSame(['c-lead'], array_column($reader->entries(userId: 'p.ganpat', search: 'hybride')['courses'], 'id'));
	}//end testTheCatalogueListsOpenPublishedEntriesWithTheProvider()

	/**
	 * After a programme sign-up the programme card carries the enrolment, the
	 * way a course card does, so the catalogue stops offering Sign up.
	 *
	 * Reported live: the card said "Done." and still offered "Sign up",
	 * because programme cards never carried an `enrolment` at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-learner-signs-up-for-a-track
	 */
	public function testAProgrammeCardCarriesTheSignUpAfterSigningUp(): void {
		$service = $this->service();
		$reader  = new CatalogueReader(objects: $this->createConfiguredStoreDouble());
		self::assertNull($reader->entries(userId: 'p.ganpat')['programmes'][0]['enrolment']);

		$service->signUpProgramme(learner: $this->learner(), programmeId: 'p-pm');

		$card = $reader->entries(userId: 'p.ganpat')['programmes'][0];
		self::assertNotNull($card['enrolment']);
		// c-excel is open (active), c-lead on request: any active one makes the programme active.
		self::assertSame('active', $card['enrolment']['lifecycle']);
		self::assertSame('self', $card['enrolment']['source']);
		self::assertCount(3, $card['enrolment']['ids']);
		self::assertSame(0.0, $card['enrolment']['progressPercent']);
	}//end testAProgrammeCardCarriesTheSignUpAfterSigningUp()

	/**
	 * Only live enrolments naming the programme count; a withdrawn one or a
	 * course enrolment outside the programme leaves the card open, and a
	 * mixed or started set reports what blocks Withdraw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-learner-signs-up-for-a-track
	 */
	public function testAProgrammeCardCountsOnlyLiveEnrolmentsNamingIt(): void {
		$this->service();
		$reader = new CatalogueReader(objects: $this->createConfiguredStoreDouble());

		$this->store->rows['enrolment'] = [
			['id' => 'e-w', 'learnerId' => 'p.ganpat', 'courseId' => 'c-excel', 'programmeId' => 'p-pm', 'source' => 'self', 'lifecycle' => 'withdrawn'],
			['id' => 'e-solo', 'learnerId' => 'p.ganpat', 'courseId' => 'c-lead', 'source' => 'self', 'lifecycle' => 'active'],
		];
		self::assertNull($reader->entries(userId: 'p.ganpat')['programmes'][0]['enrolment']);

		$this->store->rows['enrolment'] = [
			['id' => 'e-a', 'learnerId' => 'p.ganpat', 'courseId' => 'c-excel', 'programmeId' => 'p-pm', 'source' => 'self', 'lifecycle' => 'pending'],
			['id' => 'e-b', 'learnerId' => 'p.ganpat', 'courseId' => 'c-lead', 'programmeId' => 'p-pm', 'source' => 'hr', 'lifecycle' => 'pending', 'progressPercent' => 40],
		];
		$enrolment = $reader->entries(userId: 'p.ganpat')['programmes'][0]['enrolment'];
		self::assertSame('pending', $enrolment['lifecycle']);
		self::assertSame('mixed', $enrolment['source']);
		self::assertSame(40.0, $enrolment['progressPercent']);
		self::assertSame(['e-a', 'e-b'], $enrolment['ids']);
	}//end testAProgrammeCardCountsOnlyLiveEnrolmentsNamingIt()

	/**
	 * An ObjectService double reading the current store.
	 *
	 * @return ObjectService
	 */
	private function createConfiguredStoreDouble(): ObjectService {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->store->findAll($config, $_rbac, $_multitenancy)
		);

		return $objects;
	}//end createConfiguredStoreDouble()

	/**
	 * A programme that does not exist is refused as not found, and nothing is
	 * written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-learner-signs-up-for-a-track
	 */
	public function testAnUnknownProgrammeIsNotFound(): void {
		$service = $this->service();

		$outcome = $service->signUpProgramme(learner: $this->learner(), programmeId: 'p-nope');

		self::assertSame(404, $outcome->status);
		self::assertSame('not-found', $outcome->reason);
		self::assertSame([], $this->enrolments());
	}//end testAnUnknownProgrammeIsNotFound()
	/**
	 * The guards: only the learner's own enrolment is theirs, and only a
	 * published, open course or programme takes sign-ups.
	 *
	 * @return void
	 */
	public function testTheGuardsAnswerOwnershipAndOpenness(): void {
		$service = $this->service();
		$this->store->rows['enrolment'] = [
			['id' => 'e-mine', 'learnerId' => 'p.ganpat', 'courseId' => 'c-excel'],
			['id' => 'e-theirs', 'learnerId' => 'someone', 'courseId' => 'c-excel'],
			['id' => 'e-anon', 'courseId' => 'c-excel'],
		];

		self::assertTrue($service->requireOwnEnrolment(learner: $this->learner(), enrolmentId: 'e-mine'));
		self::assertFalse($service->requireOwnEnrolment(learner: $this->learner(), enrolmentId: 'e-theirs'));
		self::assertFalse($service->requireOwnEnrolment(learner: $this->learner(), enrolmentId: 'e-anon'));
		self::assertFalse($service->requireOwnEnrolment(learner: $this->learner(), enrolmentId: 'e-gone'));
		self::assertFalse($service->requireOwnEnrolment(learner: $this->learner(), enrolmentId: ''));

		self::assertTrue($service->requireOpenForSignUp(schema: 'course', id: 'c-excel'));
		self::assertTrue($service->requireOpenForSignUp(schema: 'course', id: 'c-lead'));
		self::assertTrue($service->requireOpenForSignUp(schema: 'programme', id: 'p-pm'));
		self::assertFalse($service->requireOpenForSignUp(schema: 'course', id: 'c-closed'));
		self::assertFalse($service->requireOpenForSignUp(schema: 'course', id: 'c-pm2'));
		self::assertFalse($service->requireOpenForSignUp(schema: 'course', id: 'c-draft'));
		self::assertFalse($service->requireOpenForSignUp(schema: 'course', id: 'nope'));
	}//end testTheGuardsAnswerOwnershipAndOpenness()

	/**
	 * The catalogue endpoint answers 200 with the reader's entries for the
	 * caller, narrowed by the search.
	 *
	 * @return void
	 */
	public function testTheCatalogueAnswersTheCallersEntries(): void {
		$service = $this->service();

		$outcome = $service->catalogue(learner: $this->learner(), search: 'hybride');

		self::assertSame(200, $outcome->status);
		self::assertSame(['c-lead'], array_column($outcome->body['courses'], 'id'));
		self::assertNull($outcome->reason);
	}//end testTheCatalogueAnswersTheCallersEntries()

	/**
	 * A learner without a profile still signs up: no profile reference and no
	 * manager are written, and the learner's tenant is used.
	 *
	 * @return void
	 */
	public function testALearnerWithoutAProfileSignsUpWithoutManager(): void {
		$service = $this->service();
		$user    = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('p.ganpat');
		$learner = new PortalLearner(profileRef: '', ncUserId: 'p.ganpat', tenantId: 't9', user: $user);
		$this->store->rows['course'][] = ['id' => 'c-free', 'name' => 'Vrij', 'lifecycle' => 'published', 'selfEnrolment' => 'open'];

		self::assertSame(200, $service->signUpCourse(learner: $learner, courseId: 'c-free')->status);

		$enrolment = $this->enrolments()[0];
		self::assertArrayNotHasKey('learnerRef', $enrolment);
		self::assertArrayNotHasKey('managerId', $enrolment);
		self::assertSame('t9', $enrolment['tenant_id']);
	}//end testALearnerWithoutAProfileSignsUpWithoutManager()

	/**
	 * A write failure that is no prerequisite veto is not swallowed.
	 *
	 * @return void
	 */
	public function testAFailureThatIsNoVetoIsRethrown(): void {
		$service       = $this->service();
		$this->failure = new RuntimeException('database gone');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('database gone');

		$service->signUpCourse(learner: $this->learner(), courseId: 'c-excel');
	}//end testAFailureThatIsNoVetoIsRethrown()

	/**
	 * A failure carrying errors without a message string is not a veto either.
	 *
	 * @return void
	 */
	public function testErrorsWithoutAMessageAreRethrown(): void {
		$service       = $this->service();
		$this->failure = new class('no message') extends RuntimeException {
			/**
			 * The errors, without a message.
			 *
			 * @return array<string, int>
			 */
			public function getErrors(): array {
				return ['message' => 42];
			}//end getErrors()
		};

		try {
			$service->signUpCourse(learner: $this->learner(), courseId: 'c-excel');
			self::fail('The failure was swallowed.');
		} catch (RuntimeException $exception) {
			self::assertSame($this->failure, $exception);
		}

		self::assertSame([], $this->enrolments());
	}//end testErrorsWithoutAMessageAreRethrown()

	/**
	 * A write that answers no entity reports the sign-up without an enrolment id.
	 *
	 * @return void
	 */
	public function testAWriteWithoutAnEntityAnswersNoEnrolmentId(): void {
		$service           = $this->service();
		$this->runAsAnswer = ['id' => 'not-an-entity'];

		$outcome = $service->signUpCourse(learner: $this->learner(), courseId: 'c-excel');

		self::assertSame(200, $outcome->status);
		self::assertSame(['enrolmentId' => '', 'courseId' => 'c-excel', 'lifecycle' => 'active'], $outcome->body);
	}//end testAWriteWithoutAnEntityAnswersNoEnrolmentId()
}//end class
