<?php

/**
 * AssignableRegulation unit tests: which regulation a controller may assign.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\AssignableRegulation;
use OCA\Learniq\Service\ActionAuthService;
use OCA\Learniq\Support\FindOrNull;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Only a signed-in, authorised caller gets a published regulation back.
 *
 * @spec openspec/parity/capabilities.json#comp-assign-from-hr-roles
 */
#[CoversClass(AssignableRegulation::class)]
#[UsesClass(FindOrNull::class)]
class AssignableRegulationTest extends TestCase {

	private IUserSession&MockObject $session;

	private ActionAuthService&MockObject $auth;

	private ObjectService&MockObject $objects;

	private object $host;

	protected function setUp(): void {
		$this->session = $this->createMock(IUserSession::class);
		$this->auth    = $this->createMock(ActionAuthService::class);
		$this->objects = $this->createMock(ObjectService::class);
		$this->host    = new class($this->session, $this->auth, $this->objects) {
			use AssignableRegulation;

			public function __construct(
				private readonly IUserSession $userSession,
				private readonly ActionAuthService $actionAuth,
				private readonly ObjectService $objectService,
			) {
			}

			public function regulation(string $id): array|JSONResponse {
				return $this->assignableRegulation(id: $id);
			}
		};
	}//end setUp()

	public function testSignedOutAnswersUnauthorizedBeforeAnyCheck(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->auth->expects($this->never())->method('requireAction');

		$response = $this->host->regulation('r1');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testSignedOutAnswersUnauthorizedBeforeAnyCheck()

	public function testTheCallerMustBeAllowedToAssign(): void {
		$user = $this->createMock(IUser::class);
		$this->session->method('getUser')->willReturn($user);
		$this->auth->expects($this->once())->method('requireAction')->with($user, 'regulation.assign');
		$this->objects->method('find')->willReturn(OrEntityFactory::make(['lifecycle' => 'published'], 'regulation', 'learniq', 'r1'));

		$this->assertIsArray($this->host->regulation('r1'));
	}//end testTheCallerMustBeAllowedToAssign()

	public function testBlankOrUnknownIdAnswersNotFound(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->assertSame(Http::STATUS_NOT_FOUND, $this->host->regulation('')->getStatus());
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->host->regulation('unknown')->getStatus());
	}//end testBlankOrUnknownIdAnswersNotFound()

	public function testUnpublishedRegulationAnswersConflict(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->objects->method('find')->willReturn(OrEntityFactory::make(['lifecycle' => 'draft'], 'regulation', 'learniq', 'r1'));

		$response = $this->host->regulation('r1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['error' => 'Only a published regulation can be assigned'], $response->getData());
	}//end testUnpublishedRegulationAnswersConflict()

	public function testPublishedRegulationIsReturnedAsItsRow(): void {
		$this->session->method('getUser')->willReturn($this->createMock(IUser::class));
		$this->objects->method('find')->willReturn(OrEntityFactory::make(['lifecycle' => 'published', 'title' => 'AVG'], 'regulation', 'learniq', 'r1'));

		$row = $this->host->regulation('r1');

		$this->assertIsArray($row);
		$this->assertSame('AVG', $row['title']);
	}//end testPublishedRegulationIsReturnedAsItsRow()
}//end class
