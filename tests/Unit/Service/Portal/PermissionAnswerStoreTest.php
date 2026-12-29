<?php

/**
 * Tests for PermissionAnswerStore.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-permission-slips
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\PermissionAnswerDocument;
use OCA\Learniq\Service\Portal\PermissionAnswerStore;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The request is read and the one answer per child per request is stored, as the system.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\PermissionAnswerStore::class)]
#[UsesClass(\OCA\Learniq\Support\SerialisedRow::class)]
#[UsesClass(\OCA\Learniq\Support\TextValue::class)]
class PermissionAnswerStoreTest extends TestCase {

	/**
	 * The searches made: config, rbac, multitenancy.
	 *
	 * @var list<array{config: array<string, mixed>, rbac: bool, multitenancy: bool}>
	 */
	private array $searches = [];

	/**
	 * The saves made: object, options, rbac, multitenancy.
	 *
	 * @var list<array{object: array<string, mixed>, options: ObjectSaveOptions, rbac: bool, multitenancy: bool}>
	 */
	private array $saves = [];

	/**
	 * An object store that answers $rows to every search and $saved to every save.
	 *
	 * @param list<mixed>       $rows  What a search finds.
	 * @param ObjectEntity|null $saved What a save answers.
	 *
	 * @return ObjectService&MockObject
	 */
	private function objects(array $rows, ?ObjectEntity $saved=null): ObjectService&MockObject {
		$this->searches = [];
		$this->saves    = [];
		$objects        = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('findAll')->willReturnCallback(
			function (array $config=[], bool $_rbac=true, bool $_multitenancy=true) use ($rows): array {
				$this->searches[] = ['config' => $config, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return $rows;
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options, bool $_rbac=true, bool $_multitenancy=true) use ($saved): ObjectEntity {
				$this->saves[] = ['object' => $object, 'options' => $options, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return $saved ?? new ObjectEntity();
			}
		);

		return $objects;
	}//end objects()

	/**
	 * A guardian's answer.
	 *
	 * @return array<string, string>
	 */
	private static function answer(): array {
		return ['permissionRequestId' => 'req-1', 'learnerRef' => 'vera', 'answer' => 'yes'];
	}//end answer()

	/**
	 * The request is found by its uuid, in its schema, with RBAC and multitenancy off.
	 *
	 * @return void
	 */
	public function testRequestReadsTheRequestByItsId(): void {
		$store = new PermissionAnswerStore(objectService: $this->objects(rows: [['id' => 'req-1', 'title' => 'Schoolreis']]));

		self::assertSame(expected: ['id' => 'req-1', 'title' => 'Schoolreis'], actual: $store->request(id: 'req-1'));
		self::assertSame(
			expected: [
				[
					'config' => ['filters' => ['register' => 'learniq', 'schema' => 'permission-request'], 'ids' => ['req-1'], 'limit' => 1],
					'rbac' => false,
					'multitenancy' => false,
				],
			],
			actual: $this->searches
		);
	}//end testRequestReadsTheRequestByItsId()

	/**
	 * A row carrying only its uuid matches too; an object is read as its serialised row.
	 *
	 * @return void
	 */
	public function testRequestMatchesAUuidAndAnEntity(): void {
		$store = new PermissionAnswerStore(objectService: $this->objects(rows: [['uuid' => 'req-1']]));
		self::assertSame(expected: ['uuid' => 'req-1'], actual: $store->request(id: 'req-1'));

		$entity = OrEntityFactory::make(data: ['id' => 'req-2', 'title' => 'Zwemles'], schema: 'permission-request');
		$store  = new PermissionAnswerStore(objectService: $this->objects(rows: [$entity]));
		self::assertSame(expected: 'Zwemles', actual: $store->request(id: 'req-2')['title'] ?? null);
	}//end testRequestMatchesAUuidAndAnEntity()

	/**
	 * A search that finds another row, or nothing, answers null.
	 *
	 * @return void
	 */
	public function testRequestIsNullWhenNoRowMatches(): void {
		self::assertNull(actual: (new PermissionAnswerStore(objectService: $this->objects(rows: [['id' => 'other']])))->request(id: 'req-1'));
		self::assertNull(actual: (new PermissionAnswerStore(objectService: $this->objects(rows: [])))->request(id: 'req-1'));
	}//end testRequestIsNullWhenNoRowMatches()

	/**
	 * A first answer is saved in the request's tenant, as the system, and kept as a document under the saved id.
	 *
	 * @return void
	 */
	public function testAFirstAnswerIsSavedInTheTenantAndKept(): void {
		$objects   = $this->objects(rows: [], saved: OrEntityFactory::make(data: ['id' => 'resp-new']));
		$documents = $this->createMock(originalClassName: PermissionAnswerDocument::class);
		$request   = ['id' => 'req-1', 'tenant_id' => '  school-a  '];
		$expected  = self::answer() + ['tenant_id' => 'school-a'];
		$documents->expects(self::once())->method('keep')->with('resp-new', $expected, $request)->willReturn(true);

		(new PermissionAnswerStore(objectService: $objects, documents: $documents))->save(response: self::answer(), request: $request);

		self::assertSame(
			expected: [
				'filters' => [
					'register' => 'learniq',
					'schema' => 'permission-response',
					'permissionRequestId' => 'req-1',
					'learnerRef' => 'vera',
				],
				'limit' => 1,
			],
			actual: $this->searches[0]['config']
		);
		self::assertFalse(condition: $this->searches[0]['rbac']);
		self::assertCount(expectedCount: 1, haystack: $this->saves);
		self::assertSame(expected: $expected, actual: $this->saves[0]['object']);
		self::assertSame(expected: 'learniq', actual: $this->saves[0]['options']->target->register);
		self::assertSame(expected: 'permission-response', actual: $this->saves[0]['options']->target->schema);
		self::assertFalse(condition: $this->saves[0]['rbac']);
		self::assertFalse(condition: $this->saves[0]['multitenancy']);
	}//end testAFirstAnswerIsSavedInTheTenantAndKept()

	/**
	 * A second answer for the same child replaces the first, and is kept under that id when the save names none.
	 *
	 * @return void
	 */
	public function testASecondAnswerReplacesTheFirst(): void {
		$objects   = $this->objects(rows: [['id' => 'resp-1', 'permissionRequestId' => 'req-1', 'learnerRef' => 'vera']]);
		$documents = $this->createMock(originalClassName: PermissionAnswerDocument::class);
		$documents->expects(self::once())->method('keep')->with('resp-1', self::anything(), self::anything())->willReturn(true);

		(new PermissionAnswerStore(objectService: $objects, documents: $documents))->save(response: self::answer(), request: ['tenant_id' => 7]);

		self::assertSame(expected: 'resp-1', actual: $this->saves[0]['object']['id']);
		self::assertSame(expected: '', actual: $this->saves[0]['object']['tenant_id']);
	}//end testASecondAnswerReplacesTheFirst()

	/**
	 * An earlier answer known only by its uuid is replaced under that uuid; the uuid the save answers names the document.
	 *
	 * @return void
	 */
	public function testAnEarlierAnswerKnownByItsUuidIsReplaced(): void {
		$saved = new ObjectEntity();
		$saved->setObject(['uuid' => 'resp-v']);
		$objects   = $this->objects(rows: [['uuid' => 'resp-u', 'permissionRequestId' => 'req-1', 'learnerRef' => 'vera']], saved: $saved);
		$documents = $this->createMock(originalClassName: PermissionAnswerDocument::class);
		$documents->expects(self::once())->method('keep')->with('resp-v', self::anything(), self::anything())->willReturn(true);

		(new PermissionAnswerStore(objectService: $objects, documents: $documents))->save(response: self::answer(), request: []);

		self::assertSame(expected: 'resp-u', actual: $this->saves[0]['object']['id']);
	}//end testAnEarlierAnswerKnownByItsUuidIsReplaced()

	/**
	 * An earlier row without an id replaces under an empty id; nothing names the document then.
	 *
	 * @return void
	 */
	public function testAnEarlierRowWithoutAnIdLeavesTheDocumentUnnamed(): void {
		$objects   = $this->objects(rows: [['permissionRequestId' => 'req-1', 'learnerRef' => 'vera']]);
		$documents = $this->createMock(originalClassName: PermissionAnswerDocument::class);
		$documents->expects(self::once())->method('keep')->with('', self::anything(), self::anything())->willReturn(false);

		(new PermissionAnswerStore(objectService: $objects, documents: $documents))->save(response: self::answer(), request: []);

		self::assertSame(expected: '', actual: $this->saves[0]['object']['id']);
	}//end testAnEarlierRowWithoutAnIdLeavesTheDocumentUnnamed()

	/**
	 * Another child's answer to the same request, or this child's answer to another request, is not replaced.
	 *
	 * @return void
	 */
	public function testAnotherChildsOrRequestsAnswerIsNotReplaced(): void {
		$rows = [
			['id' => 'resp-2', 'permissionRequestId' => 'req-1', 'learnerRef' => 'tim'],
			['id' => 'resp-3', 'permissionRequestId' => 'req-9', 'learnerRef' => 'vera'],
		];
		(new PermissionAnswerStore(objectService: $this->objects(rows: $rows)))->save(response: self::answer(), request: []);

		self::assertArrayNotHasKey(key: 'id', array: $this->saves[0]['object']);
	}//end testAnotherChildsOrRequestsAnswerIsNotReplaced()
}//end class
