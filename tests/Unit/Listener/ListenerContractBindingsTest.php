<?php
/**
 * Learniq ListenerContractBindings tests
 *
 * Every contract the bindings name is aliased to its implementation, and
 * nothing else is registered.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\SessionChangeNoticeHandlerInterface;
use OCA\Learniq\Kernel\Contracts\SupportRequestSubmitHandlerInterface;
use OCA\Learniq\Kernel\Contracts\WerkprocesLearnerStampInterface;
use OCA\Learniq\Listener\ListenerContractBindings;
use OCA\Learniq\Listener\SessionChangeNoticeHandler;
use OCA\Learniq\Listener\SupportRequestSubmitHandler;
use OCA\Learniq\Listener\WerkprocesAssessmentLearnerStamp;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListenerContractBindings::class)]
class ListenerContractBindingsTest extends TestCase {

	/**
	 * Registering the bindings aliases each contract to its implementation.
	 *
	 * @return void
	 */
	public function testEveryContractIsAliasedToItsImplementation(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->expects(self::exactly(3))
			->method('registerServiceAlias')
			->willReturnCallback(
				static function (string $alias, string $target) use (&$registered, $context): IRegistrationContext {
					$registered[$alias] = $target;
					return $context;
				}
			);

		(new ListenerContractBindings())->register(context: $context);

		self::assertSame(
			[
				SessionChangeNoticeHandlerInterface::class    => SessionChangeNoticeHandler::class,
				SupportRequestSubmitHandlerInterface::class   => SupportRequestSubmitHandler::class,
				WerkprocesLearnerStampInterface::class        => WerkprocesAssessmentLearnerStamp::class,
			],
			$registered
		);
	}//end testEveryContractIsAliasedToItsImplementation()
}//end class
