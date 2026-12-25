<?php

/**
 * Learniq connection report service.
 *
 * Tells integriq's connection registry what only learniq can see about its
 * outside connections: whether the last EUDI wallet offer reached integriq.
 * Integriq owns the rows the Integrations page lists and works out each
 * status itself (hydra change connection-registry, design D4).
 *
 * An observation is recorded where it happens and sent later, from the daily
 * job or a settings save. Recording is one config read, and a write only when
 * the outcome changed. Nothing is sent from inside a lifecycle guard, and
 * nothing is sent per request (ADR-076).
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integrations/spec.md#requirement-req-int-conn-002-learniq-reports-what-the-last-wallet-offer-met
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use DateTimeZone;
use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\ConnectionReportServiceInterface;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records connection observations and sends them to integriq.
 *
 * @spec openspec/specs/integrations/spec.md#requirement-req-int-conn-002-learniq-reports-what-the-last-wallet-offer-met
 */
class ConnectionReportService implements ConnectionReportServiceInterface {

	/**
	 * Integriq's report event (ADR-041). Named by string so learniq stays
	 * installable without integriq: the class is only there when integriq is.
	 *
	 * @var string
	 */
	public const STATUS_EVENT = 'OCA\Integriq\Event\ConnectionStatusReportedEvent';

	/**
	 * The connection key of the timetable row. Learniq reports it from whether
	 * planninq is enabled; integriq, which delivers the timetable, is present
	 * whenever the report can be sent at all
	 * (timetable-connection-and-import-screen).
	 *
	 * @var string
	 */
	public const TIMETABLE_KEY = 'timetable';

	/**
	 * The connection key of the LTI row. Learniq reports it from whether
	 * integriq ships its LTI launch event (content-lti-launch-through-integriq).
	 *
	 * @var string
	 */
	public const LTI_KEY = 'lti';

	/**
	 * The connection key of the open learning material row. Learniq reports it
	 * from how the source answered the last search (open-learning-material).
	 *
	 * @var string
	 */
	public const OPEN_MATERIAL_KEY = 'open-material-edurep';

	/**
	 * The connection key of the SBB leerbedrijf row. Learniq reports it from
	 * what the last leerbedrijf check met in integriq
	 * (workplace-leerbedrijf-check-through-integriq).
	 *
	 * @var string
	 */
	public const SBB_KEY = 'sbb';

	/**
	 * Integriq's LTI launch event, named by string like STATUS_EVENT.
	 *
	 * @var string
	 */
	public const LTI_LAUNCH_EVENT = 'OCA\Integriq\Event\LtiLaunchRequestedEvent';

	/**
	 * The connections learniq reports on. A unit test keeps every key declared.
	 *
	 * @var array<int, string>
	 */
	public const REPORTED_KEYS = [self::WALLET_KEY, self::TIMETABLE_KEY, self::LTI_KEY, self::OPEN_MATERIAL_KEY, self::SBB_KEY];

	/**
	 * The statuses an observation may carry: the call got through, it was not
	 * sent for want of settings, it failed, or an app it needs is missing.
	 * Learniq observes nothing else.
	 *
	 * @var array<int, string>
	 */
	public const OBSERVABLE_STATUSES = ['configured', 'unconfigured', 'error', 'unavailable'];

	/**
	 * App-config key prefix for a stored observation, followed by the connection key.
	 *
	 * @var string
	 */
	public const OBSERVATION_KEY_PREFIX = 'connection_observation_';

	/**
	 * The longest reason kept, so an exception text cannot flood a row.
	 *
	 * @var int
	 */
	private const MAX_REASON_LENGTH = 300;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig       $appConfig       Stores the pending observation.
	 * @param IEventDispatcher $eventDispatcher Sends the integriq event (ADR-041).
	 * @param ITimeFactory     $timeFactory     Stamps when an outcome was first seen.
	 * @param LoggerInterface  $logger          Records what could not be sent.
	 * @param IAppManager      $appManager      Says whether planninq is enabled, for the timetable row.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IEventDispatcher $eventDispatcher,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * Record what a call to an outside connection met.
	 *
	 * The same status and reason as the stored one change nothing, so a run of
	 * a hundred offers costs a hundred config reads and no write. Never throws:
	 * an observation must not change the outcome of the call it describes.
	 *
	 * @param string $key    The connection key.
	 * @param string $status One of OBSERVABLE_STATUSES.
	 * @param string $reason What was met, in one or two sentences.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integrations/spec.md#requirement-req-int-conn-002-learniq-reports-what-the-last-wallet-offer-met
	 */
	public function observe(string $key, string $status, string $reason): void {
		if (in_array($key, self::REPORTED_KEYS, true) === false
			|| in_array($status, self::OBSERVABLE_STATUSES, true) === false
		) {
			$this->logger->warning(
				'Learniq: refused a connection observation it does not report',
				['key' => $key, 'status' => $status]
			);
			return;
		}

		$reason = mb_substr(trim($reason), 0, self::MAX_REASON_LENGTH);

		try {
			$this->store(key: $key, status: $status, reason: $reason);
		} catch (Throwable $e) {
			$this->logger->warning(
				'Learniq: could not record a connection observation',
				['key' => $key, 'exception' => $e->getMessage()]
			);
		}
	}//end observe()

	/**
	 * Store the observation unless it equals the stored one.
	 *
	 * @param string $key    The connection key.
	 * @param string $status One of OBSERVABLE_STATUSES.
	 * @param string $reason What was met, already trimmed to length.
	 *
	 * @return void
	 *
	 * @throws Throwable When the config read or write fails.
	 */
	private function store(string $key, string $status, string $reason): void {
		$stored = $this->readObservation(key: $key);
		if ($stored !== null && $stored['status'] === $status && $stored['reason'] === $reason) {
			return;
		}

		$this->appConfig->setValueString(
			app: AppIdentity::APP_ID,
			key: self::OBSERVATION_KEY_PREFIX . $key,
			value: json_encode(
				[
					'status' => $status,
					'reason' => $reason,
					'since' => $this->timeFactory->getDateTime('now', new DateTimeZone('UTC'))->format('Y-m-d H:i'),
				],
				JSON_THROW_ON_ERROR
			),
			lazy: true
		);
	}//end store()

	/**
	 * Send the stored observation of every reported connection to integriq.
	 *
	 * It sends again on every run. Integriq refuses a report for a row it has
	 * not synced yet, and a resend is one event a day, so the next run lands.
	 * The message says since when the outcome holds, so a resend claims no
	 * fresh call. Without integriq nothing is sent or logged. A listener that
	 * throws is logged per connection and never escapes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integrations/spec.md#requirement-req-int-conn-002-learniq-reports-what-the-last-wallet-offer-met
	 */
	#[\Override]
	public function reportObservations(): void {
		$eventClass = $this->resolveEventClass(eventClass: self::STATUS_EVENT);
		if ($eventClass === null) {
			return;
		}

		foreach (self::REPORTED_KEYS as $key) {
			try {
				$this->reportObservation(eventClass: $eventClass, key: $key);
			} catch (Throwable $e) {
				$this->reportFailed(key: $key, exception: $e);
			}
		}
	}//end reportObservations()

	/**
	 * Log a connection report that could not be sent; the next key is still reported.
	 *
	 * @param string    $key       The connection key.
	 * @param Throwable $exception Why it failed.
	 *
	 * @return void
	 */
	private function reportFailed(string $key, Throwable $exception): void {
		$this->logger->warning(
			'Learniq: could not send a connection report to integriq',
			['key' => $key, 'exception' => $exception->getMessage()]
		);
	}//end reportFailed()

	/**
	 * Send one key's stored observation to integriq, if one is stored.
	 *
	 * @param string $eventClass The status event class integriq listens for.
	 * @param string $key        The connection key.
	 *
	 * @return void
	 */
	private function reportObservation(string $eventClass, string $key): void {
		$stored = $this->readObservation(key: $key);
		if ($stored === null) {
			return;
		}

		$event = new $eventClass(
			app: AppIdentity::APP_ID,
			key: $key,
			status: $stored['status'],
			message: $stored['reason'] . ' Unchanged since ' . $stored['since'] . ' UTC.',
		);
		if (($event instanceof Event) === true) {
			$this->eventDispatcher->dispatchTyped($event);
		}
	}//end reportObservation()

	/**
	 * Record whether the timetable connection can work: integriq delivers the
	 * timetable into planninq, so it is available exactly when planninq is
	 * enabled. The daily job and a settings save call it before they report;
	 * the report itself only goes out when integriq is there.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#requirement-the-timetable-connection-is-available-when-planninq-and-integriq-are-installed
	 */
	#[\Override]
	public function observeTimetable(): void {
		if ($this->appManager->isEnabledForUser('planninq') === true) {
			$this->observe(
				key: self::TIMETABLE_KEY,
				status: 'configured',
				reason: 'Planninq and integriq are installed: integriq delivers the timetable to planninq, and learniq reads the lessons from planninq.'
			);
			return;
		}

		$this->observe(
			key: self::TIMETABLE_KEY,
			status: 'unavailable',
			reason: 'Planninq is not installed. Integriq delivers the timetable to planninq, and learniq reads the lessons from there.'
		);
	}//end observeTimetable()

	/**
	 * Record whether LTI tools can open: integriq is the LTI platform, so the
	 * row is available exactly when its launch event exists.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-the-connection-registry-says-whether-lti-works
	 */
	#[\Override]
	public function observeLti(): void {
		if ($this->resolveEventClass(eventClass: self::LTI_LAUNCH_EVENT) !== null) {
			$this->observe(
				key: self::LTI_KEY,
				status: 'configured',
				reason: 'Integriq opens LTI tools from a lesson. Grades come back once the grade subscription is set in the LTI section.'
			);
			return;
		}

		$this->observe(key: self::LTI_KEY, status: 'unavailable', reason: 'LTI tools need integriq, which is not installed.');
	}//end observeLti()

	/**
	 * The status last recorded for a connection (`configured`, `unconfigured`,
	 * `error` or `unavailable`), or null when nothing was recorded.
	 *
	 * @param string $key The connection key.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/certification/spec.md#requirement-the-setup-check-names-the-missing-wallet-token
	 */
	#[\Override]
	public function lastStatus(string $key): ?string {
		return ($this->readObservation(key: $key)['status'] ?? null);
	}//end lastStatus()

	/**
	 * The stored observation for a connection, or null when none is usable.
	 *
	 * @param string $key The connection key.
	 *
	 * @return array{status: string, reason: string, since: string}|null
	 */
	private function readObservation(string $key): ?array {
		$raw = $this->appConfig->getValueString(
			app: AppIdentity::APP_ID,
			key: self::OBSERVATION_KEY_PREFIX . $key,
			default: '',
			lazy: true
		);
		if ($raw === '') {
			return null;
		}

		return $this->observationOf(decoded: json_decode($raw, true));
	}//end readObservation()

	/**
	 * A decoded stored value as an observation, or null when it is not one.
	 *
	 * @param mixed $decoded The decoded value.
	 *
	 * @return array{status: string, reason: string, since: string}|null
	 */
	private function observationOf(mixed $decoded): ?array {
		if ($this->isObservation(decoded: $decoded) === false) {
			return null;
		}

		return [
			'status' => $decoded['status'],
			'reason' => $decoded['reason'],
			'since' => $decoded['since'],
		];
	}//end observationOf()

	/**
	 * Whether a decoded stored value is an object with string status, reason and since.
	 *
	 * @param mixed $decoded The decoded value.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true array{status: string, reason: string, since: string} $decoded
	 */
	private function isObservation(mixed $decoded): bool {
		return is_array($decoded) === true
			&& is_string($decoded['status'] ?? null) === true
			&& is_string($decoded['reason'] ?? null) === true
			&& is_string($decoded['since'] ?? null) === true;
	}//end isObservation()

	/**
	 * The event class to instantiate, or null when integriq does not ship it.
	 *
	 * @param string $eventClass The fully qualified class name, without a leading backslash.
	 *
	 * @return string|null The class name to instantiate, or null when absent.
	 *
	 * @spec openspec/specs/integrations/spec.md#requirement-req-int-conn-002-learniq-reports-what-the-last-wallet-offer-met
	 */
	protected function resolveEventClass(string $eventClass): ?string {
		$qualified = '\\' . $eventClass;
		if (class_exists($qualified) === false) {
			return null;
		}

		return $qualified;
	}//end resolveEventClass()
}//end class
