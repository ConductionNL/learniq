<?php

/**
 * Learniq PortalFill tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalFill;
use PHPUnit\Framework\TestCase;

/**
 * PortalFill fills only empty fields and never replaces a set value.
 */
final class PortalFillTest extends TestCase {

	public function testEmptyFieldsGetTheDeclaredValue(): void {
		$result = (new PortalFill())->filledFields(
			existing: ['title' => '', 'intro' => null, 'tags' => []],
			portal: ['title' => 'Welcome', 'intro' => 'Hi', 'tags' => ['a']],
			fillable: ['title', 'intro', 'tags']
		);

		self::assertSame(['title' => 'Welcome', 'intro' => 'Hi', 'tags' => ['a']], $result);
	}

	public function testSetValuesAreKept(): void {
		$existing = ['title' => 'Mine', 'tags' => ['x']];
		$result   = (new PortalFill())->filledFields(
			existing: $existing,
			portal: ['title' => 'Declared', 'tags' => ['a', 'b']],
			fillable: ['title', 'tags']
		);

		self::assertSame($existing, $result);
	}

	public function testOnlyFillableFieldsPresentInThePortalAreTouched(): void {
		$result = (new PortalFill())->filledFields(
			existing: ['title' => '', 'slug' => ''],
			portal: ['title' => 'T', 'slug' => 'S'],
			fillable: ['title', 'missing']
		);

		self::assertSame(['title' => 'T', 'slug' => ''], $result);
	}

	public function testSettingsObjectsAreFilledKeyByKey(): void {
		$result = (new PortalFill())->filledFields(
			existing: ['theme' => ['color' => 'red', 'font' => '']],
			portal: ['theme' => ['color' => 'blue', 'font' => 'Sans', 'logo' => 'l.png']],
			fillable: ['theme']
		);

		self::assertSame(['theme' => ['color' => 'red', 'font' => 'Sans', 'logo' => 'l.png']], $result);
	}

	public function testListsAreKeptWholeNotMerged(): void {
		$result = (new PortalFill())->filledFields(
			existing: ['menu' => ['a']],
			portal: ['menu' => ['b', 'c']],
			fillable: ['menu']
		);

		self::assertSame(['menu' => ['a']], $result);
	}

	public function testNothingToFillReturnsTheSamePortal(): void {
		$existing = ['title' => 'Mine'];

		self::assertSame($existing, (new PortalFill())->filledFields(existing: $existing, portal: [], fillable: ['title']));
	}
}
