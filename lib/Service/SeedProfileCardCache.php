<?php

/**
 * Learniq example set card cache.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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
 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\AppIdentity;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Keeps each example-set descriptor's wizard card in the local cache.
 *
 * A descriptor is several megabytes of JSON, and the setup status lists every
 * set on each page an admin opens: decoding all six took about 160 ms per
 * request. The key carries the file's path, size and modification time, so a
 * replaced descriptor (an app update) is read again at once and never listed
 * from an old entry.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
 */
final class SeedProfileCardCache {

	/**
	 * Seconds an entry is kept; the key already changes with the file.
	 *
	 * @var int
	 */
	private const TTL = 86400;

	/**
	 * The local cache, or null to read every time.
	 *
	 * @var ICache|null
	 */
	private readonly ?ICache $cache;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the cache factory; without one every call reads.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	public function __construct(ContainerInterface $container) {
		$this->cache = $this->localCacheOf(container: $container);
	}//end __construct()

	/**
	 * The local cache from the container's cache factory, or null when it has none.
	 *
	 * @param ContainerInterface $container Resolves the cache factory.
	 *
	 * @return ICache|null The local cache.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	private function localCacheOf(ContainerInterface $container): ?ICache {
		if ($container->has(ICacheFactory::class) === false) {
			return null;
		}

		try {
			$factory = $container->get(ICacheFactory::class);
		} catch (Throwable) {
			return null;
		}

		if (($factory instanceof ICacheFactory) === false) {
			return null;
		}

		return $factory->createLocal(AppIdentity::APP_ID . '-seed-profile-cards');
	}//end localCacheOf()

	/**
	 * The card of one descriptor: from the cache while the file is unchanged, else read and kept.
	 *
	 * A descriptor that has no card (unreadable, no profile block) is kept as
	 * that answer too, so it is not decoded again either.
	 *
	 * @param string   $path The descriptor.
	 * @param callable $read Reads the card from the file: `fn (): ?array`.
	 *
	 * @return array<string, mixed>|null The card, or null when the descriptor has none.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	public function remember(string $path, callable $read): ?array {
		$key = $this->keyOf(path: $path);
		if ($key === null) {
			return $read();
		}

		$cached = $this->cache->get($key);
		if (is_array($cached) === true && array_key_exists('card', $cached) === true) {
			return $cached['card'];
		}

		$card = $read();
		$this->cache->set($key, ['card' => $card], self::TTL);

		return $card;
	}//end remember()

	/**
	 * The key of one descriptor: its path, size and modification time.
	 *
	 * @param string $path The descriptor.
	 *
	 * @return string|null The key, or null when there is no cache or the file cannot be stat'ed.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	private function keyOf(string $path): ?string {
		if ($this->cache === null || is_file($path) === false) {
			return null;
		}

		clearstatcache(true, $path);

		return 'card-' . md5($path . '|' . (string) filesize($path) . '|' . (string) filemtime($path));
	}//end keyOf()
}//end class
