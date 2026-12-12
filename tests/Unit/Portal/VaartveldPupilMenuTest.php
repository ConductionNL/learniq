<?php

/**
 * Mijn Zuiddrecht lays out the signed-in menu in the groups board
 * vaartveld/MyMenu draws: Mijn Zuiddrecht, School, Regelen, Account.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalContributionProvider;
use PHPUnit\Framework\TestCase;

/**
 * The vo portal's menu layout against the board and the declared pages.
 */
class VaartveldPupilMenuTest extends TestCase {

	/**
	 * The vo portal's menu groups.
	 *
	 * @var array<int, array{title: string, items: array<int, string>}>
	 */
	private array $groups = [];

	/**
	 * Read the vo portal declaration.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$vo           = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/portals/vo.json'), true, 512, JSON_THROW_ON_ERROR);
		$this->groups = $vo['portal']['residentMenu']['groups'];
	}//end setUp()

	/**
	 * The groups carry the board's headings, in the board's order.
	 *
	 * @return void
	 */
	public function testTheGroupsAreTheBoards(): void {
		self::assertSame(['Mijn Zuiddrecht', 'School', 'Regelen', 'Account'], array_column($this->groups, 'title'));
		self::assertSame(['learniq:studentOverview', 'learniq:parentOverview', 'messages', 'inbox'], $this->groups[0]['items']);
		self::assertSame(['details', 'account'], $this->groups[3]['items']);
	}//end testTheGroupsAreTheBoards()

	/**
	 * Every learniq name in the layout is a page the pupil or the parent has.
	 *
	 * @return void
	 */
	public function testEveryNamedPageExists(): void {
		$provider = new PortalContributionProvider();
		$pages    = array_merge(
			array_column($provider->getContribution(['audience' => 'student'])['pages'], 'id'),
			array_column($provider->getContribution(['audience' => 'parent'])['pages'], 'id')
		);
		foreach (array_merge(...array_column($this->groups, 'items')) as $name) {
			if (str_starts_with($name, 'learniq:') === true) {
				self::assertContains(substr($name, 8), $pages, $name);
			}
		}
	}//end testEveryNamedPageExists()

	/**
	 * Every page in the pupil's menu has its place in a group, in the board's
	 * order: timetable, homework and tests, grades, absence under School;
	 * her mentor talks, her subjects then documents under Regelen. Her BPV
	 * hours stay left out.
	 *
	 * @return void
	 */
	public function testThePupilsMenuPagesAllHaveAPlace(): void {
		$placed = array_merge(...array_column($this->groups, 'items'));
		$pages  = (new PortalContributionProvider())->getContribution(['audience' => 'student'])['pages'];
		foreach ($pages as $page) {
			if (($page['menu'] ?? true) === false || $page['id'] === 'studentHourWeeks') {
				continue;
			}

			self::assertContains('learniq:' . $page['id'], $placed, $page['id']);
		}

		self::assertSame(
			['learniq:studentSessions', 'learniq:studentHomework', 'learniq:studentTests', 'learniq:studentGrades', 'learniq:studentExcuseRequests'],
			array_slice($this->groups[1]['items'], 0, 5)
		);
		self::assertSame('learniq:studentConferenceSignups', $this->groups[2]['items'][0]);
		self::assertContains('learniq:studentDocuments', $this->groups[2]['items']);
		$regelen = $this->groups[2]['items'];
		self::assertLessThan(array_search('learniq:studentDocuments', $regelen, true), array_search('learniq:studentEnrolments', $regelen, true), 'Vakken en profiel before Documenten');
	}//end testThePupilsMenuPagesAllHaveAPlace()

	/**
	 * Her mentor talks are a menu page named as the board's "Mentorgesprek".
	 *
	 * @return void
	 */
	public function testHerMentorTalksAreInTheMenu(): void {
		$pages = (new PortalContributionProvider())->getContribution(['audience' => 'student'])['pages'];
		$talks = array_values(array_filter($pages, static fn (array $page): bool => $page['id'] === 'studentConferenceSignups'));
		self::assertCount(1, $talks);
		self::assertSame('Mentor talk', $talks[0]['label']);
		self::assertArrayNotHasKey('menu', $talks[0]);

		$nl = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/nl.json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('Mentorgesprek', $nl['translations']['Mentor talk']);
	}//end testHerMentorTalksAreInTheMenu()

	/**
	 * Her subjects and class are a menu page named as the board's "Vakken en
	 * profiel", listing her class and programme by name.
	 *
	 * @return void
	 */
	public function testHerSubjectsAreInTheMenu(): void {
		$contribution = (new PortalContributionProvider())->getContribution(['audience' => 'student']);
		$subjects     = array_values(array_filter($contribution['pages'], static fn (array $page): bool => $page['id'] === 'studentEnrolments'));
		self::assertCount(1, $subjects);
		self::assertSame('Subjects and profile', $subjects[0]['label']);
		self::assertArrayNotHasKey('menu', $subjects[0]);

		$collection = array_values(array_filter($contribution['collections'], static fn (array $c): bool => $c['id'] === 'studentEnrolments'))[0];
		self::assertSame(['cohortName', 'courseName'], array_column($collection['columns'], 'field'));
		self::assertContains('courseName', $collection['fields']);

		$nl = json_decode((string)file_get_contents(__DIR__ . '/../../../l10n/source/nl.json'), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame('Vakken en profiel', $nl['translations']['Subjects and profile']);
	}//end testHerSubjectsAreInTheMenu()
}//end class
