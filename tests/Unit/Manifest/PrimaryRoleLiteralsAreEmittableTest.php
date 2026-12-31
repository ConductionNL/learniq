<?php

/**
 * Every role a manifest gate names is a role the resolver can return (dashboard spec).
 *
 * A `visibleIf` gate on `user.primaryRole` fails silently when it names a
 * role nobody can have: the item just never shows. These tests read the
 * manifest and its fragments and compare each named role with what
 * `DashboardRoleService::resolvePrimaryRole()` can emit.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/dashboard/spec.md#requirement-every-manifest-role-visibility-literal-must-resolve-to-a-value-the-role-resolver-can-emit
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Manifest;

use OCA\Learniq\Service\DashboardRoleService;
use PHPUnit\Framework\TestCase;

/**
 * The roles a manifest names against the roles the resolver returns.
 */
class PrimaryRoleLiteralsAreEmittableTest extends TestCase {

	/**
	 * Every role literal of every `user.primaryRole` gate, by the file it sits in.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function literalsByFile(): array {
		$root  = __DIR__ . '/../../../src/';
		$files = array_merge([$root . 'manifest.json'], (array)glob($root . 'manifest.d/*.json'));

		$found = [];
		foreach ($files as $file) {
			$found[basename($file)] = [];
			$this->collect(node: json_decode((string)file_get_contents($file), true), into: $found[basename($file)]);
		}

		return array_filter($found);

	}//end literalsByFile()

	/**
	 * Gather the `in` list of every `user.primaryRole` gate below a node.
	 *
	 * @param mixed             $node The decoded JSON.
	 * @param array<int,string> $into The literals found so far.
	 *
	 * @return void
	 */
	private function collect(mixed $node, array &$into): void {
		if (is_array($node) === false) {
			return;
		}

		foreach ($node as $key => $value) {
			if ($key === 'user.primaryRole' && is_array($value) === true) {
				foreach ((array)($value['in'] ?? []) as $role) {
					$into[] = (string)$role;
				}
			}

			$this->collect(node: $value, into: $into);
		}

	}//end collect()

	/**
	 * The roles the resolver can return: admin, one per group-backed role, and the learner fallback.
	 *
	 * @return array<int, string>
	 */
	private function emittable(): array {
		return array_merge(['admin', 'learner'], array_keys(DashboardRoleService::GROUP_BACKED_ROLES));

	}//end emittable()

	/**
	 * The manifest names at least one role gate, so the check below is a decision and not an empty loop.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-gate-passes-when-every-literal-and-every-group-are-accounted-for
	 */
	public function testTheManifestGatesItemsOnTheRoleResolver(): void {
		$all = array_merge(...array_values($this->literalsByFile()));

		self::assertNotEmpty($all);
		self::assertContains('admin', $all);

	}//end testTheManifestGatesItemsOnTheRoleResolver()

	/**
	 * Every role a manifest gate names can be returned by the resolver.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dashboard/spec.md#scenario-gate-passes-when-every-literal-and-every-group-are-accounted-for
	 * @spec openspec/specs/dashboard/spec.md#scenario-gate-fails-on-a-role-literal-the-resolver-cannot-produce
	 */
	public function testEveryNamedRoleIsOneTheResolverCanEmit(): void {
		$unproducible = [];
		foreach ($this->literalsByFile() as $file => $roles) {
			foreach (array_unique($roles) as $role) {
				if (in_array($role, $this->emittable(), true) === false) {
					$unproducible[] = "$file: $role";
				}
			}
		}

		self::assertSame([], $unproducible, 'a gate names a role no user can have');

	}//end testEveryNamedRoleIsOneTheResolverCanEmit()

}//end class
