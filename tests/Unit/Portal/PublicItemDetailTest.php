<?php

/**
 * The detail page of one public course or programme.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-public-course-or-programme-has-a-page-of-its-own
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PublicIndexReads;
use OCA\Learniq\Portal\PublicItemDetail;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Learniq\Portal\PublicItemDetail::class)]
#[UsesClass(\OCA\Learniq\Portal\PublicIndexReads::class)]
class PublicItemDetailTest extends TestCase {

	/**
	 * The unit under test.
	 *
	 * @return PublicItemDetail
	 */
	private function detail(): PublicItemDetail {
		$reads = new PublicIndexReads($this->createMock(ObjectService::class), $this->createMock(LoggerInterface::class));

		return new PublicItemDetail($reads);
	}//end detail()

	/**
	 * Only courses and programmes have a page of their own.
	 *
	 * @return void
	 */
	public function testOtherTypesHaveNoPage(): void {
		self::assertSame(['course', 'programme'], PublicItemDetail::TYPES);
		self::assertNull($this->detail()->forItem(['type' => 'event', 'title' => 'Open day']));
		self::assertNull($this->detail()->forItem(['title' => 'No type']));
	}//end testOtherTypesHaveNoPage()

	/**
	 * A full item: kind, a one-day date, facets as facts, description and the way back.
	 *
	 * @return void
	 */
	public function testFullItemBecomesDetail(): void {
		$detail = $this->detail()->forItem(
			[
				'type'    => 'course',
				'title'   => 'Welding',
				'kind'    => 'Course',
				'date'    => '2026-10-08',
				'summary' => '  Learn to weld.  ',
				'href'    => '/courses',
				'facets'  => ['Level' => ['MBO 2', '', 5], 'Empty' => [], 7 => ['x']],
			]
		);

		self::assertSame('Welding', $detail['title']);
		self::assertSame(
			[
				['label' => 'Kind', 'value' => 'Course'],
				['label' => 'Date', 'value' => '8 okt'],
				['label' => 'Level', 'value' => 'MBO 2'],
			],
			$detail['facts']
		);
		self::assertSame([['heading' => 'Description', 'markdown' => 'Learn to weld.']], $detail['sections']);
		self::assertSame(['label' => 'Course', 'href' => '/courses'], $detail['secondaryLink']);
	}//end testFullItemBecomesDetail()

	/**
	 * A run of days shows both ends; the same day twice shows one.
	 *
	 * @return void
	 */
	public function testDateRange(): void {
		$run = $this->detail()->forItem(['type' => 'programme', 'date' => '2026-11-03', 'endDate' => '2026-11-10']);
		self::assertSame([['label' => 'Date', 'value' => '3 nov – 10 nov']], $run['facts']);

		$same = $this->detail()->forItem(['type' => 'programme', 'date' => '2026-11-03', 'endDate' => '2026-11-03']);
		self::assertSame([['label' => 'Date', 'value' => '3 nov']], $same['facts']);
	}//end testDateRange()

	/**
	 * A bare item has no facts, no sections and no link back.
	 *
	 * @return void
	 */
	public function testBareItem(): void {
		$detail = $this->detail()->forItem(['type' => 'course', 'summary' => '   ']);

		self::assertSame(['title' => '', 'facts' => [], 'sections' => []], $detail);
	}//end testBareItem()
}//end class
