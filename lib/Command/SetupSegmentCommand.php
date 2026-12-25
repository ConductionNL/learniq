<?php

/**
 * Learniq occ command: answer the setup wizard's "what kind of organisation" step.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-chooses-the-kind-of-organisation-from-the-command-line
 */

declare(strict_types=1);

namespace OCA\Learniq\Command;

use OCA\Learniq\Kernel\Contracts\SegmentServiceInterface;
use OCP\IGroupManager;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ learniq:setup --segment <code> [--by <uid>]`.
 *
 * Does from the command line what the wizard's segment step does
 * (POST /api/setup/config {"segment": ...}): validates the code and writes
 * `LearniqSettings.segment` with `setBy` and `setAt` through SegmentService, the
 * same call the endpoint makes. A script without a web server (an image seed)
 * can therefore choose the segment with occ only. The segment is an
 * OpenRegister object, not an app config key, so `occ config:app:set` cannot do
 * this.
 *
 * 🔴 `setBy` MUST NAME A REAL USER. A segment counts as chosen
 * (`runtime.workspace.chosenSegment`) only when its `setBy` is an existing
 * Nextcloud user. Without `--by` the command stamps the first member of the
 * `admin` group, the person the wizard would have stamped.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-chooses-the-kind-of-organisation-from-the-command-line
 */
class SetupSegmentCommand extends Command {

	/**
	 * The group whose first member stands in for the admin who chose.
	 */
	private const ADMIN_GROUP = 'admin';

	/**
	 * Constructor.
	 *
	 * @param SegmentServiceInterface $segments Stores the segment.
	 * @param IUserManager            $users    Checks `--by` exists.
	 * @param IGroupManager           $groups   Finds the default admin.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SegmentServiceInterface $segments,
		private readonly IUserManager $users,
		private readonly IGroupManager $groups,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description and options.
	 *
	 * @return void
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'learniq:setup')
			->setDescription(description: 'Answer the setup wizard from the command line: choose what kind of organisation this is')
			->addOption(
				name: 'segment',
				mode: InputOption::VALUE_REQUIRED,
				description: 'One of ' . implode(', ', SegmentServiceInterface::SEGMENTS)
			)
			->addOption(
				name: 'by',
				mode: InputOption::VALUE_REQUIRED,
				description: 'The user recorded as having chosen (default: the first member of the admin group)'
			);
	}//end configure()

	/**
	 * Validate and store the segment.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-administrator-chooses-the-kind-of-organisation-from-the-command-line
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$code = (string)($input->getOption('segment') ?? '');
		if (in_array($code, SegmentServiceInterface::SEGMENTS, true) === false) {
			$output->writeln(
				'<error>Give --segment as one of: ' . implode(', ', SegmentServiceInterface::SEGMENTS) . '</error>'
			);
			return self::INVALID;
		}

		$actor = $input->getOption('by');
		if ($actor !== null) {
			$actor = (string)$actor;
			if ($this->users->userExists($actor) === false) {
				$output->writeln('<error>No such user: ' . $actor . '</error>');
				return self::FAILURE;
			}
		}

		if ($actor === null) {
			$actor = $this->firstAdmin();
		}

		$this->segments->setSegment(segment: $code, actor: $actor);

		if ($actor === null) {
			$output->writeln('Segment: ' . $code . ' (no admin user found, so it is stored but not counted as chosen)');
			return self::SUCCESS;
		}

		$output->writeln('Segment: ' . $code . ', chosen by ' . $actor);
		return self::SUCCESS;
	}//end execute()

	/**
	 * The alphabetically first member of the admin group, or null.
	 *
	 * @return string|null
	 */
	private function firstAdmin(): ?string {
		$group = $this->groups->get(self::ADMIN_GROUP);
		if ($group === null) {
			return null;
		}

		$uids = [];
		foreach ($group->getUsers() as $user) {
			$uids[] = $user->getUID();
		}

		if ($uids === []) {
			return null;
		}

		sort($uids);
		return $uids[0];
	}//end firstAdmin()
}//end class
