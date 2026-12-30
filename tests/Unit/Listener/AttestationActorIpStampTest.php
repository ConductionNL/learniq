<?php

/**
 * Learniq AttestationActorIpStamp unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/compliance-audit/spec.md#requirement-capture-attestations-with-full-provenance
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\AttestationActorIpStamp;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;

/**
 * The signing request's IP address is stamped on an attestation, server-side.
 */
class AttestationActorIpStampTest extends TestCase {

	private function stamp(string $slug = 'attestation', string $ip = '203.0.113.9'): AttestationActorIpStamp {
		$schemaResolver = $this->createMock(ListenerSchemaResolver::class);
		$schemaResolver->method('guardSchemaSlug')->willReturn($slug);
		$request = $this->createMock(IRequest::class);
		$request->method('getRemoteAddress')->willReturn($ip);

		return new AttestationActorIpStamp(schemaResolver: $schemaResolver, request: $request);
	}//end stamp()

	/**
	 * Signing a drafted attestation stamps the request's address and replaces one the client sent.
	 *
	 * @return void
	 */
	public function testSigningReplacesAClientSentIpWithTheRequestsAddress(): void {
		$event = new ObjectUpdatingEvent(
			OrEntityFactory::make(['lifecycle' => 'signed', 'actorIp' => '10.0.0.66', 'score' => 90], 'attestation'),
			OrEntityFactory::make(['lifecycle' => 'drafted', 'score' => 90], 'attestation')
		);
		$this->stamp()->handle($event);

		self::assertFalse($event->isPropagationStopped());
		self::assertSame('203.0.113.9', $event->getModifiedData()['actorIp']);
	}//end testSigningReplacesAClientSentIpWithTheRequestsAddress()

	/**
	 * An attestation created already signed is stamped as well.
	 *
	 * @return void
	 */
	public function testAnAttestationCreatedSignedIsStamped(): void {
		$event = new ObjectCreatingEvent(OrEntityFactory::make(['lifecycle' => 'signed', 'actorIp' => '10.0.0.66'], 'attestation'));
		$this->stamp(ip: '198.51.100.4')->handle($event);

		self::assertSame('198.51.100.4', $event->getModifiedData()['actorIp']);
	}//end testAnAttestationCreatedSignedIsStamped()

	/**
	 * A draft carries no address: nothing is stamped until it is signed.
	 *
	 * @return void
	 */
	public function testADraftIsNotStamped(): void {
		$event = new ObjectCreatingEvent(OrEntityFactory::make(['lifecycle' => 'drafted'], 'attestation'));
		$this->stamp()->handle($event);

		self::assertArrayNotHasKey('actorIp', $event->getModifiedData());
	}//end testADraftIsNotStamped()

	/**
	 * A write on an already signed attestation (its revocation) stamps nothing, so the stored address stays.
	 *
	 * @return void
	 */
	public function testAWriteOnAnAlreadySignedAttestationIsNotRestamped(): void {
		$event = new ObjectUpdatingEvent(
			OrEntityFactory::make(['lifecycle' => 'signed', 'actorIp' => '203.0.113.5'], 'attestation'),
			OrEntityFactory::make(['lifecycle' => 'signed', 'actorIp' => '203.0.113.5'], 'attestation')
		);
		$this->stamp(ip: '198.51.100.4')->handle($event);

		self::assertArrayNotHasKey('actorIp', $event->getModifiedData());
	}//end testAWriteOnAnAlreadySignedAttestationIsNotRestamped()

	/**
	 * Another schema's signed-looking write is left alone.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$event = new ObjectCreatingEvent(OrEntityFactory::make(['lifecycle' => 'signed'], 'lesson-completion'));
		$this->stamp(slug: 'lesson-completion')->handle($event);

		self::assertArrayNotHasKey('actorIp', $event->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()
}//end class
