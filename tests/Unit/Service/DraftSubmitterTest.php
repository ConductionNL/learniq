<?php

/**
 * Learniq DraftSubmitter: refused saves and drafts that cannot be removed.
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
 * @spec openspec/specs/parent-conferences/spec.md#requirement-a-guardian-or-self-signup-submission-is-gated-by-a-per-object-authorization-guard
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Exception\DraftSubmitException;
use OCA\Learniq\Service\DraftSubmitter;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The two failure paths of create-and-submit.
 */
#[CoversClass(\OCA\Learniq\Service\DraftSubmitter::class)]
#[UsesClass(\OCA\Learniq\Exception\DraftSubmitException::class)]
class DraftSubmitterTest extends TestCase {

	/**
	 * A refused save is `invalid`, logged, and nothing is transitioned.
	 *
	 * @return void
	 */
	public function testARefusedSaveIsInvalid(): void {
		$cause = new RuntimeException('learnerId is required');
		$objects = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willThrowException($cause);
		$engine = $this->createMock(TransitionEngine::class);
		$engine->expects(self::never())->method('transition');
		$logger = new CapturingLogger();

		try {
			(new DraftSubmitter($objects, $engine, $logger))->createAndSubmit('subject-choice', ['x' => 1]);
			self::fail('Expected the draft to be refused.');
		} catch (DraftSubmitException $e) {
			self::assertSame(DraftSubmitException::INVALID, $e->getReason());
			self::assertSame($cause, $e->getPrevious());
		}

		self::assertSame([['level' => 'info', 'message' => '[DraftSubmitter] A {schema} draft was refused: {msg}', 'context' => ['schema' => 'subject-choice', 'msg' => 'learnerId is required']]], $logger->records);
	}//end testARefusedSaveIsInvalid()

	/**
	 * A refused submit whose draft cannot be removed is still `refused`, and the failed removal is a warning.
	 *
	 * @return void
	 */
	public function testADraftThatCannotBeRemovedIsWarnedAbout(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willReturn(OrEntityFactory::make([], 'subject-choice', 'learniq', 'draft-1'));
		$objects->expects(self::once())->method('deleteObject')->willThrowException(new RuntimeException('locked'));
		$engine = $this->createMock(TransitionEngine::class);
		$engine->method('transition')->with('draft-1', 'submit')->willThrowException(new RuntimeException('guard says no'));
		$logger = new CapturingLogger();

		try {
			(new DraftSubmitter($objects, $engine, $logger))->createAndSubmit('subject-choice', ['x' => 1]);
			self::fail('Expected the submit to be refused.');
		} catch (DraftSubmitException $e) {
			self::assertSame(DraftSubmitException::REFUSED, $e->getReason());
		}

		self::assertSame(['info', 'warning'], array_column($logger->records, 'level'));
		self::assertSame(['schema' => 'subject-choice', 'id' => 'draft-1', 'msg' => 'locked'], $logger->records[1]['context']);
	}//end testADraftThatCannotBeRemovedIsWarnedAbout()
}//end class
