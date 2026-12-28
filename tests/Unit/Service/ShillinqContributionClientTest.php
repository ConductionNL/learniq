<?php

/**
 * Tests for ShillinqContributionClient: duck-typed, fail-closed access to shillinq.
 *
 * @category Test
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
 * @spec openspec/specs/payments/spec.md#requirement-a-school-raises-a-fees-contributions-in-shillinq-from-learniq
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ShillinqContributionClient;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests for ShillinqContributionClient.
 */
class ShillinqContributionClientTest extends TestCase {

	/**
	 * A client whose app manager answers $installed.
	 *
	 * @param bool $installed Whether shillinq is installed.
	 * @param ContainerInterface|null $container The container, a mock by default.
	 *
	 * @return ShillinqContributionClient
	 */
	private function client(bool $installed, ?ContainerInterface $container = null): ShillinqContributionClient {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->willReturnCallback(static fn (string $app): bool => $installed === true && $app === 'shillinq');

		return new ShillinqContributionClient($apps, ($container ?? $this->createMock(ContainerInterface::class)));
	}//end client()

	/**
	 * Learniq names no shillinq class: the service is looked up by its name string.
	 *
	 * @return void
	 */
	public function testTheServiceIsNamedNotImported(): void {
		$source = (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Service/ShillinqContributionClient.php');
		self::assertStringNotContainsString('use OCA\\Shillinq', $source);
		self::assertSame('OCA\\Shillinq\\Service\\ContributionRaiseService', ShillinqContributionClient::RAISE_SERVICE);
		self::assertSame(200, ShillinqContributionClient::MAX_RECIPIENTS);
	}//end testTheServiceIsNamedNotImported()

	/**
	 * Without shillinq installed, or without its class, nothing is available and a raise refuses.
	 *
	 * @return void
	 */
	public function testWithoutShillinqARaiseRefuses(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');

		self::assertFalse($this->client(installed: false, container: $container)->isAvailable());
		// Installed but the class is not loadable in this test run: still unavailable.
		self::assertFalse($this->client(installed: true, container: $container)->isAvailable());

		$this->expectException(RuntimeException::class);
		$this->client(installed: false, container: $container)->raise(['recipients' => []]);
	}//end testWithoutShillinqARaiseRefuses()

	/**
	 * With shillinq's service loadable, a raise hands the payload over and returns its result.
	 *
	 * Runs in its own process: the shillinq class exists there only.
	 *
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testARaiseReturnsShillinqsResult(): void {
		eval('namespace OCA\Shillinq\Service; class ContributionRaiseService { public function raise(array $payload): mixed { return null; } }');
		$service = $this->getMockBuilder(ShillinqContributionClient::RAISE_SERVICE)->onlyMethods(['raise'])->getMock();
		$service->expects(self::once())->method('raise')->with(['recipients' => ['a']])->willReturn(['raised' => 1]);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::once())->method('get')->with(ShillinqContributionClient::RAISE_SERVICE)->willReturn($service);

		$client = $this->client(installed: true, container: $container);

		self::assertTrue($client->isAvailable());
		self::assertSame(['raised' => 1], $client->raise(['recipients' => ['a']]));
	}//end testARaiseReturnsShillinqsResult()

	/**
	 * A shillinq that answers with something other than an array is refused.
	 *
	 * Runs in its own process: the shillinq class exists there only.
	 *
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testANonArrayAnswerIsRefused(): void {
		eval('namespace OCA\Shillinq\Service; class ContributionRaiseService { public function raise(array $payload): mixed { return null; } }');
		$service = $this->getMockBuilder(ShillinqContributionClient::RAISE_SERVICE)->onlyMethods(['raise'])->getMock();
		$service->method('raise')->willReturn('ok');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($service);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Shillinq answered the raise with something that is not a result.');
		$this->client(installed: true, container: $container)->raise(['recipients' => []]);
	}//end testANonArrayAnswerIsRefused()
}//end class
