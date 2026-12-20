<?php

/**
 * The guard scenarios of the action-authorization spec, run over the shipped
 * seed matrix and the real CallerActionCheck.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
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
 * @spec openspec/specs/action-authorization/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\CallerActionCheck;
use OCA\Learniq\Service\ActionAuthService;
use OCP\AppFramework\Http;
use OCP\AppFramework\OCS\OCSForbiddenException;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * A member of an allowed group passes the guard, anyone else gets a 403.
 */
class ActionMatrixGuardScenariosTest extends TestCase {
	/**
	 * The matrix the shipped seed declares.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function seed(): array {
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/actions.seed.json'), true);
		self::assertIsArray($seed['actions'] ?? null);

		return $seed['actions'];
	}//end seed()

	/**
	 * The guard for a caller in the given groups, over the given matrix.
	 *
	 * Mirrors the service rule: a caller passes when one of their groups is
	 * in the action's list; the admin group always passes.
	 *
	 * @param array<string, array<int, string>> $matrix Action to allowed groups.
	 * @param array<int, string>                $groups The caller's groups.
	 *
	 * @return CallerActionCheck
	 */
	private function guard(array $matrix, array $groups): CallerActionCheck {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('caller');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$auth = $this->createMock(ActionAuthService::class);
		$auth->method('requireAction')->willReturnCallback(
			static function (IUser $user, string $action) use (&$matrix, $groups): void {
				$allowed = ($matrix[$action] ?? ['admin']);
				if (in_array('admin', $groups, true) === false && array_intersect($allowed, $groups) === []) {
					throw new OCSForbiddenException('You may not run ' . $action);
				}
			}
		);

		return new CallerActionCheck(userSession: $session, actionAuth: $auth);
	}//end guard()

	/**
	 * A member of a group the seed allows passes; a member of none is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/action-authorization/spec.md#scenario-an-allowed-group-runs-the-action
	 */
	public function testAnAllowedGroupRunsTheAction(): void {
		$seed = $this->seed();
		self::assertContains('hr', $seed['compliance.department-rollup']);

		self::assertNull($this->guard(matrix: $seed, groups: ['hr'])->refusal(action: 'compliance.department-rollup'));

		$refused = $this->guard(matrix: $seed, groups: ['learners'])->refusal(action: 'compliance.department-rollup');
		self::assertNotNull($refused);
		self::assertSame(Http::STATUS_FORBIDDEN, $refused->getStatus());
	}//end testAnAllowedGroupRunsTheAction()

	/**
	 * The audit pack is admin-only as seeded: a teacher is refused with a 403.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/action-authorization/spec.md#scenario-a-user-outside-the-actions-groups-is-refused
	 */
	public function testAUserOutsideTheGroupsIsRefused(): void {
		$seed = $this->seed();
		self::assertSame(['admin'], $seed['audit-pack.export']);

		$refused = $this->guard(matrix: $seed, groups: ['instructors'])->refusal(action: 'audit-pack.export');
		self::assertNotNull($refused);
		self::assertSame(Http::STATUS_FORBIDDEN, $refused->getStatus());

		self::assertNull($this->guard(matrix: $seed, groups: ['admin'])->refusal(action: 'audit-pack.export'));
	}//end testAUserOutsideTheGroupsIsRefused()

	/**
	 * Ticking team-leads for regulation.assign lets a team lead through, and
	 * only for that action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/action-authorization/spec.md#scenario-an-administrator-lets-team-leads-run-an-action
	 */
	public function testTickingTeamLeadsLetsThemRunTheAction(): void {
		$matrix = $this->seed();
		self::assertNotContains('team-leads', $matrix['regulation.assign']);
		self::assertNotNull($this->guard(matrix: $matrix, groups: ['team-leads'])->refusal(action: 'regulation.assign'));

		$matrix['regulation.assign'][] = 'team-leads';

		self::assertNull($this->guard(matrix: $matrix, groups: ['team-leads'])->refusal(action: 'regulation.assign'));
		self::assertNotNull($this->guard(matrix: $matrix, groups: ['team-leads'])->refusal(action: 'audit-pack.export'));
	}//end testTickingTeamLeadsLetsThemRunTheAction()
}//end class
