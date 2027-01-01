<?php

/**
 * StudentFlowActions: the learner-flow actions the portal lists and the blocks of the Documents page.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ExcuseAttachmentField;
use OCA\Learniq\Portal\LearnerDocuments;
use OCA\Learniq\Portal\StudentFlowActions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(StudentFlowActions::class)]
final class StudentFlowActionsTest extends TestCase {

	/**
	 * The listed actions keyed by their id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function byId(): array {
		$byId = [];
		foreach ((new StudentFlowActions())->actions() as $action) {
			$byId[$action['id']] = $action;
		}

		return $byId;
	}//end byId()

	/**
	 * The actions come in the order the portal lists them.
	 *
	 * @return void
	 */
	public function testTheActionsAreListedInThePortalOrder(): void {
		$ids = array_column(array: (new StudentFlowActions())->actions(), column_key: 'id');

		$this->assertSame(expected: ['checkIn', 'requestProofOfEnrolment', 'requestResultsOverview', 'uploadStudentDocument'], actual: $ids);
		$this->assertSame(expected: StudentFlowActions::UPLOAD_ACTION, actual: $ids[3]);
	}//end testTheActionsAreListedInThePortalOrder()

	/**
	 * Check-in forwards only the code, scoped to the learner.
	 *
	 * @return void
	 */
	public function testCheckInForwardsOnlyTheCodeScopedToTheLearner(): void {
		$checkIn = $this->byId()['checkIn'];

		$this->assertSame(expected: 'endpoint-forward', actual: $checkIn['type']);
		$this->assertSame(expected: 'POST', actual: $checkIn['method']);
		$this->assertSame(expected: '/apps/learniq/api/portal/check-in', actual: $checkIn['endpoint']);
		$this->assertSame(expected: ['code'], actual: $checkIn['fields']);
		$this->assertSame(expected: 'learnerRef', actual: $checkIn['subjectField']);
		$this->assertSame(expected: 'learnerRef', actual: $checkIn['scopeClaim']);
	}//end testCheckInForwardsOnlyTheCodeScopedToTheLearner()

	/**
	 * The two request actions ask for nothing and name the enrolment so the site reads it again.
	 *
	 * @return void
	 */
	public function testTheTwoRequestActionsAskNothingAndRefreshTheEnrolments(): void {
		$byId = $this->byId();

		foreach (['requestProofOfEnrolment' => 'proof-of-enrolment', 'requestResultsOverview' => 'results-overview'] as $id => $path) {
			$this->assertSame(expected: '/apps/learniq/api/portal/'.$path, actual: $byId[$id]['endpoint']);
			$this->assertSame(expected: [], actual: $byId[$id]['fields']);
			$this->assertSame(expected: 'learniq', actual: $byId[$id]['register']);
			$this->assertSame(expected: 'enrolment', actual: $byId[$id]['schema']);
			$this->assertSame(expected: 'learnerRef', actual: $byId[$id]['scopeClaim']);
			$this->assertNotSame(expected: '', actual: $byId[$id]['successMessage']);
		}
	}//end testTheTwoRequestActionsAskNothingAndRefreshTheEnrolments()

	/**
	 * The upload creates a learner document and needs a file.
	 *
	 * @return void
	 */
	public function testUploadCreatesALearnerDocumentWithARequiredFile(): void {
		$upload = $this->byId()[StudentFlowActions::UPLOAD_ACTION];

		$this->assertSame(expected: 'create', actual: $upload['type']);
		$this->assertSame(expected: LearnerDocuments::OWN_SCHEMA, actual: $upload['schema']);
		$this->assertSame(expected: 'learnerRef', actual: $upload['scopeField']);
		$this->assertSame(expected: ['title', 'note', 'attachmentRef'], actual: $upload['fields']);
		$this->assertTrue(condition: $upload['fieldConfigs']['title']['required']);
		$this->assertFalse(condition: $upload['fieldConfigs']['note']['required']);

		$file = $upload['fieldConfigs']['attachmentRef'];
		$this->assertSame(expected: 'file', actual: $file['type']);
		$this->assertTrue(condition: $file['required']);
		$this->assertFalse(condition: $file['multiple']);
		$this->assertSame(expected: ExcuseAttachmentField::ACCEPT, actual: $file['accept']);
		$this->assertSame(expected: ExcuseAttachmentField::MAX_SIZE_MB, actual: $file['maxSizeMb']);
	}//end testUploadCreatesALearnerDocumentWithARequiredFile()

	/**
	 * Every block of the Documents page points at an action the portal lists.
	 *
	 * @return void
	 */
	public function testTheDocumentsPageBlocksPointAtListedActions(): void {
		$blocks = (new StudentFlowActions())->documentBlocks();
		$byId = $this->byId();

		$this->assertSame(
			expected: ['requestProofOfEnrolment', 'requestResultsOverview', StudentFlowActions::UPLOAD_ACTION],
			actual: array_column(array: $blocks, column_key: 'action')
		);
		foreach ($blocks as $block) {
			$this->assertSame(expected: 'action', actual: $block['type']);
			$this->assertArrayHasKey(key: $block['action'], array: $byId);
		}
	}//end testTheDocumentsPageBlocksPointAtListedActions()
}//end class
