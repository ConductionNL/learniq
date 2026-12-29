<?php

/**
 * Learniq Timetable Feed Controller
 *
 * A personal calendar feed of the user's own timetable. A calendar app fetches
 * the address without a session, with only the unguessable token in it; the
 * signed-in user manages the address through {@see TimetableFeedAddressController}.
 *
 * The feed reads exactly what My timetable reads: the token's owner is made
 * the request's active user for the read only (IUserSession volatile user),
 * so OpenRegister's RBAC and multitenancy scope the lessons as they do on the
 * page, and the read goes through the same {@see PersonalTimetableService}
 * (attendance-timetable-calendar-feed D2, D3). The volatile user is cleared
 * again before the response leaves, and nothing is written.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/attendance-timetable-calendar-feed/specs/timetable-calendar-feed/spec.md#requirement-calendar-subscription-feed
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\PersonalTimetableServiceInterface;
use OCA\Learniq\Kernel\Contracts\TimetableFeedRendererInterface;
use OCA\Learniq\Kernel\Contracts\TimetableFeedTokenServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Serves a user's timetable calendar feed.
 */
class TimetableFeedController extends Controller {
	/**
	 * Days before today the feed starts.
	 *
	 * @var int
	 */
	private const DAYS_BACK = 14;

	/**
	 * Days after today the feed ends (twelve weeks).
	 *
	 * @var int
	 */
	private const DAYS_AHEAD = 84;

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request     HTTP request.
	 * @param IUserSession              $userSession The feed owner, as volatile user for the read.
	 * @param IUserManager              $userManager Looks up the feed owner.
	 * @param TimetableFeedTokenServiceInterface $tokens      Feed tokens.
	 * @param PersonalTimetableServiceInterface  $timetable   The user's own lessons, as on My timetable.
	 * @param TimetableFeedRendererInterface     $renderer    Lessons to iCalendar in the owner's language.
	 * @param ITimeFactory              $time        The clock.
	 * @param LoggerInterface           $logger      Application logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly IUserManager $userManager,
		private readonly TimetableFeedTokenServiceInterface $tokens,
		private readonly PersonalTimetableServiceInterface $timetable,
		private readonly TimetableFeedRendererInterface $renderer,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Serve the feed of the token's owner as iCalendar.
	 *
	 * An unknown, replaced or malformed token, and an owner who no longer
	 * exists or is disabled, all answer 404 with no body.
	 *
	 * @param string $token The feed token.
	 *
	 * @return DataDisplayResponse
	 *
	 * @spec openspec/changes/attendance-timetable-calendar-feed/specs/timetable-calendar-feed/spec.md#requirement-calendar-subscription-feed
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 3600)]
	#[UserRateLimit(limit: 120, period: 3600)]
	public function feed(string $token): DataDisplayResponse {
		$uid = $this->tokens->userFor(token: $token);
		$owner = null;
		if ($uid !== null) {
			$owner = $this->userManager->get($uid);
		}

		if ($uid === null || $owner === null || $owner->isEnabled() === false) {
			return new DataDisplayResponse('', Http::STATUS_NOT_FOUND, ['Content-Type' => 'text/plain; charset=utf-8']);
		}

		$now = $this->time->getTime();
		[$from, $to] = self::window(now: $now);

		$previous = $this->userSession->getUser();
		$this->userSession->setVolatileActiveUser($owner);
		try {
			$ics = $this->renderer->render(
				owner: $owner,
				sessions: $this->timetable->forUser(uid: $uid, windowFrom: $from, windowTo: $to)['sessions'],
				now: $now
			);
		} catch (RuntimeException $e) {
			$this->logger->warning('[TimetableFeedController] Timetable source unavailable: {msg}', ['msg' => $e->getMessage()]);
			return new DataDisplayResponse('', Http::STATUS_SERVICE_UNAVAILABLE, ['Content-Type' => 'text/plain; charset=utf-8', 'Retry-After' => '900']);
		} finally {
			$this->userSession->setVolatileActiveUser($previous);
		}

		return self::calendarResponse(ics: $ics);
	}//end feed()

	/**
	 * The feed as an inline calendar file, cached privately for 15 minutes.
	 *
	 * @param string $ics The rendered iCalendar document.
	 *
	 * @return DataDisplayResponse
	 */
	private static function calendarResponse(string $ics): DataDisplayResponse {
		return new DataDisplayResponse(
			$ics,
			Http::STATUS_OK,
			[
				'Content-Type' => 'text/calendar; charset=utf-8',
				'Content-Disposition' => 'inline; filename="timetable.ics"',
				'Cache-Control' => 'private, max-age=900',
			]
		);
	}//end calendarResponse()

	/**
	 * The feed's window: from DAYS_BACK days before today (UTC midnight) to
	 * DAYS_AHEAD days after it.
	 *
	 * @param int $now The current Unix time.
	 *
	 * @return array{0: string, 1: string} The start and end, as ISO 8601.
	 */
	private static function window(int $now): array {
		$today = (int)(floor((float)$now / 86400.0) * 86400.0);
		return [
			gmdate(DATE_ATOM, ($today - (self::DAYS_BACK * 86400))),
			gmdate(DATE_ATOM, ($today + (self::DAYS_AHEAD * 86400))),
		];
	}//end window()
}//end class
