<?php

/**
 * Exchange request refused exception tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Exception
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Exception;

use OCA\Learniq\Exception\ExchangeRequestRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Integriq's refusal reaches the caller with its machine-readable code and its
 * reason, so the caller can act on the code and show the reason.
 */
#[CoversClass(ExchangeRequestRefusedException::class)]
class ExchangeRequestRefusedExceptionTest extends TestCase {

	/**
	 * The refusal code and the reason are kept apart: the code through its
	 * getter, the reason as the exception message.
	 *
	 * @return void
	 */
	public function testKeepsTheRefusalCodeAndTheReasonApart(): void {
		$exception = new ExchangeRequestRefusedException(refusalCode: 'partner-unknown', reason: 'No partner is registered under that name.');

		$this->assertSame('partner-unknown', $exception->getRefusalCode());
		$this->assertSame('No partner is registered under that name.', $exception->getMessage());
	}//end testKeepsTheRefusalCodeAndTheReasonApart()

	/**
	 * It is a RuntimeException, so a generic handler still catches a refusal.
	 *
	 * @return void
	 */
	public function testIsARuntimeException(): void {
		$this->assertInstanceOf(
			RuntimeException::class,
			new ExchangeRequestRefusedException(refusalCode: 'x', reason: 'y')
		);
	}//end testIsARuntimeException()

	/**
	 * Different refusals do not share a code.
	 *
	 * @return void
	 */
	public function testEachInstanceCarriesItsOwnCode(): void {
		$first = new ExchangeRequestRefusedException(refusalCode: 'first', reason: 'One.');
		$second = new ExchangeRequestRefusedException(refusalCode: 'second', reason: 'Two.');

		$this->assertSame('first', $first->getRefusalCode());
		$this->assertSame('second', $second->getRefusalCode());
	}//end testEachInstanceCarriesItsOwnCode()
}//end class
