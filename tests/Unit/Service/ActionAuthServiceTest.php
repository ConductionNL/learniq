<?php

/**
 * Learniq ActionAuthService unit tests.
 *
 * @category Tests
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
 * @spec openspec/specs/action-authorization/spec.md#requirement-every-guarded-action-is-decided-by-the-action-matrix
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ActionAuthService;
use OCA\OpenRegister\AppHost\Service\GenericActionAuthService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Learniq's action-authorization service is the shared AppHost service under
 * Learniq's own name: the registrar builds it with the app id, app config and
 * group manager, and the domain controllers that type-hint it get the shared
 * decisions.
 */
#[CoversClass(ActionAuthService::class)]
class ActionAuthServiceTest extends TestCase {

	/**
	 * Built as the registrar builds it, it is the shared AppHost service.
	 *
	 * @return void
	 */
	public function testItIsTheSharedActionAuthService(): void {
		$service = new ActionAuthService(appId: 'learniq', appConfig: null, groupManager: null);

		$this->assertInstanceOf(expected: GenericActionAuthService::class, actual: $service);
	}//end testItIsTheSharedActionAuthService()

	/**
	 * It adds no decisions of its own, so every action is decided by the shared matrix.
	 *
	 * @return void
	 */
	public function testItDeclaresNoMethodsOfItsOwn(): void {
		$own = array_filter(
			(new ReflectionClass(objectOrClass: ActionAuthService::class))->getMethods(),
			static fn ($method): bool => $method->class === ActionAuthService::class
		);

		$this->assertSame(expected: [], actual: array_values($own));
	}//end testItDeclaresNoMethodsOfItsOwn()
}//end class
