<?php
/**
 * Learniq ParticipantSitePages collections tests
 *
 * The course participant's portal: his next course day, his certificates and
 * his later course days, every collection scoped by his own claim.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-participant-lands-on-his-next-course-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ParticipantSitePages;
use OCA\Learniq\Service\Portal\PortalEmployerBookings;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the participant's collections, pages and substitution notice.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-participant-lands-on-his-next-course-day
 */
class ParticipantSitePagesCollectionsTest extends TestCase {

	/**
	 * The collections, by id.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function collections(): array {
		return array_column((new ParticipantSitePages())->collections(), null, 'id');
	}//end collections()

	/**
	 * The participant sees exactly three collections.
	 *
	 * @return void
	 */
	public function testThreeCollectionsAreDeclared(): void {
		$this->assertSame(
			['participantComingDays', 'participantCourseDays', 'participantCertificates'],
			array_keys(self::collections())
		);
	}//end testThreeCollectionsAreDeclared()

	/**
	 * Every collection is scoped by the learnerRef claim, except certificates,
	 * which name their holder by the profile uuid but still use the claim.
	 *
	 * @return void
	 */
	public function testEveryCollectionIsScopedByTheLearnerClaim(): void {
		foreach (self::collections() as $id => $collection) {
			$this->assertSame('learnerRef', $collection['scopeClaim'], $id);
			$this->assertSame('low', $collection['minTrust'], $id);
		}

		$collections = self::collections();
		$this->assertSame('learnerRef', $collections['participantComingDays']['scopeField']);
		$this->assertSame('learnerRef', $collections['participantCourseDays']['scopeField']);
		$this->assertSame('learnerId', $collections['participantCertificates']['scopeField']);
	}//end testEveryCollectionIsScopedByTheLearnerClaim()

	/**
	 * The coming days are upcoming only and soonest first; all days are latest first.
	 *
	 * @return void
	 */
	public function testComingDaysFilterAndSortDifferFromAllDays(): void {
		$collections = self::collections();

		$this->assertSame(['upcoming' => true], $collections['participantComingDays']['filter']);
		$this->assertSame('asc', $collections['participantComingDays']['defaultSort']['direction']);

		$this->assertArrayNotHasKey('filter', $collections['participantCourseDays']);
		$this->assertSame('desc', $collections['participantCourseDays']['defaultSort']['direction']);
		$this->assertSame('firstDay', $collections['participantCourseDays']['defaultSort']['field']);
	}//end testComingDaysFilterAndSortDifferFromAllDays()

	/**
	 * Certificates list only issued certificates, the first to expire first.
	 *
	 * @return void
	 */
	public function testCertificatesAreIssuedOnlyAndSortedByExpiry(): void {
		$certificates = self::collections()['participantCertificates'];

		$this->assertSame('credential', $certificates['schema']);
		$this->assertSame(['lifecycle' => 'issued', 'kind' => 'certificate'], $certificates['filter']);
		$this->assertSame(['field' => 'expiresAt', 'direction' => 'asc'], $certificates['defaultSort']);
		$this->assertContains('verificationUrl', $certificates['fields']);
		$this->assertSame('Check', array_column($certificates['columns'], 'linkLabel', 'field')['verificationUrl']);
	}//end testCertificatesAreIssuedOnlyAndSortedByExpiry()

	/**
	 * Both course-day lists show the same columns and the bring-list label.
	 *
	 * @return void
	 */
	public function testCourseDayListsShareColumnsAndLabels(): void {
		$collections = self::collections();

		$this->assertSame($collections['participantComingDays']['columns'], $collections['participantCourseDays']['columns']);
		$this->assertSame(
			['firstDay', 'courseName', 'dayLabel', 'timeLabel', 'placeLabel', 'trainerName'],
			array_column($collections['participantComingDays']['columns'], 'field')
		);
		$this->assertSame('What to bring', $collections['participantCourseDays']['fieldConfigs']['bringList']['label']);
	}//end testCourseDayListsShareColumnsAndLabels()

	/**
	 * The contribution carries the label, no actions and one notification rule.
	 *
	 * @return void
	 */
	public function testContributionShape(): void {
		$contribution = (new ParticipantSitePages())->contribution();

		$this->assertSame('My academy', $contribution['label']);
		$this->assertSame([], $contribution['actions']);
		$this->assertCount(3, $contribution['pages']);
		$this->assertSame([(new ParticipantSitePages())->substitutedRule()], $contribution['notifications']);
	}//end testContributionShape()

	/**
	 * Only the overview is the home page, and every page block names a declared collection.
	 *
	 * @return void
	 */
	public function testPagesHaveOneHomeAndPointAtDeclaredCollections(): void {
		$pages       = (new ParticipantSitePages())->pages();
		$collections = self::collections();

		$this->assertSame(['participantOverview'], array_column(array_filter($pages, static fn (array $p): bool => ($p['home'] ?? false) === true), 'id'));

		foreach ($pages as $page) {
			foreach ($page['blocks'] as $block) {
				if (isset($block['collection']) === true) {
					$this->assertArrayHasKey($block['collection'], $collections, $page['id']);
				}
			}
		}
	}//end testPagesHaveOneHomeAndPointAtDeclaredCollections()

	/**
	 * The overview highlights one day and lists the rest after skipping that one.
	 *
	 * @return void
	 */
	public function testOverviewHighlightsOneDayAndSkipsItInTheList(): void {
		$blocks = (new ParticipantSitePages())->pages()[0]['blocks'];
		$tasks  = array_values(array_filter($blocks, static fn (array $b): bool => $b['type'] === 'tasks'))[0];
		$later  = array_values(array_filter($blocks, static fn (array $b): bool => ($b['label'] ?? '') === 'After that'))[0];

		$this->assertSame(1, $tasks['limit']);
		$this->assertSame(1, $later['skip']);
		$this->assertSame($tasks['collection'], $later['collection']);
	}//end testOverviewHighlightsOneDayAndSkipsItInTheList()

	/**
	 * The substitution notice fires when the withdrawal reason changes and
	 * messages only the substituted reason, in Dutch and English, to the claim holder.
	 *
	 * @return void
	 */
	public function testSubstitutedRuleMessagesOnlyTheSubstitutedReason(): void {
		$rule = (new ParticipantSitePages())->substitutedRule();

		$this->assertSame('enrolment.substituted', $rule['ruleKey']);
		$this->assertSame(['field' => 'withdrawReason', 'operator' => 'changed'], $rule['on']);
		$this->assertSame(['field' => 'learnerRef', 'claim' => 'learnerRef'], $rule['recipients']);
		$this->assertSame([PortalEmployerBookings::SUBSTITUTED], array_keys($rule['messages']));

		$message = $rule['messages'][PortalEmployerBookings::SUBSTITUTED];
		$this->assertSame(['nl', 'en'], array_keys($message['subject']));
		$this->assertStringContainsString('{courseName}', $message['body']['en']);
		$this->assertStringContainsString('{dayLabel}', $message['body']['nl']);
	}//end testSubstitutedRuleMessagesOnlyTheSubstitutedReason()
}//end class
