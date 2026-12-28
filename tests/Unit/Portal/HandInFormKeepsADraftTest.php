<?php

/**
 * The hand-in form hands in at once or keeps a draft, with an optional explanation (vaartveld/HandIn).
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-hand-in-form-hands-in-at-once-or-keeps-a-draft
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalContributionProvider;
use OCA\Learniq\Portal\PortalLabelTranslator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The pupil's createSubmission action beside board vaartveld/HandIn.
 */
#[CoversNothing]
class HandInFormKeepsADraftTest extends TestCase {

	/**
	 * The pupil's action by id.
	 *
	 * @param string $id The action id.
	 *
	 * @return array<string, mixed>
	 */
	private function studentAction(string $id): array {
		$manifest = (new PortalContributionProvider())->getContribution(['audience' => 'student']);
		foreach ($manifest['actions'] as $action) {
			if (($action['id'] ?? null) === $id) {
				return $action;
			}
		}

		self::fail(message: 'no action '.$id);
	}//end studentAction()

	/**
	 * "Inleveren" runs handIn on the new draft; "Bewaren als concept" keeps it.
	 *
	 * @return void
	 */
	public function testTheFormHandsInOrKeepsADraft(): void {
		$action = $this->studentAction(id: 'createSubmission');

		self::assertSame(expected: 'Hand in', actual: $action['submitLabel']);
		self::assertSame(
			expected: [
				'action' => 'handIn',
				'collection' => 'studentSubmissions',
				'skipLabel' => 'Keep as draft',
				'note' => 'After Hand in, your teacher sees your work at once. Only you see a draft, until you hand it in.',
			],
			actual: $action['followUp']
		);

		// The follow-up names a row action of the same manifest, on the collection that offers it.
		$handIn = $this->studentAction(id: 'handIn');
		self::assertSame(expected: 'submissionId', actual: $handIn['rowField']);
		$manifest = (new PortalContributionProvider())->getContribution(['audience' => 'student']);
		$collections = array_column($manifest['collections'], null, 'id');
		self::assertContains(needle: 'handIn', haystack: $collections['studentSubmissions']['rowActions']);
		self::assertSame(expected: $action['schema'], actual: $collections['studentSubmissions']['schema']);
	}//end testTheFormHandsInOrKeepsADraft()

	/**
	 * "Toelichting": an optional note she writes with her work, and reads back on her hand-in.
	 *
	 * @return void
	 */
	public function testSheMayWriteAnExplanation(): void {
		$action = $this->studentAction(id: 'createSubmission');

		self::assertContains(needle: 'learnerNote', haystack: $action['fields']);
		self::assertSame(expected: 'Explanation', actual: $action['fieldConfigs']['learnerNote']['label']);
		self::assertFalse(condition: $action['fieldConfigs']['learnerNote']['required']);

		$register = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/learniq_register.json'), true);
		$note = $register['components']['schemas']['Submission']['properties']['learnerNote'];
		self::assertSame(expected: 'string', actual: $note['type']);
		self::assertSame(expected: 2000, actual: $note['maxLength']);
	}//end testSheMayWriteAnExplanation()

	/**
	 * The second button and the note are read in the reader's language; the ids stay.
	 *
	 * @return void
	 */
	public function testTheFollowUpIsTranslatedButItsIdsStay(): void {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'NL:'.$text);

		$out = (new PortalLabelTranslator(l10n: $l10n))->translate(
			manifest: ['followUp' => ['action' => 'handIn', 'collection' => 'studentSubmissions', 'skipLabel' => 'Keep as draft', 'note' => 'A note.']]
		);

		self::assertSame(
			expected: ['action' => 'handIn', 'collection' => 'studentSubmissions', 'skipLabel' => 'NL:Keep as draft', 'note' => 'NL:A note.'],
			actual: $out['followUp']
		);
	}//end testTheFollowUpIsTranslatedButItsIdsStay()
}//end class
