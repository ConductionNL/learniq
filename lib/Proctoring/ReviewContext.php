<?php

/**
 * Learniq Proctoring Review Context
 *
 * What the review queue rows are read against: the assessment results by id,
 * the assessment titles by id and the learners' display names by user id.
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
 * The lookups a review queue row is completed from.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
 */
class ReviewContext
{


    /**
     * Constructor.
     *
     * @param array<string, array<string, mixed>> $results Assessment results by id.
     * @param array<string, string>               $titles  Assessment titles by assessment id.
     * @param array<string, string>               $names   Display names by user id.
     */
    public function __construct(
        public readonly array $results=[],
        public readonly array $titles=[],
        public readonly array $names=[],
    ) {

    }//end __construct()


    /**
     * The assessment title of a row's result, or the result id.
     *
     * @param array<string, mixed> $row A queue row.
     *
     * @return string The title.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function titleFor(array $row): string
    {
        $result = $this->resultFor(row: $row);
        $title  = (string) ($result['assessmentTitle'] ?? '');
        if ($title === '') {
            $title = ($this->titles[(string) ($result['assessmentId'] ?? '')] ?? '');
        }

        if ($title === '') {
            return (string) ($row['assessmentResultId'] ?? '');
        }

        return $title;

    }//end titleFor()


    /**
     * The learner's display name, or the user id when there is none.
     *
     * @param array<string, mixed> $row A queue row.
     *
     * @return string The name.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function nameFor(array $row): string
    {
        $uid  = (string) ($row['learnerId'] ?? '');
        $name = ($this->names[$uid] ?? '');
        if (trim($name) === '') {
            return $uid;
        }

        return $name;

    }//end nameFor()


    /**
     * When the row's attempt started, or null.
     *
     * @param array<string, mixed> $row A queue row.
     *
     * @return mixed The start time as stored.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function startedAtFor(array $row): mixed
    {
        return ($this->resultFor(row: $row)['startedAt'] ?? null);

    }//end startedAtFor()


    /**
     * The row's assessment result, or an empty array.
     *
     * @param array<string, mixed> $row A queue row.
     *
     * @return array<string, mixed> The result.
     */
    private function resultFor(array $row): array
    {
        return ($this->results[(string) ($row['assessmentResultId'] ?? '')] ?? []);

    }//end resultFor()
}//end class
