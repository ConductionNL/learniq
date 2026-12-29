<?php

/**
 * The programme items of the public index.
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-school-offers-its-portal-an-index-of-its-public-courses-programmes-and-school-days
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PublicIndexReads;
use OCA\Learniq\Portal\PublicProgrammeIndex;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Learniq\Portal\PublicProgrammeIndex::class)]
#[UsesClass(\OCA\Learniq\Portal\PublicIndexReads::class)]
class PublicProgrammeIndexTest extends TestCase {

	/**
	 * The index over the given stored programmes.
	 *
	 * @param array<int, array<string, mixed>> $rows The stored programmes.
	 *
	 * @return PublicProgrammeIndex
	 */
	private function index(array $rows): PublicProgrammeIndex {
		$store = $this->createMock(ObjectService::class);
		$store->method('findAll')->willReturn($rows);

		return new PublicProgrammeIndex(new PublicIndexReads($store, $this->createMock(LoggerInterface::class)));
	}//end index()

	/**
	 * Only published, named programmes are listed, in the namespace asked for.
	 *
	 * @return void
	 */
	public function testOnlyPublishedNamedProgrammesInNamespace(): void {
		$index = $this->index(
			[
				['id' => 'ns-1', 'name' => 'Installatietechniek', 'lifecycle' => 'published'],
				['id' => 'ns-2', 'name' => 'Draft one', 'lifecycle' => 'draft'],
				['id' => 'ns-3', 'name' => '   ', 'lifecycle' => 'published'],
				['id' => 'ns-4', 'lifecycle' => 'published'],
				['id' => 'other-5', 'name' => 'Elsewhere', 'lifecycle' => 'published'],
			]
		);

		self::assertSame(['Installatietechniek'], array_column($index->items(namespace: 'ns'), 'title'));
		self::assertSame(['Installatietechniek', 'Elsewhere'], array_column($index->items(namespace: ''), 'title'));
	}//end testOnlyPublishedNamedProgrammesInNamespace()

	/**
	 * A plain programme card: id, type, kind, trimmed title, description, slug; no facets.
	 *
	 * @return void
	 */
	public function testPlainCard(): void {
		$items = $this->index([['id' => 'p1', 'name' => ' F-gassen: examen ', 'description' => 'Geen niveau.', 'lifecycle' => 'published']])->items(namespace: '');

		self::assertSame(
			[
				'id'      => 'programme:p1',
				'type'    => 'programme',
				'kind'    => 'Programme',
				'title'   => 'F-gassen: examen',
				'summary' => 'Geen niveau.',
				'slug'    => 'f-gassen-examen',
			],
			$items[0]
		);
	}//end testPlainCard()

	/**
	 * Level and learning paths in the description become facets and meta.
	 *
	 * @return void
	 */
	public function testLevelAndPathsBecomeFacets(): void {
		$items = $this->index(
			[
				['id' => 'p1', 'name' => 'Both', 'description' => 'MBO niveau 3 (bol) en (BBL)', 'lifecycle' => 'published'],
				['id' => 'p2', 'name' => 'Only bbl', 'description' => 'Opleiding (bbl)', 'lifecycle' => 'published'],
				['id' => 'p4', 'name' => 'Level four', 'description' => 'Niveau 4', 'lifecycle' => 'published'],
				['id' => 'p5', 'name' => 'Level one', 'description' => 'niveau 1', 'lifecycle' => 'published'],
				['id' => 'p3', 'name' => 'Level five', 'description' => 'niveau 5 en niveau 4x', 'lifecycle' => 'published'],
			]
		)->items(namespace: '');

		self::assertSame(['Level' => ['Level 3'], 'Learning path' => ['BOL', 'BBL']], $items[0]['facets']);
		self::assertSame(['Level 3', 'BOL or BBL'], $items[0]['meta']);
		self::assertSame(['Learning path' => ['BBL']], $items[1]['facets']);
		self::assertSame(['BBL'], $items[1]['meta']);
		self::assertSame(['Level' => ['Level 4']], $items[2]['facets']);
		self::assertSame(['Level' => ['Level 1']], $items[3]['facets']);
		self::assertArrayNotHasKey('facets', $items[4]);
		self::assertArrayNotHasKey('meta', $items[4]);
	}//end testLevelAndPathsBecomeFacets()
}//end class
