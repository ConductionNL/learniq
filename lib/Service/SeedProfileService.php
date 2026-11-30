<?php
/**
 * Learniq SeedProfileService.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Lists the example sets shipped under `lib/Settings/profiles/*.json` and
 * imports the one an operator picked in the setup wizard. One set per kind of
 * organisation (decision D21): primary school, secondary school, MBO, HBO/WO,
 * company and training institute, next to the ADR-111 generated set.
 *
 * Mirrors decidiq's SeedProfileService (openspec/changes/seed-profiles there):
 * the same method names, the same `none` answer, the same file-read id
 * resolution, the same `appId.profile.<id>` config id. The descriptor contract
 * is written down in openspec/changes/archive/2026-09-28-segment-wizard-choice/contract.md and
 * enforced by tests/Unit/Settings/ExampleSetDescriptorContractTest.php.
 *
 * 🔴 A PROFILE NEVER DECLARES `components.registers`, AND THAT IS LOAD-BEARING.
 * `ImportHandler::importRegister()` calls `setApplication($appId)`
 * unconditionally when it updates an existing register, so a descriptor that
 * declared `learniq` would re-point the register at this service's config id
 * and hydrate over its `authorization` baseline. Every object carries
 * `@self.configuration/register/schema` instead, which
 * `ImportHandler::importSeedDataObjects()` resolves per object.
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\SeedProfileServiceInterface;
use OCP\ICache;
use OCP\ICacheFactory;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Lists the example sets this app ships and imports the one an operator picked.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class SeedProfileService implements SeedProfileServiceInterface {
	/**
	 * App-relative directory holding the example-set descriptors.
	 *
	 * 🔴 A SUBDIRECTORY ON PURPOSE. OpenRegister's `RegisterDescriptorService`
	 * scans `lib/Settings/*.json` NON-recursively and indexes what it finds by
	 * the register slug the file declares, so a profile next to
	 * learniq_register.json would collide with it.
	 *
	 * @var string
	 */
	private const PROFILE_DIR = '/lib/Settings/profiles';

	/**
	 * Seconds a descriptor's card stays in the local cache.
	 *
	 * The key carries the file's size and modification time, so a changed
	 * descriptor is read again at once; the TTL only bounds stale entries.
	 *
	 * @var int
	 */
	private const META_TTL = 86400;

	/**
	 * The local cache for descriptor cards, or null when none is wired.
	 *
	 * @var ICache|null
	 */
	private readonly ?ICache $metaCache;

	/**
	 * Constructor.
	 *
	 * @param ExampleSetSources     $sources     The app manager, the generated set and the loaded sets record.
	 * @param ExampleSetPreparation $preparation The shared code filter, dates, organisation stamp and portal provisioner.
	 * @param ContainerInterface    $container   Resolves OpenRegister's importer.
	 * @param LoggerInterface       $logger      Records what was imported or skipped.
	 * @param ICacheFactory|null    $cacheFactory Holds each descriptor's card, so listing the sets does not decode them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	public function __construct(
		private readonly ExampleSetSources $sources,
		private readonly ExampleSetPreparation $preparation,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		?ICacheFactory $cacheFactory=null,
	) {
		$this->metaCache = $cacheFactory?->createLocal(AppIdentity::APP_ID . '-seed-profile-cards');
	}//end __construct()

	/**
	 * Every example set this app ships, in the order the wizard offers them.
	 *
	 * Read from disk rather than from a list in code: the descriptors ARE the
	 * source of truth, so a set that ships without being listed is impossible
	 * by construction. The generated set comes last.
	 *
	 * @return array<int, array{id: string, label: string, description: string, objectCount: int, icon: string}> The sets.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	public function listProfiles(): array {
		return array_merge((new SeedProfileCards())->cardsOf(profiles: $this->shippedProfiles()), $this->generatedChoices());
	}//end listProfiles()

	/**
	 * The profile block of every shipped descriptor that has one, in wizard order.
	 *
	 * @return array<int, array{id: string, segment: string, label: string, description: string, order: int, objectCount: int, icon: string}>
	 */
	private function shippedProfiles(): array {
		$profiles = [];
		foreach ($this->descriptorFiles() as $file) {
			$meta = $this->readProfileMeta(path: $file);
			if ($meta !== null) {
				$profiles[] = $meta;
			}
		}

		usort($profiles, static fn (array $a, array $b): int => ($a['order'] <=> $b['order']));

		return $profiles;
	}//end shippedProfiles()

	/**
	 * The generated set's card, when the demo data offers it.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function generatedChoices(): array {
		$generated = [];
		foreach ($this->sources->demoData->listChoices() as $choice) {
			if (($choice['id'] ?? null) === self::GENERATED_PROFILE) {
				$generated[] = $choice;
			}
		}

		return $generated;
	}//end generatedChoices()

	/**
	 * Every answer the wizard may offer, declining included.
	 *
	 * 🔴 SEPARATE FROM `listProfiles()` ON PURPOSE. `none` is an ANSWER, not a
	 * set: `isKnown()` must keep saying no to it, or `install()` would be asked
	 * to import a descriptor that does not exist.
	 *
	 * @return array<int, array{id: string, label: string, description: string, objectCount: int, icon: string}> The answers.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	public function listChoices(): array {
		$choices = [
			[
				'id'          => self::NONE_PROFILE,
				'label'       => 'None, I will set this up myself',
				'description' => 'Nothing is imported. You start with an empty app and add your own data.',
				'objectCount' => 0,
				'icon'        => 'CloseCircleOutline',
			],
		];

		return array_merge($choices, $this->listProfiles());
	}//end listChoices()

	/**
	 * Whether an id names a set this app can actually import.
	 *
	 * @param string $profileId The id to test.
	 *
	 * @return bool True when the id is importable.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-loading-a-set-imports-exactly-its-descriptor
	 */
	public function isKnown(string $profileId): bool {
		if ($profileId === self::GENERATED_PROFILE) {
			return $this->sources->demoData->isAvailable();
		}

		return $this->pathFor(profileId: $profileId) !== null;
	}//end isKnown()

	/**
	 * Import one example set.
	 *
	 * 🔴 THROWS RATHER THAN RETURNING A QUIET FAILURE. An operator just asked for
	 * this, so "nothing happened" must not be presentable as success.
	 *
	 * Safe to run more than once: every object carries a fixed uuid, and
	 * OpenRegister's seed import matches an existing object by it before it
	 * creates one, so a repeat adds nothing.
	 *
	 * @param string $profileId The set to import.
	 *
	 * @return array{
	 *     objects: int,
	 *     skipped: int,
	 *     profile: string,
	 *     portal?: array{status: string, slug?: string, theme?: string},
	 *     files?: array{added: int, kept: int, missing: int, failed: int}
	 * } What was imported.
	 *
	 * @throws RuntimeException When the id is unknown, OpenRegister is absent, no default
	 *                          organisation resolves, or a row could not be given it.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-loading-a-set-imports-exactly-its-descriptor
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-load-moves-every-date-to-the-week-it-runs-in
	 * @spec openspec/specs/example-sets/spec.md#requirement-example-set-rows-carry-the-instances-organisation
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	public function install(string $profileId): array {
		if ($profileId === self::GENERATED_PROFILE) {
			$imported = $this->sources->demoData->install();
			$this->sources->loadedSets->recordFromChoices(setId: $profileId, choices: $this->sources->demoData->listChoices());
			return [
				'objects' => (int)($imported['objects'] ?? 0),
				'skipped' => (int)($imported['skipped'] ?? 0),
				'profile' => $profileId,
			];
		}

		$data    = $this->descriptorFor(profileId: $profileId);
		$objects = count($this->objectsOf(data: $data));

		// Resolved before anything is written, so a load never leaves rows without one.
		$importer     = $this->configurationService();
		$organisation = $this->preparation->organisation->resolve();

		// Every date moves to the week of this load (demo-dates-follow-the-load-week);
		// what exists from a load in another week moves first, because the seed
		// import skips an object that exists. A load in the same week moves nothing.
		$dated = $this->preparation->dates->prepare(setId: $profileId, data: $data, objects: $this->objectsOf(data: $data));

		$data = $dated['data'];

		// A second set that ships a regulation code the first one already
		// created leaves its own row out, so the code stays one row (VCA and
		// NIS2 in the company and training sets).
		$result = $importer->importFromApp(
			appId: $this->importAppId(profileId: $profileId),
			data: $this->preparation->sharedCodes->withoutCodesHeldElsewhere(data: (new ExampleSetFileList(data: $data))->descriptor()),
			version: $this->sources->appManager->getAppVersion(AppIdentity::APP_ID),
			force: true
		);

		// The seed import writes rows without an organisation; each gets the
		// instance's, which also fixes rows an earlier load left without one.
		$this->preparation->organisation->stamp(objects: $this->objectsOf(data: $data), organisation: $organisation);

		// The papers the set declares get their file (a report card's PDF, the
		// school guide); a row that holds one keeps it, so a reload adds nothing.
		$files = $this->sources->files->attach(declarations: (new ExampleSetFileList(data: $data))->declared());

		$this->sources->loadedSets->recordFromChoices(setId: $profileId, choices: [$data['x-openregister']['profile']]);

		// The school's portal, themed with the matching thematiq example set.
		// A no-op without portaliq, and it never throws, so the set itself
		// stays imported whatever the portal answers.
		$portal = $this->preparation->examplePortals->provision(profileId: $profileId, days: $dated['offset'], previous: $dated['previous']);

		$this->logger->info(
			'[SeedProfileService] imported example set "' . $profileId . '": ' . $objects . ' object(s).',
			['app' => AppIdentity::APP_ID]
		);

		return [
			'objects' => $objects,
			'skipped' => $this->sources->demoData->skippedIn(result: (array)$result),
			'profile' => $profileId,
			'portal'  => $portal,
			'files'   => $files,
		];
	}//end install()

	/**
	 * The app id an example set is imported under, which is also the id its
	 * import jobs are recorded under.
	 *
	 * @param string $profileId The set.
	 *
	 * @return string `learniq.profile.<id>`, or `learniq.demo` for the generated set.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-removes-a-loaded-example-set-through-openregisters-import-jobs
	 */
	public function importAppId(string $profileId): string {
		if ($profileId === self::GENERATED_PROFILE) {
			return DemoDataService::CONFIG_APP_ID;
		}

		return AppIdentity::APP_ID . '.profile.' . $profileId;
	}//end importAppId()

	/**
	 * Soft-delete what the recorded imports of one set created.
	 *
	 * Calls OpenRegister's `ConfigurationService::softDeleteAppImports()`
	 * (openregister PR 4080), which removes every object the set's recorded
	 * import jobs created, as a system operation, and leaves the objects those
	 * jobs only updated. Removal is a soft delete: the trash can restore it.
	 *
	 * 🔴 DUCK-TYPED. An OpenRegister from before that PR has no such method;
	 * the answer then says so (`supported: false`) instead of throwing, so the
	 * caller can name the occ command that removes the set by uuid.
	 *
	 * @param string $profileId The set: a shipped set id or the generated set.
	 *
	 * @return array{supported: bool, appId: string, jobs: array<int, string>, softDeleted: int, errors: int, failedJobs: array<int, string>}
	 *
	 * @throws RuntimeException When the id is unknown or OpenRegister is absent.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-removes-a-loaded-example-set-through-openregisters-import-jobs
	 */
	public function remove(string $profileId): array {
		if ($profileId !== self::GENERATED_PROFILE && $this->isKnown(profileId: $profileId) === false) {
			throw new RuntimeException('No example set is called "' . $profileId . '".');
		}

		$appId   = $this->importAppId(profileId: $profileId);
		$service = $this->configurationService();
		$answer  = ['supported' => false, 'appId' => $appId, 'jobs' => [], 'softDeleted' => 0, 'errors' => 0, 'failedJobs' => []];
		if (method_exists($service, 'softDeleteAppImports') === false) {
			return $answer;
		}

		// Each job report and each error carries its `importJobId`
		// (ImportService::softDeleteByImportJobId()).
		$summary = $service->softDeleteAppImports($appId);
		$errors  = (array)($summary['errors'] ?? []);

		$answer['supported']   = true;
		$answer['jobs']        = array_values(array_filter(array_map('strval', array_column((array)($summary['jobs'] ?? []), 'importJobId'))));
		$answer['softDeleted'] = (int)($summary['softDeleted'] ?? 0);
		$answer['errors']      = count($errors);
		$answer['failedJobs']  = array_values(array_unique(array_filter(array_map('strval', array_column($errors, 'importJobId')))));

		$this->sources->loadedSets->forgetIfRemoved(setId: $profileId, answer: $answer);

		$this->logger->info(
			'[SeedProfileService] removed example set "' . $profileId . '": ' . $answer['softDeleted'] . ' object(s) soft-deleted, '
			. $answer['errors'] . ' error(s).',
			['app' => AppIdentity::APP_ID]
		);

		return $answer;
	}//end remove()

	/**
	 * The loaded-set list the wizard builds its per-set removal steps from.
	 *
	 * @return LoadedExampleSets The list.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-removes-a-loaded-example-set-on-the-admin-page
	 */
	public function loadedSets(): LoadedExampleSets {
		return $this->sources->loadedSets;
	}//end loadedSets()

	/**
	 * The fixed uuids of one set, last-loaded first.
	 *
	 * The removal order: a child (an attendance mark) goes before its parent
	 * (the pupil), because the descriptor lists parents first.
	 *
	 * @param string $profileId The set.
	 *
	 * @return array<int, string> The uuids.
	 *
	 * @throws RuntimeException For the generated set (it has no fixed uuids) or an unknown id.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-loaded-set-can-be-removed-exactly
	 */
	public function uuidsFor(string $profileId): array {
		if ($profileId === self::GENERATED_PROFILE) {
			throw new RuntimeException(
				'The generated set has no fixed uuids, so it cannot be removed as a set. Only the curated sets under lib/Settings/profiles can.'
			);
		}

		$uuids = [];
		foreach ($this->objectsOf(data: $this->descriptorFor(profileId: $profileId)) as $object) {
			$uuid = ($object['uuid'] ?? null);
			if (is_string($uuid) === true && $uuid !== '') {
				$uuids[] = $uuid;
			}
		}

		return array_reverse($uuids);
	}//end uuidsFor()

	/**
	 * Every object of a descriptor, in file order.
	 *
	 * @param array<string, mixed> $data The decoded descriptor.
	 *
	 * @return array<int, array<string, mixed>> The objects.
	 */
	private function objectsOf(array $data): array {
		$buckets = ($data['x-openregister']['seedData']['objects'] ?? []);
		if (is_array($buckets) === false) {
			return [];
		}

		$objects = [];
		foreach ($buckets as $forSchema) {
			foreach ((array)$forSchema as $object) {
				if (is_array($object) === true) {
					$objects[] = $object;
				}
			}
		}

		return $objects;
	}//end objectsOf()

	/**
	 * Read one set's descriptor, or throw.
	 *
	 * @param string $profileId The set.
	 *
	 * @return array<string, mixed> The decoded descriptor.
	 *
	 * @throws RuntimeException When no file declares the id or it cannot be read.
	 */
	private function descriptorFor(string $profileId): array {
		$path = $this->pathFor(profileId: $profileId);
		if ($path === null) {
			throw new RuntimeException('No example set is called "' . $profileId . '".');
		}

		$data = $this->decode(path: $path);
		if ($data === null) {
			throw new RuntimeException('The example set could not be read: ' . basename($path));
		}

		return $data;
	}//end descriptorFor()

	/**
	 * Absolute paths of the shipped descriptors, sorted.
	 *
	 * @return array<int, string> The paths.
	 */
	private function descriptorFiles(): array {
		$dir = ($this->sources->appManager->getAppPath(AppIdentity::APP_ID) . self::PROFILE_DIR);
		if (is_dir($dir) === false) {
			return [];
		}

		$files = glob($dir . '/*.json');
		if ($files === false) {
			return [];
		}

		sort($files);

		return $files;
	}//end descriptorFiles()

	/**
	 * The descriptor path for one id, or null when no file declares it.
	 *
	 * 🔴 RESOLVED BY READING THE FILES, NEVER BY CONCATENATING THE ID INTO A
	 * PATH. The id arrives from an HTTP request; building `profiles/$id.json`
	 * from it would make `../../config/config` a readable file name.
	 *
	 * @param string $profileId The id to resolve.
	 *
	 * @return string|null The path, or null.
	 */
	private function pathFor(string $profileId): ?string {
		foreach ($this->descriptorFiles() as $file) {
			$meta = $this->readProfileMeta(path: $file);
			if ($meta !== null && $meta['id'] === $profileId) {
				return $file;
			}
		}

		return null;
	}//end pathFor()

	/**
	 * The `x-openregister.profile` block of one descriptor.
	 *
	 * A malformed or non-profile file is SKIPPED rather than fatal: one bad
	 * file must not make every other example set unreachable.
	 *
	 * @param string $path The descriptor path.
	 *
	 * Answered from the local cache when this exact file (path, size, mtime)
	 * was read before, so listing the sets costs a stat per file.
	 *
	 * @return array{id: string, segment: string, label: string, description: string, order: int, objectCount: int, icon: string}|null The block.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	private function readProfileMeta(string $path): ?array {
		$key    = $this->metaCacheKey(path: $path);
		$cached = ($key !== null) ? $this->metaCache?->get($key) : null;
		if (is_array($cached) === true && array_key_exists('meta', $cached) === true) {
			return $cached['meta'];
		}

		$meta = $this->decodeProfileMeta(path: $path);
		if ($key !== null) {
			$this->metaCache?->set($key, ['meta' => $meta], self::META_TTL);
		}

		return $meta;
	}//end readProfileMeta()

	/**
	 * The cache key of one descriptor's card: its path, size and modification time.
	 *
	 * A descriptor is several megabytes of JSON, and the setup status lists
	 * every set on each page an admin opens; decoding all of them took about
	 * 160 ms per request. Size and mtime in the key mean a replaced file
	 * (an app update) is never answered from an old entry.
	 *
	 * @param string $path The descriptor.
	 *
	 * @return string|null The key, or null when the file cannot be stat'ed or no cache is wired.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	private function metaCacheKey(string $path): ?string {
		if ($this->metaCache === null) {
			return null;
		}

		$stat = @stat($path);
		if ($stat === false) {
			return null;
		}

		return 'card-' . md5($path . '|' . $stat['size'] . '|' . $stat['mtime']);
	}//end metaCacheKey()

	/**
	 * Decode one descriptor and read its `x-openregister.profile` block.
	 *
	 * @param string $path The descriptor.
	 *
	 * @return array<string, mixed>|null The block, or null when unreadable or absent.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
	 */
	private function decodeProfileMeta(string $path): ?array {
		$data = $this->decode(path: $path);
		if ($data === null) {
			$this->logger->warning('[SeedProfileService] unreadable or malformed example set: ' . basename($path));
			return null;
		}

		$meta = (new SeedProfileCards())->metaOf(data: $data);
		if ($meta === null) {
			$this->logger->warning('[SeedProfileService] example set declares no profile block: ' . basename($path));
		}

		return $meta;
	}//end decodeProfileMeta()

	/**
	 * Read and decode one JSON file.
	 *
	 * @param string $path The file.
	 *
	 * @return array<string, mixed>|null The decoded document, or null when unreadable.
	 */
	private function decode(string $path): ?array {
		$raw = file_get_contents($path);
		if ($raw === false) {
			return null;
		}

		$data = json_decode($raw, true);
		if (is_array($data) === false) {
			return null;
		}

		return $data;
	}//end decode()

	/**
	 * OpenRegister's configuration importer.
	 *
	 * 🔴 THE RETURN TYPE IS `object`, NOT THE CLASS, AND THAT IS THE POINT.
	 * Naming a class from an OPTIONAL app in a native return type makes PHP
	 * resolve it whenever this method returns, so on an instance without
	 * OpenRegister the failure is a TypeError about a class nobody mentioned
	 * instead of the RuntimeException below that names the missing app.
	 *
	 * @return object The importer, an OCA\OpenRegister\Service\ConfigurationService.
	 *
	 * @psalm-return \OCA\OpenRegister\Service\ConfigurationService
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 */
	private function configurationService(): object {
		if (in_array('openregister', $this->sources->appManager->getInstalledApps(), true) === false) {
			throw new RuntimeException('Example data needs OpenRegister, which is not installed.');
		}

		return $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
	}//end configurationService()
}//end class
