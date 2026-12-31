<?php

/**
 * No "App health" menu entry renders.
 *
 * The left navigation is declared in the manifest menu and in the two menu
 * layouts. None of them may carry an entry, a group or a footer item called
 * "App health": the page is not a menu destination for anyone.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/navigation/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Scans every declared menu label for an App health entry.
 */
class NoAppHealthMenuEntryTest extends TestCase {

	/**
	 * Every `label` and `title` string found anywhere under a menu structure.
	 *
	 * @param mixed         $node   The decoded JSON below the menu
	 * @param array<string> $labels The labels found so far
	 *
	 * @return array<string>
	 */
	private static function labelsIn(mixed $node, array $labels = []): array {
		if (is_array($node) === false) {
			return $labels;
		}

		foreach ($node as $key => $value) {
			if (($key === 'label' || $key === 'title') && is_string($value) === true) {
				$labels[] = $value;
			}

			$labels = self::labelsIn(node: $value, labels: $labels);
		}

		return $labels;
	}//end labelsIn()

	/**
	 * The labels of every menu the app ships.
	 *
	 * @return array<string, array<string>> The labels by the file that declares them
	 */
	private static function menuLabels(): array {
		$root = __DIR__ . '/../../../';
		$found = [];
		foreach (['src/manifest.json', 'src/menu-layout.json', 'src/menu-layout.simple.json'] as $path) {
			$json = json_decode(json: (string)file_get_contents(filename: $root . $path), associative: true, flags: JSON_THROW_ON_ERROR);
			$found[$path] = self::labelsIn(node: ($path === 'src/manifest.json') ? ($json['menu'] ?? []) : $json);
		}

		foreach ((array)glob(pattern: $root . 'src/manifest.d/*.json') as $file) {
			$json = json_decode(json: (string)file_get_contents(filename: (string)$file), associative: true, flags: JSON_THROW_ON_ERROR);
			$found[basename(path: (string)$file)] = self::labelsIn(node: $json['menu'] ?? []);
		}

		return $found;
	}//end menuLabels()

	/**
	 * No menu, group or footer entry is called App health.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/navigation/spec.md#scenario-no-app-health-menu-entry-renders
	 */
	public function testNoAppHealthMenuEntryRenders(): void {
		$menus = self::menuLabels();

		self::assertNotEmpty($menus['src/manifest.json'], 'The manifest menu must declare entries, or this test proves nothing.');
		foreach ($menus as $file => $labels) {
			foreach ($labels as $label) {
				self::assertDoesNotMatchRegularExpression('/app[\s_-]*health/i', $label, $file . ' declares an App health entry');
			}
		}
	}//end testNoAppHealthMenuEntryRenders()
}//end class
