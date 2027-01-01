<?php

/**
 * Learniq Proctoring Review Controller
 *
 * The endpoint behind the declared proctoring review queue page: GET lists
 * one row per pending flag with the learner's name, the assessment's title
 * and the minutes into the attempt; POST decides one flag. Only users in
 * `instructors` or `compliance-officers` (or an admin) are answered. The
 * decision is saved through OpenRegister, where ProctoringFlagReviewGuard
 * checks the caller again and stamps who decided and when. A decision never
 * changes the assessment result (EU AI Act Art. 14).
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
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
 * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Listener\ProctoringFlagReviewGuard;
use OCA\Learniq\Proctoring\ReviewQueue;
use OCA\Learniq\Proctoring\ReviewSessions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;
use Throwable;

/**
 * Lists and decides proctoring flags for staff.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
 */
class ProctoringReviewController extends Controller
{


    /**
     * Constructor.
     *
     * @param IRequest       $request      The request.
     * @param IUserSession   $userSession  The caller.
     * @param IGroupManager  $groupManager Staff and admin checks.
     * @param IUserManager   $userManager  Learners' display names.
     * @param ReviewSessions $sessions     OpenRegister reads and the save.
     * @param ReviewQueue    $queue        Rows and decisions.
     */
    public function __construct(
        IRequest $request,
        private readonly IUserSession $userSession,
        private readonly IGroupManager $groupManager,
        private readonly IUserManager $userManager,
        private readonly ReviewSessions $sessions,
        private readonly ReviewQueue $queue,
    ) {
        parent::__construct(appName: AppIdentity::APP_ID, request: $request);

    }//end __construct()


    /**
     * The pending flags, one row each, oldest first.
     *
     * @return JSONResponse {results: rows} or an error.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    #[NoAdminRequired]
    #[NoCSRFRequired]
    public function index(): JSONResponse
    {
        $denied = $this->deniedToStaff();
        if ($denied !== null) {
            return $denied;
        }

        $sessions = $this->sessions->sessions();
        if ($sessions === null) {
            return new JSONResponse(data: ['error' => 'Proctoring sessions could not be read.'], statusCode: Http::STATUS_BAD_GATEWAY);
        }

        $rows = $this->queue->rows(sessions: $sessions);

        return new JSONResponse(data: ['results' => $this->withContext(rows: $rows)]);

    }//end index()


    /**
     * Decide one pending flag: `allowed` or `annulled`.
     *
     * @param string $sessionId The session id.
     * @param string $flagId    The flag id.
     * @param string $decision  `allowed` or `annulled`.
     *
     * @return JSONResponse The decided flag, or an error.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    #[NoAdminRequired]
    public function decide(string $sessionId, string $flagId, string $decision=''): JSONResponse
    {
        $denied = $this->deniedToStaff();
        if ($denied !== null) {
            return $denied;
        }

        $session = $this->sessions->one(schema: ReviewSessions::SESSION, id: $sessionId);
        if ($session === null) {
            return new JSONResponse(data: ['error' => 'Proctoring session not found.'], statusCode: Http::STATUS_NOT_FOUND);
        }

        $flags = $this->queue->decidedFlags(session: $session, flagId: $flagId, decision: $decision);
        if ($flags === null) {
            return new JSONResponse(
                data: ['error' => 'This flag cannot be decided: it is unknown, already decided, or the decision is not allow or annul.'],
                statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
            );
        }

        try {
            $this->sessions->saveFlags(sessionId: $sessionId, session: $session, flags: $flags);
        } catch (Throwable $e) {
            return new JSONResponse(
                data: ['error' => 'The decision was not saved: '.$e->getMessage()],
                statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
            );
        }

        return new JSONResponse(data: ['sessionId' => $sessionId, 'flagId' => $flagId, 'reviewDecision' => $decision]);

    }//end decide()


    /**
     * Null for staff or an admin, else the refusal.
     *
     * @return JSONResponse|null The refusal.
     */
    private function deniedToStaff(): ?JSONResponse
    {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
        }

        $uid = $user->getUID();
        if ($this->groupManager->isAdmin($uid) === true) {
            return null;
        }

        foreach (ProctoringFlagReviewGuard::STAFF_GROUPS as $group) {
            if ($this->groupManager->isInGroup($uid, $group) === true) {
                return null;
            }
        }

        return new JSONResponse(
            data: ['error' => 'Only an instructor or compliance officer can review proctoring flags.'],
            statusCode: Http::STATUS_FORBIDDEN
        );

    }//end deniedToStaff()


    /**
     * The rows with names, titles and minutes, each looked up once.
     *
     * @param array<int, array<string, mixed>> $rows Rows from the queue.
     *
     * @return array<int, array<string, mixed>> The rows with context.
     */
    private function withContext(array $rows): array
    {
        $results = [];
        $titles  = [];
        $names   = [];
        foreach ($rows as $row) {
            $resultId = $row['assessmentResultId'];
            if ($resultId !== '' && array_key_exists($resultId, $results) === false) {
                $results[$resultId] = ($this->sessions->one(schema: ReviewSessions::RESULT, id: $resultId) ?? []);
                $examId = (string) ($results[$resultId]['assessmentId'] ?? '');
                if ($examId !== '' && array_key_exists($examId, $titles) === false) {
                    $titles[$examId] = (string) ($this->sessions->one(schema: ReviewSessions::EXAM, id: $examId)['title'] ?? '');
                }
            }

            $uid = $row['learnerId'];
            if ($uid !== '' && array_key_exists($uid, $names) === false) {
                $names[$uid] = (string) ($this->userManager->getDisplayName($uid) ?? '');
            }
        }

        return $this->queue->withContext(rows: $rows, results: $results, titles: $titles, names: $names);

    }//end withContext()
}//end class
