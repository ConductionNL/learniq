<?php

/**
 * Tests for CourseEvaluationResponseBuilder: checking answers and building the response.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/course-evaluation-answering/spec.md#requirement-learner-answers-an-evaluation
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CourseEvaluationResponseBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CourseEvaluationResponseBuilder.
 */
#[CoversClass(\OCA\Learniq\Service\CourseEvaluationResponseBuilder::class)]
class CourseEvaluationResponseBuilderTest extends TestCase {

	/**
	 * A rating answer is a whole number from 1 to 5, given as number or numeric string.
	 *
	 * @param mixed $given    The value a learner gave.
	 * @param bool  $accepted Whether it counts as an answer.
	 *
	 * @return void
	 */
	#[DataProvider('ratingValues')]
	public function testRatingMustBeAWholeNumberFromOneToFive(mixed $given, bool $accepted): void {
		$checked = (new CourseEvaluationResponseBuilder())->checkAnswers(
			questions: [['questionId' => 'q1', 'kind' => 'likert-5', 'required' => true]],
			given: ['q1' => $given]
		);

		if ($accepted === true) {
			$this->assertSame(expected: [['questionId' => 'q1', 'ratingValue' => (int)$given]], actual: $checked['answers']);
			$this->assertSame(expected: [], actual: $checked['missing']);
			return;
		}

		$this->assertSame(expected: [], actual: $checked['answers']);
		$this->assertSame(expected: ['q1'], actual: $checked['missing']);
	}//end testRatingMustBeAWholeNumberFromOneToFive()

	/**
	 * Values for the rating test.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function ratingValues(): array {
		return [
			'lowest'         => [1, true],
			'highest'        => [5, true],
			'numeric string' => ['3', true],
			'whole float'    => [4.0, true],
			'zero'           => [0, false],
			'above five'     => [6, false],
			'fraction'       => [2.5, false],
			'text'           => ['great', false],
			'null'           => [null, false],
		];
	}//end ratingValues()

	/**
	 * A free-text answer is a trimmed non-empty string; a blank or non-string one is not an answer.
	 *
	 * @return void
	 */
	public function testFreeTextIsTrimmedAndMustNotBeBlank(): void {
		$builder   = new CourseEvaluationResponseBuilder();
		$questions = [['questionId' => 'q2', 'kind' => 'free-text']];

		$this->assertSame(
			expected: [['questionId' => 'q2', 'textValue' => 'Clear lessons']],
			actual: $builder->checkAnswers(questions: $questions, given: ['q2' => '  Clear lessons '])['answers']
		);
		$this->assertSame(expected: [], actual: $builder->checkAnswers(questions: $questions, given: ['q2' => "  \n"])['answers']);
		$this->assertSame(expected: [], actual: $builder->checkAnswers(questions: $questions, given: ['q2' => 4])['answers']);
	}//end testFreeTextIsTrimmedAndMustNotBeBlank()

	/**
	 * Only a required question without a valid answer is missing; an optional one is left out silently.
	 *
	 * @return void
	 */
	public function testOnlyRequiredQuestionsCanBeMissing(): void {
		$checked = (new CourseEvaluationResponseBuilder())->checkAnswers(
			questions: [
				['questionId' => 'q1', 'kind' => 'likert-5', 'required' => true],
				['questionId' => 'q2', 'kind' => 'free-text', 'required' => false],
				['questionId' => 'q3', 'kind' => 'free-text'],
			],
			given: []
		);

		$this->assertSame(expected: ['q1'], actual: $checked['missing']);
		$this->assertSame(expected: [], actual: $checked['answers']);
	}//end testOnlyRequiredQuestionsCanBeMissing()

	/**
	 * Answers to questions the campaign does not ask are dropped, and malformed questions are skipped.
	 *
	 * @return void
	 */
	public function testUnaskedAnswersAndMalformedQuestionsAreIgnored(): void {
		$checked = (new CourseEvaluationResponseBuilder())->checkAnswers(
			questions: ['not-a-question', ['kind' => 'likert-5'], ['questionId' => '', 'kind' => 'likert-5'], ['questionId' => 'q1', 'kind' => 'likert-5']],
			given: ['q1' => 5, 'q9' => 5, '' => 5]
		);

		$this->assertSame(expected: [['questionId' => 'q1', 'ratingValue' => 5]], actual: $checked['answers']);
		$this->assertSame(expected: [], actual: $checked['missing']);
	}//end testUnaskedAnswersAndMalformedQuestionsAreIgnored()

	/**
	 * A question of an unknown kind never gets an answer, even a required one.
	 *
	 * @return void
	 */
	public function testUnknownKindIsNeverAnswered(): void {
		$checked = (new CourseEvaluationResponseBuilder())->checkAnswers(
			questions: [['questionId' => 'q1', 'kind' => 'ranking', 'required' => true]],
			given: ['q1' => 3]
		);

		$this->assertSame(expected: [], actual: $checked['answers']);
		$this->assertSame(expected: ['q1'], actual: $checked['missing']);
	}//end testUnknownKindIsNeverAnswered()

	/**
	 * The payload copies the invitation's scope, is a draft, names no learner, and scores by the last rating.
	 *
	 * @return void
	 */
	public function testPayloadCarriesTheScopeAndTheLastRatingAsOverall(): void {
		$answers = [
			['questionId' => 'q1', 'ratingValue' => 2],
			['questionId' => 'q2', 'textValue' => 'Fine'],
			['questionId' => 'q3', 'ratingValue' => 4],
			['questionId' => 'q4', 'textValue' => 'Thanks'],
		];

		$payload = (new CourseEvaluationResponseBuilder())->responsePayload(
			invitation: [
				'campaignId'   => 'camp-1',
				'courseId'     => 'course-1',
				'cohortId'     => 'cohort-1',
				'academicYear' => '2026-2027',
				'period'       => 'P1',
				'tenant_id'    => 't1',
				'learnerId'    => 'anna',
			],
			answers: $answers
		);

		$this->assertSame(
			expected: [
				'campaignId'   => 'camp-1',
				'courseId'     => 'course-1',
				'cohortId'     => 'cohort-1',
				'academicYear' => '2026-2027',
				'period'       => 'P1',
				'overallScore' => 4.0,
				'answers'      => $answers,
				'lifecycle'    => 'draft',
				'tenant_id'    => 't1',
			],
			actual: $payload
		);
		$this->assertArrayNotHasKey(key: 'learnerId', array: $payload);
	}//end testPayloadCarriesTheScopeAndTheLastRatingAsOverall()

	/**
	 * With no rating the overall score is null, and a bare invitation gives empty scope strings.
	 *
	 * @return void
	 */
	public function testPayloadWithoutRatingsOrScope(): void {
		$payload = (new CourseEvaluationResponseBuilder())->responsePayload(
			invitation: [],
			answers: [['questionId' => 'q1', 'textValue' => 'Fine']]
		);

		$this->assertNull(actual: $payload['overallScore']);
		$this->assertNull(actual: $payload['cohortId']);
		$this->assertSame(expected: '', actual: $payload['campaignId']);
		$this->assertSame(expected: '', actual: $payload['tenant_id']);
		$this->assertSame(expected: 'draft', actual: $payload['lifecycle']);
	}//end testPayloadWithoutRatingsOrScope()
}//end class
