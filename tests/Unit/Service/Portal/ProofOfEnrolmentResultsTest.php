<?php

/**
 * A learner's overview of results: the final grades with a value of her
 * active enrolment, by subject with whether each is passed, rendered once and
 * kept on that enrolment under the title of this school year; refused in
 * words without an enrolment or without any result.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\EnrolmentReads;
use OCA\Learniq\Service\Portal\EnrolmentDocument;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCA\Learniq\Service\Portal\ProofOfEnrolment;
use OCA\Learniq\Service\Portal\RecordPdf;
use OCA\Learniq\Service\Portal\ResultLines;
use OCA\Learniq\Support\FleetAppId;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for ProofOfEnrolment::requestResults(), ResultLines and EnrolmentReads.
 */
#[CoversClass(ProofOfEnrolment::class)]
#[CoversClass(ResultLines::class)]
#[CoversClass(EnrolmentReads::class)]
#[UsesClass(EnrolmentDocument::class)]
#[UsesClass(RecordPdf::class)]
#[UsesClass(PortalLearner::class)]
#[UsesClass(PortalOutcome::class)]
#[UsesClass(FleetAppId::class)]
#[UsesClass(\OCA\Learniq\Service\Portal\PdfTarget::class)]
class ProofOfEnrolmentResultsTest extends TestCase {

	/**
	 * What the render call was sent.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $sent = null;

	/**
	 * The uploads kept, with the record they were kept on.
	 *
	 * @var array<int, array{object: mixed, upload: FileUpload}>
	 */
	private array $kept = [];

	/**
	 * Courses and programmes by uuid, as the store answers them.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const SUBJECTS = [
		'c-inst' => ['id' => 'c-inst', 'name' => 'Installeren'],
		'c-rek' => ['id' => 'c-rek', 'name' => 'Rekenen'],
		'c-ned' => ['id' => 'c-ned', 'name' => 'Nederlands'],
		'p-1' => ['id' => 'p-1', 'name' => 'Eerste Monteur Installatietechniek'],
	];

	/**
	 * A service over these enrolments and final grades, answering the render with this body.
	 *
	 * @param array<int, array<string, mixed>> $enrolments What the store answers for enrolments.
	 * @param array<int, array<string, mixed>> $grades     What the store answers for final grades.
	 * @param string|RuntimeException          $render     The render answer's body, or what the call throws.
	 *
	 * @return ProofOfEnrolment
	 */
	private function service(array $enrolments, array $grades, string|RuntimeException $render='%PDF-1.7 results'): ProofOfEnrolment {
		$store = $this->createMock(originalClassName: ObjectService::class);
		$store->method('findAll')->willReturnCallback(
			static function (array $config) use ($enrolments, $grades): array {
				if (($config['filters']['schema'] ?? '') === 'final-grade') {
					return $grades;
				}

				return $enrolments;
			}
		);
		$store->method('find')->willReturnCallback(
			function (string|int $id): ?ObjectEntity {
				$entity = $this->createMock(originalClassName: ObjectEntity::class);
				$entity->method('getUuid')->willReturn((string)$id);
				$entity->method('jsonSerialize')->willReturn((self::SUBJECTS[(string)$id] ?? ['id' => (string)$id]));
				return $entity;
			}
		);

		$files = $this->createMock(originalClassName: FileService::class);
		$files->method('saveFile')->willReturnCallback(
			function (ObjectEntity $objectEntity, FileUpload $upload): File {
				$this->kept[] = ['object' => $objectEntity->getUuid(), 'upload' => $upload];
				return $this->createMock(originalClassName: File::class);
			}
		);

		$client = $this->createMock(originalClassName: IClient::class);
		$client->method('post')->willReturnCallback(
			function (string $url, array $options) use ($render): IResponse {
				$this->sent = ['url' => $url] + $options;
				if ($render instanceof RuntimeException) {
					throw $render;
				}

				$response = $this->createMock(originalClassName: IResponse::class);
				$response->method('getBody')->willReturn($render);
				return $response;
			}
		);
		$clients = $this->createMock(originalClassName: IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $path): string => 'https://school.example'.$path);
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->willReturn(true);
		$apps->method('getInstalledApps')->willReturn(['filinq']);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn('secret');

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params=[]): string => 'nl:'.vsprintf($text, $params));
		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('get')->willReturn($l10n);
		$factory->method('getUserLanguage')->willReturn('nl');

		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$time->method('getTime')->willReturn(1794268800);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$pdf    = new RecordPdf(
			objectService: $store,
			fileService: $files,
			clientService: $clients,
			urlGenerator: $urls,
			appManager: $apps,
			appConfig: $config,
			logger: $logger
		);

		$reads = new EnrolmentReads(objectService: $store, logger: $logger);

		return new ProofOfEnrolment(reads: $reads, results: new ResultLines(reads: $reads), pdf: $pdf, l10nFactory: $factory, time: $time);
	}//end service()

	/**
	 * Milan, as the portal proved him.
	 *
	 * @return PortalLearner
	 */
	private function milan(): PortalLearner {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getDisplayName')->willReturn('Milan Jansen');
		return new PortalLearner(profileRef: 'milan', ncUserId: 'milan', tenantId: 't-1', user: $user);
	}//end milan()

	/**
	 * His active enrolment, in the programme p-1.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function enrolment(): array {
		return [['id' => 'enr-1', 'learnerRef' => 'milan', 'lifecycle' => 'active', 'programmeId' => 'p-1', 'cohortName' => 'MT4-2A']];
	}//end enrolment()

	/**
	 * Milan asks for his overview: his final grades with a value are listed
	 * by subject with whether each is passed, and the PDF is kept on his
	 * active enrolment as "Results overview, school year 2026-2027". A grade
	 * without a value, another learner's grade and a grade of another
	 * programme are left out; a programme-level grade reads the programme.
	 *
	 * @return void
	 */
	public function testHisFinalGradesAreRenderedAndKept(): void {
		$outcome = $this->service(
			enrolments: $this->enrolment(),
			grades: [
				['learnerRef' => 'milan', 'courseId' => 'c-rek', 'value' => 5.1, 'passed' => false],
				['learnerRef' => 'milan', 'courseId' => 'c-inst', 'programmeId' => 'p-1', 'value' => 7.4, 'passed' => true],
				['learnerRef' => 'milan', 'courseId' => 'c-ned', 'value' => null],
				['learnerRef' => 'milan', 'courseId' => 'c-ned', 'programmeId' => 'p-other', 'value' => 8.0, 'passed' => true],
				['learnerRef' => 'noor', 'courseId' => 'c-ned', 'value' => 9.0, 'passed' => true],
				['learnerRef' => 'milan', 'programmeId' => 'p-1', 'value' => '6.5'],
			]
		)->requestResults($this->milan());

		self::assertSame(expected: 201, actual: $outcome->status);
		self::assertSame(expected: 'nl:Results overview, school year 2026-2027', actual: $outcome->body['title']);
		self::assertSame(expected: 3, actual: $outcome->body['count']);
		self::assertCount(expectedCount: 1, haystack: $this->kept);
		self::assertSame(expected: 'enr-1', actual: $this->kept[0]['object']);
		self::assertSame(expected: 'nl:Results overview, school year 2026-2027.pdf', actual: $this->kept[0]['upload']->fileName);
		self::assertSame(expected: '%PDF-1.7 results', actual: $this->kept[0]['upload']->content);
		self::assertSame(expected: 'results-overview', actual: $this->sent['json']['templateSlug']);
		self::assertSame(expected: 'Milan Jansen', actual: $this->sent['json']['data']['learnerName']);
		self::assertSame(expected: 'MT4-2A', actual: $this->sent['json']['data']['cohortName']);
		self::assertSame(
			expected: [
				['subject' => 'Eerste Monteur Installatietechniek', 'value' => 6.5, 'passed' => null, 'passedText' => ''],
				['subject' => 'Installeren', 'value' => 7.4, 'passed' => true, 'passedText' => 'nl:Achieved'],
				['subject' => 'Rekenen', 'value' => 5.1, 'passed' => false, 'passedText' => 'nl:Not achieved'],
			],
			actual: $this->sent['json']['data']['results']
		);
	}//end testHisFinalGradesAreRenderedAndKept()

	/**
	 * Without any final grade with a value she is refused in words, and
	 * nothing is rendered or kept.
	 *
	 * @return void
	 */
	public function testWithoutResultsNothingIsMade(): void {
		$service = $this->service(enrolments: $this->enrolment(), grades: [['learnerRef' => 'milan', 'courseId' => 'c-rek', 'value' => null]]);
		$outcome = $service->requestResults($this->milan());

		self::assertSame(expected: 409, actual: $outcome->status);
		self::assertSame(expected: 'no-results', actual: $outcome->reason);
		self::assertNull(actual: $this->sent);
		self::assertSame(expected: [], actual: $this->kept);
		self::assertStringStartsWith(prefix: 'nl:There are no results to list yet', string: $service->message('no-results', null));
	}//end testWithoutResultsNothingIsMade()

	/**
	 * Without an active enrolment he is refused in words, and nothing is rendered.
	 *
	 * @return void
	 */
	public function testWithoutAnActiveEnrolmentHeIsRefused(): void {
		$service = $this->service(
			enrolments: [['id' => 'enr-old', 'learnerRef' => 'milan', 'lifecycle' => 'completed']],
			grades: [['learnerRef' => 'milan', 'courseId' => 'c-rek', 'value' => 6.0, 'passed' => true]]
		);
		$outcome = $service->requestResults($this->milan());

		self::assertSame(expected: 409, actual: $outcome->status);
		self::assertSame(expected: 'no-active-enrolment', actual: $outcome->reason);
		self::assertNull(actual: $this->sent);
		self::assertStringStartsWith(prefix: 'nl:You have no active enrolment', string: $service->message('no-active-enrolment', null));
		self::assertStringStartsWith(prefix: 'nl:Your overview of results could not be made', string: $service->message('results-render-failed', null));
	}//end testWithoutAnActiveEnrolmentHeIsRefused()

	/**
	 * A render that fails keeps nothing and answers 502.
	 *
	 * @return void
	 */
	public function testAFailedRenderKeepsNothing(): void {
		$outcome = $this->service(
			enrolments: $this->enrolment(),
			grades: [['learnerRef' => 'milan', 'courseId' => 'c-rek', 'value' => 6.0, 'passed' => true]],
			render: new RuntimeException('down')
		)->requestResults($this->milan());

		self::assertSame(expected: 502, actual: $outcome->status);
		self::assertSame(expected: 'results-render-failed', actual: $outcome->reason);
		self::assertSame(expected: [], actual: $this->kept);
	}//end testAFailedRenderKeepsNothing()
}//end class
