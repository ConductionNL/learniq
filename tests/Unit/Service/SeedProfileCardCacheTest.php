<?php

/**
 * Tests for the example set card cache.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\SeedProfileCardCache;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * A descriptor's card is read once while its file is unchanged, and again once it changes.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
 */
class SeedProfileCardCacheTest extends TestCase {

	/**
	 * The descriptor file the tests stat.
	 *
	 * @var string
	 */
	private string $path;

	/**
	 * The backing array of the in-memory cache.
	 *
	 * @var array<string, mixed>
	 */
	private array $store = [];

	/**
	 * Write a descriptor to stat.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->path = sys_get_temp_dir() . '/lq-card-' . uniqid() . '.json';
		file_put_contents($this->path, '{"a":1}');
		$this->store = [];
	}//end setUp()

	/**
	 * Remove the descriptor.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		@unlink($this->path);
	}//end tearDown()

	/**
	 * A card cache over the test's in-memory array.
	 *
	 * @return SeedProfileCardCache
	 */
	private function cards(): SeedProfileCardCache {
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->method('createLocal')->willReturn($this->memoryCache());
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($factory);

		return new SeedProfileCardCache(container: $container);
	}//end cards()

	/**
	 * A container without a cache factory.
	 *
	 * @return ContainerInterface
	 */
	private function noCacheContainer(): ContainerInterface {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn(false);

		return $container;
	}//end noCacheContainer()

	/**
	 * A cache over the test's in-memory array.
	 *
	 * @return ICache
	 */
	private function memoryCache(): ICache {
		$cache = $this->createMock(originalClassName: ICache::class);
		$cache->method('get')->willReturnCallback(function (string $key) {
			return ($this->store[$key] ?? null);
		});
		$cache->method('set')->willReturnCallback(function (string $key, mixed $value): bool {
			$this->store[$key] = $value;
			return true;
		});

		return $cache;
	}//end memoryCache()

	/**
	 * The second listing of an unchanged file does not read it; a card-less file is remembered too.
	 *
	 * @return void
	 */
	public function testAnUnchangedFileIsReadOnce(): void {
		$cards = $this->cards();
		$reads = 0;
		$read  = function () use (&$reads): ?array {
			$reads++;
			return ['id' => 'po'];
		};

		self::assertSame(expected: ['id' => 'po'], actual: $cards->remember(path: $this->path, read: $read));
		self::assertSame(expected: ['id' => 'po'], actual: $cards->remember(path: $this->path, read: $read));
		self::assertSame(expected: 1, actual: $reads);

		$other = sys_get_temp_dir() . '/lq-card-none-' . uniqid() . '.json';
		file_put_contents($other, 'not json');
		$none = function () use (&$reads): ?array {
			$reads++;
			return null;
		};
		self::assertNull(actual: $cards->remember(path: $other, read: $none));
		self::assertNull(actual: $cards->remember(path: $other, read: $none));
		self::assertSame(expected: 2, actual: $reads);
		unlink($other);
	}//end testAnUnchangedFileIsReadOnce()

	/**
	 * A file with another size or modification time is read again.
	 *
	 * @return void
	 */
	public function testAChangedFileIsReadAgain(): void {
		$cards = $this->cards();
		$cards->remember(path: $this->path, read: static fn (): ?array => ['id' => 'old']);

		file_put_contents($this->path, '{"a":1,"b":2}');
		touch($this->path, (time() + 10));

		$card = $cards->remember(path: $this->path, read: static fn (): ?array => ['id' => 'new']);

		self::assertSame(expected: ['id' => 'new'], actual: $card);
		self::assertCount(expectedCount: 2, haystack: $this->store);
	}//end testAChangedFileIsReadAgain()

	/**
	 * Without a cache, or for a file that does not exist, every call reads.
	 *
	 * @return void
	 */
	public function testWithoutACacheEveryCallReads(): void {
		$reads = 0;
		$read  = function () use (&$reads): ?array {
			$reads++;
			return ['id' => 'po'];
		};

		$none = new SeedProfileCardCache(container: $this->noCacheContainer());
		$none->remember(path: $this->path, read: $read);
		$none->remember(path: $this->path, read: $read);

		$cached = $this->cards();
		$cached->remember(path: $this->path . '.missing', read: $read);

		self::assertSame(expected: 3, actual: $reads);
		self::assertSame(expected: [], actual: $this->store);
	}//end testWithoutACacheEveryCallReads()

	/**
	 * The container's cache factory gives the local cache; an absent, failing or wrong factory gives none.
	 *
	 * @return void
	 */
	public function testTheCacheComesFromTheContainer(): void {
		$factory = $this->createMock(originalClassName: ICacheFactory::class);
		$factory->expects(self::once())->method('createLocal')->with('learniq-seed-profile-cards')->willReturn($this->memoryCache());
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($factory);
		(new SeedProfileCardCache(container: $container))->remember(path: $this->path, read: static fn (): ?array => ['id' => 'po']);
		self::assertCount(expectedCount: 1, haystack: $this->store);

		$throwing = $this->createMock(originalClassName: ContainerInterface::class);
		$throwing->method('has')->willReturn(true);
		$throwing->method('get')->willThrowException(new RuntimeException('absent'));
		$wrong = $this->createMock(originalClassName: ContainerInterface::class);
		$wrong->method('has')->willReturn(true);
		$wrong->method('get')->willReturn(null);
		$absent = $this->createMock(originalClassName: ContainerInterface::class);
		$absent->method('has')->willReturn(false);
		$absent->expects(self::never())->method('get');
		$reads = 0;
		$read  = function () use (&$reads): ?array {
			$reads++;
			return null;
		};
		(new SeedProfileCardCache(container: $throwing))->remember(path: $this->path, read: $read);
		(new SeedProfileCardCache(container: $wrong))->remember(path: $this->path, read: $read);
		(new SeedProfileCardCache(container: $absent))->remember(path: $this->path, read: $read);
		self::assertSame(expected: 3, actual: $reads);
	}//end testTheCacheComesFromTheContainer()
}//end class
