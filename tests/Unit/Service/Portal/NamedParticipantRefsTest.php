<?php

/**
 * Named participant references are held as given.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\NamedParticipantRefs;
use PHPUnit\Framework\TestCase;

/**
 * The three references that name a participant on a booking.
 */
final class NamedParticipantRefsTest extends TestCase {

	/**
	 * Each reference is kept under its own name.
	 *
	 * @return void
	 */
	public function testEachReferenceIsKeptUnderItsOwnName(): void {
		$refs = new NamedParticipantRefs(organisationRef: 'co-1', bookingId: 'bk-2', learnerRef: 'lp-3');

		self::assertSame('co-1', $refs->organisationRef);
		self::assertSame('bk-2', $refs->bookingId);
		self::assertSame('lp-3', $refs->learnerRef);
	}//end testEachReferenceIsKeptUnderItsOwnName()
}//end class
