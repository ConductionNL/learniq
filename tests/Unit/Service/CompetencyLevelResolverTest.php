<?php

/**
 * Learniq CompetencyLevelResolver tests.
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CompetencyLevelResolver;
use OCA\Learniq\Service\ObjectRowReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every empty hop of the percent and label paths resolves to null.
 */
#[CoversClass(\OCA\Learniq\Service\CompetencyLevelResolver::class)]
class CompetencyLevelResolverTest extends TestCase {

	/**
	 * A resolver over a reader that serves the given rows by "schema/id".
	 *
	 * @param array<string, array<string, mixed>> $rows The rows.
	 *
	 * @return CompetencyLevelResolver
	 */
	private function resolver(array $rows): CompetencyLevelResolver {
		$reader = $this->createMock(ObjectRowReader::class);
		$reader->method('load')->willReturnCallback(
			static fn (string $schema, string $id): ?array => ($rows[$schema . '/' . $id] ?? null)
		);
		return new CompetencyLevelResolver($reader);
	}//end resolver()

	/**
	 * A missing framework, or one without levels, resolves nothing by percent.
	 *
	 * @return void
	 */
	public function testPercentWithoutFrameworkOrLevels(): void {
		$this->assertNull($this->resolver([])->resolveLevelByPercent('fw-1', 80.0));
		$this->assertNull($this->resolver(['competency-framework/fw-1' => ['proficiencyLevels' => []]])->resolveLevelByPercent('fw-1', 80.0));
		$this->assertNull($this->resolver(['competency-framework/fw-1' => ['proficiencyLevels' => 'x']])->resolveLevelByPercent('fw-1', 80.0));
	}//end testPercentWithoutFrameworkOrLevels()

	/**
	 * The highest-order met threshold wins; a level without minPercent never matches.
	 *
	 * @return void
	 */
	public function testPercentPicksHighestMetLevel(): void {
		$resolver = $this->resolver(
			[
				'competency-framework/fw-1' => [
					'proficiencyLevels' => [
						['levelId' => 'mid', 'order' => 2, 'minPercent' => 50],
						['levelId' => 'low', 'order' => 1, 'minPercent' => 0],
						['levelId' => 'none', 'order' => 9],
						['levelId' => 'top', 'order' => 3, 'minPercent' => 90],
					],
				],
			]
		);

		$this->assertSame('mid', $resolver->resolveLevelByPercent('fw-1', 60.0));
		$this->assertSame('top', $resolver->resolveLevelByPercent('fw-1', 90.0));
		$this->assertSame('low', $resolver->resolveLevelByPercent('fw-1', 10.0));
	}//end testPercentPicksHighestMetLevel()

	/**
	 * An unknown label, a missing competency, framework or level list resolves nothing.
	 *
	 * @return void
	 */
	public function testLabelUnresolvable(): void {
		$this->assertNull($this->resolver([])->resolveLevelByLabel('c-1', 'goed'));
		$this->assertNull($this->resolver([])->resolveLevelByLabel('c-1', 'competent'));
		$this->assertNull($this->resolver(['competency/c-1' => ['frameworkId' => 'fw-1']])->resolveLevelByLabel('c-1', 'competent'));
		$this->assertNull(
			$this->resolver(['competency/c-1' => ['frameworkId' => 'fw-1'], 'competency-framework/fw-1' => ['proficiencyLevels' => 'x']])
				->resolveLevelByLabel('c-1', 'competent')
		);
		$this->assertNull(
			$this->resolver(['competency/c-1' => ['frameworkId' => 'fw-1'], 'competency-framework/fw-1' => []])
				->resolveLevelByLabel('c-1', 'competent')
		);
	}//end testLabelUnresolvable()

	/**
	 * Competent maps to the highest order, nog-niet-competent to the lowest.
	 *
	 * @return void
	 */
	public function testLabelMapsToExtremes(): void {
		$resolver = $this->resolver(
			[
				'competency/c-1' => ['frameworkId' => 'fw-1'],
				'competency-framework/fw-1' => [
					'proficiencyLevels' => [
						['levelId' => 'mid', 'order' => 2],
						['levelId' => 'low', 'order' => 1],
						['levelId' => 'top', 'order' => 3],
					],
				],
			]
		);

		$this->assertSame('top', $resolver->resolveLevelByLabel('c-1', 'competent'));
		$this->assertSame('low', $resolver->resolveLevelByLabel('c-1', 'nog-niet-competent'));
	}//end testLabelMapsToExtremes()
}//end class
