<?php

/**
 * Learniq ForwardedJob unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\BackgroundJob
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
 * @spec openspec/specs/progress-tracking/spec.md#requirement-the-follow-up-of-an-xapi-statement-runs-outside-the-save-that-records-it
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\BackgroundJob;

use OCA\Learniq\BackgroundJob\ActorForwarding;
use OCA\Learniq\BackgroundJob\ForwardedJob;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * A forwarded job hands its actor forwarding collaborators to OpenRegister's base.
 */
final class ForwardedJobTest extends TestCase {

	/**
	 * The clock of the forwarding and the logger reach the base job unchanged.
	 *
	 * @return void
	 */
	public function testTheForwardingClockAndTheLoggerReachTheBaseJob(): void {
		$time       = $this->createStub(type: ITimeFactory::class);
		$logger     = new NullLogger();
		$forwarding = new ActorForwarding(
			time: $time,
			userSession: $this->createStub(type: IUserSession::class),
			userManager: $this->createStub(type: IUserManager::class),
			organisation: $this->createStub(type: OrganisationService::class)
		);

		$job = new class(forwarding: $forwarding, logger: $logger) extends ForwardedJob {

			/**
			 * Nothing to run in this test.
			 *
			 * @param DeferredListenerContext $context The buffered entries.
			 *
			 * @return void
			 */
			protected function runDeferred(DeferredListenerContext $context): void {
			}//end runDeferred()

			/**
			 * The clock the base keeps.
			 *
			 * @return ITimeFactory
			 */
			public function clock(): ITimeFactory {
				return $this->time;
			}//end clock()

			/**
			 * The logger the base keeps.
			 *
			 * @return LoggerInterface
			 */
			public function log(): LoggerInterface {
				return $this->logger;
			}//end log()
		};

		self::assertSame(expected: $time, actual: $job->clock());
		self::assertSame(expected: $logger, actual: $job->log());
	}//end testTheForwardingClockAndTheLoggerReachTheBaseJob()
}//end class
