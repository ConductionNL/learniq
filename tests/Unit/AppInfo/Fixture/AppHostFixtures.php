<?php

/**
 * Recording stand-ins for OpenRegister's AppHost Bootstrap and LeafAdoption.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\AppInfo\Fixture
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\AppInfo\Fixture;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Records the arguments of each register() call.
 */
final class RecordingBootstrap {

	/**
	 * Recorded calls.
	 *
	 * @var list<array{context: IRegistrationContext, adoption: RecordingAdoption}>
	 */
	public static array $calls = [];

	/**
	 * Same named parameters as OpenRegister's Bootstrap::register().
	 *
	 * @param IRegistrationContext   $context  The registration context.
	 * @param RecordingAdoption|null $adoption The adoption.
	 *
	 * @return void
	 */
	public static function register(IRegistrationContext $context, ?RecordingAdoption $adoption=null): void {
		self::$calls[] = ['context' => $context, 'adoption' => $adoption];

	}//end register()
}//end class

/**
 * Same constructor as OpenRegister's LeafAdoption.
 */
final class RecordingAdoption {

	/**
	 * Constructor.
	 *
	 * @param string              $appId   App id.
	 * @param array<string,mixed> $options Options.
	 */
	public function __construct(public readonly string $appId, public readonly array $options=[]) {

	}//end __construct()
}//end class
