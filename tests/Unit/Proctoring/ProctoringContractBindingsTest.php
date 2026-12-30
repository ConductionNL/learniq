<?php
/**
 * Learniq ProctoringContractBindings tests
 *
 * Every contract the bindings name is aliased to its implementation, and
 * nothing else is registered.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Proctoring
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

namespace OCA\Learniq\Tests\Unit\Proctoring;

use OCA\Learniq\Kernel\Contracts\FlagReviewInterface;
use OCA\Learniq\Proctoring\FlagReview;
use OCA\Learniq\Proctoring\ProctoringContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProctoringContractBindings::class)]
class ProctoringContractBindingsTest extends TestCase {

	/**
	 * Registering the bindings aliases each contract to its implementation.
	 *
	 * @return void
	 */
	public function testEveryContractIsAliasedToItsImplementation(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->expects(self::exactly(1))
			->method('registerServiceAlias')
			->willReturnCallback(
				static function (string $alias, string $target) use (&$registered, $context): IRegistrationContext {
					$registered[$alias] = $target;
					return $context;
				}
			);

		(new ProctoringContractBindings())->register(context: $context);

		self::assertSame(
			[
				FlagReviewInterface::class => FlagReview::class,
			],
			$registered
		);
	}//end testEveryContractIsAliasedToItsImplementation()
}//end class
