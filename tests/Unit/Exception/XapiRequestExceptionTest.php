<?php

/**
 * Unit tests for XapiRequestException: an xAPI document request that cannot be served, with the status to answer.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Exception
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Exception;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\Learniq\Exception\XapiRequestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Exception\XapiRequestException::class)]
class XapiRequestExceptionTest extends TestCase {

	/**
	 * The status and the message come back as they were given.
	 *
	 * @param int    $status  The HTTP status to answer with.
	 * @param string $message The reason.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testTheStatusAndMessageComeBackAsGiven(int $status, string $message): void {
		$exception = new XapiRequestException(status: $status, message: $message);

		self::assertSame($status, $exception->getStatus());
		self::assertSame($message, $exception->getMessage());
	}//end testTheStatusAndMessageComeBackAsGiven()

	/**
	 * The status is not the exception code, and nothing is chained.
	 *
	 * @return void
	 */
	public function testTheStatusIsNotTheCodeAndNothingIsChained(): void {
		$exception = new XapiRequestException(status: 412, message: 'The document changed since it was read.');

		self::assertSame(0, $exception->getCode());
		self::assertNull($exception->getPrevious());
		self::assertInstanceOf(RuntimeException::class, $exception);
	}//end testTheStatusIsNotTheCodeAndNothingIsChained()

	/**
	 * The refusals the class docblock names: one per status.
	 *
	 * @return array<string, array{0: int, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'missing parameter'   => [400, 'The stateId parameter is required.'],
			'another learner'     => [403, 'The agent is not the authenticated learner.'],
			'concurrency failure' => [409, 'A document already exists.'],
			'precondition failed' => [412, 'The document changed since it was read.'],
			'body too large'      => [413, 'The document is too large.'],
		];
	}//end refusals()
}//end class
