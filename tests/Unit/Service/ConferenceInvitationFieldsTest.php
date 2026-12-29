<?php

/**
 * Learniq ConferenceInvitationFields unit tests.
 *
 * The fields an invitation to a conference round carries, taken from the round.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\ConferenceInvitationFields;
use PHPUnit\Framework\TestCase;

/**
 * What an invitation copies from its round, and what it leaves out.
 *
 * @covers \OCA\Learniq\Service\ConferenceInvitationFields
 */
final class ConferenceInvitationFieldsTest extends TestCase {

	/**
	 * A plain round gives the round, the learner, its name and its closing time.
	 *
	 * @return void
	 */
	public function testAPlainRoundCopiesItsNameAndClosingTime(): void {
		$round = ['id' => 12, 'name' => 'Oudergesprekken', 'bookingClosesAt' => '2026-12-20T12:00:00+01:00'];

		$this->assertSame(
			[
				'conferenceRoundId' => '12',
				'learnerRef' => 'learner-1',
				'roundName' => 'Oudergesprekken',
				'bookingClosesAt' => '2026-12-20T12:00:00+01:00',
			],
			(new ConferenceInvitationFields())->forRound(round: $round, learnerRef: 'learner-1')
		);
	}//end testAPlainRoundCopiesItsNameAndClosingTime()

	/**
	 * Empty and missing values are not copied.
	 *
	 * @return void
	 */
	public function testEmptyValuesAreLeftOut(): void {
		$fields = (new ConferenceInvitationFields())->forRound(
			round: ['id' => 'r1', 'name' => '', 'bookingClosesAt' => null, 'tenant_id' => ''],
			learnerRef: 'l1'
		);

		$this->assertSame(['conferenceRoundId' => 'r1', 'learnerRef' => 'l1'], $fields);
	}//end testEmptyValuesAreLeftOut()

	/**
	 * A round the pupil books herself carries the notice and its message.
	 *
	 * @return void
	 */
	public function testAPupilBookedRoundCarriesTheNotice(): void {
		$round = [
			'id' => 'r1',
			'name' => 'Mentorgesprek',
			'pupilMayBook' => true,
			'invitationSubject' => 'Kies je tijd',
			'invitationText' => 'Boek een moment.',
			'invitationSender' => 'Het mentorenteam',
			'bookingOpensAt' => '2026-12-01T08:00:00+01:00',
		];

		$fields = (new ConferenceInvitationFields())->forRound(round: $round, learnerRef: 'l1');

		$this->assertTrue($fields['pupilMayBook']);
		$this->assertSame('Kies je tijd', $fields['noticeSubject']);
		$this->assertSame('Boek een moment.', $fields['noticeText']);
		$this->assertSame('Het mentorenteam', $fields['senderLine']);
		$this->assertSame('2026-12-01T08:00:00+01:00', $fields['noticeAt']);
	}//end testAPupilBookedRoundCarriesTheNotice()

	/**
	 * Without a subject the notice is named after the round.
	 *
	 * @return void
	 */
	public function testTheNoticeSubjectFallsBackToTheRoundName(): void {
		$fields = (new ConferenceInvitationFields())->forRound(
			round: ['id' => 'r1', 'name' => 'Mentorgesprek', 'pupilMayBook' => true],
			learnerRef: 'l1'
		);

		$this->assertSame('Mentorgesprek', $fields['noticeSubject']);
	}//end testTheNoticeSubjectFallsBackToTheRoundName()

	/**
	 * A round the pupil does not book leaves the notice out, even when it has the fields.
	 *
	 * @return void
	 */
	public function testNoNoticeWithoutPupilBooking(): void {
		$fields = (new ConferenceInvitationFields())->forRound(
			round: ['id' => 'r1', 'pupilMayBook' => 'yes', 'invitationSubject' => 'x', 'invitationText' => 'y'],
			learnerRef: 'l1'
		);

		$this->assertArrayNotHasKey('pupilMayBook', $fields);
		$this->assertArrayNotHasKey('noticeSubject', $fields);
		$this->assertArrayNotHasKey('noticeText', $fields);
	}//end testNoNoticeWithoutPupilBooking()

	/**
	 * The booking mode is copied only when it is one of the two known modes; the tenant when filled.
	 *
	 * @return void
	 */
	public function testTheModeAndTenantAreCopiedOnlyWhenValid(): void {
		$codec = new ConferenceInvitationFields();

		$direct = $codec->forRound(round: ['id' => 'r1', 'bookingMode' => 'direct', 'tenant_id' => 't1'], learnerRef: 'l1');
		$this->assertSame('direct', $direct['bookingMode']);
		$this->assertSame('t1', $direct['tenant_id']);

		$unknown = $codec->forRound(round: ['id' => 'r1', 'bookingMode' => 'first-come'], learnerRef: 'l1');
		$this->assertArrayNotHasKey('bookingMode', $unknown);
		$this->assertArrayNotHasKey('tenant_id', $unknown);
	}//end testTheModeAndTenantAreCopiedOnlyWhenValid()

	/**
	 * Only a non-empty string counts as filled.
	 *
	 * @return void
	 */
	public function testIsFilledNeedsANonEmptyString(): void {
		$codec = new ConferenceInvitationFields();

		$this->assertTrue($codec->isFilled(value: 'x'));
		$this->assertFalse($codec->isFilled(value: ''));
		$this->assertFalse($codec->isFilled(value: null));
		$this->assertFalse($codec->isFilled(value: 5));
	}//end testIsFilledNeedsANonEmptyString()
}//end class
