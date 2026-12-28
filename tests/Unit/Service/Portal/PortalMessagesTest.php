<?php

/**
 * Tests for PortalMessages: a refusal reason worded for the pupil.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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
 * @spec openspec/specs/assessment/spec.md#requirement-a-portal-attempt-follows-every-test-rule-inside-the-endpoints
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\PortalMessages;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\Portal\PortalMessages::class)]
class PortalMessagesTest extends TestCase {

	/**
	 * A reason is translated in the pupil's own language; an unknown reason
	 * falls back to "not available".
	 *
	 * @return void
	 */
	public function testAReasonIsWordedInThePupilsLanguage(): void {
		$user = $this->createMock(IUser::class);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);
		$factory = $this->createMock(IFactory::class);
		$factory->method('getUserLanguage')->with($user)->willReturn('nl');
		$factory->expects(self::exactly(2))->method('get')->with('learniq', 'nl')->willReturn($l10n);
		$messages = new PortalMessages(l10nFactory: $factory);

		self::assertSame('nl:This test is closed.', $messages->message(reason: 'closed', user: $user));
		self::assertSame('nl:This test is not open for you right now.', $messages->message(reason: 'no-such-reason', user: $user));
	}//end testAReasonIsWordedInThePupilsLanguage()
}//end class
