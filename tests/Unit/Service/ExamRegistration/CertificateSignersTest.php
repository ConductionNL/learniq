<?php

/**
 * Learniq CertificateSigners tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\ExamRegistration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\ExamRegistration;

use OCA\Learniq\Kernel\Contracts\CredentialSigningServiceInterface;
use OCA\Learniq\Kernel\Contracts\EuropassIssuerInterface;
use OCA\Learniq\Service\ExamRegistration\CertificateSigners;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The two signers a certificate is issued with travel together.
 */
#[CoversClass(\OCA\Learniq\Service\ExamRegistration\CertificateSigners::class)]
class CertificateSignersTest extends TestCase {

	/**
	 * Each signer is kept as given.
	 *
	 * @return void
	 */
	public function testItCarriesBothSigners(): void {
		$signing  = $this->createMock(CredentialSigningServiceInterface::class);
		$europass = $this->createMock(EuropassIssuerInterface::class);

		$signers = new CertificateSigners(signing: $signing, europass: $europass);

		self::assertSame($signing, $signers->signing);
		self::assertSame($europass, $signers->europass);
	}//end testItCarriesBothSigners()
}//end class
