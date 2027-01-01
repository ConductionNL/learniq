<?php

/**
 * Learniq Leaderboard Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One read endpoint: `getRankings`. This exists because the RBAC gap
 * documented in design.md ("no cross-object 'cohort-mate' RBAC primitive" --
 * the same gap SupportRequest/TlvApplication/PupilVoice already document)
 * means the raw OpenRegister object API cannot serve a peer-visible ranking:
 * LearnerEngagement's x-property-rbac only allows admin + self-match reads.
 *
 * Four gates compose in this one controller method:
 *   1. An `active` Leaderboard row exists for the requested cohort (the
 *      opt-in gate -- no seed data, no tenant-wide switch, see design.md
 *      "Pedagogical posture").
 *   2. The caller is a member of that cohort (admin, or the caller's NC user
 *      id is in Cohort.learnerIds/teacherIds) -- the authorization gate
 *      x-property-rbac cannot express.
 *   3. Each candidate learner's `pref_leaderboardoptout` preference (read
 *      directly via IConfig, the same underlying store the existing
 *      preferences-api's GenericPreferencesController writes to -- its
 *      sanitizeKey() lowercases every key, so the on-disk key for a
 *      frontend-supplied `leaderboardOptOut` is `pref_leaderboardoptout`;
 *      this class uses the already-lowercase key directly) is not set (the
 *      per-learner opt-out gate).
 *   4. The response is a minimal `{learnerId, totalPoints, level, rank}`
 *      projection, never the raw LearnerEngagement object.
 *
 * NOT a pass-through CRUD wrapper (ADR-031 / hydra-gate-redundant-
 * controller): OR's object API already serves plain CRUD/list/filter
 * directly to the frontend for PointRule, EngagementLevel, PointAward, and a
 * learner's own LearnerEngagement row. This controller exists only for the
 * one read that genuinely cannot be expressed as a declarative RBAC rule
 * today -- the same class of exception RolloverController/PeerReviewController
 * already are in this codebase.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/engagement/spec.md#requirement-a-ranked-leaderboard-is-opt-in-per-cohort-course-default-off-and-respects-a-per-learner-opt-out
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Support\FindOrNull;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Service\CallerGroups;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

/**
 * Serves the ranked, peer-visible leaderboard for a cohort, opt-in and
 * opt-out gated.
 *
 * @spec openspec/specs/engagement/spec.md#requirement-a-ranked-leaderboard-is-opt-in-per-cohort-course-default-off-and-respects-a-per-learner-opt-out
 */
class LeaderboardController extends Controller {
	use FindOrNull;

	private const LEARNIQ_REGISTER = 'learniq';
	private const COHORT_SCHEMA = 'cohort';
	private const LEADERBOARD_SCHEMA = 'leaderboard';
	private const LEARNER_ENGAGEMENT_SCHEMA = 'learner-engagement';
	private const ENGAGEMENT_LEVEL_SCHEMA = 'engagement-level';

	/**
	 * IConfig key the leaderboard opt-out preference is stored under. Already
	 * lowercase -- GenericPreferencesController::sanitizeKey() lowercases
	 * every key before storing, so an already-lowercase key avoids any
	 * case-mapping ambiguity between the frontend's PUT and this read.
	 */
	private const OPT_OUT_CONFIG_KEY = 'pref_leaderboardoptout';

	/**
	 * Current user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager (admin check).
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param CallerGroups $caller      The user session and the group manager.
	 * @param ObjectService $objectService OR object query/persistence.
	 * @param IConfig $config Nextcloud config (opt-out preference reads).
	 * @param IUserManager|null $userManager Display names of the ranked learners.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-leaderboard-view/specs/engagement/spec.md#requirement-the-leaderboard-page-is-manifest-config
	 */
	public function __construct(
		IRequest $request,
		CallerGroups $caller,
		private readonly ObjectService $objectService,
		private readonly IConfig $config,
		private readonly ?IUserManager $userManager=null,
	) {
		$this->userSession = $caller->userSession;
		$this->groupManager = $caller->groupManager;
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Return the ranked leaderboard for a cohort.
	 *
	 * @param string $cohortId UUID of the Cohort.
	 *
	 * @return JSONResponse `{results: {learnerId, totalPoints, level, rank}[]}`, or an error/denial response.
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-no-ranking-is-served-without-an-active-leaderboard
	 * @spec openspec/specs/engagement/spec.md#scenario-an-opted-out-learner-is-excluded-from-the-ranking-but-keeps-their-own-view
	 */
	#[NoAdminRequired]
	public function getRankings(string $cohortId = ''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		if ($cohortId === '') {
			return new JSONResponse(data: ['error' => 'cohortId is required'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		$cohort = $this->fetchObject(id: $cohortId, schema: self::COHORT_SCHEMA);
		$refusal = $this->cohortRefusal(uid: $user->getUID(), cohort: $cohort);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->leaderboardResponse(cohort: $cohort, cohortId: $cohortId);
	}//end getRankings()

	/**
	 * Why the caller may not see this cohort's ranking: it does not exist,
	 * or they are neither admin nor a member; null when they may.
	 *
	 * @param string                   $uid    The authenticated caller's user id.
	 * @param array<string,mixed>|null $cohort The Cohort data array, or null when not found.
	 *
	 * @return JSONResponse|null
	 *
	 * @phpstan-assert-if-false !null $cohort
	 */
	private function cohortRefusal(string $uid, ?array $cohort): ?JSONResponse {
		if ($cohort === null) {
			return new JSONResponse(data: ['error' => 'Cohort not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($this->isCohortMember(uid: $uid, cohort: $cohort) === false) {
			return new JSONResponse(data: ['error' => 'Not authorized'], statusCode: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end cohortRefusal()

	/**
	 * The ranking of a cohort its caller may see, when the cohort has an
	 * active leaderboard: every learner ranked, cut to the leaderboard's top N.
	 *
	 * @param array<string,mixed> $cohort   The Cohort data array.
	 * @param string              $cohortId UUID of the Cohort, as asked for.
	 *
	 * @return JSONResponse
	 */
	private function leaderboardResponse(array $cohort, string $cohortId): JSONResponse {
		if ($this->hasActiveLeaderboard(cohortId: $cohortId) === false) {
			return new JSONResponse(data: ['error' => 'No active leaderboard for this cohort'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$learnerIds = $cohort['learnerIds'] ?? [];
		if (is_array($learnerIds) === false) {
			$learnerIds = [];
		}

		$tenantId = $cohort['tenant_id'] ?? '';
		$levelNames = $this->fetchLevelNames(tenantId: $tenantId);
		$rankings = $this->buildRankings(learnerIds: $learnerIds, tenantId: $tenantId, levelNames: $levelNames);

		return new JSONResponse(data: ['results' => $this->topRankings(rankings: $rankings, cohortId: $cohortId)]);
	}//end leaderboardResponse()

	/**
	 * The rankings cut to the cohort leaderboard's top N, when it sets one.
	 *
	 * @param array<int,array<string,mixed>> $rankings The full ranking.
	 * @param string                         $cohortId UUID of the Cohort.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function topRankings(array $rankings, string $cohortId): array {
		$topN = $this->fetchLeaderboardTopN(cohortId: $cohortId);
		if ($topN !== null) {
			return array_slice($rankings, 0, $topN);
		}

		return $rankings;
	}//end topRankings()

	/**
	 * True when the caller is admin, or their NC user id is in
	 * Cohort.learnerIds/teacherIds.
	 *
	 * @param string $uid The authenticated caller's user id.
	 * @param array<string,mixed> $cohort The Cohort data array.
	 *
	 * @return bool
	 */
	private function isCohortMember(string $uid, array $cohort): bool {
		if ($this->groupManager->isAdmin($uid) === true) {
			return true;
		}

		return $this->lists(ids: ($cohort['learnerIds'] ?? []), uid: $uid)
			|| $this->lists(ids: ($cohort['teacherIds'] ?? []), uid: $uid);
	}//end isCohortMember()

	/**
	 * Whether a stored member list holds this user id.
	 *
	 * @param mixed  $ids The stored list.
	 * @param string $uid The user id.
	 *
	 * @return bool
	 */
	private function lists(mixed $ids, string $uid): bool {
		return is_array($ids) === true && in_array($uid, $ids, true) === true;
	}//end lists()

	/**
	 * True when an `active` Leaderboard row exists scoped to this cohort.
	 *
	 * @param string $cohortId UUID of the Cohort.
	 *
	 * @return bool
	 */
	private function hasActiveLeaderboard(string $cohortId): bool {
		$existing = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::LEADERBOARD_SCHEMA,
					'cohortId' => $cohortId,
					'lifecycle' => 'active',
				],
				'limit' => 1,
			]
		);

		return empty($existing) === false;
	}//end hasActiveLeaderboard()

	/**
	 * Fetch the active Leaderboard's topN display-limit hint, if any.
	 *
	 * @param string $cohortId UUID of the Cohort.
	 *
	 * @return int|null
	 */
	private function fetchLeaderboardTopN(string $cohortId): ?int {
		$existing = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::LEADERBOARD_SCHEMA,
					'cohortId' => $cohortId,
					'lifecycle' => 'active',
				],
				'limit' => 1,
			]
		);

		if (empty($existing) === true) {
			return null;
		}

		$row = $existing[0];
		if (is_array($row) === false) {
			$row = $row->jsonSerialize();
		}

		$topN = $row['topN'] ?? null;
		if ($topN === null) {
			return null;
		}

		return (int)$topN;
	}//end fetchLeaderboardTopN()

	/**
	 * Build the levelId -> name map for a tenant.
	 *
	 * @param string $tenantId Tenant identifier.
	 *
	 * @return array<string,string>
	 */
	private function fetchLevelNames(string $tenantId): array {
		$levels = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::ENGAGEMENT_LEVEL_SCHEMA,
					'tenant_id' => $tenantId,
				],
			]
		);

		$names = [];
		foreach ($levels as $level) {
			if (is_array($level) === false) {
				$level = $level->jsonSerialize();
			}

			$id = $level['id'] ?? ($level['uuid'] ?? null);
			if ($id === null) {
				continue;
			}

			$names[$id] = $level['name'] ?? '';
		}

		return $names;
	}//end fetchLevelNames()

	/**
	 * Build the sorted, opt-out-filtered ranking for a cohort's learners.
	 *
	 * @param array<int,mixed> $learnerIds Cohort.learnerIds (not strictly typed at this
	 *                                     boundary -- defensively re-checked below).
	 * @param string $tenantId Tenant identifier.
	 * @param array<string,string> $levelNames levelId -> name map.
	 *
	 * @return array<int, array{learnerId: string, totalPoints: float, level: string|null, rank: int}>
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-an-opted-out-learner-is-excluded-from-the-ranking-but-keeps-their-own-view
	 */
	private function buildRankings(array $learnerIds, string $tenantId, array $levelNames): array {
		$byLearnerId = $this->engagementByLearner(tenantId: $tenantId);

		$entries = [];
		foreach ($learnerIds as $learnerId) {
			if (is_string($learnerId) === false || $learnerId === '') {
				continue;
			}

			if ($this->isOptedOut(learnerId: $learnerId) === true) {
				continue;
			}

			$entries[] = $this->rankingEntry(learnerId: $learnerId, lookups: ['row' => $byLearnerId[$learnerId] ?? null, 'levelNames' => $levelNames]);
		}

		usort($entries, static fn (array $a, array $b) => $b['totalPoints'] <=> $a['totalPoints']);

		$rank = 0;
		return array_map(
			static function (array $entry) use (&$rank) {
				$rank++;
				$entry['rank'] = $rank;
				return $entry;
			},
			$entries
		);
	}//end buildRankings()

	/**
	 * The tenant's LearnerEngagement rows keyed by learnerId.
	 *
	 * @param string $tenantId The tenant.
	 *
	 * @return array<string|int, array<string, mixed>>
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-an-opted-out-learner-is-excluded-from-the-ranking-but-keeps-their-own-view
	 */
	private function engagementByLearner(string $tenantId): array {
		$engagementRows = $this->objectService->findAll(
			[
				'filters' => [
					'register' => self::LEARNIQ_REGISTER,
					'schema' => self::LEARNER_ENGAGEMENT_SCHEMA,
					'tenant_id' => $tenantId,
				],
			]
		);

		$byLearnerId = [];
		foreach ($engagementRows as $row) {
			if (is_array($row) === false) {
				$row = $row->jsonSerialize();
			}

			$learnerId = $row['learnerId'] ?? null;
			if ($learnerId === null) {
				continue;
			}

			$byLearnerId[$learnerId] = $row;
		}

		return $byLearnerId;
	}//end engagementByLearner()

	/**
	 * One leaderboard entry before ranking.
	 *
	 * @param string               $learnerId The learner.
	 * @param array<string, mixed> $lookups   row: the learner's engagement row or null; levelNames: level id => name.
	 *
	 * @return array{learnerId: string, totalPoints: float, level: mixed}
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-an-opted-out-learner-is-excluded-from-the-ranking-but-keeps-their-own-view
	 */
	private function rankingEntry(string $learnerId, array $lookups): array {
		$row = $lookups['row'];
		$totalPoints = (float)($row['totalPoints'] ?? 0);
		$levelId = $row['levelId'] ?? null;

		$levelName = null;
		if ($levelId !== null) {
			$levelName = $lookups['levelNames'][$levelId] ?? null;
		}

		return [
			'learnerId' => $learnerId,
			'learnerName' => $this->displayNameOf(learnerId: $learnerId),
			'totalPoints' => $totalPoints,
			'level' => $levelName,
		];
	}//end rankingEntry()

	/**
	 * The name a ranked learner is shown with: their Nextcloud display name, else their id.
	 *
	 * @param string $learnerId NC user ID.
	 *
	 * @return string The display name, or the id when the account has none.
	 *
	 * @spec openspec/changes/declarative-pages-g3-2-leaderboard-view/specs/engagement/spec.md#requirement-the-leaderboard-page-is-manifest-config
	 */
	private function displayNameOf(string $learnerId): string {
		$name = $this->userManager?->getDisplayName($learnerId);
		if ($name === null || $name === '') {
			return $learnerId;
		}

		return $name;
	}//end displayNameOf()

	/**
	 * True when the learner has set the standing leaderboard opt-out preference.
	 *
	 * @param string $learnerId NC user ID.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/engagement/spec.md#scenario-an-opted-out-learner-is-excluded-from-the-ranking-but-keeps-their-own-view
	 */
	private function isOptedOut(string $learnerId): bool {
		$value = $this->config->getUserValue(
			userId: $learnerId,
			appName: AppIdentity::APP_ID,
			key: self::OPT_OUT_CONFIG_KEY,
			default: ''
		);

		return $value !== '';
	}//end isOptedOut()

	/**
	 * Fetch an object by id/schema, normalising the OpenRegister entity to an
	 * array.
	 *
	 * @param string $id UUID of the object.
	 * @param string $schema Schema slug.
	 *
	 * @return array<string,mixed>|null Null when no such object exists.
	 *
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException When the id matches more than one object; LookupIntegrityMiddleware answers it.
	 */
	private function fetchObject(string $id, string $schema): ?array {
		$find = fn () => $this->objectService->find(id: $id, options: new ObjectFindOptions(register: self::LEARNIQ_REGISTER, schema: $schema));
		return $this->findOrNull(find: $find)?->jsonSerialize();
	}//end fetchObject()
}//end class
