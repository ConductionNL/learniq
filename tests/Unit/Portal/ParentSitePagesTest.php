<?php
/**
 * Learniq ParentSitePages tests
 *
 * The parent's site pages: overview, absence, conferences and invitation,
 * and the helpers that place a page in the menu.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ParentSitePages;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the parent's pages and the page placement helpers.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class ParentSitePagesTest extends TestCase {

	/**
	 * The block types of a page, in order.
	 *
	 * @param array<string, mixed> $page The page.
	 *
	 * @return array<int, string>
	 */
	private static function blockTypes(array $page): array {
		return array_column($page['blocks'], 'type');
	}//end blockTypes()

	/**
	 * The overview is the home page of the parent's group and has no child switcher.
	 *
	 * @return void
	 */
	public function testOverviewIsTheHomePageOfTheGroup(): void {
		$page = (new ParentSitePages())->overviewPage(sources: []);

		self::assertSame('parentOverview', $page['id']);
		self::assertSame(ParentSitePages::GROUP, $page['group']);
		self::assertTrue($page['home']);
		self::assertArrayNotHasKey('perRecord', $page);
	}//end testOverviewIsTheHomePageOfTheGroup()

	/**
	 * The overview opens with the greeting and closes with the reports link, and
	 * hands the calendar sources it was given to the calendar block.
	 *
	 * @return void
	 */
	public function testOverviewBlocksRunFromTheGreetingToTheReportsLink(): void {
		$sources = [['id' => 'school-calendar']];
		$page    = (new ParentSitePages())->overviewPage(sources: $sources);
		$blocks  = $page['blocks'];

		self::assertSame('greeting', $blocks[0]['type']);
		self::assertSame('createExcuseRequest', $blocks[0]['action']);

		$last = $blocks[array_key_last($blocks)];
		self::assertSame('cta', $last['type']);
		self::assertSame('parentChildren', $last['page']);

		$calendar = array_values(array_filter($blocks, static fn (array $block): bool => $block['type'] === 'calendar'));
		self::assertCount(1, $calendar);
		self::assertSame($sources, $calendar[0]['sources']);
		self::assertSame('month', $calendar[0]['range']);
	}//end testOverviewBlocksRunFromTheGreetingToTheReportsLink()

	/**
	 * The open-rounds task asks for a time per child and looks the child's name up on the row.
	 *
	 * @return void
	 */
	public function testStillToDoBlockAsksForATimePerChild(): void {
		$blocks = (new ParentSitePages())->overviewPage(sources: [])['blocks'];
		$tasks  = array_values(
			array_filter(
				$blocks,
				static fn (array $block): bool => $block['type'] === 'tasks' && ($block['label'] ?? '') === 'Still to do'
			)
		);

		self::assertCount(1, $tasks);
		self::assertSame('parentConferenceInvitations', $tasks[0]['collection']);
		self::assertSame('bookingClosesAt', $tasks[0]['dueField']);
		self::assertSame(['roundName'], $tasks[0]['titleFields']);
		self::assertStringContainsString('{childName}', $tasks[0]['titleTemplate']);
		self::assertSame([(new ParentSitePages())->childNameLookup()], $tasks[0]['lookups']);
	}//end testStillToDoBlockAsksForATimePerChild()

	/**
	 * The children block shows the derived status chip from the child status rule.
	 *
	 * @return void
	 */
	public function testChildrenBlockCarriesTheChildStatusRule(): void {
		$pages    = new ParentSitePages();
		$blocks   = $pages->overviewPage(sources: [])['blocks'];
		$children = array_values(array_filter($blocks, static fn (array $block): bool => ($block['collection'] ?? '') === 'parentChildren'));

		self::assertCount(1, $children);
		self::assertSame('cards', $children[0]['display']);
		self::assertSame($pages->childStatus(), $children[0]['status']);
	}//end testChildrenBlockCarriesTheChildStatusRule()

	/**
	 * A report that is submitted or approved marks the child as reported sick on school days only.
	 *
	 * @return void
	 */
	public function testChildStatusCountsOnlySubmittedAndApprovedReportsOnSchoolDays(): void {
		$status = (new ParentSitePages())->childStatus();

		self::assertSame('parentExcuseRequests', $status['collection']);
		self::assertSame(['field' => 'lifecycle', 'in' => ['submitted', 'approved']], $status['only']);
		self::assertSame('Reported sick', $status['label']);
		self::assertSame('At school', $status['otherLabel']);
		self::assertTrue($status['schoolDaysOnly']);
		self::assertSame('dateFrom', $status['fromField']);
		self::assertSame('dateTo', $status['toField']);
	}//end testChildStatusCountsOnlySubmittedAndApprovedReportsOnSchoolDays()

	/**
	 * The latest grades are the six newest, newest first, with the child's name looked up.
	 *
	 * @return void
	 */
	public function testLatestGradesAreTheSixNewestFirst(): void {
		$block = (new ParentSitePages())->latestGradesBlock();

		self::assertSame('parentGrades', $block['collection']);
		self::assertSame(6, $block['limit']);
		self::assertSame(['field' => 'gradedAt', 'direction' => 'desc'], $block['sort']);
		self::assertSame('childName', $block['titleFields'][0]);
		self::assertSame([(new ParentSitePages())->childNameLookup()], $block['lookups']);
	}//end testLatestGradesAreTheSixNewestFirst()

	/**
	 * The child name lookup matches the row's learnerRef to the child's id and reads the given name.
	 *
	 * @return void
	 */
	public function testChildNameLookupMatchesTheRowsLearnerRefToTheChild(): void {
		self::assertSame(
			[
				'as'         => 'childName',
				'collection' => 'parentChildren',
				'rowField'   => 'learnerRef',
				'matchField' => 'id',
				'valueField' => 'givenName',
			],
			(new ParentSitePages())->childNameLookup()
		);
	}//end testChildNameLookupMatchesTheRowsLearnerRefToTheChild()

	/**
	 * The invitation page is off the menu and shows the invitation with both booking actions.
	 *
	 * @return void
	 */
	public function testInvitationPageIsOffTheMenuWithTheBookingActions(): void {
		$page = (new ParentSitePages())->invitationPage();

		self::assertSame('parentPickATime', $page['id']);
		self::assertFalse($page['menu']);
		self::assertSame(['detail', 'action', 'action'], self::blockTypes($page));
		self::assertSame('parentConferenceInvitations', $page['blocks'][0]['collection']);
		self::assertSame(['bookConferenceSlot', 'createConferenceSignup'], array_column(array_slice($page['blocks'], 1), 'action'));
	}//end testInvitationPageIsOffTheMenuWithTheBookingActions()

	/**
	 * The absence page lists the reports newest first with a tone per outcome.
	 *
	 * @return void
	 */
	public function testAbsencePageListsReportsNewestFirstWithAToneForEachOutcome(): void {
		$page = (new ParentSitePages())->absencePage();

		self::assertSame('parentAbsence', $page['id']);
		self::assertSame(['action', 'collection'], self::blockTypes($page));
		self::assertSame('createExcuseRequest', $page['blocks'][0]['action']);

		$list = $page['blocks'][1];
		self::assertSame('parentExcuseRequests', $list['collection']);
		self::assertSame(['field' => 'dateFrom', 'direction' => 'desc'], $list['sort']);
		self::assertSame(
			['submitted' => 'neutral', 'approved' => 'success', 'rejected' => 'error'],
			$list['statusTones']
		);
		self::assertSame('Seen by {name} at {time}', $list['statusNotes']['submitted']['template']);
		self::assertCount(1, $list['rowActions']);
	}//end testAbsencePageListsReportsNewestFirstWithAToneForEachOutcome()

	/**
	 * The conferences page counts the open rounds and switches between the children.
	 *
	 * @return void
	 */
	public function testConferencesPageCountsOpenRoundsAndSwitchesBetweenChildren(): void {
		$page = (new ParentSitePages())->conferencesPage();

		self::assertSame('parentConferences', $page['id']);
		self::assertSame('parentConferenceRounds', $page['badge']['collection']);
		self::assertSame('{count} to choose', $page['badge']['label']);
		self::assertSame('parentChildren', $page['records']['collection']);
		self::assertSame(['givenName', 'familyName'], $page['records']['titleFields']);
		self::assertSame(['action', 'action', 'collection', 'collection'], self::blockTypes($page));
		self::assertSame(
			['parentConferenceSlots', 'parentConferenceSignups'],
			array_column(array_slice($page['blocks'], 2), 'collection')
		);
	}//end testConferencesPageCountsOpenRoundsAndSwitchesBetweenChildren()

	/**
	 * Placing a page changes only the placement key and keeps the rest of the page.
	 *
	 * @return void
	 */
	public function testPlacementHelpersSetOneKeyAndKeepTheRestOfThePage(): void {
		$pages = new ParentSitePages();
		$page  = ['id' => 'somePage', 'label' => 'Some page', 'menu' => true];

		self::assertSame(
			['id' => 'somePage', 'label' => 'Some page', 'menu' => true, 'perRecord' => 'parentChildren'],
			$pages->perChild($page)
		);
		self::assertSame(
			['id' => 'somePage', 'label' => 'Some page', 'menu' => true, 'group' => 'My space'],
			$pages->inGroup($page)
		);
		self::assertSame(
			['id' => 'somePage', 'label' => 'Some page', 'menu' => false],
			$pages->offMenu($page)
		);
		self::assertTrue($page['menu']);
	}//end testPlacementHelpersSetOneKeyAndKeepTheRestOfThePage()

	/**
	 * Placing a page replaces a placement the page already had.
	 *
	 * @return void
	 */
	public function testPlacementHelpersReplaceAnExistingPlacement(): void {
		$pages = new ParentSitePages();

		self::assertSame('My space', $pages->inGroup(['id' => 'x', 'group' => 'Other'])['group']);
		self::assertFalse($pages->offMenu(['id' => 'x', 'menu' => true])['menu']);
	}//end testPlacementHelpersReplaceAnExistingPlacement()
}//end class
