<?php

/**
 * The setup wizard's example set import and removal answers.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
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
 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-removes-a-loaded-example-set-through-openregisters-import-jobs
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\ExampleSetLoader;
use OCA\Learniq\Kernel\Contracts\SeedProfileServiceInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Learniq\Controller\ExampleSetLoader::class)]
#[UsesClass(\OCA\Learniq\Controller\ExampleSetAnswer::class)]
class ExampleSetLoaderTest extends TestCase {

	/**
	 * The profiles double.
	 *
	 * @var SeedProfileServiceInterface&MockObject
	 */
	private $profiles;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private $logger;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->profiles = $this->createMock(SeedProfileServiceInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The loader under test.
	 *
	 * @return ExampleSetLoader
	 */
	private function loader(): ExampleSetLoader {
		return new ExampleSetLoader($this->profiles, $this->logger);
	}//end loader()

	/**
	 * A clean import is reported whole and recorded as installed.
	 *
	 * @return void
	 */
	public function testInstallReportsAndRecords(): void {
		$this->profiles->expects(self::once())->method('install')->with('school')->willReturn(['objects' => 12]);

		$answer = $this->loader()->install('school');

		self::assertSame('installed', $answer->decided);
		self::assertSame(Http::STATUS_OK, $answer->response->getStatus());
		self::assertSame(
			['success' => true, 'message' => 'Imported 12 example object(s).', 'objects' => 12, 'skipped' => 0],
			$answer->response->getData()
		);
	}//end testInstallReportsAndRecords()

	/**
	 * Skipped objects are named, so a partial import never reads as complete.
	 *
	 * @return void
	 */
	public function testInstallNamesSkippedObjects(): void {
		$this->profiles->method('install')->willReturn(['objects' => 10, 'skipped' => 3]);

		$data = $this->loader()->install('school')->response->getData();

		self::assertSame('Imported 7 of 10 example object(s). 3 could not be imported; the Nextcloud log names each one.', $data['message']);
		self::assertSame(3, $data['skipped']);
		self::assertTrue($data['success']);
	}//end testInstallNamesSkippedObjects()

	/**
	 * A failed import is logged, answered with a 500 and records nothing.
	 *
	 * @return void
	 */
	public function testInstallFailure(): void {
		$this->profiles->method('install')->willThrowException(new \RuntimeException('boom'));
		$this->logger->expects(self::once())->method('error')->with(
			'Setup load-example-set failed for "school": boom',
			self::callback(static fn (array $c): bool => $c['app'] === 'learniq' && $c['exception'] instanceof \RuntimeException)
		);

		$answer = $this->loader()->install('school');

		self::assertNull($answer->decided);
		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $answer->response->getStatus());
		self::assertSame(['success' => false, 'message' => 'Could not import the example data: boom'], $answer->response->getData());
	}//end testInstallFailure()

	/**
	 * Nothing picked, or the none profile, removes nothing and records nothing.
	 *
	 * @return void
	 */
	public function testRemoveNothingLoaded(): void {
		$this->profiles->expects(self::never())->method('remove');

		foreach (['', SeedProfileServiceInterface::NONE_PROFILE] as $picked) {
			$answer = $this->loader()->remove($picked);
			self::assertNull($answer->decided);
			self::assertSame(
				['success' => true, 'message' => 'No example data was loaded, so there is nothing to remove.'],
				$answer->response->getData()
			);
		}
	}//end testRemoveNothingLoaded()

	/**
	 * A removal that throws is logged, a 500, nothing recorded.
	 *
	 * @return void
	 */
	public function testRemoveFailure(): void {
		$this->profiles->method('remove')->willThrowException(new \RuntimeException('nope'));
		$this->logger->expects(self::once())->method('error')->with('Setup remove-example-set failed for "school": nope', self::anything());

		$answer = $this->loader()->remove('school');

		self::assertNull($answer->decided);
		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $answer->response->getStatus());
		self::assertSame(['success' => false, 'message' => 'Could not remove the example data: nope'], $answer->response->getData());
	}//end testRemoveFailure()

	/**
	 * An OpenRegister without the method gets the occ command, or the update advice for the generated set.
	 *
	 * @return void
	 */
	public function testRemoveUnsupported(): void {
		$this->profiles->method('remove')->willReturn(['supported' => false, 'errors' => 0, 'jobs' => [], 'softDeleted' => 0]);

		$named = $this->loader()->remove('school');
		self::assertNull($named->decided);
		self::assertSame(
			['success' => false, 'message' => 'Remove it on the server with: php occ learniq:example-set:remove school --apply'],
			$named->response->getData()
		);

		$generated = $this->loader()->remove(SeedProfileServiceInterface::GENERATED_PROFILE);
		self::assertSame(
			['success' => false, 'message' => 'This OpenRegister cannot remove the generated example data from here. Update OpenRegister and run this step again.'],
			$generated->response->getData()
		);
	}//end testRemoveUnsupported()

	/**
	 * Leftovers name one purge command per failed job and record nothing.
	 *
	 * @return void
	 */
	public function testRemovePartial(): void {
		$this->profiles->method('remove')->willReturn(
			['supported' => true, 'errors' => 2, 'jobs' => ['j1', 'j2'], 'failedJobs' => ['j1', 'j2'], 'softDeleted' => 5]
		);

		$answer = $this->loader()->remove('school');

		self::assertNull($answer->decided);
		self::assertFalse($answer->response->getData()['success']);
		self::assertSame(
			'Moved 5 example object(s) to the trash; 2 could not be removed. Run this step again, or finish on the server with: '
			. 'php occ openregister:objects:purge --import-job j1; php occ openregister:objects:purge --import-job j2'
			. ' (each shows what it would remove; add --apply to delete for good).',
			$answer->response->getData()['message']
		);
	}//end testRemovePartial()

	/**
	 * No recorded import: success, nothing removed, and the fallback advice; nothing recorded.
	 *
	 * @return void
	 */
	public function testRemoveWithoutRecordedImport(): void {
		$this->profiles->method('remove')->willReturn(['supported' => true, 'errors' => 0, 'jobs' => [], 'softDeleted' => 0]);

		$answer = $this->loader()->remove('school');

		self::assertNull($answer->decided);
		self::assertSame(
			[
				'success' => true,
				'message' => 'OpenRegister has no recorded import of this example set, so nothing was removed. '
					. 'Remove it on the server with: php occ learniq:example-set:remove school --apply',
			],
			$answer->response->getData()
		);
	}//end testRemoveWithoutRecordedImport()

	/**
	 * A finished removal counts the trashed objects and records the removal.
	 *
	 * @return void
	 * @spec   openspec/specs/example-sets/spec.md#scenario-removing-the-company-set
	 */
	public function testRemoveDone(): void {
		$this->profiles->expects(self::once())->method('remove')->with('school')->willReturn(
			['supported' => true, 'errors' => 0, 'jobs' => ['j1'], 'softDeleted' => 9]
		);

		$answer = $this->loader()->remove('school');

		self::assertSame('removed', $answer->decided);
		self::assertSame(['success' => true, 'message' => 'Moved 9 example object(s) to the trash.'], $answer->response->getData());
	}//end testRemoveDone()
}//end class
