<?php
/**
 * ManifestEntry test.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use Error;
use OCA\Learniq\Portal\ManifestEntry;
use PHPUnit\Framework\TestCase;

/**
 * A manifest entry carries one key and its value, unchanged and unmodifiable.
 */
class ManifestEntryTest extends TestCase {

	/**
	 * A string key and a string value come back exactly as given.
	 *
	 * @return void
	 */
	public function testStringKeyAndValueAreKept(): void {
		$entry = new ManifestEntry(key: 'title', value: 'Mijn kind');

		$this->assertSame(expected: 'title', actual: $entry->key);
		$this->assertSame(expected: 'Mijn kind', actual: $entry->value);
	}

	/**
	 * A list position (an int key) is kept as an int, and a nested value as the same array.
	 *
	 * @return void
	 */
	public function testIntKeyAndNestedValueAreKept(): void {
		$value = ['label' => 'Rooster', 'items' => [1, 2]];
		$entry = new ManifestEntry(key: 3, value: $value);

		$this->assertSame(expected: 3, actual: $entry->key);
		$this->assertSame(expected: $value, actual: $entry->value);
	}

	/**
	 * A null value stays null, so a missing label is not turned into an empty string.
	 *
	 * @return void
	 */
	public function testNullValueStaysNull(): void {
		$entry = new ManifestEntry(key: 'description', value: null);

		$this->assertNull(actual: $entry->value);
	}

	/**
	 * An entry cannot be changed after it is made.
	 *
	 * @return void
	 */
	public function testEntryIsReadOnly(): void {
		$entry = new ManifestEntry(key: 'title', value: 'a');

		$this->expectException(exception: Error::class);
		$entry->value = 'b';
	}
}//end class
