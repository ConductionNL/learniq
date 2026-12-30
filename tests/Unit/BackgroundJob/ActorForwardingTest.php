<?php

/**
 * The actor forwarding bundle hands the four services it was built with to
 * OpenRegister's ActorForwardedJob, unchanged, and nothing swaps them later.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\BackgroundJob;

use Error;
use OCA\Learniq\BackgroundJob\ActorForwarding;
use OCA\OpenRegister\Service\OrganisationService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ActorForwarding.
 */
class ActorForwardingTest extends TestCase {

	/**
	 * Build the bundle from four fresh doubles.
	 *
	 * @return array{0: ActorForwarding, 1: ITimeFactory, 2: IUserSession, 3: IUserManager, 4: OrganisationService}
	 */
	private function forwarding(): array {
		$time = $this->createMock(originalClassName: ITimeFactory::class);
		$userSession = $this->createMock(originalClassName: IUserSession::class);
		$userManager = $this->createMock(originalClassName: IUserManager::class);
		$organisation = $this->createMock(originalClassName: OrganisationService::class);

		return [
			new ActorForwarding(time: $time, userSession: $userSession, userManager: $userManager, organisation: $organisation),
			$time,
			$userSession,
			$userManager,
			$organisation,
		];
	}//end forwarding()

	/**
	 * Each service comes back as the very instance it was built with.
	 *
	 * @return void
	 */
	public function testHandsOnTheServicesItWasBuiltWith(): void {
		[$forwarding, $time, $userSession, $userManager, $organisation] = $this->forwarding();

		$this->assertSame(expected: $time, actual: $forwarding->time);
		$this->assertSame(expected: $userSession, actual: $forwarding->userSession);
		$this->assertSame(expected: $userManager, actual: $forwarding->userManager);
		$this->assertSame(expected: $organisation, actual: $forwarding->organisation);
	}//end testHandsOnTheServicesItWasBuiltWith()

	/**
	 * The user session cannot be swapped once the bundle is made.
	 *
	 * @return void
	 */
	public function testServicesCannotBeSwappedAfterwards(): void {
		[$forwarding] = $this->forwarding();

		$this->expectException(exception: Error::class);
		$forwarding->userSession = $this->createMock(originalClassName: IUserSession::class);
	}//end testServicesCannotBeSwappedAfterwards()
}//end class
