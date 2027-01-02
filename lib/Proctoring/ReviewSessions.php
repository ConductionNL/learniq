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

use OCA\OpenRegister\Exception\HookStoppedException;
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
            $page = $this->page(offset: $offset);
            if ($page === null) {
                return null;
            }

            array_push($rows, ...array_values(array_filter(array_map(fn (mixed $object): ?array => $this->toArray(object: $object), $page))));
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
            $options = new ObjectFindOptions(register: self::REGISTER, schema: $schema);
            return $this->toArray(object: $this->objectService->find(id: $id, options: $options, _rbac: false, _multitenancy: false));
        } catch (Throwable $e) {
            $this->logger->info('Learniq: proctoring review lookup failed', ['schema' => $schema, 'reason' => $e->getMessage()]);
            return null;
        }

    }//end one()


    /**
     * Save a session with its new flags. The guard on the save decides
     * whether the caller may, and throws when not.
     *
     * @param string               $sessionId The session id.
     * @param array<string, mixed> $session   The session with its new flags.
     *
     * @return array<string, mixed>|null The saved session.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function save(string $sessionId, array $session): ?array
    {
        unset($session['@self']);
        $options = new ObjectSaveOptions(
            target: new ObjectFindTarget(register: self::REGISTER, schema: self::SESSION),
            uuid: $sessionId
        );

        return $this->toArray(object: $this->objectService->saveObject(object: $session, options: $options, _rbac: false, _multitenancy: false));

    }//end save()


    /**
     * Save a session, or return the flag guard's refusal. Any other failure
     * is thrown, so its detail never reaches the caller as a reason.
     *
     * @param string               $sessionId The session id.
     * @param array<string, mixed> $session   The session with its new flags.
     *
     * @return string|null Null when saved, else the guard's refusal.
     *
     * @spec openspec/specs/assessment/spec.md#requirement-staff-reach-the-proctoring-flag-review-page
     */
    public function saveUnlessRefused(string $sessionId, array $session): ?string
    {
        try {
            $this->save(sessionId: $sessionId, session: $session);
        } catch (HookStoppedException $refusal) {
            return $refusal->getMessage();
        }

        return null;

    }//end saveUnlessRefused()


    /**
     * One page of sessions, or null when the read failed.
     *
     * @param int $offset The first row.
     *
     * @return array<int, mixed>|null The objects.
     */
    private function page(int $offset): ?array
    {
        $config = [
            'filters' => ['register' => self::REGISTER, 'schema' => self::SESSION],
            'limit'   => self::READ_LIMIT,
            'offset'  => $offset,
        ];
        try {
            return $this->objectService->findAll(config: $config, _rbac: false, _multitenancy: false);
        } catch (Throwable $e) {
            $this->logger->warning('Learniq: proctoring session read failed', ['reason' => $e->getMessage()]);
            return null;
        }

    }//end page()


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
