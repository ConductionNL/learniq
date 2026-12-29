<?php

/**
 * Learniq GuardedRead unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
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
 * @spec openspec/specs/dashboard/spec.md#requirement-a-heads-today-lists-the-pupils-to-report-to-the-attendance-officer
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use OCA\Learniq\Service\Today\GuardedRead;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for the GuardedRead trait.
 */
class GuardedReadTest extends TestCase {

	/**
	 * A class using the trait with the given logger, exposing loggedRead().
	 *
	 * @param LoggerInterface $logger The logger the trait writes to.
	 *
	 * @return object
	 */
	private function reader(LoggerInterface $logger): object {
		return new class($logger) {
			use GuardedRead;

			/**
			 * Constructor.
			 *
			 * @param LoggerInterface $logger The logger.
			 */
			public function __construct(private LoggerInterface $logger) {
			}//end __construct()

			/**
			 * The logger the trait writes to.
			 *
			 * @return LoggerInterface
			 */
			private function failureLogger(): LoggerInterface {
				return $this->logger;
			}//end failureLogger()

			/**
			 * Expose the private loggedRead().
			 *
			 * @param string   $failure What could not be read.
			 * @param callable $read    The read.
			 *
			 * @return array<string, mixed>|null
			 */
			public function read(string $failure, callable $read): ?array {
				return $this->loggedRead(failure: $failure, read: $read);
			}//end read()
		};
	}//end reader()

	/**
	 * A read that succeeds returns its result and logs nothing.
	 *
	 * @return void
	 */
	public function testASuccessfulReadReturnsItsResult(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$result = $this->reader(logger: $logger)->read('leave requests', static fn (): array => ['count' => 3]);

		$this->assertSame(expected: ['count' => 3], actual: $result);
	}//end testASuccessfulReadReturnsItsResult()

	/**
	 * A read that answers null stays null without a log line.
	 *
	 * @return void
	 */
	public function testANullReadIsNotLoggedAsAFailure(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$this->assertNull(actual: $this->reader(logger: $logger)->read('leave requests', static fn (): ?array => null));
	}//end testANullReadIsNotLoggedAsAFailure()

	/**
	 * A read that throws is logged with what failed and read as null.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedAndReadAsNull(): void {
		$exception = new RuntimeException('register unavailable');
		$logger    = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with(
				'[FirstTodayService] Could not read leave requests: {msg}',
				['msg' => 'register unavailable', 'exception' => $exception]
			);

		$result = $this->reader(logger: $logger)->read(
			'Could not read leave requests',
			static function () use ($exception): array {
				throw $exception;
			}
		);

		$this->assertNull(actual: $result);
	}//end testAFailingReadIsLoggedAndReadAsNull()

	/**
	 * An Error, not only an Exception, is caught too.
	 *
	 * @return void
	 */
	public function testAnErrorIsCaughtLikeAnException(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$result = $this->reader(logger: $logger)->read(
			'absences',
			static function (): array {
				throw new \TypeError('bad row');
			}
		);

		$this->assertNull(actual: $result);
	}//end testAnErrorIsCaughtLikeAnException()
}//end class
