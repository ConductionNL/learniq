<?php

/**
 * Learniq check-in messages unit tests: the learner's reason for a refused check-in.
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The messages over a translation factory that marks what it translates.
 */
#[CoversClass(CheckInMessages::class)]
class CheckInMessagesTest extends TestCase {

	/**
	 * The app id and language each factory call asked for.
	 *
	 * @var list<array{0: string, 1: string|null}>
	 */
	private array $requests = [];

	/**
	 * Build the messages over a factory that answers 'nl' for every user
	 * and translates by prefixing the language.
	 *
	 * @return CheckInMessages
	 */
	private function messages(): CheckInMessages {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:' . $text);

		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('getUserLanguage')->willReturn('nl');
		$factory->method('get')->willReturnCallback(
			function (string $app, ?string $lang = null) use ($l10n): IL10N {
				$this->requests[] = [$app, $lang];
				return $l10n;
			}
		);

		return new CheckInMessages(l10nFactory: $factory);
	}//end messages()

	/**
	 * Each reason and the English text the learner reads, translated.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function reasons(): array {
		return [
			'not-found' => ['not-found', 'This check-in could not be found.'],
			'not-in-group' => ['not-in-group', 'You are not in this lesson\'s group.'],
			'window-closed' => ['window-closed', 'This check-in has closed.'],
			'invalid-code' => ['invalid-code', 'This code is not valid. Check the code on the board and try again.'],
			'already-recorded' => ['already-recorded', 'Your attendance is already recorded.'],
			'no-account' => ['no-account', 'Your school account is not ready for this yet. Ask your school.'],
		];
	}//end reasons()

	/**
	 * Every known reason gets its own text, translated through learniq's catalogue.
	 *
	 * @param string $reason   The refusal reason.
	 * @param string $expected The English source text.
	 *
	 * @return void
	 */
	#[DataProvider('reasons')]
	public function testEachReasonHasItsOwnTranslatedText(string $reason, string $expected): void {
		$message = $this->messages()->message(reason: $reason, user: $this->createMock(originalClassName: IUser::class));

		self::assertSame(expected: 'nl:' . $expected, actual: $message);
		self::assertSame(expected: [['learniq', 'nl']], actual: $this->requests);
	}//end testEachReasonHasItsOwnTranslatedText()

	/**
	 * An unknown reason falls back to the not-found text rather than failing.
	 *
	 * @return void
	 */
	public function testAnUnknownReasonReadsAsNotFound(): void {
		self::assertSame(
			expected: 'nl:This check-in could not be found.',
			actual: $this->messages()->message(reason: 'something-else', user: null)
		);
	}//end testAnUnknownReasonReadsAsNotFound()

	/**
	 * Without an account the language comes from the factory's own default for no user.
	 *
	 * @return void
	 */
	public function testNoAccountAsksTheLanguageForNoUser(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->expects(self::once())->method('getUserLanguage')->with(null)->willReturn('de');
		$factory->expects(self::once())->method('get')->with('learniq', 'de')->willReturn($l10n);

		$message = (new CheckInMessages(l10nFactory: $factory))->message(reason: 'window-closed', user: null);

		self::assertSame(expected: 'This check-in has closed.', actual: $message);
	}//end testNoAccountAsksTheLanguageForNoUser()
}//end class
