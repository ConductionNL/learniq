<?php

/**
 * Test stub of OpenRegister's HookStoppedException: thrown when a listener
 * (such as a lifecycle or flag guard) stops an object write.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Exception
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

use Exception;

/**
 * A write a listener refused.
 */
class HookStoppedException extends Exception {
}//end class
