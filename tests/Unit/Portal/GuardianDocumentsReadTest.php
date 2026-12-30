<?php

/**
 * The reports and papers a guardian reads on the portal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-reads-her-childrens-published-reports-and-the-schools-papers-on-one-page
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\GuardianDocuments;
use OCA\Learniq\Portal\PortalFileEntries;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Portal\GuardianDocuments::class)]
#[UsesClass(\OCA\Learniq\Portal\PaperQuery::class)]
class GuardianDocumentsReadTest extends TestCase {

	/**
	 * The object service mock.
	 *
	 * @var MockObject&ObjectService
	 */
	private MockObject $objects;

	/**
	 * The logger mock.
	 *
	 * @var MockObject&LoggerInterface
	 */
	private MockObject $logger;

	/**
	 * Documents over a register holding the given rows per schema; each row gives one file entry named after its id.
	 *
	 * @param array<string, array<int, mixed>> $rowsBySchema The rows by schema.
	 *
	 * @return GuardianDocuments
	 */
	private function documents(array $rowsBySchema): GuardianDocuments {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$this->objects->method('findAll')->willReturnCallback(
			static fn (array $config): array => ($rowsBySchema[$config['filters']['schema']] ?? [])
		);

		$files = $this->createMock(originalClassName: PortalFileEntries::class);
		$files->method('forRecord')->willReturnCallback(
			static fn (string $schema, array $row): array => [['schema' => $schema, 'id' => $row['id']]]
		);

		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new GuardianDocuments($this->objects, $files, $this->logger);
	}//end documents()

	/**
	 * A child's reports are the published report cards and the permission answers of that child only.
	 *
	 * @return void
	 */
	public function testAChildsReportsAreHerPublishedCardsAndAnswers(): void {
		$documents = $this->documents(
			[
				'report-card' => [
					['id' => 'r1', 'learnerRef' => 'p1', 'lifecycle' => 'published-to-parents'],
					['id' => 'r2', 'learnerRef' => 'p2', 'lifecycle' => 'published-to-parents'],
					['id' => 'r3', 'learnerRef' => 'p1', 'lifecycle' => 'draft'],
				],
				'permission-response' => [['id' => 'a1', 'learnerRef' => 'p1']],
			]
		);

		$entries = $documents->childReports('p1');

		$this->assertSame(
			[['schema' => 'report-card', 'id' => 'r1'], ['schema' => 'permission-response', 'id' => 'a1']],
			$entries
		);
	}//end testAChildsReportsAreHerPublishedCardsAndAnswers()

	/**
	 * The school's papers are its published guardian documents only.
	 *
	 * @return void
	 */
	public function testTheSchoolsPapersAreItsPublishedGuardianDocuments(): void {
		$documents = $this->documents(
			[
				'school-document' => [
					['id' => 'd1', 'schoolId' => 's1', 'lifecycle' => 'published', 'audience' => 'guardians'],
					['id' => 'd2', 'schoolId' => 's1', 'lifecycle' => 'published', 'audience' => 'staff'],
					['id' => 'd3', 'schoolId' => 's2', 'lifecycle' => 'published', 'audience' => 'guardians'],
				],
			]
		);

		$this->assertSame([['schema' => 'school-document', 'id' => 'd1']], $documents->schoolPapers('s1'));
	}//end testTheSchoolsPapersAreItsPublishedGuardianDocuments()

	/**
	 * Rows are read as arrays whether they are arrays or serialisable objects.
	 *
	 * @return void
	 */
	public function testObjectsAreReadThroughTheirSerialisedRow(): void {
		$object = new class () implements \JsonSerializable {

			/**
			 * The row.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'd1', 'schoolId' => 's1', 'lifecycle' => 'published', 'audience' => 'guardians'];
			}//end jsonSerialize()
		};
		$documents = $this->documents(['school-document' => [$object]]);

		$this->assertSame([['schema' => 'school-document', 'id' => 'd1']], $documents->schoolPapers('s1'));
	}//end testObjectsAreReadThroughTheirSerialisedRow()

	/**
	 * An empty id reads nothing at all, so no other person's papers can come back.
	 *
	 * @return void
	 */
	public function testAnEmptyIdReadsNothing(): void {
		$documents = $this->documents([]);
		$this->objects->expects($this->never())->method('findAll');

		$this->assertSame([], $documents->childReports(''));
		$this->assertSame([], $documents->schoolPapers(''));
	}//end testAnEmptyIdReadsNothing()

	/**
	 * A register that cannot be read gives no papers and a warning, not an error.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterGivesNoPapers(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willThrowException(new RuntimeException('down'));
		$files = $this->createMock(originalClassName: PortalFileEntries::class);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$context = ['schema' => 'school-document', 'reason' => 'down'];
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not be read'), $context);

		$this->assertSame([], (new GuardianDocuments($objects, $files, $logger))->schoolPapers('s1'));
	}//end testAnUnreadableRegisterGivesNoPapers()
}//end class
