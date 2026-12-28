<?php

/**
 * LearningRecordImportIntakeService: storing an uploaded learning record and
 * creating the import object that drives its parse.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portable-learning-record/spec.md#requirement-a-coordinator-can-upload-another-institution-s-record-as-evidence-during-application-intake
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CallerTenantResolver;
use OCA\Learniq\Service\LearningRecordImportIntakeService;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tenant resolution, the nc:files write, and the create-then-parse flow.
 */
#[CoversClass(\OCA\Learniq\Service\LearningRecordImportIntakeService::class)]
class LearningRecordImportIntakeServiceTest extends TestCase {

	/**
	 * The uploaded tmp file.
	 *
	 * @var string
	 */
	private string $tmpFile = '';

	/**
	 * The service logger.
	 *
	 * @var CapturingLogger
	 */
	private CapturingLogger $logger;

	/**
	 * Every saveObject call: [object, options].
	 *
	 * @var list<array{0: mixed, 1: ObjectSaveOptions}>
	 */
	private array $saves = [];

	/**
	 * Every transition call: [id, action].
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $transitions = [];

	/**
	 * Every find call: [id, options].
	 *
	 * @var list<array{0: int|string, 1: ObjectFindOptions|null}>
	 */
	private array $finds = [];

	/**
	 * Remove the tmp upload.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->tmpFile !== '' && is_file($this->tmpFile) === true) {
			unlink($this->tmpFile);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A service over the given collaborators.
	 *
	 * @param IRootFolder|null       $root       The root folder.
	 * @param ObjectEntity|null      $saved      What saveObject returns.
	 * @param ObjectEntity|null      $found      What find returns.
	 * @param \Throwable|null        $transition What the transition raises.
	 * @param CallerTenantResolver|null $tenants The tenant resolver.
	 *
	 * @return LearningRecordImportIntakeService
	 */
	private function service(
		?IRootFolder $root=null,
		?ObjectEntity $saved=null,
		?ObjectEntity $found=null,
		?\Throwable $transition=null,
		?CallerTenantResolver $tenants=null,
	): LearningRecordImportIntakeService {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(
			function (mixed $object, ObjectSaveOptions $options) use ($saved): ObjectEntity {
				$this->saves[] = [$object, $options];
				return ($saved ?? new ObjectEntity());
			}
		);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($found): ?ObjectEntity {
				$this->finds[] = [$id, $options];
				return $found;
			}
		);

		$engine = $this->createMock(originalClassName: TransitionEngine::class);
		$engine->method('transition')->willReturnCallback(
			function (string $objectId, string $action) use ($transition): ObjectEntity {
				$this->transitions[] = [$objectId, $action];
				if ($transition !== null) {
					throw $transition;
				}

				return new ObjectEntity();
			}
		);

		$this->logger = new CapturingLogger();

		return new LearningRecordImportIntakeService(
			objectService: $objects,
			transitionEngine: $engine,
			rootFolder: ($root ?? $this->createMock(originalClassName: IRootFolder::class)),
			tenants: ($tenants ?? $this->createMock(originalClassName: CallerTenantResolver::class)),
			logger: $this->logger
		);
	}//end service()

	/**
	 * A user folder that already holds `Learniq`, and records what is created.
	 *
	 * @param array<int,string> $created     Folder paths created, by reference.
	 * @param array<int,array>  $files       Files written [path, content], by reference.
	 * @param string            $expectedUid The uid the root folder must be asked for.
	 *
	 * @return IRootFolder
	 */
	private function root(array &$created, array &$files, string $expectedUid): IRootFolder {
		$existing = ['Learniq'];
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('get')->willReturnCallback(
			static function (string $path) use (&$existing, $folder): Folder {
				if (in_array($path, $existing, true) === false) {
					throw new NotFoundException($path);
				}

				return $folder;
			}
		);
		$folder->method('newFolder')->willReturnCallback(
			static function (string $path) use (&$existing, &$created, $folder): Folder {
				$existing[] = $path;
				$created[] = $path;
				return $folder;
			}
		);
		$folder->method('newFile')->willReturnCallback(
			function (string $path, mixed $content = null) use (&$files): \OCP\Files\File {
				$files[] = [$path, $content];
				return $this->createMock(originalClassName: \OCP\Files\File::class);
			}
		);

		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->expects($this->once())->method('getUserFolder')->with($expectedUid)->willReturn($folder);

		return $root;
	}//end root()

	/**
	 * The tenant is the resolver's answer for the user.
	 *
	 * @return void
	 */
	public function testTheTenantIsTheResolversAnswer(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$tenants = $this->createMock(originalClassName: CallerTenantResolver::class);
		$tenants->expects($this->once())->method('resolve')->with($user)->willReturn('tenant-a');

		self::assertSame(expected: 'tenant-a', actual: $this->service(tenants: $tenants)->resolveTenantId(user: $user));
	}//end testTheTenantIsTheResolversAnswer()

	/**
	 * The bytes land under Learniq/{tenant}/learning-record-imports, the
	 * missing folders are created one level at a time.
	 *
	 * @return void
	 */
	public function testTheUploadIsWrittenUnderTheTenantFolder(): void {
		$this->tmpFile = (string)tempnam(sys_get_temp_dir(), 'lri');
		file_put_contents($this->tmpFile, '{"learner":"x"}');
		$created = [];
		$files = [];

		$path = $this->service(root: $this->root(created: $created, files: $files, expectedUid: 'coord'))
			->storeUpload(tmpPath: $this->tmpFile, ownerUid: 'coord', tenantId: 'tenant-a');

		self::assertMatchesRegularExpression(pattern: '#^Learniq/tenant-a/learning-record-imports/[0-9a-f]{16}\.json$#', string: (string)$path);
		self::assertSame(expected: ['Learniq/tenant-a', 'Learniq/tenant-a/learning-record-imports'], actual: $created);
		self::assertSame(expected: [[$path, '{"learner":"x"}']], actual: $files);
	}//end testTheUploadIsWrittenUnderTheTenantFolder()

	/**
	 * Without a tenant the bytes land under the `default` segment.
	 *
	 * @return void
	 */
	public function testNoTenantIsTheDefaultSegment(): void {
		$this->tmpFile = (string)tempnam(sys_get_temp_dir(), 'lri');
		$created = [];
		$files = [];

		$path = $this->service(root: $this->root(created: $created, files: $files, expectedUid: 'coord'))
			->storeUpload(tmpPath: $this->tmpFile, ownerUid: 'coord', tenantId: '');

		self::assertStringStartsWith(prefix: 'Learniq/default/learning-record-imports/', string: (string)$path);
		self::assertSame(expected: ['Learniq/default', 'Learniq/default/learning-record-imports'], actual: $created);
	}//end testNoTenantIsTheDefaultSegment()

	/**
	 * A write that fails answers null and is logged.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsNull(): void {
		$this->tmpFile = (string)tempnam(sys_get_temp_dir(), 'lri');
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new RuntimeException('no home'));

		self::assertNull(actual: $this->service(root: $root)->storeUpload(tmpPath: $this->tmpFile, ownerUid: 'coord', tenantId: 't'));
		self::assertSame(expected: 'warning', actual: $this->logger->records[0]['level']);
		self::assertSame(expected: ['msg' => 'no home'], actual: $this->logger->records[0]['context']);
	}//end testAFailedWriteIsNull()

	/**
	 * The import is saved as `uploaded` in the learniq register, parsed, and
	 * read back.
	 *
	 * @return void
	 */
	public function testCreateSavesParsesAndReadsBack(): void {
		$service = $this->service(
			saved: OrEntityFactory::make(data: ['lifecycle' => 'uploaded'], uuid: 'imp-1'),
			found: OrEntityFactory::make(data: ['lifecycle' => 'parsed'], uuid: 'imp-1')
		);

		$result = $service->createImport(
			applicationId: 'app-1',
			sourceFilename: 'record.json',
			sourceFormat: 'elm-europass',
			uploadedBy: 'coord',
			sourceRef: 'Learniq/t/learning-record-imports/x.json',
			tenantId: 'tenant-a'
		);

		self::assertSame(expected: 'parsed', actual: $result['lifecycle']);
		self::assertSame(expected: 'imp-1', actual: $result['id']);

		self::assertCount(expectedCount: 1, haystack: $this->saves);
		[$object, $options] = $this->saves[0];
		self::assertMatchesRegularExpression(pattern: '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/', string: $object['uploadedAt']);
		unset($object['uploadedAt']);
		self::assertSame(
			expected: [
				'applicationId' => 'app-1',
				'sourceFilename' => 'record.json',
				'sourceFormat' => 'elm-europass',
				'uploadedBy' => 'coord',
				'sourceRef' => 'Learniq/t/learning-record-imports/x.json',
				'lifecycle' => 'uploaded',
				'tenant_id' => 'tenant-a',
			],
			actual: $object
		);
		self::assertSame(expected: 'learniq', actual: $options->target->register);
		self::assertSame(expected: 'learning-record-import', actual: $options->target->schema);

		self::assertSame(expected: [['imp-1', 'parse']], actual: $this->transitions);
		self::assertSame(expected: 'imp-1', actual: $this->finds[0][0]);
		self::assertSame(expected: 'learniq', actual: $this->finds[0][1]?->register);
		self::assertSame(expected: 'learning-record-import', actual: $this->finds[0][1]?->schema);
	}//end testCreateSavesParsesAndReadsBack()

	/**
	 * A raising parse is logged and the record is still read back.
	 *
	 * @return void
	 */
	public function testARaisingParseStillReturnsTheRecord(): void {
		$service = $this->service(
			saved: OrEntityFactory::make(data: [], uuid: 'imp-2'),
			found: OrEntityFactory::make(data: ['lifecycle' => 'uploaded', 'errorMessage' => 'bad bundle'], uuid: 'imp-2'),
			transition: new RuntimeException('guard refused')
		);

		$result = $service->createImport(applicationId: 'a', sourceFilename: 'f', sourceFormat: 's', uploadedBy: 'u', sourceRef: 'r', tenantId: 't');

		self::assertSame(expected: 'uploaded', actual: $result['lifecycle']);
		self::assertSame(expected: 'bad bundle', actual: $result['errorMessage']);
		self::assertSame(expected: 'warning', actual: $this->logger->records[0]['level']);
		self::assertSame(expected: ['id' => 'imp-2', 'msg' => 'guard refused'], actual: $this->logger->records[0]['context']);
	}//end testARaisingParseStillReturnsTheRecord()

	/**
	 * A record that cannot be read back is an empty array.
	 *
	 * @return void
	 */
	public function testAnUnreadableRecordIsEmpty(): void {
		$service = $this->service(saved: OrEntityFactory::make(data: [], uuid: 'imp-3'), found: null);

		self::assertSame(
			expected: [],
			actual: $service->createImport(applicationId: 'a', sourceFilename: 'f', sourceFormat: 's', uploadedBy: 'u', sourceRef: 'r', tenantId: 't')
		);
	}//end testAnUnreadableRecordIsEmpty()

	/**
	 * A saved object without an id is null, and no parse is attempted.
	 *
	 * @return void
	 */
	public function testASaveWithoutAnIdIsNull(): void {
		$service = $this->service(saved: OrEntityFactory::make(data: ['lifecycle' => 'uploaded']));

		self::assertNull(
			actual: $service->createImport(applicationId: 'a', sourceFilename: 'f', sourceFormat: 's', uploadedBy: 'u', sourceRef: 'r', tenantId: 't')
		);
		self::assertSame(expected: [], actual: $this->transitions);
		self::assertSame(expected: [], actual: $this->finds);
	}//end testASaveWithoutAnIdIsNull()

	/**
	 * A saved object carrying only a `uuid` field is found by it.
	 *
	 * @return void
	 */
	public function testAUuidFieldIsTheId(): void {
		$service = $this->service(saved: OrEntityFactory::make(data: ['uuid' => 'imp-4']), found: OrEntityFactory::make(data: [], uuid: 'imp-4'));

		$result = $service->createImport(applicationId: 'a', sourceFilename: 'f', sourceFormat: 's', uploadedBy: 'u', sourceRef: 'r', tenantId: 't');

		self::assertSame(expected: 'imp-4', actual: $result['id']);
		self::assertSame(expected: [['imp-4', 'parse']], actual: $this->transitions);
	}//end testAUuidFieldIsTheId()
}//end class
