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
use PHPUnit\Framework\TestCase;

/**
 * Tests for CatalogueMessages.
 */
#[CoversClass(CatalogueMessages::class)]
class CatalogueMessagesTest extends TestCase {

	/**
	 * Messages over a factory that answers the learner's language and marks what it translates.
	 *
	 * @param string $language The language the factory answers for the learner.
	 *
	 * @return CatalogueMessages
	 */
	private function messages(string $language): CatalogueMessages {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => $language.': '.$text);

		$factory = $this->createMock(IFactory::class);
		$factory->method('getUserLanguage')->willReturn($language);
		$factory->method('get')->willReturnCallback(
			function (string $app, ?string $lang) use ($l10n, $language): IL10N {
				$this->assertSame('learniq', $app);
				$this->assertSame($language, $lang);

				return $l10n;
			}
		);

		return new CatalogueMessages($factory);
	}//end messages()

	public function testEveryReasonReadsItsOwnPlainSentenceInTheLearnersLanguage(): void {
		$messages = $this->messages('nl');
		$user     = $this->createMock(IUser::class);

		$this->assertSame('nl: This course is not open for sign-up.', $messages->message('closed', $user));
		$this->assertSame('nl: You are already signed up for this course.', $messages->message('already-signed-up', $user));
		$this->assertSame('nl: You cannot withdraw from this course. Ask your teacher.', $messages->message('not-withdrawable', $user));
		$this->assertSame('nl: Your school account is not ready for this yet. Ask your school.', $messages->message('no-account', $user));
		$this->assertSame('nl: Your account has no learner profile yet. Ask your school or administrator to add one.', $messages->message('not-a-learner', $user));
	}//end testEveryReasonReadsItsOwnPlainSentenceInTheLearnersLanguage()

	public function testAnUnknownReasonReadsAsNotFoundAndNoAccountStillGetsAMessage(): void {
		$messages = $this->messages('en');

		$this->assertSame('en: This course could not be found.', $messages->message('not-found', null));
		$this->assertSame('en: This course could not be found.', $messages->message('something-else', null));
	}//end testAnUnknownReasonReadsAsNotFoundAndNoAccountStillGetsAMessage()
}//end class
