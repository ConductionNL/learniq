<?php

/**
 * Learniq LtiAgsPullClient unit tests.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-07-13-lti-tool-placement/tasks.md#task-4.1
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\LtiAgsPullClient;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The pull request it sends and what it makes of the answer.
 */
#[CoversClass(\OCA\Learniq\Service\LtiAgsPullClient::class)]
#[UsesClass(\OCA\Learniq\Support\FleetAppId::class)]
class LtiAgsPullClientTest extends TestCase {

	/**
	 * The pull URL up to the subscription id.
	 */
	private const BASE = 'https://nc.test/index.php/apps/openconnector/api/events/subscriptions/';

	/**
	 * The GET requests sent: url and options.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $requests = [];

	/**
	 * Errors and warnings logged, as [level, message, context].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $logged = [];

	/**
	 * The client over a config and an answer.
	 *
	 * @param array<string, string>    $config The app config by key.
	 * @param string|RuntimeException  $answer The response body, or the failure.
	 *
	 * @return LtiAgsPullClient
	 */
	private function client(array $config, string|RuntimeException $answer): LtiAgsPullClient {
		$response = $this->createMock(originalClassName: IResponse::class);
		$body = '';
		if (is_string($answer) === true) {
			$body = $answer;
		}

		$response->method('getBody')->willReturn($body);
		$http = $this->createMock(originalClassName: IClient::class);
		$http->method('get')->willReturnCallback(
			function (string $uri, array $options = []) use ($response, $answer): IResponse {
				$this->requests[] = [$uri, $options];
				if ($answer instanceof RuntimeException) {
					throw $answer;
				}

				return $response;
			}
		);
		$clients = $this->createMock(originalClassName: IClientService::class);
		$clients->method('newClient')->willReturn($http);

		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://nc.test' . $url);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = '') use ($config): string {
				if ($app !== 'learniq') {
					return $default;
				}

				return $config[$key] ?? $default;
			}
		);

		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $id): bool => $id === 'openconnector');

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('error')->willReturnCallback(function (string $message, array $context = []): void {
			$this->logged[] = ['error', $message, $context];
		});
		$logger->method('warning')->willReturnCallback(function (string $message, array $context = []): void {
			$this->logged[] = ['warning', $message, $context];
		});

		return new LtiAgsPullClient(clientService: $clients, urlGenerator: $urls, appConfig: $appConfig, appManager: $apps, logger: $logger);
	}//end client()

	/**
	 * With credentials and a cursor, the pull sends Basic auth to the
	 * installed app's path and answers the messages and the next cursor.
	 *
	 * @return void
	 */
	public function testAPullWithCredentialsAndCursor(): void {
		$client = $this->client(
			config: ['openconnector_api_user' => 'svc', 'openconnector_api_token' => 'app-pw'],
			answer: '{"messages":[{"id":"m-1"}],"cursor":"c-2"}'
		);

		$result = $client->pull(subscriptionId: 'sub 1', cursor: 'c-1');

		self::assertSame(expected: ['messages' => [['id' => 'm-1']], 'cursor' => 'c-2'], actual: $result);
		self::assertSame(
			expected: [[self::BASE . 'sub%201/pull?limit=100&cursor=c-1', ['timeout' => 30, 'auth' => ['svc', 'app-pw']]]],
			actual: $this->requests
		);
		self::assertSame(expected: [], actual: $this->logged);
	}//end testAPullWithCredentialsAndCursor()

	/**
	 * Without a complete credential pair the pull warns and goes without
	 * auth; a first sweep sends no cursor; a body without messages or a
	 * cursor answers none.
	 *
	 * @return void
	 */
	public function testAPullWithoutCredentialsWarnsAndSendsNoAuth(): void {
		$client = $this->client(config: ['openconnector_api_user' => 'svc'], answer: '{"messages":"x","cursor":5}');

		$result = $client->pull(subscriptionId: 'sub-1', cursor: '');

		self::assertSame(expected: ['messages' => [], 'cursor' => null], actual: $result);
		self::assertSame(expected: self::BASE . 'sub-1/pull?limit=100', actual: $this->requests[0][0]);
		self::assertSame(expected: ['timeout' => 30], actual: $this->requests[0][1]);
		self::assertCount(expectedCount: 1, haystack: $this->logged);
		self::assertSame(expected: 'warning', actual: $this->logged[0][0]);
		self::assertStringContainsString(needle: 'not fully configured', haystack: $this->logged[0][1]);
	}//end testAPullWithoutCredentialsWarnsAndSendsNoAuth()

	/**
	 * A body that is not JSON answers null and is logged.
	 *
	 * @return void
	 */
	public function testANonJsonBodyAnswersNull(): void {
		$client = $this->client(config: ['openconnector_api_user' => 'svc', 'openconnector_api_token' => 'pw'], answer: '<html>');

		self::assertNull(actual: $client->pull(subscriptionId: 'sub-1', cursor: ''));
		self::assertSame(expected: [['error', '[LtiAgsPullClient] OpenConnector returned non-JSON for pull.', []]], actual: $this->logged);
	}//end testANonJsonBodyAnswersNull()

	/**
	 * A failed request answers null and logs why.
	 *
	 * @return void
	 */
	public function testAFailedRequestAnswersNull(): void {
		$client = $this->client(config: ['openconnector_api_user' => 'svc', 'openconnector_api_token' => 'pw'], answer: new RuntimeException('timed out'));

		self::assertNull(actual: $client->pull(subscriptionId: 'sub-1', cursor: ''));
		self::assertSame(expected: [['error', '[LtiAgsPullClient] OpenConnector pull call failed: {msg}', ['msg' => 'timed out']]], actual: $this->logged);
	}//end testAFailedRequestAnswersNull()
}//end class
