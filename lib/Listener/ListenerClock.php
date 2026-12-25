<?php

/**
 * Learniq listener clock
 *
 * The current moment, read from the injected time factory, for a listener that stamps times.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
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
 * @spec exclude shared listener helper: it carries the clock reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use DateTimeImmutable;

/**
 * For a listener that holds `$this->timeFactory`.
 *
 * @spec exclude shared listener helper: it carries the clock reading of the callers' own specs and adds no behaviour of its own
 */
trait ListenerClock {

	/**
	 * The current moment from the injected time factory, so a test can fix it.
	 *
	 * @return DateTimeImmutable
	 *
	 * @spec exclude shared listener helper: it carries the clock reading of the callers' own specs and adds no behaviour of its own
	 */
	private function clockNow(): DateTimeImmutable {
		return (new DateTimeImmutable())->setTimestamp($this->timeFactory->getTime());
	}//end clockNow()
}//end trait
