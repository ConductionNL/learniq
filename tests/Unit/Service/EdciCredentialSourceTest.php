<?php

/**
 * Tests for EdciCredentialSource: what one Europass credential is built from.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/certification/spec.md#requirement-an-issued-certificate-carries-a-signed-europass-form
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use Error;
use OCA\Learniq\Service\EdciCredentialSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A credential source keeps exactly what the builder puts on it, and nothing until then.
 */
#[CoversClass(\OCA\Learniq\Service\EdciCredentialSource::class)]
class EdciCredentialSourceTest extends TestCase {

	/**
	 * The values the builder sets read back as they were set.
	 *
	 * @return void
	 */
	public function testItKeepsTheValuesTheBuilderSetsOnIt(): void {
		$source = new EdciCredentialSource();

		$source->credential   = ['id' => 'c-1', 'issuerDid' => 'did:web:example.org'];
		$source->course       = ['title' => 'First aid'];
		$source->learner      = ['name' => 'Sam'];
		$source->issuer       = ['name' => 'Example Academy'];
		$source->competences  = [['label' => 'Resuscitation']];
		$source->credentialId = 'urn:uuid:c-1';
		$source->issuerId     = 'did:web:example.org';

		$this->assertSame(expected: ['id' => 'c-1', 'issuerDid' => 'did:web:example.org'], actual: $source->credential);
		$this->assertSame(expected: ['title' => 'First aid'], actual: $source->course);
		$this->assertSame(expected: ['name' => 'Sam'], actual: $source->learner);
		$this->assertSame(expected: ['name' => 'Example Academy'], actual: $source->issuer);
		$this->assertSame(expected: [['label' => 'Resuscitation']], actual: $source->competences);
		$this->assertSame(expected: 'urn:uuid:c-1', actual: $source->credentialId);
		$this->assertSame(expected: 'did:web:example.org', actual: $source->issuerId);
	}//end testItKeepsTheValuesTheBuilderSetsOnIt()

	/**
	 * A credential without a course or a learner keeps null for each, not a default.
	 *
	 * @return void
	 */
	public function testACourseAndALearnerMayBeNull(): void {
		$source = new EdciCredentialSource();

		$source->course  = null;
		$source->learner = null;

		$this->assertNull(actual: $source->course);
		$this->assertNull(actual: $source->learner);
	}//end testACourseAndALearnerMayBeNull()

	/**
	 * The properties a source must be given.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function properties(): array {
		return [
			'credential'   => ['credential'],
			'course'       => ['course'],
			'learner'      => ['learner'],
			'issuer'       => ['issuer'],
			'competences'  => ['competences'],
			'credentialId' => ['credentialId'],
			'issuerId'     => ['issuerId'],
		];
	}//end properties()

	/**
	 * A property nobody has filled in refuses to be read, so a missing value never passes as empty.
	 *
	 * @param string $property The property name.
	 *
	 * @return void
	 */
	#[DataProvider('properties')]
	public function testAnUnfilledPropertyRefusesToBeRead(string $property): void {
		$source = new EdciCredentialSource();

		$this->expectException(exception: Error::class);
		$source->{$property};
	}//end testAnUnfilledPropertyRefusesToBeRead()

	/**
	 * Two sources do not share their values.
	 *
	 * @return void
	 */
	public function testTwoSourcesDoNotShareValues(): void {
		$first               = new EdciCredentialSource();
		$first->credentialId = 'urn:uuid:one';
		$second              = new EdciCredentialSource();
		$second->credentialId = 'urn:uuid:two';

		$this->assertSame(expected: 'urn:uuid:one', actual: $first->credentialId);
		$this->assertSame(expected: 'urn:uuid:two', actual: $second->credentialId);
	}//end testTwoSourcesDoNotShareValues()
}//end class
