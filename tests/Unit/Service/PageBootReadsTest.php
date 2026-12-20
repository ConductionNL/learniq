<?php

/**
 * Tests for the page boot reads.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Controller\SetupController;
use OCA\Learniq\Kernel\Contracts\PageBootReadsInterface;
use OCA\Learniq\Service\PageBootReads;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The setup status for an administrator, the walkthrough preferences as the preferences endpoint stores them.
 *
 * @spec openspec/specs/first-time-setup/spec.md#requirement-setup-status-reports-every-manifest-step
 */
class PageBootReadsTest extends TestCase {

	/**
	 * A user double.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn($uid);

		return $user;
	}//end user()

	/**
	 * The service over a container that hands out the given setup controller (or throws).
	 *
	 * @param SetupController|null $setup  The setup controller, or null for a container that throws.
	 * @param bool                 $admin  Whether the user is an administrator.
	 * @param array<string,string> $stored The user's learniq config values.
	 *
	 * @return PageBootReads
	 */
	private function boot(?SetupController $setup, bool $admin, array $stored = []): PageBootReads {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		if ($setup === null) {
			$container->method('get')->willThrowException(new RuntimeException('OpenRegister is not installed'));
		} else {
			$container->method('get')->with(SetupController::class)->willReturn($setup);
		}

		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserValue')->willReturnCallback(
			static function (string $uid, string $app, string $key, mixed $default) use ($stored): string {
				if ($app !== 'learniq') {
					return $default;
				}

				return ($stored[$key] ?? $default);
			}
		);
		$config->method('getUserKeys')->willReturn(array_keys($stored));
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return new PageBootReads(container: $container, config: $config, groups: $groups);
	}//end boot()

	/**
	 * A setup controller double whose status answers the given response.
	 *
	 * @param JSONResponse $response The answer.
	 *
	 * @return SetupController
	 */
	private function setupReturning(JSONResponse $response): SetupController {
		$setup = $this->createMock(originalClassName: SetupController::class);
		$setup->method('status')->willReturn($response);

		return $setup;
	}//end setupReturning()

	/**
	 * An administrator's page carries the endpoint's own document.
	 *
	 * @return void
	 */
	public function testAnAdministratorGetsTheEndpointsDocument(): void {
		$document = ['version' => 3, 'completed' => true, 'steps' => ['welcome' => ['done' => true]]];
		$boot     = $this->boot(setup: $this->setupReturning(response: new JSONResponse(data: $document)), admin: true);

		self::assertSame(expected: $document, actual: $boot->setupStatus(user: $this->user(uid: 'admin')));
	}//end testAnAdministratorGetsTheEndpointsDocument()

	/**
	 * Anyone else, a refusal, an odd answer or a failing container carries nothing.
	 *
	 * @return void
	 */
	public function testNothingIsCarriedWhenTheStatusCannotBeRead(): void {
		$setup = $this->createMock(originalClassName: SetupController::class);
		$setup->expects(self::never())->method('status');
		self::assertNull(actual: $this->boot(setup: $setup, admin: false)->setupStatus(user: $this->user(uid: 'learner-1')));

		$refused = new JSONResponse(data: ['message' => 'no'], statusCode: Http::STATUS_FORBIDDEN);
		self::assertNull(actual: $this->boot(setup: $this->setupReturning(response: $refused), admin: true)->setupStatus(user: $this->user(uid: 'admin')));

		$odd = new JSONResponse(data: 'text');
		self::assertNull(actual: $this->boot(setup: $this->setupReturning(response: $odd), admin: true)->setupStatus(user: $this->user(uid: 'admin')));

		self::assertNull(actual: $this->boot(setup: null, admin: true)->setupStatus(user: $this->user(uid: 'admin')));
	}//end testNothingIsCarriedWhenTheStatusCannotBeRead()

	/**
	 * The walkthrough preferences are read where the preferences endpoint keeps them: `pref_` plus the key stripped to a-z0-9-.
	 *
	 * @return void
	 */
	public function testTheWalkthroughPreferencesAreReadWhereTheEndpointKeepsThem(): void {
		$stored = [
			'pref_walkthroughcompletedversion'          => '0.3.35',
			'pref_walkthroughcompletedversion-progress' => '{"step":2}',
		];
		$boot   = $this->boot(setup: null, admin: false, stored: $stored);

		self::assertSame(
			expected: ['seen' => '0.3.35', 'progress' => '{"step":2}'],
			actual: $boot->walkthroughPreferences(user: $this->user(uid: 'learner-1'))
		);
		self::assertSame(
			expected: ['seen' => null, 'progress' => null],
			actual: $this->boot(setup: null, admin: false)->walkthroughPreferences(user: $this->user(uid: 'learner-2'))
		);
	}//end testTheWalkthroughPreferencesAreReadWhereTheEndpointKeepsThem()

	/**
	 * The walkthrough key is the one the manifest declares, so the page carries the preference the shell would ask for.
	 *
	 * @return void
	 */
	public function testTheWalkthroughKeyIsTheManifests(): void {
		$manifest = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/src/manifest.json'), true);

		self::assertSame(expected: $manifest['walkthrough']['completionConfigKey'], actual: PageBootReadsInterface::WALKTHROUGH_KEY);
	}//end testTheWalkthroughKeyIsTheManifests()

	/**
	 * Every non-empty `pref_` value travels under its stored key; nothing stored is still an object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#requirement-the-page-carries-the-reader-s-stored-preferences
	 */
	public function testUserPreferencesCarryEveryStoredPreference(): void {
		$stored = [
			'pref_cnsavedviewmenu' => '[{"id":"a"}]',
			'pref_columnscourses'  => '["name"]',
			'pref_emptyone'        => '',
			'unrelated'            => 'x',
		];

		$expected = ['values' => (object) ['cnsavedviewmenu' => '[{"id":"a"}]', 'columnscourses' => '["name"]']];
		$carried  = $this->boot(setup: null, admin: false, stored: $stored)->userPreferences(user: $this->user(uid: 'jan'));
		self::assertEquals(expected: $expected, actual: $carried);
		$empty = $this->boot(setup: null, admin: false)->userPreferences(user: $this->user(uid: 'jan'));
		self::assertSame(expected: '{}', actual: json_encode(value: $empty['values']));
	}//end testUserPreferencesCarryEveryStoredPreference()
}//end class
