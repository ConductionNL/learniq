<?php

/**
 * Learniq ExampleSetSources unit tests.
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
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\DemoDataService;
use OCA\Learniq\Service\ExampleSetFiles;
use OCA\Learniq\Service\ExampleSetSources;
use OCA\Learniq\Service\LoadedExampleSets;
use OCA\Learniq\Service\OpenRegisterAppImport;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The example set sources hand back exactly the collaborators they were given, and
 * give the call into OpenRegister's app import.
 */
#[CoversClass(ExampleSetSources::class)]
class ExampleSetSourcesTest extends TestCase {

	/**
	 * The four collaborators are exposed as the very instances given, so the
	 * wizard steps read the same app manager, generated set, record and files.
	 *
	 * @return void
	 */
	public function testExposesTheCollaboratorsItWasGiven(): void {
		$appManager = $this->createStub(type: IAppManager::class);
		$demoData   = $this->createStub(type: DemoDataService::class);
		$loadedSets = $this->createStub(type: LoadedExampleSets::class);
		$files      = $this->createStub(type: ExampleSetFiles::class);

		$sources = new ExampleSetSources(
			appManager: $appManager,
			demoData: $demoData,
			loadedSets: $loadedSets,
			files: $files,
		);

		$this->assertSame(expected: $appManager, actual: $sources->appManager);
		$this->assertSame(expected: $demoData, actual: $sources->demoData);
		$this->assertSame(expected: $loadedSets, actual: $sources->loadedSets);
		$this->assertSame(expected: $files, actual: $sources->files);
	}//end testExposesTheCollaboratorsItWasGiven()

	/**
	 * Two bundles keep their own collaborators and do not share them.
	 *
	 * @return void
	 */
	public function testTwoBundlesKeepTheirOwnCollaborators(): void {
		$first  = $this->bundle();
		$second = $this->bundle();

		$this->assertNotSame(expected: $first->demoData, actual: $second->demoData);
		$this->assertNotSame(expected: $first->files, actual: $second->files);
	}//end testTwoBundlesKeepTheirOwnCollaborators()

	/**
	 * The app import is the OpenRegister call wrapper, built fresh on each ask.
	 *
	 * @return void
	 */
	public function testAppImportIsTheOpenRegisterCallWrapper(): void {
		$sources = $this->bundle();

		$import = $sources->appImport();

		$this->assertInstanceOf(expected: OpenRegisterAppImport::class, actual: $import);
		$this->assertNotSame(expected: $import, actual: $sources->appImport());
	}//end testAppImportIsTheOpenRegisterCallWrapper()

	/**
	 * Build a bundle of stubbed collaborators.
	 *
	 * @return ExampleSetSources
	 */
	private function bundle(): ExampleSetSources {
		return new ExampleSetSources(
			appManager: $this->createStub(type: IAppManager::class),
			demoData: $this->createStub(type: DemoDataService::class),
			loadedSets: $this->createStub(type: LoadedExampleSets::class),
			files: $this->createStub(type: ExampleSetFiles::class),
		);
	}//end bundle()
}//end class
