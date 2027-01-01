<?php

/**
 * Unit tests for the school-structure scenarios the shipped register schema decides: School, Location (Vestiging), Room, Session and Cohort fields.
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
 * @spec openspec/specs/school-structure/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The register declares the fields each school-structure scenario sets, with the types and limits the scenario relies on.
 */
class SchoolStructureRegisterScenariosTest extends TestCase {

	/**
	 * The schemas of the register.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas;

	/**
	 * Load the register once per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json');
		$this->assertNotFalse($raw, 'learniq_register.json must be readable');

		$config = json_decode($raw, true);
		$this->assertIsArray($config);
		$this->schemas = $config['components']['schemas'];
	}//end setUp()

	/**
	 * Scenario: A coordinator creates a Room with capacity and facilities.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-coordinator-creates-a-room-with-capacity-and-facilities
	 */
	public function testARoomCarriesCapacityKindAndFacilities(): void {
		$room = $this->schemas['Room'];

		$this->assertSame('integer', $room['properties']['capacity']['type']);
		$this->assertSame(1, $room['properties']['capacity']['minimum']);
		$this->assertContains('classroom', $room['properties']['kind']['enum']);
		$this->assertSame('array', $room['properties']['facilities']['type']);
		$this->assertSame([], $room['properties']['facilities']['default']);
		$this->assertEqualsCanonicalizing(['name', 'capacity', 'kind', 'tenant_id'], $room['required']);
	}//end testARoomCarriesCapacityKindAndFacilities()

	/**
	 * Scenario: A Session references a real Room instead of only a free-text location.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-session-references-a-real-room-instead-of-only-a-free-text-location
	 */
	public function testASessionReferencesARoomAndKeepsItsLocationField(): void {
		$session = $this->schemas['Session'];

		$this->assertSame('Room', $session['properties']['roomId']['$ref']);
		$this->assertTrue($session['properties']['roomId']['nullable']);
		$this->assertArrayHasKey('location', $session['properties'], 'the free-text location stays');
		$this->assertNotContains('roomId', $session['required']);
	}//end testASessionReferencesARoomAndKeepsItsLocationField()

	/**
	 * Scenario: A school and its locations are recorded.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-school-and-its-locations-are-recorded
	 */
	public function testALocationResolvesBackToItsSchool(): void {
		$location = $this->schemas['Vestiging'];

		$this->assertSame('School', $location['properties']['schoolId']['$ref']);
		$this->assertContains('schoolId', $location['required']);
		$this->assertContains('brin', $this->schemas['School']['required']);
	}//end testALocationResolvesBackToItsSchool()

	/**
	 * Scenario: A montessori school records its pedagogical concept.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-montessori-school-records-its-pedagogical-concept
	 */
	public function testAMontessoriSchoolRecordsItsPedagogicalConcept(): void {
		$concept = $this->schemas['School']['properties']['pedagogicalConcept'];

		$this->assertSame(
			['regular', 'montessori', 'dalton', 'jenaplan', 'freinet', 'vrijeschool', 'other'],
			$concept['enum']
		);
		$this->assertSame('regular', $concept['default']);
	}//end testAMontessoriSchoolRecordsItsPedagogicalConcept()

	/**
	 * Scenario: A vestiging with a separate onderwijslocatie is recorded.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-vestiging-with-a-separate-onderwijslocatie-is-recorded
	 */
	public function testALocationKeepsBothCodesIndependently(): void {
		$properties = $this->schemas['Vestiging']['properties'];

		$this->assertSame('string', $properties['vestigingscode']['type']);
		$this->assertSame('string', $properties['onderwijslocatiecode']['type']);
		$this->assertTrue($properties['onderwijslocatiecode']['nullable']);
		$this->assertContains('vestigingscode', $this->schemas['Vestiging']['required']);
		$this->assertNotContains('onderwijslocatiecode', $this->schemas['Vestiging']['required']);
	}//end testALocationKeepsBothCodesIndependently()

	/**
	 * Scenario: A groep is assigned to its location.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-groep-is-assigned-to-its-location
	 */
	public function testACohortNamesExactlyOneLocation(): void {
		$location = $this->schemas['Cohort']['properties']['locationId'];

		$this->assertSame('string', $location['type'], 'one UUID, never an array');
		$this->assertSame('uuid', $location['format']);
		$this->assertSame('Vestiging', $location['$ref']);
	}//end testACohortNamesExactlyOneLocation()

	/**
	 * Scenario: A coordinator adds a note to a group.
	 *
	 * @return void
	 * @spec   openspec/specs/school-structure/spec.md#scenario-a-coordinator-adds-a-note-to-a-group
	 */
	public function testACohortCarriesAFreeTextNote(): void {
		$notes = $this->schemas['Cohort']['properties']['notes'];

		$this->assertSame('string', $notes['type']);
		$this->assertArrayNotHasKey('enum', $notes, 'free text, not a pick list');
	}//end testACohortCarriesAFreeTextNote()

	/**
	 * Scenario: A PTA declares a profiel's mandatory vak combination and a capacity limit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-pta-declares-a-profiels-mandatory-vak-combination-and-a-capacity-limit
	 */
	public function testAPlanDeclaresMandatoryCombinationsAndACapacityLimit(): void {
		$rules = $this->schemas['CurriculumPlan']['properties']['electiveRules'];

		$this->assertSame('object', $rules['type']);
		$this->assertTrue($rules['nullable'], 'a plan without rules stays valid');
		$this->assertNull($rules['default']);
		$this->assertNotContains('electiveRules', $this->schemas['CurriculumPlan']['required']);

		$combinations = $rules['properties']['mandatoryCombinations'];
		$this->assertSame('array', $combinations['type']);
		$this->assertSame('array', $combinations['items']['type'], 'each combination is a set of courses');
		$this->assertSame('Course', $combinations['items']['items']['$ref']);
		$this->assertSame([], $combinations['default']);

		$capacity = $rules['properties']['capacityByCourseId'];
		$this->assertSame('object', $capacity['type']);
		$this->assertSame('integer', $capacity['additionalProperties']['type']);
		$this->assertSame(0, $capacity['additionalProperties']['minimum']);
	}//end testAPlanDeclaresMandatoryCombinationsAndACapacityLimit()

	/**
	 * Scenario: SubjectChoice persists with its declared lifecycle.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-subjectchoice-persists-with-its-declared-lifecycle
	 */
	public function testASubjectChoiceStartsInDraftAndSubmitsThroughTheConsentGuard(): void {
		$choice    = $this->schemas['SubjectChoice'];
		$lifecycle = $choice['x-openregister-lifecycle'];

		$this->assertSame('lifecycle', $lifecycle['property']);
		$this->assertSame('draft', $lifecycle['initial']);
		$this->assertSame(['from' => 'draft', 'to' => 'submitted'], array_intersect_key($lifecycle['transitions']['submit'], ['from' => 1, 'to' => 1]));
		$this->assertSame('OCA\\Learniq\\Lifecycle\\SubjectChoiceConsentGuard', $lifecycle['transitions']['submit']['requires']);
		$this->assertEqualsCanonicalizing(['learnerId', 'curriculumPlanId', 'academicYear', 'tenant_id'], $choice['required']);
	}//end testASubjectChoiceStartsInDraftAndSubmitsThroughTheConsentGuard()

	/**
	 * Scenario: A coordinator creates a standing plusklas group.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-coordinator-creates-a-standing-plusklas-group
	 */
	public function testAPlusklasCohortNeedsNoProgrammeOrCourse(): void {
		$cohort = $this->schemas['Cohort'];

		$this->assertContains('plusklas', $cohort['properties']['kind']['enum']);
		$this->assertNotContains('programmeId', $cohort['required']);
		$this->assertNotContains('courseId', $cohort['required']);
		$this->assertNotContains('kind', $cohort['required']);
	}//end testAPlusklasCohortNeedsNoProgrammeOrCourse()

	/**
	 * Scenario: A location without a separate onderwijslocatie is unaffected.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/school-structure/spec.md#scenario-a-location-without-a-separate-onderwijslocatie-is-unaffected
	 */
	public function testALocationWithoutAnOnderwijslocatieResolvesToNull(): void {
		$location = $this->schemas['Vestiging'];
		$code     = $location['properties']['onderwijslocatiecode'];

		$this->assertTrue($code['nullable']);
		$this->assertNull($code['default']);
		$this->assertNotContains('onderwijslocatiecode', $location['required']);
		$this->assertContains('vestigingscode', $location['required']);
	}//end testALocationWithoutAnOnderwijslocatieResolvesToNull()
}//end class
