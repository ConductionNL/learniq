<?php
/**
 * Learniq ParentPortalCollections tests
 *
 * The guardian's portal reads go through one child join, and every listable
 * collection becomes a page with its form, its table and its detail.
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
 * @spec openspec/changes/direct-conference-booking/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ParentPortalCollections;
use OCA\Learniq\Portal\PortalContributionProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the guardian's portal collections and pages.
 */
class ParentPortalCollectionsTest extends TestCase {

	private ParentPortalCollections $collections;

	/**
	 * Build the class under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->collections = new ParentPortalCollections();
	}//end setUp()

	/**
	 * The child's group is read through the shared join, grouped per child, and stays out of the menu.
	 *
	 * @return void
	 */
	public function testGroupMembershipsAreScopedToTheGuardiansChildrenAndNotListed(): void {
		$collection = $this->collections->groupMembershipsCollection(ParentPortalCollections::CHILD_JOIN);

		$this->assertSame('parentGroupMemberships', $collection['id']);
		$this->assertSame('enrolment', $collection['schema']);
		$this->assertSame(ParentPortalCollections::CHILD_JOIN, $collection['via']);
		$this->assertSame('learnerRef', $collection['groupByField']);
		$this->assertSame('guardianRef', $collection['scopeClaim']);
		$this->assertFalse($collection['listable']);
	}//end testGroupMembershipsAreScopedToTheGuardiansChildrenAndNotListed()

	/**
	 * The latest report reads one row per subject in position order and stays out of the menu.
	 *
	 * @return void
	 */
	public function testReportSubjectGradesAreSortedByPositionAndNotListed(): void {
		$collection = $this->collections->reportSubjectGradesCollection(ParentPortalCollections::CHILD_JOIN);

		$this->assertSame('parentReportSubjectGrades', $collection['id']);
		$this->assertSame(['field' => 'position', 'direction' => 'asc'], $collection['defaultSort']);
		$this->assertSame(ParentPortalCollections::CHILD_JOIN, $collection['via']);
		$this->assertFalse($collection['listable']);
	}//end testReportSubjectGradesAreSortedByPositionAndNotListed()

	/**
	 * Every conference collection goes through the join it is given, with a unique id.
	 *
	 * @return void
	 */
	public function testConferenceCollectionsShareTheChildJoinAndHaveUniqueIds(): void {
		$join = ['marker' => 'join'];

		$collections = $this->collections->conferenceCollections($join);

		$ids = array_column($collections, 'id');
		$this->assertSame($ids, array_values(array_unique($ids)));
		$this->assertContains('parentConferenceFreeSlots', $ids);
		$this->assertContains('parentConferenceSignups', $ids);
		foreach ($collections as $collection) {
			$this->assertSame($join, $collection['via'], $collection['id']);
		}
	}//end testConferenceCollectionsShareTheChildJoinAndHaveUniqueIds()

	/**
	 * A listable collection becomes a page with its table and detail; an unlisted one has no page.
	 *
	 * @return void
	 */
	public function testOnlyListableCollectionsGetAPage(): void {
		$pages = $this->collections->pages(
			collections: [
				['id' => 'shown', 'schema' => 'thing', 'label' => 'Shown things', 'listable' => true],
				['id' => 'hidden', 'schema' => 'thing', 'label' => 'Hidden things', 'listable' => false],
				['id' => 'default', 'schema' => 'other'],
			],
			actions: []
		);

		$this->assertSame(['shown', 'default'], array_column($pages, 'id'));
		$this->assertSame('Shown things', $pages[0]['label']);
		$this->assertSame('default', $pages[1]['label'], 'A collection without a label is named by its id.');
		$this->assertSame(
			[
				['type' => 'collection', 'collection' => 'shown'],
				['type' => 'detail', 'collection' => 'shown'],
			],
			$pages[0]['blocks']
		);
	}//end testOnlyListableCollectionsGetAPage()

	/**
	 * A page carries the first create action of its schema, and no other kind of action.
	 *
	 * @return void
	 */
	public function testAPageCarriesTheFirstCreateActionOfItsSchema(): void {
		$pages = $this->collections->pages(
			collections: [['id' => 'things', 'schema' => 'thing', 'listable' => true]],
			actions: [
				['id' => 'changeOther', 'type' => 'create', 'schema' => 'other'],
				['id' => 'editThing', 'type' => 'update', 'schema' => 'thing'],
				['id' => 'addThing', 'type' => 'create', 'schema' => 'thing'],
				['id' => 'addThingAgain', 'type' => 'create', 'schema' => 'thing'],
			]
		);

		$this->assertSame(['type' => 'action', 'action' => 'addThing'], $pages[0]['blocks'][0]);
		$this->assertCount(3, $pages[0]['blocks']);
	}//end testAPageCarriesTheFirstCreateActionOfItsSchema()

	/**
	 * The two conference pages carry their own form, not the first create of the shared schema.
	 *
	 * @return void
	 */
	public function testConferencePagesCarryTheirOwnForm(): void {
		$pages = $this->collections->pages(
			collections: [
				['id' => 'parentConferenceSignups', 'schema' => 'conference-signup', 'listable' => true],
				['id' => 'parentConferenceFreeSlots', 'schema' => 'conference-signup', 'listable' => true],
			],
			actions: [['id' => 'someOtherCreate', 'type' => 'create', 'schema' => 'conference-signup']]
		);

		$this->assertSame('createConferenceSignup', $pages[0]['blocks'][0]['action']);
		$this->assertSame('bookConferenceSlot', $pages[1]['blocks'][0]['action']);
	}//end testConferencePagesCarryTheirOwnForm()

	/**
	 * In a round where the school plans the times, the guardian's request form asks for the round,
	 * the child and a note, and carries no time: no slot, start or end field, and nothing the action
	 * sets on its own, so the request is stored without a time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/parent-conferences/spec.md#scenario-send-a-preference
	 */
	public function testThePreferenceFormHasNoTimeAndStoresNone(): void {
		$actions = array_column($this->collections->conferenceActions(), null, 'id');
		$this->assertArrayHasKey('createConferenceSignup', $actions);
		$preference = $actions['createConferenceSignup'];

		$this->assertSame('conference-signup', $preference['schema']);
		$this->assertSame(['conferenceRoundId', 'learnerRef', 'notes'], $preference['fields']);
		$this->assertSame(['conferenceRoundId', 'learnerRef'], $preference['requiredFields']);
		foreach (['slotId', 'startsAt', 'endsAt'] as $time) {
			$this->assertNotContains($time, $preference['fields'], $time);
			$this->assertArrayNotHasKey($time, $preference['optionsProviders'], $time);
			$this->assertArrayNotHasKey($time, $preference['fieldConfigs'] ?? [], $time);
		}

		$this->assertArrayNotHasKey('set', $preference);

		// The direct booking form of the same schema is the one that asks for a time.
		$this->assertContains('slotId', $actions['bookConferenceSlot']['fields']);
	}//end testThePreferenceFormHasNoTimeAndStoresNone()

	/**
	 * A collection whose schema has no create action gets a page without a form.
	 *
	 * @return void
	 */
	public function testAPageWithoutACreateActionHasNoForm(): void {
		$pages = $this->collections->pages(
			collections: [['id' => 'things', 'schema' => 'thing', 'listable' => true]],
			actions: []
		);

		$this->assertSame(['collection', 'detail'], array_column($pages[0]['blocks'], 'type'));
	}//end testAPageWithoutACreateActionHasNoForm()

	/**
	 * The contribution keeps its own keys and gains the pages built from its collections and actions.
	 *
	 * @return void
	 */
	public function testWithPagesAddsPagesAndKeepsTheContribution(): void {
		$contribution = [
			'name' => 'parent',
			'collections' => [['id' => 'things', 'schema' => 'thing', 'listable' => true]],
			'actions' => [['id' => 'addThing', 'type' => 'create', 'schema' => 'thing']],
		];

		$result = $this->collections->withPages($contribution);

		$this->assertSame('parent', $result['name']);
		$this->assertSame($contribution['collections'], $result['collections']);
		$this->assertSame(['things'], array_column($result['pages'], 'id'));
		$this->assertSame('addThing', $result['pages'][0]['blocks'][0]['action']);
	}//end testWithPagesAddsPagesAndKeepsTheContribution()

	/**
	 * The child proof and the child picker both read the learner profiles the guardian is named on.
	 *
	 * @return void
	 */
	public function testChildProofAndPickerReadTheGuardiansLearnerProfiles(): void {
		$crossRef = $this->collections->childCrossRef();
		$options = $this->collections->childOptions();

		$this->assertSame('learner-profile', $crossRef['schema']);
		$this->assertSame('guardianRefs', $crossRef['scopeField']);
		$this->assertSame('guardianRef', $crossRef['scopeClaim']);
		$this->assertTrue($crossRef['required']);
		$this->assertSame('learner-profile', $options['schema']);
		$this->assertSame('collection', $options['type']);
		$this->assertSame('id', $options['valueField']);
	}//end testChildProofAndPickerReadTheGuardiansLearnerProfiles()

	/**
	 * The guardian's absence form offers her own children as cards to pick
	 * from, and a request naming any other child fails the same proof before
	 * it is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-guardian-picks-the-child-from-their-own-children
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-guardian-reports-an-absence-by-picking-the-child
	 */
	public function testTheAbsenceFormPicksTheChildFromHerOwnChildren(): void {
		$manifest = (new PortalContributionProvider())->getContribution(['audience' => 'parent']);
		$action = array_column($manifest['actions'], null, 'id')['createExcuseRequest'];

		$this->assertSame(expected: ['label' => 'Child', 'required' => true, 'widget' => 'choices'], actual: $action['fieldConfigs']['learnerRef']);
		$this->assertSame(expected: $this->collections->childOptions(), actual: $action['optionsProviders']['learnerRef']);
		$this->assertSame(expected: $this->collections->childCrossRef(), actual: $action['crossRefs']['learnerRef']);
		$this->assertContains(needle: 'learnerRef', haystack: $action['fields']);
	}//end testTheAbsenceFormPicksTheChildFromHerOwnChildren()
}//end class
