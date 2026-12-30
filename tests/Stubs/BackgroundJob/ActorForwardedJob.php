<?php

/**
 * Minimal ActorForwardedJob stub for Learniq unit tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Service\Deferral\DeferredEntryStore;
use OCA\OpenRegister\Service\Deferral\DeferredListenerContext;
use OCA\OpenRegister\BackgroundJob\Support\ActorForwardingServices;
use OCA\OpenRegister\BackgroundJob\Support\OrganisationDriftLog;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Base for a job enqueued by ListenerDeferralService.
 *
 * Parameter names MUST match canonical OpenRegister
 * (`lib/BackgroundJob/ActorForwardedJob.php` on origin/development) exactly —
 * subclasses call `parent::__construct()` with named arguments, which bind by
 * NAME, so an invented name here would make an `Unknown named parameter`
 * runtime error invisible to every static tool and to the tests.
 *
 * `$logger` is `protected` on the canonical class and subclasses read
 * `$this->logger`; a stub that made it private would fail only at runtime.
 */
abstract class ActorForwardedJob {

	/**
	 * The clock, kept the way OCP's Job keeps it (`protected ITimeFactory $time`), so a test can see what was forwarded.
	 *
	 * @var ITimeFactory
	 */
	protected ITimeFactory $time;

	/**
	 * The session, as canonical keeps it.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * The user manager, as canonical keeps it.
	 *
	 * @var IUserManager
	 */
	private readonly IUserManager $userManager;

	/**
	 * The drift log built from the organisation and the logger, as canonical keeps it.
	 *
	 * @var OrganisationDriftLog
	 */
	private readonly OrganisationDriftLog $drift;

	/**
	 * The logger, protected like canonical.
	 *
	 * @var LoggerInterface
	 */
	protected readonly LoggerInterface $logger;

	/**
	 * The store of oversized entries (canonical since openregister#4707).
	 *
	 * @var DeferredEntryStore|null
	 */
	private readonly ?DeferredEntryStore $entryStore;

	/**
	 * @param ITimeFactory            $time  Clock.
	 * @param ActorForwardingServices $actor Session, user manager, organisation, logger and entry store.
	 */
	public function __construct(ITimeFactory $time, ActorForwardingServices $actor) {
		$this->time       = $time;
		$this->userSession = $actor->userSession;
		$this->userManager = $actor->userManager;
		$this->drift       = new OrganisationDriftLog(organisation: $actor->organisation, logger: $actor->logger);
		$this->logger      = $actor->logger;
		$this->entryStore  = $actor->entryStore;
	}//end __construct()

	/**
	 * The store oversized entries are kept in, null when the job was built without one.
	 *
	 * @return DeferredEntryStore|null
	 */
	protected function deferredEntryStore(): ?DeferredEntryStore {
		return $this->entryStore;
	}//end deferredEntryStore()

	/**
	 * Run the deferred work for one buffered chunk.
	 *
	 * @param DeferredListenerContext $context The buffered entries.
	 *
	 * @return void
	 */
	abstract protected function runDeferred(DeferredListenerContext $context): void;
}//end class
