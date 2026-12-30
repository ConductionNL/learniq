<?php
/**
 * Learniq TrainerSitePages tests
 *
 * The workplace trainer's site: the collections she reads, the pages built
 * from them, her create/approve actions and the hours reminder rule.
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
use OCA\Learniq\Portal\TrainerSitePages;
use OCA\Learniq\Service\Today\BpvHoursReminder;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the trainer's collections, pages, actions and reminder rule.
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */
class TrainerSitePagesTest extends TestCase {

	/**
	 * The trainer's collections of a contribution, by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function collections(): array {
		return array_column((new TrainerSitePages())->contribution()['collections'], null, 'id');
	}//end collections()

	/**
	 * The assessments she wrote are matched on the assessor id by her own claim.
	 *
	 * @return void
	 */
	public function testAssessmentsAreScopedToTheAssessorsOwnClaim(): void {
		$collection = (new TrainerSitePages())->assessmentsCollection();

		self::assertSame('poWerkprocesAssessments', $collection['id']);
		self::assertSame('werkproces-assessment', $collection['schema']);
		self::assertSame('assessorId', $collection['scopeField']);
		self::assertSame('practicalTrainerId', $collection['scopeClaim']);
		self::assertArrayNotHasKey('via', $collection);
	}//end testAssessmentsAreScopedToTheAssessorsOwnClaim()

	/**
	 * Her students are read through her placements, forward, and only names are projected.
	 *
	 * @return void
	 */
	public function testLearnersAreJoinedThroughPlacementsAndShowOnlyTheirNames(): void {
		$collection = (new TrainerSitePages())->learnersCollection();

		self::assertSame('poLearners', $collection['id']);
		self::assertSame(['givenName', 'familyName'], $collection['fields']);
		self::assertSame('learnerRef', $collection['via']['targetField']);
		self::assertSame('id', $collection['via']['match']);
		self::assertSame('lifecycle', $collection['via']['when']['field']);
		self::assertNotContains('terminated', $collection['via']['when']['in']);
		self::assertContains('active', $collection['via']['when']['in']);
		self::assertContains('completed', $collection['via']['when']['in']);
	}//end testLearnersAreJoinedThroughPlacementsAndShowOnlyTheirNames()

	/**
	 * Only submitted hour weeks wait for approval, found through her placements.
	 *
	 * @return void
	 */
	public function testHourWeeksListOnlySubmittedWeeksOfHerPlacements(): void {
		$collection = (new TrainerSitePages())->hourWeeksCollection();

		self::assertSame('poHourWeeks', $collection['id']);
		self::assertSame(['lifecycle' => 'submitted'], $collection['filter']);
		self::assertSame('bpv-placement', $collection['via']['schema']);
		self::assertSame('scopeField', $collection['via']['match']);
		self::assertSame('practicalTrainerId', $collection['via']['scopeField']);
		self::assertSame('learnerName', $collection['columns'][0]['field']);
	}//end testHourWeeksListOnlySubmittedWeeksOfHerPlacements()

	/**
	 * Only visits whose date is still proposed are listed, with their kind in words.
	 *
	 * @return void
	 */
	public function testVisitsListOnlyProposedVisitsWithTheirKindLabelled(): void {
		$collection = (new TrainerSitePages())->visitsCollection();

		self::assertSame('poBpvVisits', $collection['id']);
		self::assertSame(['lifecycle' => 'proposed'], $collection['filter']);
		self::assertSame('bpvPlacementId', $collection['scopeField']);
		self::assertSame('Progress visit', $collection['columns'][0]['valueLabels']['voortgangsbezoek']);
		self::assertSame('Final assessment', $collection['columns'][0]['valueLabels']['eindgesprek']);
		self::assertNotContains('schoolCoachId', $collection['fields']);
	}//end testVisitsListOnlyProposedVisitsWithTheirKindLabelled()

	/**
	 * The contribution carries the base placements plus the four own collections, in order.
	 *
	 * @return void
	 */
	public function testContributionAppendsTheFourCollectionsAfterThePlacements(): void {
		$ids = array_column((new TrainerSitePages())->contribution()['collections'], 'id');

		self::assertSame('poBpvPlacements', $ids[0]);
		self::assertSame(
			['poWerkprocesAssessments', 'poHourWeeks', 'poLearners', 'poBpvVisits'],
			array_slice($ids, -4)
		);
		self::assertSame(array_values(array_unique($ids)), $ids);
	}//end testContributionAppendsTheFourCollectionsAfterThePlacements()

	/**
	 * The contribution wires the actions, the reminder rule and one page per collection plus the overview.
	 *
	 * @return void
	 */
	public function testContributionWiresActionsReminderAndPages(): void {
		$contribution = (new TrainerSitePages())->contribution();

		self::assertSame('Learniq', $contribution['label']);
		self::assertSame([(new TrainerSitePages())->hoursReminderRule()], $contribution['notifications']);
		self::assertCount(count($contribution['collections']) + 1, $contribution['pages']);
		self::assertSame('poOverview', $contribution['pages'][0]['id']);
		self::assertSame(
			array_column($contribution['collections'], 'id'),
			array_column(array_slice($contribution['pages'], 1), 'id')
		);
	}//end testContributionWiresActionsReminderAndPages()

	/**
	 * The actions are the assessment form first, then the three fixed ones.
	 *
	 * @return void
	 */
	public function testActionsStartWithTheAssessmentForm(): void {
		$actions = (new TrainerSitePages())->contribution()['actions'];

		self::assertSame(
			['createWerkprocesAssessment', 'approveHourWeek', 'answerBpvVisit', 'signPraktijkovereenkomst'],
			array_column($actions, 'id')
		);
		$assessment = $actions[0];
		self::assertSame('POST', $assessment['method']);
		self::assertSame('/apps/learniq/api/portal/werkproces-assessments', $assessment['endpoint']);
		self::assertSame('practicalTrainerId', $assessment['subjectField']);
		self::assertSame(['retentionDays' => 30], $assessment['draft']);
		self::assertSame(['bpvPlacementId', 'werkprocesCode', 'werkprocesLabel', 'assessment'], $assessment['requiredFields']);
	}//end testActionsStartWithTheAssessmentForm()

	/**
	 * The overview is the home page; collection pages join the shared group.
	 *
	 * @return void
	 */
	public function testPagesPutTheOverviewFirstAsHome(): void {
		$pages = (new TrainerSitePages())->pages(collections: [['id' => 'x', 'label' => 'X']], actions: []);

		self::assertCount(2, $pages);
		self::assertSame('poOverview', $pages[0]['id']);
		self::assertTrue($pages[0]['home']);
		self::assertSame(ParentSitePages::GROUP, $pages[0]['group']);
		self::assertSame('x', $pages[1]['id']);
		self::assertSame('X', $pages[1]['label']);
		self::assertArrayNotHasKey('home', $pages[1]);
	}//end testPagesPutTheOverviewFirstAsHome()

	/**
	 * The assessment and visit pages open their own form; others look for a create action on their schema.
	 *
	 * @return void
	 */
	public function testCollectionPagesChooseTheirFormAction(): void {
		$service = new TrainerSitePages();
		$actions = [['id' => 'makeThing', 'type' => 'create', 'schema' => 'thing']];

		$pages = $service->pages(
			collections: [
				['id' => 'poWerkprocesAssessments', 'schema' => 'werkproces-assessment'],
				['id' => 'poBpvVisits', 'schema' => 'bpv-visit'],
				['id' => 'things', 'schema' => 'thing'],
				['id' => 'plain', 'schema' => 'other'],
			],
			actions: $actions
		);
		$byId = array_column($pages, null, 'id');

		self::assertSame(['type' => 'action', 'action' => 'createWerkprocesAssessment'], $byId['poWerkprocesAssessments']['blocks'][0]);
		self::assertSame(['type' => 'action', 'action' => 'answerBpvVisit'], $byId['poBpvVisits']['blocks'][0]);
		self::assertSame(['type' => 'action', 'action' => 'makeThing'], $byId['things']['blocks'][0]);
		self::assertSame(['type' => 'collection', 'collection' => 'plain'], $byId['plain']['blocks'][0]);
		self::assertSame(
			[['type' => 'collection', 'collection' => 'plain'], ['type' => 'detail', 'collection' => 'plain']],
			$byId['plain']['blocks']
		);
		self::assertSame('plain', $byId['plain']['label']);
	}//end testCollectionPagesChooseTheirFormAction()

	/**
	 * A collection with steps gets a record and a steps block between its list and its detail.
	 *
	 * @return void
	 */
	public function testACollectionWithStepsGetsARecordAndStepsBlock(): void {
		$pages = (new TrainerSitePages())->pages(
			collections: [['id' => 'cases', 'label' => 'Cases', 'steps' => ['label' => 'Where?']]],
			actions: []
		);
		$page = $pages[1];

		self::assertSame(['collection' => 'cases', 'titleFields' => ['trainingCompanyName']], $page['record']);
		self::assertSame(
			[
				['type' => 'collection', 'collection' => 'cases'],
				['type' => 'steps', 'collection' => 'cases', 'label' => 'Where?'],
				['type' => 'detail', 'collection' => 'cases'],
			],
			$page['blocks']
		);
	}//end testACollectionWithStepsGetsARecordAndStepsBlock()

	/**
	 * The reminder rule watches the hoursReminder field and sends in Dutch and English to her claim.
	 *
	 * @return void
	 */
	public function testHoursReminderRuleMessagesBothLanguagesToTheTrainer(): void {
		$rule = (new TrainerSitePages())->hoursReminderRule();

		self::assertSame('placement.hours-reminder', $rule['ruleKey']);
		self::assertSame('poBpvPlacements', $rule['collection']);
		self::assertSame(['field' => 'hoursReminder', 'operator' => 'changed'], $rule['on']);
		self::assertSame(['field' => 'practicalTrainerId', 'claim' => 'practicalTrainerId'], $rule['recipients']);
		$message = $rule['messages'][BpvHoursReminder::SENT];
		self::assertSame('Hours are waiting for your approval', $message['subject']['en']);
		self::assertSame('Uren wachten op uw goedkeuring', $message['subject']['nl']);
		self::assertStringContainsString('{trainingCompanyName}', $message['body']['en']);
		self::assertStringContainsString('{trainingCompanyName}', $message['body']['nl']);
	}//end testHoursReminderRuleMessagesBothLanguagesToTheTrainer()

	/**
	 * Every school term the trainer meets has one help line.
	 *
	 * @return void
	 */
	public function testEverySchoolTermHasHelpText(): void {
		self::assertSame(
			['bpv', 'werkproces', 'kwalificatiedossier', 'praktijkovereenkomst'],
			array_keys(TrainerSitePages::SCHOOL_TERMS)
		);
		self::assertCount(4, array_filter(TrainerSitePages::SCHOOL_TERMS, static fn (string $line): bool => $line !== ''));
	}//end testEverySchoolTermHasHelpText()

	/**
	 * The collection ids stay unique across the contribution.
	 *
	 * @return void
	 */
	public function testCollectionIdsAreUnique(): void {
		$collections = self::collections();

		self::assertArrayHasKey('poBpvPlacements', $collections);
		self::assertArrayHasKey('poSharedPortfolios', $collections);
		self::assertCount(count((new TrainerSitePages())->contribution()['collections']), $collections);
	}//end testCollectionIdsAreUnique()
}//end class
