<?php
/**
 * Learniq EmployerAccounts tests
 *
 * The employer accounts that claim a company: read in pages, filtered to the
 * employer audience, and cut off at a cap.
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
 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\Learniq\Portal\EmployerAccounts;
use OCA\Learniq\Portal\EmployerSitePages;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * Tests for listing the employer accounts with a company claim.
 *
 * @spec openspec/specs/portal-identity/spec.md#requirement-the-institute-invites-a-companys-contact-person-as-its-employer
 */
class EmployerAccountsTest extends TestCase {

	/**
	 * An employer account row claiming a company.
	 *
	 * @param string $subject The account's subject reference.
	 * @param mixed  $company The company claim.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $subject, mixed $company): array {
		return [
			'audience'     => EmployerSitePages::AUDIENCE,
			'subjectRef'   => $subject,
			'organisation' => 'org-' . $subject,
			'claims'       => [AppIdentity::APP_ID => [EmployerSitePages::CLAIM => $company]],
		];
	}//end row()

	/**
	 * Only employer rows with a non-blank company claim are listed, with the claim trimmed.
	 *
	 * @return void
	 */
	public function testListsOnlyEmployerRowsWithACompanyClaim(): void {
		$wrongAudience             = $this->row('wrong', 'acme');
		$wrongAudience['audience'] = 'learner';
		$objectService             = $this->createMock(ObjectService::class);
		$objectService->expects($this->once())->method('findAll')->willReturn(
			[
				$this->row('a', '  acme '),
				$this->row('blank', '   '),
				$this->row('not-text', 42),
				$wrongAudience,
				'not-a-row',
			]
		);

		$accounts = (new EmployerAccounts($objectService))->withCompany();

		$this->assertSame(
			[['subjectRef' => 'a', 'organisation' => 'org-a', 'organisationRef' => 'acme']],
			$accounts
		);
	}//end testListsOnlyEmployerRowsWithACompanyClaim()

	/**
	 * A row that serialises itself is read through jsonSerialize.
	 *
	 * @return void
	 */
	public function testReadsRowsThatSerialiseThemselves(): void {
		$row = new class ($this->row('s', 'acme')) implements \JsonSerializable {
			public function __construct(private array $data) {
			}

			public function jsonSerialize(): array {
				return $this->data;
			}
		};
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([$row]);

		$accounts = (new EmployerAccounts($objectService))->withCompany();

		$this->assertSame('s', $accounts[0]['subjectRef']);
		$this->assertFalse((new EmployerAccounts($objectService))->stoppedAtCap());
	}//end testReadsRowsThatSerialiseThemselves()

	/**
	 * Full pages are followed by the next page until a short page ends the listing.
	 *
	 * @return void
	 */
	public function testPagesUntilAShortPage(): void {
		$full = array_fill(0, 500, $this->row('x', 'acme'));
		$objectService = $this->createMock(ObjectService::class);
		$offsets       = [];
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) use (&$offsets, $full): array {
				$offsets[] = $config['offset'];
				return (count($offsets) === 1) ? $full : [$this->row('last', 'acme')];
			}
		);

		$reader   = new EmployerAccounts($objectService);
		$accounts = $reader->withCompany();

		$this->assertSame([0, 500], $offsets);
		$this->assertCount(501, $accounts);
		$this->assertFalse($reader->stoppedAtCap());
	}//end testPagesUntilAShortPage()

	/**
	 * A store that always answers full pages stops at the cap and says so.
	 *
	 * @return void
	 */
	public function testStopsAtTheCapWhenEveryPageIsFull(): void {
		$full          = array_fill(0, 500, $this->row('x', 'acme'));
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->exactly(40))->method('findAll')->willReturn($full);

		$reader   = new EmployerAccounts($objectService);
		$accounts = $reader->withCompany();

		$this->assertCount(EmployerAccounts::CAP, $accounts);
		$this->assertTrue($reader->stoppedAtCap());
	}//end testStopsAtTheCapWhenEveryPageIsFull()
}//end class
