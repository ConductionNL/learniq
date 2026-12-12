<?php

/**
 * Tests for AppHostAdoption.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\AppInfo
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\AppInfo;

use OCA\Learniq\AppInfo\AppHostAdoption;
use OCA\Learniq\Tests\Unit\AppInfo\Fixture\RecordingBootstrap;
use OCA\Learniq\Tests\Unit\AppInfo\Fixture\RecordingAdoption;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/Fixture/AppHostFixtures.php';

/**
 * A disabled OpenRegister leaves learniq registering, not throwing.
 *
 * @spec openspec/specs/apphost-adoption/spec.md
 */
final class AppHostAdoptionTest extends TestCase {

	/**
	 * Reset the recorder.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		RecordingBootstrap::$calls = [];

	}//end setUp()

	/**
	 * Missing AppHost: no throw, nothing touched on the context, false.
	 *
	 * @return void
	 */
	public function testMissingAppHostIsSkippedWithoutThrowing(): void {
		$context = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->expects($this->never())->method($this->anything());

		$adopted = AppHostAdoption::register(
			context: $context,
			appId: 'learniq',
			classes: ['bootstrap' => 'OCA\\OpenRegister\\AppHost\\NoSuchBootstrap']
		);

		$this->assertFalse(condition: $adopted);

	}//end testMissingAppHostIsSkippedWithoutThrowing()

	/**
	 * Missing LeafAdoption alone also skips.
	 *
	 * @return void
	 */
	public function testMissingAdoptionClassIsSkipped(): void {
		$adopted = AppHostAdoption::register(
			context: $this->createMock(originalClassName: IRegistrationContext::class),
			appId: 'learniq',
			classes: ['bootstrap' => RecordingBootstrap::class, 'adoption' => 'OCA\\OpenRegister\\AppHost\\NoSuchAdoption']
		);

		$this->assertFalse(condition: $adopted);
		$this->assertSame(expected: [], actual: RecordingBootstrap::$calls);

	}//end testMissingAdoptionClassIsSkipped()

	/**
	 * Present AppHost: Bootstrap::register gets the context and the adoption.
	 *
	 * @return void
	 */
	public function testPresentAppHostIsAdopted(): void {
		$context = $this->createMock(originalClassName: IRegistrationContext::class);

		$adopted = AppHostAdoption::register(
			context: $context,
			appId: 'learniq',
			options: ['namespace' => 'OCA\\Learniq'],
			classes: ['bootstrap' => RecordingBootstrap::class, 'adoption' => RecordingAdoption::class]
		);

		$this->assertTrue(condition: $adopted);
		$this->assertCount(expectedCount: 1, haystack: RecordingBootstrap::$calls);
		$this->assertSame(expected: $context, actual: RecordingBootstrap::$calls[0]['context']);
		$this->assertSame(expected: 'learniq', actual: RecordingBootstrap::$calls[0]['adoption']->appId);
		$this->assertSame(expected: ['namespace' => 'OCA\\Learniq'], actual: RecordingBootstrap::$calls[0]['adoption']->options);

	}//end testPresentAppHostIsAdopted()

	/**
	 * The defaults name OpenRegister's real AppHost classes.
	 *
	 * @return void
	 */
	public function testDefaultsNameOpenRegistersAppHost(): void {
		$this->assertSame(expected: 'OCA\\OpenRegister\\AppHost\\Bootstrap', actual: AppHostAdoption::BOOTSTRAP_CLASS);
		$this->assertSame(expected: 'OCA\\OpenRegister\\AppHost\\LeafAdoption', actual: AppHostAdoption::ADOPTION_CLASS);

	}//end testDefaultsNameOpenRegistersAppHost()
}//end class
