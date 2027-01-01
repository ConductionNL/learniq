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

    public const DECISIONS = ['allowed', 'annulled'];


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
            $sessionId = $this->idOf(session: $session);
            if ($sessionId === '') {
                continue;
            }

            foreach ($this->flagsOf(session: $session) as $flag) {
                $flagId = (string) ($flag['flagId'] ?? '');
                if ($flagId === '' || $this->isPending(flag: $flag) === false) {
                    continue;
                }

                $rows[] = [
                    'id'                 => $sessionId.'--'.$flagId,
                    'sessionId'          => $sessionId,
                    'flagId'             => $flagId,
                    'kind'               => (string) ($flag['kind'] ?? ''),
                    'occurredAt'         => $flag['occurredAt'] ?? null,
                    'learnerId'          => (string) ($session['learnerId'] ?? ''),
                    'provider'           => (string) ($session['provider'] ?? ''),
                    'assessmentResultId' => (string) ($session['assessmentResultId'] ?? ''),
                ];
            }
        }

        usort(
            $rows,
            static fn (array $a, array $b): int => strcmp((string) ($a['occurredAt'] ?? ''), (string) ($b['occurredAt'] ?? ''))
        );

        return $rows;

    }//end rows()


    /**
     * The rows with what a reviewer reads: the learner's name, the
     * assessment's title and the whole minutes since the attempt started.
     * A lookup that is missing leaves the id, and no minutes.
     *
     * @param array<int, array<string, mixed>>    $rows    Rows from rows().
     * @param array<string, array<string, mixed>> $results Assessment results by id.
     * @param array<string, string>               $titles  Assessment titles by assessment id.
     * @param array<string, string>               $names   Display names by user id.
     *
     * @return array<int, array<string, mixed>> The rows with context.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function withContext(array $rows, array $results, array $titles, array $names): array
    {
        foreach ($rows as $index => $row) {
            $result = ($results[$row['assessmentResultId']] ?? []);
            $title  = (string) ($result['assessmentTitle'] ?? '');
            if ($title === '') {
                $title = ($titles[(string) ($result['assessmentId'] ?? '')] ?? '');
            }

            $name = ($names[$row['learnerId']] ?? '');
            if ($title === '') {
                $title = $row['assessmentResultId'];
            }

            if (trim($name) === '') {
                $name = $row['learnerId'];
            }

            $rows[$index]['assessmentTitle'] = $title;
            $rows[$index]['learnerName']     = $name;
            $rows[$index]['minutesIn']       = $this->minutesIn(occurredAt: $row['occurredAt'], startedAt: ($result['startedAt'] ?? null));
        }

        return $rows;

    }//end withContext()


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
        if (is_string($occurredAt) === false || is_string($startedAt) === false) {
            return null;
        }

        $flag  = strtotime($occurredAt);
        $start = strtotime($startedAt);
        if ($flag === false || $start === false || $flag < $start) {
            return null;
        }

        return intdiv(($flag - $start), 60);

    }//end minutesIn()


    /**
     * The session's flags with one pending flag decided, or null when the
     * decision is not allowed or annulled, or the flag is missing or decided.
     *
     * @param array<string, mixed> $session  The stored ProctoringSession.
     * @param string               $flagId   The flag to decide.
     * @param string               $decision `allowed` or `annulled`.
     *
     * @return array<int, array<string, mixed>>|null The flags to save.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function decidedFlags(array $session, string $flagId, string $decision): ?array
    {
        if (in_array($decision, self::DECISIONS, true) === false) {
            return null;
        }

        $found = false;
        $flags = [];
        foreach ($this->flagsOf(session: $session) as $flag) {
            if ((string) ($flag['flagId'] ?? '') === $flagId && $flagId !== '') {
                if ($this->isPending(flag: $flag) === false) {
                    return null;
                }

                $flag['reviewDecision'] = $decision;
                $found = true;
            }

            $flags[] = $flag;
        }

        if ($found === false) {
            return null;
        }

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
        if (is_array($self) === true && is_string($self['id'] ?? null) === true && $self['id'] !== '') {
            return $self['id'];
        }

        foreach (['id', 'uuid'] as $key) {
            if (is_string($session[$key] ?? null) === true && $session[$key] !== '') {
                return $session[$key];
            }
        }

        return '';

    }//end idOf()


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
