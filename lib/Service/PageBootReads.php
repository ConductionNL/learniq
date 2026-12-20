<?php

/**
 * Learniq page boot reads.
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
 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\Learniq\Controller\SetupController;
use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Kernel\Contracts\PageBootReadsInterface;
use OCP\AppFramework\Http;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The reads the app shell makes on every page, answered with the page instead.
 *
 * The nextcloud-vue shell asks `GET /api/setup/status` and the two walkthrough
 * preferences right after the scripts run, in one burst with the page's own
 * reads. Carried as initial state (`setup_status`, `walkthrough_preferences`)
 * those three requests are not made: the shell reads them from the page.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
 */
final class PageBootReads implements PageBootReadsInterface {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the setup controller lazily: it reaches OpenRegister.
	 * @param IConfig            $config    Holds the per-user preferences.
	 * @param IGroupManager      $groups    Tells an administrator apart.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IConfig $config,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The setup status document, for an administrator; null for anyone else.
	 *
	 * The endpoint is an admin setting (`AuthorizedAdminSetting`), which a
	 * delegated group may also read; only a Nextcloud administrator is decided
	 * here, so for everyone else the page carries nothing and the shell asks
	 * the endpoint as before. The answer is the endpoint's own method, so the
	 * two cannot drift. A failure (no OpenRegister, a broken descriptor) also
	 * carries nothing.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array<string, mixed>|null The document, or null.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
	 */
	#[\Override]
	public function setupStatus(IUser $user): ?array {
		if ($this->groups->isAdmin($user->getUID()) === false) {
			return null;
		}

		try {
			$response = $this->container->get(SetupController::class)->status();
		} catch (Throwable) {
			return null;
		}

		$data = $response->getData();
		if ($response->getStatus() !== Http::STATUS_OK || is_array($data) === false) {
			return null;
		}

		return $data;
	}//end setupStatus()

	/**
	 * The last-seen walkthrough version and its saved progress, as the preferences endpoint stores them.
	 *
	 * The endpoint keeps `pref_<key>` in the user's learniq config, with the
	 * key lower-cased and stripped to `a-z0-9-`; the progress key is the
	 * walkthrough key with `-progress`, as nextcloud-vue asks for it.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array{seen: string|null, progress: string|null} Each stored value, or null when unset.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
	 */
	#[\Override]
	public function walkthroughPreferences(IUser $user): array {
		return [
			'seen'     => $this->preference(user: $user, key: self::WALKTHROUGH_KEY),
			'progress' => $this->preference(user: $user, key: self::WALKTHROUGH_KEY . '-progress'),
		];
	}//end walkthroughPreferences()

	/**
	 * Every stored preference of the user, `{values: {<stored key>: <value>}}`.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array{values: object}
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-page-carries-the-reader-s-stored-preferences
	 */
	#[\Override]
	public function userPreferences(IUser $user): array {
		$values = [];
		foreach ($this->config->getUserKeys($user->getUID(), AppIdentity::APP_ID) as $stored) {
			$value = $this->config->getUserValue($user->getUID(), AppIdentity::APP_ID, $stored, '');
			if (str_starts_with($stored, 'pref_') === true && $value !== '') {
				$values[substr($stored, 5)] = $value;
			}
		}

		return ['values' => (object) $values];
	}//end userPreferences()

	/**
	 * One stored preference, or null when unset.
	 *
	 * @param IUser  $user The signed-in user.
	 * @param string $key  The preference key as the shell names it.
	 *
	 * @return string|null The stored value.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
	 */
	private function preference(IUser $user, string $key): ?string {
		$safeKey = substr((string) preg_replace('/[^a-z0-9-]/', '', strtolower($key)), 0, 64);
		$value   = $this->config->getUserValue($user->getUID(), AppIdentity::APP_ID, 'pref_' . $safeKey, '');
		if ($value === '') {
			return null;
		}

		return $value;
	}//end preference()
}//end class
