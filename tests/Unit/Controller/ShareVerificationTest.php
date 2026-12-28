<?php

/**
 * Learniq ShareVerification unit tests.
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
 * @spec openspec/specs/certification/spec.md#requirement-the-verification-link-opens-a-page-that-says-in-words-what-was-checked
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\ShareVerification;
use PHPUnit\Framework\TestCase;

/**
 * The verification outcome carries a refusal reason or a bundle, never both by default.
 */
class ShareVerificationTest extends TestCase
{
    public function testRefusalHasReasonAndNoBundle(): void
    {
        $result = new ShareVerification('expired');

        $this->assertSame('expired', $result->reason);
        $this->assertNull($result->bundle);
    }//end testRefusalHasReasonAndNoBundle()

    public function testSuccessHasBundleAndNoReason(): void
    {
        $result = new ShareVerification(null, ['id' => 'c1']);

        $this->assertNull($result->reason);
        $this->assertSame(['id' => 'c1'], $result->bundle);
    }//end testSuccessHasBundleAndNoReason()
}//end class
