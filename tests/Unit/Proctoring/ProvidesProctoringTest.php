<?php

/**
 * Learniq ProvidesProctoring interface contract tests.
 *
 * Pins the external proctoring seam: a plain interface with startSession,
 * endSession and fetchFlags, no concrete provider shipped in the app, and a
 * conforming adapter that returns the documented flag shape.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Proctoring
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
 * @spec openspec/specs/assessment/spec.md#requirement-proctoring-is-a-pluggable-provider
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Proctoring;

use OCA\Learniq\Proctoring\ProvidesProctoring;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the ProvidesProctoring interface contract.
 */
class ProvidesProctoringTest extends TestCase {

	/**
	 * It is a plain interface with no parent: Learniq ships the seam only.
	 *
	 * @return void
	 */
	public function testIsAPlainInterface(): void {
		$reflection = new \ReflectionClass(ProvidesProctoring::class);

		$this->assertTrue($reflection->isInterface());
		$this->assertSame([], $reflection->getInterfaceNames());
	}//end testIsAPlainInterface()

	/**
	 * The three methods an adapter implements, with their parameters and return types.
	 *
	 * @return void
	 */
	public function testDeclaresTheThreeSessionMethods(): void {
		$reflection = new \ReflectionClass(ProvidesProctoring::class);
		$signatures = [];
		foreach ($reflection->getMethods() as $method) {
			$params = [];
			foreach ($method->getParameters() as $param) {
				$params[$param->getName()] = (string)$param->getType();
			}

			$signatures[$method->getName()] = [$params, (string)$method->getReturnType()];
		}

		$this->assertSame(
			[
				'startSession' => [['assessmentResultId' => 'string', 'config' => 'array'], 'string'],
				'endSession'   => [['providerSessionId' => 'string'], 'void'],
				'fetchFlags'   => [['providerSessionId' => 'string'], 'array'],
			],
			$signatures
		);
	}//end testDeclaresTheThreeSessionMethods()

	/**
	 * A minimal adapter satisfies the interface: it starts a session, returns
	 * flags with the documented keys, and ends the session.
	 *
	 * @return void
	 */
	public function testConformingAdapterSatisfiesContract(): void {
		$fake = new class implements ProvidesProctoring {
			/**
			 * Sessions that were ended.
			 *
			 * @var array<int, string>
			 */
			public array $ended = [];

			public function startSession(string $assessmentResultId, array $config): string {
				return ($config['provider'] ?? 'none') . ':' . $assessmentResultId;
			}

			public function endSession(string $providerSessionId): void {
				$this->ended[] = $providerSessionId;
			}

			public function fetchFlags(string $providerSessionId): array {
				return [
					[
						'flagId'     => 'f-1',
						'kind'       => 'face-missing',
						'occurredAt' => '2026-12-28T10:00:00+00:00',
						'severity'   => 'medium',
					],
				];
			}
		};

		$this->assertInstanceOf(ProvidesProctoring::class, $fake);

		$sessionId = $fake->startSession('result-1', ['provider' => 'acme']);
		$this->assertSame('acme:result-1', $sessionId);

		$flags = $fake->fetchFlags($sessionId);
		$this->assertCount(1, $flags);
		foreach (['flagId', 'kind', 'occurredAt', 'severity'] as $key) {
			$this->assertArrayHasKey($key, $flags[0]);
		}

		$this->assertContains($flags[0]['severity'], ['low', 'medium', 'high']);

		$fake->endSession($sessionId);
		$this->assertSame(['acme:result-1'], $fake->ended);
	}//end testConformingAdapterSatisfiesContract()

	/**
	 * The app ships no concrete external provider: no class under lib/
	 * implements ProvidesProctoring.
	 *
	 * @return void
	 */
	public function testNoConcreteProviderShipsInTheApp(): void {
		$libDir       = __DIR__ . '/../../../lib';
		$implementors = [];

		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($libDir, \FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$contents = file_get_contents($file->getPathname());
			if ($contents === false) {
				continue;
			}

			if (preg_match('/implements[^{]*\bProvidesProctoring\b/', $contents) === 1) {
				$implementors[] = $file->getPathname();
			}
		}

		$this->assertSame([], $implementors, 'No class in lib/ may implement ProvidesProctoring.');
	}//end testNoConcreteProviderShipsInTheApp()
}//end class
