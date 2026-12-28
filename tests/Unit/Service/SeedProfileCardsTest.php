<?php

/**
 * SeedProfileCards: the profile fields and wizard cards of the shipped example sets.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/example-sets/spec.md#requirement-the-wizard-lists-the-shipped-sets-next-to-the-generated-one
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\SeedProfileCards;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Learniq\Service\SeedProfileCards::class)]
final class SeedProfileCardsTest extends TestCase {

	/**
	 * A full profile block is read field by field.
	 *
	 * @return void
	 */
	public function testMetaOfReadsAFullProfile(): void {
		$meta = (new SeedProfileCards())->metaOf(
			data: [
				'x-openregister' => [
					'type'    => 'profile',
					'profile' => [
						'id'          => 'mbo-college',
						'segment'     => 'education',
						'label'       => 'MBO college',
						'description' => 'A vocational college.',
						'order'       => '3',
						'objectCount' => '240',
						'icon'        => 'school',
					],
				],
			]
		);

		self::assertSame(
			[
				'id'          => 'mbo-college',
				'segment'     => 'education',
				'label'       => 'MBO college',
				'description' => 'A vocational college.',
				'order'       => 3,
				'objectCount' => 240,
				'icon'        => 'school',
			],
			$meta
		);
	}//end testMetaOfReadsAFullProfile()

	/**
	 * A profile with only an id gets the defaults; the label falls back to the id and the order to 99.
	 *
	 * @return void
	 */
	public function testMetaOfFillsDefaults(): void {
		$meta = (new SeedProfileCards())->metaOf(data: ['x-openregister' => ['type' => 'profile', 'profile' => ['id' => 'bare']]]);

		self::assertSame(
			['id' => 'bare', 'segment' => '', 'label' => 'bare', 'description' => '', 'order' => 99, 'objectCount' => 0, 'icon' => ''],
			$meta
		);
	}//end testMetaOfFillsDefaults()

	/**
	 * Descriptors that are not a profile with a string id give null.
	 *
	 * @return void
	 */
	public function testMetaOfRefusesWhatIsNotAProfileWithAnId(): void {
		$cards = new SeedProfileCards();

		self::assertNull($cards->metaOf(data: []));
		self::assertNull($cards->metaOf(data: ['x-openregister' => ['type' => 'register', 'profile' => ['id' => 'x']]]));
		self::assertNull($cards->metaOf(data: ['x-openregister' => ['type' => 'profile']]));
		self::assertNull($cards->metaOf(data: ['x-openregister' => ['type' => 'profile', 'profile' => 'x']]));
		self::assertNull($cards->metaOf(data: ['x-openregister' => ['type' => 'profile', 'profile' => ['id' => 7]]]));
		self::assertNull($cards->metaOf(data: ['x-openregister' => ['type' => 'profile', 'profile' => ['label' => 'No id']]]));
	}//end testMetaOfRefusesWhatIsNotAProfileWithAnId()

	/**
	 * Cards drop order and segment and keep everything else, in order.
	 *
	 * @return void
	 */
	public function testCardsOfDropsOrderAndSegment(): void {
		$cards = (new SeedProfileCards())->cardsOf(
			profiles: [
				['id' => 'a', 'segment' => 'education', 'label' => 'A', 'order' => 1, 'icon' => 'x'],
				['id' => 'b', 'label' => 'B'],
			]
		);

		self::assertSame([['id' => 'a', 'label' => 'A', 'icon' => 'x'], ['id' => 'b', 'label' => 'B']], $cards);
		self::assertSame([], (new SeedProfileCards())->cardsOf(profiles: []));
	}//end testCardsOfDropsOrderAndSegment()
}//end class
