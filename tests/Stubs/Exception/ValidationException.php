<?php

/**
 * Stub of OpenRegister's ValidationException for unit tests.
 *
 * The real class lives in the openregister app (thrown by ObjectService when a
 * saved object breaks its schema); unit tests run without that app installed.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Stubs
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use Exception;

/**
 * Minimal stand-in: only the message matters to learniq's callers.
 */
class ValidationException extends Exception {
}//end class
