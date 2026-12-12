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
 * @spec openspec/changes/archive/2026-12-06-credentials-certificate-pdf/tasks.md#task-1.1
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

		$objectService = $this->createMock(originalClassName: ObjectService::class);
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
		$output = $this->createMock(originalClassName: IOutput::class);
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
			courses: [
				['id' => 'c-path', 'name' => 'BHV basis', 'certificateTemplate' => ' /Certificaten/bhv.pdf '],
				['id' => 'c-both', 'name' => 'VCA', 'certificateTemplate' => '/Certificaten/vca.pdf', 'certificateTemplateSlug' => 'vca-basis'],
				['id' => 'c-slug', 'name' => 'EHBO', 'certificateTemplateSlug' => 'ehbo'],
				['id' => 'c-none', 'name' => 'Lezen'],
				['id' => 'c-blank', 'name' => 'Rekenen', 'certificateTemplate' => '  ', 'certificateTemplateSlug' => ''],
			]
		)->run($this->recorder());

		$warnings = $this->warnings();
		self::assertCount(expectedCount: 1, haystack: $warnings);
		self::assertSame(expected: ['id' => 'c-path', 'name' => 'BHV basis', 'path' => '/Certificaten/bhv.pdf'], actual: $warnings[0]['context']);
		self::assertSame(
			expected: ['LogCoursesWithOnlyTemplatePath: 1 course(s) carry only the retired certificateTemplate path, of 5 scanned.'],
			actual: $this->messages
		);
	}//end testItNamesOnlyTheCoursesThatCarryOnlyThePath()

	/**
	 * A session-less step reads past RBAC and multitenancy, so every tenant's
	 * courses are checked.
	 *
	 * @return void
	 */
	public function testItReadsWithoutASession(): void {
		$this->makeStep(courses: [['id' => 'c-path', 'certificateTemplate' => '/x.pdf']])->run($this->recorder());

		self::assertNotSame(expected: [], actual: $this->store->reads);
		foreach ($this->store->reads as $read) {
			self::assertFalse(condition: $read['rbac']);
			self::assertFalse(condition: $read['multitenancy']);
		}
	}//end testItReadsWithoutASession()

	/**
	 * A second run logs the same set: the step changes no data.
	 *
	 * @return void
	 */
	public function testASecondRunLogsTheSameSet(): void {
		$step = $this->makeStep(courses: [['id' => 'c-path', 'name' => 'BHV', 'certificateTemplate' => '/x.pdf']]);
		$step->run($this->recorder());
		$step->run($this->recorder());

		self::assertCount(expectedCount: 2, haystack: $this->warnings());
		self::assertSame(expected: [], actual: $this->store->saves);
	}//end testASecondRunLogsTheSameSet()

	/**
	 * A failed read (OpenRegister absent) does not break the upgrade.
	 *
	 * @return void
	 */
	public function testAFailedReadDoesNotThrow(): void {
		$this->logger = new CapturingLogger();
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('findAll')->willThrowException(new RuntimeException('no register'));

		(new LogCoursesWithOnlyTemplatePath(objectService: $objectService, logger: $this->logger))->run($this->recorder());

		self::assertSame(
			expected: ['LogCoursesWithOnlyTemplatePath: 0 course(s) carry only the retired certificateTemplate path, of 0 scanned.'],
			actual: $this->messages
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
		self::assertStringContainsString(needle: '<step>OCA\Learniq\Repair\LogCoursesWithOnlyTemplatePath</step>', haystack: $post);
		self::assertGreaterThan(expected: strpos($post, 'InitializeSettings'), actual: strpos($post, 'LogCoursesWithOnlyTemplatePath'));
	}//end testTheStepIsRegisteredAfterMigration()

	/**
	 * The step names what it does in the repair log.
	 *
	 * @return void
	 */
	public function testTheStepNamesItself(): void {
		self::assertSame(
			expected: 'Name the courses whose certificate template is only the retired file path',
			actual: $this->makeStep(courses: [])->getName()
		);
	}//end testTheStepNamesItself()
}//end class
