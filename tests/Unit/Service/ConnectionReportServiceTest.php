<?php

/**
 * ConnectionReportService unit tests.
 *
 * The service records what a wallet offer met and sends it to integriq's
 * connection registry. Every test guards one way it could quietly stop telling
 * the truth: rewriting config on every call, reporting a connection nobody
 * declared, turning a listener's failure into a failed job, or logging a fault
 * when integriq is simply not installed.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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

namespace OCA\Learniq\Tests\Unit\Service;

use DateTime;
use DateTimeZone;
use OCA\Integriq\Event\ConnectionStatusReportedEvent;
use OCA\Learniq\Service\ConnectionReportService;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Unit tests for ConnectionReportService.
 */
#[CoversClass(\OCA\Learniq\Service\ConnectionReportService::class)]
#[UsesClass(\OCA\Learniq\AppInfo\OpenRegisterAutoloader::class)]
class ConnectionReportServiceTest extends TestCase {

	/**
	 * The app-config key the wallet observation lives under.
	 *
	 * @var string
	 */
	private const WALLET_CONFIG_KEY = 'connection_observation_eudi-wallet';

	/**
	 * The stored app config, key to value.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * How often app config was written.
	 *
	 * @var int
	 */
	private int $writes = 0;

	/**
	 * Every event handed to the dispatcher.
	 *
	 * @var array<int, Event>
	 */
	private array $sent = [];

	/**
	 * Mocked event dispatcher.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher&MockObject $dispatcher;

	/**
	 * Mocked logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The app config double, backed by $this->config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * App manager double; planninq is disabled unless a test enables it.
	 *
	 * @var IAppManager&MockObject
	 */
	private IAppManager&MockObject $appManager;

	/**
	 * Whether the app manager reports planninq enabled.
	 *
	 * @var bool
	 */
	private bool $planninq = false;

	/**
	 * Set up the fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->config = [];
		$this->writes = 0;
		$this->sent = [];

		$this->appConfig = $this->createMock(type: IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = '', bool $lazy = false): string => ($this->config[$app . '.' . $key] ?? $default)
		);
		$this->appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value, bool $lazy = false): bool {
				$this->assertTrue(condition: $lazy, message: 'an observation is a lazy key, never loaded per request');
				$this->config[$app . '.' . $key] = $value;
				$this->writes++;
				return true;
			}
		);

		$this->planninq   = false;
		$this->appManager = $this->createMock(type: IAppManager::class);
		$this->appManager->method('isEnabledForUser')->willReturnCallback(fn (string $app): bool => ($app === 'planninq' && $this->planninq));

		$this->dispatcher = $this->createMock(type: IEventDispatcher::class);
		$this->dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->sent[] = $event;
			}
		);

		$this->logger = $this->createMock(type: LoggerInterface::class);
	}//end setUp()

	/**
	 * The service as production builds it, at a fixed clock.
	 *
	 * @param IEventDispatcher|null $dispatcher Another dispatcher, or the recording one.
	 *
	 * @return ConnectionReportService
	 */
	private function service(?IEventDispatcher $dispatcher = null): ConnectionReportService {
		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-09-14 10:30:00', new DateTimeZone('UTC')));

		return new ConnectionReportService(
			appConfig: $this->appConfig,
			eventDispatcher: ($dispatcher ?? $this->dispatcher),
			timeFactory: $time,
			logger: $this->logger,
			appManager: $this->appManager,
		);
	}//end service()

	/**
	 * The timetable row is available exactly when planninq is enabled.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/timetabling/spec.md#requirement-the-timetable-connection-is-available-when-planninq-and-integriq-are-installed
	 * @spec   openspec/specs/integrations/spec.md#scenario-the-timetable-connection-names-the-missing-app
	 * @spec   openspec/specs/timetabling/spec.md#scenario-planninq-is-installed
	 */
	public function testTheTimetableRowFollowsPlanninq(): void {
		$service = $this->service();

		$service->observeTimetable();
		$service->reportObservations();
		$this->planninq = true;
		$service->observeTimetable();
		$service->reportObservations();

		$timetable = array_values(array_filter($this->sent, static fn (object $sent): bool => $sent->key === 'timetable'));
		$this->assertSame(['unavailable', 'configured'], array_map(static fn (object $sent): string => $sent->status, $timetable));
		$this->assertStringContainsString(needle: 'Planninq is not installed', haystack: $timetable[0]->message);
	}//end testTheTimetableRowFollowsPlanninq()

	/**
	 * A recorded observation is sent with the app, the key, the status and since when.
	 *
	 * @return void
	 */
	public function testARecordedObservationIsReported(): void {
		$service = $this->service();
		$service->observe(key: 'eudi-wallet', status: 'error', reason: 'Integriq refused the wallet offer: 401.');
		$service->reportObservations();

		$this->assertCount(expectedCount: 1, haystack: $this->sent);
		$event = $this->sent[0];
		$this->assertInstanceOf(expected: ConnectionStatusReportedEvent::class, actual: $event);
		$this->assertSame(expected: 'learniq', actual: $event->app);
		$this->assertSame(expected: 'eudi-wallet', actual: $event->key);
		$this->assertSame(expected: 'error', actual: $event->status);
		$this->assertSame(
			expected: 'Integriq refused the wallet offer: 401. Unchanged since 2026-09-14 10:30 UTC.',
			actual: $event->message
		);
	}//end testARecordedObservationIsReported()

	/**
	 * Nothing recorded means nothing sent.
	 *
	 * @return void
	 */
	public function testNothingRecordedSendsNothing(): void {
		$this->service()->reportObservations();

		$this->assertSame(expected: [], actual: $this->sent);
	}//end testNothingRecordedSendsNothing()

	/**
	 * The same outcome again writes no config, so a run of offers stays cheap.
	 *
	 * @return void
	 */
	public function testTheSameOutcomeAgainWritesNothing(): void {
		$service = $this->service();
		for ($i = 0; $i < 25; $i++) {
			$service->observe(key: 'eudi-wallet', status: 'configured', reason: 'The last wallet offer reached integriq.');
		}

		$this->assertSame(expected: 1, actual: $this->writes);
	}//end testTheSameOutcomeAgainWritesNothing()

	/**
	 * A changed outcome replaces the stored one, and the report follows it.
	 *
	 * @return void
	 */
	public function testAChangedOutcomeReplacesTheStoredOne(): void {
		$service = $this->service();
		$this->assertNull(actual: $service->lastStatus(key: 'eudi-wallet'), message: 'nothing observed yet');
		$service->observe(key: 'eudi-wallet', status: 'error', reason: 'Integriq refused the wallet offer: 401.');
		$this->assertSame(expected: 'error', actual: $service->lastStatus(key: 'eudi-wallet'));
		$service->observe(key: 'eudi-wallet', status: 'configured', reason: 'The last wallet offer reached integriq.');
		$this->assertSame(expected: 'configured', actual: $service->lastStatus(key: 'eudi-wallet'));
		$service->reportObservations();

		$this->assertSame(expected: 2, actual: $this->writes);
		$this->assertSame(expected: ['configured'], actual: array_map(static fn ($event): string => $event->status, $this->sent));
	}//end testAChangedOutcomeReplacesTheStoredOne()

	/**
	 * Every run sends again, so a report integriq refused before its sync lands later.
	 *
	 * @return void
	 */
	public function testEveryRunSendsTheObservationAgain(): void {
		$service = $this->service();
		$service->observe(key: 'eudi-wallet', status: 'configured', reason: 'The last wallet offer reached integriq.');
		$service->reportObservations();
		$service->reportObservations();

		$this->assertCount(expectedCount: 2, haystack: $this->sent);
	}//end testEveryRunSendsTheObservationAgain()

	/**
	 * An undeclared key or a status learniq cannot observe is refused, not stored.
	 *
	 * @return void
	 */
	public function testAnUnknownKeyOrStatusIsRefused(): void {
		$this->logger->expects($this->exactly(count: 2))->method('warning')
			->with($this->stringContains(string: 'refused'), $this->arrayHasKey(key: 'key'));

		$service = $this->service();
		$service->observe(key: 'payment', status: 'error', reason: 'Not declared as reported.');
		$service->observe(key: 'eudi-wallet', status: 'simulated', reason: 'Not something learniq observes.');

		$this->assertSame(expected: 0, actual: $this->writes);
	}//end testAnUnknownKeyOrStatusIsRefused()

	/**
	 * A long reason is cut, so an exception text cannot flood the row.
	 *
	 * @return void
	 */
	public function testALongReasonIsCut(): void {
		$service = $this->service();
		$service->observe(key: 'eudi-wallet', status: 'error', reason: str_repeat('x', 1000));

		$stored = json_decode($this->config['learniq.' . self::WALLET_CONFIG_KEY], true);
		$this->assertSame(expected: 300, actual: mb_strlen($stored['reason']));
	}//end testALongReasonIsCut()

	/**
	 * A stored value that is not an observation is ignored, not sent.
	 *
	 * @return void
	 */
	public function testAGarbledStoredValueIsIgnored(): void {
		$this->config['learniq.' . self::WALLET_CONFIG_KEY] = '{"status": 3}';

		$this->service()->reportObservations();

		$this->assertSame(expected: [], actual: $this->sent);
	}//end testAGarbledStoredValueIsIgnored()

	/**
	 * Without integriq nothing is sent or logged, and the observation is kept.
	 *
	 * Only the class lookup is replaced. The stub makes the event class
	 * resolvable in this process, so absence is simulated at the one seam
	 * that asks.
	 *
	 * @return void
	 */
	public function testWithoutIntegriqNothingIsSentOrLogged(): void {
		$this->dispatcher->expects($this->never())->method('dispatchTyped');
		$this->logger->expects($this->never())->method('warning');
		$this->logger->expects($this->never())->method('error');

		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-09-14 10:30:00', new DateTimeZone('UTC')));

		$service = new class($this->appConfig, $this->dispatcher, $time, $this->logger, $this->appManager) extends ConnectionReportService {

			/**
			 * Integriq is not installed, so no class resolves.
			 *
			 * @param string $eventClass The class name asked for.
			 *
			 * @return string|null Always null.
			 */
			protected function resolveEventClass(string $eventClass): ?string {
				return null;
			}//end resolveEventClass()
		};

		$service->observe(key: 'eudi-wallet', status: 'configured', reason: 'The last wallet offer reached integriq.');
		$service->reportObservations();

		$this->assertSame(expected: [], actual: $this->sent);
		$this->assertArrayHasKey(key: 'learniq.' . self::WALLET_CONFIG_KEY, array: $this->config);
	}//end testWithoutIntegriqNothingIsSentOrLogged()

	/**
	 * The class lookup answers null for a class nobody ships, and the class for the stub.
	 *
	 * This is the real guard, not the test double above.
	 *
	 * @return void
	 */
	public function testTheLookupAnswersNullForAnAbsentClass(): void {
		$method = new ReflectionMethod(ConnectionReportService::class, 'resolveEventClass');
		$service = $this->service();

		$this->assertNull(actual: $method->invoke($service, 'OCA\\Nobody\\Event\\ShipsThisEvent'));
		$this->assertSame(
			expected: '\\' . ConnectionReportService::STATUS_EVENT,
			actual: $method->invoke($service, ConnectionReportService::STATUS_EVENT)
		);
	}//end testTheLookupAnswersNullForAnAbsentClass()

	/**
	 * The event name is the one the contract fixes.
	 *
	 * A string class name is exactly the reference that rots into a silent
	 * no-op after a rename, so it is compared to the stub's real name.
	 *
	 * @return void
	 */
	public function testTheEventNameIsTheContractName(): void {
		$this->assertSame(expected: ConnectionStatusReportedEvent::class, actual: ConnectionReportService::STATUS_EVENT);
	}//end testTheEventNameIsTheContractName()

	/**
	 * A listener that throws never escapes, and is logged per connection.
	 *
	 * @return void
	 */
	public function testAThrowingListenerNeverEscapes(): void {
		$dispatcher = $this->createMock(type: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('registry down'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains(string: 'could not send'), $this->arrayHasKey(key: 'key'));

		$service = $this->service(dispatcher: $dispatcher);
		$service->observe(key: 'eudi-wallet', status: 'configured', reason: 'The last wallet offer reached integriq.');

		// Reaching the next line is the assertion that nothing escaped.
		$service->reportObservations();
		$this->assertSame(expected: [], actual: $this->sent);
	}//end testAThrowingListenerNeverEscapes()

	/**
	 * A config store that throws never escapes an observation.
	 *
	 * @return void
	 */
	public function testAFailingConfigStoreNeverEscapesAnObservation(): void {
		$this->appConfig = $this->createMock(type: IAppConfig::class);
		$this->appConfig->method('getValueString')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains(string: 'could not record'), $this->arrayHasKey(key: 'key'));

		// Reaching the next line is the assertion that nothing escaped.
		$this->service()->observe(key: 'eudi-wallet', status: 'error', reason: 'Integriq refused the wallet offer: 401.');
		$this->assertSame(expected: 0, actual: $this->writes);
	}//end testAFailingConfigStoreNeverEscapesAnObservation()

	/**
	 * The LTI row is available when integriq ships its launch event, unavailable without it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-the-connection-registry-says-whether-lti-works
	 */
	public function testTheLtiRowFollowsIntegriqsLaunchEvent(): void {
		$service = $this->service();
		$service->observeLti();
		$service->reportObservations();

		$lti = array_values(array_filter($this->sent, static fn (object $sent): bool => $sent->key === 'lti'));
		$this->assertSame(['configured'], array_map(static fn (object $sent): string => $sent->status, $lti));

		$time = $this->createMock(type: ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-09-14 10:30:00', new DateTimeZone('UTC')));
		$without = new class($this->appConfig, $this->dispatcher, $time, $this->logger, $this->appManager) extends ConnectionReportService {

			/**
			 * Integriq's launch event is missing.
			 *
			 * @param string $eventClass The class name asked for.
			 *
			 * @return string|null Null for the launch event.
			 */
			protected function resolveEventClass(string $eventClass): ?string {
				if ($eventClass === self::LTI_LAUNCH_EVENT) {
					return null;
				}

				return parent::resolveEventClass(eventClass: $eventClass);
			}//end resolveEventClass()
		};
		$without->observeLti();

		$stored = json_decode($this->config['learniq.connection_observation_lti'] ?? '{}', true);
		$this->assertSame('unavailable', $stored['status'] ?? null);
	}//end testTheLtiRowFollowsIntegriqsLaunchEvent()

	/**
	 * A working LTI connection says what is left to set: it reads configured,
	 * with the message that grades come back once the grade subscription is set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integrations/spec.md#requirement-each-connection-on-the-integrations-page-says-what-it-is-missing
	 * @spec   openspec/specs/integrations/spec.md#scenario-a-working-connection-says-what-is-left-to-set
	 */
	public function testAWorkingLtiRowSaysWhatIsLeftToSet(): void {
		$service = $this->service();
		$service->observeLti();
		$service->reportObservations();

		$lti = array_values(array: array_filter(array: $this->sent, callback: static fn (object $sent): bool => $sent->key === 'lti'));
		$this->assertCount(expectedCount: 1, haystack: $lti);
		$this->assertSame(expected: 'configured', actual: $lti[0]->status);
		$this->assertStringContainsString(
			needle: 'Grades come back once the grade subscription is set in the LTI section.',
			haystack: $lti[0]->message
		);
	}//end testAWorkingLtiRowSaysWhatIsLeftToSet()

	/**
	 * Every stored shape: only a JSON object with string status, reason and
	 * since is reported, key by key in the declared order; a key whose send
	 * fails is logged and the next key is still reported.
	 *
	 * @return void
	 */
	public function testEveryStoredShapeAndEveryKeyInOrder(): void {
		$garbled = [
			'',
			'not json',
			'"a string"',
			'{"status":"error","reason":"r"}',
			'{"status":"error","reason":7,"since":"s"}',
			'{"status":["error"],"reason":"r","since":"s"}',
			'{"reason":"r","since":"s"}',
		];
		foreach ($garbled as $stored) {
			$this->config['learniq.'.self::WALLET_CONFIG_KEY] = $stored;
			$this->sent = [];
			$this->service()->reportObservations();
			$this->assertSame(expected: [], actual: $this->sent, message: $stored);
		}

		foreach (ConnectionReportService::REPORTED_KEYS as $key) {
			$this->config['learniq.'.ConnectionReportService::OBSERVATION_KEY_PREFIX.$key] = json_encode(['status' => 'configured', 'reason' => 'R '.$key.'.', 'since' => 'S', 'extra' => 1]);
		}

		$this->sent = [];
		$dispatcher = $this->createMock(type: IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				if ($event->key === ConnectionReportService::REPORTED_KEYS[1]) {
					throw new RuntimeException('listener down');
				}

				$this->sent[] = $event;
			}
		);
		$this->logger->expects($this->once())->method('warning')->with(
			'Learniq: could not send a connection report to integriq',
			['key' => ConnectionReportService::REPORTED_KEYS[1], 'exception' => 'listener down']
		);

		$this->service(dispatcher: $dispatcher)->reportObservations();

		$expected = ConnectionReportService::REPORTED_KEYS;
		unset($expected[1]);
		$this->assertSame(expected: array_values($expected), actual: array_map(static fn (Event $event): string => $event->key, $this->sent));
		$this->assertSame(expected: 'R '.$expected[0].'. Unchanged since S UTC.', actual: $this->sent[0]->message);
	}//end testEveryStoredShapeAndEveryKeyInOrder()
}//end class
