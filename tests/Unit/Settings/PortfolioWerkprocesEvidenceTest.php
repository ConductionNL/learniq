<?php

/**
 * Unit tests for the BPV evidence kind of a PortfolioEntry, checked against the shipped register schema.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://learniq.nl
 *
 * @spec openspec/specs/eportfolio/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use OCA\Learniq\Tests\Support\RegisterSchemaPayloads;
use PHPUnit\Framework\TestCase;

/**
 * A PortfolioEntry that evidences a confirmed WerkprocesAssessment validates against the schema.
 */
class PortfolioWerkprocesEvidenceTest extends TestCase {
	use RegisterSchemaPayloads;

	private const UUID = '11111111-1111-4111-8111-111111111111';

	/**
	 * A portfolio entry of a kind, with the required fields and the optional assessment id.
	 *
	 * @param string      $kind         The evidence kind.
	 * @param string|null $assessmentId The werkprocesAssessmentId, when set.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private static function entry(string $kind, ?string $assessmentId): array {
		$payload = [
			'portfolioId' => self::UUID,
			'learnerId' => 'leerling-001',
			'title' => 'Werkproces 1.1',
			'evidenceKind' => $kind,
			'tenant_id' => self::UUID,
		];
		if ($assessmentId !== null) {
			$payload['werkprocesAssessmentId'] = $assessmentId;
		}

		return $payload;
	}//end entry()

	/**
	 * Scenario: A BPV learner evidences a confirmed WerkprocesAssessment.
	 *
	 * @return void
	 * @spec   openspec/specs/eportfolio/spec.md#scenario-a-bpv-learner-evidences-a-confirmed-werkprocesassessment
	 */
	public function testAnEntryEvidencesAWerkprocesAssessment(): void {
		$this->assertNull(self::schemaError(slug: 'portfolio-entry', payload: self::entry(kind: 'werkproces-assessment', assessmentId: self::UUID)));

		$property = self::shippedSchema(slug: 'portfolio-entry')['properties']['werkprocesAssessmentId'];
		$this->assertSame('WerkprocesAssessment', $property['$ref']);
		$this->assertTrue($property['nullable'], 'the id is only set for this evidence kind');
	}//end testAnEntryEvidencesAWerkprocesAssessment()

	/**
	 * An evidence kind the schema does not list is refused, so the kind above is a real choice.
	 *
	 * @return void
	 */
	public function testAnUnknownEvidenceKindIsRefused(): void {
		$this->assertNotNull(self::schemaError(slug: 'portfolio-entry', payload: self::entry(kind: 'hearsay', assessmentId: null)));
	}//end testAnUnknownEvidenceKindIsRefused()
}//end class
