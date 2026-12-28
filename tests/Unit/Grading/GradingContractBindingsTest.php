<?php

/**
 * Learniq GradingContractBindings unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Grading
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec exclude Structural composition, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Grading;

use OCA\Learniq\Grading\GradeFormulaEvaluator;
use OCA\Learniq\Grading\GradeVisibilityResolver;
use OCA\Learniq\Grading\GradingContractBindings;
use OCA\Learniq\Kernel\Contracts\GradeFormulaEvaluatorInterface;
use OCA\Learniq\Kernel\Contracts\GradeVisibilityResolverInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests that every grading contract is aliased to its implementation.
 */
#[CoversClass(GradingContractBindings::class)]
class GradingContractBindingsTest extends TestCase {

	/**
	 * Both grading contracts are registered as aliases of their implementations, and nothing else.
	 *
	 * @return void
	 */
	public function testEveryContractIsAliasedToItsImplementation(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->expects(self::exactly(2))
			->method('registerServiceAlias')
			->willReturnCallback(
				static function (string $alias, string $target) use (&$registered, $context): IRegistrationContext {
					$registered[$alias] = $target;
					return $context;
				}
			);

		(new GradingContractBindings())->register(context: $context);

		self::assertSame(
			[
				GradeFormulaEvaluatorInterface::class   => GradeFormulaEvaluator::class,
				GradeVisibilityResolverInterface::class => GradeVisibilityResolver::class,
			],
			$registered
		);
	}//end testEveryContractIsAliasedToItsImplementation()
}//end class
