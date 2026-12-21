<?php
/**
 * Learniq ExamplePortalAccountRequest tests
 *
 * What an example-set portal account declares: who it is, which portal
 * audience it joins and which claims it carries.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ExamplePortalAccountRequest;
use OCA\Learniq\Portal\ExamplePortalTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the example portal account request.
 */
#[CoversClass(ExamplePortalAccountRequest::class)]
#[UsesClass(\OCA\Learniq\Portal\ExamplePortalTarget::class)]
class ExamplePortalAccountRequestTest extends TestCase {

	private function request(array $account): ExamplePortalAccountRequest {
		return new ExamplePortalAccountRequest($account, new ExamplePortalTarget('school', 'org-1'));
	}//end request()

	public function testNamedAccountTrimsUidAndAudience(): void {
		$r = $this->request(['userId' => ' anna ', 'portal' => ['audience' => ' learners ']]);
		self::assertSame('anna', $r->uid);
		self::assertSame('learners', $r->audience);
		self::assertTrue($r->isNamed());
	}//end testNamedAccountTrimsUidAndAudience()

	public function testMissingUidIsNotNamed(): void {
		self::assertFalse($this->request(['portal' => ['audience' => 'learners']])->isNamed());
	}//end testMissingUidIsNotNamed()

	public function testBlankAudienceIsNotNamed(): void {
		self::assertFalse($this->request(['userId' => 'anna', 'portal' => ['audience' => '  ']])->isNamed());
	}//end testBlankAudienceIsNotNamed()

	public function testOnlyNonEmptyStringClaimsAreKept(): void {
		$r = $this->request(['userId' => 'a', 'portal' => ['audience' => 'x', 'claims' => ['role' => 'trainer', 'empty' => '', 'num' => 5, 'list' => ['a']]]]);
		self::assertSame(['role' => 'trainer'], $r->claims);
	}//end testOnlyNonEmptyStringClaimsAreKept()

	public function testDisplayNameDefaultsToEmpty(): void {
		self::assertSame('', $this->request([])->displayName());
		self::assertSame('Anna', $this->request(['displayName' => 'Anna'])->displayName());
	}//end testDisplayNameDefaultsToEmpty()
}//end class
