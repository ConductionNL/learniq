<?php

/**
 * Learniq BPV Hours Reminder
 *
 * The BPV-begeleider's "Herinneren" on Today: remind a training company of
 * the hours that wait for its approval (bpv-coach-today-and-placement-board T5).
 *
 * @category Service
 * @package  OCA\Learniq\Service\Today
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Today;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Marks the coach's placements at one company as reminded.
 *
 * Only placements she coaches (`schoolCoachId` is her) with a week of hours
 * still `submitted` are reminded. The reminder is the placement's
 * `hoursReminder` turning to `sent`: the trainer's portal contribution has a
 * notification rule on that change, so the praktijkopleider gets the notice
 * through portaliq. A placement reminded before is first set back, so the
 * change happens again; one reminded in the last 24 hours is left alone.
 *
 * @spec openspec/changes/bpv-coach-today-and-placement-board/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
 */
class BpvHoursReminder {

	private const REGISTER = 'learniq';

	private const PLACEMENT_SCHEMA = 'bpv-placement';

	private const WEEK_SCHEMA = 'bpv-hour-week';

	/**
	 * The value the trainer's notification rule answers to.
	 */
	public const SENT = 'sent';

	/**
	 * How long a reminded placement is left alone, in seconds.
	 */
	private const QUIET_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService Reads her placements and writes the reminder.
	 * @param LoggerInterface $logger        PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Remind the company of her students' waiting hours.
	 *
	 * @param IUser                  $user    The school coach.
	 * @param string                 $company The training company's name, as the hours card lists it.
	 * @param DateTimeImmutable|null $now     The moment of the reminder.
	 *
	 * @return array{status: int, reminded: int, skipped: int} 200, 404 when none of her students there has hours waiting, or 503.
	 *
	 * @spec openspec/changes/bpv-coach-today-and-placement-board/specs/bpv/spec.md#requirement-the-bpv-begeleiders-today-gathers-her-students
	 */
	public function remind(IUser $user, string $company, ?DateTimeImmutable $now=null): array {
		try {
			return $this->send(coach: $user->getUID(), company: trim($company), now: ($now ?? new DateTimeImmutable()));
		} catch (Throwable $exception) {
			$this->logger->error(
				'[BpvHoursReminder] The hours reminder could not be sent: {msg}',
				['msg' => $exception->getMessage(), 'exception' => $exception]
			);
			return ['status' => 503, 'reminded' => 0, 'skipped' => 0];
		}
	}//end remind()

	/**
	 * Remind each waiting placement of hers at the company that was not reminded in the last day.
	 *
	 * @param string            $coach   Her user id.
	 * @param string            $company The company's name.
	 * @param DateTimeImmutable $now     The moment of the reminder.
	 *
	 * @return array{status: int, reminded: int, skipped: int}
	 */
	private function send(string $coach, string $company, DateTimeImmutable $now): array {
		$waiting = $this->waitingPlacements(coach: $coach, company: $company);
		if ($waiting === []) {
			return ['status' => 404, 'reminded' => 0, 'skipped' => 0];
		}

		$reminded = 0;
		foreach ($waiting as $placement) {
			if (self::remindedRecently(placement: $placement, now: $now) === true) {
				continue;
			}

			$this->sendFor(placement: $placement, now: $now);
			$reminded++;
		}

		return ['status' => 200, 'reminded' => $reminded, 'skipped' => (count($waiting) - $reminded)];
	}//end send()

	/**
	 * Her placements at the company with a week of hours still waiting.
	 *
	 * Read with her own rights, so only what she may see counts.
	 *
	 * @param string $coach   Her user id.
	 * @param string $company The company's name.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function waitingPlacements(string $coach, string $company): array {
		if ($company === '') {
			return [];
		}

		$placements = $this->rows(filters: ['schema' => self::PLACEMENT_SCHEMA, 'schoolCoachId' => $coach]);
		$waiting = [];
		foreach ($placements as $placement) {
			$id = self::idOf(row: $placement);
			if ($id === ''
				|| ($placement['schoolCoachId'] ?? '') !== $coach
				|| trim((string)($placement['trainingCompanyName'] ?? '')) !== $company
			) {
				continue;
			}

			if ($this->rows(filters: ['schema' => self::WEEK_SCHEMA, 'bpvPlacementId' => $id, 'lifecycle' => 'submitted'], limit: 1) !== []) {
				$waiting[] = $placement;
			}
		}

		return $waiting;
	}//end waitingPlacements()

	/**
	 * Rows of the learniq register, as arrays.
	 *
	 * @param array<string, mixed> $filters The filters, with the schema.
	 * @param int                  $limit   The most rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(array $filters, int $limit=500): array {
		$rows = [];
		$found = $this->objectService->findAll(config: ['filters' => (['register' => self::REGISTER] + $filters), 'limit' => $limit]);
		foreach ($found as $row) {
			if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
				$row = $row->jsonSerialize();
			}

			$rows[] = (array)$row;
		}

		return $rows;
	}//end rows()

	/**
	 * Whether the placement was reminded in the last 24 hours.
	 *
	 * @param array<string, mixed> $placement The placement.
	 * @param DateTimeImmutable    $now       The moment of the reminder.
	 *
	 * @return bool
	 */
	private static function remindedRecently(array $placement, DateTimeImmutable $now): bool {
		$at = strtotime((string)($placement['hoursReminderAt'] ?? ''));
		if ($at === false) {
			return false;
		}

		return ($now->getTimestamp() - $at) < self::QUIET_SECONDS;
	}//end remindedRecently()

	/**
	 * Write the reminder: back to empty first when it was sent before, then `sent` with the moment.
	 *
	 * Written as the system: she may read her placement, but the reminder is
	 * the server's to write, not a field she edits.
	 *
	 * @param array<string, mixed> $placement The placement.
	 * @param DateTimeImmutable    $now       The moment of the reminder.
	 *
	 * @return void
	 */
	private function sendFor(array $placement, DateTimeImmutable $now): void {
		$uuid = self::idOf(row: $placement);
		$object = $placement;
		unset($object['@self'], $object['id'], $object['uuid']);
		if (($placement['hoursReminder'] ?? '') === self::SENT) {
			$this->save(uuid: $uuid, object: (['hoursReminder' => ''] + $object));
		}

		$this->save(
			uuid: $uuid,
			object: (['hoursReminder' => self::SENT, 'hoursReminderAt' => $now->format(DateTimeInterface::ATOM)] + $object)
		);
	}//end sendFor()

	/**
	 * Save the placement over its uuid.
	 *
	 * @param string               $uuid   The placement's uuid.
	 * @param array<string, mixed> $object The placement's fields.
	 *
	 * @return void
	 */
	private function save(string $uuid, array $object): void {
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::PLACEMENT_SCHEMA),
				uuid: $uuid
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end save()

	/**
	 * A row's uuid, whichever key OpenRegister answered it under.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private static function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['uuid'] ?? ($row['@self']['id'] ?? '')));
	}//end idOf()
}//end class
