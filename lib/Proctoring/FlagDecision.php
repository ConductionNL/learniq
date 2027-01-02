<?php

/**
 * Learniq Proctoring Flag Decision
 *
 * One decision on one proctoring flag: which flag, and allowed or annulled.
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
 * A flag id with the decision asked for it.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
 */
class FlagDecision
{

    public const DECISIONS = ['allowed', 'annulled'];


    /**
     * Constructor.
     *
     * @param string $flagId   The flag to decide.
     * @param string $decision The decision asked for.
     */
    public function __construct(
        public readonly string $flagId,
        public readonly string $decision,
    ) {

    }//end __construct()


    /**
     * Whether the flag id is set and the decision is allowed or annulled.
     *
     * @return bool True when the decision can be recorded.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function isValid(): bool
    {
        return $this->flagId !== '' && in_array($this->decision, self::DECISIONS, true) === true;

    }//end isValid()
}//end class
