<?php

/**
 * DataExchangeTransformer: each named field transform, and passthrough.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\DataExchangeTransformer;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Service\DataExchangeTransformer::class)]
class DataExchangeTransformerTest extends TestCase {

	/**
	 * A transformer whose object service is never asked anything.
	 *
	 * @return DataExchangeTransformer
	 */
	private function offline(): DataExchangeTransformer {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects($this->never())->method('findAll');

		return new DataExchangeTransformer(objectService: $objects);
	}//end offline()

	/**
	 * No transform, or an unknown one, passes the value through.
	 *
	 * @return void
	 */
	public function testPassthrough(): void {
		$transformer = $this->offline();

		$this->assertSame(expected: 'raw', actual: $transformer->applyTransform(value: 'raw', transform: null, object: []));
		$this->assertSame(expected: 7, actual: $transformer->applyTransform(value: 7, transform: 'no-such-transform', object: []));
	}//end testPassthrough()

	/**
	 * The BSN becomes the object's ECK iD, never the value itself.
	 *
	 * @return void
	 */
	public function testBsnBecomesEckId(): void {
		$this->assertSame(
			expected: 'eck-123',
			actual: $this->offline()->applyTransform(value: '999999990', transform: 'bsn-to-pseudonym', object: ['eckId' => 'eck-123'])
		);
	}//end testBsnBecomesEckId()

	/**
	 * Without an ECK iD the job aborts, naming the object by id, uuid or "unknown".
	 *
	 * @return void
	 */
	public function testBsnWithoutEckIdAborts(): void {
		$cases = [
			'lp-1'    => ['id' => 'lp-1', 'eckId' => ''],
			'uuid-2'  => ['uuid' => 'uuid-2'],
			'unknown' => ['eckId' => null],
		];
		foreach ($cases as $name => $object) {
			try {
				$this->offline()->applyTransform(value: '999999990', transform: 'bsn-to-pseudonym', object: $object);
				$this->fail(message: 'Expected the job to abort for ' . $name);
			} catch (RuntimeException $exception) {
				$this->assertSame(
					expected: "bsn-to-pseudonym: object {$name} has no eckId — job aborted to prevent BSN leakage.",
					actual: $exception->getMessage()
				);
			}
		}
	}//end testBsnWithoutEckIdAborts()

	/**
	 * Dates normalise to Y-m-d; empty becomes null; unparseable passes through.
	 *
	 * @return void
	 */
	public function testDateIso8601(): void {
		$transformer = $this->offline();

		$this->assertSame(expected: '2026-03-04', actual: $transformer->applyTransform(value: '4 March 2026', transform: 'date-iso8601', object: []));
		$this->assertNull(actual: $transformer->applyTransform(value: '', transform: 'date-iso8601', object: []));
		$this->assertNull(actual: $transformer->applyTransform(value: null, transform: 'date-iso8601', object: []));
		$this->assertSame(expected: 'not a date', actual: $transformer->applyTransform(value: 'not a date', transform: 'date-iso8601', object: []));
	}//end testDateIso8601()

	/**
	 * A cohort id resolves to its BRIN, from an entity or a plain row; empty or unknown is null.
	 *
	 * @return void
	 */
	public function testCohortToBrin(): void {
		$this->assertNull(actual: $this->offline()->applyTransform(value: '', transform: 'cohort-to-brin', object: []));
		$this->assertNull(actual: $this->offline()->applyTransform(value: null, transform: 'cohort-to-brin', object: []));

		$queries = [];
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			static function (array $config) use (&$queries): array {
				$queries[] = $config;
				return match ($config['ids'][0]) {
					'c-entity' => [OrEntityFactory::make(['id' => 'c-entity', 'brinNumber' => '12AB'], 'cohort')],
					'c-row' => [['id' => 'c-row', 'brinNumber' => '34CD']],
					'c-nobrin' => [['id' => 'c-nobrin']],
					default => [],
				};
			}
		);
		$transformer = new DataExchangeTransformer(objectService: $objects);

		$this->assertSame(expected: '12AB', actual: $transformer->applyTransform(value: 'c-entity', transform: 'cohort-to-brin', object: []));
		$this->assertSame(expected: '34CD', actual: $transformer->applyTransform(value: 'c-row', transform: 'cohort-to-brin', object: []));
		$this->assertNull(actual: $transformer->applyTransform(value: 'c-nobrin', transform: 'cohort-to-brin', object: []));
		$this->assertNull(actual: $transformer->applyTransform(value: 'c-gone', transform: 'cohort-to-brin', object: []));
		$this->assertSame(
			expected: ['ids' => ['c-entity'], 'filters' => ['register' => 'learniq', 'schema' => 'cohort'], 'limit' => 1],
			actual: $queries[0]
		);
	}//end testCohortToBrin()
}//end class
