<?php

/**
 * Learniq MCP dialect register test.
 *
 * Learniq's agent tools are derived by OpenRegister from the
 * `x-openregister-mcp` blocks in the register (ADR-063), not written in PHP.
 * This test pins the curation: exactly five non-personal schemas opt in, only
 * read verbs, filters that are real properties, and a lifecycle read rule that
 * keeps drafts away from anyone outside the staff groups, since the deleted
 * hand-written provider enforced that in code.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/mcp-tool-surface/spec.md#requirement-exactly-five-curated-schemas-declare-the-mcp-dialect-req-001
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the curated, read-only MCP surface declared in the register.
 */
class McpDialectRegisterTest extends TestCase {

	/**
	 * The curated schemas and their live lifecycle match.
	 */
	private const CURATED = [
		'Course'     => ['$eq' => 'published'],
		'Lesson'     => ['$eq' => 'published'],
		'Programme'  => ['$eq' => 'published'],
		'Assignment' => ['$in' => ['published', 'closed']],
		'Regulation' => ['$eq' => 'published'],
	];

	/**
	 * The shipped schemas.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemas(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		return $register['components']['schemas'];
	}//end schemas()

	/**
	 * Only the five curated schemas carry the dialect, and all of them do.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-the-derived-catalogue-contains-only-the-curated-schemas
	 */
	public function testOnlyTheCuratedSchemasOptIn(): void {
		$optedIn = [];
		foreach (self::schemas() as $name => $schema) {
			if (isset($schema['configuration']['x-openregister-mcp']) === true) {
				$optedIn[] = $name;
			}
		}

		sort($optedIn);
		$expected = array_keys(self::CURATED);
		sort($expected);
		self::assertSame($expected, $optedIn);
		self::assertArrayNotHasKey('configuration', self::schemas()['Session'], 'Session carries learner ids and stays off.');
	}//end testOnlyTheCuratedSchemasOptIn()

	/**
	 * Every declared verb is a read verb with read scope and the read-only hint.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-no-derived-tool-mutates-a-learniq-object
	 */
	public function testTheSurfaceIsReadOnly(): void {
		foreach (array_keys(self::CURATED) as $name) {
			$mcp = self::schemas()[$name]['configuration']['x-openregister-mcp'];
			self::assertTrue($mcp['enabled']);
			self::assertSame(['search', 'get'], array_keys($mcp['tools']), "$name declares only search and get.");
			foreach ($mcp['tools'] as $verb => $config) {
				self::assertSame('read', $config['scope'], "$name.$verb scope");
				self::assertTrue($config['readOnlyHint'], "$name.$verb readOnlyHint");
			}
		}
	}//end testTheSurfaceIsReadOnly()

	/**
	 * The schemas that hold learner data or exam content carry no MCP dialect at all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-a-schema-without-the-dialect-derives-nothing
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-a-learner-data-schema-derives-no-tool-even-for-a-single-object-fetch
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-exam-item-banks-are-unreachable-from-the-agent-surface
	 */
	public function testLearnerDataAndExamSchemasDeriveNoTool(): void {
		$withheld = [
			'LearnerProfile', 'Enrolment', 'Submission', 'GradeEntry', 'FinalGrade', 'AssessmentResult',
			'CompetencyAttainment', 'AttendanceRecord', 'AttendanceFlag', 'LessonCompletion', 'XapiStatement',
			'EngagementScore', 'EngagementRiskFlag', 'BsaTrajectory', 'BsaProgressFlag', 'BsaWarning',
			'BsaDecision', 'FraudCase', 'ExemptionCase', 'DeliberationRecord', 'Attestation', 'Credential',
			'ExternalTrainingRecord', 'LearningPlan', 'LearningPlanEvaluation', 'Signature', 'SupportRequest',
			'TlvApplication', 'GradeNotification', 'ConferenceSignup', 'ConferenceSlot', 'ConferenceReport',
			'Praktijkopleider', 'BpvPlacement', 'Praktijkovereenkomst', 'PokSignature', 'WerkprocesAssessment',
			'BpvVisitReport', 'TeacherAvailability', 'Session', 'Cohort', 'ExcuseRequest', 'ProctoringSession',
			'Item', 'ItemBank', 'Assessment', 'Material',
		];
		foreach ($withheld as $name) {
			self::assertArrayHasKey($name, self::schemas(), "$name is a schema of the register.");
			self::assertArrayNotHasKey(
				'x-openregister-mcp',
				(self::schemas()[$name]['configuration'] ?? []),
				"$name must derive no MCP tool."
			);
		}
	}//end testLearnerDataAndExamSchemasDeriveNoTool()

	/**
	 * The app ships no tool provider that could shadow a derived tool.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-the-app-registers-no-tool-provider
	 */
	public function testTheAppShipsNoToolProvider(): void {
		$application = (string)file_get_contents(__DIR__ . '/../../../lib/AppInfo/Application.php');

		self::assertDoesNotMatchRegularExpression('/registerService\(\s*[^;]*IMcpToolProvider/s', $application);
		self::assertStringNotContainsString('mcpProvider', $application);

		$implementers = [];
		$files        = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../lib'));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php'
				&& preg_match('/implements\s[^{]*\bIMcpToolProvider\b/', (string)file_get_contents($file->getPathname())) === 1
			) {
				$implementers[] = $file->getFilename();
			}
		}

		self::assertSame([], $implementers);
	}//end testTheAppShipsNoToolProvider()

	/**
	 * Every search filter is a property of its schema (OpenRegister refuses the import otherwise).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-the-register-imports-without-a-dialect-validation-error
	 */
	public function testEverySearchFilterIsAProperty(): void {
		foreach (array_keys(self::CURATED) as $name) {
			$schema = self::schemas()[$name];
			foreach ($schema['configuration']['x-openregister-mcp']['tools']['search']['filters'] as $filter) {
				self::assertArrayHasKey($filter, $schema['properties'], "$name filter $filter");
			}
		}
	}//end testEverySearchFilterIsAProperty()

	/**
	 * Outside the staff groups, a signed-in user reads only live rows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-a-non-admin-search-returns-no-draft-courses
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-a-non-admin-get-on-a-draft-course-is-denied
	 * @spec openspec/specs/mcp-tool-surface/spec.md#scenario-an-admin-still-sees-drafts
	 */
	public function testDraftsAreStaffOnly(): void {
		foreach (self::CURATED as $name => $match) {
			$schema = self::schemas()[$name];
			$read   = $schema['authorization']['read'];
			self::assertNotContains('authenticated', $read, "$name gives no unconditional read to every user.");
			self::assertContains(['group' => 'authenticated', 'match' => ['lifecycle' => $match]], $read, "$name live-only rule");
			foreach ($read as $rule) {
				if (is_string($rule) === true) {
					self::assertContains($rule, $schema['authorization']['create'], "$name: unconditional reader $rule also writes the schema.");
				}
			}
		}
	}//end testDraftsAreStaffOnly()

	/**
	 * The search filters are exactly the lists REQ-004 names.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md#requirement-every-declared-search-filter-is-a-real-property-of-its-schema-req-004
	 */
	public function testTheSearchFiltersAreTheSpecifiedLists(): void {
		$expected = [
			'Course'     => ['code', 'level', 'language', 'lifecycle', 'mandatoryTraining', 'regulationSlug'],
			'Lesson'     => ['courseId', 'contentType', 'lifecycle', 'mandatoryTraining'],
			'Programme'  => ['code', 'level', 'lifecycle'],
			'Assignment' => ['courseId', 'sessionId', 'cohortId', 'lifecycle'],
			'Regulation' => ['slug', 'active', 'audienceScope', 'requiresAnnualRenewal', 'lifecycle'],
		];
		foreach ($expected as $name => $filters) {
			self::assertSame($filters, self::schemas()[$name]['configuration']['x-openregister-mcp']['tools']['search']['filters'], "$name filters");
		}
	}//end testTheSearchFiltersAreTheSpecifiedLists()

	/**
	 * The unconditional readers are exactly the staff groups REQ-005 names, and never `admin`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md#requirement-draft-and-archived-content-is-not-readable-by-non-admin-callers-req-005
	 */
	public function testTheUnconditionalReadersAreTheSpecifiedStaff(): void {
		$staff = ['instructors', 'hr', 'compliance-officers', 'team-leads'];
		$expected = [
			'Course'     => $staff,
			'Lesson'     => $staff,
			'Programme'  => $staff,
			'Assignment' => $staff,
			'Regulation' => ['compliance-officers', 'team-leads'],
		];
		foreach ($expected as $name => $groups) {
			$read = self::schemas()[$name]['authorization']['read'];
			self::assertSame($groups, array_values(array_filter($read, 'is_string')), "$name unconditional readers");
			self::assertNotContains('admin', $read, "$name lists admin; OpenRegister's admin bypass covers it.");
		}
	}//end testTheUnconditionalReadersAreTheSpecifiedStaff()
}//end class
