<?php

/**
 * The words of the notice a pupil gets when a grade is published.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-a-new-grade-of-hers-in-her-messages
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\GradeNotice;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\GradeNotice::class)]
class GradeNoticeTest extends TestCase {

	/**
	 * A grade is written with one decimal and a comma.
	 *
	 * @return void
	 */
	public function testAMarkHasOneDecimalAndAComma(): void {
		$notice = new GradeNotice();

		$this->assertSame('7,5', $notice->mark(7.5));
		$this->assertSame('6,0', $notice->mark(6.0));
		$this->assertSame('10,0', $notice->mark(10.0));
		$this->assertSame('5,7', $notice->mark(5.66));
	}//end testAMarkHasOneDecimalAndAComma()

	/**
	 * The subject names the test and the course, as far as they are known.
	 *
	 * @return void
	 */
	public function testTheSubjectNamesTheTestAndTheCourse(): void {
		$notice = new GradeNotice();

		$this->assertSame('Je nieuwe cijfer staat erin', $notice->subject('', ''));
		$this->assertSame('Je nieuwe cijfer staat erin', $notice->subject('  ', ' '));
		$this->assertSame('Je cijfer voor Wiskunde staat erin', $notice->subject('', 'Wiskunde'));
		$this->assertSame('Je cijfer voor Hoofdstuk 3 toets (Wiskunde) staat erin', $notice->subject('Hoofdstuk 3 toets', 'Wiskunde'));
		$this->assertSame('Je cijfer voor Hoofdstuk 3 toets staat erin', $notice->subject('Hoofdstuk 3 toets', ''));
	}//end testTheSubjectNamesTheTestAndTheCourse()

	/**
	 * A one-word test gets "de" and a lower-case first letter, unless its second letter is a capital.
	 *
	 * @return void
	 */
	public function testAOneWordTestGetsAnArticle(): void {
		$notice = new GradeNotice();

		$this->assertSame('Je cijfer voor de toets Wiskunde staat erin', $notice->subject('Toets', 'Wiskunde'));
		$this->assertSame('Je cijfer voor de toets staat erin', $notice->subject('Toets', ''));
		$this->assertSame('Je cijfer voor de SO Wiskunde staat erin', $notice->subject('SO', 'Wiskunde'));
		$this->assertSame('Je cijfer voor de s Wiskunde staat erin', $notice->subject('S', 'Wiskunde'));
	}//end testAOneWordTestGetsAnArticle()

	/**
	 * The text gives the mark and, when the course and average are known, the average.
	 *
	 * @return void
	 */
	public function testTheTextGivesTheMarkAndTheAverage(): void {
		$notice = new GradeNotice();

		$this->assertSame('Je hebt een 7,5.', $notice->text(7.5, null, '', 'numeric'));
		$this->assertSame('Je hebt een 7,0. Je gemiddelde voor Wiskunde is nu 6,8.', $notice->text('7', '6.75', 'Wiskunde', ''));
		$this->assertSame('Je hebt een 7,0.', $notice->text(7, 6.8, '  ', 'numeric'));
		$this->assertSame('Je hebt een 7,0.', $notice->text(7, 'none', 'Wiskunde', 'numeric'));
	}//end testTheTextGivesTheMarkAndTheAverage()

	/**
	 * A grade that is not a number on a numeric scale sends the pupil to the grades page.
	 *
	 * @return void
	 */
	public function testAGradeThatIsNotANumberPointsToTheGradesPage(): void {
		$notice = new GradeNotice();
		$expected = 'Je leest je beoordeling bij Cijfers.';

		$this->assertSame($expected, $notice->text(7.5, 7.0, 'Wiskunde', 'letters'));
		$this->assertSame($expected, $notice->text('goed', 7.0, 'Wiskunde', 'numeric'));
		$this->assertSame($expected, $notice->text(null, null, '', ''));
	}//end testAGradeThatIsNotANumberPointsToTheGradesPage()

	/**
	 * The board's line and text (vaartveld/Berichten); the spec's e2e exclusion names this test.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-fenna-reads-her-english-reading-test
	 */
	public function testTheBoardsMessage(): void {
		$notice = new GradeNotice();

		$this->assertSame('Je cijfer voor de leestoets Engels staat erin', $notice->subject('Leestoets', 'Engels'));
		$this->assertSame('Je hebt een 6,9. Je gemiddelde voor Engels is nu 7,1.', $notice->text(6.9, 7.08, 'Engels', 'numeric'));
	}//end testTheBoardsMessage()

	/**
	 * A judgement in words names no number; a missing average leaves its sentence out. The spec's e2e exclusion names this test.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-judgement-in-words-names-no-number
	 */
	public function testWordsAndAMissingAverage(): void {
		$notice = new GradeNotice();

		$this->assertSame('Je leest je beoordeling bij Cijfers.', $notice->text(2, null, 'CKV', 'band'));
		$this->assertSame('Je leest je beoordeling bij Cijfers.', $notice->text(null, 7.0, 'Engels', ''));
		$this->assertSame('Je hebt een 5,5.', $notice->text(5.5, null, 'Engels', ''));
	}//end testWordsAndAMissingAverage()
}//end class
