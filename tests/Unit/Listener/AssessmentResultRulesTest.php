<?php

/**
 * Unit tests for AssessmentResultIntegrityListener (learniq#948).
 *
 * AssessmentResult was `appendOnly: true`, and OpenRegister refuses EVERY update
 * on such a schema (ObjectService::saveObject throws AppendOnlyException before
 * anything else runs; the lifecycle TransitionEngine saves through the same
 * path). So a learner could not save answers or submit, and a teacher could not
 * write a manualScore or fire `grade`. These tests pin the replacement: the
 * schema is no longer append-only, and this listener keeps a finished attempt
 * immutable except for the one write a teacher needs.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\AssessmentResultRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The write rules of one AssessmentResult update, tested without the listener.
 */
#[CoversClass(AssessmentResultRules::class)]
class AssessmentResultRulesTest extends TestCase {

	/**
	 * The reason of a refusal, or null when the rule allows.
	 *
	 * @param array<string,string>|null $refusal The refusal.
	 *
	 * @return string|null The reason.
	 */
	private function reason(?array $refusal): ?string {
		return ($refusal['reason'] ?? null);
	}//end reason()

	/**
	 * The stored state is the lifecycle, or '' when none is stored.
	 *
	 * @return void
	 */
	public function testStoredStateDefaultsToEmpty(): void {
		$this->assertSame('submitted', (new AssessmentResultRules(old: ['lifecycle' => 'submitted'], new: []))->storedState());
		$this->assertSame('', (new AssessmentResultRules(old: [], new: []))->storedState());
	}//end testStoredStateDefaultsToEmpty()

	/**
	 * Only the learner who owns the attempt may change it while it is in progress.
	 *
	 * @return void
	 */
	public function testInProgressRefusesAnotherLearner(): void {
		$rules = new AssessmentResultRules(old: ['learnerId' => 'anna'], new: ['learnerId' => 'anna']);
		$this->assertSame('assessment-result-not-yours', $this->reason($rules->inProgressRefusal(uid: 'bob')));
		$this->assertNull($rules->inProgressRefusal(uid: 'anna'));
	}//end testInProgressRefusesAnotherLearner()

	/**
	 * A learner may not re-point the assessment, the learner or the tenant of their own attempt.
	 *
	 * @return void
	 */
	public function testInProgressRefusesOwnerFieldChange(): void {
		foreach (['assessmentId', 'learnerId', 'tenant_id'] as $field) {
			$stored = ['assessmentId' => 'a1', 'learnerId' => 'anna', 'tenant_id' => 't1'];
			$saved  = array_merge($stored, [$field => 'changed']);
			$this->assertNull((new AssessmentResultRules(old: $stored, new: $stored))->inProgressRefusal(uid: 'anna'), $field);
			$rules = new AssessmentResultRules(old: $stored, new: $saved);
			$this->assertSame('assessment-result-not-yours', $this->reason($rules->inProgressRefusal(uid: 'anna')), $field);
		}
	}//end testInProgressRefusesOwnerFieldChange()

	/**
	 * A learner cannot carry a manual score, nor an auto score on a save that stays in progress.
	 *
	 * @return void
	 */
	public function testInProgressRefusesSelfScoring(): void {
		$old = ['learnerId' => 'anna'];
		$manual = new AssessmentResultRules(old: $old, new: $old + ['responses' => [['manualScore' => 0]]]);
		$this->assertSame('assessment-result-self-scored', $this->reason($manual->inProgressRefusal(uid: 'anna')));

		$auto = new AssessmentResultRules(old: $old, new: $old + ['lifecycle' => 'in_progress', 'responses' => [['autoScore' => 1]]]);
		$this->assertSame('assessment-result-self-scored', $this->reason($auto->inProgressRefusal(uid: 'anna')));

		$submitting = new AssessmentResultRules(old: $old, new: $old + ['lifecycle' => 'submitted', 'responses' => [['autoScore' => 1]]]);
		$this->assertNull($submitting->inProgressRefusal(uid: 'anna'), 'the submit save is where autoScores are set');

		$plain = new AssessmentResultRules(old: $old, new: $old + ['responses' => [['answer' => 'x'], 'not-a-response']]);
		$this->assertNull($plain->inProgressRefusal(uid: 'anna'));
	}//end testInProgressRefusesSelfScoring()

	/**
	 * Each frozen field of a finished attempt refuses a change; learnerId may move (learner merge).
	 *
	 * @return void
	 */
	public function testFinishedRefusesFrozenFieldButAllowsLearnerMerge(): void {
		foreach (['assessmentId', 'attemptNumber', 'drawnItemRefs', 'startedAt', 'submittedAt', 'proctoringSessionId', 'tenant_id'] as $field) {
			$rules = new AssessmentResultRules(old: [$field => 'a'], new: [$field => 'b']);
			$this->assertSame('assessment-result-answers-frozen', $this->reason($rules->finishedRefusal(state: 'submitted')), $field);
		}
		$merge = new AssessmentResultRules(old: ['learnerId' => 'anna'], new: ['learnerId' => 'merged']);
		$this->assertNull($merge->finishedRefusal(state: 'submitted'));
	}//end testFinishedRefusesFrozenFieldButAllowsLearnerMerge()

	/**
	 * Numbers compare by value and maps by content, whatever the key order or int/float type.
	 *
	 * @return void
	 */
	public function testFrozenFieldComparisonIsByValue(): void {
		$rules = new AssessmentResultRules(
			old: ['drawnItemRefs' => ['b' => 1, 'a' => ['y' => 2, 'x' => 3]], 'attemptNumber' => 1],
			new: ['drawnItemRefs' => ['a' => ['x' => 3.0, 'y' => 2], 'b' => 1.0], 'attemptNumber' => 1.0],
		);
		$this->assertNull($rules->finishedRefusal(state: 'submitted'));

		$list = new AssessmentResultRules(old: ['drawnItemRefs' => ['a', 'b']], new: ['drawnItemRefs' => ['b', 'a']]);
		$this->assertSame('assessment-result-answers-frozen', $this->reason($list->finishedRefusal(state: 'submitted')), 'a list keeps its order');
	}//end testFrozenFieldComparisonIsByValue()

	/**
	 * Adding or dropping a response of a finished attempt is refused.
	 *
	 * @return void
	 */
	public function testFinishedRefusesResponseCountChange(): void {
		$rules = new AssessmentResultRules(old: ['responses' => [['answer' => 'x']]], new: ['responses' => [['answer' => 'x'], ['answer' => 'y']]]);
		$this->assertSame('assessment-result-answers-frozen', $this->reason($rules->finishedRefusal(state: 'submitted')));
	}//end testFinishedRefusesResponseCountChange()

	/**
	 * A changed answer is refused; a changed manual score is judged on its own.
	 *
	 * @return void
	 */
	public function testFinishedRefusesChangedAnswer(): void {
		$rules = new AssessmentResultRules(old: ['responses' => [['answer' => 'x', 'manualScore' => 1]]], new: ['responses' => [['answer' => 'z', 'manualScore' => 1]]]);
		$this->assertSame('assessment-result-answers-frozen', $this->reason($rules->finishedRefusal(state: 'submitted')));
	}//end testFinishedRefusesChangedAnswer()

	/**
	 * Staff may score a submitted attempt, with a number of zero or more or null; not once graded.
	 *
	 * @return void
	 */
	public function testManualScoring(): void {
		$make = static fn (mixed $before, mixed $after): AssessmentResultRules => new AssessmentResultRules(
			old: ['responses' => [['answer' => 'x', 'manualScore' => $before]]],
			new: ['responses' => [['answer' => 'x', 'manualScore' => $after]]],
		);

		$this->assertNull($make(null, 2)->finishedRefusal(state: 'submitted'));
		$this->assertNull($make(null, '0')->finishedRefusal(state: 'submitted'), 'zero is a valid score, as a numeric string too');
		$this->assertNull($make(3, null)->finishedRefusal(state: 'submitted'), 'a score can be cleared');
		$this->assertNull($make(2, 2.0)->finishedRefusal(state: 'graded'), 'an unchanged score is no change');
		$this->assertSame('assessment-result-invalid-score', $this->reason($make(null, -1)->finishedRefusal(state: 'submitted')));
		$this->assertSame('assessment-result-invalid-score', $this->reason($make(null, 'abc')->finishedRefusal(state: 'submitted')));
		$this->assertSame('assessment-result-graded', $this->reason($make(1, 2)->finishedRefusal(state: 'graded')));
	}//end testManualScoring()

	/**
	 * Only submitted to graded is a lifecycle move after submit; everything else is final.
	 *
	 * @return void
	 */
	public function testLifecycleTransitions(): void {
		$move = static fn (string $from, ?string $to): AssessmentResultRules => new AssessmentResultRules(
			old: ['lifecycle' => $from],
			new: ($to === null) ? [] : ['lifecycle' => $to],
		);

		$this->assertNull($move('submitted', 'graded')->finishedRefusal(state: 'submitted'));
		$this->assertNull($move('submitted', 'submitted')->finishedRefusal(state: 'submitted'));
		$this->assertNull($move('graded', null)->finishedRefusal(state: 'graded'), 'no lifecycle in the save keeps the stored state');
		$this->assertSame('assessment-result-graded', $this->reason($move('graded', 'submitted')->finishedRefusal(state: 'graded')));
		$this->assertSame('assessment-result-graded', $this->reason($move('submitted', 'in_progress')->finishedRefusal(state: 'submitted')));
		$this->assertSame('assessment-result-graded', $this->reason($move('graded', 'in_progress')->finishedRefusal(state: 'graded')));
	}//end testLifecycleTransitions()
}//end class
