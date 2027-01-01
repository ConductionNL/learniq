<?php

/**
 * Learniq TenantSignatureAction unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Lifecycle\Action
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle\Action;

use OCA\Learniq\Lifecycle\Action\TenantSignatureAction;
use OCA\OpenRegister\Lifecycle\LifecycleActionContext;
use OCA\OpenRegister\Lifecycle\LifecycleActionInterface;
use OCA\OpenRegister\Service\TenantKeyService;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The signing half of Attestation.sign, BsaWarning.issue and BsaDecision.decide
 * (learniq#983): the guards only check, this action writes `signature` and
 * `signingKeyId` onto the object OpenRegister saves.
 */
class TenantSignatureActionTest extends TestCase {

	/**
	 * The object as OpenRegister's LifecycleActionListener hands it to the action.
	 *
	 * @return array<string,mixed>
	 */
	private function objectData(): array {
		return [
			'id' => 'attestation-1',
			'learnerId' => 'learner-7',
			'lessonId' => 'lesson-3',
			'score' => 88,
			'nested' => ['b' => 2, 'a' => 1],
			'tenant_id' => 'tenant-a',
			'lifecycle' => 'signed',
		];
	}//end objectData()

	/**
	 * Build the action over a tenant key service answering the given key.
	 *
	 * @param string $key The tenant key to answer.
	 *
	 * @return TenantSignatureAction
	 */
	private function makeAction(string $key): TenantSignatureAction {
		$tenantKeyService = $this->createMock(TenantKeyService::class);
		$tenantKeyService->method('getCurrentTenantKey')->with('tenant-a')->willReturn($key);

		return new TenantSignatureAction($tenantKeyService);
	}//end makeAction()

	/**
	 * OpenRegister's action registry refuses a handler without the interface.
	 *
	 * @return void
	 */
	public function testImplementsTheOpenRegisterActionInterface(): void {
		$this->assertInstanceOf(LifecycleActionInterface::class, $this->makeAction('k'));
	}//end testImplementsTheOpenRegisterActionInterface()

	/**
	 * The returned object carries the HMAC over the canonical payload and the key fingerprint.
	 *
	 * @return void
	 * @spec   openspec/specs/study-progress/spec.md#scenario-issued-warning-carries-a-verifiable-signature
	 */
	public function testSignatureAndKeyIdEndUpOnTheSavedObject(): void {
		$result = $this->makeAction('super-secret-key')->execute(
			new LifecycleActionContext(
				objectData: $this->objectData(),
				previousData: [],
				parameters: [],
				actionName: TenantSignatureAction::class
			)
		);

		$canonical = [
			'id' => 'attestation-1',
			'learnerId' => 'learner-7',
			'lessonId' => 'lesson-3',
			'nested' => ['a' => 1, 'b' => 2],
			'score' => 88,
			'tenant_id' => 'tenant-a',
		];
		ksort($canonical);
		$expected = hash_hmac('sha256', (string)json_encode($canonical, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'super-secret-key');

		$this->assertSame($expected, $result['signature']);
		$this->assertSame(substr(hash('sha256', 'super-secret-key'), 0, 16), $result['signingKeyId']);
		$this->assertSame('signed', $result['lifecycle']);
		$this->assertSame('learner-7', $result['learnerId']);
	}//end testSignatureAndKeyIdEndUpOnTheSavedObject()

	/**
	 * A revocation reason is not part of what is signed, so a revoked record's signature still verifies.
	 *
	 * @return void
	 */
	public function testARevocationReasonIsLeftOutOfTheSignature(): void {
		$action = $this->makeAction('super-secret-key');
		$context = static fn (array $data): LifecycleActionContext => new LifecycleActionContext(
			objectData: $data,
			previousData: [],
			parameters: [],
			actionName: TenantSignatureAction::class
		);

		$plain = $action->execute($context($this->objectData()));
		$withReason = $action->execute($context($this->objectData() + ['revocationReason' => 'Signed for the wrong course']));

		$this->assertSame($plain['signature'], $withReason['signature']);
	}//end testARevocationReasonIsLeftOutOfTheSignature()

	/**
	 * A negative study decision is signed on decide and keeps the credits and
	 * warnings it rests on: the decided record stores 38 against 45 and [w1],
	 * and a later change to any of them breaks the signature.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/study-progress/spec.md#requirement-a-decided-study-decision-keeps-the-credits-and-warnings-it-rests-on
	 * @spec openspec/specs/study-progress/spec.md#scenario-a-coordinator-records-a-negative-decision
	 */
	public function testADecidedStudyDecisionKeepsItsCreditsAndWarnings(): void {
		$json     = (string)file_get_contents(filename: __DIR__.'/../../../../lib/Settings/learniq_register.json');
		$register = json_decode(json: $json, associative: true);
		$decide   = $register['components']['schemas']['BsaDecision']['x-openregister-lifecycle']['transitions']['decide'];
		$this->assertSame(expected: 'decided', actual: $decide['to']);
		$this->assertContains(needle: ['action' => TenantSignatureAction::class], haystack: $decide['actions']);

		$decision = [
			'id' => 'decision-daan',
			'learnerId' => 'daan',
			'outcome' => 'negative',
			'ectsAchieved' => 38,
			'ectsNormRequired' => 45,
			'warningIds' => ['w1'],
			'tenant_id' => 'tenant-a',
			'lifecycle' => 'decided',
		];
		$action   = $this->makeAction(key: 'super-secret-key');
		$context  = static fn (array $data): LifecycleActionContext => new LifecycleActionContext(
			objectData: $data,
			previousData: [],
			parameters: [],
			actionName: TenantSignatureAction::class
		);
		$decided  = $action->execute(context: $context($decision));

		$this->assertSame(expected: 38, actual: $decided['ectsAchieved']);
		$this->assertSame(expected: 45, actual: $decided['ectsNormRequired']);
		$this->assertSame(expected: ['w1'], actual: $decided['warningIds']);
		$this->assertNotEmpty(actual: $decided['signature']);

		foreach (['ectsAchieved' => 45, 'ectsNormRequired' => 38, 'warningIds' => []] as $field => $changed) {
			$tampered = array_merge($decision, [$field => $changed]);
			$this->assertNotSame(
				expected: $decided['signature'],
				actual: $action->execute(context: $context($tampered))['signature'],
				message: $field.' is part of the signed payload'
			);
		}
	}//end testADecidedStudyDecisionKeepsItsCreditsAndWarnings()

	/**
	 * Stale signature fields and the lifecycle value do not change the digest.
	 *
	 * @return void
	 */
	public function testSignatureIsStableUnderItsOwnFields(): void {
		$action = $this->makeAction('k');
		$first = $action->execute(
			new LifecycleActionContext(
				objectData: $this->objectData(),
				previousData: [],
				parameters: [],
				actionName: TenantSignatureAction::class
			)
		)['signature'];

		$withSelf = $this->objectData();
		$withSelf['signature'] = 'stale';
		$withSelf['signingKeyId'] = 'stale-key';
		$withSelf['lifecycle'] = 'drafted';

		$this->assertSame($first, $action->execute(
			new LifecycleActionContext(
				objectData: $withSelf,
				previousData: [],
				parameters: [],
				actionName: TenantSignatureAction::class
			)
		)['signature']);
	}//end testSignatureIsStableUnderItsOwnFields()

	/**
	 * Without a tenant key the action throws instead of saving an unsigned object.
	 *
	 * @return void
	 */
	public function testMissingTenantKeyThrows(): void {
		$this->expectException(RuntimeException::class);

		$this->makeAction('')->execute(
			new LifecycleActionContext(
				objectData: $this->objectData(),
				previousData: [],
				parameters: [],
				actionName: TenantSignatureAction::class
			)
		);
	}//end testMissingTenantKeyThrows()
}//end class
