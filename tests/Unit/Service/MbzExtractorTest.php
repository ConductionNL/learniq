<?php

/**
 * Learniq MbzExtractor unit tests.
 *
 * Covers the fixture-package extraction happy path and the two security
 * guards ported from `QtiImportService::extractZip()` (fixes for #207):
 * tar-slip path-traversal rejection and the oversized-entry cap.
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
 * @spec openspec/specs/course-management/spec.md#requirement-import-a-common-cartridge-or-moodle-course-package-into-the-course-lesson-material-hierarchy
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\MbzExtractor;
use PharData;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for MbzExtractor.
 */
#[CoversClass(\OCA\Learniq\Service\MbzExtractor::class)]
#[UsesClass(\OCA\Learniq\Service\ExtractionTarget::class)]
class MbzExtractorTest extends TestCase {

	private const FIXTURE = __DIR__ . '/../../fixtures/course-packages/minimal-moodle.mbz';
	private const TRAVERSAL_FIXTURE = __DIR__ . '/../../fixtures/course-packages/malicious-path-traversal.tar.gz';

	/**
	 * Build directories the oversized fixture made, removed in tearDown.
	 *
	 * @var array<int, string>
	 */
	private array $buildDirs = [];

	/**
	 * Remove every fixture build directory, whatever the test's outcome.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->buildDirs as $dir) {
			$this->rrmdir($dir);
		}

		$this->buildDirs = [];
		parent::tearDown();
	}//end tearDown()

	/**
	 * The oversized fixture's build directory (a ~100 MB tar and a sparse
	 * 101 MB file) is gone after tearDown, so a run leaves no temp data.
	 *
	 * @return void
	 */
	public function testTheOversizedFixtureLeavesNothingInTheTempDir(): void {
		$archive = $this->buildOversizedTarGz();
		$workDir = dirname($archive);
		self::assertDirectoryExists($workDir);

		$this->tearDown();

		self::assertDirectoryDoesNotExist($workDir);
	}//end testTheOversizedFixtureLeavesNothingInTheTempDir()

	/**
	 * A valid `.mbz` extracts its full directory tree.
	 *
	 * @return void
	 */
	public function testExtractValidMbzArchive(): void {
		$tmpDir = sys_get_temp_dir() . '/learniq_test_mbz_' . bin2hex(random_bytes(6));

		(new MbzExtractor())->extract(self::FIXTURE, $tmpDir);

		self::assertFileExists($tmpDir . '/moodle_backup.xml');
		self::assertFileExists($tmpDir . '/activities/quiz_6/questions.xml');
		self::assertFileExists($tmpDir . '/activities/resource_5/content.html');

		$this->rrmdir($tmpDir);
	}//end testExtractValidMbzArchive()

	/**
	 * A tar entry crafted with a `../../` path-traversal name never results in a
	 * file written outside the target directory. `PharData` itself already
	 * excludes such entries from iteration entirely (verified empirically — it
	 * never surfaces them, unlike `ZipArchive`, which does and requires the
	 * app to defend itself); `MbzExtractor`'s own realpath-prefix check
	 * (ported from `QtiImportService::extractZip()`'s zip-slip guard) is the
	 * second, independent layer of defence for any entry that did make it
	 * through. Either mechanism firing is an acceptable outcome — what must
	 * never happen is a file landing outside `$tmpDir`.
	 *
	 * @return void
	 */
	public function testExtractNeverWritesOutsideTargetDirectoryForATraversalEntry(): void {
		$tmpDir = sys_get_temp_dir() . '/learniq_test_mbz_slip_' . bin2hex(random_bytes(6));

		try {
			(new MbzExtractor())->extract(self::TRAVERSAL_FIXTURE, $tmpDir);
		} catch (RuntimeException $e) {
			// Also an acceptable outcome — MbzExtractor's own guard caught it.
			self::assertStringContainsString('tar-slip', $e->getMessage());
		}

		self::assertFileDoesNotExist('/etc/evil-payload.txt');
		$this->rrmdir($tmpDir);
	}//end testExtractNeverWritesOutsideTargetDirectoryForATraversalEntry()

	/**
	 * An entry larger than the per-file cap (100 MB) is rejected before being written.
	 *
	 * @return void
	 */
	public function testExtractRejectsOversizedEntry(): void {
		$oversizedTarGz = $this->buildOversizedTarGz();
		$tmpDir = sys_get_temp_dir() . '/learniq_test_mbz_oversize_' . bin2hex(random_bytes(6));

		$this->expectException(RuntimeException::class);

		try {
			(new MbzExtractor())->extract($oversizedTarGz, $tmpDir);
		} finally {
			@unlink($oversizedTarGz);
			$this->rrmdir($tmpDir);
		}
	}//end testExtractRejectsOversizedEntry()

	/**
	 * Raise memory_limit to at least the given size; never lower it.
	 *
	 * Lowering it below what the run already uses fails with a warning, which
	 * happens in a full suite that started with a higher limit.
	 *
	 * @param int $bytes The least limit wanted.
	 *
	 * @return void
	 */
	private static function raiseMemoryLimitTo(int $bytes): void {
		$current = trim((string)ini_get('memory_limit'));
		if ($current === '-1') {
			return;
		}

		$units = ['K' => 1024, 'M' => (1024 ** 2), 'G' => (1024 ** 3)];
		$unit  = strtoupper(substr($current, -1));
		$limit = (int)$current * ($units[$unit] ?? 1);
		if ($limit < $bytes) {
			ini_set('memory_limit', (string)$bytes);
		}
	}//end raiseMemoryLimitTo()

	/**
	 * Build a gzipped tar containing one entry larger than the 100 MB per-file cap.
	 *
	 * @return string Absolute path to the built `.tar.gz` file.
	 */
	private function buildOversizedTarGz(): string {
		// Phar::compress() reads the full entry into memory to gzip it; a 101 MB
		// fixture entry needs headroom beyond the default 128 M test memory_limit
		// purely to *build* the fixture (MbzExtractor's own extraction never loads
		// the oversized entry into memory — it rejects it by size before reading
		// any content, per the pre-flight pass in `extract()`).
		self::raiseMemoryLimitTo(bytes: (512 * 1024 * 1024));

		$workDir = sys_get_temp_dir() . '/learniq_test_mbz_oversize_build_' . bin2hex(random_bytes(6));
		mkdir($workDir, 0700, true);
		$this->buildDirs[] = $workDir;

		// Sparse file: ftruncate reserves the size without writing real bytes,
		// so the fixture builds in milliseconds instead of allocating 101 MB.
		$bigFile = $workDir . '/big.bin';
		$handle = fopen($bigFile, 'wb');
		ftruncate($handle, (101 * 1024 * 1024));
		fclose($handle);

		$tarPath = $workDir . '/oversized.tar';
		$phar = new PharData($tarPath);
		$phar->addFile($bigFile, 'big.bin');
		$phar->compress(\Phar::GZ);
		unset($phar);

		$tarGzPath = $tarPath . '.gz';
		rename($tarGzPath, $workDir . '/oversized.tar.gz');

		return $workDir . '/oversized.tar.gz';
	}//end buildOversizedTarGz()

	/**
	 * Recursively remove a directory (test cleanup helper).
	 *
	 * @param string $dir Absolute path.
	 *
	 * @return void
	 */
	private function rrmdir(string $dir): void {
		if (is_dir($dir) === false) {
			return;
		}

		foreach ((array)scandir($dir) as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}

			$path = $dir . '/' . $item;
			if (is_dir($path) === true) {
				$this->rrmdir($path);
				continue;
			}

			unlink($path);
		}

		rmdir($dir);
	}//end rrmdir()
	/**
	 * Run a callable with PHP warnings swallowed (the extractor's own copy()/mkdir()
	 * warn before it throws its own, meaningful exception).
	 *
	 * @param callable $call The call.
	 *
	 * @return void
	 */
	private static function quietly(callable $call): void {
		set_error_handler(static fn (): bool => true, E_WARNING);
		try {
			$call();
		} finally {
			restore_error_handler();
		}
	}//end quietly()

	/**
	 * A target directory that cannot be created is refused by name.
	 *
	 * @return void
	 */
	public function testUnresolvableTargetDirectoryIsRefused(): void {
		$file = tempnam(sys_get_temp_dir(), 'learniq_mbz_notadir_');
		$target = $file . '/sub';

		try {
			$this->expectExceptionObject(exception: new RuntimeException("Cannot resolve target directory '{$target}'."));
			self::quietly(call: static fn () => (new MbzExtractor())->extract(self::FIXTURE, $target));
		} finally {
			unlink($file);
		}
	}//end testUnresolvableTargetDirectoryIsRefused()

	/**
	 * A backup that cannot be read is refused by name, and nothing is extracted.
	 *
	 * @return void
	 */
	public function testUnreadableBackupIsRefused(): void {
		$tmpDir = sys_get_temp_dir() . '/learniq_test_mbz_missing_' . bin2hex(random_bytes(6));
		$missing = $tmpDir . '-does-not-exist.mbz';

		try {
			self::quietly(call: static fn () => (new MbzExtractor())->extract($missing, $tmpDir));
			self::fail(message: 'Expected the missing backup to be refused.');
		} catch (RuntimeException $e) {
			self::assertSame(expected: "Cannot read Moodle backup archive '{$missing}'.", actual: $e->getMessage());
		}

		self::assertSame(expected: [], actual: array_values(array_diff((array)scandir($tmpDir), ['.', '..'])));
		$this->rrmdir(dir: $tmpDir);
	}//end testUnreadableBackupIsRefused()

	/**
	 * A file that is not a gzipped tar is refused as such.
	 *
	 * @return void
	 */
	public function testNotAGzippedTarIsRefused(): void {
		$garbage = tempnam(sys_get_temp_dir(), 'learniq_mbz_garbage_');
		file_put_contents($garbage, 'this is not a tar archive at all');
		$tmpDir = sys_get_temp_dir() . '/learniq_test_mbz_garbage_' . bin2hex(random_bytes(6));

		try {
			(new MbzExtractor())->extract($garbage, $tmpDir);
			self::fail(message: 'Expected the garbage backup to be refused.');
		} catch (RuntimeException $e) {
			self::assertStringStartsWith(
				prefix: "Cannot open Moodle backup archive '{$garbage}': not a valid gzipped tar (",
				string: $e->getMessage()
			);
		} finally {
			unlink($garbage);
			$this->rrmdir(dir: $tmpDir);
		}
	}//end testNotAGzippedTarIsRefused()

	/**
	 * Build a gzipped tar from sparse entries of these sizes, or of this content.
	 *
	 * @param array<string, int|string> $entries Entry name => size in bytes, or its content.
	 *
	 * @return string Absolute path to the built `.tar.gz` file.
	 */
	private function buildTarGz(array $entries): string {
		self::raiseMemoryLimitTo(bytes: (1024 * 1024 * 1024));
		$workDir = sys_get_temp_dir() . '/learniq_test_mbz_build_' . bin2hex(random_bytes(6));
		mkdir($workDir, 0700, true);
		$this->buildDirs[] = $workDir;

		$phar = new PharData($workDir . '/built.tar');
		foreach ($entries as $name => $entry) {
			if (is_string($entry) === true) {
				$phar->addFromString($name, $entry);
				continue;
			}

			$file = $workDir . '/' . md5($name);
			$handle = fopen($file, 'wb');
			ftruncate($handle, $entry);
			fclose($handle);
			$phar->addFile($file, $name);
		}

		$phar->compress(\Phar::GZ);
		unset($phar);

		return $workDir . '/built.tar.gz';
	}//end buildTarGz()

	/**
	 * Entries each under the per-file cap that add up past the total cap are refused, and nothing is written.
	 *
	 * @return void
	 */
	public function testExtractRejectsAnArchiveOverTheTotalCap(): void {
		$mb = (1024 * 1024);
		$tarGz = $this->buildTarGz(['a.bin' => (90 * $mb), 'b.bin' => (90 * $mb), 'c.bin' => (90 * $mb)]);
		$tmpDir = sys_get_temp_dir() . '/learniq_test_mbz_total_' . bin2hex(random_bytes(6));

		try {
			(new MbzExtractor())->extract($tarGz, $tmpDir);
			self::fail('Expected the archive to be refused.');
		} catch (RuntimeException $e) {
			self::assertSame('Moodle backup archive exceeds maximum allowed uncompressed size (268435456 bytes).', $e->getMessage());
		}

		self::assertSame([], array_values(array_diff((array)scandir($tmpDir), ['.', '..'])));
		$this->rrmdir($tmpDir);
	}//end testExtractRejectsAnArchiveOverTheTotalCap()

	/**
	 * An entry whose parent in the target is a symlink out of it is refused, and nothing lands outside.
	 *
	 * @return void
	 */
	public function testExtractRefusesAnEntryBehindASymlinkedParent(): void {
		$tarGz = $this->buildTarGz(['course/evil.txt' => 'payload']);
		$tmpDir = sys_get_temp_dir() . '/learniq_test_mbz_link_' . bin2hex(random_bytes(6));
		$outside = sys_get_temp_dir() . '/learniq_test_mbz_outside_' . bin2hex(random_bytes(6));
		mkdir($tmpDir, 0700, true);
		mkdir($outside, 0700, true);
		symlink($outside, $tmpDir . '/course');

		try {
			(new MbzExtractor())->extract($tarGz, $tmpDir);
			self::fail('Expected the entry to be refused.');
		} catch (RuntimeException $e) {
			self::assertSame("Moodle backup entry 'course/evil.txt' would extract outside the target directory (tar-slip attack).", $e->getMessage());
		} finally {
			unlink($tmpDir . '/course');
			self::assertFileDoesNotExist($outside . '/evil.txt');
			$this->rrmdir($outside);
			$this->rrmdir($tmpDir);
		}
	}//end testExtractRefusesAnEntryBehindASymlinkedParent()
}//end class
