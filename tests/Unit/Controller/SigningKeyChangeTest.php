<?php

/**
 * SigningKeyChange: the audit entry of one signing key change.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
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
 * @spec openspec/specs/nextcloud-app/spec.md#requirement-allow-the-credential-signing-key-to-be-rotated-from-settings
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\SigningKeyChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The signing key change.
 */
#[CoversClass(SigningKeyChange::class)]
class SigningKeyChangeTest extends TestCase {

	/**
	 * A first key is logged as generated, with actor, tenant and fingerprint.
	 *
	 * @return void
	 */
	public function testFirstKeyIsAuditedAsGenerated(): void {
		$change = new SigningKeyChange();
		$change->tenantId = 't1';
		$change->fingerprint = 'abc123';

		$event = $change->auditEvent('admin');

		self::assertSame(
			['action' => 'generated', 'actor' => 'admin', 'tenantId' => 't1', 'fingerprint' => 'abc123'],
			$event->getParameters()
		);
	}//end testFirstKeyIsAuditedAsGenerated()

	/**
	 * A replaced key is logged as rotated.
	 *
	 * @return void
	 */
	public function testReplacedKeyIsAuditedAsRotated(): void {
		$change = new SigningKeyChange();
		$change->rotated = true;

		self::assertSame('rotated', $change->auditEvent('unknown')->getParameters()['action']);
		self::assertSame('unknown', $change->auditEvent('unknown')->getParameters()['actor']);
	}//end testReplacedKeyIsAuditedAsRotated()

	/**
	 * The log line names all four facts.
	 *
	 * @return void
	 */
	public function testLogLineHasFourPlaceholders(): void {
		$message = (new SigningKeyChange())->auditEvent('a')->getLogMessage();

		self::assertSame(4, substr_count($message, '%s'));
	}//end testLogLineHasFourPlaceholders()
}//end class
