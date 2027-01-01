<?php

/**
 * Learniq PrivacyGovernanceController unit tests.
 *
 * Coverage for privacy-governance-surfaces: the overview endpoint composes
 * the eight rbac-declare-groups group ids' member counts, best-effort 2FA
 * adoption, and partner approval counts — and degrades to
 * `null` (never a fabricated zero) on any read failure.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-a-board-facing-dashboard-composes-group-2fa-and-integration-approval-state
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Controller\PrivacyGovernanceController;
use OCP\Authentication\TwoFactorAuth\IRegistry;
use OCP\AppFramework\Http;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for PrivacyGovernanceController::overview().
 */
class PrivacyGovernanceControllerTest extends TestCase {

	/**
	 * An unauthenticated caller is rejected before any composition happens.
	 *
	 * @return void
	 */
	public function testUnauthenticatedCallerIsRejected(): void {
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->expects($this->never())->method('get');

		$controller = $this->buildController(userSession: $userSession, groupManager: $groupManager);
		$response = $controller->overview();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testUnauthenticatedCallerIsRejected()

	/**
	 * An unprovisioned group is reported with `provisioned: false` and a
	 * `null` member count — never a fabricated `0`.
	 *
	 * @return void
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-compliance-officer-opens-the-privacy-governance-dashboard
	 */
	public function testUnprovisionedGroupReportsNullNotZero(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn(null);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([]);

		$controller = $this->buildController(groupManager: $groupManager, objectService: $objectService);
		$data = $controller->overview()->getData();

		foreach ($data['groups'] as $row) {
			self::assertFalse($row['provisioned']);
			self::assertNull($row['memberCount']);
		}

	}//end testUnprovisionedGroupReportsNullNotZero()

	/**
	 * A provisioned group reports its real member count.
	 *
	 * @return void
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-compliance-officer-opens-the-privacy-governance-dashboard
	 * @spec   openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-compliance-officer-opens-the-overview
	 */
	public function testProvisionedGroupReportsMemberCount(): void {
		$group = $this->createMock(IGroup::class);
		$group->method('count')->willReturn(3);
		$group->method('getUsers')->willReturn([]);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn($group);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([]);

		$controller = $this->buildController(groupManager: $groupManager, objectService: $objectService);
		$data = $controller->overview()->getData();

		$instructors = current(array_filter($data['groups'], static fn ($row) => $row['id'] === 'instructors'));
		self::assertTrue($instructors['provisioned']);
		self::assertSame(3, $instructors['memberCount']);

	}//end testProvisionedGroupReportsMemberCount()

	/**
	 * `IGroup::count()` is typed `int|bool` — when it returns `false` (Nextcloud
	 * could not resolve the count), the controller MUST still report `null`
	 * ("unknown"), never a fabricated `0` or the literal `false`.
	 *
	 * @return void
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-compliance-officer-opens-the-privacy-governance-dashboard
	 */
	public function testProvisionedGroupWithUncountableMembersReportsNull(): void {
		$group = $this->createMock(IGroup::class);
		$group->method('count')->willReturn(false);
		$group->method('getUsers')->willReturn([]);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn($group);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([]);

		$controller = $this->buildController(groupManager: $groupManager, objectService: $objectService);
		$data = $controller->overview()->getData();

		$instructors = current(array_filter($data['groups'], static fn ($row) => $row['id'] === 'instructors'));
		self::assertTrue($instructors['provisioned']);
		self::assertNull($instructors['memberCount']);

	}//end testProvisionedGroupWithUncountableMembersReportsNull()

	/**
	 * Two-factor adoption is counted only across the governance groups'
	 * members, and only a user with at least one enabled provider counts.
	 *
	 * @return void
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-compliance-officer-opens-the-privacy-governance-dashboard
	 */
	public function testTwoFactorAdoptionCountsOnlyEnabledUsers(): void {
		$userWith2fa = $this->createMock(IUser::class);
		$userWith2fa->method('getUID')->willReturn('alice');
		$userWithout2fa = $this->createMock(IUser::class);
		$userWithout2fa->method('getUID')->willReturn('bob');

		$group = $this->createMock(IGroup::class);
		$group->method('count')->willReturn(2);
		$group->method('getUsers')->willReturn([$userWith2fa, $userWithout2fa]);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn($group);

		$registry = $this->createMock(IRegistry::class);
		$registry->method('getProviderStates')->willReturnCallback(
			static function (IUser $user): array {
				if ($user->getUID() === 'alice') {
					return ['totp' => true];
				}

				return ['totp' => false];
			}
		);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([]);

		$controller = $this->buildController(groupManager: $groupManager, registry: $registry, objectService: $objectService);
		$data = $controller->overview()->getData();

		// 8 groups all resolving to the same 2 users (deduplicated by uid).
		self::assertSame(2, $data['twoFactor']['eligibleCount']);
		self::assertSame(1, $data['twoFactor']['enabledCount']);

	}//end testTwoFactorAdoptionCountsOnlyEnabledUsers()

	/**
	 * A 2FA registry failure degrades to unknown (`null`), never a fabricated
	 * zero.
	 *
	 * @return void
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-two-factor-adoption-degrades-to-unknown-rather-than-a-fabricated-zero
	 * @spec   openspec/specs/avg-verwerkingsregister/spec.md#scenario-two-factor-adoption-is-unknown
	 */
	public function testTwoFactorRegistryFailureDegradesToUnknown(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');

		$group = $this->createMock(IGroup::class);
		$group->method('count')->willReturn(1);
		$group->method('getUsers')->willReturn([$user]);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn($group);

		$registry = $this->createMock(IRegistry::class);
		$registry->method('getProviderStates')->willThrowException(new \RuntimeException(message: 'boom'));

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([]);

		$controller = $this->buildController(groupManager: $groupManager, registry: $registry, objectService: $objectService);
		$data = $controller->overview()->getData();

		self::assertNull($data['twoFactor']['eligibleCount']);
		self::assertNull($data['twoFactor']['enabledCount']);

	}//end testTwoFactorRegistryFailureDegradesToUnknown()

	/**
	 * ExchangePartnerApproval rows are counted by status; an unknown status is
	 * ignored (data-exchange-to-integriq).
	 *
	 * @return void
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-compliance-officer-opens-the-privacy-governance-dashboard
	 */
	public function testPartnerApprovalCountsGroupedByStatus(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn(null);

		// data-exchange-to-integriq: each row is a standing ExchangePartnerApproval.
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('findAll')->with(
			$this->callback(static fn (array $config): bool => ($config['filters']['schema'] ?? '') === 'exchange-partner-approval')
		)->willReturn(
			[
				['target' => 'swv', 'status' => 'pending'],
				['target' => 'oso', 'status' => 'approved'],
				['target' => 'hr', 'status' => 'approved'],
				['target' => 'bron-rod', 'status' => 'withdrawn-by-typo'],
			]
		);

		$controller = $this->buildController(groupManager: $groupManager, objectService: $objectService);
		$data = $controller->overview()->getData();

		self::assertSame(1, $data['dataExchange']['pending']);
		self::assertSame(2, $data['dataExchange']['approved']);
		self::assertSame(0, $data['dataExchange']['rejected']);

	}//end testPartnerApprovalCountsGroupedByStatus()

	/**
	 * `ObjectService::findAll()` may hand back OpenRegister entity objects
	 * rather than plain arrays; the controller MUST normalise a
	 * `jsonSerialize()`-carrying object the same way it already handles a
	 * plain array, mirroring `AiProcessingDisclosureController::fetchHermiqFeatures()`'s
	 * own normalisation.
	 *
	 * @return void
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-compliance-officer-opens-the-privacy-governance-dashboard
	 */
	public function testPartnerApprovalCountsNormaliseJsonSerializableObjects(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn(null);

		$job = new class {
			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['target' => 'swv', 'status' => 'approved'];
			}
		};

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([$job]);

		$controller = $this->buildController(groupManager: $groupManager, objectService: $objectService);
		$data = $controller->overview()->getData();

		self::assertSame(1, $data['dataExchange']['approved']);

	}//end testPartnerApprovalCountsNormaliseJsonSerializableObjects()

	/**
	 * A partner approval read failure degrades to unknown counts rather than
	 * erroring the whole dashboard.
	 *
	 * @return void
	 */
	public function testDataExchangeJobReadFailureDegradesToUnknownCounts(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn(null);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willThrowException(new \RuntimeException(message: 'boom'));

		$controller = $this->buildController(groupManager: $groupManager, objectService: $objectService);
		$data = $controller->overview()->getData();

		self::assertNull($data['dataExchange']['pending']);
		self::assertNull($data['dataExchange']['approved']);
		self::assertNull($data['dataExchange']['rejected']);

	}//end testDataExchangeJobReadFailureDegradesToUnknownCounts()

	/**
	 * Builds a controller with sane default mocks, overridable per test.
	 *
	 * @param IUserSession|null  $userSession   Session mock; defaults to an authenticated user.
	 * @param IGroupManager|null $groupManager  Group manager mock; defaults to an empty mock.
	 * @param IRegistry|null     $registry      2FA registry mock; defaults to an empty mock.
	 * @param ObjectService|null $objectService OR object service mock; defaults to an empty mock.
	 *
	 * @return PrivacyGovernanceController
	 */
	private function buildController(
		?IUserSession $userSession = null,
		?IGroupManager $groupManager = null,
		?IRegistry $registry = null,
		?ObjectService $objectService = null,
	): PrivacyGovernanceController {
		if ($userSession === null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('compliance-officer-1');

			$userSession = $this->createMock(IUserSession::class);
			$userSession->method('getUser')->willReturn($user);
		}

		$groupManager ??= $this->createMock(IGroupManager::class);
		$registry ??= $this->createMock(IRegistry::class);
		$objectService ??= $this->createMock(ObjectService::class);

		return new PrivacyGovernanceController(
			request: $this->createMock(IRequest::class),
			userSession: $userSession,
			groupManager: $groupManager,
			twoFactorRegistry: $registry,
			objectService: $objectService,
			logger: $this->createMock(LoggerInterface::class)
		);

	}//end buildController()

	/**
	 * The approval read and its counting: one bounded read of the partner
	 * approvals; a row without a status counts as pending, an unknown status
	 * and anything that is not a row count nowhere; a failing read is logged.
	 *
	 * @return void
	 */
	public function testApprovalCountsAtEveryEdge(): void {
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturn(null);
		$queries = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use (&$queries): array {
				$queries[] = $config;
				return [
					['target' => 'swv'],
					['status' => 'rejected'],
					['status' => 'approved'],
					['status' => null],
					'not a row',
					7,
					new \stdClass(),
				];
			}
		);

		$data = $this->buildController(groupManager: $groupManager, objectService: $objectService)->overview()->getData();

		self::assertSame(['pending' => 2, 'approved' => 1, 'rejected' => 1], $data['dataExchange']);
		self::assertSame(
			[['filters' => ['register' => 'learniq', 'schema' => 'exchange-partner-approval'], 'limit' => 500]],
			$queries
		);
	}//end testApprovalCountsAtEveryEdge()

	/**
	 * The two-factor read across groups: missing groups are skipped, a user
	 * in several groups counts once, a user counts as enabled when any
	 * provider is on; a failure of either read is logged once with its reason.
	 *
	 * @return void
	 */
	public function testTwoFactorAcrossGroupsAndLoggedFailures(): void {
		$users = [];
		foreach (['a', 'b', 'c'] as $uid) {
			$users[$uid] = $this->createMock(IUser::class);
			$users[$uid]->method('getUID')->willReturn($uid);
		}

		$first = $this->createMock(IGroup::class);
		$first->method('getUsers')->willReturn([$users['a'], $users['b']]);
		$second = $this->createMock(IGroup::class);
		$second->method('getUsers')->willReturn([$users['b'], $users['c']]);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('get')->willReturnCallback(
			static fn (string $groupId): ?IGroup => match ($groupId) {
				'instructors' => $first,
				'hr' => $second,
				default => null,
			}
		);
		$registry = $this->createMock(IRegistry::class);
		$registry->method('getProviderStates')->willReturnCallback(
			static fn (IUser $user): array => match ($user->getUID()) {
				'a' => ['totp' => false, 'u2f' => true],
				'b' => [],
				default => ['totp' => false],
			}
		);

		$data = $this->buildController(groupManager: $groupManager, registry: $registry)->overview()->getData();
		self::assertSame(['eligibleCount' => 3, 'enabledCount' => 1], $data['twoFactor']);

		$messages = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			static function (string $message, array $context) use (&$messages): void {
				$messages[] = strtr($message, ['{message}' => $context['message']]);
			}
		);
		$unreadable = $this->createMock(IGroup::class);
		$unreadable->method('count')->willReturn(1);
		$unreadable->method('getUsers')->willThrowException(new \RuntimeException('groups down'));
		$failingGroups = $this->createMock(IGroupManager::class);
		$failingGroups->method('get')->willReturn($unreadable);
		$failingStore = $this->createMock(ObjectService::class);
		$failingStore->method('findAll')->willThrowException(new \RuntimeException('store down'));
		$user = $this->createMock(IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$controller = new PrivacyGovernanceController(
			request: $this->createMock(IRequest::class),
			userSession: $session,
			groupManager: $failingGroups,
			twoFactorRegistry: $registry,
			objectService: $failingStore,
			logger: $logger
		);

		$controller->overview();

		self::assertContains(
			'[PrivacyGovernanceController] Two-factor adoption read failed (groups down); returning unknown rather than a fabricated zero.',
			$messages
		);
		self::assertContains('[PrivacyGovernanceController] Partner approval read failed (store down); returning unknown counts.', $messages);
	}//end testTwoFactorAcrossGroupsAndLoggedFailures()
}//end class
