<?php

/**
 * Tests for LogCoursesWithOnlyTemplatePath.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Repair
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
 * @spec openspec/changes/credentials-certificate-pdf/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Repair;

use OCA\Learniq\Repair\LogCoursesWithOnlyTemplatePath;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;

/**
 * Tests for LogCoursesWithOnlyTemplatePath::run().
 */
class LogCoursesWithOnlyTemplatePathTest extends TestCase {

	/**
	 * The fake OpenRegister store.
	 *
	 * @var RegisterFaithfulStore
	 */
	private RegisterFaithfulStore $store;

	/**
	 * What the step logged.
	 *
	 * @var CapturingLogger
	 */
	private CapturingLogger $logger;

	/**
	 * Lines the step reported.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	/**
	 * Build the step over the fake store.
	 *
	 * @param array<int, array<string, mixed>> $courses The stored courses.
	 *
	 * @return LogCoursesWithOnlyTemplatePath
	 */
	private function makeStep(array $courses): LogCoursesWithOnlyTemplatePath {
		$this->store = new RegisterFaithfulStore();
		$this->store->rows = ['course' => $courses];
		$this->logger = new CapturingLogger();

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->store->findAll($config, $_rbac, $_multitenancy)
		);
		$objectService->expects(self::never())->method('saveObject');

		return new LogCoursesWithOnlyTemplatePath(objectService: $objectService, logger: $this->logger);
	}//end makeStep()

	/**
	 * A repair output that records what the step reports.
	 *
	 * @return IOutput
	 */
	private function recorder(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = $message;
		});

		return $output;
	}//end recorder()

	/**
	 * The warnings the step logged.
	 *
	 * @return array<int, array{level: mixed, message: string, context: array<mixed>}>
	 */
	private function warnings(): array {
		return array_values(array_filter($this->logger->records, static fn (array $r): bool => $r['level'] === LogLevel::WARNING));
	}//end warnings()

	/**
	 * Only the course with a path and no slug is named, with its id, name and path;
	 * courses with a slug, or with neither, are left out, and nothing is saved.
	 *
	 * @return void
	 */
	public function testItNamesOnlyTheCoursesThatCarryOnlyThePath(): void {
		$this->makeStep(
			[
				['id' => 'c-path', 'name' => 'BHV basis', 'certificateTemplate' => ' /Certificaten/bhv.pdf '],
				['id' => 'c-both', 'name' => 'VCA', 'certificateTemplate' => '/Certificaten/vca.pdf', 'certificateTemplateSlug' => 'vca-basis'],
				['id' => 'c-slug', 'name' => 'EHBO', 'certificateTemplateSlug' => 'ehbo'],
				['id' => 'c-none', 'name' => 'Lezen'],
				['id' => 'c-blank', 'name' => 'Rekenen', 'certificateTemplate' => '  ', 'certificateTemplateSlug' => ''],
			]
		)->run($this->recorder());

		$warnings = $this->warnings();
		self::assertCount(1, $warnings);
		self::assertSame(['id' => 'c-path', 'name' => 'BHV basis', 'path' => '/Certificaten/bhv.pdf'], $warnings[0]['context']);
		self::assertSame(
			['LogCoursesWithOnlyTemplatePath: 1 course(s) carry only the retired certificateTemplate path, of 5 scanned.'],
			$this->messages
		);
	}//end testItNamesOnlyTheCoursesThatCarryOnlyThePath()

	/**
	 * A session-less step reads past RBAC and multitenancy, so every tenant's
	 * courses are checked.
	 *
	 * @return void
	 */
	public function testItReadsWithoutASession(): void {
		$this->makeStep([['id' => 'c-path', 'certificateTemplate' => '/x.pdf']])->run($this->recorder());

		self::assertNotSame([], $this->store->reads);
		foreach ($this->store->reads as $read) {
			self::assertFalse($read['rbac']);
			self::assertFalse($read['multitenancy']);
		}
	}//end testItReadsWithoutASession()

	/**
	 * A second run logs the same set: the step changes no data.
	 *
	 * @return void
	 */
	public function testASecondRunLogsTheSameSet(): void {
		$step = $this->makeStep([['id' => 'c-path', 'name' => 'BHV', 'certificateTemplate' => '/x.pdf']]);
		$step->run($this->recorder());
		$step->run($this->recorder());

		self::assertCount(2, $this->warnings());
		self::assertSame([], $this->store->saves);
	}//end testASecondRunLogsTheSameSet()

	/**
	 * A failed read (OpenRegister absent) does not break the upgrade.
	 *
	 * @return void
	 */
	public function testAFailedReadDoesNotThrow(): void {
		$this->logger = new CapturingLogger();
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willThrowException(new RuntimeException('no register'));

		(new LogCoursesWithOnlyTemplatePath(objectService: $objectService, logger: $this->logger))->run($this->recorder());

		self::assertSame(
			['LogCoursesWithOnlyTemplatePath: 0 course(s) carry only the retired certificateTemplate path, of 0 scanned.'],
			$this->messages
		);
	}//end testAFailedReadDoesNotThrow()

	/**
	 * The step is registered as a post-migration repair step.
	 *
	 * @return void
	 */
	public function testTheStepIsRegisteredAfterMigration(): void {
		$info = (string)file_get_contents(__DIR__ . '/../../../appinfo/info.xml');
		$post = substr($info, (int)strpos($info, '<post-migration>'), (int)strpos($info, '</post-migration>') - (int)strpos($info, '<post-migration>'));
		self::assertStringContainsString('<step>OCA\Learniq\Repair\LogCoursesWithOnlyTemplatePath</step>', $post);
		self::assertGreaterThan(strpos($post, 'InitializeSettings'), strpos($post, 'LogCoursesWithOnlyTemplatePath'));
	}//end testTheStepIsRegisteredAfterMigration()
}//end class
