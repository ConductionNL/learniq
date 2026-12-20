<?php

/**
 * Learniq example-set load command
 *
 * `occ learniq:example-set:load <set>` loads one example set the way the
 * setup wizard does (the objects, then the portal and its site), and then
 * gives the staff the set's portal names a Nextcloud account with that
 * display name. Before this an example set could only be loaded through
 * the wizard, so a scripted spin-up had no way in.
 *
 * @category Command
 * @package  OCA\Learniq\Command
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Command;

use OCA\Learniq\Kernel\Contracts\ExamplePortalAccountGrantsInterface;
use OCA\Learniq\Kernel\Contracts\ExamplePortalProvisionerInterface;
use OCA\Learniq\Kernel\Contracts\SeedProfileServiceInterface;
use OCA\Learniq\Service\ConferenceInvitations;
use OCA\Learniq\Service\ElectiveLessonRows;
use DateTimeImmutable;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * `occ learniq:example-set:load <set> [--no-accounts]`.
 *
 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md
 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
 */
class ExampleSetLoadCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param SeedProfileServiceInterface         $sets    Imports the set and provisions its portal.
	 * @param ExamplePortalProvisionerInterface   $portals Creates or names the set's accounts.
	 * @param ExamplePortalAccountGrantsInterface $grants  Gives the declared learners their portal account.
	 * @param ElectiveLessonRows|null             $lessons Writes the lesson rows of the set's open optional lessons.
	 * @param ConferenceInvitations|null          $invitations Writes the invitation rows of the set's conference rounds.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SeedProfileServiceInterface $sets,
		private readonly ExamplePortalProvisionerInterface $portals,
		private readonly ExamplePortalAccountGrantsInterface $grants,
		private readonly ?ElectiveLessonRows $lessons=null,
		private readonly ?ConferenceInvitations $invitations=null,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description, argument and option.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-an-example-set-loads-from-occ
	 */
	protected function configure(): void {
		$this->setName(name: 'learniq:example-set:load')
			->setDescription(description: 'Load an example set with its portal and site; safe to run again, a second run adds nothing')
			->addArgument(name: 'set', mode: InputArgument::REQUIRED, description: 'The example set, for example po, vo, mbo or training')
			->addOption(
				name: 'no-accounts',
				mode: InputOption::VALUE_NONE,
				description: 'Do not create or name the Nextcloud accounts of the staff the portal names'
			);
	}//end configure()

	/**
	 * Load the set, its portal and, unless told not to, its accounts.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-an-example-set-loads-from-occ
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$set    = (string)$input->getArgument('set');
		$result = $this->loadSet(set: $set, output: $output);
		if ($result === null) {
			return self::FAILURE;
		}

		$output->writeln('Example set ' . $set . ': ' . (int)$result['objects'] . ' objects in the set, ' . (int)$result['skipped'] . ' skipped.');
		if (isset($result['files']) === true) {
			$output->writeln(self::describeFiles(files: $result['files']));
		}

		$this->syncLessons(output: $output);
		$this->syncInvitations(output: $output);

		$exit = $this->reportPortal(result: $result, output: $output);
		if ($input->getOption('no-accounts') !== true && $this->provision(set: $set, output: $output) === self::FAILURE) {
			$exit = self::FAILURE;
		}

		return $exit;
	}//end execute()

	/**
	 * Install the set; null (after saying why) when it is unknown or did not load.
	 *
	 * @param string          $set    The example set.
	 * @param OutputInterface $output The output.
	 *
	 * @return array<string, mixed>|null The install result.
	 */
	private function loadSet(string $set, OutputInterface $output): ?array {
		if ($this->sets->isKnown(profileId: $set) === false) {
			$output->writeln('<error>Unknown example set "' . $set . '".</error>');
			return null;
		}

		try {
			return $this->sets->install(profileId: $set);
		} catch (Throwable $exception) {
			$output->writeln('<error>Example set "' . $set . '" was not loaded: ' . $exception->getMessage() . '</error>');
			return null;
		}
	}//end loadSet()

	/**
	 * Write the lesson rows of the open optional lessons.
	 *
	 * They follow the lessons as they stand after the load (which moves the
	 * set's dates to this week), so a pupil reads the dates still to come
	 * with their places.
	 *
	 * @param OutputInterface $output The output.
	 *
	 * @return void
	 */
	private function syncLessons(OutputInterface $output): void {
		if ($this->lessons === null) {
			return;
		}

		try {
			$output->writeln('Optional lesson dates: ' . $this->lessons->syncOpenOffers(now: new DateTimeImmutable()) . ' written or removed.');
		} catch (Throwable $exception) {
			$output->writeln('<comment>Optional lesson dates were not written: ' . $exception->getMessage() . '</comment>');
		}
	}//end syncLessons()

	/**
	 * Write the invitations of the set's conference rounds.
	 *
	 * The load writes the rounds without the create events that write them
	 * otherwise, so a guardian's task and a pupil's mentor message would be
	 * missing.
	 *
	 * @param OutputInterface $output The output.
	 *
	 * @return void
	 */
	private function syncInvitations(OutputInterface $output): void {
		if ($this->invitations === null) {
			return;
		}

		try {
			$output->writeln('Conference invitations: ' . $this->invitations->syncAllRounds() . ' written.');
		} catch (Throwable $exception) {
			$output->writeln('<comment>Conference invitations were not written: ' . $exception->getMessage() . '</comment>');
		}
	}//end syncInvitations()

	/**
	 * Describe the portal step; a status the portal command does not know fails the load.
	 *
	 * @param array<string, mixed> $result The install result.
	 * @param OutputInterface      $output The output.
	 *
	 * @return int The exit code.
	 */
	private function reportPortal(array $result, OutputInterface $output): int {
		if (isset($result['portal']) === false) {
			return self::SUCCESS;
		}

		$output->writeln($this->portals->describe(result: $result['portal']));
		$known = array_merge(ExampleSetPortalCommand::SUCCESS_STATUSES, ['unmapped', 'portaliq-absent']);

		if (in_array($result['portal']['status'], $known, true) === true) {
			return self::SUCCESS;
		}

		return self::FAILURE;
	}//end reportPortal()

	/**
	 * Provision the staff accounts and then the learners' portal accounts.
	 *
	 * @param string          $set    The example set.
	 * @param OutputInterface $output The output.
	 *
	 * @return int The exit code: failure when an account failed.
	 */
	private function provision(string $set, OutputInterface $output): int {
		$accounts = $this->portals->provisionAccounts(profileId: $set);
		$output->writeln(
			'Accounts: ' . $accounts['created'] . ' created, ' . $accounts['named'] . ' named, '
			. $accounts['kept'] . ' kept, ' . $accounts['failed'] . ' failed.'
		);

		// The learners' portal accounts, after their Nextcloud accounts exist (example-portal-install-steps).
		$output->writeln(self::describeGrants(grants: $this->grants->grant(profileId: $set)));

		if ($accounts['failed'] > 0) {
			return self::FAILURE;
		}

		return self::SUCCESS;
	}//end provision()

	/**
	 * One line that says what the file step did.
	 *
	 * @param array{added: int, kept: int, missing: int, failed: int} $files The counts.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-sets-papers-carry-a-readable-file
	 */
	public static function describeFiles(array $files): string {
		$line = 'Files: ' . $files['added'] . ' added, ' . $files['kept'] . ' kept.';
		if ($files['missing'] > 0) {
			$line .= ' ' . $files['missing'] . ' wait for a row the set did not load.';
		}

		if ($files['failed'] > 0) {
			$line .= ' ' . $files['failed'] . ' could not be kept: load the set again.';
		}

		return $line;
	}//end describeFiles()

	/**
	 * One line that says what the portal-account step did.
	 *
	 * @param array{status: string, granted: int, kept: int, waiting: int, failed: int, reasons: array<int, string>} $grants The answer.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-loading-a-set-gives-its-declared-learners-a-portal-account
	 */
	public static function describeGrants(array $grants): string {
		if ($grants['status'] === 'portaliq-absent') {
			return 'Portal accounts: skipped, portaliq is not installed.';
		}

		if ($grants['status'] === 'portaliq-too-old') {
			return 'Portal accounts: portaliq is too old to give a Nextcloud user a portal account; update portaliq and load the set again.';
		}

		if ($grants['status'] !== 'done') {
			return 'Portal accounts: none to give.';
		}

		$line = 'Portal accounts: ' . $grants['granted'] . ' given, ' . $grants['kept'] . ' kept, ' . $grants['failed'] . ' failed.';
		if ($grants['waiting'] > 0) {
			$line .= ' ' . $grants['waiting'] . ' wait for the portal\'s organisation: set it, then load the set again.';
		}

		if ($grants['reasons'] !== []) {
			$line .= ' Refused: ' . implode(', ', $grants['reasons']) . '.';
		}

		return $line;
	}//end describeGrants()
}//end class
