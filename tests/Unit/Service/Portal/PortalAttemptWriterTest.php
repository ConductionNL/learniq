<?php

/**
 * PortalAttemptWriter unit tests: the pupil-scoped writes of a portal attempt.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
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

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Service\Portal\PortalAttemptWriter;
use OCA\Learniq\Service\Portal\PortalLearner;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Every write runs as the pupil, in the learniq register's assessment-result schema.
 *
 * @spec openspec/specs/assessment/spec.md#requirement-portal-test-requests-are-accepted-only-from-portaliqs-signed-forward
 */
#[CoversClass(PortalAttemptWriter::class)]
class PortalAttemptWriterTest extends TestCase {

	private ObjectService&MockObject $objects;

	private TransitionEngine&MockObject $transitions;

	private PortalAttemptWriter $writer;

	private PortalLearner $learner;

	private IUser&MockObject $user;

	protected function setUp(): void {
		$this->objects     = $this->createMock(ObjectService::class);
		$this->transitions = $this->createMock(TransitionEngine::class);
		$this->user        = $this->createMock(IUser::class);
		$this->learner     = new PortalLearner(profileRef: 'profile-1', ncUserId: 'pupil', tenantId: 't1', user: $this->user);
		$this->writer      = new PortalAttemptWriter($this->objects, $this->transitions);

		// runAs hands back what the operation returns, as OpenRegister does.
		$this->objects->method('runAs')->willReturnCallback(
			fn (IUser $user, callable $operation) => $operation()
		);
	}//end setUp()

	public function testCreateAttemptSavesInTheAssessmentResultSchemaAsThePupil(): void {
		$this->objects->expects($this->once())->method('runAs')->with($this->user, $this->anything());
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) {
				$this->assertSame(['status' => 'started'], $object);
				$this->assertSame('learniq', $options->target->register);
				$this->assertSame('assessment-result', $options->target->schema);
				$this->assertNull($options->uuid);
				return OrEntityFactory::make(['status' => 'started'], 'assessment-result', 'learniq', 'new-uuid');
			}
		);

		$created = $this->writer->createAttempt($this->learner, ['status' => 'started']);

		$this->assertSame('started', $created['status']);
		$this->assertSame('new-uuid', $created['id']);
	}//end testCreateAttemptSavesInTheAssessmentResultSchemaAsThePupil()

	public function testSaveAttemptUpdatesThatUuidAndDropsTheSelfBlock(): void {
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) {
				$this->assertSame(['status' => 'answered'], $object, 'the @self block is not written back');
				$this->assertSame('attempt-9', $options->uuid);
				$this->assertSame('assessment-result', $options->target->schema);
				return OrEntityFactory::make($object, 'assessment-result');
			}
		);

		$this->writer->saveAttempt($this->learner, 'attempt-9', ['status' => 'answered', '@self' => ['id' => 'x']]);
	}//end testSaveAttemptUpdatesThatUuidAndDropsTheSelfBlock()

	public function testFireSubmitRunsTheSubmitTransitionAsThePupil(): void {
		$this->objects->expects($this->once())->method('runAs')->with($this->user, $this->anything());
		$this->transitions->expects($this->once())->method('transition')
			->with('attempt-9', 'submit')
			->willReturn(OrEntityFactory::make([], 'assessment-result'));

		$this->writer->fireSubmit($this->learner, 'attempt-9');
	}//end testFireSubmitRunsTheSubmitTransitionAsThePupil()
}//end class
