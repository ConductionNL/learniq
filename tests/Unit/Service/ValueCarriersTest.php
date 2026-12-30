<?php

/**
 * Unit tests for four small carriers: the share verification, the attempt start run, the timetable feed owner and the Moodle activity run.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude value carriers with no behaviour of their own
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use Error;
use OCA\Learniq\Controller\ShareVerification;
use OCA\Learniq\Service\CoursePackage\MoodleActivityRun;
use OCA\Learniq\Service\CoursePackage\PackageContext;
use OCA\Learniq\Service\Portal\AttemptStartRun;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Service\TimetableFeedOwner;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Each carrier hands back what it was built with or what the service set on it.
 *
 * @covers \OCA\Learniq\Controller\ShareVerification
 * @covers \OCA\Learniq\Service\Portal\AttemptStartRun
 * @covers \OCA\Learniq\Service\TimetableFeedOwner
 * @covers \OCA\Learniq\Service\CoursePackage\MoodleActivityRun
 * @uses   \OCA\Learniq\Service\Portal\PortalLearner
 * @uses   \OCA\Learniq\Service\CoursePackage\PackageContext
 */
class ValueCarriersTest extends TestCase {

	/**
	 * A refused share carries its reason and no bundle; an accepted one carries the bundle.
	 *
	 * @return void
	 */
	public function testShareVerificationCarriesReasonOrBundle(): void {
		$refused = new ShareVerification(reason: 'expired');
		$this->assertSame('expired', $refused->reason);
		$this->assertNull($refused->bundle);

		$accepted = new ShareVerification(reason: null, bundle: ['id' => 'b-1']);
		$this->assertNull($accepted->reason);
		$this->assertSame(['id' => 'b-1'], $accepted->bundle);

		$this->expectException(Error::class);
		$accepted->reason = 'changed';
	}//end testShareVerificationCarriesReasonOrBundle()

	/**
	 * The attempt start run keeps the learner and the exam it was built with.
	 *
	 * @return void
	 */
	public function testAttemptStartRunKeepsLearnerAndExam(): void {
		$user    = $this->createMock(IUser::class);
		$learner = new PortalLearner(profileRef: 'p-1', ncUserId: 'alice', tenantId: 't-1', user: $user);
		$run     = new AttemptStartRun(learner: $learner, exam: ['id' => 'x-1']);

		$this->assertSame($learner, $run->learner);
		$this->assertSame('alice', $run->learner->ncUserId);
		$this->assertSame(['id' => 'x-1'], $run->exam);

		$this->expectException(Error::class);
		$run->exam = [];
	}//end testAttemptStartRunKeepsLearnerAndExam()

	/**
	 * The timetable feed owner holds the uid and translator the feed service sets, and has neither before that.
	 *
	 * @return void
	 */
	public function testTimetableFeedOwnerHoldsWhatIsSet(): void {
		$owner       = new TimetableFeedOwner();
		$owner->uid  = 'bob';
		$owner->l10n = $this->createMock(IL10N::class);

		$this->assertSame('bob', $owner->uid);
		$this->assertInstanceOf(IL10N::class, $owner->l10n);

		$this->expectException(Error::class);
		$this->assertSame('', (new TimetableFeedOwner())->uid);
	}//end testTimetableFeedOwnerHoldsWhatIsSet()

	/**
	 * The Moodle activity run holds the activity, course id and package context the importer sets.
	 *
	 * @return void
	 */
	public function testMoodleActivityRunHoldsWhatIsSet(): void {
		$package = new PackageContext(dir: '/tmp/pkg', importedBy: 'carol', tenantId: 't-2');
		$run     = new MoodleActivityRun();

		$run->activity = ['modname' => 'quiz'];
		$run->courseId = 'c-9';
		$run->package  = $package;

		$this->assertSame(['modname' => 'quiz'], $run->activity);
		$this->assertSame('c-9', $run->courseId);
		$this->assertSame($package, $run->package);
		$this->assertSame('/tmp/pkg', $run->package->dir);
		$this->assertSame('carol', $run->package->importedBy);
	}//end testMoodleActivityRunHoldsWhatIsSet()
}//end class
