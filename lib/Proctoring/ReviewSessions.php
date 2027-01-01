<?php

/**
 * Learniq Proctoring Review Sessions
 *
 * Reads what the proctoring review queue shows from OpenRegister (the
 * sessions, their assessment results and the assessments' titles) and saves
 * a flag decision back onto its session. The save goes through
 * OpenRegister, so ProctoringFlagReviewGuard still refuses a non-staff
 * caller and stamps who decided and when.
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

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * OpenRegister reads and the decision write of the proctoring review queue.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
 */
class ReviewSessions
{

    public const REGISTER = 'learniq';

    public const SESSION = 'proctoring-session';

    public const RESULT = 'assessment-result';

    public const EXAM = 'exam';

    private const READ_LIMIT = 500;


    /**
     * Constructor.
     *
     * @param ObjectService   $objectService OpenRegister objects.
     * @param LoggerInterface $logger        Read and write failures.
     */
    public function __construct(
        private readonly ObjectService $objectService,
        private readonly LoggerInterface $logger,
    ) {

    }//end __construct()


    /**
     * Every proctoring session, or null when OpenRegister could not be read.
     *
     * @return array<int, array<string, mixed>>|null The sessions.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function sessions(): ?array
    {
        $rows   = [];
        $offset = 0;
        do {
            try {
                $page = $this->objectService->findAll(
                    config: [
                        'filters' => ['register' => self::REGISTER, 'schema' => self::SESSION],
                        'limit'   => self::READ_LIMIT,
                        'offset'  => $offset,
                    ],
                    _rbac: false,
                    _multitenancy: false
                );
            } catch (Throwable $e) {
                $this->logger->warning('Learniq: proctoring session read failed', ['reason' => $e->getMessage()]);
                return null;
            }

            foreach ($page as $object) {
                $row = $this->toArray(object: $object);
                if ($row !== null) {
                    $rows[] = $row;
                }
            }

            $offset += self::READ_LIMIT;
            $full    = (count($page) >= self::READ_LIMIT);
        } while ($full === true);

        return $rows;

    }//end sessions()


    /**
     * One object of this register by id, or null when it is missing or unreadable.
     *
     * @param string $schema The schema slug.
     * @param string $id     The object id.
     *
     * @return array<string, mixed>|null The object.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function one(string $schema, string $id): ?array
    {
        if ($id === '') {
            return null;
        }

        try {
            $found = $this->objectService->find(
                id: $id,
                options: new ObjectFindOptions(register: self::REGISTER, schema: $schema),
                _rbac: false,
                _multitenancy: false
            );
        } catch (Throwable $e) {
            $this->logger->info('Learniq: proctoring review lookup failed', ['schema' => $schema, 'reason' => $e->getMessage()]);
            return null;
        }

        return $this->toArray(object: $found);

    }//end one()


    /**
     * Save a session's flags. The guard on the save decides whether the
     * caller may, and throws when not.
     *
     * @param string                           $sessionId The session id.
     * @param array<string, mixed>             $session   The stored session.
     * @param array<int, array<string, mixed>> $flags     The flags to save.
     *
     * @return array<string, mixed>|null The saved session.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function saveFlags(string $sessionId, array $session, array $flags): ?array
    {
        $session['flags'] = $flags;
        unset($session['@self']);

        $saved = $this->objectService->saveObject(
            object: $session,
            options: new ObjectSaveOptions(
                target: new ObjectFindTarget(register: self::REGISTER, schema: self::SESSION),
                uuid: $sessionId
            ),
            _rbac: false,
            _multitenancy: false
        );

        return $this->toArray(object: $saved);

    }//end saveFlags()


    /**
     * An OpenRegister object as an array.
     *
     * @param mixed $object The object or array.
     *
     * @return array<string, mixed>|null The array, or null.
     */
    private function toArray(mixed $object): ?array
    {
        if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
            $object = $object->jsonSerialize();
        }

        if (is_array($object) === false) {
            return null;
        }

        return $object;

    }//end toArray()
}//end class
