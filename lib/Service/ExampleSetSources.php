<?php

/**
 * Learniq example set sources.
 *
 * @category Service
 * @package  OCA\Learniq\Service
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

namespace OCA\Learniq\Service;

use OCP\App\IAppManager;

/**
 * Where the example sets come from and which were loaded: the app's path and version, the generated set,
 * the record of loaded sets and the files a set declares beside its rows.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
final class ExampleSetSources {

	/**
	 * Constructor.
	 *
	 * @param IAppManager       $appManager Resolves this app's path and version.
	 * @param DemoDataService   $demoData   Lists and imports the generated set.
	 * @param LoadedExampleSets $loadedSets Remembers which sets were loaded, for the wizard's removal steps.
	 * @param ExampleSetFiles   $files      Attaches the files a set declares to the rows it loaded.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	public function __construct(
		public readonly IAppManager $appManager,
		public readonly DemoDataService $demoData,
		public readonly LoadedExampleSets $loadedSets,
		public readonly ExampleSetFiles $files,
	) {
	}//end __construct()

	/**
	 * The call into OpenRegister's app import, with the API the installed version offers.
	 *
	 * @return OpenRegisterAppImport
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function appImport(): OpenRegisterAppImport {
		return new OpenRegisterAppImport();
	}//end appImport()
}//end class
