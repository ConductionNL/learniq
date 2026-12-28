<?php

/**
 * Tests for CertificateIssueOutcome.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\ExamRegistration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#scenario-youssefs-birth-date
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\ExamRegistration;

use OCA\Learniq\Service\ExamRegistration\CertificateIssueOutcome;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The refusals and the summary of a certificate issue.
 */
#[CoversClass(\OCA\Learniq\Service\ExamRegistration\CertificateIssueOutcome::class)]
#[UsesClass(\OCA\Learniq\Support\SerialisedRow::class)]
class CertificateIssueOutcomeTest extends TestCase {

	/**
	 * The outcome under test.
	 *
	 * @var CertificateIssueOutcome
	 */
	private CertificateIssueOutcome $outcome;

	/**
	 * A fresh outcome.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->outcome = new CertificateIssueOutcome();
	}//end setUp()

	/**
	 * The summary counts the issued in the right number, those that already held one, and names who was skipped.
	 *
	 * @return void
	 */
	public function testSummaryNamesTheIssuedTheHoldersAndTheSkipped(): void {
		self::assertSame(expected: '0 certificaten uitgegeven.', actual: $this->outcome->summary(issued: 0, skipped: [], already: 0));
		self::assertSame(expected: '1 certificaat uitgegeven.', actual: $this->outcome->summary(issued: 1, skipped: [], already: 0));
		self::assertSame(
			expected: '10 certificaten uitgegeven. 2 had al een certificaat. Niet uitgegeven: Sanne de Wit (geen uitslag), '
				. 'Een deelnemer (niet geslaagd), Tim (kon niet worden ondertekend).',
			actual: $this->outcome->summary(
				issued: 10,
				skipped: [
					['learnerName' => 'Sanne de Wit', 'reason' => 'no-result'],
					['learnerName' => null, 'reason' => 'failed'],
					['learnerName' => 'Tim', 'reason' => 'unsigned'],
				],
				already: 2
			)
		);
	}//end testSummaryNamesTheIssuedTheHoldersAndTheSkipped()

	/**
	 * Results are keyed per enrolment; lines without an enrolment or a result are left out, and a later line wins.
	 *
	 * @return void
	 */
	public function testResultsKeepTheLinesWithAResultPerEnrolment(): void {
		$results = $this->outcome->results(
			lists: [
				[
					'lines' => [
						['enrolmentId' => 'e1', 'result' => 'fail'],
						['enrolmentId' => 'e2', 'result' => null],
						['enrolmentId' => '', 'result' => 'pass'],
						['result' => 'pass'],
					],
				],
				['lines' => [['enrolmentId' => 'e1', 'result' => 'pass'], ['enrolmentId' => 'e3']]],
				['title' => 'a list without lines'],
			]
		);

		self::assertSame(expected: ['e1' => ['enrolmentId' => 'e1', 'result' => 'pass']], actual: $results);
	}//end testResultsKeepTheLinesWithAResultPerEnrolment()

	/**
	 * A result line decides: only pass passes.
	 *
	 * @return void
	 */
	public function testRefusalOnAResultLine(): void {
		self::assertNull(actual: $this->outcome->refusal(enrolment: ['lifecycle' => 'failed'], line: ['result' => 'pass'], resultsKept: true));
		self::assertSame(
			expected: 'failed',
			actual: $this->outcome->refusal(enrolment: ['lifecycle' => 'completed'], line: ['result' => 'fail'], resultsKept: true)
		);
	}//end testRefusalOnAResultLine()

	/**
	 * Without a line, a day without results reads the enrolment; a day with results refuses a missing result.
	 *
	 * @return void
	 */
	public function testRefusalWithoutAResultLine(): void {
		self::assertNull(actual: $this->outcome->refusal(enrolment: ['lifecycle' => 'completed'], line: null, resultsKept: false));
		self::assertSame(
			expected: 'no-result',
			actual: $this->outcome->refusal(enrolment: ['lifecycle' => 'completed'], line: null, resultsKept: true)
		);
		self::assertSame(expected: 'failed', actual: $this->outcome->refusal(enrolment: ['lifecycle' => 'failed'], line: null, resultsKept: false));
		self::assertSame(expected: 'no-result', actual: $this->outcome->refusal(enrolment: [], line: null, resultsKept: false));
	}//end testRefusalWithoutAResultLine()

	/**
	 * A skipped participant carries the reason and a sentence, with a stand-in name when none is known.
	 *
	 * @return void
	 */
	public function testSkipSaysWhy(): void {
		self::assertSame(
			expected: ['enrolmentId' => 'e1', 'learnerName' => 'Sanne', 'reason' => 'failed', 'sentence' => 'Sanne: niet geslaagd.'],
			actual: $this->outcome->skip(enrolmentId: 'e1', name: 'Sanne', reason: 'failed')
		);
		self::assertSame(
			expected: 'Een deelnemer: geen uitslag.',
			actual: $this->outcome->skip(enrolmentId: 'e2', name: null, reason: 'no-result')['sentence']
		);
	}//end testSkipSaysWhy()

	/**
	 * The name comes from the line first, then the enrolment, trimmed; blank is none.
	 *
	 * @return void
	 */
	public function testNameOfReadsTheLineThenTheEnrolment(): void {
		self::assertSame(
			expected: 'Lijn',
			actual: $this->outcome->nameOf(enrolment: ['learnerName' => 'Inschrijving'], line: ['learnerName' => ' Lijn '])
		);
		self::assertSame(expected: 'Inschrijving', actual: $this->outcome->nameOf(enrolment: ['learnerName' => 'Inschrijving'], line: null));
		self::assertNull(actual: $this->outcome->nameOf(enrolment: ['learnerName' => '   '], line: []));
		self::assertNull(actual: $this->outcome->nameOf(enrolment: [], line: null));
	}//end testNameOfReadsTheLineThenTheEnrolment()

	/**
	 * The saved id is the answer's id, else its uuid, else the id it was saved under.
	 *
	 * @return void
	 */
	public function testSavedIdPrefersWhatTheStoreAnswered(): void {
		self::assertSame(expected: 'c-1', actual: $this->outcome->savedId(saved: ['id' => 'c-1', 'uuid' => 'u-1'], fallback: 'f'));
		self::assertSame(expected: 'u-1', actual: $this->outcome->savedId(saved: ['uuid' => 'u-1'], fallback: 'f'));
		self::assertSame(expected: 'f', actual: $this->outcome->savedId(saved: null, fallback: 'f'));
		self::assertSame(expected: 'c-2', actual: $this->outcome->savedId(saved: OrEntityFactory::make(data: ['id' => 'c-2']), fallback: 'f'));
	}//end testSavedIdPrefersWhatTheStoreAnswered()
}//end class
