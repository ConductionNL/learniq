<?php

/**
 * Tests for PortalApplicationDraft: a portal application is stored and submitted, or removed again.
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
 * @spec openspec/specs/enrolment/spec.md#requirement-an-applicant-submits-an-application-to-an-open-admissions-round
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use Exception;
use OCA\Learniq\Lifecycle\ApplicationRoundOpenGuard;
use OCA\Learniq\Service\Portal\PortalApplicationDraft;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for PortalApplicationDraft.
 */
#[CoversClass(\OCA\Learniq\Service\Portal\PortalApplicationDraft::class)]
class PortalApplicationDraftTest extends TestCase {

	/**
	 * The object service; its organisation run executes the operation it is given.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The transition engine.
	 *
	 * @var TransitionEngine&MockObject
	 */
	private TransitionEngine $engine;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('runForOrganisation')->willReturnCallback(
			static fn (string $organisationUuid, callable $operation) => $operation()
		);
		$this->objects->method('saveObject')->willReturn(OrEntityFactory::make([], 'admission', 'learniq', 'app-1'));
		$this->engine = $this->createMock(TransitionEngine::class);
	}

	/**
	 * The draft under test.
	 *
	 * @return PortalApplicationDraft
	 */
	private function draft(): PortalApplicationDraft {
		return new PortalApplicationDraft($this->objects, $this->engine, $this->createMock(LoggerInterface::class));
	}

	/**
	 * An accepted submit returns the stored application's id and removes nothing.
	 *
	 * @return void
	 */
	public function testSubmitReturnsTheStoredId(): void {
		$this->engine->expects(self::once())->method('transitionAsSystem')->with('app-1', 'submit', 'learniq');
		$this->objects->expects(self::never())->method('deleteObject');

		self::assertSame(['id' => 'app-1'], $this->draft()->submit(['name' => 'Sam'], 'org-1'));
	}

	/**
	 * A submit that the round-open guard refuses removes the draft and answers 'closed'.
	 *
	 * @return void
	 */
	public function testClosedRoundRemovesTheDraft(): void {
		$this->engine->method('transitionAsSystem')->willThrowException(new Exception(ApplicationRoundOpenGuard::DENIAL));
		$this->objects->expects(self::once())->method('deleteObject')->with(
			self::callback(static fn (ObjectDeletion $deletion): bool => $deletion->uuid === 'app-1'),
			false
		);

		self::assertSame('closed', $this->draft()->submit(['name' => 'Sam'], 'org-1'));
	}

	/**
	 * Any other refusal removes the draft and answers 'not-submitted'.
	 *
	 * @return void
	 */
	public function testOtherRefusalRemovesTheDraft(): void {
		$this->engine->method('transitionAsSystem')->willThrowException(new Exception('something else'));
		$this->objects->expects(self::once())->method('deleteObject');

		self::assertSame('not-submitted', $this->draft()->submit(['name' => 'Sam'], 'org-1'));
	}
}
