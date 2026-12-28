<?php

/**
 * Tests for ExamRegistrationServices: the services the registration controller needs.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\ExamRegistration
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
 * @spec openspec/specs/certification/spec.md#requirement-an-exam-registration-list-closes-at-its-moment-and-names-who-is-incomplete
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\ExamRegistration;

use OCA\Learniq\Kernel\Contracts\AdministrationTodayServiceInterface;
use OCA\Learniq\Kernel\Contracts\CertificateIssueServiceInterface;
use OCA\Learniq\Kernel\Contracts\ExamRegistrationServiceInterface;
use OCA\Learniq\Service\ExamRegistration\ExamRegistrationServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\ExamRegistration\ExamRegistrationServices::class)]
class ExamRegistrationServicesTest extends TestCase {

	/**
	 * Each service is kept under its own name.
	 *
	 * @return void
	 */
	public function testEachServiceIsKeptUnderItsName(): void {
		$lists        = $this->createMock(ExamRegistrationServiceInterface::class);
		$certificates = $this->createMock(CertificateIssueServiceInterface::class);
		$today        = $this->createMock(AdministrationTodayServiceInterface::class);

		$services = new ExamRegistrationServices(lists: $lists, certificates: $certificates, today: $today);

		self::assertSame($lists, $services->lists);
		self::assertSame($certificates, $services->certificates);
		self::assertSame($today, $services->today);
	}//end testEachServiceIsKeptUnderItsName()
}//end class
