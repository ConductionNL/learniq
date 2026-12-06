<?php

/**
 * Learniq occ command: give a user a new timetable calendar feed address.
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
 * @spec openspec/specs/timetable-calendar-feed/spec.md#requirement-an-administrator-gives-a-user-a-feed-address-from-the-command-line
 */

declare(strict_types=1);

namespace OCA\Learniq\Command;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\TimetableFeedTokenServiceInterface;
use OCP\IURLGenerator;
use OCP\IUserManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ learniq:timetable:feed-address <uid> [--base-url=URL]`.
 *
 * Does for an administrator what the user's own "make a calendar address" button does
 * (POST /api/timetable/feed): issues a new token, which replaces any earlier one, and
 * prints the feed address on one line, so a script can hand it straight to
 * `occ dav:create-subscription`.
 *
 * @spec openspec/specs/timetable-calendar-feed/spec.md#requirement-an-administrator-gives-a-user-a-feed-address-from-the-command-line
 */
class TimetableFeedAddressCommand extends Command {

	/**
	 * The route of the feed a calendar app fetches.
	 */
	private const FEED_ROUTE = AppIdentity::APP_ID . '.timetableFeed.feed';

	/**
	 * Constructor.
	 *
	 * @param TimetableFeedTokenServiceInterface $tokens Feed tokens.
	 * @param IURLGenerator                      $urls   Builds the feed address.
	 * @param IUserManager                       $users  Checks the user exists.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TimetableFeedTokenServiceInterface $tokens,
		private readonly IURLGenerator $urls,
		private readonly IUserManager $users,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description and arguments.
	 *
	 * @return void
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'learniq:timetable:feed-address')
			->setDescription(description: 'Give a user a new timetable calendar feed address (any earlier one stops working) and print it')
			->addArgument(name: 'uid', mode: InputArgument::REQUIRED, description: 'The user whose timetable the feed carries')
			->addOption(
				name: 'base-url',
				mode: InputOption::VALUE_REQUIRED,
				description: 'Build the address on this base (e.g. the host Nextcloud reaches itself on) instead of overwrite.cli.url'
			)
			->addOption(name: 'webcal', mode: InputOption::VALUE_NONE, description: 'Print the webcal:// form instead of http(s)://');
	}//end configure()

	/**
	 * Issue the token and print the address.
	 *
	 * @param InputInterface  $input  The input.
	 * @param OutputInterface $output The output.
	 *
	 * @return int
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$uid = (string)$input->getArgument('uid');
		if ($this->users->userExists($uid) === false) {
			$output->writeln('<error>No such user: ' . $uid . '</error>');
			return self::FAILURE;
		}

		$token = $this->tokens->issue(uid: $uid);
		$url   = $this->address(token: $token, baseUrl: (string)($input->getOption('base-url') ?? ''));
		if ($input->getOption('webcal') === true) {
			$url = (string)preg_replace('#^https?://#', 'webcal://', $url);
		}

		$output->writeln($url);
		return self::SUCCESS;
	}//end execute()

	/**
	 * The feed address for a token, on the given base or the instance's own.
	 *
	 * @param string $token   The token.
	 * @param string $baseUrl A base url, or '' for the instance's.
	 *
	 * @return string
	 */
	private function address(string $token, string $baseUrl): string {
		if ($baseUrl === '') {
			return $this->urls->linkToRouteAbsolute(self::FEED_ROUTE, ['token' => $token]);
		}

		return rtrim($baseUrl, '/') . $this->urls->linkToRoute(self::FEED_ROUTE, ['token' => $token]);
	}//end address()
}//end class
