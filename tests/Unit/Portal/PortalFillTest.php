<?php

/**
 * Fills the empty fields of a stored object from what the portal declares, never overwriting a value.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalFill;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Portal\PortalFill::class)]
class PortalFillTest extends TestCase {

	/**
	 * Empty, null and missing values take the declared one; a set value stays.
	 *
	 * @return void
	 */
	public function testOnlyEmptyFieldsAreFilled(): void {
		$existing = ['title' => '', 'intro' => null, 'owner' => 'Anna', 'tags' => []];
		$portal = ['title' => 'Welcome', 'intro' => 'Hi', 'owner' => 'Bob', 'tags' => ['a'], 'extra' => 'x'];

		$filled = (new PortalFill())->filledFields($existing, $portal, ['title', 'intro', 'owner', 'tags', 'extra']);

		$this->assertSame(['title' => 'Welcome', 'intro' => 'Hi', 'owner' => 'Anna', 'tags' => ['a'], 'extra' => 'x'], $filled);
	}//end testOnlyEmptyFieldsAreFilled()

	/**
	 * Only fillable fields the portal declares are touched.
	 *
	 * @return void
	 */
	public function testOnlyDeclaredFillableFieldsAreTouched(): void {
		$existing = ['title' => '', 'other' => ''];
		$portal = ['title' => 'Welcome', 'other' => 'Not fillable'];

		$this->assertSame(['title' => 'Welcome', 'other' => ''], (new PortalFill())->filledFields($existing, $portal, ['title', 'missing']));
		$this->assertSame($existing, (new PortalFill())->filledFields($existing, [], ['title']));
	}//end testOnlyDeclaredFillableFieldsAreTouched()

	/**
	 * Settings objects are filled key by key, deeply, keeping the values already set.
	 *
	 * @return void
	 */
	public function testSettingsObjectsAreFilledKeyByKey(): void {
		$existing = ['settings' => ['colour' => 'blue', 'logo' => '', 'layout' => ['columns' => 2]]];
		$portal = ['settings' => ['colour' => 'red', 'logo' => 'logo.svg', 'layout' => ['columns' => 3, 'gap' => 8], 'new' => true]];

		$filled = (new PortalFill())->filledFields($existing, $portal, ['settings']);

		$this->assertSame(
			['settings' => ['colour' => 'blue', 'logo' => 'logo.svg', 'layout' => ['columns' => 2, 'gap' => 8], 'new' => true]],
			$filled
		);
	}//end testSettingsObjectsAreFilledKeyByKey()

	/**
	 * A list is a value, not a settings object, so a set list is never merged.
	 *
	 * @return void
	 */
	public function testASetListIsNotMerged(): void {
		$existing = ['items' => ['a', 'b']];

		$filled = (new PortalFill())->filledFields($existing, ['items' => ['c']], ['items']);

		$this->assertSame($existing, $filled);
	}//end testASetListIsNotMerged()
}//end class
