<?php

/**
 * Unit tests for PortalWriteSubject.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/assignments/spec.md#requirement-a-pupil-hands-in-a-portal-draft-through-learniqs-own-endpoint
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Service\Portal\PortalWriteSubject;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Whether a portal-shaped write was made by the person it is about.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\PortalWriteSubject::class)]
class PortalWriteSubjectTest extends TestCase {

	/**
	 * The subject check with the given signed-in user and profile lookup.
	 *
	 * @param string|null           $uid     The signed-in uid, or null for nobody.
	 * @param LearnerRefResolver    $profiles The profile lookup.
	 * @param LoggerInterface|null  $logger   The logger.
	 *
	 * @return PortalWriteSubject
	 */
	private function subject(?string $uid, LearnerRefResolver $profiles, ?LoggerInterface $logger=null): PortalWriteSubject {
		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new PortalWriteSubject($profiles, $session, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end subject()

	/**
	 * Nobody signed in is the portal receiver itself; a signed-in user writes
	 * for herself only when the profile is hers.
	 *
	 * @return void
	 */
	public function testOnlyTheProfilesOwnAccountWritesForIt(): void {
		$profiles = $this->createMock(LearnerRefResolver::class);
		$profiles->method('byRef')->willReturnCallback(
			static fn (string $learnerRef): ?array => ['lp-milan' => ['ncUserId' => 'milan']][$learnerRef] ?? null
		);

		self::assertTrue($this->subject(null, $profiles)->wroteItThemselves(''));
		self::assertTrue($this->subject('milan', $profiles)->wroteItThemselves('lp-milan'));
		self::assertFalse($this->subject('ayla', $profiles)->wroteItThemselves('lp-milan'));
		self::assertFalse($this->subject('milan', $profiles)->wroteItThemselves('lp-unknown'));
		self::assertFalse($this->subject('milan', $profiles)->wroteItThemselves(''));
	}//end testOnlyTheProfilesOwnAccountWritesForIt()

	/**
	 * A lookup that fails says no and is logged.
	 *
	 * @return void
	 */
	public function testAFailingLookupSaysNo(): void {
		$profiles = $this->createMock(LearnerRefResolver::class);
		$profiles->method('byRef')->willThrowException(new RuntimeException('register offline'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())
			->method('warning')
			->with('[PortalWriteSubject] Could not check who is writing: {msg}', ['msg' => 'register offline']);

		self::assertFalse($this->subject('milan', $profiles, $logger)->wroteItThemselves('lp-milan'));
	}//end testAFailingLookupSaysNo()
}//end class
