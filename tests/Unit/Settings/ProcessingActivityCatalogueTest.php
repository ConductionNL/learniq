<?php

/**
 * Unit tests for the AVG Art. 30 processing-activity catalogue annotations
 * added to `learniq_register.json` by the `avg-verwerkingsregister` change.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Learniq is a THIN CONSUMER of OpenRegister's platform processing-activity
 * register (OR-PA-1..9): it declares its eleven processing activities (seven
 * from the original catalogue, the three pupil-dossier-notes activities —
 * scholiq-pupil-dossier-notes, scholiq-behaviour-incidents,
 * scholiq-wellbeing-checkins — plus scholiq-first-aid-incidents added by the
 * `learner-record-extras` change) as `x-openregister-processing` catalogue
 * annotations and opts the carrying schemas into OpenRegister's per-access
 * read-logging. The ProcessingActivity entity, validation, lifecycle,
 * versioning, review-due notifications, the aggregate Art. 30 export, and
 * the access gating all live in OpenRegister (ADR-022); Learniq owns NO
 * export service, controller, schema, or template.
 *
 * These tests assert:
 *   - the eleven activities are declared with the required catalogue fields;
 *   - each annotation opts the schema into read-logging and attributes to its
 *     own activity code (resolvable by OpenRegister's ProcessingLogService);
 *   - owner/review fields are present so OR-PA-1 review notifications fire,
 *     while Learniq ships NO notification rule of its own;
 *   - the register requires a processing-capable OpenRegister (>= 0.2.14);
 *   - Learniq ships NO route or controller that aggregates / exports
 *     processing activities (the export is OR-PA-7's).
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Verifies the processing-activity catalogue contract, the read-log opt-in,
 * the audit-pack inclusion step, and the no-export-engine guard.
 */
class ProcessingActivityCatalogueTest extends TestCase {

	/**
	 * Decoded register configuration.
	 *
	 * @var array<string, mixed>
	 */
	private array $config;

	/**
	 * Map of carrying schema => expected activity code.
	 *
	 * @var array<string, string>
	 */
	private const ACTIVITY_SCHEMAS = [
		'LearnerProfile' => 'scholiq-learner-administration',
		'AttendanceRecord' => 'scholiq-attendance-leerplicht',
		'Assessment' => 'scholiq-grading-assessment',
		'Attestation' => 'scholiq-attestations',
		'Credential' => 'scholiq-credentialing',
		'DossierReview' => 'scholiq-data-exchange',
		'AiFeature' => 'scholiq-ai-features',
		'DossierNote' => 'scholiq-pupil-dossier-notes',
		'BehaviourIncident' => 'scholiq-behaviour-incidents',
		'WellbeingCheckIn' => 'scholiq-wellbeing-checkins',
		'FirstAidIncident' => 'scholiq-first-aid-incidents',
	];

	/**
	 * Load the register configuration once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$path = __DIR__ . '/../../../lib/Settings/learniq_register.json';
		$raw = file_get_contents($path);
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$decoded = json_decode($raw, true);
		$this->assertIsArray($decoded, 'learniq_register.json must be valid JSON');
		$this->config = $decoded;

	}//end setUp()

	/**
	 * The eleven activities are declared, each on its carrying schema, with the
	 * required Art. 30 catalogue fields and its own attribution code.
	 *
	 * @return void
	 * @spec   openspec/specs/avg-verwerkingsregister/spec.md#scenario-the-privacy-officer-reviews-a-new-activity
	 */
	public function testTenActivitiesDeclaredWithCatalogueFields(): void {
		$schemas = $this->config['components']['schemas'] ?? [];
		$codes = [];

		foreach (self::ACTIVITY_SCHEMAS as $schemaName => $expectedCode) {
			$this->assertArrayHasKey($schemaName, $schemas, "schema $schemaName MUST exist");
			$processing = $schemas[$schemaName]['x-openregister-processing'] ?? null;
			$this->assertIsArray($processing, "$schemaName MUST carry x-openregister-processing");

			// Required Art. 30 catalogue fields.
			foreach (['code', 'naam', 'doelbinding', 'rechtsgrond', 'dataCategories', 'backend', 'retentionReference', 'grondslagSource'] as $field) {
				$this->assertArrayHasKey($field, $processing, "$schemaName.$field MUST be declared");
				$this->assertNotEmpty($processing[$field], "$schemaName.$field MUST be non-empty");
			}

			$this->assertSame($expectedCode, $processing['code'], "$schemaName MUST declare code $expectedCode");
			$codes[] = $processing['code'];
		}

		$this->assertCount(11, array_unique($codes), 'Exactly eleven distinct activity codes expected');

	}//end testTenActivitiesDeclaredWithCatalogueFields()

	/**
	 * Each annotation opts the schema into read-logging and attributes reads
	 * to its own activity code (resolvable by OpenRegister by code).
	 *
	 * @return void
	 */
	public function testActivitiesOptInToReadLoggingAndSelfAttribute(): void {
		$schemas = $this->config['components']['schemas'] ?? [];

		foreach (self::ACTIVITY_SCHEMAS as $schemaName => $expectedCode) {
			$processing = $schemas[$schemaName]['x-openregister-processing'];

			$this->assertTrue(
				($processing['logReads'] ?? false) === true,
				"$schemaName MUST opt into per-access read logging (logReads: true)"
			);

			$this->assertArrayHasKey('attribution', $processing, "$schemaName MUST declare attribution");
			$this->assertSame(
				$expectedCode,
				$processing['attribution']['default'] ?? null,
				"$schemaName attribution.default MUST reference its own activity code"
			);

			$this->assertArrayHasKey('subjectIdFields', $processing, "$schemaName MUST declare subjectIdFields (may be empty)");
			$this->assertIsArray($processing['subjectIdFields']);
		}

	}//end testActivitiesOptInToReadLoggingAndSelfAttribute()

	/**
	 * Each activity carries owner/review fields so OpenRegister's review-due
	 * notification (OR-PA-1) fires — and Learniq ships NO notification rule of
	 * its own for processing-activity reviews.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-review-reminders-come-from-the-platform
	 */
	public function testOwnerReviewFieldsPresentAndNoLearniqNotificationRule(): void {
		$schemas = $this->config['components']['schemas'] ?? [];

		foreach (self::ACTIVITY_SCHEMAS as $schemaName => $code) {
			$processing = $schemas[$schemaName]['x-openregister-processing'];

			foreach (['ownerUserId', 'reviewIntervalMonths', 'nextReviewAt'] as $field) {
				$this->assertArrayHasKey($field, $processing, "$schemaName.$field MUST be set so OR-PA-1 review notifications fire");
				$this->assertNotEmpty($processing[$field], "$schemaName.$field MUST be non-empty");
			}

			// Seeds arrive as drafts; the privacy officer activates them.
			$this->assertSame('draft', $processing['lifecycle'] ?? null, "$schemaName MUST seed as a draft");

			// No notification rule referencing processing-activity reviews lives
			// in the carrying schema — the platform owns the notification.
			$encoded = (string)json_encode($schemas[$schemaName]['x-openregister-notifications'] ?? []);
			$this->assertStringNotContainsStringIgnoringCase(
				'review',
				$encoded,
				"$schemaName MUST NOT declare a processing-activity review notification rule"
			);
		}

	}//end testOwnerReviewFieldsPresentAndNoLearniqNotificationRule()

	/**
	 * The seeded learner administration activity names the special personal
	 * data it processes, the four pupil-dossier activities are seeded beside
	 * it, and every seeded entry is a draft until it is activated.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-fresh-install-seeds-the-register-as-drafts
	 */
	public function testFreshInstallSeedsTheLearnerAdministrationAndDossierActivitiesAsDrafts(): void {
		$schemas = $this->config['components']['schemas'] ?? [];

		$learner = $schemas['LearnerProfile']['x-openregister-processing'];
		$this->assertStringContainsStringIgnoringCase('leerlingadministratie', $learner['naam']);
		foreach (['bsnEncrypted', 'eckId', 'schoolId', 'address', 'emergencyContacts', 'medicalConditions', 'allergies'] as $category) {
			$this->assertContains($category, $learner['dataCategories'], "Learner administration MUST name $category");
		}

		$seededCodes = [];
		foreach ($schemas as $schema) {
			if (isset($schema['x-openregister-processing']) === true) {
				$seededCodes[] = $schema['x-openregister-processing']['code'];
				$this->assertSame('draft', $schema['x-openregister-processing']['lifecycle'] ?? null);
			}
		}

		foreach (['scholiq-pupil-dossier-notes', 'scholiq-behaviour-incidents', 'scholiq-wellbeing-checkins', 'scholiq-first-aid-incidents'] as $code) {
			$this->assertContains($code, $seededCodes, "$code MUST be seeded");
		}

	}//end testFreshInstallSeedsTheLearnerAdministrationAndDossierActivitiesAsDrafts()

	/**
	 * A mentor's read of a dossier note and a teacher's write of a grade entry
	 * are audited with the learner they concern and the activity they belong
	 * to: the schema opts into read logging, names its learner field, and
	 * attributes every entry to its own catalogue code.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-read-of-a-dossier-note-is-logged
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-an-audit-entry-carries-its-purpose
	 */
	public function testDossierNoteAndGradeEntryAuditEntriesNameTheLearnerAndTheirPurpose(): void {
		$schemas  = $this->config['components']['schemas'] ?? [];
		$expected = [
			'DossierNote' => 'scholiq-pupil-dossier-notes',
			'GradeEntry'  => 'learniq-assessment-and-results',
		];

		foreach ($expected as $schemaName => $code) {
			$processing = $schemas[$schemaName]['x-openregister-processing'];

			$this->assertTrue($processing['logReads'] === true, "$schemaName reads MUST be logged");
			$this->assertSame($code, $processing['code'], "$schemaName MUST belong to its activity");
			$this->assertSame($code, $processing['attribution']['default'], "$schemaName entries MUST carry that activity");
			$this->assertSame('learnerId', $processing['subjectIdFields']['learnerId'], "$schemaName entries MUST name the learner");
		}

	}//end testDossierNoteAndGradeEntryAuditEntriesNameTheLearnerAndTheirPurpose()

	/**
	 * The register requires the OpenRegister version that ships the per-access
	 * read-logging dialect (>= 0.2.14).
	 *
	 * @return void
	 */
	public function testRegisterRequiresProcessingCapableOpenRegister(): void {
		$constraint = (string)($this->config['x-openregister']['openregister'] ?? '');
		$this->assertNotSame('', $constraint, 'OpenRegister version constraint MUST be declared');

		// Extract the minor version from a `^vX.Y.Z` style constraint.
		$this->assertMatchesRegularExpression('/0\.2\.(1[4-9]|[2-9][0-9]|[3-9])/', $constraint, 'OpenRegister constraint MUST be >= 0.2.14');

	}//end testRegisterRequiresProcessingCapableOpenRegister()

	/**
	 * The compliance audit-pack writer includes the platform-generated
	 * verwerkingsregister artefact and degrades loudly when the platform
	 * capability is absent — and ships NO export engine of its own.
	 *
	 * @return void
	 * @spec   openspec/specs/avg-verwerkingsregister/spec.md#scenario-audit-pack-includes-the-register
	 * @spec   openspec/specs/avg-verwerkingsregister/spec.md#scenario-platform-capability-absent-fails-loudly
	 */
	public function testAuditPackIncludesVerwerkingsregisterAndFailsLoudly(): void {
		// The audit-pack writer spans the controller and the collaborators it
		// delegates to (AuditPackBuilder assembles the artefact set,
		// VerwerkingsregisterCsvBuilder sources the Art. 30 slice from OR).
		$writerFiles = [
			__DIR__ . '/../../../lib/Controller/AuditPackExportController.php',
			__DIR__ . '/../../../lib/Service/AuditPackBuilder.php',
			__DIR__ . '/../../../lib/Service/VerwerkingsregisterCsvBuilder.php',
		];

		$source = '';
		foreach ($writerFiles as $writerFile) {
			$this->assertFileExists($writerFile);
			$fileSource = file_get_contents($writerFile);
			$this->assertIsString($fileSource);
			$source .= $fileSource;
		}

		// The artefact is added to the ZIP file set.
		$this->assertStringContainsString(
			"'verwerkingsregister.csv'",
			$source,
			'The audit pack MUST include a verwerkingsregister.csv artefact'
		);

		// The artefact is fetched from OpenRegister's processing-log capability
		// (OR-PA-7/8) — learniq does not generate the register itself.
		$this->assertStringContainsString(
			'openregister.processingLog.index',
			$source,
			'The verwerkingsregister artefact MUST be sourced from OpenRegister, not generated by learniq'
		);

		// The capability-missing path degrades loudly, never silently.
		$this->assertStringContainsString(
			'PLATFORM CAPABILITY MISSING',
			$source,
			'A missing platform capability MUST surface a loud warning, never a silent omission'
		);

	}//end testAuditPackIncludesVerwerkingsregisterAndFailsLoudly()

	/**
	 * Learniq ships NO endpoint or controller that aggregates / exports
	 * processing activities — that surface is OpenRegister's (OR-PA-7), per
	 * ADR-022.
	 *
	 * @return void
	 */
	public function testNoLearniqProcessingExportEndpointExists(): void {
		$routesPath = __DIR__ . '/../../../appinfo/routes.php';
		$routes = include $routesPath;
		$this->assertIsArray($routes);

		$names = [];
		foreach (($routes['routes'] ?? []) as $route) {
			$names[] = strtolower((string)($route['name'] ?? ''));
		}

		$forbidden = ['verwerkingen', 'verwerkingsactiviteit', 'verwerkingsregister', 'processingactivit', 'art30', 'art-30'];
		foreach ($names as $name) {
			foreach ($forbidden as $needle) {
				$this->assertStringNotContainsString(
					$needle,
					$name,
					"Learniq MUST NOT register a processing-activity export route ($name) — the export is OR-PA-7's"
				);
			}
		}

		// No controller class implements an aggregation/export surface.
		$controllerDir = __DIR__ . '/../../../lib/Controller';
		$this->assertDirectoryExists($controllerDir);
		$hits = glob($controllerDir . '/*ProcessingActivit*Controller.php');
		if ($hits === false) {
			$hits = [];
		}

		$processingHits = glob($controllerDir . '/*Verwerking*Controller.php');
		if ($processingHits === false) {
			$processingHits = [];
		}

		$hits = array_merge($hits, $processingHits);
		$this->assertSame([], $hits, 'Learniq MUST NOT ship a processing-activity / verwerkingsregister controller');

		// No schema named ProcessingActivity is defined in learniq's register —
		// the entity is OpenRegister's (OR-PA-1).
		$schemas = $this->config['components']['schemas'] ?? [];
		$this->assertArrayNotHasKey('ProcessingActivity', $schemas, 'Learniq MUST NOT define a ProcessingActivity schema — the entity is OR-PA-1');

	}//end testNoLearniqProcessingExportEndpointExists()
	/**
	 * Every registered purpose that declares a review carries a yearly interval and a dated next review.
	 *
	 * @return void
	 * @spec   openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-purpose-with-a-yearly-review
	 */
	public function testEveryPurposeNamesAnIntervalAndANextReviewDate(): void {
		$declared = 0;
		foreach (($this->config['components']['schemas'] ?? []) as $name => $schema) {
			$processing = $schema['x-openregister-processing'] ?? null;
			if (is_array($processing) === false || array_key_exists('reviewIntervalMonths', $processing) === false) {
				continue;
			}

			$declared++;
			$this->assertSame(12, $processing['reviewIntervalMonths'], "$name MUST review yearly");
			$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', (string) ($processing['nextReviewAt'] ?? ''), "$name MUST carry a dated nextReviewAt");
		}

		$this->assertGreaterThanOrEqual(11, $declared, 'at least the eleven catalogue activities declare a review');

	}//end testEveryPurposeNamesAnIntervalAndANextReviewDate()

}//end class
