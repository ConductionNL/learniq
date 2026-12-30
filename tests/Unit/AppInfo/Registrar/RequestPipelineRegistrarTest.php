<?php

/**
 * Unit tests for RequestPipelineRegistrar: the middleware order and the setup check.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\AppInfo\Registrar
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec exclude Registration wiring of the app, no functional requirement of its own.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\AppInfo\Registrar;

use OCA\Learniq\AppInfo\Registrar\RequestPipelineRegistrar;
use OCA\Learniq\Middleware\ActionForbiddenMiddleware;
use OCA\Learniq\Middleware\ApiContractMiddleware;
use OCA\Learniq\Middleware\LookupIntegrityMiddleware;
use OCA\Learniq\Middleware\ParameterRangeMiddleware;
use OCA\Learniq\SetupCheck\WalletOfferTokenCheck;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * The request pipeline is registered in a fixed order, and the wallet token check is offered.
 */
class RequestPipelineRegistrarTest extends TestCase {

	/**
	 * The API contract middleware is registered first so it sees every other middleware's final response.
	 *
	 * @return void
	 */
	public function testTheMiddlewaresAreRegisteredInTheOrderTheContractNeeds(): void {
		$middlewares = [];
		$context     = $this->createMock(IRegistrationContext::class);
		$context->method('registerMiddleware')->willReturnCallback(
			function (string $class) use (&$middlewares): void {
				$middlewares[] = $class;
			}
		);

		(new RequestPipelineRegistrar())->register(context: $context);

		$this->assertSame(
			[
				ApiContractMiddleware::class,
				ActionForbiddenMiddleware::class,
				LookupIntegrityMiddleware::class,
				ParameterRangeMiddleware::class,
			],
			$middlewares
		);
	}//end testTheMiddlewaresAreRegisteredInTheOrderTheContractNeeds()

	/**
	 * The wallet offer token check is registered as a setup check.
	 *
	 * @return void
	 */
	public function testTheWalletOfferTokenCheckIsRegisteredAsASetupCheck(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())
			->method('registerSetupCheck')
			->with(WalletOfferTokenCheck::class);

		(new RequestPipelineRegistrar())->register(context: $context);
	}//end testTheWalletOfferTokenCheckIsRegisteredAsASetupCheck()
}//end class
