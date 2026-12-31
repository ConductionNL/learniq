<?php

/**
 * The shipped portal declarations are well formed and agree with their example sets.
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

use OCA\Learniq\Portal\ExamplePortalDeclarations;
use OCA\Learniq\Portal\ExamplePortalProvisioner;
use PHPUnit\Framework\TestCase;

/**
 * Shape, widget keys, links, people and copy of lib/Settings/portals/*.json.
 */
class ExamplePortalDeclarationsTest extends TestCase {

	/**
	 * Page widgets portaliq renders today, plus the ones lane L2 publishes in its block contract.
	 */
	private const WIDGETS = [
		'hero', 'markdown', 'nlBanner', 'nlHeading', 'nlParagraph', 'nlAlert', 'nlButtonLink', 'nlTable', 'nlLinkList',
		'nlDescriptionList', 'nlList', 'nlSignIn', 'nlQuickTasks', 'nlNewsList', 'nlNewsArticle', 'nlEventList',
		'nlLink', 'nlLinkColumns',
		// portaliq portal-public-catalogue (portal-public-index).
		'nlCatalogue',
	];

	/**
	 * The sign-in modes portaliq's portal schema allows.
	 */
	private const MODES = ['public', 'nextcloud', 'local', 'oidc', 'digid', 'eherkenning', 'eidas', 'email-link'];

	/**
	 * Every declaration: a grid that fits, known widgets, unique routes, menu links that resolve to a page.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-each-example-set-declares-its-portal-site-in-one-file
	 */
	public function testEveryDeclarationIsWellFormed(): void {
		$declarations = new ExamplePortalDeclarations();
		foreach ($declarations->declaredSets() as $set) {
			$declaration = $declarations->forSet(setId: $set);
			self::assertNotNull($declaration, $set . ' decodes');
			self::assertSame([], array_diff($declaration['portal']['authentication']['modes'], self::MODES), $set);

			$routes = array_column($declaration['pages'], 'route');
			self::assertSame(count($routes), count(array_unique($routes)), $set . ': routes are unique');
			foreach ($declaration['pages'] as $page) {
				self::assertStringStartsWith('/', $page['route']);
				self::assertNotSame('', $page['title']);
				self::assertContains($page['body']['type'], ['grid', 'markdown'], $set . ' ' . $page['route']);
				foreach (($page['body']['widgets'] ?? []) as $widget) {
					self::assertContains($widget['widgetKey'], self::WIDGETS, $set . ' ' . $page['route'] . ' ' . $widget['id']);
					self::assertLessThanOrEqual(12, $widget['gridX'] + $widget['gridWidth'], $widget['id'] . ' fits the grid');
					self::assertMatchesRegularExpression('/^[a-z0-9-]+$/', $widget['id']);
				}
			}

			foreach ($declaration['menus'] as $menu) {
				foreach ($menu['items'] as $item) {
					$link = $item['link'];
					if ($link === '/mijn' || preg_match('#^(https?:|mailto:|tel:)#', $link) === 1) {
						continue;
					}

					self::assertContains($link, $routes, $set . ': menu item "' . $item['name'] . '" points at a page the set declares');
				}
			}

			foreach ($declaration['news'] as $item) {
				self::assertNotSame('', $item['title']);
				self::assertNotSame('', $item['body']);
				self::assertNotSame('', $item['authorRef']);
				self::assertTrue(isset($item['target']['schoolRef']) || isset($item['target']['groupRefs']), $item['title'] . ' has an audience');
			}
		}//end foreach
	}//end testEveryDeclarationIsWellFormed()

	/**
	 * Every account and news reference names someone or something the example set really holds.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-the-staff-a-portal-names-have-accounts-with-those-names
	 */
	public function testAccountsAndAudiencesExistInTheSet(): void {
		$declarations = new ExamplePortalDeclarations();
		foreach ($declarations->declaredSets() as $set) {
			$declaration = $declarations->forSet(setId: $set);
			$objects     = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/profiles/' . $set . '.json'), true)['x-openregister']['seedData']['objects'];
			$people      = array_merge(array_column(($objects['staff'] ?? []), 'ncUserId'), array_column(($objects['learner-profile'] ?? []), 'ncUserId'));
			$uuids       = [];
			foreach ($objects as $rows) {
				foreach ($rows as $row) {
					$uuids[$row['uuid']] = true;
				}
			}

			self::assertNotEmpty($declaration['accounts'], $set);
			// A trainer of a training company has no Nextcloud user in the set; her
			// demo account is named by the trainer record its claim points at.
			$trainers = array_column(($objects['praktijkopleider'] ?? []), 'uuid');
			foreach ($declaration['accounts'] as $account) {
				if (isset($account['portal']['claims']['practicalTrainerId']) === true) {
					self::assertContains($account['portal']['claims']['practicalTrainerId'], $trainers, $set . ': ' . $account['userId']);
					continue;
				}

				self::assertContains($account['userId'], $people, $set . ': account ' . $account['userId'] . ' is a person in the set');
				self::assertNotSame('', $account['displayName']);
			}

			foreach ($declaration['news'] as $item) {
				self::assertContains($item['authorRef'], $people, $item['title']);
				foreach (array_merge([($item['target']['schoolRef'] ?? null)], ($item['target']['groupRefs'] ?? [])) as $ref) {
					if ($ref !== null) {
						self::assertArrayHasKey($ref, $uuids, $item['title'] . ' targets an object of the set');
					}
				}
			}
		}//end foreach
	}//end testAccountsAndAudiencesExistInTheSet()

	/**
	 * The chrome keys lane L1 renders are declared, the quick-task icons are
	 * line-icon names portaliq draws, and every public news item names its audience.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-each-portal-declares-the-chrome-its-board-shows
	 */
	public function testTheChromeIconsAndNewsAudienceAreDeclared(): void {
		$lineIcons    = ['alert', 'chat', 'calendar', 'calendarLines', 'clock', 'document', 'documentGrade', 'home', 'book', 'bookLines', 'bookStack', 'personPlus', 'heartPlus', 'sun', 'pencil', 'card', 'plusBox', 'building'];
		$declarations = new ExamplePortalDeclarations();
		foreach ($declarations->declaredSets() as $set) {
			$portal = $declarations->forSet(setId: $set)['portal'];
			self::assertSame('public', $portal['authentication']['modes'][0], $set . ': the website is public');
			self::assertNotSame('', (string)($portal['accountLabel'] ?? ''), $set . ': accountLabel');
			self::assertSame('page', $portal['breadcrumb'] ?? null, $set . ': breadcrumb');
			self::assertNotEmpty($portal['footer']['contact']['lines'] ?? [], $set . ': footer.contact');
			self::assertNotSame('', (string)($portal['authentication']['signInPage']['title'] ?? ''), $set . ': signInPage');
			foreach ($declarations->forSet(setId: $set)['pages'] as $page) {
				foreach (($page['body']['widgets'] ?? []) as $widget) {
					foreach (($widget['widgetKey'] === 'nlQuickTasks' ? $widget['props']['items'] : []) as $item) {
						self::assertContains($item['icon'], $lineIcons, $set . ' ' . $item['label']);
					}
				}
			}
		}

		self::assertSame('U regelt het voor', $declarations->forSet(setId: 'training')['portal']['residentMenu']['cardLabel']);
		// Board warmtepompacademie/Berichten: sender and enrolment on one line under the text.
		self::assertTrue($declarations->forSet(setId: 'training')['portal']['inboxFromLine']);
		foreach ($declarations->forSet(setId: 'po')['news'] as $item) {
			if ($item['public'] === true) {
				self::assertNotSame('', (string)($item['audienceLabel'] ?? ''), $item['title']);
			}
		}
	}//end testTheChromeIconsAndNewsAudienceAreDeclared()

	/**
	 * Each school's article page runs its trail through the news section and
	 * puts the light sign-in card first in the aside, as the Artikel boards draw.

	 * Each school's search page asks for the facets and styles its board draws.

	 * De Wilgenboom's absence page draws its callouts, steps and table as
	 * wilgenboom/Contentpagina does, and every school's content table has row headers.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-each-portal-declares-the-chrome-its-board-shows
	 */
	public function testTheArticlePageNamesItsSectionAsTheBoardsDraw(): void {
		$declarations = new ExamplePortalDeclarations();
		$sections     = ['po' => 'Nieuws en documenten', 'vo' => 'Nieuws en documenten', 'mbo' => 'Nieuws'];
		foreach ($sections as $set => $label) {
			$pages = $declarations->forSet(setId: $set)['pages'];
			$page  = array_values(array: array_filter(array: $pages, callback: static fn (array $p): bool => $p['route'] === '/nieuws'))[0];
			$byKey = [];
			foreach ($page['body']['widgets'] as $widget) {
				$byKey[$widget['widgetKey']] = $widget;
			}

			self::assertSame(expected: '/zoeken', actual: $byKey['nlNewsArticle']['props']['sectionHref'], message: $set);
			self::assertSame(expected: $label, actual: $byKey['nlNewsArticle']['props']['sectionLabel'], message: $set);
			self::assertSame(expected: 'Nieuws', actual: $byKey['nlNewsArticle']['props']['kindLabel'], message: $set);
			if (isset($byKey['nlSignIn']) === true) {
				$card = $byKey['nlSignIn'];
				self::assertSame(
					expected: [8, 0, 4, 'light'],
					actual: [$card['gridX'], $card['gridY'], $card['gridWidth'], $card['props']['tone']],
					message: $set . ': the card heads the aside'
				);
				self::assertSame(expected: $byKey['nlSignIn']['gridHeight'], actual: $byKey['nlNewsList']['gridY'], message: $set . ': more news under the card');
			}
		}
	}//end testTheArticlePageNamesItsSectionAsTheBoardsDraw()

	/**
	 * Each set's search page asks the catalogue for the facets, card style and search placement its board draws.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-each-example-set-declares-its-portal-site-in-one-file
	 */
	public function testTheSearchPagesDeclareTheirBoardsFiltersAndStyles(): void {
		$declarations = new ExamplePortalDeclarations();
		$wanted       = [
			'po'       => ['/zoeken', ['kindFacet' => 'Soort', 'audienceFacet' => 'Voor wie', 'labelHidden' => true]],
			'vo'       => ['/zoeken', ['kindFacet' => 'Soort', 'audienceFacet' => 'Voor wie', 'labelHidden' => true]],
			'mbo'      => ['/opleidingen', ['cardStyle' => 'meta', 'labelHidden' => true, 'sort' => 'relevance']],
			'training' => ['/cursusaanbod', ['cardStyle' => 'meta', 'searchPlacement' => 'rail']],
		];
		foreach ($wanted as $set => [$route, $props]) {
			$pages = $declarations->forSet(setId: $set)['pages'];
			$page  = array_values(array: array_filter(array: $pages, callback: static fn (array $p): bool => $p['route'] === $route))[0];
			$isList = static fn (array $w): bool => $w['widgetKey'] === 'nlCatalogue';
			$block  = array_values(array: array_filter(array: $page['body']['widgets'], callback: $isList))[0];
			foreach ($props as $key => $value) {
				self::assertSame(expected: $value, actual: $block['props'][$key] ?? null, message: $set . ': ' . $key);
			}
		}
	}//end testTheSearchPagesDeclareTheirBoardsFiltersAndStyles()

	/**
	 * Each set's content pages draw their callouts, numbered steps and tables with row headers as the boards do.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-each-example-set-declares-its-portal-site-in-one-file
	 */
	public function testTheContentPagesDrawTheirCalloutsStepsAndTablesAsTheBoards(): void {
		$declarations = new ExamplePortalDeclarations();
		$pages        = $declarations->forSet(setId: 'po')['pages'];
		$isAbsence    = static fn (array $p): bool => $p['route'] === '/praktisch/afwezig-melden';
		$page         = array_values(array: array_filter(array: $pages, callback: $isAbsence))[0];
		$byId         = array_column(array: $page['body']['widgets'], column_key: null, index_key: 'id');

		self::assertSame(expected: ['label' => 'Afwezig melden', 'href' => '/mijn'], actual: $byId['wb-afwezig-03-nlalert']['props']['action']);
		self::assertArrayNotHasKey(key: 'wb-afwezig-05-nlbuttonlink', array: $byId, message: 'the button sits inside its callout');
		self::assertSame(expected: 'plain', actual: $byId['wb-afwezig-04-nlalert']['props']['kind']);
		self::assertStringContainsString(needle: '**[telefoonnummer]**', haystack: $byId['wb-afwezig-04-nlalert']['props']['text']);
		self::assertSame(expected: 'numbered', actual: $byId['wb-afwezig-05b-nllist']['props']['display']);
		self::assertSame(expected: 'warning', actual: $byId['wb-afwezig-09-nlalert']['props']['kind']);

		$routes = [
			'po'       => '/praktisch/afwezig-melden',
			'vo'       => '/praktisch/ziek-melden',
			'mbo'      => '/voor-studenten/ziek-melden',
			'training' => '/voor-werkgevers/medewerkers-inschrijven',
		];
		foreach ($routes as $set => $route) {
			$all  = $declarations->forSet(setId: $set)['pages'];
			$page = array_values(array: array_filter(array: $all, callback: static fn (array $p): bool => $p['route'] === $route))[0];
			foreach ($page['body']['widgets'] as $widget) {
				if ($widget['widgetKey'] === 'nlTable') {
					self::assertTrue(condition: $widget['props']['rowHeaders'] ?? false, message: $set . ': rowHeaders');
				}
			}
		}
	}//end testTheContentPagesDrawTheirCalloutsStepsAndTablesAsTheBoards()

	/**
	 * The copy follows the writing rules: no em or en dashes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-each-example-set-declares-its-portal-site-in-one-file
	 */
	public function testTheCopyHasNoLongDashes(): void {
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/portals/*.json') as $file) {
			$text = (string)file_get_contents($file);
			self::assertStringNotContainsString("\u{2014}", $text, basename($file));
			self::assertStringNotContainsString("\u{2013}", $text, basename($file));
		}
	}//end testTheCopyHasNoLongDashes()

	/**
	 * The vo portal carries the name of the school in its set: the title, the
	 * tagline, the fallback map and every line of copy. Only the legacy titles
	 * of older sets and the slug and theme ids keep the earlier name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-each-example-set-is-the-school-its-portal-was-designed-for
	 */
	public function testTheSecondarySchoolPortalCarriesTheSchoolsName(): void {
		$declaration = (new ExamplePortalDeclarations())->forSet(setId: 'vo');
		self::assertNotNull(actual: $declaration);
		$portal = $declaration['portal'];
		self::assertSame(
			expected: ['Mijn Zuiddrecht', 'Zuiddrecht College', 'Mijn Zuiddrecht'],
			actual: [$portal['title'], $portal['tagline'], $portal['accountLabel']]
		);
		$fallback = ExamplePortalProvisioner::PORTALS['vo'];
		self::assertSame(expected: ['Mijn Zuiddrecht', 'Zuiddrecht College'], actual: [$fallback['title'], $fallback['tagline']]);

		$profile = (string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/profiles/vo.json');
		self::assertStringContainsString(needle: '"name": "Zuiddrecht College"', haystack: $profile);
		self::assertStringNotContainsString(needle: 'Vaartveld', haystack: $profile);

		$copy = $declaration;
		unset($copy['legacyTitles'], $copy['portal']['slug'], $copy['portal']['theme']);
		self::assertStringNotContainsString(needle: 'Vaartveld', haystack: (string)json_encode($copy, JSON_UNESCAPED_UNICODE));
	}//end testTheSecondarySchoolPortalCarriesTheSchoolsName()

	/**
	 * The declarations follow the boards where portal proof run 1 found them
	 * apart: one Contact column in the footer, a plain hero that shows its
	 * heading beside the search box, the notice strip, a boxed table, the home's right column, the
	 * content page's side list at the top, and Esdoornveen's "Kies je richting".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-portal-declarations-follow-their-boards
	 * @spec   openspec/specs/example-sets/spec.md#scenario-a-fresh-load-renders-one-footer-contact-column-and-one-page-title
	 */
	public function testTheDeclarationsFollowTheBoards(): void {
		$declarations = new ExamplePortalDeclarations();
		$sidePages    = [
			'po'       => '/praktisch/afwezig-melden',
			'vo'       => '/praktisch/ziek-melden',
			'mbo'      => '/voor-studenten/ziek-melden',
			'training' => '/voor-werkgevers/medewerkers-inschrijven',
		];
		foreach ($sidePages as $set => $sideRoute) {
			$declaration = $declarations->forSet(setId: $set);
			$pages       = array_column($declaration['pages'], null, 'route');

			// The footer's contact lines come from footer.contact, never a second menu.
			self::assertNotEmpty($declaration['portal']['footer']['contact']['lines'], $set);
			foreach ($declaration['menus'] as $menu) {
				self::assertFalse($menu['position'] === 1 && $menu['title'] === 'Contact', $set . ': no Contact footer menu');
			}

			foreach ($declaration['pages'] as $page) {
				foreach (($page['body']['widgets'] ?? []) as $widget) {
					if ($widget['widgetKey'] === 'hero') {
						// The board's large heading (portaliq `variant: plain`).
						self::assertSame('plain', $widget['props']['variant'] ?? null, $set . ': the hero is plain');
						if (($widget['props']['search'] ?? false) === true) {
							self::assertTrue($widget['props']['headingVisible'] ?? false, $set . ': a hero with search shows its heading');
						}
					}

					if ($widget['widgetKey'] === 'nlBanner') {
						// The coloured "Let op" strip of the boards, not a closable notice.
						self::assertSame(['notice', true], [$widget['props']['kind'], $widget['props']['band']], $widget['id']);
						self::assertNotSame('', $widget['props']['lead']);
						self::assertArrayNotHasKey('closable', $widget['props']);
					}
				}
			}

			// The page's own title is its first block, at level 1 (portaliq then prints no second title).
			$heading = array_values(array_filter($pages[$sideRoute]['body']['widgets'], static fn (array $w): bool => $w['gridY'] === 0 && $w['gridX'] === 0))[0];
			self::assertSame(['nlHeading', $pages[$sideRoute]['title'], 1], [$heading['widgetKey'], $heading['props']['text'], $heading['props']['level']], $set);
			$table = array_values(array_filter($pages[$sideRoute]['body']['widgets'], static fn (array $w): bool => $w['widgetKey'] === 'nlTable'))[0];
			self::assertSame('boxed', $table['props']['display'], $set);

			$side = array_values(array_filter($pages[$sideRoute]['body']['widgets'], static fn (array $w): bool => $w['gridX'] === 8));
			self::assertCount(1, $side, $set . ' ' . $sideRoute);
			self::assertSame(['nlLinkList', 0], [$side[0]['widgetKey'], $side[0]['gridY']], $set . ': the side list starts at the top');
			foreach ($pages[$sideRoute]['body']['widgets'] as $widget) {
				if ($widget['gridX'] < 8) {
					self::assertLessThanOrEqual(8, $widget['gridX'] + $widget['gridWidth'], $widget['id'] . ' stays in the main column');
				}
			}
		}//end foreach

		// The home's right column: sign-in card, then the calendar, beside the news.
		foreach (['po', 'vo'] as $set) {
			$home = array_column($declarations->forSet(setId: $set)['pages'], null, 'route')['/']['body']['widgets'];
			$keys = array_column($home, null, 'widgetKey');
			self::assertSame([8, 8, 4], [$keys['nlSignIn']['gridX'], $keys['nlEventList']['gridX'], $keys['nlEventList']['gridWidth']], $set);
			self::assertSame($keys['nlSignIn']['gridY'] + $keys['nlSignIn']['gridHeight'], $keys['nlEventList']['gridY'], $set);
		}

		$mbo  = array_column($declarations->forSet(setId: 'mbo')['pages'], null, 'route')['/']['body']['widgets'];
		$cards = array_values(array_filter($mbo, static fn (array $w): bool => $w['widgetKey'] === 'nlLinkList' && ($w['props']['heading'] ?? '') !== 'Voor leerbedrijven'));
		self::assertContains('Kies je richting', array_column(array_column($mbo, 'props'), 'text'));
		self::assertSame(['card', 'card', 'card', 'card'], array_column(array_column($cards, 'props'), 'display'));
	}//end testTheDeclarationsFollowTheBoards()

	/**
	 * No school board shows portaliq's own "Zaken en taken" items (MyMenu of
	 * each school), so every school portal leaves them out (portaliq #1394).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-portal-declarations-follow-their-boards
	 * @spec   openspec/specs/example-sets/spec.md#scenario-noors-menu
	 */
	public function testEverySchoolPortalLeavesOutTheCaseItems(): void {
		$declarations = new ExamplePortalDeclarations();
		foreach (['po', 'vo', 'mbo', 'training'] as $set) {
			$portal = $declarations->forSet(setId: $set)['portal'];
			self::assertSame(['cases', 'tasks', 'access'], array_slice($portal['residentMenu']['leaveOut'] ?? [], 0, 3), $set);
		}

		// Vaartveld's pupils have no placement: no "BPV en uren" in their menu (REPORT-2, item 6).
		self::assertContains('learniq:studentHourWeeks', $declarations->forSet(setId: 'vo')['portal']['residentMenu']['leaveOut']);
		self::assertNotContains('learniq:studentHourWeeks', $declarations->forSet(setId: 'mbo')['portal']['residentMenu']['leaveOut']);

		// De Wilgenboom's search finds news, as its board: "Zo werkt de ouderavond dit jaar" (REPORT-2, item 5).
		$search = array_column($declarations->forSet(setId: 'po')['pages'], null, 'route')['/zoeken']['body']['widgets'];
		$catalogue = array_values(array_filter($search, static fn (array $w): bool => $w['widgetKey'] === 'nlCatalogue'))[0];
		self::assertSame(['news'], $catalogue['props']['types']);

		// The academy keeps its own card line next to it.
		self::assertSame('U regelt het voor', $declarations->forSet(setId: 'training')['portal']['residentMenu']['cardLabel']);
		// Board warmtepompacademie/Berichten: sender and enrolment on one line under the text.
		self::assertTrue($declarations->forSet(setId: 'training')['portal']['inboxFromLine']);
	}//end testEverySchoolPortalLeavesOutTheCaseItems()

	/**
	 * The academy's course days stand in a card beside the hero, filling
	 * themselves from the portal's own catalogue with the authored days as a
	 * fallback; Esdoornveen's hero marks where its photo goes (portaliq
	 * hero-aside, boards warmtepompacademie/Home and esdoornveen/Home).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-the-portal-declarations-follow-their-boards
	 */
	public function testTheSchoolHeroesHoldTheirAside(): void {
		$declarations = new ExamplePortalDeclarations();

		$academy = $declarations->forSet(setId: 'training');
		$home    = array_column($academy['pages'], null, 'route')['/']['body']['widgets'];
		$hero    = array_values(array_filter($home, static fn (array $w): bool => $w['widgetKey'] === 'hero'))[0];
		$aside   = $hero['props']['aside'];
		self::assertSame('nlEventList', $aside['widgetKey']);
		self::assertSame(['Eerstvolgende cursusdagen', 'tiles', ['course']], [$aside['props']['heading'], $aside['props']['display'], $aside['props']['source']['types']]);
		// The hero hands its own portal to the aside (portaliq #1402); a declared one would only go stale.
		self::assertArrayNotHasKey('portal', $aside['props']);
		self::assertCount(3, $aside['props']['items']);
		foreach ($aside['props']['items'] as $item) {
			self::assertStringStartsWith('/', $item['href'], $item['title'] . ' is a link');
		}

		self::assertSame([], array_values(array_filter($home, static fn (array $w): bool => $w['widgetKey'] === 'nlEventList')), 'the list is no longer a block of its own');
		self::assertSame(0, min(array_column($home, 'gridY')));

		$college = array_column($declarations->forSet(setId: 'mbo')['pages'], null, 'route')['/']['body']['widgets'];
		$hero    = array_values(array_filter($college, static fn (array $w): bool => $w['widgetKey'] === 'hero'))[0];
		self::assertStringContainsString('sensor', $hero['props']['asideImage']['label']);
		self::assertArrayNotHasKey('src', $hero['props']['asideImage'], 'no photo ships with the design');
	}//end testTheSchoolHeroesHoldTheirAside()

	/**
	 * The lead news item marks its photo with the board's words, and
	 * Esdoornveen's "Voor leerbedrijven" is a card of links, not a second
	 * sign-in card (FIX-P requests, round 4).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/placement-and-bookings-follow-the-boards/specs/example-sets/spec.md#requirement-the-homes-mark-the-lead-photo-and-esdoornveen-invites-training-companies-with-links
	 * @spec   openspec/specs/example-sets/spec.md#scenario-esdoornveens-home
	 */
	public function testTheHomesMarkTheLeadPhotoAndInviteCompaniesWithLinks(): void {
		$declarations = new ExamplePortalDeclarations();
		foreach (['po', 'vo', 'mbo'] as $set) {
			$home = array_column($declarations->forSet(setId: $set)['pages'], null, 'route')['/']['body']['widgets'];
			$news = array_values(array_filter($home, static fn (array $w): bool => $w['widgetKey'] === 'nlNewsList'))[0];
			self::assertStringStartsWith('[FOTO: ', $news['props']['leadPlaceholder'], $set);
		}

		$mbo     = array_column($declarations->forSet(setId: 'mbo')['pages'], null, 'route')['/']['body']['widgets'];
		$signIns = array_values(array_filter($mbo, static fn (array $w): bool => $w['widgetKey'] === 'nlSignIn'));
		self::assertCount(1, $signIns, 'one sign-in card: Mijn Esdoornveen');
		$companies = array_values(array_filter($mbo, static fn (array $w): bool => ($w['props']['heading'] ?? '') === 'Voor leerbedrijven'))[0];
		self::assertSame(['nlLinkList', 'card'], [$companies['widgetKey'], $companies['props']['display']]);
		self::assertSame(['Inloggen als leerbedrijf', 'Leerbedrijf worden'], array_column($companies['props']['links'], 'label'));
	}//end testTheHomesMarkTheLeadPhotoAndInviteCompaniesWithLinks()

	/**
	 * The vo set publishes the profile evening as an event a pupil answers
	 * for herself with seats, and its news item names that event
	 * (portaliq event-sign-up-by-a-pupil-with-seats T5).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-may-declare-events-and-a-news-item-may-name-one
	 */
	public function testTheVoSetDeclaresTheEveningItsNewsItemNames(): void {
		$declaration = (new ExamplePortalDeclarations())->forSet(setId: 'vo');
		$events      = array_column($declaration['events'], null, 'title');
		$named       = array_values(array_filter($declaration['news'], static fn (array $item): bool => isset($item['event'])));

		self::assertCount(expectedCount: 1, haystack: $named, message: 'one news item names an event');
		self::assertSame(expected: 'Informatieavond profielkeuze op dinsdag 3 november', actual: $named[0]['title']);
		self::assertArrayHasKey(key: $named[0]['event'], array: $events, message: 'the named event is declared');

		$evening = $events[$named[0]['event']];
		self::assertSame(expected: ['guardian', 'learner'], actual: $evening['rsvpBy']);
		self::assertTrue(condition: $evening['askSeats']);
		self::assertSame(expected: 3, actual: $evening['maxSeatsPerAnswer']);
		self::assertSame(expected: 300, actual: $evening['capacity']);
		self::assertSame(expected: '2026-10-30', actual: $evening['signupDeadline']);
		self::assertSame(expected: '2026-11-03T19:30:00+01:00', actual: $evening['start']);
		self::assertSame(expected: $named[0]['target'], actual: $evening['target'], message: 'the evening reaches the school the news item reaches');
		self::assertArrayNotHasKey(key: 'status', array: $evening, message: 'the load publishes it');
	}//end testTheVoSetDeclaresTheEveningItsNewsItemNames()

	/**
	 * The academy offers its participants the e-mail link the warmtepompacademie/Inloggen board draws,
	 * next to the invitation account (deviation D-6) and eHerkenning for the employer. Portaliq only
	 * shows the card once its admin switch `email_link_signin` is on.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-example-portal-declares-its-site/specs/example-sets/spec.md#requirement-each-example-set-declares-its-portal-site-in-one-file
	 */
	public function testTheAcademyDeclaresTheEmailLinkForItsParticipants(): void {
		$declaration = (new ExamplePortalDeclarations())->forSet(setId: 'training');
		self::assertNotNull(actual: $declaration);
		$auth = $declaration['portal']['authentication'];

		self::assertContains(needle: 'email-link', haystack: $auth['modes']);
		self::assertContains(needle: 'eherkenning', haystack: $auth['modes'], message: 'the employer keeps eHerkenning');
		self::assertContains(needle: 'nextcloud', haystack: $auth['modes'], message: 'the invitation account stays while the switch is off');
		self::assertSame(expected: 'Stuur mij een inloglink', actual: $auth['modeLabels']['email-link']['button']);
		self::assertSame(expected: 'Het e-mailadres waarmee u bent ingeschreven.', actual: $auth['modeLabels']['email-link']['hint']);

	}//end testTheAcademyDeclaresTheEmailLinkForItsParticipants()
}//end class
