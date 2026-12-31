<?php

/**
 * The guardian's overview shows no task block when no conference round is open.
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
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-overview-puts-open-tasks-first
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ParentPortalCollections;
use OCA\Learniq\Portal\PortalContributionProvider;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * With no round in `booking-open`, nothing feeds the overview's task block.
 */
#[CoversNothing]
class GuardianNoOpenRoundTaskTest extends TestCase {

	private const CHILD_JOIN = [
		'schema' => 'learner-profile',
		'scopeField' => 'guardianRefs',
		'targetField' => 'id',
		'match' => 'scopeField',
	];

	/**
	 * The task block lists only open invitations and rounds in `booking-open`,
	 * and carries no placeholder of its own, so an empty list shows no block.
	 *
	 * @return void
	 */
	public function testNoOpenRoundLeavesTheTaskBlockWithNothingToShow(): void {
		$manifest = (new PortalContributionProvider())->getContribution(['audience' => 'parent']);
		$overview = null;
		foreach ($manifest['pages'] as $page) {
			if (($page['id'] ?? null) === 'parentOverview') {
				$overview = $page;
			}
		}

		$this->assertNotNull(actual: $overview, message: 'the guardian has an overview page');
		$tasks = $overview['blocks'][1];
		$this->assertSame(expected: 'tasks', actual: $tasks['type']);
		$this->assertSame(expected: 'parentConferenceInvitations', actual: $tasks['collection']);

		// Nothing in the block stands in for "no rows": no empty text, no always-on flag.
		foreach (['empty', 'emptyText', 'whenEmpty', 'alwaysShow'] as $key) {
			$this->assertArrayNotHasKey(key: $key, array: $tasks, message: "the task block must not declare '$key'");
		}

		$collections = array_column((new ParentPortalCollections())->conferenceCollections(childJoin: self::CHILD_JOIN), null, 'id');
		$this->assertSame(expected: ['status' => 'open'], actual: $collections['parentConferenceInvitations']['filter']);
		$this->assertSame(expected: ['lifecycle' => 'booking-open'], actual: $collections['parentConferenceRounds']['filter']);
		$this->assertFalse(condition: $collections['parentConferenceInvitations']['listable'], message: 'an invitation is a task row, not a list');
	}//end testNoOpenRoundLeavesTheTaskBlockWithNothingToShow()
}//end class
