<?php

/**
 * Tests for CatalogueMessages: the plain reasons for a refused sign-up or withdrawal.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Catalogue
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-signs-up-from-the-catalogue
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Catalogue;

use OCA\Learniq\Service\Catalogue\CatalogueMessages;
use OCP\IL10N;
use OCP\IUser;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CatalogueMessages.
 */
#[CoversClass(CatalogueMessages::class)]
class CatalogueMessagesTest extends TestCase {

	/**
	 * The messages for a learner whose language is Dutch; the translator marks what it translated.
	 *
	 * @param IUser|null $user The learner's account.
	 *
	 * @return CatalogueMessages
	 */
	private function messages(?IUser $user): CatalogueMessages {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);

		$factory = $this->createMock(originalClassName: IFactory::class);
		$factory->method('getUserLanguage')->with($user)->willReturn('nl');
		$factory->method('get')->with('learniq', 'nl')->willReturn($l10n);

		return new CatalogueMessages(l10nFactory: $factory);
	}//end messages()

	/**
	 * Every reason has its own plain sentence, translated in the learner's language.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function reasons(): array {
		return [
			'not found'         => ['not-found', 'This course could not be found.'],
			'closed'            => ['closed', 'This course is not open for sign-up.'],
			'already signed up' => ['already-signed-up', 'You are already signed up for this course.'],
			'not withdrawable'  => ['not-withdrawable', 'You cannot withdraw from this course. Ask your teacher.'],
			'no account'        => ['no-account', 'Your school account is not ready for this yet. Ask your school.'],
			'not a learner'     => ['not-a-learner', 'Your account has no learner profile yet. Ask your school or administrator to add one.'],
		];
	}//end reasons()

	/**
	 * A known reason gives its sentence through the translator.
	 *
	 * @param string $reason The refusal reason.
	 * @param string $text   The English sentence.
	 *
	 * @return void
	 */
	#[DataProvider('reasons')]
	public function testAReasonGivesItsTranslatedSentence(string $reason, string $text): void {
		$user = $this->createMock(originalClassName: IUser::class);

		$this->assertSame(expected: 'nl:'.$text, actual: $this->messages(user: $user)->message($reason, $user));
	}//end testAReasonGivesItsTranslatedSentence()

	/**
	 * An unknown reason reads as the course not being found, and a missing account still gets a message.
	 *
	 * @return void
	 */
	public function testAnUnknownReasonReadsAsNotFound(): void {
		$this->assertSame(expected: 'nl:This course could not be found.', actual: $this->messages(user: null)->message('nonsense', null));
	}//end testAnUnknownReasonReadsAsNotFound()
}//end class
