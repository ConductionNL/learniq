<?php

/**
 * Tests for CourseStoreDefinition: learniq's side of the course store.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CourseStore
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
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-store-publish-travels-through-the-store-planes-write-path
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CourseStore;

use OCA\Learniq\Service\CourseStore\CourseStoreDefinition;
use OCA\Learniq\Service\CourseStore\CourseStoreDescriptor;
use OCA\Learniq\Service\CourseStore\CourseStoreRegistryObject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\CourseStore\CourseStoreDefinition::class)]
class CourseStoreDefinitionTest extends TestCase {

	/**
	 * The definition keeps the descriptor and the registry object builder it is given.
	 *
	 * @return void
	 */
	public function testTheDefinitionKeepsItsParts(): void {
		$descriptor     = $this->createMock(CourseStoreDescriptor::class);
		$registryObject = $this->createMock(CourseStoreRegistryObject::class);

		$definition = new CourseStoreDefinition(descriptor: $descriptor, registryObject: $registryObject);

		self::assertSame($descriptor, $definition->descriptor);
		self::assertSame($registryObject, $definition->registryObject);
	}//end testTheDefinitionKeepsItsParts()
}//end class
