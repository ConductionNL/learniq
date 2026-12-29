<?php

/**
 * EdciCredentialSource: the sources of one Europass payload.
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
 * @spec openspec/specs/certification/spec.md#requirement-an-issued-certificate-carries-a-signed-europass-form
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use Error;
use OCA\Learniq\Service\EdciCredentialSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A credential source keeps what the payload builder fills in, and nothing before that.
 */
#[CoversClass(\OCA\Learniq\Service\EdciCredentialSource::class)]
class EdciCredentialSourceTest extends TestCase {

	/**
	 * Every source reads back as it was set, including the nullable course and learner.
	 *
	 * @return void
	 */
	public function testItKeepsTheSourcesTheBuilderSetsOnIt(): void {
		$source = new EdciCredentialSource();

		$source->credential   = ['id' => 'cred-1', 'kind' => 'certificate'];
		$source->course       = null;
		$source->learner      = ['givenName' => 'Sam', 'familyName' => 'Jansen'];
		$source->issuer       = ['name' => 'Academy', 'identifier' => '12345678', 'identifierScheme' => 'KvK'];
		$source->competences  = [['id' => 'c-1', 'title' => 'Welding']];
		$source->credentialId = 'urn:uuid:cred-1';
		$source->issuerId     = 'did:web:academy.example';

		$this->assertSame(expected: 'cred-1', actual: $source->credential['id']);
		$this->assertNull(actual: $source->course);
		$this->assertSame(expected: 'Sam', actual: $source->learner['givenName']);
		$this->assertSame(expected: 'KvK', actual: $source->issuer['identifierScheme']);
		$this->assertSame(expected: [['id' => 'c-1', 'title' => 'Welding']], actual: $source->competences);
		$this->assertSame(expected: 'urn:uuid:cred-1', actual: $source->credentialId);
		$this->assertSame(expected: 'did:web:academy.example', actual: $source->issuerId);
	}//end testItKeepsTheSourcesTheBuilderSetsOnIt()

	/**
	 * A source nobody filled in refuses to be read, so an empty payload cannot be signed by accident.
	 *
	 * @return void
	 */
	public function testAnUnfilledSourceRefusesToBeRead(): void {
		$source = new EdciCredentialSource();

		$this->expectException(exception: Error::class);
		$this->assertSame(expected: '', actual: $source->issuerId);
	}//end testAnUnfilledSourceRefusesToBeRead()
}//end class
