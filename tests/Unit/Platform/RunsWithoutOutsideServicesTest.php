<?php

/**
 * Learniq installs and enrols without any outside service: no HTTP client on install, no exchange on an enrolment.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Platform
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/platform-properties/spec.md#REQ-PLAT-001
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Platform;

use PHPUnit\Framework\TestCase;

/**
 * Keeps REQ-PLAT-001 true for the two moments an outside service could creep in: enabling the app and enrolling by hand.
 */
class RunsWithoutOutsideServicesTest extends TestCase {

	/**
	 * Words that name an outside exchange or the classes that reach one.
	 */
	private const EXCHANGE_PATTERN = '/duo|studielink|IntegriqExchangeClient|ExchangeGateService|OCP\\\\Http\\\\Client/i';

	/**
	 * The repository root.
	 *
	 * @return string
	 */
	private function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * The install steps and the learniq classes they use take no HTTP client, so enabling never calls out.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-properties/spec.md#scenario-an-installation-with-no-route-to-vendor-services
	 */
	public function testTheInstallStepsTakeNoHttpClient(): void {
		$steps = $this->installSteps();
		self::assertContains('OCA\Learniq\Repair\InitializeSettings', $steps);

		$files = [];
		foreach ($steps as $class) {
			$file = $this->fileOf(class: $class);
			self::assertFileExists($file);
			$files[$file] = true;
			foreach ($this->learniqClassesUsedBy(file: $file) as $used) {
				if (is_file($this->fileOf(class: $used)) === true) {
					$files[$this->fileOf(class: $used)] = true;
				}
			}
		}

		self::assertSame([], $this->filesReachingOut(files: array_keys($files), pattern: '/OCP\\\\Http\\\\Client/'));
	}//end testTheInstallStepsTakeNoHttpClient()

	/**
	 * The scan sees an HTTP client in a file, so the test above can fail.
	 *
	 * @return void
	 */
	public function testTheScanFindsAnHttpClient(): void {
		$file = sys_get_temp_dir() . '/learniq-outside-' . bin2hex(random_bytes(4)) . '.php';
		file_put_contents($file, "<?php\nuse OCP\\Http\\Client\\IClientService;\n");

		try {
			$found = $this->filesReachingOut(files: [$file], pattern: '/OCP\\\\Http\\\\Client/');
		} finally {
			unlink($file);
		}

		self::assertSame([$file], $found);
	}//end testTheScanFindsAnHttpClient()

	/**
	 * An enrolment saves on its own fields: nothing in its schema waits on a DUO or Studielink exchange.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-properties/spec.md#scenario-an-outside-exchange-is-not-configured
	 */
	public function testAnEnrolmentNeedsNoExchange(): void {
		$register  = json_decode((string) file_get_contents($this->root() . '/lib/Settings/learniq_register.json'), true);
		$enrolment = $register['components']['schemas']['Enrolment'];

		self::assertSame(['learnerId', 'courseId', 'tenant_id', 'source'], $enrolment['required']);
		self::assertContains('manager', $enrolment['properties']['source']['enum']);
		self::assertContains('active', $enrolment['x-openregister-lifecycle']['createStates']);

		foreach (['x-openregister-lifecycle', 'x-openregister-triggers', 'x-openregister-calculations'] as $key) {
			self::assertDoesNotMatchRegularExpression(self::EXCHANGE_PATTERN, (string) json_encode($enrolment[$key] ?? []), $key);
		}
	}//end testAnEnrolmentNeedsNoExchange()

	/**
	 * No listener that handles an enrolment reaches an outside exchange.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-properties/spec.md#scenario-an-outside-exchange-is-not-configured
	 */
	public function testNoEnrolmentListenerReachesAnExchange(): void {
		$listeners = glob($this->root() . '/lib/Listener/*.php');
		self::assertNotEmpty($listeners);

		$enrolmentListeners = array_values(
			array_filter(
				$listeners,
				static fn (string $file): bool => str_contains((string) file_get_contents($file), 'Enrolment')
			)
		);
		self::assertNotEmpty($enrolmentListeners);

		$pattern = '/IntegriqExchangeClient|ExchangeGateService|OCP\\\\Http\\\\Client/';
		self::assertSame([], $this->filesReachingOut(files: $enrolmentListeners, pattern: $pattern));
	}//end testNoEnrolmentListenerReachesAnExchange()

	/**
	 * The classes info.xml runs as install repair steps.
	 *
	 * @return array<int, string>
	 */
	private function installSteps(): array {
		$info = simplexml_load_string((string) file_get_contents($this->root() . '/appinfo/info.xml'));
		self::assertNotFalse($info);

		$steps = [];
		foreach ($info->{'repair-steps'}->install->step as $step) {
			$steps[] = trim((string) $step);
		}

		return $steps;
	}//end installSteps()

	/**
	 * The file a learniq class lives in.
	 *
	 * @param string $class The fully qualified class name.
	 *
	 * @return string
	 */
	private function fileOf(string $class): string {
		return $this->root() . '/lib/' . str_replace('\\', '/', substr($class, strlen('OCA\Learniq\\'))) . '.php';
	}//end fileOf()

	/**
	 * The learniq classes a file imports.
	 *
	 * @param string $file The PHP file.
	 *
	 * @return array<int, string>
	 */
	private function learniqClassesUsedBy(string $file): array {
		preg_match_all('/^use (OCA\\\\Learniq\\\\[A-Za-z0-9\\\\]+);/m', (string) file_get_contents($file), $matches);
		return $matches[1];
	}//end learniqClassesUsedBy()

	/**
	 * The files whose code matches the pattern.
	 *
	 * @param array<int, string> $files   The PHP files.
	 * @param string             $pattern The pattern naming an outside service.
	 *
	 * @return array<int, string>
	 */
	private function filesReachingOut(array $files, string $pattern): array {
		return array_values(
			array_filter(
				$files,
				static fn (string $file): bool => preg_match($pattern, (string) file_get_contents($file)) === 1
			)
		);
	}//end filesReachingOut()
}//end class
