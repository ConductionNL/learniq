<?php

/**
 * Learniq Proctoring Review Context Reader
 *
 * Reads what the review queue rows name: each assessment result once, the
 * title of each assessment once and the display name of each learner once.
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

use OCP\IUserManager;

/**
 * Builds the ReviewContext for a set of queue rows.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
 */
class ReviewContextReader
{


    /**
     * Constructor.
     *
     * @param ReviewSessions $sessions    OpenRegister lookups.
     * @param IUserManager   $userManager Display names.
     */
    public function __construct(
        private readonly ReviewSessions $sessions,
        private readonly IUserManager $userManager,
    ) {

    }//end __construct()


    /**
     * The lookups the rows need, each read once.
     *
     * @param array<int, array<string, mixed>> $rows Queue rows.
     *
     * @return ReviewContext The context.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function read(array $rows): ReviewContext
    {
        $results = $this->results(ids: array_column($rows, 'assessmentResultId'));

        return new ReviewContext(
            results: $results,
            titles: $this->titles(ids: array_column($results, 'assessmentId')),
            names: $this->names(uids: array_column($rows, 'learnerId')),
        );

    }//end read()


    /**
     * The assessment results by id; a failed lookup is an empty array.
     *
     * @param array<int, mixed> $ids Result ids.
     *
     * @return array<string, array<string, mixed>> The results.
     */
    private function results(array $ids): array
    {
        $results = [];
        foreach ($this->distinct(values: $ids) as $id) {
            $results[$id] = ($this->sessions->one(schema: ReviewSessions::RESULT, id: $id) ?? []);
        }

        return $results;

    }//end results()


    /**
     * The assessment titles by assessment id.
     *
     * @param array<int, mixed> $ids Assessment ids.
     *
     * @return array<string, string> The titles.
     */
    private function titles(array $ids): array
    {
        $titles = [];
        foreach ($this->distinct(values: $ids) as $id) {
            $titles[$id] = (string) (($this->sessions->one(schema: ReviewSessions::EXAM, id: $id) ?? [])['title'] ?? '');
        }

        return $titles;

    }//end titles()


    /**
     * The display names by user id.
     *
     * @param array<int, mixed> $uids User ids.
     *
     * @return array<string, string> The names.
     */
    private function names(array $uids): array
    {
        $names = [];
        foreach ($this->distinct(values: $uids) as $uid) {
            $names[$uid] = (string) ($this->userManager->getDisplayName($uid) ?? '');
        }

        return $names;

    }//end names()


    /**
     * The non-empty strings among the values, once each.
     *
     * @param array<int, mixed> $values The values.
     *
     * @return array<int, string> The strings.
     */
    private function distinct(array $values): array
    {
        return array_values(array_unique(array_filter(array_map('strval', $values), static fn (string $value): bool => $value !== '')));

    }//end distinct()
}//end class
