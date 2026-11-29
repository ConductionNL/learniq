<?php

/**
 * Learniq Settled Payment Request
 *
 * Shillinq's settled signal on a PaymentRequest: shillinq stamps `settledAt`
 * once, the first time the request counts as paid, and never clears it. The
 * edge is the update whose old object has no `settledAt` and whose new one
 * has. Shared by the listeners that react to it: a settled fee grants the
 * learner's entitlement, a settled booking invoice marks the booking paid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payments/spec.md#requirement-a-settled-shillinq-contribution-grants-the-learners-entitlement
 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;

/**
 * Reads shillinq's settled edge off a PaymentRequest update.
 *
 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
 */
trait SettledPaymentRequest {

	/**
	 * The PaymentRequest after the update when this update is the settled
	 * edge (no settledAt before, one now), else null.
	 *
	 * @param ObjectUpdatedEvent $event The update of a PaymentRequest.
	 *
	 * @return array<string,mixed>|null
	 *
	 * @spec openspec/specs/payments/spec.md#requirement-a-settled-shillinq-contribution-grants-the-learners-entitlement
	 * @spec openspec/changes/academy-invoices-on-the-portal/specs/portal-contribution/spec.md#requirement-a-paid-invoice-reads-paid-on-its-booking
	 */
	private function settledRequest(ObjectUpdatedEvent $event): ?array {
		$new = $this->objectData(entity: $event->getNewObject());
		$old = $this->objectData(entity: $event->getOldObject());
		if (empty($new['settledAt']) === true || empty($old['settledAt']) === false) {
			return null;
		}

		return $new;
	}//end settledRequest()

	/**
	 * An entity's object data, or [] when there is none.
	 *
	 * @param ObjectEntity|null $entity The entity.
	 *
	 * @return array<string,mixed>
	 */
	private function objectData(?ObjectEntity $entity): array {
		$data = $entity?->getObject();
		if (is_array($data) === false) {
			return [];
		}

		return $data;
	}//end objectData()
}//end trait
