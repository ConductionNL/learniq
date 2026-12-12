<?php

/**
 * Learniq MoodleQuizQuestionMapper unit tests.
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
 * @spec openspec/specs/course-management/spec.md#requirement-import-a-common-cartridge-or-moodle-course-package-into-the-course-lesson-material-hierarchy
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\MoodleQuizQuestionMapper;
use PHPUnit\Framework\TestCase;

/**
 * Tests for MoodleQuizQuestionMapper.
 */
class MoodleQuizQuestionMapperTest extends TestCase {

	private const QUESTIONS_XML = __DIR__ . '/../../fixtures/course-packages/minimal-moodle-extracted-questions.xml';

	/**
	 * Copy the fixture's question-bank XML out to a standalone path (the
	 * mapper reads a plain file path, independent of the `.mbz` archive).
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		$mbzExtractPath = sys_get_temp_dir() . '/learniq_test_quizmap_' . bin2hex(random_bytes(6));
		(new \OCA\Learniq\Service\MbzExtractor())->extract(
			__DIR__ . '/../../fixtures/course-packages/minimal-moodle.mbz',
			$mbzExtractPath
		);
		copy($mbzExtractPath . '/activities/quiz_6/questions.xml', self::QUESTIONS_XML);
		self::rrmdirStatic($mbzExtractPath);
	}//end setUpBeforeClass()

	/**
	 * Recursively remove a directory (static test cleanup helper).
	 *
	 * @param string $dir Absolute path.
	 *
	 * @return void
	 */
	private static function rrmdirStatic(string $dir): void {
		if (is_dir($dir) === false) {
			return;
		}

		foreach ((array)scandir($dir) as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}

			$path = $dir . '/' . $item;
			if (is_dir($path) === true) {
				self::rrmdirStatic($path);
				continue;
			}

			unlink($path);
		}

		rmdir($dir);
	}//end rrmdirStatic()

	/**
	 * Remove the standalone fixture copy after all tests.
	 *
	 * @return void
	 */
	public static function tearDownAfterClass(): void {
		@unlink(self::QUESTIONS_XML);
	}//end tearDownAfterClass()

	/**
	 * Each of the four supported Moodle question subtypes produces a correct
	 * `Item`-shaped data array.
	 *
	 * @return void
	 */
	public function testSupportedSubtypesProduceCorrectItems(): void {
		$mapper = new MoodleQuizQuestionMapper();
		$rows = $mapper->mapQuestions(self::QUESTIONS_XML, 'bank-1', 'tenant-1');

		self::assertCount(5, $rows, 'Fixture has 5 questions: 4 supported + 1 unsupported.');

		$byTitle = [];
		foreach ($rows as $row) {
			$byTitle[$row['title']] = $row;
		}

		// Single-answer multichoice.
		$single = $byTitle['Single answer question'];
		self::assertSame('imported', $single['outcome']);
		self::assertSame('choice', $single['itemData']['interactionType']);
		self::assertSame('4', $single['itemData']['correctResponse']);
		self::assertSame(1.0, $single['itemData']['maxScore']);
		self::assertSame('bank-1', $single['itemData']['itemBankId']);
		self::assertSame('tenant-1', $single['itemData']['tenant_id']);

		// Multi-answer multichoice.
		$multi = $byTitle['Multi answer question'];
		self::assertSame('imported', $multi['outcome']);
		self::assertSame('choice', $multi['itemData']['interactionType']);
		self::assertSame(['2', '3'], $multi['itemData']['correctResponse']);

		// Short answer.
		$short = $byTitle['Short answer question'];
		self::assertSame('imported', $short['outcome']);
		self::assertSame('textEntry', $short['itemData']['interactionType']);
		self::assertSame('Paris', $short['itemData']['correctResponse']);

		// Essay.
		$essay = $byTitle['Essay question'];
		self::assertSame('imported', $essay['outcome']);
		self::assertSame('extendedText', $essay['itemData']['interactionType']);
		self::assertNull($essay['itemData']['correctResponse']);
	}//end testSupportedSubtypesProduceCorrectItems()

	/**
	 * A mapped question is QTI 2.1 markup, labelled QTI 2.1. Red before the
	 * fix: the mapper stamped the QTI 3.0 namespace on it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-a-moodle-quiz-question-becomes-a-qti-21-item
	 */
	public function testAMappedQuestionIsLabelledQti21(): void {
		$rows = (new MoodleQuizQuestionMapper())->mapQuestions(self::QUESTIONS_XML, 'bank-1', 'tenant-1');

		$single = array_values(array_filter($rows, static fn (array $row): bool => $row['title'] === 'Single answer question'))[0];
		$body = $single['itemData']['qtiBody'];

		self::assertStringContainsString('<assessmentItem xmlns="http://www.imsglobal.org/xsd/imsqti_v2p1"', $body);
		self::assertStringContainsString('<simpleChoice ', $body);
		self::assertStringNotContainsString('v3p0', $body);
	}//end testAMappedQuestionIsLabelledQti21()

	/**
	 * An unsupported subtype (drag-and-drop) produces a `dropped` descriptor,
	 * never a partially-correct `Item`.
	 *
	 * @return void
	 */
	public function testUnsupportedSubtypeProducesDroppedDescriptorNotAMalformedItem(): void {
		$mapper = new MoodleQuizQuestionMapper();
		$rows = $mapper->mapQuestions(self::QUESTIONS_XML, 'bank-1', 'tenant-1');

		$byTitle = [];
		foreach ($rows as $row) {
			$byTitle[$row['title']] = $row;
		}

		$dragDrop = $byTitle['Drag and drop question'];
		self::assertSame('dropped', $dragDrop['outcome']);
		self::assertNull($dragDrop['itemData']);
		self::assertSame('ddwtos', $dragDrop['moodleQuestionType']);
		self::assertStringContainsString('ddwtos', $dragDrop['reason']);
	}//end testUnsupportedSubtypeProducesDroppedDescriptorNotAMalformedItem()

	/**
	 * A missing question bank, or one that is not XML, maps to no questions.
	 *
	 * @return void
	 */
	public function testAMissingOrUnreadableQuestionBankMapsToNothing(): void {
		$mapper = new MoodleQuizQuestionMapper();
		self::assertSame([], $mapper->mapQuestions(sys_get_temp_dir() . '/learniq_no_such_questions_' . bin2hex(random_bytes(4)) . '.xml', 'bank-1'));

		$broken = (string)tempnam(sys_get_temp_dir(), 'learniq_quizmap_broken_');
		file_put_contents($broken, '<question_categories><question>');
		try {
			self::assertSame([], $mapper->mapQuestions($broken, 'bank-1'));
		} finally {
			unlink($broken);
		}
	}//end testAMissingOrUnreadableQuestionBankMapsToNothing()
}//end class
