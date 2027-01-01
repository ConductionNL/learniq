<?php

/**
 * Learniq employer portal collections and actions test.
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
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\EmployerSitePages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The employer reads and acts only on records tied to her company's claim.
 */
#[CoversClass(\OCA\Learniq\Portal\EmployerSitePages::class)]
#[UsesClass(\OCA\Learniq\Portal\EmployerActionForms::class)]
class EmployerSitePagesCollectionsTest extends TestCase {

	/**
	 * Every direct collection is scoped by one claim, read at low trust.
	 *
	 * @return void
	 */
	public function testDirectCollectionsShareTheCompanyClaim(): void {
		$pages = new EmployerSitePages();
		$all   = [
			$pages->noticesCollection(),
			$pages->companyCollection(),
			$pages->certificatesCollection(),
		];

		$claim = $all[0]['scopeClaim'];
		foreach ($all as $collection) {
			$this->assertSame($claim, $collection['scopeClaim'], $collection['id']);
			$this->assertSame('low', $collection['minTrust'], $collection['id']);
			$this->assertSame('learniq', $collection['register'], $collection['id']);
		}
	}//end testDirectCollectionsShareTheCompanyClaim()

	/**
	 * The notices are an inbox, newest first, with the message mapped to the notice fields.
	 *
	 * @return void
	 */
	public function testNoticesAreAnInboxNewestFirst(): void {
		$notices = (new EmployerSitePages())->noticesCollection();

		$this->assertSame('employerNotices', $notices['id']);
		$this->assertSame('course-notice', $notices['schema']);
		$this->assertSame('inbox', $notices['kind']);
		$this->assertSame(['field' => 'noticeAt', 'direction' => 'desc'], $notices['defaultSort']);
		$this->assertSame(
			['subject' => 'noticeSubject', 'body' => 'noticeText', 'receivedAt' => 'noticeAt'],
			$notices['messageFields']
		);
		$this->assertContains('noticeSubject', $notices['fields']);
		$this->assertContains($notices['scopeClaim'], $notices['fields']);
	}//end testNoticesAreAnInboxNewestFirst()

	/**
	 * Her company is one record found by its id, with a downloads section and no list.
	 *
	 * @return void
	 */
	public function testCompanyCollectionIsOneRecordWithDownloads(): void {
		$company = (new EmployerSitePages())->companyCollection();

		$this->assertSame('employerCompany', $company['id']);
		$this->assertSame('client-organisation', $company['schema']);
		$this->assertSame('id', $company['scopeField']);
		$this->assertFalse($company['listable']);
		$this->assertSame(['name'], $company['fields']);
		$this->assertSame('employerDocuments', $company['documents']['provider']);
	}//end testCompanyCollectionIsOneRecordWithDownloads()

	/**
	 * The certificates are the credentials of her company.
	 *
	 * @return void
	 */
	public function testCertificatesCollectionReadsCredentials(): void {
		$certificates = (new EmployerSitePages())->certificatesCollection();

		$this->assertSame('employerCertificates', $certificates['id']);
		$this->assertSame('credential', $certificates['schema']);
		$this->assertNotEmpty($certificates['fields']);
		$this->assertTrue($certificates['listable']);
	}//end testCertificatesCollectionReadsCredentials()

	/**
	 * Every booking field has a label and the status fields carry value labels.
	 *
	 * @return void
	 */
	public function testBookingFieldConfigsLabelEveryFieldAndTheStatuses(): void {
		$configs = EmployerSitePages::bookingFieldConfigs();

		foreach ($configs as $field => $config) {
			$this->assertNotSame('', $config['label'], $field);
		}

		$this->assertSame('Booking number', $configs['bookingNumber']['label']);
		$this->assertArrayHasKey('valueLabels', $configs['employerStatus']);
		$this->assertSame($configs['employerStatus']['valueLabels'], $configs['lifecycle']['valueLabels']);
	}//end testBookingFieldConfigsLabelEveryFieldAndTheStatuses()

	/**
	 * Downloading the certificates is a forwarded post with no fields to fill in.
	 *
	 * @return void
	 */
	public function testCertificatesDownloadActionIsAFieldlessEndpointForward(): void {
		$action = (new EmployerSitePages())->certificatesDownloadAction();

		$this->assertSame('employerCertificatesDownload', $action['id']);
		$this->assertSame('endpoint-forward', $action['type']);
		$this->assertSame('POST', $action['method']);
		$this->assertSame('/apps/learniq/api/portal/employer/certificates-archive', $action['endpoint']);
		$this->assertSame([], $action['fields']);
		$this->assertSame('client-organisation', $action['schema']);
	}//end testCertificatesDownloadActionIsAFieldlessEndpointForward()

	/**
	 * Putting a colleague in a participant's place needs both the booking row
	 * and the colleague, and shows only on a pending or active enrolment.
	 *
	 * @return void
	 */
	public function testSubstituteActionNeedsTheEnrolmentAndTheColleague(): void {
		$action = (new EmployerSitePages())->substituteAction();

		$this->assertSame(EmployerSitePages::SUBSTITUTE_ACTION, $action['id']);
		$this->assertSame('/apps/learniq/api/portal/employer/substitutions', $action['endpoint']);
		$this->assertSame(['enrolmentId', 'substituteRef'], $action['fields']);
		$this->assertSame(['enrolmentId', 'substituteRef'], $action['requiredFields']);
		$this->assertSame('enrolmentId', $action['rowField']);
		$this->assertSame(['field' => 'lifecycle', 'in' => ['pending', 'active']], $action['rowWhen']);
		$this->assertArrayHasKey('substituteRef', $action['optionsProviders']);
		$this->assertContains($action['id'], array_column((new EmployerSitePages())->actions(), 'id'));
	}//end testSubstituteActionNeedsTheEnrolmentAndTheColleague()
}//end class
