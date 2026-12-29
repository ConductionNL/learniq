<?php

/**
 * Learniq CheckInMessages unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CheckIn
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
 * @spec openspec/specs/attendance/spec.md#requirement-a-learner-checks-in-with-the-code
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CheckIn;

use OCA\Learniq\Service\CheckIn\CheckInMessages;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

/**
 * A refused check-in gets a plain message in the learner's language, and an
 * unknown reason falls back to the not-found message.
 */
class CheckInMessagesTest extends TestCase {

	/**
	 * A messages service whose translation marks the text with the language.
	 *
	 * @param string|null $language The language the factory reports for the user.
	 *
	 * @return CheckInMessages
	 */
	private function messages(?string $language = 'nl'): CheckInMessages {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text): string => $language . ': ' . $text
		);

		$factory = $this->createMock(IFactory::class);
		$factory->method('getUserLanguage')->willReturn($language);
		$factory->method('get')->willReturnCallback(
			function (string $app, ?string $lang) use ($l10n, $language): IL10N {
				self::assertSame('learniq', $app);
				self::assertSame($language, $lang);

				return $l10n;
			}
		);

		return new CheckInMessages($factory);
	}//end messages()

	/**
	 * Each reason gives its own plain sentence.
	 *
	 * @param string $reason   The reason.
	 * @param string $expected The English source text.
	 *
	 * @return void
	 *
	 * @dataProvider reasonProvider
	 */
	public function testEachReasonHasItsOwnMessage(string $reason, string $expected): void {
		self::assertSame('nl: ' . $expected, $this->messages()->message(reason: $reason, user: null));
	}//end testEachReasonHasItsOwnMessage()

	/**
	 * Reasons and their English source text.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function reasonProvider(): array {
		return [
			'not-found'        => ['not-found', 'This check-in could not be found.'],
			'not-in-group'     => ['not-in-group', 'You are not in this lesson\'s group.'],
			'window-closed'    => ['window-closed', 'This check-in has closed.'],
			'invalid-code'     => ['invalid-code', 'This code is not valid. Check the code on the board and try again.'],
			'already-recorded' => ['already-recorded', 'Your attendance is already recorded.'],
			'no-account'       => ['no-account', 'Your school account is not ready for this yet. Ask your school.'],
		];
	}//end reasonProvider()

	/**
	 * An unknown reason reads as not found.
	 *
	 * @return void
	 */
	public function testAnUnknownReasonFallsBackToNotFound(): void {
		self::assertSame(
			'nl: This check-in could not be found.',
			$this->messages()->message(reason: 'something-else', user: null)
		);
	}//end testAnUnknownReasonFallsBackToNotFound()

	/**
	 * The language is the one of the learner's own account.
	 *
	 * @return void
	 */
	public function testTheLearnersLanguageIsUsed(): void {
		$user = $this->createMock(IUser::class);
		self::assertSame(
			'de: This check-in has closed.',
			$this->messages(language: 'de')->message(reason: 'window-closed', user: $user)
		);
	}//end testTheLearnersLanguageIsUsed()
}//end class
