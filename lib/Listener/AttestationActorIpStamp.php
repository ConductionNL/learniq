<?php

/**
 * Learniq Attestation Actor IP Stamp
 *
 * Decides, on the server, which IP address an attestation was signed from.
 *
 * `actorIp` is audit evidence: the audit pack shows where each signed
 * attestation came from. A value the client sends would let a signer name any
 * address, so the moment an attestation becomes signed (created signed, or
 * moving from drafted to signed) the address is the request's, and a sent
 * value is replaced. A draft carries none, and writes that do not sign leave
 * the field to AttestationFreezeListener.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener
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

namespace OCA\Learniq\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IRequest;

/**
 * Stamps the signing request's IP address on an attestation when it is signed.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/compliance-audit/spec.md#requirement-capture-attestations-with-full-provenance
 */
class AttestationActorIpStamp implements IEventListener {

	/**
	 * Schema slug this listener stamps.
	 */
	private const SCHEMA = 'attestation';

	/**
	 * The lifecycle state of a signed attestation.
	 */
	private const SIGNED = 'signed';

	/**
	 * Constructor.
	 *
	 * @param ListenerSchemaResolverInterface $schemaResolver Resolves the event entity's schema slug.
	 * @param IRequest                        $request        The request the write arrives in.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ListenerSchemaResolverInterface $schemaResolver,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Stamp the request's address when the write signs an attestation.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/compliance-audit/spec.md#requirement-capture-attestations-with-full-provenance
	 */
	#[\Override]
	public function handle(Event $event): void {
		$write = $this->attestationWrite(event: $event);
		if ($write === null) {
			return;
		}

		$modified = $write->event->getModifiedData();
		$written = array_merge((array)(new WrittenObject())->entityOf(event: $write->event)->getObject(), $modified);
		if (($written['lifecycle'] ?? '') !== self::SIGNED || $this->wasSigned(event: $write->event) === true) {
			return;
		}

		$write->event->setModifiedData(array_merge($modified, ['actorIp' => $this->request->getRemoteAddress()]));
	}//end handle()

	/**
	 * The write, when it is an open write on the attestation schema.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return SchemaWrite|null
	 */
	private function attestationWrite(Event $event): ?SchemaWrite {
		$write = (new SchemaWriteReader())->read(event: $event, schemaResolver: $this->schemaResolver);
		if ($write !== null && $write->slug === self::SCHEMA) {
			return $write;
		}

		return null;
	}//end attestationWrite()

	/**
	 * Whether the stored attestation was already signed (an update, not the signing).
	 *
	 * @param Event $event The write.
	 *
	 * @return bool
	 */
	private function wasSigned(Event $event): bool {
		if (($event instanceof ObjectUpdatingEvent) === false) {
			return false;
		}

		$old = ($event->getOldObject()?->getObject() ?? []);

		return ($old['lifecycle'] ?? '') === self::SIGNED;
	}//end wasSigned()
}//end class
