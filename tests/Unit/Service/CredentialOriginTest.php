<?php

/**
 * Unit tests for CredentialOrigin.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/certification/spec.md#requirement-a-migrated-certificate-keeps-its-dates-and-is-not-signed-as-learniqs-own
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CredentialOrigin;
use PHPUnit\Framework\TestCase;

/**
 * A credential taken over from the previous system is told apart from one Learniq issued.
 */
final class CredentialOriginTest extends TestCase {

	public function testACredentialWithSourceMigratedIsMigrated(): void {
		$this->assertTrue((new CredentialOrigin())->isMigrated(credential: ['source' => 'migrated', 'id' => 'c1']));
	}//end testACredentialWithSourceMigratedIsMigrated()

	public function testACredentialIssuedByLearniqIsNotMigrated(): void {
		$origin = new CredentialOrigin();

		$this->assertFalse($origin->isMigrated(credential: ['source' => 'issued']));
		$this->assertFalse($origin->isMigrated(credential: ['source' => 'Migrated']));
		$this->assertFalse($origin->isMigrated(credential: ['source' => null]));
		$this->assertFalse($origin->isMigrated(credential: []));
	}//end testACredentialIssuedByLearniqIsNotMigrated()
}//end class
