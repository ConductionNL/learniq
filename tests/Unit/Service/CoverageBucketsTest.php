<?php

/**
 * Learniq CoverageBuckets unit tests.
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
 * @spec openspec/specs/competency/spec.md#requirement-coverage-counts-leaf-goals-planned-and-assessed-separately
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\CoverageBuckets;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CoverageBuckets: the year x subject buckets of a coverage report.
 */
class CoverageBucketsTest extends TestCase {

	/**
	 * The service under test.
	 *
	 * @var CoverageBuckets
	 */
	private CoverageBuckets $buckets;

	/**
	 * Build the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->buckets = new CoverageBuckets();
	}//end setUp()

	/**
	 * An empty scope still has the all-years, all-subjects total.
	 *
	 * @return void
	 */
	public function testEmptyScopeHasOnlyTheTotal(): void {
		$this->assertSame(
			expected: [['year' => null, 'subjectScope' => 'all', 'subjectId' => null]],
			actual: $this->buckets->forScope(scope: [])
		);
	}//end testEmptyScopeHasOnlyTheTotal()

	/**
	 * Years are unique and in natural order; subjects sorted, with a none bucket for a subjectless goal.
	 *
	 * @return void
	 */
	public function testForScopeCrossesYearsWithSubjects(): void {
		$scope   = [
			'g1' => ['years' => ['10', '2'], 'subject' => 'math'],
			'g2' => ['years' => ['2'], 'subject' => null],
			'g3' => ['years' => [], 'subject' => 'art'],
		];
		$buckets = $this->buckets->forScope(scope: $scope);

		// Years: all, 2, 10. Subjects: all, art, math, none.
		$this->assertCount(expectedCount: 12, haystack: $buckets);
		$this->assertSame(expected: ['year' => null, 'subjectScope' => 'all', 'subjectId' => null], actual: $buckets[0]);
		$this->assertSame(expected: ['year' => null, 'subjectScope' => 'subject', 'subjectId' => 'art'], actual: $buckets[1]);
		$this->assertSame(expected: ['year' => null, 'subjectScope' => 'subject', 'subjectId' => 'math'], actual: $buckets[2]);
		$this->assertSame(expected: ['year' => null, 'subjectScope' => 'none', 'subjectId' => null], actual: $buckets[3]);
		$this->assertSame(expected: '2', actual: $buckets[4]['year']);
		$this->assertSame(expected: '10', actual: $buckets[8]['year']);
	}//end testForScopeCrossesYearsWithSubjects()

	/**
	 * Without a subjectless goal there is no none bucket.
	 *
	 * @return void
	 */
	public function testNoNoneBucketWhenEveryGoalHasASubject(): void {
		$buckets = $this->buckets->forScope(scope: ['g1' => ['years' => ['1'], 'subject' => 'math']]);

		$this->assertCount(expectedCount: 4, haystack: $buckets);
		foreach ($buckets as $bucket) {
			$this->assertNotSame(expected: 'none', actual: $bucket['subjectScope']);
		}
	}//end testNoNoneBucketWhenEveryGoalHasASubject()

	/**
	 * A goal is in a bucket by year and subject.
	 *
	 * @return void
	 */
	public function testContains(): void {
		$goal = ['years' => ['2'], 'subject' => 'math'];

		$this->assertTrue(condition: $this->buckets->contains($goal, ['year' => null, 'subjectScope' => 'all', 'subjectId' => null]));
		$this->assertTrue(condition: $this->buckets->contains($goal, ['year' => '2', 'subjectScope' => 'subject', 'subjectId' => 'math']));
		$this->assertFalse(condition: $this->buckets->contains($goal, ['year' => '3', 'subjectScope' => 'all', 'subjectId' => null]));
		$this->assertFalse(condition: $this->buckets->contains($goal, ['year' => '2', 'subjectScope' => 'subject', 'subjectId' => 'art']));
		$this->assertFalse(condition: $this->buckets->contains($goal, ['year' => null, 'subjectScope' => 'none', 'subjectId' => null]));
	}//end testContains()

	/**
	 * A goal without years applies to every year; a subjectless goal is in the none bucket.
	 *
	 * @return void
	 */
	public function testGoalWithoutYearsOrSubject(): void {
		$goal = ['years' => [], 'subject' => null];

		$this->assertTrue(condition: $this->buckets->contains($goal, ['year' => '7', 'subjectScope' => 'all', 'subjectId' => null]));
		$this->assertTrue(condition: $this->buckets->contains($goal, ['year' => '7', 'subjectScope' => 'none', 'subjectId' => null]));
		$this->assertFalse(condition: $this->buckets->contains($goal, ['year' => '7', 'subjectScope' => 'subject', 'subjectId' => 'math']));
	}//end testGoalWithoutYearsOrSubject()

	/**
	 * Only the all-years, all-subjects bucket is the total.
	 *
	 * @return void
	 */
	public function testIsTotal(): void {
		$this->assertTrue(condition: $this->buckets->isTotal(['year' => null, 'subjectScope' => 'all', 'subjectId' => null]));
		$this->assertFalse(condition: $this->buckets->isTotal(['year' => '2', 'subjectScope' => 'all', 'subjectId' => null]));
		$this->assertFalse(condition: $this->buckets->isTotal(['year' => null, 'subjectScope' => 'none', 'subjectId' => null]));
	}//end testIsTotal()

}//end class
