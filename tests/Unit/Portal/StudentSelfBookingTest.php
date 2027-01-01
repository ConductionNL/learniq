<?php

/**
 * Learniq StudentSelfBooking unit tests.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-pupil-reads-her-schools-open-support-lessons-and-signs-herself-up
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\StudentSelfBooking;
use OCA\Learniq\Portal\StudentSubjectPage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The pupil's support-lesson collections and her sign-up action.
 */
#[CoversClass(StudentSelfBooking::class)]
#[CoversClass(StudentSubjectPage::class)]
class StudentSelfBookingTest extends TestCase {

	/**
	 * The offers are her own groups' open offers, reached through her live
	 * enrolments; only the offer's own words and copies are projected, never
	 * the lessons, the groups or other pupils' sign-ups.
	 *
	 * @return void
	 */
	public function testTheOffersAreHerGroupsOpenOffers(): void {
		$collections = array_column((new StudentSelfBooking())->electiveCollections(), null, 'id');
		$offers = $collections['studentElectiveOffers'];

		self::assertSame(
			expected: ['elective-offer', 'eligibleCohortIds', 'learnerRef'],
			actual: [$offers['schema'], $offers['scopeField'], $offers['scopeClaim']]
		);
		self::assertSame(
			expected: [
				'register' => 'learniq',
				'schema' => 'enrolment',
				'scopeField' => 'learnerRef',
				'targetField' => 'cohortId',
				'match' => 'scopeField',
				'when' => ['field' => 'lifecycle', 'in' => ['active']]
			],
			actual: $offers['via']
		);
		self::assertSame(expected: ['lifecycle' => 'open'], actual: $offers['filter']);
		self::assertSame(
			expected: [],
			actual: array_intersect(['sessionIds', 'timetableSessionRefs', 'eligibleCohortIds', 'tenant_id'], $offers['fields'])
		);
		self::assertContains(needle: 'placesLeftLine', haystack: $offers['fields']);
		self::assertContains(needle: 'courseId', haystack: $offers['fields'], message: 'the subject page narrows the offers on it');
		self::assertSame(expected: ['signUpForElective'], actual: $offers['rowActions']);

		$mine = $collections['studentElectiveSignUps'];
		self::assertSame(
			expected: ['elective-sign-up', 'learnerRef', 'learnerRef'],
			actual: [$mine['schema'], $mine['scopeField'], $mine['scopeClaim']]
		);
		self::assertNotContains(needle: 'learnerId', haystack: $mine['fields']);
		self::assertNotContains(needle: 'madeBy', haystack: $mine['fields']);
	}//end testTheOffersAreHerGroupsOpenOffers()

	/**
	 * The sign-up forwards only the offer of the row, with her own
	 * learnerRef stamped by portaliq, on an open offer only.
	 *
	 * @return void
	 */
	public function testTheSignUpForwardsTheRowsOffer(): void {
		$action = (new StudentSelfBooking())->signUpForElectiveAction();

		self::assertSame(expected: 'endpoint-forward', actual: $action['type']);
		self::assertSame(expected: '/apps/learniq/api/portal/electives/sign-up', actual: $action['endpoint']);
		self::assertSame(expected: ['offerId'], actual: $action['fields']);
		self::assertSame(
			expected: ['learnerRef', 'learnerRef', 'offerId'],
			actual: [$action['subjectField'], $action['scopeClaim'], $action['rowField']]
		);
		self::assertSame(expected: ['field' => 'lifecycle', 'in' => ['open']], actual: $action['rowWhen']);
	}//end testTheSignUpForwardsTheRowsOffer()

	/**
	 * The invitation is also a message in her Berichten (board
	 * vaartveld/Berichten): an inbox over the same open invitations of a
	 * round she books herself, reading the server's line, text, sender,
	 * moment and "Kies een tijd" button, nothing it works out itself.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-fenna-reads-her-mentors-message-and-chooses-a-time
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-parent-evening-sends-no-pupil-message
	 */
	public function testHerInvitationIsAMessageWithChooseATimeUnderIt(): void {
		$notices = (new StudentSelfBooking())->conferenceCollections()[1];
		self::assertSame(
			expected: ['studentConferenceNotices', 'inbox', 'conference-invitation', 'learnerRef', 'learnerRef'],
			actual: [$notices['id'], $notices['kind'], $notices['schema'], $notices['scopeField'], $notices['scopeClaim']]
		);
		self::assertSame(expected: ['status' => 'open', 'pupilMayBook' => true], actual: $notices['filter']);
		self::assertSame(
			expected: ['subject' => 'noticeSubject', 'body' => 'noticeText', 'receivedAt' => 'noticeAt'],
			actual: $notices['messageFields']
		);
		self::assertSame(expected: 'senderLine', actual: $notices['senderRoleField']);
		self::assertSame(expected: 'noticeAction', actual: $notices['actionField']);
		// The times inside the message: portaliq draws the booking form there.
		self::assertSame(expected: (new StudentSelfBooking())->bookConferenceSlotAction()['id'], actual: $notices['formAction']);
		self::assertSame(expected: ['slotId'], actual: $notices['formFields'], message: 'the message asks only the time');
		foreach (['noticeSubject', 'noticeText', 'senderLine', 'noticeAt', 'noticeAction'] as $field) {
			self::assertContains(needle: $field, haystack: $notices['fields']);
		}
	}//end testHerInvitationIsAMessageWithChooseATimeUnderIt()

	/**
	 * Her free times are those she may book herself in a round that lets
	 * pupils book, listed before her talks so the time picker reads them;
	 * the booking stamps her own learnerRef and asks only for a time.
	 *
	 * @return void
	 */
	public function testSheBooksHerOwnTimeFromTheTimesSheMayBook(): void {
		$booking = new StudentSelfBooking();
		[$invitations, , $times, $talks] = $booking->conferenceCollections();
		self::assertSame(
			expected: ['studentConferenceInvitations', 'conference-invitation', 'learnerRef'],
			actual: [$invitations['id'], $invitations['schema'], $invitations['scopeField']]
		);
		self::assertSame(expected: ['status' => 'open', 'pupilMayBook' => true], actual: $invitations['filter']);
		self::assertFalse(condition: $invitations['listable']);

		self::assertSame(
			expected: ['studentConferenceTimes', 'conference-slot', 'eligibleLearnerRefs', 'learnerRef'],
			actual: [$times['id'], $times['schema'], $times['scopeField'], $times['scopeClaim']]
		);
		self::assertSame(expected: ['lifecycle' => 'free', 'pupilMayBook' => true], actual: $times['filter']);
		self::assertNotContains(needle: 'eligibleLearnerRefs', haystack: $times['fields']);
		self::assertNotContains(needle: 'teacherId', haystack: $times['fields']);
		self::assertSame(
			expected: ['studentConferenceSignups', 'conference-signup', 'learnerRef'],
			actual: [$talks['id'], $talks['schema'], $talks['scopeField']]
		);
		self::assertNotContains(needle: 'guardianRef', haystack: $talks['fields']);

		$action = $booking->bookConferenceSlotAction();
		self::assertSame(
			expected: ['create', 'conference-signup', 'learnerRef', 'learnerRef'],
			actual: [$action['type'], $action['schema'], $action['scopeField'], $action['scopeClaim']]
		);
		self::assertSame(expected: ['slotId', 'notes'], actual: $action['fields']);
		self::assertSame(expected: ['slotId'], actual: $action['requiredFields']);
		self::assertSame(expected: 'conference-slot', actual: $action['optionsProviders']['slotId']['schema']);
		// The times as radio cards under their day, from the moment the free-times row projects.
		self::assertSame(expected: 'startsAt', actual: $action['optionsProviders']['slotId']['startsField']);
		self::assertContains(needle: 'startsAt', haystack: $times['fields']);
		self::assertSame(expected: 'timeChoices', actual: $action['fieldConfigs']['slotId']['widget']);
		// Once chosen, the button names the time ("Dinsdag 16:30 uur vastleggen").
		self::assertSame(expected: 'Book {choice}', actual: $action['choiceSubmitLabel']);
	}//end testSheBooksHerOwnTimeFromTheTimesSheMayBook()

	/**
	 * Her task names the talk and opens the booking page; that page holds
	 * the invitation, the booking form and the times, out of the menu. The
	 * task carries no time itself.
	 *
	 * @return void
	 */
	public function testTheInvitationLinksToTheBookingPage(): void {
		$booking = new StudentSelfBooking();
		$task = $booking->invitationTasksBlock();
		self::assertSame(
			expected: ['tasks', 'studentConferenceInvitations', 'Choose a time'],
			actual: [$task['type'], $task['collection'], $task['buttonLabel']]
		);
		self::assertSame(expected: ['roundName'], actual: $task['titleFields']);

		$page = $booking->pickATimePage();
		self::assertSame(expected: [StudentSelfBooking::PICK_A_TIME_PAGE, false], actual: [$page['id'], $page['menu']]);
		self::assertSame(
			expected: [
				['type' => 'detail', 'collection' => 'studentConferenceInvitations'],
				['type' => 'action', 'action' => 'bookConferenceSlotAsPupil'],
				['type' => 'collection', 'collection' => 'studentConferenceTimes'],
			],
			actual: $page['blocks']
		);
	}//end testTheInvitationLinksToTheBookingPage()

	/**
	 * The lesson rows of her groups' offers, one per date, carry the sign-up
	 * for that date: forwarded as `lessonId`, on an open row only.
	 *
	 * @return void
	 */
	public function testSheSignsUpOneDateAtATime(): void {
		$booking = new StudentSelfBooking();
		$lessons = array_column($booking->electiveCollections(), null, 'id')['studentElectiveLessons'];
		self::assertSame(
			expected: ['elective-lesson', 'eligibleCohortIds', 'learnerRef', false, ['signUpForElectiveLesson']],
			actual: [$lessons['schema'], $lessons['scopeField'], $lessons['scopeClaim'], $lessons['listable'], $lessons['rowActions']]
		);
		self::assertSame(expected: 'cohortId', actual: $lessons['via']['targetField']);
		self::assertContains(needle: 'courseId', haystack: $lessons['fields']);
		self::assertContains(needle: 'note', haystack: $lessons['fields']);

		$action = $booking->signUpForElectiveLessonAction();
		self::assertSame(
			expected: ['endpoint-forward', '/apps/learniq/api/portal/electives/sign-up', 'lessonId', ['lessonId'], ['field' => 'lifecycle', 'in' => ['open']]],
			actual: [$action['type'], $action['endpoint'], $action['rowField'], $action['fields'], $action['rowWhen']]
		);
	}//end testSheSignsUpOneDateAtATime()

	/**
	 * One subject's page lists the support lessons of that subject one
	 * date at a time: the lesson rows narrowed on the open final grade's
	 * course, sorted by date.
	 *
	 * @return void
	 */
	public function testTheSubjectPageListsThatSubjectsSupportLessons(): void {
		$page   = (new StudentSubjectPage())->page();
		$blocks = array_values(
			array_filter(
				$page['blocks'],
				static fn (array $block): bool => ($block['collection'] ?? null) === 'studentElectiveLessons'
			)
		);

		self::assertCount(expectedCount: 1, haystack: $blocks);
		self::assertSame(expected: ['field' => 'startsAt', 'direction' => 'asc'], actual: $blocks[0]['sort']);
		self::assertSame(
			expected: ['collection', 'courseId', 'courseId'],
			actual: [$blocks[0]['type'], $blocks[0]['recordField'], $blocks[0]['recordKey']]
		);
		// Dated rows titled by the day, the sign-up as each row's button
		// (portaliq draws a rows block's row actions; vaartveld/Detail).
		self::assertSame(
			expected: ['rows', 'startsAt', ['title'], 'placesLeftLine', 'note'],
			actual: [
				$blocks[0]['display'],
				$blocks[0]['titleDateField'],
				$blocks[0]['overlineFields'],
				$blocks[0]['subtitleField'],
				$blocks[0]['statusNoteField'],
			]
		);
	}//end testTheSubjectPageListsThatSubjectsSupportLessons()

	/**
	 * The sign-up for one date names that date on its row's button:
	 * "Inschrijven voor dinsdag 6 oktober" (board vaartveld/Detail).
	 *
	 * @return void
	 */
	public function testTheLessonSignUpNamesItsDayOnTheRow(): void {
		$action = (new StudentSelfBooking())->signUpForElectiveLessonAction();
		self::assertSame(expected: 'Sign up for {startsAt:day}', actual: $action['rowLabel']);
		self::assertSame(expected: 'Sign up for this lesson', actual: $action['label'], message: 'the label where the row has no date');
	}//end testTheLessonSignUpNamesItsDayOnTheRow()
}//end class
