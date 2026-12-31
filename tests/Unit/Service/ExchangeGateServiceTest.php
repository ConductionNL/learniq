<?php

/**
 * Tests for ExchangeGateService: the five conditions of learniq's exchange gate
 * and what may leave.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/data-exchange/spec.md#requirement-the-gate-enforces-partner-approval-teldatum-confirmation-and-flag-handling
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\DataExchangePayloadBuilder;
use OCA\Learniq\Service\DataExchangeTransformer;
use OCA\Learniq\Service\ExchangeDisclosure;
use OCA\Learniq\Service\ExchangeGateService;
use OCA\Learniq\Service\ExchangeImportInput;
use OCA\Learniq\Service\RodPersonalNumberResolver;
use OCA\Learniq\Service\RodSchoolAdviceComposer;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * The gate over an in-memory store; the records come from the real builder.
 */
#[CoversClass(\OCA\Learniq\Service\ExchangeGateService::class)]
#[UsesClass(\OCA\Learniq\Service\DataExchangePayloadBuilder::class)]
#[UsesClass(\OCA\Learniq\Service\DataExchangeTransformer::class)]
#[UsesClass(\OCA\Learniq\Service\ExchangeDisclosure::class)]
#[UsesClass(\OCA\Learniq\Service\ExchangeImportInput::class)]
#[UsesClass(\OCA\Learniq\Service\ImportFileRows::class)]
#[UsesClass(\OCA\Learniq\Service\RodPersonalNumberResolver::class)]
#[UsesClass(\OCA\Learniq\Service\RodSchoolAdviceComposer::class)]
class ExchangeGateServiceTest extends TestCase {

	/**
	 * Rows by register/schema.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Every findAll config.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $reads = [];

	/**
	 * The gate under test.
	 *
	 * @var ExchangeGateService
	 */
	private ExchangeGateService $gate;

	/**
	 * Every log call of the gate and the resolver.
	 *
	 * @var CapturingLogger
	 */
	private CapturingLogger $logger;

	/**
	 * Schemas whose findAll throws.
	 *
	 * @var array<int, string>
	 */
	private array $unreadable = [];

	/**
	 * Whether find() answers null instead of throwing for an absent row.
	 *
	 * @var bool
	 */
	private bool $findNull = false;

	/**
	 * Every id find() was asked for.
	 *
	 * @var array<int, mixed>
	 */
	private array $finds = [];

	/**
	 * Build the gate.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = [], ...$rest): array {
				$this->reads[] = $config;
				$filters = $config['filters'] ?? [];
				if (in_array((string)($filters['schema'] ?? ''), $this->unreadable, true) === true) {
					throw new \RuntimeException(($filters['schema'] ?? '') . ' offline');
				}

				$key = ($filters['register'] ?? '') . '/' . ($filters['schema'] ?? '');
				$out = [];
				foreach (($this->rows[$key] ?? []) as $row) {
					$keep = true;
					foreach ($filters as $field => $value) {
						if (in_array($field, ['register', 'schema', 'tenant_id'], true) === false && ($row[$field] ?? null) !== $value) {
							$keep = false;
						}
					}

					if ($keep === true) {
						$out[] = OrEntityFactory::make($row, (string)($filters['schema'] ?? ''));
					}
				}

				return $out;
			}
		);
		$objects->method('find')->willReturnCallback(
			function ($id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true, ...$rest): ?ObjectEntity {
				$this->finds[] = $id;
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				foreach (($this->rows[$register . '/' . $schema] ?? []) as $row) {
					if (($row['id'] ?? '') === $id) {
						return OrEntityFactory::make($row, (string)$schema);
					}
				}

				if ($this->findNull === true) {
					return null;
				}

				throw new \RuntimeException('not found');
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$this->logger = new CapturingLogger();
		$disclosure = new ExchangeDisclosure();
		$resolver = new RodPersonalNumberResolver($objects, $this->logger);
		$builder = new DataExchangePayloadBuilder(
			$objects,
			new DataExchangeTransformer($objects),
			$disclosure,
			$resolver,
			new RodSchoolAdviceComposer($objects, $resolver)
		);
		$csv = $this->createMock(File::class);
		$csv->method('getName')->willReturn('cito-m5.csv');
		$csv->method('getSize')->willReturn(64);
		$csv->method('getContent')->willReturn("learnerId,instrument,moment\npupil-1,rekenen,M5\npupil-2,spelling,M5\n");
		$folder = $this->createMock(Folder::class);
		$folder->method('getFirstNodeById')->willReturnCallback(static fn (int $id): ?File => ($id === 42 ? $csv : null));
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);
		$this->gate = new ExchangeGateService($objects, $builder, $disclosure, new ExchangeImportInput($root, $l10n), $l10n, $this->logger);
	}//end setUp()

	/**
	 * An integriq job row for the gate to read its mapping from.
	 *
	 * @param string      $jobId   The job's uuid.
	 * @param string|null $mapping The mapping slug.
	 *
	 * @return void
	 */
	private function job(string $jobId, ?string $mapping): void {
		$this->rows['integriq/job'][] = ['id' => $jobId, 'ownerApp' => 'learniq', 'exchangeMapping' => $mapping];
	}//end job()

	/**
	 * Two complete learner profiles.
	 *
	 * @return void
	 */
	private function learners(): void {
		$this->rows['learniq/learner-profile'] = [
			['id' => 'lp-1', 'ncUserId' => 'pupil-1', 'eckId' => 'eck-1', 'givenName' => 'Sanne', 'familyName' => 'Bakker', 'birthDate' => '2014-03-02', 'schoolId' => '00AA', 'bsnEncrypted' => 'SECRET', 'email' => 'x@y', 'personalNumber' => '111222333', 'personalNumberType' => 'bsn'],
			['id' => 'lp-2', 'ncUserId' => 'pupil-2', 'eckId' => 'eck-2', 'givenName' => 'Daan', 'familyName' => 'de Vries', 'birthDate' => '2014-05-20', 'schoolId' => '00AA', 'personalNumber' => '101234564', 'personalNumberType' => 'onderwijsnummer'],
		];
	}//end learners()

	/**
	 * A ROD export hands over the five fields plus the personal number, never the legacy BSN field or email.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#requirement-what-may-leave-is-decided-by-learniq-per-mapping
	 * @spec openspec/specs/data-exchange/spec.md#scenario-a-rod-export-sends-the-bsn-and-keeps-the-eck-id
	 */
	public function testARodExportHandsOverFiveFields(): void {
		$this->learners();
		$this->job('job-1', 'learniq-bron-rod-export-learner');

		$decision = $this->gate->evaluate('job-1', 'bron-rod', 'export', 'user/admin', ['schema' => 'learner-profile']);

		$this->assertSame('allow', $decision['decision']);
		$this->assertCount(2, $decision['records']);
		$this->assertSame('lp-1', $decision['records'][0]['recordId']);
		$this->assertSame('learner-profile', $decision['records'][0]['sourceKind']);
		$this->assertSame(
			['eckId', 'givenName', 'familyName', 'birthDate', 'schoolId', 'persoonsgebondenNummer', 'persoonsgebondenNummerType'],
			array_keys($decision['records'][0]['data'])
		);
		$this->assertSame('eck-1', $decision['records'][0]['data']['eckId'], 'The ECK iD stays for publisher chains.');
		$this->assertSame('111222333', $decision['records'][0]['data']['persoonsgebondenNummer']);
		$this->assertSame('burgerservicenummer', $decision['records'][0]['data']['persoonsgebondenNummerType']);
		$this->assertSame('101234564', $decision['records'][1]['data']['persoonsgebondenNummer']);
		$this->assertSame('onderwijsnummer', $decision['records'][1]['data']['persoonsgebondenNummerType']);
		$this->assertStringNotContainsString('SECRET', (string)json_encode($decision['records']));
		$this->assertStringNotContainsString('111222333', $this->logger->dump(), 'The number is never logged.');
	}//end testARodExportHandsOverFiveFields()

	/**
	 * A statutory export without a mapping is refused before any record is read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#requirement-what-may-leave-is-decided-by-learniq-per-mapping
	 * @spec   openspec/specs/data-exchange/spec.md#scenario-a-statutory-export-without-a-mapping
	 */
	public function testAStatutoryExportWithoutAMapping(): void {
		$this->learners();
		$this->job('job-2', null);

		$decision = $this->gate->evaluate('job-2', 'bron-rod', 'export', 'school-advies/sa-1', ['schema' => 'learner-profile']);

		$this->assertSame('disclosure-undefined', $decision['code']);
		foreach ($this->reads as $read) {
			$this->assertNotSame('learner-profile', $read['filters']['schema'] ?? '', 'No pupil record may be read.');
		}
	}//end testAStatutoryExportWithoutAMapping()

	/**
	 * A record that misses its birth date refuses the job, naming field and record.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#requirement-what-may-leave-is-decided-by-learniq-per-mapping
	 * @spec   openspec/specs/data-exchange/spec.md#scenario-a-record-misses-its-birth-date
	 */
	public function testARecordMissesItsBirthDate(): void {
		$this->learners();
		$this->rows['learniq/learner-profile'][1]['birthDate'] = null;
		$this->job('job-1', 'learniq-bron-rod-export-learner');

		$decision = $this->gate->evaluate('job-1', 'bron-rod', 'export', 'user/admin', ['schema' => 'learner-profile']);

		$this->assertSame('statutory-incomplete', $decision['code']);
		$this->assertStringContainsString('birthDate', $decision['reason']);
		$this->assertStringContainsString('learner-profile/lp-2', $decision['reason']);
		$this->assertStringNotContainsString('Daan', $decision['reason'], 'A refusal names no values.');
	}//end testARecordMissesItsBirthDate()

	/**
	 * An SWV file waits for a parent, and a rejected one stays refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#requirement-the-gate-refuses-an-oso-or-swv-file-until-a-parent-approved-it
	 * @spec   openspec/specs/data-exchange/spec.md#scenario-no-parent-approved-yet
	 */
	public function testAnSwvFileWaitsForAParent(): void {
		$this->assertSame('parent-review-pending', $this->gate->evaluate('job-3', 'swv', 'export', 'support-request/sr-1', [])['code']);

		$this->rows['learniq/dossier-review'] = [['id' => 'dr-1', 'exchangeJobId' => 'job-3', 'status' => 'rejected']];
		$this->assertSame('parent-review-rejected', $this->gate->evaluate('job-3', 'swv', 'export', 'support-request/sr-1', [])['code']);
	}//end testAnSwvFileWaitsForAParent()

	/**
	 * Once a parent approved the review, the SWV file is no longer held at the parent condition and the gate moves to its next one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#scenario-a-parent-approves
	 */
	public function testAnApprovedReviewLetsAnSwvFileThrough(): void {
		$this->rows['learniq/dossier-review'] = [['id' => 'dr-1', 'exchangeJobId' => 'job-3', 'status' => 'pending']];
		$this->assertSame('parent-review-pending', $this->gate->evaluate('job-3', 'swv', 'export', 'support-request/sr-1', [])['code']);

		$this->rows['learniq/dossier-review'][0]['status'] = 'approved';
		$decision = $this->gate->evaluate('job-3', 'swv', 'export', 'support-request/sr-1', []);

		$this->assertNotContains($decision['code'], ['parent-review-pending', 'parent-review-rejected'], 'An approved review is no longer what holds the file.');
		$this->assertSame('disclosure-undefined', $decision['code'], 'The gate goes on to its next condition.');
	}//end testAnApprovedReviewLetsAnSwvFileThrough()

	/**
	 * A partner link awaiting approval blocks its target; a target without one is free.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#scenario-a-job-for-a-partner-gated-target-cannot-run-before-approval
	 * @spec openspec/specs/data-exchange/spec.md#scenario-approval-unblocks-the-run-transition
	 * @spec   openspec/specs/data-exchange/spec.md#scenario-a-partner-link-awaits-approval
	 */
	public function testAPartnerLinkAwaitsApproval(): void {
		$this->rows['learniq/dossier-review'] = [['id' => 'dr-1', 'exchangeJobId' => 'job-4', 'status' => 'approved']];
		$this->rows['learniq/exchange-partner-approval'] = [['id' => 'pa-1', 'target' => 'swv', 'status' => 'pending']];
		$this->job('job-4', 'learniq-swv-export-zorgvraag');

		$this->assertSame('partner-approval-missing', $this->gate->evaluate('job-4', 'swv', 'export', 'support-request/sr-1', [])['code']);

		$this->rows['learniq/exchange-partner-approval'][] = ['id' => 'pa-2', 'target' => 'swv', 'status' => 'approved'];
		$this->assertSame('allow', $this->gate->evaluate('job-4', 'swv', 'export', 'support-request/sr-1', ['schema' => 'support-request'])['decision']);
	}//end testAPartnerLinkAwaitsApproval()

	/**
	 * A job that names a teldatum waits for its confirmed count.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#scenario-a-rod-job-requiring-a-teldatum-check-cannot-run-before-confirmation
	 * @spec openspec/specs/data-exchange/spec.md#scenario-confirmation-unblocks-the-run-transition
	 * @spec   openspec/specs/data-exchange/spec.md#scenario-the-teldatum-is-not-confirmed
	 */
	public function testTheTeldatumIsNotConfirmed(): void {
		$this->learners();
		$this->job('job-5', 'learniq-bron-rod-export-learner');
		$scope = ['schema' => 'learner-profile', 'teldatumDate' => '2026-10-01'];

		$this->assertSame('teldatum-unconfirmed', $this->gate->evaluate('job-5', 'bron-rod', 'export', 'user/admin', $scope)['code']);

		$this->rows['learniq/teldatum-check'] = [['id' => 'tc-1', 'teldatumDate' => '2026-10-01', 'target' => 'bron-rod', 'status' => 'confirmed']];
		$this->assertSame('allow', $this->gate->evaluate('job-5', 'bron-rod', 'export', 'user/admin', $scope)['decision']);
	}//end testTheTeldatumIsNotConfirmed()

	/**
	 * A leerplicht report waits until a person took up the flag.
	 *
	 * @return void
	 * @spec   openspec/specs/data-exchange/spec.md#scenario-nobody-took-up-the-flag
	 */
	public function testNobodyTookUpTheFlag(): void {
		$this->rows['learniq/attendance-flag'] = [['id' => 'flag-1', 'lifecycle' => 'open', 'learnerId' => 'pupil-1', 'windowStart' => '2026-09-01', 'windowEnd' => '2026-09-28', 'metricValue' => 17, 'breachingRecordIds' => [], 'interventions' => []]];
		$this->job('job-6', 'learniq-leerplicht-export-melding');
		$scope = ['schema' => 'attendance-flag', 'recordIds' => ['flag-1']];

		$this->assertSame('flag-not-in-handling', $this->gate->evaluate('job-6', 'leerplicht', 'export', 'attendance-flag/flag-1', $scope)['code']);

		$this->rows['learniq/attendance-flag'][0]['lifecycle'] = 'in-handling';
		$decision = $this->gate->evaluate('job-6', 'leerplicht', 'export', 'attendance-flag/flag-1', $scope);
		$this->assertSame('allow', $decision['decision']);
		$this->assertArrayHasKey('breachingRecords', $decision['records'][0]['data'], 'The leerplicht file is composed as before.');
		$this->assertArrayHasKey('interventions', $decision['records'][0]['data']);
	}//end testNobodyTookUpTheFlag()

	/**
	 * An LVS results import hands over the rows of the file its scope names.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#requirement-the-gate-hands-the-rows-of-an-import-jobs-file-to-integriq
	 * @spec openspec/specs/data-exchange/spec.md#scenario-an-lvs-results-file-is-handed-over-row-by-row
	 */
	public function testAnLvsImportHandsOverTheRowsOfItsFile(): void {
		$this->rows['integriq/job'][] = ['id' => 'job-7', 'ownerApp' => 'learniq', 'requestedBy' => 'teacher'];

		$decision = $this->gate->evaluate('job-7', 'lvs-results', 'import', 'user/teacher', ['fileId' => 42]);

		$this->assertSame('allow', $decision['decision']);
		$this->assertSame(['42:1', '42:2'], array_column($decision['records'], 'recordId'));
		$this->assertSame(['learnerId' => 'pupil-1', 'instrument' => 'rekenen', 'moment' => 'M5'], $decision['records'][0]['data']);
		foreach ($this->logger->records as $record) {
			$this->assertStringNotContainsString('pupil-1', $record['message'], 'No row is ever logged.');
		}
	}//end testAnLvsImportHandsOverTheRowsOfItsFile()

	/**
	 * An import job without a file, or one its requester cannot open, is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#requirement-the-gate-hands-the-rows-of-an-import-jobs-file-to-integriq
	 * @spec openspec/specs/data-exchange/spec.md#scenario-a-job-without-a-file-is-refused
	 */
	public function testAnImportWithoutAFileIsRefused(): void {
		$this->rows['integriq/job'][] = ['id' => 'job-8', 'ownerApp' => 'learniq', 'requestedBy' => 'teacher'];

		$missing = $this->gate->evaluate('job-8', 'migration-import', 'import', 'user/teacher', []);
		$unreadable = $this->gate->evaluate('job-8', 'oso', 'import', 'user/teacher', ['fileId' => 77]);
		$unknownJob = $this->gate->evaluate('job-unknown', 'oso', 'import', 'user/teacher', ['fileId' => 42]);

		$this->assertSame(['refuse', 'import-input-missing'], [$missing['decision'], $missing['code']]);
		$this->assertNotSame('', $missing['reason']);
		$this->assertSame(['refuse', 'import-input-unreadable'], [$unreadable['decision'], $unreadable['code']]);
		$this->assertSame('import-input-unreadable', $unknownJob['code'], 'A job whose requester cannot be read reads no file.');
	}//end testAnImportWithoutAFileIsRefused()

	/**
	 * An import target learniq does not land still passes without records.
	 *
	 * @return void
	 */
	public function testAnotherImportTargetPassesWithoutRecords(): void {
		$decision = $this->gate->evaluate('job-9', 'timetable-import', 'import', 'user/admin', []);

		$this->assertSame(['allow', []], [$decision['decision'], $decision['records']]);
	}//end testAnotherImportTargetPassesWithoutRecords()

	/**
	 * A profile without a valid number refuses the job, naming the field, never the value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#scenario-a-profile-without-a-valid-number
	 */
	public function testAProfileWithoutAValidNumber(): void {
		$this->learners();
		$this->rows['learniq/learner-profile'][1]['personalNumber'] = '101234565';
		$this->job('job-1', 'learniq-bron-rod-export-learner');

		$decision = $this->gate->evaluate('job-1', 'bron-rod', 'export', 'user/admin', ['schema' => 'learner-profile']);

		$this->assertSame('statutory-incomplete', $decision['code']);
		$this->assertStringContainsString('persoonsgebondenNummer', $decision['reason']);
		$this->assertStringContainsString('learner-profile/lp-2', $decision['reason']);
		$this->assertStringNotContainsString('101234565', $decision['reason']);
		$this->assertSame([], $decision['records']);
	}//end testAProfileWithoutAValidNumber()

	/**
	 * A vestiging, a school and a learner for a school advice.
	 *
	 * @return void
	 */
	private function schoolAdvice(): void {
		$this->learners();
		$this->rows['learniq/school'] = [['id' => 'school-1', 'brin' => '02VG', 'onderwijsaanbiedercode' => '100A200']];
		$this->rows['learniq/vestiging'] = [['id' => 'ves-1', 'schoolId' => 'school-1', 'vestigingscode' => '02VG00', 'onderwijslocatiecode' => '300X400']];
		$this->rows['learniq/school-advies'] = [[
			'id' => '0a1b2c3d-4e5f-4061-8a7b-9c0d1e2f3a4b',
			'learnerId' => 'pupil-1',
			'academicYear' => '2025-2026',
			'vestigingId' => 'ves-1',
			'voorlopigAdviesLevel' => 'vmbo-kb',
			'voorlopigAdviesDate' => '2026-01-20',
			'doorstroomtoetsResultLevel' => 'havo',
			'doorstroomtoetsResultDate' => '2026-02-15',
			'definitiefAdviesLevel' => 'vmbo-gt',
			'definitiefAdviesDate' => '2026-03-20',
			'heroverwegingMotivation' => 'PRIVATE MOTIVATION',
			'lifecycle' => 'verzonden-naar-rod',
		]];
		$this->job('job-sa', 'learniq-bron-rod-export-schooladvies');
	}//end schoolAdvice()

	/**
	 * A definitief school advice goes with DUO's AanleverenAdviesVO field set and nothing else.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#scenario-a-definitief-advice-is-sent
	 */
	public function testASchoolAdviceGoesWithDuosFieldSet(): void {
		$this->schoolAdvice();
		$scope = ['schema' => 'school-advies', 'recordIds' => ['0a1b2c3d-4e5f-4061-8a7b-9c0d1e2f3a4b'], 'berichtsoort' => 'schooladvies'];

		$decision = $this->gate->evaluate('job-sa', 'bron-rod', 'export', 'school-advies/0a1b2c3d-4e5f-4061-8a7b-9c0d1e2f3a4b', $scope);

		$this->assertSame('allow', $decision['decision'], $decision['reason']);
		$this->assertCount(1, $decision['records']);
		$this->assertSame(
			[
				'persoonsgebondenNummer' => '111222333',
				'persoonsgebondenNummerType' => 'burgerservicenummer',
				'adviesvolgnummer' => '0a1b2c3d4e5f40618a7b',
				'onderwijsaanbieder' => '100A200',
				'onderwijslocatie' => '300X400',
				'vestigingscode' => '02VG00',
				'adviesjaar' => '2026',
				'advies1' => 'VMBO_KB',
				'advies1Datum' => '2026-01-20',
				'advies2' => 'VMBO_GL/TL',
				'advies2Datum' => '2026-03-20',
			],
			$decision['records'][0]['data']
		);
		$this->assertStringNotContainsString('PRIVATE MOTIVATION', (string)json_encode($decision['records']));
		$this->assertStringNotContainsString('111222333', $this->logger->dump());
	}//end testASchoolAdviceGoesWithDuosFieldSet()

	/**
	 * Without a vestiging in a tenant with two, the job is refused naming vestigingscode.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-exchange/spec.md#scenario-the-advice-has-no-vestiging-and-the-tenant-has-several
	 */
	public function testAnAdviceWithoutAVestigingInATenantWithTwo(): void {
		$this->schoolAdvice();
		$this->rows['learniq/school-advies'][0]['vestigingId'] = null;
		$this->rows['learniq/vestiging'][] = ['id' => 'ves-2', 'schoolId' => 'school-1', 'vestigingscode' => '02VG01', 'onderwijslocatiecode' => '300X401'];

		$decision = $this->gate->evaluate('job-sa', 'bron-rod', 'export', 'school-advies/x', ['schema' => 'school-advies']);

		$this->assertSame('statutory-incomplete', $decision['code']);
		$this->assertStringContainsString('vestigingscode', $decision['reason']);

		array_pop($this->rows['learniq/vestiging']);
		$decision = $this->gate->evaluate('job-sa', 'bron-rod', 'export', 'school-advies/x', ['schema' => 'school-advies']);
		$this->assertSame('allow', $decision['decision'], 'A tenant with one vestiging uses it.');
		$this->assertSame('02VG00', $decision['records'][0]['data']['vestigingscode']);
	}//end testAnAdviceWithoutAVestigingInATenantWithTwo()
	/**
	 * The refusal code of job-7's leerplicht export.
	 *
	 * @param string               $ownerRef The owner reference.
	 * @param array<string, mixed> $scope    The scope.
	 *
	 * @return string
	 */
	private function codeOf(string $ownerRef, array $scope): string {
		return $this->gate->evaluate(jobId: 'job-7', target: 'leerplicht', direction: 'export', ownerRef: $ownerRef, scope: $scope)['code'];
	}//end codeOf()

	/**
	 * A leerplicht report whose flag cannot be found is refused, however it is missing:
	 * no reference, a read that throws, or a read that answers nothing.
	 *
	 * @return void
	 */
	public function testAFlagThatCannotBeFoundRefusesTheReport(): void {
		$this->job(jobId: 'job-7', mapping: 'learniq-leerplicht-export-melding');
		$scope = ['schema' => 'attendance-flag'];

		$this->assertSame(expected: 'flag-not-in-handling', actual: $this->codeOf(ownerRef: '', scope: $scope));
		$this->assertNotContains(needle: '', haystack: $this->finds, message: 'An empty reference is never looked up.');
		$this->assertSame(expected: 'flag-not-in-handling', actual: $this->codeOf(ownerRef: 'attendance-flag/gone', scope: $scope));
		$this->findNull = true;
		$this->assertSame(expected: 'flag-not-in-handling', actual: $this->codeOf(ownerRef: 'attendance-flag/gone', scope: $scope));
	}//end testAFlagThatCannotBeFoundRefusesTheReport()

	/**
	 * Records that cannot be composed refuse the job with the reason, and are logged.
	 *
	 * @return void
	 */
	public function testRecordsThatCannotBeReadRefuseTheJob(): void {
		$this->job(jobId: 'job-8', mapping: 'learniq-bron-rod-export-learner');
		$this->unreadable = ['learner-profile'];

		$scope    = ['schema' => 'learner-profile'];
		$decision = $this->gate->evaluate(jobId: 'job-8', target: 'bron-rod', direction: 'export', ownerRef: 'user/admin', scope: $scope);

		$this->assertSame(expected: 'refuse', actual: $decision['decision']);
		$this->assertSame(expected: 'records-unavailable', actual: $decision['code']);
		$this->assertSame(expected: 'learner-profile offline', actual: $decision['reason']);
		$this->assertStringContainsString(
			needle: '[ExchangeGateService] could not compose the records of job job-8: learner-profile offline',
			haystack: $this->logger->dump()
		);
	}//end testRecordsThatCannotBeReadRefuseTheJob()

	/**
	 * An unreadable review store reads as "no review": an OSO file still waits, and the failure is logged.
	 *
	 * @return void
	 */
	public function testAnUnreadableReviewKeepsTheFileWaiting(): void {
		$this->job(jobId: 'job-9', mapping: null);
		$this->unreadable = ['dossier-review'];

		$scope    = ['schema' => 'learner-profile'];
		$decision = $this->gate->evaluate(jobId: 'job-9', target: 'oso', direction: 'export', ownerRef: 'user/admin', scope: $scope);

		$this->assertSame(expected: 'refuse', actual: $decision['decision']);
		$this->assertStringContainsString(
			needle: '[ExchangeGateService] dossier-review could not be read: dossier-review offline',
			haystack: $this->logger->dump()
		);
	}//end testAnUnreadableReviewKeepsTheFileWaiting()
}//end class
