<?php

/**
 * Tests for AuditPackContent: the manifest of an audit pack.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/compliance-audit/spec.md#requirement-export-audit-ready-zip-per-regulation-and-date-range
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\AuditPackContent;
use OCA\Learniq\Service\AuditPackScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\AuditPackContent::class)]
#[UsesClass(\OCA\Learniq\Service\AuditPackScope::class)]
class AuditPackContentTest extends TestCase {

	/**
	 * A broken chain cannot vouch for its key: the fingerprint reads unavailable
	 * even when the verification named one; a valid chain keeps it.
	 *
	 * @return void
	 * @spec   openspec/specs/compliance-audit/spec.md#scenario-audit-pack-exported-for-a-regulation
	 */
	public function testABrokenChainHidesTheKeyFingerprint(): void {
		$scope = new AuditPackScope(tenantId: 't-1', regulationSlug: 'bhv', dateFrom: '2026-01-01', dateTo: '2026-06-30');

		$broken = json_decode((new AuditPackContent(events: [['id' => 'e-1']], unattributed: 0, verification: ['valid' => false, 'brokenAt' => 3, 'keyFingerprint' => 'ab:cd']))->manifestJson(scope: $scope), true);
		self::assertSame(['broken', 'unavailable', 1], [$broken['signature_status'], $broken['key_fingerprint'], $broken['event_count']]);

		$valid = json_decode((new AuditPackContent(events: [], unattributed: 0, verification: ['valid' => true, 'keyFingerprint' => 'ab:cd']))->manifestJson(scope: $scope), true);
		self::assertSame(['valid', 'ab:cd'], [$valid['signature_status'], $valid['key_fingerprint']]);
	}//end testABrokenChainHidesTheKeyFingerprint()
}//end class
