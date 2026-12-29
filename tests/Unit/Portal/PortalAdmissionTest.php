<?php

/**
 * Learniq PortalAdmission unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/specs/assessment/spec.md#requirement-portal-test-requests-are-accepted-only-from-portaliqs-signed-forward
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalAdmission;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An admission holds the verified claims and the subject of the forward it admitted.
 */
#[CoversClass(\OCA\Learniq\Portal\PortalAdmission::class)]
class PortalAdmissionTest extends TestCase {

	/**
	 * The claims and the subject come back exactly as they were given.
	 *
	 * @return void
	 */
	public function testHoldsClaimsAndSubject(): void {
		$claims    = ['iss' => 'portaliq', 'learnerRef' => 'learner-7'];
		$admission = new PortalAdmission(claims: $claims, subject: 'learner-7');

		$this->assertSame(expected: $claims, actual: $admission->claims);
		$this->assertSame(expected: 'learner-7', actual: $admission->subject);
	}//end testHoldsClaimsAndSubject()

	/**
	 * Two admissions do not share their claims.
	 *
	 * @return void
	 */
	public function testAdmissionsAreIndependent(): void {
		$first  = new PortalAdmission(claims: ['aud' => 'a'], subject: 'one');
		$second = new PortalAdmission(claims: [], subject: 'two');

		$this->assertSame(expected: ['aud' => 'a'], actual: $first->claims);
		$this->assertSame(expected: [], actual: $second->claims);
		$this->assertNotSame(expected: $first->subject, actual: $second->subject);
	}//end testAdmissionsAreIndependent()
}//end class
