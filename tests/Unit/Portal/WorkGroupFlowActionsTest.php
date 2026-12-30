<?php
/**
 * Learniq WorkGroupFlowActions tests
 *
 * The three work group actions the student portal lists, and the routes they
 * forward to.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-joins-a-work-group-with-a-free-place
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\WorkGroupFlowActions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the work group portal actions.
 *
 * @spec openspec/specs/enrolment/spec.md#requirement-a-learner-joins-a-work-group-with-a-free-place
 */
#[CoversClass(WorkGroupFlowActions::class)]
class WorkGroupFlowActionsTest extends TestCase {

	/**
	 * The actions, keyed by their id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function actionsById(): array {
		$byId = [];
		foreach ((new WorkGroupFlowActions())->actions() as $action) {
			$byId[$action['id']] = $action;
		}

		return $byId;
	}//end actionsById()

	/**
	 * The portal lists listing, joining and leaving, in that order.
	 *
	 * @return void
	 */
	public function testActionsListWorkGroupsThenJoinThenLeave(): void {
		$ids = array_column((new WorkGroupFlowActions())->actions(), 'id');

		$this->assertSame(['listWorkGroups', 'joinWorkGroup', 'leaveWorkGroup'], $ids);
	}//end testActionsListWorkGroupsThenJoinThenLeave()

	/**
	 * Every action forwards a POST to the work group receiver, scoped to the learner.
	 *
	 * @return void
	 */
	public function testEveryActionForwardsAPostScopedToTheLearner(): void {
		$endpoints = [
			'listWorkGroups' => '/apps/learniq/api/portal/work-groups',
			'joinWorkGroup'  => '/apps/learniq/api/portal/work-groups/join',
			'leaveWorkGroup' => '/apps/learniq/api/portal/work-groups/leave',
		];

		foreach ($this->actionsById() as $id => $action) {
			$this->assertSame('endpoint-forward', $action['type'], $id);
			$this->assertSame('POST', $action['method'], $id);
			$this->assertSame('low', $action['minTrust'], $id);
			$this->assertSame('learnerRef', $action['subjectField'], $id);
			$this->assertSame('learnerRef', $action['scopeClaim'], $id);
			$this->assertSame($endpoints[$id], $action['endpoint'], $id);
		}
	}//end testEveryActionForwardsAPostScopedToTheLearner()

	/**
	 * Joining and leaving take a group id from the pupil; the list takes nothing.
	 *
	 * @return void
	 */
	public function testOnlyJoinAndLeaveAcceptTheGroupId(): void {
		$actions = $this->actionsById();

		$this->assertSame([], $actions['listWorkGroups']['fields']);
		$this->assertSame(['groupId'], $actions['joinWorkGroup']['fields']);
		$this->assertSame(['groupId'], $actions['leaveWorkGroup']['fields']);
	}//end testOnlyJoinAndLeaveAcceptTheGroupId()

	/**
	 * Each forwarded endpoint is a POST route the app registers.
	 *
	 * @return void
	 */
	public function testEveryEndpointIsARegisteredPostRoute(): void {
		$routes     = require dirname(__DIR__, 3).'/appinfo/routes.php';
		$registered = [];
		foreach ($routes['routes'] as $route) {
			if (($route['verb'] ?? '') === 'POST') {
				$registered[] = '/apps/learniq'.$route['url'];
			}
		}

		foreach ($this->actionsById() as $id => $action) {
			$this->assertContains($action['endpoint'], $registered, $id);
		}
	}//end testEveryEndpointIsARegisteredPostRoute()
}//end class
