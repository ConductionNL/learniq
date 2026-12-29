<?php

/**
 * The token that gives a user's timetable feed link; only its hash is stored.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/attendance-timetable-calendar-feed/specs/timetable-calendar-feed/spec.md#requirement-revoking-the-feed-address
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\TimetableFeedTokenService;
use OCP\Config\IUserConfig;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\TimetableFeedTokenService::class)]
class TimetableFeedTokenServiceTest extends TestCase {

	/**
	 * What the user config holds, by user id.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The flags the last value was stored with.
	 *
	 * @var int|null
	 */
	private ?int $flags = null;

	/**
	 * A service over an in-memory user config and a random source that always gives the same token.
	 *
	 * @param string $token The token the random source gives.
	 *
	 * @return TimetableFeedTokenService
	 */
	private function service(string $token=''): TimetableFeedTokenService {
		if ($token === '') {
			$token = str_repeat('ab12', 16);
		}

		$this->stored = [];
		$config = $this->createMock(originalClassName: IUserConfig::class);
		$config->method('setValueString')->willReturnCallback(
			function (string $uid, string $app, string $key, string $value, bool $lazy=false, int $flags=0): bool {
				$this->stored[$uid] = $value;
				$this->flags = $flags;
				return true;
			}
		);
		$config->method('getValueString')->willReturnCallback(
			fn (string $uid, string $app, string $key, string $default=''): string => ($this->stored[$uid] ?? $default)
		);
		$config->method('deleteUserConfig')->willReturnCallback(
			function (string $uid): void {
				unset($this->stored[$uid]);
			}
		);
		$config->method('searchUsersByValueString')->willReturnCallback(
			function (string $app, string $key, string $value): \Generator {
				foreach (array_keys(array_filter($this->stored, static fn (string $hash): bool => $hash === $value)) as $uid) {
					yield (string)$uid;
				}
			}
		);

		$random = $this->createMock(originalClassName: ISecureRandom::class);
		$random->method('generate')->willReturn($token);

		return new TimetableFeedTokenService($config, $random);
	}//end service()

	/**
	 * Issuing gives the token, stores only its hash, indexed, and the user then has a link.
	 *
	 * @return void
	 */
	public function testIssuingStoresOnlyTheHash(): void {
		$service = $this->service();
		$this->assertFalse($service->exists('anna'));

		$token = $service->issue('anna');

		$this->assertMatchesRegularExpression(TimetableFeedTokenService::TOKEN_PATTERN, $token);
		$this->assertSame(hash('sha256', $token), $this->stored['anna']);
		$this->assertNotSame($token, $this->stored['anna']);
		$this->assertSame(IUserConfig::FLAG_INDEXED, $this->flags);
		$this->assertTrue($service->exists('anna'));
	}//end testIssuingStoresOnlyTheHash()

	/**
	 * The token finds its user, and revoking removes the link.
	 *
	 * @return void
	 */
	public function testTheTokenFindsItsUserUntilItIsRevoked(): void {
		$service = $this->service();
		$token = $service->issue('anna');

		$this->assertSame('anna', $service->userFor($token));

		$service->revoke('anna');

		$this->assertFalse($service->exists('anna'));
		$this->assertNull($service->userFor($token));
	}//end testTheTokenFindsItsUserUntilItIsRevoked()

	/**
	 * A token that is not 64 lower-case hex characters, or that nobody holds, finds no user.
	 *
	 * @return void
	 */
	public function testAMalformedOrUnknownTokenFindsNoUser(): void {
		$service = $this->service();
		$service->issue('anna');

		$this->assertNull($service->userFor('short'));
		$this->assertNull($service->userFor(strtoupper(str_repeat('ab12', 16))));
		$this->assertNull($service->userFor(str_repeat('cd34', 16)));
		$this->assertNull($service->userFor(''));
	}//end testAMalformedOrUnknownTokenFindsNoUser()

	/**
	 * A token held by two users (a collision) is trusted for neither.
	 *
	 * @return void
	 */
	public function testATokenHeldByTwoUsersFindsNoUser(): void {
		$service = $this->service();
		$token = $service->issue('anna');
		$service->issue('bram');

		$this->assertNull($service->userFor($token));
	}//end testATokenHeldByTwoUsersFindsNoUser()
}//end class
