<?php
/**
 * PortalForwardFailure test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/specs/assessment/spec.md#requirement-portal-test-requests-are-accepted-only-from-portaliqs-signed-forward
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use Exception;
use OCA\Learniq\Portal\PortalForwardFailure;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A failure behind a public portal route answers a bare 502 and is logged once.
 */
class PortalForwardFailureTest extends TestCase {

	/**
	 * The response is a 502 whose body carries no internal detail.
	 *
	 * @return void
	 */
	public function testAnswersABareBadGateway(): void {
		$logger   = $this->createMock(LoggerInterface::class);
		$response = (new PortalForwardFailure(logger: $logger, message: 'forward failed: {msg}'))
			->response(new Exception('database password is hunter2'));

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		$this->assertSame(['error' => 'downstream_error'], $response->getData());
		$this->assertStringNotContainsString('hunter2', json_encode($response->getData()));
	}//end testAnswersABareBadGateway()

	/**
	 * The failure is logged exactly once, with the configured line, its message and the exception.
	 *
	 * @return void
	 */
	public function testLogsTheFailureOnce(): void {
		$exception = new Exception('boom');
		$logger    = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('error')
			->with('forward failed: {msg}', ['msg' => 'boom', 'exception' => $exception]);

		(new PortalForwardFailure(logger: $logger, message: 'forward failed: {msg}'))->response($exception);
	}//end testLogsTheFailureOnce()
}//end class
