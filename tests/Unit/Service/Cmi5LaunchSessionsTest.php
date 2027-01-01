<?php

/**
 * Unit tests for Cmi5LaunchSessions.
 *
 * The fetch codes are the one-time handles a cmi5 package trades for its
 * launch token: a code redeems once, an unknown or emptied one never. The
 * launch data written for the AU carries a valid move-on value, the return
 * URL of the lesson and only a mastery score between 0 and 1.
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
 *
 * @spec openspec/changes/archive/2026-09-30-cmi5-xapi-lrs-ingest/tasks.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\Cmi5LaunchSessions;
use OCA\Learniq\Service\XapiDocumentStore;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IURLGenerator;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for the cmi5 launch sessions.
 */
class Cmi5LaunchSessionsTest extends TestCase {

	/**
	 * The in-memory fetch code cache.
	 *
	 * @var array<string, string>
	 */
	private array $cache = [];

	/**
	 * The contents written to the document store, or null when none was.
	 *
	 * @var string|null
	 */
	private ?string $written = null;

	/**
	 * Build the service over an in-memory cache and a recording document store.
	 *
	 * @param bool $storeFails Whether the document store throws on put.
	 *
	 * @return Cmi5LaunchSessions
	 */
	private function service(bool $storeFails = false): Cmi5LaunchSessions {
		$cache = $this->createStub(ICache::class);
		$cache->method('set')->willReturnCallback(
			function (string $key, $value): bool {
				$this->cache[$key] = $value;
				return true;
			}
		);
		$cache->method('get')->willReturnCallback(
			fn (string $key) => $this->cache[$key] ?? null
		);
		$cache->method('remove')->willReturnCallback(
			function (string $key): bool {
				unset($this->cache[$key]);
				return true;
			}
		);
		$factory = $this->createStub(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);

		$random = $this->createStub(ISecureRandom::class);
		$random->method('generate')->willReturn('CODE48');

		$urls = $this->createStub(IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(
			fn (string $path): string => 'https://cloud.example' . $path
		);

		$documents = $this->createStub(XapiDocumentStore::class);
		$documents->method('key')->willReturn(['kind' => 'state']);
		if ($storeFails === true) {
			$documents->method('put')->willThrowException(new RuntimeException('store down'));
		} else {
			$documents->method('put')->willReturnCallback(
				function (array $key, string $contents): string {
					$this->written = $contents;
					return 'doc';
				}
			);
		}

		return new Cmi5LaunchSessions(
			documents: $documents,
			cacheFactory: $factory,
			secureRandom: $random,
			urlGenerator: $urls,
			logger: $this->createStub(LoggerInterface::class),
		);
	}//end service()

	/**
	 * A fetch code redeems the token once and then never again.
	 *
	 * @return void
	 */
	public function testAFetchCodeRedeemsItsTokenOnce(): void {
		$service = $this->service();
		$code    = $service->issueFetchCode(token: 'the-token');

		self::assertSame('CODE48', $code);
		self::assertSame('the-token', $service->redeemFetchCode(code: $code));
		self::assertNull($service->redeemFetchCode(code: $code));
	}//end testAFetchCodeRedeemsItsTokenOnce()

	/**
	 * An unknown code and a code holding an empty token redeem nothing.
	 *
	 * @return void
	 */
	public function testAnUnknownOrEmptyCodeRedeemsNothing(): void {
		$service = $this->service();
		self::assertNull($service->redeemFetchCode(code: 'nope'));

		$empty = $service->issueFetchCode(token: '');
		self::assertNull($service->redeemFetchCode(code: $empty));
	}//end testAnUnknownOrEmptyCodeRedeemsNothing()

	/**
	 * The launch data carries the lesson's move-on, parameters, mastery score and return URL.
	 *
	 * @return void
	 */
	public function testLaunchDataCarriesTheLessonSettings(): void {
		$ok = $this->service()->writeLaunchData(
			learnerId: 'sanne',
			launch: [
				'lessonId'     => 'l 1',
				'activityId'   => 'https://example.org/au',
				'registration' => 'ABC',
				'lesson'       => [
					'courseId'         => 'c/1',
					'moveOn'           => 'Passed',
					'launchParameters' => 'level=2',
					'masteryScore'     => 0.8,
				],
			]
		);

		self::assertTrue($ok);
		$data = json_decode((string)$this->written, true);
		self::assertSame('Passed', $data['moveOn']);
		self::assertSame('Normal', $data['launchMode']);
		self::assertSame('level=2', $data['launchParameters']);
		self::assertSame(0.8, $data['masteryScore']);
		self::assertSame('https://cloud.example/apps/learniq/courses/c%2F1/lessons/l%201', $data['returnURL']);
		self::assertSame(
			'https://example.org/au',
			$data['contextTemplate']['contextActivities']['grouping'][0]['id']
		);
		$session = $data['contextTemplate']['extensions']['https://w3id.org/xapi/cmi5/context/extensions/sessionid'];
		self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $session);
	}//end testLaunchDataCarriesTheLessonSettings()

	/**
	 * An unknown move-on becomes NotApplicable; empty parameters and an out of range mastery score are left out.
	 *
	 * @return void
	 */
	public function testUnusableLessonSettingsAreLeftOut(): void {
		foreach ([1.5, -0.1, '0.5', null] as $score) {
			$this->written = null;
			$this->service()->writeLaunchData(
				learnerId: 'sanne',
				launch: [
					'lessonId'   => 'l1',
					'activityId' => 'a',
					'lesson'     => ['moveOn' => 'Whenever', 'launchParameters' => '', 'masteryScore' => $score],
				]
			);
			$data = json_decode((string)$this->written, true);
			self::assertSame('NotApplicable', $data['moveOn']);
			self::assertArrayNotHasKey('launchParameters', $data);
			self::assertArrayNotHasKey('masteryScore', $data);
		}
	}//end testUnusableLessonSettingsAreLeftOut()

	/**
	 * A failing document store makes writeLaunchData answer false, not throw.
	 *
	 * @return void
	 */
	public function testAFailingStoreAnswersFalse(): void {
		$ok = $this->service(storeFails: true)->writeLaunchData(
			learnerId: 'sanne',
			launch: ['lessonId' => 'l1', 'activityId' => 'a']
		);

		self::assertFalse($ok);
		self::assertNull($this->written);
	}//end testAFailingStoreAnswersFalse()
}//end class
