<?php

/**
 * Learniq ExamplePortalProvisioner unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ExampleAccountProvisioner;
use OCA\Learniq\Portal\ExamplePortalContent;
use OCA\Learniq\Portal\ExamplePortalDeclarations;
use OCA\Learniq\Portal\ExamplePortalProvisioner;
use OCA\Learniq\Portal\ExampleThemeResolver;
use OCA\Learniq\Service\ExampleSetOrganisation;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Writing an example set's portal and site, once, over an in-memory OpenRegister.
 */
class ExamplePortalProvisionerTest extends TestCase {

	/**
	 * The stored portaliq objects, per schema.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $store = [];

	/**
	 * Every write, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $writes = [];

	/**
	 * A thematiq app folder, when the test gives thematiq one.
	 *
	 * @var string|null
	 */
	private ?string $thematiq = null;

	/**
	 * The slug the instance's default organisation answers with.
	 *
	 * @var string
	 */
	private string $defaultOrganisation = 'default-organisation';

	/**
	 * Remove the thematiq folder a test made.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->thematiq !== null) {
			@unlink($this->thematiq . '/css/tokens/wilgenboom.css');
			@rmdir($this->thematiq . '/css/tokens');
			@rmdir($this->thematiq . '/css');
			@unlink($this->thematiq . '/token-sets.json');
			@rmdir($this->thematiq);
		}
	}//end tearDown()

	/**
	 * Build the real provisioner, with the real declarations and theme resolver, over an in-memory OpenRegister.
	 *
	 * @param bool                 $portaliq Whether portaliq is installed.
	 * @param LoggerInterface|null $logger   A logger double.
	 * @param ObjectService|null   $objects  An OpenRegister double, to override the in-memory one.
	 *
	 * @return ExamplePortalProvisioner
	 */
	private function provisioner(bool $portaliq = true, ?LoggerInterface $logger = null, ?ObjectService $objects = null): ExamplePortalProvisioner {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			fn (string $app): bool => (($app === 'portaliq' && $portaliq === true) || ($app === 'thematiq' && $this->thematiq !== null))
		);
		$appManager->method('getAppPath')->willReturnCallback(fn (): string => (string)$this->thematiq);

		if ($objects === null) {
			$objects = $this->createMock(ObjectService::class);
			$objects->method('findAll')->willReturnCallback(
				function (array $config, bool $_rbac, bool $_multitenancy): array {
					self::assertSame('portaliq', $config['filters']['register']);
					self::assertFalse($_rbac);
					self::assertFalse($_multitenancy);
					return ($this->store[$config['filters']['schema']] ?? []);
				}
			);
			$objects->method('saveObject')->willReturnCallback(
				function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
					$extend = $options->extend ?? [];
					$register = $options->target->register;
					$schema = $options->target->schema;
					$uuid = $options->uuid;
					$this->writes[] = compact('object', 'register', 'schema', 'uuid', '_rbac', '_multitenancy');
					$id = ($uuid ?? ($schema . '-' . count($this->writes)));
					$row = $object + ['@self' => ['id' => $id]];
					$this->store[$schema] = array_values(array_filter(($this->store[$schema] ?? []), static fn (array $r): bool => ($r['@self']['id'] ?? null) !== $id));
					$this->store[$schema][] = $row;
					$entity = $this->createMock(ObjectEntity::class);
					$entity->method('jsonSerialize')->willReturn($row);
					return $entity;
				}
			);
		}

		$logger = ($logger ?? $this->createMock(LoggerInterface::class));

		$organisation = $this->getMockBuilder(ExampleSetOrganisation::class)->disableOriginalConstructor()->onlyMethods(['slug'])->getMock();
		$organisation->method('slug')->willReturnCallback(fn (): string => $this->defaultOrganisation);

		return new ExamplePortalProvisioner(
			$appManager,
			$logger,
			new ExamplePortalDeclarations(),
			new ExampleThemeResolver($appManager),
			new ExampleAccountProvisioner(
				$this->createMock(IUserManager::class),
				$this->createMock(IGroupManager::class),
				$this->createMock(ISecureRandom::class),
				$logger
			),
			new ExamplePortalContent($objects),
			$organisation
		);
	}//end provisioner()

	/**
	 * The declared rows of one schema for one set.
	 *
	 * @param string $set The example set.
	 * @param string $key The declaration key (menus, pages, news).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function declared(string $set, string $key): array {
		return (array)((new ExamplePortalDeclarations())->forSet(setId: $set)[$key] ?? []);
	}//end declared()

	/**
	 * A thematiq that ships the given token set.
	 *
	 * @param string $setId The token set.
	 *
	 * @return void
	 */
	private function thematiqWith(string $setId): void {
		$this->thematiq = sys_get_temp_dir() . '/lq-thematiq-' . uniqid();
		mkdir($this->thematiq . '/css/tokens', 0777, true);
		file_put_contents($this->thematiq . '/token-sets.json', json_encode([['id' => 'nextcloud'], ['id' => $setId]]));
		file_put_contents($this->thematiq . '/css/tokens/' . $setId . '.css', ':root{}');
	}//end thematiqWith()

	/**
	 * The four designed schools each declare their portal, theme, modes, menus, footer and home page.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-each-example-set-declares-its-portal-site-in-one-file
	 * @spec   openspec/specs/example-sets/spec.md#scenario-the-four-designed-schools-declare-their-sites
	 */
	public function testEveryDesignedSchoolDeclaresItsSite(): void {
		$expected = [
			// `public` first: portaliq serves no site content to a visitor on a portal without it (lane L2, live).
			'po'       => ['wilgenboom', 'wilgenboom', 'example-basisschool', 'Mijn Wilgenboom', ['public', 'digid']],
			'vo'       => ['vaartveld', 'vaartveld', 'example-voortgezet', 'Mijn Zuiddrecht', ['public', 'nextcloud', 'digid']],
			'mbo'      => ['esdoornveen', 'esdoornveen', 'example-college', 'Mijn Esdoornveen', ['public', 'nextcloud', 'eherkenning']],
			'training' => [
				'warmtepompacademie',
				'warmtepompacademie',
				'example-opleider',
				'Mijn academie',
				['public', 'nextcloud', 'email-link', 'eherkenning'],
			],
		];
		self::assertSame(['mbo', 'po', 'training', 'vo'], (new ExamplePortalDeclarations())->declaredSets());
		foreach ($expected as $set => [$slug, $theme, $fallback, $title, $modes]) {
			$declaration = (new ExamplePortalDeclarations())->forSet(setId: $set);
			self::assertNotNull($declaration, $set);
			self::assertSame([$slug, $theme, $fallback, $title], [$declaration['portal']['slug'], $declaration['portal']['theme'], $declaration['portal']['themeFallback'], $declaration['portal']['title']], $set);
			self::assertSame($modes, $declaration['portal']['authentication']['modes'], $set);
			self::assertSame($slug, ExamplePortalProvisioner::PORTALS[$set]['slug'], $set . ': the fallback map agrees');
			self::assertSame($fallback, ExamplePortalProvisioner::PORTALS[$set]['theme'], $set);
			self::assertNotSame('', (string)($declaration['portal']['footer']['colophon'] ?? ''), $set);
			self::assertContains('/', array_column($declaration['pages'], 'route'), $set . ' has a home page');
			self::assertContains(0, array_column($declaration['menus'], 'position'), $set . ' has a header menu');
		}

		self::assertNull((new ExamplePortalDeclarations())->forSet(setId: 'he'));
		self::assertNull((new ExamplePortalDeclarations())->forSet(setId: '../po'));
	}//end testEveryDesignedSchoolDeclaresItsSite()

	/**
	 * Without portaliq nothing is read or written, and the generated set has no portal.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-without-portaliq-loading-a-set-writes-no-portal
	 */
	public function testWithoutPortaliqNothingIsReadOrWritten(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects(self::never())->method('findAll');
		$objects->expects(self::never())->method('saveObject');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('info')->with(self::stringContains('portaliq is not installed'));

		$provisioner = $this->provisioner(portaliq: false, logger: $logger, objects: $objects);

		self::assertSame(['status' => 'portaliq-absent', 'slug' => 'wilgenboom'], $provisioner->provision('po'));
		self::assertSame(['status' => 'unmapped'], $provisioner->provision('demo'));
	}//end testWithoutPortaliqNothingIsReadOrWritten()

	/**
	 * A fresh load writes the portal, every menu, page and news item; a second load writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#scenario-a-second-load-writes-nothing
	 * @spec   openspec/specs/example-sets/spec.md#scenario-a-second-load-writes-nothing
	 * @spec   openspec/specs/example-sets/spec.md#scenario-thematiq-without-the-new-set
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-fresh-example-set-gets-the-home
	 */
	public function testAFreshLoadWritesTheSiteAndASecondLoadWritesNothing(): void {
		$provisioner = $this->provisioner();

		$first = $provisioner->provision('po');
		self::assertSame('created', $first['status']);
		self::assertSame('example-basisschool', $first['theme'], 'without thematiq the fallback theme is written');
		self::assertTrue($first['themeFallback']);
		self::assertSame(['created' => count(self::declared('po', 'menus')), 'kept' => 0], $first['menus']);
		self::assertSame(['created' => count(self::declared('po', 'pages')), 'kept' => 0], $first['pages']);
		self::assertSame(['created' => count(self::declared('po', 'news')), 'kept' => 0], $first['news']);

		$portal = $this->store['portal'][0];
		self::assertSame('Mijn Wilgenboom', $portal['title']);
		self::assertSame('published', $portal['status']);
		self::assertSame(['public', 'digid'], $portal['authentication']['modes']);
		self::assertSame('Contact en schooltijden', $portal['footer']['cta']['label']);
		self::assertSame('page', $portal['breadcrumb'], 'the trail names a page by its own title, as the school boards draw');
		self::assertArrayNotHasKey('themeFallback', $portal);
		self::assertArrayNotHasKey('domains', $portal);
		foreach ($this->store['page'] as $page) {
			self::assertSame('wilgenboom', $page['portal']);
			self::assertSame('published', $page['status']);
		}

		$home = array_values(array_filter($this->store['page'], static fn (array $p): bool => $p['route'] === '/'))[0];
		self::assertSame(['nlBanner', 'hero', 'nlQuickTasks', 'nlNewsList', 'nlSignIn', 'nlEventList', 'nlLinkColumns'], array_column($home['body']['widgets'], 'widgetKey'));
		foreach ($this->store['newsItem'] as $item) {
			self::assertSame('wilgenboom', $item['portal']);
			self::assertSame('published', $item['status']);
		}

		$writes = count($this->writes);
		$second = $provisioner->provision('po');
		self::assertSame('unchanged', $second['status']);
		self::assertSame(0, $second['menus']['created']);
		self::assertSame(0, $second['pages']['created']);
		self::assertSame(0, $second['news']['created']);
		self::assertCount($writes, $this->writes, 'a second load writes nothing');
	}//end testAFreshLoadWritesTheSiteAndASecondLoadWritesNothing()

	/**
	 * When thematiq ships the designed token set, the portal gets it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-a-portal-gets-its-designed-theme-and-falls-back-when-thematiq-lacks-it
	 */
	public function testThePortalGetsTheDesignedThemeWhenThematiqShipsIt(): void {
		$this->thematiqWith(setId: 'wilgenboom');

		$result = $this->provisioner()->provision('po');

		self::assertSame('wilgenboom', $result['theme']);
		self::assertFalse($result['themeFallback']);
		self::assertSame('wilgenboom', $this->store['portal'][0]['theme']);
	}//end testThePortalGetsTheDesignedThemeWhenThematiqShipsIt()

	/**
	 * A thematiq that names a set but ships no token file still gives the fallback.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-a-portal-gets-its-designed-theme-and-falls-back-when-thematiq-lacks-it
	 */
	public function testANamedSetWithoutItsTokenFileGivesTheFallback(): void {
		$this->thematiqWith(setId: 'wilgenboom');
		unlink($this->thematiq . '/css/tokens/wilgenboom.css');

		self::assertSame('example-basisschool', $this->provisioner()->provision('po')['theme']);
	}//end testANamedSetWithoutItsTokenFileGivesTheFallback()

	/**
	 * An existing portal keeps every choice and gets only what is empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#scenario-an-existing-portal-keeps-what-was-chosen
	 * @spec   openspec/specs/example-sets/spec.md#scenario-an-existing-portal-keeps-what-was-chosen
	 * @spec   openspec/specs/example-sets/spec.md#scenario-a-chosen-mode-list-is-kept-and-the-gap-is-named
	 */
	public function testAnExistingPortalKeepsItsChoicesAndGetsWhatIsEmpty(): void {
		$this->store['portal'] = [[
			'slug'           => 'wilgenboom',
			'title'          => 'Ouderportaal De Wilgenboom',
			'status'         => 'published',
			'theme'          => 'rijkshuisstijl',
			'authentication' => ['modes' => ['digid', 'nextcloud']],
			'footer'         => ['description' => '', 'colophon' => 'Gemaakt door de school'],
			'organisation'   => 'default-organisation',
			'@self'          => ['id' => 'portal-wb'],
		]];

		$result = $this->provisioner()->provision('po');

		self::assertSame('filled', $result['status']);
		$portal = $this->store['portal'][0];
		self::assertSame('portal-wb', $this->writes[0]['uuid'], 'the portal is updated in place, never duplicated');
		self::assertSame('Ouderportaal De Wilgenboom', $portal['title']);
		self::assertSame('rijkshuisstijl', $portal['theme']);
		self::assertSame(['digid', 'nextcloud'], $portal['authentication']['modes']);
		// The chosen list is kept; the answer names what the declaration wanted and the portal lacks.
		self::assertSame(['public'], $result['missingModes']);
		self::assertSame('Ouder of verzorger', $portal['authentication']['modeLabels']['digid']['title'], 'a missing setting inside authentication is filled');
		self::assertSame('Gemaakt door de school', $portal['footer']['colophon']);
		self::assertSame('Heeft u een vraag? Loop binnen, bel of mail ons. De deur staat open.', $portal['footer']['description']);
		self::assertSame('default-organisation', $portal['organisation']);
		self::assertSame('page', $portal['breadcrumb'], 'a portal loaded before the key existed gets it on the next load');
	}//end testAnExistingPortalKeepsItsChoicesAndGetsWhatIsEmpty()

	/**
	 * A hand-made portal without a theme gets the example theme and keeps its title,
	 * sign-in modes and organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-an-existing-portal-without-a-theme-gets-the-example-theme
	 */
	public function testAnUnthemedPortalGetsTheThemeAndKeepsItsFields(): void {
		$this->store['portal'] = [[
			'slug'           => 'wilgenboom',
			'title'          => 'Ouderportaal De Wilgenboom',
			'status'         => 'published',
			'theme'          => '',
			'authentication' => ['modes' => ['digid', 'nextcloud']],
			'organisation'   => 'default-organisation',
			'@self'          => ['id' => 'portal-wb'],
		]];

		$result = $this->provisioner()->provision(profileId: 'po');

		self::assertSame(expected: 'filled', actual: $result['status']);
		$portal = $this->store['portal'][0];
		self::assertSame(expected: 'portal-wb', actual: $this->writes[0]['uuid'], message: 'the portal is updated in place, never duplicated');
		self::assertSame(expected: 'example-basisschool', actual: $portal['theme'], message: 'without thematiq the fallback theme is written');
		self::assertSame(expected: 'Ouderportaal De Wilgenboom', actual: $portal['title']);
		self::assertSame(expected: ['digid', 'nextcloud'], actual: $portal['authentication']['modes']);
		self::assertSame(expected: 'default-organisation', actual: $portal['organisation']);
	}//end testAnUnthemedPortalGetsTheThemeAndKeepsItsFields()

	/**
	 * A menu or page an editor already has is never written over.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#scenario-an-edited-page-is-never-written-over
	 * @spec   openspec/specs/example-sets/spec.md#scenario-an-edited-page-is-never-written-over
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-an-edited-home-is-left-alone
	 */
	public function testAnEditedPageOrMenuIsKept(): void {
		$this->store['portal'] = [['slug' => 'wilgenboom', 'title' => 'Mijn Wilgenboom', 'status' => 'published', '@self' => ['id' => 'portal-wb']]];
		$this->store['page']   = [['portal' => 'portal-wb', 'route' => '/', 'title' => 'Onze eigen home', 'body' => ['type' => 'markdown', 'markdown' => 'Hallo'], '@self' => ['id' => 'page-home']]];
		$this->store['menu']   = [['portal' => 'wilgenboom', 'position' => 0, 'title' => 'Hoofdmenu', 'items' => [], '@self' => ['id' => 'menu-0']]];

		$result = $this->provisioner()->provision('po');

		self::assertSame(1, $result['pages']['kept']);
		self::assertSame(1, $result['menus']['kept']);
		foreach ($this->writes as $write) {
			self::assertNotSame('page-home', $write['uuid']);
			self::assertNotSame('menu-0', $write['uuid']);
			if ($write['schema'] === 'page') {
				self::assertNotSame('/', $write['object']['route']);
			}
		}
	}//end testAnEditedPageOrMenuIsKept()

	/**
	 * The old vo portal sits on the slug the mbo set now wants: it is left alone and gets no pages.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#scenario-an-older-sets-portal-under-the-slug-is-left-alone
	 * @spec   openspec/specs/example-sets/spec.md#scenario-an-older-sets-portal-under-the-slug-is-left-alone
	 */
	public function testAnOlderSetsPortalUnderTheSlugIsLeftAlone(): void {
		$this->store['portal'] = [['slug' => 'esdoornveen', 'title' => 'Ouderportaal Esdoornveen', 'theme' => 'example-voortgezet', 'status' => 'published', '@self' => ['id' => 'old-vo']]];

		$result = $this->provisioner()->provision('mbo');

		self::assertSame('kept-legacy', $result['status']);
		self::assertSame([], $this->writes);
	}//end testAnOlderSetsPortalUnderTheSlugIsLeftAlone()

	/**
	 * The vo portal binds the instance's default organisation on its first
	 * load, so the same load can give its pupils their portal account; a
	 * second load writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-portal-may-bind-the-instances-default-organisation
	 * @spec   openspec/specs/example-sets/spec.md#scenario-one-load-binds-the-vo-portal-and-gives-its-pupil-a-portal-account
	 */
	public function testAPortalThatBindsTheDefaultOrganisationGetsItOnce(): void {
		$provisioner = $this->provisioner();

		self::assertSame('created', $provisioner->provision('vo')['status']);
		$portal = $this->store['portal'][0];
		self::assertSame('default-organisation', $portal['organisation']);
		self::assertArrayNotHasKey('bindsDefaultOrganisation', $portal);

		$writes = count($this->writes);
		self::assertSame('unchanged', $provisioner->provision('vo')['status']);
		self::assertCount($writes, $this->writes, 'a second load writes nothing');
	}//end testAPortalThatBindsTheDefaultOrganisationGetsItOnce()

	/**
	 * An unbound vo portal from an earlier load gets the organisation; one an
	 * operator bound keeps it; a set that does not ask stays unbound.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-example-portal-may-bind-the-instances-default-organisation
	 * @spec   openspec/specs/example-sets/spec.md#scenario-an-operators-organisation-is-kept
	 */
	public function testOnlyAnEmptyOrganisationIsFilledAndOnlyWhenAsked(): void {
		$this->store['portal'] = [['slug' => 'vaartveld', 'title' => 'Mijn Zuiddrecht', 'status' => 'published', '@self' => ['id' => 'portal-vv']]];
		$this->provisioner()->provision('vo');
		self::assertSame('default-organisation', $this->store['portal'][0]['organisation']);

		$this->store['portal'][0]['organisation'] = 'zuiddrecht-college';
		$this->provisioner()->provision('vo');
		self::assertSame('zuiddrecht-college', $this->store['portal'][0]['organisation'], 'a chosen organisation is never replaced');

		$this->store = [];
		$this->provisioner()->provision('po');
		self::assertArrayNotHasKey('organisation', $this->store['portal'][0], 'a set that does not ask is left unbound');

		$this->store = [];
		$this->defaultOrganisation = '';
		$this->provisioner()->provision('vo');
		self::assertArrayNotHasKey('organisation', $this->store['portal'][0], 'no resolvable default leaves the portal unbound');
	}//end testOnlyAnEmptyOrganisationIsFilledAndOnlyWhenAsked()

	/**
	 * he and corporate keep the plain themed portal of the earlier change.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-set-whose-school-has-no-portal-gets-a-new-themed-one
	 */
	public function testASetWithoutADeclarationGetsThePlainThemedPortal(): void {
		$result = $this->provisioner()->provision('he');

		self::assertSame('created', $result['status']);
		self::assertSame('example-college', $result['theme']);
		self::assertSame(['created' => 0, 'kept' => 0], $result['pages']);
		self::assertCount(1, $this->writes);
		self::assertSame('esdoornstad', $this->writes[0]['object']['slug']);
		self::assertSame(['public', 'digid'], $this->writes[0]['object']['authentication']['modes']);
	}//end testASetWithoutADeclarationGetsThePlainThemedPortal()

	/**
	 * A refused write is reported, never thrown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-loading-an-example-set-gives-its-school-a-themed-portal
	 */
	public function testARefusedWriteIsReportedNotThrown(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('findAll')->willReturn([]);
		$objects->method('saveObject')->willThrowException(new RuntimeException('validation failed'));

		self::assertSame(['status' => 'failed', 'slug' => 'vaartveld'], $this->provisioner(objects: $objects)->provision('vo'));
	}//end testARefusedWriteIsReportedNotThrown()

	/**
	 * The one-line summary names the slug, the status, the theme and its
	 * fallback, the missing modes and every counted part.
	 *
	 * @return void
	 * @spec   openspec/specs/example-sets/spec.md#scenario-a-school-setup-without-portaliq-loads-its-set-cleanly
	 */
	public function testTheSummaryLineNamesEveryPart(): void {
		$provisioner = $this->provisioner();

		self::assertSame('Portal -: unmapped', $provisioner->describe(['status' => 'unmapped']));
		self::assertSame(
			'Portal vaartveld: skipped, portaliq is not installed; the rest of the set works without it',
			$provisioner->describe(['status' => 'portaliq-absent', 'slug' => 'vaartveld'])
		);
		self::assertSame(
			'Portal wilgenboom: created (theme example-basisschool)',
			$provisioner->describe(['slug' => 'wilgenboom', 'status' => 'created', 'theme' => 'example-basisschool', 'themeFallback' => false, 'missingModes' => []])
		);
		self::assertSame(
			'Portal wilgenboom: filled (theme nextcloud, fallback); does not offer public, digid; menus 1 created, 2 kept; news 0 created, 3 kept',
			$provisioner->describe(
				[
					'slug'          => 'wilgenboom',
					'status'        => 'filled',
					'theme'         => 'nextcloud',
					'themeFallback' => true,
					'missingModes'  => ['public', 'digid'],
					'menus'         => ['created' => 1, 'kept' => 2],
					'news'          => ['created' => '0', 'kept' => 3],
				]
			)
		);
	}//end testTheSummaryLineNamesEveryPart()

	/**
	 * A stored list is kept whole, an empty settings object takes the
	 * declared one, and a portal with every field set is left unchanged.
	 *
	 * @return void
	 */
	public function testListsAreKeptWholeAndEmptySettingsAreFilled(): void {
		$this->store['portal'] = [[
			'slug'           => 'wilgenboom',
			'title'          => 'Mijn Wilgenboom',
			'locales'        => ['de'],
			'authentication' => [],
			'@self'          => ['id' => 'portal-wb'],
		]];

		self::assertSame('filled', $this->provisioner()->provision('po')['status']);
		$portal = $this->store['portal'][0];
		self::assertSame(['de'], $portal['locales'], 'a stored list is never merged with the declared one');
		self::assertSame(self::declared(set: 'po', key: 'portal')['authentication'], $portal['authentication']);
		self::assertArrayNotHasKey('@self', $this->writes[0]['object']);

		$writes = count($this->writes);
		self::assertSame('unchanged', $this->provisioner()->provision('po')['status']);
		self::assertSame($writes, count($this->writes), 'an unchanged portal is not saved again');
	}//end testListsAreKeptWholeAndEmptySettingsAreFilled()

	/**
	 * The pupils' portal says je where portaliq's own texts say u: the set's
	 * `texts` reach a new portal, and an existing portal keeps a text it
	 * worded itself and gets the ones it lacks.
	 *
	 * @return void
	 */
	public function testThePortalGetsItsOwnWordsAndKeepsAnEditedOne(): void {
		$declared = self::declared(set: 'vo', key: 'portal')['texts']['nl'];
		$prompt   = 'Add an e-mail address so we can tell you when something changes.';
		self::assertSame('Voeg een e-mailadres toe. Dan laten we je weten als er iets verandert.', $declared[$prompt]);
		foreach ($declared as $key => $text) {
			self::assertDoesNotMatchRegularExpression('/(^|[^\\p{L}])[Uu]w?([^\\p{L}]|$)/u', $text, 'no u-form left in "' . $key . '"');
			self::assertStringNotContainsString('—', $text);
		}

		$this->provisioner()->provision('vo');
		self::assertSame($declared, $this->store['portal'][0]['texts']['nl']);

		$this->store  = [];
		$this->writes = [];
		$this->store['portal'] = [[
			'slug'  => 'vaartveld',
			'title' => 'Mijn Zuiddrecht',
			'texts' => ['nl' => ['Your message' => 'Wat wil je vragen?']],
			'@self' => ['id' => 'portal-vv'],
		]];

		self::assertSame('filled', $this->provisioner()->provision('vo')['status']);
		$texts = $this->store['portal'][0]['texts']['nl'];
		self::assertSame('Wat wil je vragen?', $texts['Your message'], 'a text the school worded itself is kept');
		self::assertSame('Je hoeft nu niets te doen.', $texts['You have nothing to do right now.']);
	}//end testThePortalGetsItsOwnWordsAndKeepsAnEditedOne()

	/**
	 * A stored portal without an id is never saved, so no second portal is made.
	 *
	 * @return void
	 */
	public function testAPortalWithoutAnIdIsNotSavedAgain(): void {
		$this->store['portal'] = [['slug' => 'wilgenboom', 'title' => 'Mijn Wilgenboom']];

		self::assertSame('failed', $this->provisioner()->provision('po')['status']);
		self::assertSame([], $this->writes);
	}//end testAPortalWithoutAnIdIsNotSavedAgain()

	/**
	 * Only a portal that chose its own sign-in modes logs the declared modes
	 * it lacks, and keeps exactly the modes the school chose; an empty mode
	 * list is filled and logs nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#scenario-a-portal-the-school-already-changed
	 */
	public function testOnlyAChosenModeListLogsWhatItLacks(): void {
		$this->store['portal'] = [['slug' => 'wilgenboom', 'title' => 'Mijn Wilgenboom', 'authentication' => ['modes' => ['digid']], '@self' => ['id' => 'portal-wb']]];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(
			'[ExamplePortalProvisioner] portal "{slug}" keeps its own sign-in modes and does not offer: {modes}.',
			['slug' => 'wilgenboom', 'modes' => 'public']
		);
		self::assertSame(['public'], $this->provisioner(logger: $logger)->provision('po')['missingModes']);
		self::assertSame(['digid'], $this->store['portal'][0]['authentication']['modes'], 'the school\'s own modes are left exactly as they are');

		$this->store['portal'] = [['slug' => 'wilgenboom', 'title' => 'Mijn Wilgenboom', 'authentication' => ['modes' => []], '@self' => ['id' => 'portal-wb']]];
		$quiet = $this->createMock(LoggerInterface::class);
		$quiet->expects(self::never())->method('warning');
		self::assertSame([], $this->provisioner(logger: $quiet)->provision('po')['missingModes']);
	}//end testOnlyAChosenModeListLogsWhatItLacks()

	/**
	 * The accounts of a set are the accounts its declaration lists; a set
	 * without a declaration provisions none.
	 *
	 * @return void
	 */
	public function testProvisionAccountsHandsTheDeclaredAccountsOn(): void {
		$declarations = $this->createMock(ExamplePortalDeclarations::class);
		$declarations->method('forSet')->willReturnCallback(
			static fn (string $setId): ?array => ($setId === 'primary-school' ? ['accounts' => [['uid' => 'po-leerkracht-09']]] : null)
		);
		$asked    = [];
		$accounts = $this->createMock(ExampleAccountProvisioner::class);
		$accounts->method('provision')->willReturnCallback(
			static function (array $accounts) use (&$asked): array {
				$asked[] = $accounts;
				return ['created' => count($accounts), 'named' => 0, 'kept' => 0, 'failed' => 0];
			}
		);
		$provisioner = new ExamplePortalProvisioner(
			$this->createMock(IAppManager::class),
			$this->createMock(LoggerInterface::class),
			$declarations,
			$this->createMock(ExampleThemeResolver::class),
			$accounts,
			$this->createMock(ExamplePortalContent::class),
			$this->createMock(ExampleSetOrganisation::class)
		);

		self::assertSame(['created' => 1, 'named' => 0, 'kept' => 0, 'failed' => 0], $provisioner->provisionAccounts('primary-school'));
		self::assertSame(['created' => 0, 'named' => 0, 'kept' => 0, 'failed' => 0], $provisioner->provisionAccounts('generated'));
		self::assertSame([[['uid' => 'po-leerkracht-09']], []], $asked);
	}//end testProvisionAccountsHandsTheDeclaredAccountsOn()
}//end class
