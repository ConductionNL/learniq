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
use OCA\Learniq\Proctoring\FlagDecision;
use OCA\Learniq\Proctoring\ReviewContextReader;
use OCA\Learniq\Proctoring\ReviewQueue;
use OCA\Learniq\Proctoring\ReviewSessions;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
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
     * @param IRequest            $request      The request.
     * @param IUserSession        $userSession  The caller.
     * @param IGroupManager       $groupManager Staff and admin checks.
     * @param ReviewSessions      $sessions     OpenRegister reads and the save.
     * @param ReviewQueue         $queue        Rows and decisions.
     * @param ReviewContextReader $context      Names, titles and start times.
     */
    public function __construct(
        IRequest $request,
        private readonly IUserSession $userSession,
        private readonly IGroupManager $groupManager,
        private readonly ReviewSessions $sessions,
        private readonly ReviewQueue $queue,
        private readonly ReviewContextReader $context,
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
            return $this->error(message: 'Proctoring sessions could not be read.', status: Http::STATUS_BAD_GATEWAY);
        }

        $rows = $this->queue->rows(sessions: $sessions);

        return new JSONResponse(data: ['results' => $this->queue->withContext(rows: $rows, context: $this->context->read(rows: $rows))]);

    }//end index()


    /**
     * Decide one pending flag; the body's `decision` is `allowed` or `annulled`.
     *
     * @param string $sessionId The session id.
     * @param string $flagId    The flag id.
     *
     * @return JSONResponse The decided flag, or an error.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    #[NoAdminRequired]
    public function decide(string $sessionId, string $flagId): JSONResponse
    {
        $denied = $this->deniedToStaff();
        if ($denied !== null) {
            return $denied;
        }

        $session = $this->sessions->one(schema: ReviewSessions::SESSION, id: $sessionId);
        if ($session === null) {
            return $this->error(message: 'Proctoring session not found.', status: Http::STATUS_NOT_FOUND);
        }

        $decision = new FlagDecision(flagId: $flagId, decision: (string) $this->request->getParam('decision', ''));

        return $this->record(session: $session, decision: $decision);

    }//end decide()


    /**
     * Save the decision on the session, or say why it cannot be.
     *
     * @param array<string, mixed> $session  The stored session.
     * @param FlagDecision         $decision The flag and the decision.
     *
     * @return JSONResponse The decided flag, or an error.
     */
    private function record(array $session, FlagDecision $decision): JSONResponse
    {
        $flags = $this->queue->decidedFlags(session: $session, decision: $decision);
        if ($flags === null) {
            $message = 'This flag cannot be decided: it is unknown, already decided, or the decision is not allow or annul.';
            return $this->error(message: $message, status: Http::STATUS_UNPROCESSABLE_ENTITY);
        }

        $session['flags'] = $flags;
        $failed = $this->saveFailure(session: $session);
        if ($failed !== null) {
            return $failed;
        }

        return new JSONResponse(data: ['flagId' => $decision->flagId, 'reviewDecision' => $decision->decision]);

    }//end record()


    /**
     * Save the session; null when it saved, else the error. Only the flag
     * guard's refusal shows its message; any other failure hides its detail.
     *
     * @param array<string, mixed> $session The session with its new flags.
     *
     * @return JSONResponse|null The error.
     */
    private function saveFailure(array $session): ?JSONResponse
    {
        try {
            $this->sessions->save(sessionId: $this->queue->idOf(session: $session), session: $session);
        } catch (HookStoppedException $refusal) {
            return $this->error(message: 'The decision was not saved: '.$refusal->getMessage(), status: Http::STATUS_UNPROCESSABLE_ENTITY);
        } catch (Throwable $e) {
            return $this->error(message: 'The decision was not saved.', status: Http::STATUS_BAD_GATEWAY);
        }

        return null;

    }//end saveFailure()


    /**
     * Null for staff or an admin, else the refusal.
     *
     * @return JSONResponse|null The refusal.
     */
    private function deniedToStaff(): ?JSONResponse
    {
        $user = $this->userSession->getUser();
        if ($user === null) {
            return $this->error(message: 'Not authenticated', status: Http::STATUS_UNAUTHORIZED);
        }

        if ($this->isStaff(uid: $user->getUID()) === false) {
            return $this->error(message: 'Only an instructor or compliance officer can review proctoring flags.', status: Http::STATUS_FORBIDDEN);
        }

        return null;

    }//end deniedToStaff()


    /**
     * Whether the user is an admin or in a staff group.
     *
     * @param string $uid The user id.
     *
     * @return bool True for staff.
     */
    private function isStaff(string $uid): bool
    {
        $groups = array_filter(
            ProctoringFlagReviewGuard::STAFF_GROUPS,
            fn (string $group): bool => $this->groupManager->isInGroup($uid, $group)
        );

        return $this->groupManager->isAdmin($uid) === true || $groups !== [];

    }//end isStaff()


    /**
     * An error response.
     *
     * @param string $message What went wrong.
     * @param int    $status  The HTTP status.
     *
     * @return JSONResponse The response.
     */
    private function error(string $message, int $status): JSONResponse
    {
        return new JSONResponse(data: ['error' => $message], statusCode: $status);

    }//end error()
}//end class
