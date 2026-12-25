<?php

/**
 * Learniq listener reads
 *
 * The reads an object listener shares: the schema slug of the entity being
 * written, and one object of the learniq register as a row.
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
 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

/**
 * For a listener that holds `$this->schemaResolver`, `$this->objectService` and `$this->logger`.
 *
 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
 */
trait ListenerReads {

	use ListenerObjectAccess;

	/**
	 * The schema slug of the entity being written, or '' when it cannot be known.
	 *
	 * Not knowing the schema is not knowing it is ours: never break another
	 * app's writes.
	 *
	 * @param ObjectEntity $entity The object being written.
	 *
	 * @return string
	 *
	 * @spec exclude shared listener helper: it carries the guard reading of the callers' own specs and adds no behaviour of its own
	 */
	private function guardSlugOrEmpty(ObjectEntity $entity): string {
		try {
			return (string)$this->schemaResolver->guardSchemaSlug(entity: $entity);
		} catch (Throwable) {
			return '';
		}
	}//end guardSlugOrEmpty()
}//end trait
