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
	 */
	public function testACohortCarriesAFreeTextNote(): void {
		$notes = $this->schemas['Cohort']['properties']['notes'];

		$this->assertSame('string', $notes['type']);
		$this->assertArrayNotHasKey('enum', $notes, 'free text, not a pick list');
	}//end testACohortCarriesAFreeTextNote()
}//end class
