<?php

/**
 * Learniq LeaderboardController unit tests.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/engagement/spec.md#requirement-a-ranked-leaderboard-is-opt-in-per-cohort-course-default-off-and-respects-a-per-learner-opt-out
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Service\CallerGroups;
use OCA\Learniq\Controller\LeaderboardController;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Tests for LeaderboardController::getRankings().
 */
class LeaderboardControllerTest extends TestCase {

	/**
	 * Display names the user manager knows, by user id.
	 *
	 * @var array<string, string>
	 */
	private array $displayNames = [];


	private const COHORT_ID = 'cohort-1';

	/**
	 * Per-user opt-out flags, keyed by learnerId. True = opted out.
	 *
	 * @var array<string,bool>
	 */
	private array $optedOut = [];

	/**
	 * Build a controller with the given fixtures.
	 *
	 * @param array<string,mixed>|null $cohort Cohort fixture, or null (not found).
	 * @param bool $leaderboardActive Whether an active Leaderboard row exists for the cohort.
	 * @param array<int,array> $engagementRows LearnerEngagement rows in the tenant.
	 * @param array<int,array> $levels EngagementLevel rows in the tenant.
	 * @param bool $isAdmin Whether the caller is a Nextcloud admin.
	 * @param string $uid The caller's uid.
	 * @param int|null $topN Leaderboard.topN, if any.
	 *
	 * @return LeaderboardController
	 */
	private function makeController(
		?array $cohort,
		bool $leaderboardActive,
		array $engagementRows,
		array $levels,
		bool $isAdmin,
		string $uid = 'learner-1',
		?int $topN = null,
	): LeaderboardController {
		$objectService = $this->createMock(ObjectService::class);

		// OpenRegister's find() is find($id, $_extend, $files, $register, $schema, ...)
		// and returns ?ObjectEntity. willReturnCallback() hands the closure the
		// mock's arguments POSITIONALLY, so the closure must mirror that order.
		$objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use ($cohort) {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'cohort' && $cohort !== null) {
					return OrEntityFactory::make($cohort, 'cohort');
				}

				return null;
			}
		);

		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use ($leaderboardActive, $engagementRows, $levels, $topN) {
				if ($config['filters']['schema'] === 'leaderboard') {
					if ($leaderboardActive === false) {
						return [];
					}

					return [['id' => 'lb-1', 'cohortId' => self::COHORT_ID, 'lifecycle' => 'active', 'topN' => $topN]];
				}

				if ($config['filters']['schema'] === 'learner-engagement') {
					return $engagementRows;
				}

				if ($config['filters']['schema'] === 'engagement-level') {
					return $levels;
				}

				return [];
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn($isAdmin);

		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			function (string $userId) {
				return ($this->optedOut[$userId] ?? false) === true ? '1' : '';
			}
		);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('getDisplayName')->willReturnCallback(
			fn (string $uid): ?string => ($this->displayNames[$uid] ?? null)
		);

		return new LeaderboardController(
			request: $this->createMock(IRequest::class),
			caller: new CallerGroups(
				userSession: $userSession,
				groupManager: $groupManager
			),
			objectService: $objectService,
			config: $config,
			userManager: $userManager
		);
	}//end makeController()

	/**
	 * Decode a JSONResponse body.
	 *
	 * @param JSONResponse $response The response.
	 *
	 * @return array<string,mixed>
	 */
	private function body(JSONResponse $response): array {
		return (array)$response->getData();
	}//end body()

	/**
	 * No Leaderboard row at all for the cohort is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-no-ranking-is-served-without-an-active-leaderboard
	 */
	public function testNoLeaderboardRowRefused(): void {
		$controller = $this->makeController(
			cohort: ['id' => self::COHORT_ID, 'learnerIds' => ['learner-1'], 'teacherIds' => [], 'tenant_id' => 'tenant-a'],
			leaderboardActive: false,
			engagementRows: [],
			levels: [],
			isAdmin: false,
			uid: 'learner-1',
		);

		$response = $controller->getRankings(self::COHORT_ID);

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testNoLeaderboardRowRefused()

	/**
	 * A cohort member sees the ranking when an active Leaderboard exists.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-an-opted-out-learner-is-excluded-from-the-ranking-but-keeps-their-own-view
	 */
	public function testActiveLeaderboardReturnsSortedRanking(): void {
		$controller = $this->makeController(
			cohort: ['id' => self::COHORT_ID, 'learnerIds' => ['learner-1', 'learner-2'], 'teacherIds' => [], 'tenant_id' => 'tenant-a'],
			leaderboardActive: true,
			engagementRows: [
				['learnerId' => 'learner-1', 'totalPoints' => 10, 'levelId' => 'level-bronze'],
				['learnerId' => 'learner-2', 'totalPoints' => 40, 'levelId' => 'level-silver'],
			],
			levels: [
				['id' => 'level-bronze', 'name' => 'Bronze'],
				['id' => 'level-silver', 'name' => 'Silver'],
			],
			isAdmin: false,
			uid: 'learner-1',
		);

		$response = $controller->getRankings(self::COHORT_ID);
		$results = $this->body($response)['results'];

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertCount(2, $results);
		self::assertSame('learner-2', $results[0]['learnerId']);
		self::assertSame(1, $results[0]['rank']);
		self::assertSame('Silver', $results[0]['level']);
		self::assertSame('learner-1', $results[1]['learnerId']);
		self::assertSame(2, $results[1]['rank']);
	}//end testActiveLeaderboardReturnsSortedRanking()

	/**
	 * A ranked learner is shown with their display name, and with their id
	 * when the account has none, so the page never shows a bare id for a
	 * known learner.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-leaderboard-view/specs/engagement/spec.md#requirement-the-leaderboard-page-is-manifest-config
	 */
	public function testRankedLearnersCarryTheirDisplayName(): void {
		$this->displayNames = ['learner-2' => 'Sanne de Vries'];
		$controller = $this->makeController(
			cohort: ['id' => self::COHORT_ID, 'learnerIds' => ['learner-1', 'learner-2'], 'teacherIds' => [], 'tenant_id' => 'tenant-a'],
			leaderboardActive: true,
			engagementRows: [
				['learnerId' => 'learner-1', 'totalPoints' => 10],
				['learnerId' => 'learner-2', 'totalPoints' => 40],
			],
			levels: [],
			isAdmin: false,
			uid: 'learner-1',
		);

		$results = $this->body($controller->getRankings(self::COHORT_ID))['results'];

		self::assertSame('Sanne de Vries', $results[0]['learnerName']);
		self::assertSame('learner-1', $results[1]['learnerName']);
	}//end testRankedLearnersCarryTheirDisplayName()

	/**
	 * An opted-out learner does not appear in the ranking another cohort
	 * member requests.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-an-opted-out-learner-is-excluded-from-the-ranking-but-keeps-their-own-view
	 */
	public function testOptedOutLearnerExcludedFromRanking(): void {
		$this->optedOut['learner-2'] = true;

		$controller = $this->makeController(
			cohort: ['id' => self::COHORT_ID, 'learnerIds' => ['learner-1', 'learner-2'], 'teacherIds' => [], 'tenant_id' => 'tenant-a'],
			leaderboardActive: true,
			engagementRows: [
				['learnerId' => 'learner-1', 'totalPoints' => 10, 'levelId' => null],
				['learnerId' => 'learner-2', 'totalPoints' => 99, 'levelId' => null],
			],
			levels: [],
			isAdmin: false,
			uid: 'learner-1',
		);

		$response = $controller->getRankings(self::COHORT_ID);
		$results = $this->body($response)['results'];

		self::assertCount(1, $results);
		self::assertSame('learner-1', $results[0]['learnerId']);
	}//end testOptedOutLearnerExcludedFromRanking()

	/**
	 * A caller who is neither admin nor a listed cohort learner/teacher
	 * receives a 403.
	 *
	 * @return void
	 */
	public function testNonMemberReceives403(): void {
		$controller = $this->makeController(
			cohort: ['id' => self::COHORT_ID, 'learnerIds' => ['learner-1'], 'teacherIds' => [], 'tenant_id' => 'tenant-a'],
			leaderboardActive: true,
			engagementRows: [],
			levels: [],
			isAdmin: false,
			uid: 'random-user',
		);

		$response = $controller->getRankings(self::COHORT_ID);

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testNonMemberReceives403()

	/**
	 * An admin caller is always authorized regardless of Cohort membership.
	 *
	 * @return void
	 */
	public function testAdminIsAuthorized(): void {
		$controller = $this->makeController(
			cohort: ['id' => self::COHORT_ID, 'learnerIds' => [], 'teacherIds' => [], 'tenant_id' => 'tenant-a'],
			leaderboardActive: true,
			engagementRows: [],
			levels: [],
			isAdmin: true,
			uid: 'admin-user',
		);

		$response = $controller->getRankings(self::COHORT_ID);

		self::assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testAdminIsAuthorized()

	/**
	 * A missing Cohort returns 404.
	 *
	 * @return void
	 */
	public function testMissingCohortReturns404(): void {
		$controller = $this->makeController(cohort: null, leaderboardActive: true, engagementRows: [], levels: [], isAdmin: true);

		$response = $controller->getRankings(self::COHORT_ID);

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testMissingCohortReturns404()

	/**
	 * A missing cohortId parameter returns 400.
	 *
	 * @return void
	 */
	public function testMissingCohortIdReturns400(): void {
		$controller = $this->makeController(cohort: null, leaderboardActive: true, engagementRows: [], levels: [], isAdmin: true);

		$response = $controller->getRankings('');

		self::assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
	}//end testMissingCohortIdReturns400()

	/**
	 * topN limits the returned ranking.
	 *
	 * @return void
	 */
	public function testTopNLimitsResults(): void {
		$controller = $this->makeController(
			cohort: ['id' => self::COHORT_ID, 'learnerIds' => ['learner-1', 'learner-2', 'learner-3'], 'teacherIds' => [], 'tenant_id' => 'tenant-a'],
			leaderboardActive: true,
			engagementRows: [
				['learnerId' => 'learner-1', 'totalPoints' => 10, 'levelId' => null],
				['learnerId' => 'learner-2', 'totalPoints' => 20, 'levelId' => null],
				['learnerId' => 'learner-3', 'totalPoints' => 30, 'levelId' => null],
			],
			levels: [],
			isAdmin: false,
			uid: 'learner-1',
			topN: 2,
		);

		$response = $controller->getRankings(self::COHORT_ID);
		$results = $this->body($response)['results'];

		self::assertCount(2, $results);
		self::assertSame('learner-3', $results[0]['learnerId']);
		self::assertSame('learner-2', $results[1]['learnerId']);
	}//end testTopNLimitsResults()

	/**
	 * An unknown cohort id returns 404 when ObjectService THROWS.
	 *
	 * ObjectService::find() raises DoesNotExistException for an unknown id
	 * rather than returning null, so before the catch in fetchObject() the
	 * exception escaped getRankings() and became a 500 with a stack trace.
	 *
	 * @return void
	 */
	public function testUnknownCohortThrowingFromObjectServiceReturns404(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willThrowException(
			new \OCP\AppFramework\Db\DoesNotExistException('no such object')
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('learner-1');

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(true);

		$controller = new LeaderboardController(
			request: $this->createMock(IRequest::class),
			caller: new CallerGroups(
				userSession: $userSession,
				groupManager: $groupManager
			),
			objectService: $objectService,
			config: $this->notOptedOut()
		);

		$response = $controller->getRankings(self::COHORT_ID);

		self::assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		self::assertSame('Cohort not found', $this->body($response)['error'] ?? null);
	}//end testUnknownCohortThrowingFromObjectServiceReturns404()

	/**
	 * Allowed and refused callers: a learner or teacher of the cohort is let
	 * in, anyone else is refused, also when the member lists are not lists;
	 * a non-list learnerIds gives an empty ranking.
	 *
	 * @return void
	 */
	public function testWhoMaySeeTheRanking(): void {
		$cases = [
			'learner'           => [['learnerIds' => ['u'], 'teacherIds' => []], Http::STATUS_OK],
			'teacher'           => [['learnerIds' => [], 'teacherIds' => ['u']], Http::STATUS_OK],
			'teacher only list' => [['teacherIds' => ['x', 'u']], Http::STATUS_OK],
			'neither'           => [['learnerIds' => ['x'], 'teacherIds' => ['y']], Http::STATUS_FORBIDDEN],
			'lists not lists'   => [['learnerIds' => 'u', 'teacherIds' => 'u'], Http::STATUS_FORBIDDEN],
			'no lists'          => [[], Http::STATUS_FORBIDDEN],
		];

		foreach ($cases as $name => [$members, $status]) {
			$controller = $this->makeController(
				cohort: array_merge(['id' => self::COHORT_ID, 'tenant_id' => 'tenant-a'], $members),
				leaderboardActive: true,
				engagementRows: [],
				levels: [],
				isAdmin: false,
				uid: 'u',
			);

			self::assertSame($status, $controller->getRankings(self::COHORT_ID)->getStatus(), $name);
		}

		$admin = $this->makeController(
			cohort: ['id' => self::COHORT_ID, 'learnerIds' => 'not a list', 'tenant_id' => 'tenant-a'],
			leaderboardActive: true,
			engagementRows: [],
			levels: [],
			isAdmin: true,
		);
		self::assertSame(['results' => []], $this->body($admin->getRankings(self::COHORT_ID)));
	}//end testWhoMaySeeTheRanking()

	/**
	 * Without a signed-in user nothing is read.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefusedBeforeAnyRead(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects(self::never())->method('find');
		$objectService->expects(self::never())->method('findAll');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);
		$controller = new LeaderboardController(
			request: $this->createMock(IRequest::class),
			caller: new CallerGroups(userSession: $userSession, groupManager: $this->createMock(IGroupManager::class)),
			objectService: $objectService,
			config: $this->notOptedOut()
		);

		$response = $controller->getRankings(self::COHORT_ID);

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		self::assertSame(['error' => 'Not authenticated'], $this->body($response));
	}//end testAnAnonymousCallerIsRefusedBeforeAnyRead()

	/**
	 * Entity rows are serialised; a level without id, an engagement row without learner and a
	 * blank member are skipped; a leaderboard gone by the topN read cuts nothing.
	 *
	 * @return void
	 */
	public function testEntityRowsAndIncompleteRowsAreReadDefensively(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn(
			OrEntityFactory::make(['id' => self::COHORT_ID, 'learnerIds' => ['learner-1', '', 7, 'learner-2'], 'teacherIds' => [], 'tenant_id' => 'tenant-a'], 'cohort')
		);
		$leaderboardReads = 0;
		$objectService->method('findAll')->willReturnCallback(
			static function (array $config) use (&$leaderboardReads): array {
				return match ($config['filters']['schema']) {
					'leaderboard' => (++$leaderboardReads === 1) ? [OrEntityFactory::make(['id' => 'lb-1', 'topN' => 1], 'leaderboard')] : [],
					'engagement-level' => [
						OrEntityFactory::make(['id' => 'level-gold', 'name' => 'Gold'], 'engagement-level'),
						['name' => 'Nameless'],
					],
					'learner-engagement' => [
						OrEntityFactory::make(['learnerId' => 'learner-2', 'totalPoints' => 50, 'levelId' => 'level-gold'], 'learner-engagement'),
						['totalPoints' => 999],
					],
					default => [],
				};
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('learner-1');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$controller = new LeaderboardController(
			request: $this->createMock(IRequest::class),
			caller: new CallerGroups(userSession: $userSession, groupManager: $this->createMock(IGroupManager::class)),
			objectService: $objectService,
			config: $this->notOptedOut()
		);

		$response = $controller->getRankings(self::COHORT_ID);

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(
			[
				['learnerId' => 'learner-2', 'learnerName' => 'learner-2', 'totalPoints' => 50.0, 'level' => 'Gold', 'rank' => 1],
				['learnerId' => 'learner-1', 'learnerName' => 'learner-1', 'totalPoints' => 0.0, 'level' => null, 'rank' => 2],
			],
			$this->body($response)['results']
		);
		self::assertSame(2, $leaderboardReads);
	}//end testEntityRowsAndIncompleteRowsAreReadDefensively()

	/**
	 * A leaderboard entity row's topN is read through its serialisation.
	 *
	 * @return void
	 */
	public function testTheTopNOfAnEntityRowIsRead(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturn(
			OrEntityFactory::make(['id' => self::COHORT_ID, 'learnerIds' => ['learner-1', 'learner-2'], 'tenant_id' => 'tenant-a'], 'cohort')
		);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config): array => match ($config['filters']['schema']) {
				'leaderboard' => [OrEntityFactory::make(['id' => 'lb-1', 'topN' => 1], 'leaderboard')],
				'learner-engagement' => [['learnerId' => 'learner-2', 'totalPoints' => 5]],
				default => [],
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('learner-1');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$controller = new LeaderboardController(
			request: $this->createMock(IRequest::class),
			caller: new CallerGroups(userSession: $userSession, groupManager: $this->createMock(IGroupManager::class)),
			objectService: $objectService,
			config: $this->notOptedOut()
		);

		self::assertSame(['learner-2'], array_column($this->body($controller->getRankings(self::COHORT_ID))['results'], 'learnerId'));
	}//end testTheTopNOfAnEntityRowIsRead()

	/**
	 * A config in which nobody has opted out.
	 *
	 * @return IConfig
	 */
	private function notOptedOut(): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('');

		return $config;
	}//end notOptedOut()
}//end class
