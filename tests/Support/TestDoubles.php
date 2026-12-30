<?php

/**
 * Mock builders for support classes that hold a TestCase.
 *
 * @category  Test
 * @package   OCA\Learniq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link      https://learniq.app
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Support;

use Closure;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Builds a test's mocks for a class that is not a TestCase itself.
 *
 * PHPUnit 13 made getMockBuilder() and createMock() protected, so a support class holding
 * a TestCase cannot call them; the call runs in the test's own scope instead.
 */
final class TestDoubles {

	/**
	 * A mock of the class with its constructor left out.
	 *
	 * @param TestCase $test The test that owns the mock.
	 * @param string   $type The class or interface to mock.
	 *
	 * @return MockObject
	 */
	public static function mock(TestCase $test, string $type): MockObject {
		$build = Closure::bind(
			static fn (TestCase $owner, string $class): MockObject => $owner->createMock(type: $class),
			null,
			TestCase::class,
		);

		return $build($test, $type);
	}
}
