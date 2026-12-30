<?php

/**
 * Learniq work-in-progress value holder tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\ValueHolders
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\ValueHolders;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\Learniq\Controller\LearningRecordUpload;
use OCA\Learniq\Portal\GuardianInvitationRequest;
use OCA\Learniq\Service\EnrolmentForecastRun;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The holders a forecast, a guardian invitation and a learning-record upload are worked through.
 *
 * Each one is filled step by step by its service, so the test pins what a fresh holder starts
 * with and that every step's value is kept as given.
 *
 * @spec openspec/specs/student-analytics/spec.md#requirement-a-planner-forecasts-next-years-learners-per-programme-year-and-subject
 * @spec openspec/changes/portal-guardian-invitation/specs/portal-identity/spec.md
 * @spec openspec/specs/portable-learning-record/spec.md#requirement-a-coordinator-can-upload-another-institution-s-record-as-evidence-during-application-intake
 */
#[CoversClass(EnrolmentForecastRun::class)]
#[CoversClass(GuardianInvitationRequest::class)]
#[CoversClass(LearningRecordUpload::class)]
final class WorkInProgressHoldersTest extends TestCase {

	/**
	 * A forecast run keeps every intermediate result the forecast service writes into it.
	 *
	 * @return void
	 */
	public function testAForecastRunKeepsEachStepsResult(): void {
		$run = new EnrolmentForecastRun();
		$run->forecast    = ['title' => 'Forecast 2027'];
		$run->targetYear  = '2027-2028';
		$run->currentYear = '2026-2027';
		$run->programmes  = ['p1' => ['title' => 'Nursing']];
		$run->rates       = ['p1' => ['upRate' => 0.9, 'repeatRate' => 0.05, 'leaveRate' => 0.05]];
		$run->size        = 30;
		$run->current     = [['programme' => 'p1', 'year' => 1]];
		$run->years       = ['p1' => ['programme' => 'p1']];
		$run->chosen      = ['p1:1' => ['learners' => 28, 'courses' => ['c1' => 28]]];
		$run->courseNames = ['c1' => 'Anatomy'];

		$this->assertSame(['title' => 'Forecast 2027'], $run->forecast);
		$this->assertSame('2027-2028', $run->targetYear);
		$this->assertSame('2026-2027', $run->currentYear);
		$this->assertSame(['p1' => ['title' => 'Nursing']], $run->programmes);
		$this->assertSame(0.9, $run->rates['p1']['upRate']);
		$this->assertSame(30, $run->size);
		$this->assertSame(1, $run->current[0]['year']);
		$this->assertSame(['programme' => 'p1'], $run->years['p1']);
		$this->assertSame(28, $run->chosen['p1:1']['learners']);
		$this->assertSame('Anatomy', $run->courseNames['c1']);
	}//end testAForecastRunKeepsEachStepsResult()

	/**
	 * A forecast run has no defaults: a step that reads a value no earlier step wrote fails loudly.
	 *
	 * @return void
	 */
	public function testAForecastRunRefusesAReadBeforeTheWrite(): void {
		$run = new EnrolmentForecastRun();

		$this->expectException(Error::class);
		$this->expectExceptionMessage('must not be accessed before initialization');
		$unused = $run->targetYear;
	}//end testAForecastRunRefusesAReadBeforeTheWrite()

	/**
	 * A guardian invitation keeps the guardian, the address and who issued it.
	 *
	 * @return void
	 */
	public function testAGuardianInvitationKeepsWhatItIsGiven(): void {
		$request = new GuardianInvitationRequest();
		$request->guardianRef  = 'guardian-1';
		$request->email        = 'parent@example.org';
		$request->organisation = 'org-1';
		$request->channel      = 'email';
		$request->issuedBy     = 'coordinator';
		$request->guardian     = ['id' => 'guardian-1', 'name' => 'A. Parent'];

		$this->assertSame('guardian-1', $request->guardianRef);
		$this->assertSame('parent@example.org', $request->email);
		$this->assertSame('org-1', $request->organisation);
		$this->assertSame('email', $request->channel);
		$this->assertSame('coordinator', $request->issuedBy);
		$this->assertSame('A. Parent', $request->guardian['name']);
	}//end testAGuardianInvitationKeepsWhatItIsGiven()

	/**
	 * A guardian invitation without an address cannot be sent by accident: reading it fails.
	 *
	 * @return void
	 */
	public function testAGuardianInvitationRefusesAMissingAddress(): void {
		$request = new GuardianInvitationRequest();

		$this->expectException(Error::class);
		$unused = $request->email;
	}//end testAGuardianInvitationRefusesAMissingAddress()

	/**
	 * A fresh upload starts with empty strings for every detail, so the controller can test them.
	 *
	 * @return void
	 */
	public function testAFreshUploadStartsEmpty(): void {
		$upload = new LearningRecordUpload();

		$this->assertSame('', $upload->applicationId);
		$this->assertSame('', $upload->sourceFormat);
		$this->assertSame('', $upload->sourceFilename);
		$this->assertSame('', $upload->tmpPath);
		$this->assertSame('', $upload->tenantId);
		$this->assertSame('', $upload->sourceRef);
	}//end testAFreshUploadStartsEmpty()

	/**
	 * An upload keeps its uploader and every detail the controller fills in.
	 *
	 * @return void
	 */
	public function testAnUploadKeepsItsUploaderAndDetails(): void {
		$user   = $this->createStub(IUser::class);
		$upload = new LearningRecordUpload();
		$upload->uploader       = $user;
		$upload->applicationId  = 'application-1';
		$upload->sourceFormat   = 'elmo';
		$upload->sourceFilename = 'record.xml';
		$upload->tmpPath        = '/tmp/upload-1';
		$upload->tenantId       = 'tenant-1';
		$upload->sourceRef      = 'source-1';

		$this->assertSame($user, $upload->uploader);
		$this->assertSame('application-1', $upload->applicationId);
		$this->assertSame('elmo', $upload->sourceFormat);
		$this->assertSame('record.xml', $upload->sourceFilename);
		$this->assertSame('/tmp/upload-1', $upload->tmpPath);
		$this->assertSame('tenant-1', $upload->tenantId);
		$this->assertSame('source-1', $upload->sourceRef);
	}//end testAnUploadKeepsItsUploaderAndDetails()
}//end class
