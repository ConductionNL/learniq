<?php

/**
 * Learniq CredentialReissueService unit tests.
 *
 * @category Tests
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
 * @spec openspec/specs/certification/spec.md#requirement-a-reissue-keeps-who-and-when-and-records-why
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Kernel\Contracts\CertificatePdfDelegationServiceInterface;
use OCA\Learniq\Service\CredentialRebuild;
use OCA\Learniq\Service\CredentialReissueService;
use OCA\Learniq\Service\CredentialSigningService;
use OCA\Learniq\Service\EuropassIssuer;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A run over a register-faithful store; signing and the Europass form are
 * doubles, the transition is recorded with the data it writes.
 */
#[CoversClass(\OCA\Learniq\Service\CredentialReissueService::class)]
#[CoversClass(\OCA\Learniq\Service\CredentialRebuild::class)]
#[UsesClass(\OCA\Learniq\Service\CredentialReissueRun::class)]
#[UsesClass(\OCA\Learniq\Service\ReissueDecision::class)]
#[UsesClass(\OCA\Learniq\Service\CredentialPage::class)]
#[UsesClass(\OCA\Learniq\Service\CredentialSigningService::class)]
#[UsesClass(\OCA\Learniq\Service\CredentialOrigin::class)]
class CredentialReissueServiceTest extends TestCase {

	/**
	 * The in-memory register.
	 *
	 * @var RegisterFaithfulStore
	 */
	private RegisterFaithfulStore $store;

	/**
	 * Transitions fired: id, action, data and who ran them.
	 *
	 * @var array<int, array{id: string, action: string, data: array<string, mixed>, as: string}>
	 */
	private array $fired = [];

	/**
	 * Who the current call runs as.
	 *
	 * @var string
	 */
	private string $as = '';

	/**
	 * App config values written.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * Every findAll() call: its config and its two flags.
	 *
	 * @var list<array<int, mixed>>
	 */
	private array $queries = [];

	/**
	 * The course under test, as data; null when the register holds none.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $course = null;

	/**
	 * What the PDF render answers: `rendered` with a new document, or `failed`.
	 *
	 * @var string
	 */
	private string $pdfOutcome = 'rendered';

	/**
	 * The renders asked for, as [credential id, template slug].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $renders = [];

	/**
	 * Credential ids the signer cannot sign (it answers null).
	 *
	 * @var array<int, string>
	 */
	private array $unsignable = [];

	/**
	 * Whether reading the course throws.
	 *
	 * @var boolean
	 */
	private bool $courseThrows = false;

	/**
	 * What app config holds, by key, for getValueString().
	 *
	 * @var array<string, string>
	 */
	private array $held = [];

	/**
	 * Warnings logged: message and context.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * Contexts of the errors logged.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $errors = [];

	/**
	 * The service; credential ids in `$failing` make the transition throw.
	 *
	 * @param array<int, string> $failing Credential ids whose transition fails.
	 *
	 * @return CredentialReissueService
	 */
	private function service(array $failing = []): CredentialReissueService {
		$this->store = new RegisterFaithfulStore();
		$base = ['courseId' => 'c-bhv', 'learnerId' => 'l-1', 'kind' => 'certificate', 'issuedAt' => '2025-01-10T10:00:00+00:00', 'expiresAt' => '2027-01-10T10:00:00+00:00', 'tenant_id' => 't1', 'signature' => 'old', 'issuedBy' => 'Oude naam'];
		$this->store->rows['credential'] = [
			['id' => 'cr-1', 'lifecycle' => 'issued'] + $base,
			['id' => 'cr-2', 'lifecycle' => 'issued', 'walletOfferStatus' => 'claimed', 'reissueCount' => 1] + $base,
			['id' => 'cr-3', 'lifecycle' => 'revoked'] + $base,
			['id' => 'cr-4', 'lifecycle' => 'expired'] + $base,
			['id' => 'cr-5', 'lifecycle' => 'issued', 'reissueRunId' => 'run-1'] + $base,
		];
		$this->store->rows['school'] = [['id' => 's-1', 'name' => 'Opleider BV', 'tenant_id' => 't1']];

		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->queries[] = [$config, $_rbac, $_multitenancy];
				return $this->store->findAll($config, $_rbac, $_multitenancy);
			}
		);
		$objects->method('runAs')->willReturnCallback(
			function (IUser $user, callable $operation): mixed {
				$this->as = $user->getUID();
				try {
					return $operation();
				} finally {
					$this->as = '';
				}
			}
		);

		$transitions = $this->createMock(TransitionEngine::class);
		$transitions->method('transition')->willReturnCallback(
			function (string $objectId, string $action, array $data = []) use ($failing): ObjectEntity {
				if (in_array($objectId, $failing, true) === true) {
					throw new RuntimeException('database gone');
				}

				$this->fired[] = ['id' => $objectId, 'action' => $action, 'data' => $data, 'as' => $this->as];
				return new ObjectEntity();
			}
		);

		$signer = $this->createMock(CredentialSigningService::class);
		$signer->method('sign')->willReturnCallback(
			function (array $credential): ?array {
				if (in_array($credential['id'], $this->unsignable, true) === true) {
					return null;
				}

				$signed = ['openbadges3Payload' => ['issuer' => ['name' => $credential['issuedBy']]], 'signature' => 'new', 'issuerDid' => 'did:web:new'];

				return $credential + $signed + ['verificationUrl' => 'https://x/verify'];
			}
		);
		$europass = $this->createMock(EuropassIssuer::class);
		$europass->method('withEuropass')->willReturnCallback(static fn (array $credential): array => $credential + ['edciPayload' => ['id' => 'urn:uuid:' . $credential['id']]]);

		$objects->method('find')->willReturnCallback(
			function (mixed $id): ?ObjectEntity {
				if ($this->courseThrows === true) {
					throw new RuntimeException('register down');
				}

				if ($this->course === null || $id !== 'c-bhv') {
					return null;
				}

				return OrEntityFactory::make($this->course, 'course');
			}
		);

		$certificatePdf = $this->createMock(CertificatePdfDelegationServiceInterface::class);
		$certificatePdf->method('render')->willReturnCallback(
			function (array $credential, array $course): array {
				$slug = (string)$course['certificateTemplateSlug'];
				$this->renders[] = [(string)$credential['id'], $slug];
				if ($this->pdfOutcome === 'failed') {
					// As the real service does: status and reason, the stored document left as it was.
					return ['pdfRenderStatus' => 'failed', 'pdfRenderError' => 'filinq render error: down'] + $credential;
				}

				return ['pdfDocumentRef' => 'doc-' . $slug . '-' . $credential['id'], 'pdfRenderStatus' => 'rendered', 'pdfRenderError' => null] + $credential;
			}
		);

		$config = $this->createMock(IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->held[$app . '/' . $key] ?? $default
		);

		$logger = $this->createMock(type: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message, array $context = []): void {
			$this->warnings[] = [$message, $context];
		});
		$logger->method('error')->willReturnCallback(function (string $message, array $context = []): void {
			$this->errors[] = $context;
		});

		return new CredentialReissueService(
			objects: $objects,
			transitions: $transitions,
			rebuild: new CredentialRebuild(objects: $objects, signer: $signer, europass: $europass, logger: $logger, certificatePdf: $certificatePdf),
			config: $config,
			logger: $logger
		);
	}//end service()

	/**
	 * The HR officer.
	 *
	 * @return IUser
	 */
	private function hr(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('hr.jansen');

		return $user;
	}//end hr()

	/**
	 * The preview counts issued, revoked and expired credentials.
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-a-compliance-officer-reissues-after-the-wording-changed
	 */
	public function testThePreviewCountsWhatIsTouchedAndLeft(): void {
		self::assertSame(['issued' => 3, 'revoked' => 1, 'expired' => 1], $this->service()->preview(courseId: 'c-bhv'));
	}//end testThePreviewCountsWhatIsTouchedAndLeft()

	/**
	 * Only issued credentials outside this run are reissued, as the HR
	 * officer, with fresh signatures and the history, and nothing of the
	 * identity or dates in the written data.
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-the-certificates-history-shows-the-reissue
	 */
	public function testAReissueKeepsWhoAndWhenAndRecordsWhy(): void {
		$totals = $this->service()->run(courseId: 'c-bhv', runId: 'run-1', reason: 'Nieuwe tekst', actor: $this->hr());

		self::assertSame(['processed' => 2, 'skipped' => 3, 'failed' => 0], $totals);
		self::assertSame(['cr-1', 'cr-2'], array_column($this->fired, 'id'));
		foreach ($this->fired as $fired) {
			self::assertSame('reissue', $fired['action']);
			self::assertSame('hr.jansen', $fired['as']);
			self::assertSame(['new', 'Opleider BV', 'Nieuwe tekst', 'hr.jansen', 'run-1'], [$fired['data']['signature'], $fired['data']['issuedBy'], $fired['data']['reissueReason'], $fired['data']['reissuedBy'], $fired['data']['reissueRunId']]);
			self::assertSame([], array_intersect(array_keys($fired['data']), ['id', 'learnerId', 'courseId', 'issuedAt', 'expiresAt', 'kind']));
			self::assertSame([], array_diff(array_keys($fired['data']), CredentialReissueService::REISSUE_INPUTS));
		}

		self::assertSame([1, 2], array_map(static fn (array $f): int => $f['data']['reissueCount'], $this->fired));
		self::assertArrayHasKey('reissue_run_run-1', $this->config);
	}//end testAReissueKeepsWhoAndWhenAndRecordsWhy()

	/**
	 * A claimed wallet offer is cleared with a note; others are left alone.
	 *
	 * @return void
	 */
	public function testAWalletOfferIsClearedWithANote(): void {
		$this->service()->run(courseId: 'c-bhv', runId: 'run-2', reason: 'r', actor: $this->hr());
		$byId = array_column($this->fired, 'data', 'id');

		self::assertArrayHasKey('walletOfferStatus', $byId['cr-2']);
		self::assertNull($byId['cr-2']['walletOfferStatus']);
		self::assertStringContainsString('previous', str_replace('from before', 'previous', $byId['cr-2']['walletOfferNote']));
		self::assertArrayNotHasKey('walletOfferStatus', $byId['cr-1']);
	}//end testAWalletOfferIsClearedWithANote()

	/**
	 * A migrated certificate is left as it is, counted as skipped, not failed
	 * (credentials-migrate-with-validity task 2.3).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-a-migrated-certificate-keeps-its-dates-and-is-not-signed-as-learniqs-own
	 */
	public function testAMigratedCertificateIsSkipped(): void {
		$service = $this->service();
		$this->store->rows['credential'][] = ['id' => 'cr-6', 'lifecycle' => 'issued', 'courseId' => 'c-bhv', 'learnerId' => 'l-2', 'kind' => 'certificate', 'issuedAt' => '2023-01-10T10:00:00+00:00', 'tenant_id' => 't1', 'source' => 'migrated', 'legacyNumber' => 'OLD-6'];

		$totals = $service->run(courseId: 'c-bhv', runId: 'run-m', reason: 'r', actor: $this->hr());

		self::assertSame(['processed' => 3, 'skipped' => 3, 'failed' => 0], $totals);
		self::assertSame(['cr-1', 'cr-2', 'cr-5'], array_column($this->fired, 'id'));
	}//end testAMigratedCertificateIsSkipped()

	/**
	 * One failure is counted and the run goes on.
	 *
	 * @return void
	 */
	public function testOneFailureDoesNotStopTheRun(): void {
		$totals = $this->service(failing: ['cr-1'])->run(courseId: 'c-bhv', runId: 'run-3', reason: 'r', actor: $this->hr());

		self::assertSame(['processed' => 2, 'skipped' => 2, 'failed' => 1], $totals);
		self::assertSame(['cr-2', 'cr-5'], array_column($this->fired, 'id'));
	}//end testOneFailureDoesNotStopTheRun()
	/**
	 * The transition data is exactly the freshly signed fields and the
	 * history, in this order, and the run's totals are stored.
	 *
	 * @return void
	 */
	public function testTheReissueDataIsExactlyTheSignedFieldsAndTheHistory(): void {
		$totals = $this->service()->run(courseId: 'c-bhv', runId: 'run-9', reason: 'Nieuwe tekst', actor: $this->hr());
		$byId = array_column($this->fired, 'data', 'id');

		$at = $byId['cr-1']['reissuedAt'];
		self::assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $at);
		self::assertSame(
			[
				'openbadges3Payload' => ['issuer' => ['name' => 'Opleider BV']],
				'signature' => 'new',
				'issuerDid' => 'did:web:new',
				'verificationUrl' => 'https://x/verify',
				'issuedBy' => 'Opleider BV',
				'edciPayload' => ['id' => 'urn:uuid:cr-1'],
				'reissuedAt' => $at,
				'reissueCount' => 1,
				'reissueReason' => 'Nieuwe tekst',
				'reissuedBy' => 'hr.jansen',
				'reissueRunId' => 'run-9',
			],
			$byId['cr-1']
		);

		$wallet = $byId['cr-2'];
		self::assertSame(2, $wallet['reissueCount']);
		self::assertSame(
			['walletOfferStatus', 'walletOfferNote'],
			array_slice(array_keys($wallet), -2)
		);
		self::assertSame(
			'The wallet holds the version from before the reissue of ' . substr($wallet['reissuedAt'], 0, 10) . '. Offer the new version again.',
			$wallet['walletOfferNote']
		);

		self::assertSame(['processed' => 3, 'skipped' => 2, 'failed' => 0], $totals);
		$stored = json_decode($this->config[array_key_first($this->config)], true);
		self::assertSame(['processed' => 3, 'skipped' => 2, 'failed' => 0, 'courseId' => 'c-bhv'], array_slice($stored, 0, 4, true));
		self::assertArrayHasKey('finishedAt', $stored);
	}//end testTheReissueDataIsExactlyTheSignedFieldsAndTheHistory()
	/**
	 * The credential pages read: the preview reads one page of 10000 from
	 * the start, the run reads pages of the batch size, both across tenants
	 * and without RBAC.
	 *
	 * @return void
	 */
	public function testTheCredentialPagesReadAsRecorded(): void {
		$service = $this->service();
		$this->queries = [];
		$service->preview(courseId: 'c-bhv');
		$preview = $this->queries;
		$this->queries = [];
		$service->run(courseId: 'c-bhv', runId: 'run-2', reason: 'Nieuwe naam', actor: $this->hr());
		$credentialPages = array_values(array_filter($this->queries, static fn (array $query): bool => ($query[0]['filters']['schema'] ?? '') === 'credential' && isset($query[0]['offset']) === true));

		$page = static fn (int $offset, int $limit): array => [
			['filters' => ['register' => 'learniq', 'schema' => 'credential', 'courseId' => 'c-bhv'], 'limit' => $limit, 'offset' => $offset],
			false,
			false,
		];
		self::assertSame([$page(0, 10000)], $preview);
		self::assertSame([$page(0, CredentialReissueService::BATCH)], $credentialPages);
	}//end testTheCredentialPagesReadAsRecorded()

	/**
	 * A course on a new template renders every reissued certificate again on
	 * it, and the new document replaces the old one (credentials-certificate-pdf).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#requirement-reissuing-renders-the-pdf-again
	 * @spec   openspec/specs/certification/spec.md#scenario-a-new-template-after-a-rebrand
	 */
	public function testAReissueRendersThePdfAgainOnTheCurrentTemplate(): void {
		$service = $this->service();
		$this->course = ['id' => 'c-bhv', 'name' => 'BHV', 'certificateTemplateSlug' => 'vca-basis-2027'];
		foreach ($this->store->rows['credential'] as $index => $row) {
			$this->store->rows['credential'][$index] = $row + ['pdfDocumentRef' => 'doc-vca-basis-' . $row['id'], 'pdfRenderStatus' => 'rendered'];
		}

		$service->run(courseId: 'c-bhv', runId: 'run-7', reason: 'Huisstijl', actor: $this->hr());
		$byId = array_column($this->fired, 'data', 'id');

		self::assertSame([['cr-1', 'vca-basis-2027'], ['cr-2', 'vca-basis-2027'], ['cr-5', 'vca-basis-2027']], $this->renders);
		self::assertSame('doc-vca-basis-2027-cr-1', $byId['cr-1']['pdfDocumentRef']);
		self::assertSame('rendered', $byId['cr-1']['pdfRenderStatus']);
		self::assertNull($byId['cr-1']['pdfRenderError']);
		self::assertSame('doc-vca-basis-2027-cr-2', $byId['cr-2']['pdfDocumentRef']);
		self::assertSame(['pdfDocumentRef', 'pdfRenderStatus', 'pdfRenderError'], array_slice(array_keys($byId['cr-1']), -3));
		self::assertSame([], array_diff(array_keys($byId['cr-2']), CredentialReissueService::REISSUE_INPUTS));
	}//end testAReissueRendersThePdfAgainOnTheCurrentTemplate()

	/**
	 * A failed render does not stop the reissue: it is recorded, and the old
	 * document is no longer offered as the current one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/specs/certification/spec.md#requirement-issuing-a-certificate-renders-its-pdf-fail-soft
	 */
	public function testAFailedRenderIsRecordedAndTheReissueGoesOn(): void {
		$service = $this->service();
		$this->course = ['id' => 'c-bhv', 'certificateTemplateSlug' => 'vca-basis-2027'];
		$this->pdfOutcome = 'failed';
		$this->store->rows['credential'][0] += ['pdfDocumentRef' => 'doc-old', 'pdfRenderStatus' => 'rendered'];

		$totals = $service->run(courseId: 'c-bhv', runId: 'run-8', reason: 'r', actor: $this->hr());
		$byId = array_column($this->fired, 'data', 'id');

		self::assertSame(['processed' => 3, 'skipped' => 2, 'failed' => 0], $totals);
		self::assertNull($byId['cr-1']['pdfDocumentRef']);
		self::assertSame('failed', $byId['cr-1']['pdfRenderStatus']);
		self::assertSame('filinq render error: down', $byId['cr-1']['pdfRenderError']);
		self::assertSame('new', $byId['cr-1']['signature']);
	}//end testAFailedRenderIsRecordedAndTheReissueGoesOn()

	/**
	 * A course without a template asks for no PDF and leaves the stored PDF fields out of the data.
	 *
	 * @return void
	 */
	public function testACourseWithoutATemplateRendersNothing(): void {
		$service = $this->service();
		$this->course = ['id' => 'c-bhv', 'certificateTemplateSlug' => '  '];

		$service->run(courseId: 'c-bhv', runId: 'run-6', reason: 'r', actor: $this->hr());

		self::assertSame([], $this->renders);
		self::assertCount(3, $this->fired);
		foreach ($this->fired as $fired) {
			self::assertArrayNotHasKey('pdfRenderStatus', $fired['data']);
		}
	}//end testACourseWithoutATemplateRendersNothing()
	/**
	 * A stored run summary is answered as an array; none, or one that is
	 * not JSON, as null.
	 *
	 * @return void
	 */
	public function testTheSummaryOfARunIsReadFromAppConfig(): void {
		$service = $this->service();
		$this->held['learniq/reissue_run_run-1'] = '{"processed":2,"courseId":"c-bhv"}';
		$this->held['learniq/reissue_run_run-2'] = 'not json';

		self::assertSame(expected: ['processed' => 2, 'courseId' => 'c-bhv'], actual: $service->summary(runId: 'run-1'));
		self::assertNull(actual: $service->summary(runId: 'run-2'));
		self::assertNull(actual: $service->summary(runId: 'run-unknown'));
	}//end testTheSummaryOfARunIsReadFromAppConfig()

	/**
	 * A credential the signer cannot sign is counted as failed, nothing is
	 * fired for it, and the run goes on.
	 *
	 * @return void
	 */
	public function testACredentialThatCannotBeSignedFails(): void {
		$service = $this->service();
		$this->unsignable = ['cr-2'];

		$totals = $service->run(courseId: 'c-bhv', runId: 'run-s', reason: 'r', actor: $this->hr());

		self::assertSame(expected: ['processed' => 2, 'skipped' => 2, 'failed' => 1], actual: $totals);
		self::assertSame(expected: ['cr-1', 'cr-5'], actual: array_column($this->fired, 'id'));
		self::assertSame(expected: [['id' => 'cr-2', 'run' => 'run-s', 'msg' => 'the credential could not be signed']], actual: $this->errors);
	}//end testACredentialThatCannotBeSignedFails()

	/**
	 * A course that cannot be read is logged, and the reissue goes on
	 * without a PDF render.
	 *
	 * @return void
	 */
	public function testACourseThatCannotBeReadIsLoggedAndNothingIsRendered(): void {
		$service = $this->service();
		$this->courseThrows = true;

		$totals = $service->run(courseId: 'c-bhv', runId: 'run-c', reason: 'r', actor: $this->hr());

		self::assertSame(expected: ['processed' => 3, 'skipped' => 2, 'failed' => 0], actual: $totals);
		self::assertSame(expected: [], actual: $this->renders);
		self::assertCount(expectedCount: 1, haystack: $this->warnings);
		self::assertStringContainsString(needle: 'could not be read for the PDF render', haystack: $this->warnings[0][0]);
		self::assertSame(expected: ['id' => 'c-bhv', 'msg' => 'register down'], actual: $this->warnings[0][1]);
		foreach ($this->fired as $fired) {
			self::assertArrayNotHasKey(key: 'pdfRenderStatus', array: $fired['data']);
		}
	}//end testACourseThatCannotBeReadIsLoggedAndNothingIsRendered()

	/**
	 * Without a School for the tenant, or one without a name, the stored
	 * issuer name is kept.
	 *
	 * @return void
	 */
	public function testWithoutANamedSchoolTheStoredIssuerIsKept(): void {
		$service = $this->service();
		$this->store->rows['school'] = [];
		$service->run(courseId: 'c-bhv', runId: 'run-n1', reason: 'r', actor: $this->hr());
		self::assertSame(expected: ['Oude naam', 'Oude naam', 'Oude naam'], actual: array_column(array_column($this->fired, 'data'), 'issuedBy'));

		$this->fired = [];
		$this->store->rows['school'] = [['id' => 's-1', 'name' => '', 'tenant_id' => 't1']];
		$service->run(courseId: 'c-bhv', runId: 'run-n2', reason: 'r', actor: $this->hr());
		self::assertSame(expected: ['Oude naam', 'Oude naam', 'Oude naam'], actual: array_column(array_column($this->fired, 'data'), 'issuedBy'));
	}//end testWithoutANamedSchoolTheStoredIssuerIsKept()
}//end class
