<?php

/**
 * Learniq Lifecycle Write Listener Registrar
 *
 * One of the domain-scoped registrars `Application::register()` delegates its
 * event-listener wiring to. This one wires the listeners that write the
 * results of self-loop lifecycle transitions. OpenRegister runs neither a
 * `requires` guard nor a transition action when the lifecycle value does not
 * change, so those writes run on ObjectTransitionedEvent instead (learniq#983).
 * It also wires LearnerUserIdStamp, which writes a learner's Nextcloud user id
 * next to the LearnerProfile uuid on every create and update of
 * ExternalTrainingRecord, ExemptionCase and FraudCase.
 *
 * @category Listener
 * @package  OCA\Learniq\Listener\Registrar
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
 * @spec openspec/specs/certification/spec.md#requirement-offertowallet-transition-pushes-an-issued-credential-to-the-eudi-wallet
 */

declare(strict_types=1);

namespace OCA\Learniq\Listener\Registrar;

use OCA\Learniq\Listener\CredentialWalletTransitionListener;
use OCA\Learniq\Listener\MunicipalityFeedbackStampListener;
use OCA\Learniq\Listener\ReportCardPdfTransitionListener;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Wires the self-loop transition writers.
 *
 * @spec openspec/specs/certification/spec.md#requirement-offertowallet-transition-pushes-an-issued-credential-to-the-eudi-wallet
 */
class LifecycleWriteListenerRegistrar {
	use RegistersEventListeners;

	/**
	 * The transition handlers registered below return early unless the
	 * transitioned object is in register `learniq`, so each is narrowed to
	 * it (learniq#3608).
	 */
	private const LEARNIQ = ['learniq'];

	/**
	 * Register every self-loop transition writer.
	 *
	 * @param IRegistrationContext $context Nextcloud registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-offertowallet-transition-pushes-an-issued-credential-to-the-eudi-wallet
	 */
	public function register(IRegistrationContext $context): void {
		// Credential.offerToWallet and Credential.recordWalletClaim (issued -> issued).
		$this->registerEventListeners(
			context: $context,
			listeners: [[ObjectTransitionedEvent::class, CredentialWalletTransitionListener::class, self::LEARNIQ]]
		);

		// ReportCard.renderToPdf (finalised) and ReportCard.rerenderToPdf
		// (published-to-parents), both self-loops.
		$this->registerEventListeners(
			context: $context,
			listeners: [[ObjectTransitionedEvent::class, ReportCardPdfTransitionListener::class, self::LEARNIQ]]
		);

		// AttendanceFlag.recordMunicipalityFeedback (reported -> reported):
		// stamps municipalityFeedback.recordedBy/receivedAt.
		$this->registerEventListeners(
			context: $context,
			listeners: [[ObjectTransitionedEvent::class, MunicipalityFeedbackStampListener::class, self::LEARNIQ]]
		);

		// The learner field on ExternalTrainingRecord, ExemptionCase and
		// FraudCase is a LearnerProfile uuid, so the server writes the user id
		// next to it; read rules and notifications match on that. A stamp, not
		// a veto.
	}//end register()
}//end class
