<?php

/**
 * Learniq EnrolmentDocument unit tests.
 *
 * @category Tests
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
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-learner-asks-for-an-overview-of-her-results
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\EnrolmentDocument;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Template, title and failure reason per document kind.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\EnrolmentDocument::class)]
class EnrolmentDocumentTest extends TestCase {

	/**
	 * A proof and a results overview each carry their own template, title and failure; an unknown kind reads as a proof.
	 *
	 * @return void
	 */
	public function testFactsPerKind(): void {
		$proof = new EnrolmentDocument(kind: EnrolmentDocument::PROOF, enrolment: ['id' => 'en-1']);
		$results = new EnrolmentDocument(kind: EnrolmentDocument::RESULTS, enrolment: ['id' => 'en-1'], data: ['grades' => []]);
		$unknown = new EnrolmentDocument(kind: 'diploma', enrolment: []);

		self::assertSame(
			['proof-of-enrolment', 'Proof of enrolment, school year %s', 'render-failed'],
			[$proof->templateSlug(), $proof->title(), $proof->failure()]
		);
		self::assertSame(
			['results-overview', 'Results overview, school year %s', 'results-render-failed'],
			[$results->templateSlug(), $results->title(), $results->failure()]
		);
		self::assertSame(
			['proof-of-enrolment', 'Proof of enrolment, school year %s', 'render-failed'],
			[$unknown->templateSlug(), $unknown->title(), $unknown->failure()]
		);
		self::assertSame(['id' => 'en-1'], $results->enrolment);
		self::assertSame(['grades' => []], $results->data);
	}//end testFactsPerKind()
}//end class
