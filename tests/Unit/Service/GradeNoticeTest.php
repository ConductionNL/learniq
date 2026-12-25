<?php

/**
 * Unit tests for GradeNotice: the line and text of a pupil's new-grade message.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-a-new-grade-of-hers-in-her-messages
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\GradeNotice;
use PHPUnit\Framework\TestCase;

/**
 * GradeNotice words the message as the board draws it.
 */
class GradeNoticeTest extends TestCase {

	/**
	 * The board's line and text (vaartveld/Berichten).
	 *
	 * @return void
	 */
	public function testTheBoardsMessage(): void {
		self::assertSame('Je cijfer voor de leestoets Engels staat erin', (new GradeNotice())->subject(componentLabel: 'Leestoets', courseName: 'Engels'));
		self::assertSame(
			'Je hebt een 6,9. Je gemiddelde voor Engels is nu 7,1.',
			(new GradeNotice())->text(value: 6.9, average: 7.08, courseName: 'Engels', scaleKind: 'numeric')
		);
	}//end testTheBoardsMessage()

	/**
	 * A longer test name is kept as the plan writes it; an abbreviation stays upper case.
	 *
	 * @return void
	 */
	public function testALongerTestNameAndAnAbbreviation(): void {
		self::assertSame('Je cijfer voor SO hoofdstuk 3 (Wiskunde A) staat erin', (new GradeNotice())->subject(componentLabel: 'SO hoofdstuk 3', courseName: 'Wiskunde A'));
		self::assertSame('Je cijfer voor de PO Engels staat erin', (new GradeNotice())->subject(componentLabel: 'PO', courseName: 'Engels'));
		self::assertSame('Je cijfer voor Engels staat erin', (new GradeNotice())->subject(componentLabel: '', courseName: 'Engels'));
		self::assertSame('Je nieuwe cijfer staat erin', (new GradeNotice())->subject(componentLabel: '', courseName: ''));
		self::assertSame('Je cijfer voor de leestoets staat erin', (new GradeNotice())->subject(componentLabel: 'Leestoets', courseName: ''));
	}//end testALongerTestNameAndAnAbbreviation()

	/**
	 * A judgement in words names no number; a missing average leaves its sentence out.
	 *
	 * @return void
	 */
	public function testWordsAndAMissingAverage(): void {
		self::assertSame('Je leest je beoordeling bij Cijfers.', (new GradeNotice())->text(value: 2, average: null, courseName: 'CKV', scaleKind: 'band'));
		self::assertSame('Je leest je beoordeling bij Cijfers.', (new GradeNotice())->text(value: null, average: 7.0, courseName: 'Engels', scaleKind: ''));
		self::assertSame('Je hebt een 5,5.', (new GradeNotice())->text(value: 5.5, average: null, courseName: 'Engels', scaleKind: ''));
	}//end testWordsAndAMissingAverage()
}//end class
