<?php

/**
 * Learniq Proctoring Review Queue rows
 *
 * Turns proctoring sessions into the rows of the review queue page: one row
 * per flag that is still pending, carrying the session and flag ids the row
 * actions address. Also builds the flags array a decision writes back, so the
 * controller only reads and saves.
 *
 * Pure: no lookups. Who may decide, and who decided, stays with
 * ProctoringFlagReviewGuard on the save.
 *
 * @category Proctoring
 * @package  OCA\Learniq\Proctoring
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

namespace OCA\Learniq\Proctoring;

/**
 * Rows and decisions of the proctoring review queue.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
 */
class ReviewQueue
{

    public const PENDING = 'pending';


    /**
     * One row per pending flag, oldest flag first.
     *
     * @param array<int, array<string, mixed>> $sessions ProctoringSession objects.
     *
     * @return array<int, array<string, mixed>> The rows.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function rows(array $sessions): array
    {
        $rows = [];
        foreach ($sessions as $session) {
            array_push($rows, ...$this->sessionRows(session: $session));
        }

        usort(
            $rows,
            static fn (array $a, array $b): int => strcmp((string) ($a['occurredAt'] ?? ''), (string) ($b['occurredAt'] ?? ''))
        );

        return $rows;

    }//end rows()


    /**
     * The rows with the learner's name, the assessment's title and the whole
     * minutes since the attempt started. A missing lookup leaves the id.
     *
     * @param array<int, array<string, mixed>> $rows    Rows from rows().
     * @param ReviewContext                    $context The lookups.
     *
     * @return array<int, array<string, mixed>> The rows with context.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function withContext(array $rows, ReviewContext $context): array
    {
        foreach ($rows as $index => $row) {
            $rows[$index]['assessmentTitle'] = $context->titleFor(row: $row);
            $rows[$index]['learnerName']     = $context->nameFor(row: $row);
            $started = $context->startedAtFor(row: $row);
            $rows[$index]['minutesIn'] = $this->minutesIn(occurredAt: ($row['occurredAt'] ?? null), startedAt: $started);
        }

        return $rows;

    }//end withContext()


    /**
     * The session's flags with one pending flag decided, or null when the
     * decision is not allowed or annulled, or the flag is missing or decided.
     *
     * @param array<string, mixed> $session  The stored ProctoringSession.
     * @param FlagDecision         $decision The flag and the decision.
     *
     * @return array<int, array<string, mixed>>|null The flags to save.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function decidedFlags(array $session, FlagDecision $decision): ?array
    {
        $flags = $this->flagsOf(session: $session);
        $index = $this->pendingIndex(flags: $flags, flagId: $decision->flagId);
        if ($decision->isValid() === false || $index === null) {
            return null;
        }

        $flags[$index]['reviewDecision'] = $decision->decision;

        return $flags;

    }//end decidedFlags()


    /**
     * A session's id, whichever key OpenRegister returned it under.
     *
     * @param array<string, mixed> $session The session.
     *
     * @return string The id, or '' when there is none.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function idOf(array $session): string
    {
        $self = $session['@self'] ?? [];
        if (is_array($self) === false) {
            $self = [];
        }

        foreach ([($self['id'] ?? null), ($session['id'] ?? null), ($session['uuid'] ?? null)] as $candidate) {
            if (is_string($candidate) === true && $candidate !== '') {
                return $candidate;
            }
        }

        return '';

    }//end idOf()


    /**
     * The rows of one session: one per pending flag with an id.
     *
     * @param array<string, mixed> $session The session.
     *
     * @return array<int, array<string, mixed>> The rows.
     */
    private function sessionRows(array $session): array
    {
        if ($this->idOf(session: $session) === '') {
            return [];
        }

        $rows = [];
        foreach ($this->flagsOf(session: $session) as $flag) {
            if ((string) ($flag['flagId'] ?? '') !== '' && $this->isPending(flag: $flag) === true) {
                $rows[] = $this->row(session: $session, flag: $flag);
            }
        }

        return $rows;

    }//end sessionRows()


    /**
     * The row of one flag.
     *
     * @param array<string, mixed> $session The session.
     * @param array<string, mixed> $flag    The flag.
     *
     * @return array<string, mixed> The row.
     */
    private function row(array $session, array $flag): array
    {
        $sessionId = $this->idOf(session: $session);
        $flagId    = (string) $flag['flagId'];

        return [
            'id'                 => $sessionId.'--'.$flagId,
            'sessionId'          => $sessionId,
            'flagId'             => $flagId,
            'kind'               => (string) ($flag['kind'] ?? ''),
            'occurredAt'         => ($flag['occurredAt'] ?? null),
            'learnerId'          => (string) ($session['learnerId'] ?? ''),
            'provider'           => (string) ($session['provider'] ?? ''),
            'assessmentResultId' => (string) ($session['assessmentResultId'] ?? ''),
        ];

    }//end row()


    /**
     * The index of the pending flag with this id, or null.
     *
     * @param array<int, array<string, mixed>> $flags  The flags.
     * @param string                           $flagId The flag id.
     *
     * @return int|null The index.
     */
    private function pendingIndex(array $flags, string $flagId): ?int
    {
        foreach ($flags as $index => $flag) {
            if ($flagId !== '' && (string) ($flag['flagId'] ?? '') === $flagId && $this->isPending(flag: $flag) === true) {
                return $index;
            }
        }

        return null;

    }//end pendingIndex()


    /**
     * Whole minutes from the start of the attempt to the flag, or null.
     *
     * @param mixed $occurredAt When the flag happened.
     * @param mixed $startedAt  When the attempt started.
     *
     * @return int|null The minutes, or null when either is missing or the flag came first.
     */
    private function minutesIn(mixed $occurredAt, mixed $startedAt): ?int
    {
        $flag  = $this->timestamp(value: $occurredAt);
        $start = $this->timestamp(value: $startedAt);
        if ($flag === null || $start === null || $flag < $start) {
            return null;
        }

        return intdiv(($flag - $start), 60);

    }//end minutesIn()


    /**
     * A time string as a Unix timestamp, or null.
     *
     * @param mixed $value The stored time.
     *
     * @return int|null The timestamp.
     */
    private function timestamp(mixed $value): ?int
    {
        if (is_string($value) === false) {
            return null;
        }

        $time = strtotime($value);
        if ($time === false) {
            return null;
        }

        return $time;

    }//end timestamp()


    /**
     * The flags of a session that are arrays.
     *
     * @param array<string, mixed> $session The session.
     *
     * @return array<int, array<string, mixed>> The flags.
     */
    private function flagsOf(array $session): array
    {
        $flags = $session['flags'] ?? [];
        if (is_array($flags) === false) {
            return [];
        }

        return array_values(array_filter($flags, 'is_array'));

    }//end flagsOf()


    /**
     * Whether a flag still waits for a decision.
     *
     * @param array<string, mixed> $flag The flag.
     *
     * @return bool True when pending or undecided.
     */
    private function isPending(array $flag): bool
    {
        return ($flag['reviewDecision'] ?? self::PENDING) === self::PENDING;

    }//end isPending()
}//end class
