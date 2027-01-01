<?php

/**
 * Tests for LearningPlanSignatureGuard against an OpenRegister-faithful store.
 *
 * The guard reads three things: the plan template's required signer roles, the
 * signatures on this plan version, and the learner's LearnerProfile.parentIds
 * to verify parent co-signs. Two of those lookups asked OpenRegister for
 * properties the schemas do not declare (`uuid` on LearningPlanTemplate,
 * `learnerId` on LearnerProfile), which OpenRegister answers with no rows. The
 * store below answers the same way, so these tests fail on that code.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Lifecycle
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
 * @spec openspec/specs/learning-plan/spec.md#requirement-parent-co-signs-are-verified-against-the-learners-profile-found-on-ncuserid
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Lifecycle;

use OCA\Learniq\Lifecycle\LearningPlanSignatureGuard;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\GuardVerdicts;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Tests for LearningPlanSignatureGuard::check().
 */
#[CoversClass(\OCA\Learniq\Lifecycle\LearningPlanSignatureGuard::class)]
class LearningPlanSignatureGuardTest extends TestCase {
	use GuardVerdicts;

	/**
	 * The OpenRegister-faithful store behind the ObjectService double.
	 *
	 * @var RegisterFaithfulStore
	 */
	private RegisterFaithfulStore $store;

	/**
	 * Seed a template requiring a teacher and a parent, and the learner's profile.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new RegisterFaithfulStore();
		$this->store->rows['learning-plan-template'] = [
			['id' => 'template-1', 'tenant_id' => 'tenant-a', 'requiredSignerRoles' => ['teacher', 'parent']],
		];
		$this->store->rows['learner-profile'] = [
			['id' => 'profile-9', 'ncUserId' => 'learner-9', 'tenant_id' => 'tenant-a', 'parentIds' => ['parent-9']],
			['id' => 'profile-1', 'ncUserId' => 'learner-1', 'tenant_id' => 'tenant-a', 'parentIds' => ['parent-1']],
		];
	}//end setUp()

	/**
	 * Build the guard over the store; `ids` narrows the rows before the filters apply.
	 *
	 * @param LoggerInterface|null $logger The logger, or a null logger.
	 *
	 * @return LearningPlanSignatureGuard
	 */
	private function makeGuard(?LoggerInterface $logger = null): LearningPlanSignatureGuard {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				if (isset($config['ids']) === false) {
					return $this->store->findAll($config, $_rbac, $_multitenancy);
				}

				$schema = (string)($config['filters']['schema'] ?? '');
				$narrowed = new RegisterFaithfulStore();
				$narrowed->rows[$schema] = array_values(
					array_filter(
						($this->store->rows[$schema] ?? []),
						static fn (array $row): bool => in_array(($row['id'] ?? null), (array)$config['ids'], true)
					)
				);
				unset($config['ids']);

				return $narrowed->findAll($config, $_rbac, $_multitenancy);
			}
		);

		return new LearningPlanSignatureGuard(objectService: $objectService, logger: ($logger ?? new NullLogger()));
	}//end makeGuard()

	/**
	 * A signature row on plan-1 version 1.
	 *
	 * @param string $role Signer role.
	 * @param string $signerId Signer user id.
	 *
	 * @return array<string, mixed>
	 */
	private function signature(string $role, string $signerId): array {
		return [
			'id' => 'sig-' . $signerId,
			'subjectId' => 'plan-1',
			'subjectVersion' => 1,
			'tenant_id' => 'tenant-a',
			'signerRole' => $role,
			'signerId' => $signerId,
			'assuranceLevel' => 'basic',
		];
	}//end signature()

	/**
	 * The plan being activated.
	 *
	 * @return array<string, mixed>
	 */
	private function plan(): array {
		return [
			'id' => 'plan-1',
			'templateId' => 'template-1',
			'version' => 1,
			'kind' => 'individual',
			'learnerId' => 'learner-1',
			'tenant_id' => 'tenant-a',
		];
	}//end plan()

	/**
	 * A co-sign by a parent on the learner's own profile counts.
	 *
	 * @return void
	 * @spec   openspec/specs/learning-plan/spec.md#scenario-a-co-sign-by-the-learners-parent-activates-the-plan
	 */
	public function testACoSignByAParentOnTheLearnersProfileActivatesThePlan(): void {
		$this->store->rows['signature'] = [
			$this->signature(role: 'teacher', signerId: 'teacher-1'),
			$this->signature(role: 'parent', signerId: 'parent-1'),
		];

		self::assertAllowed($this->makeGuard()->check($this->plan(), 'activate', 'teacher-1'));

		// The parent is looked up on ncUserId, without RBAC: the signer may not read LearnerProfile.
		$profileReads = array_values(
			array_filter(
				$this->store->reads,
				static fn (array $read): bool => ($read['config']['filters']['schema'] ?? null) === 'learner-profile'
			)
		);
		self::assertSame('learner-1', $profileReads[0]['config']['filters']['ncUserId']);
		self::assertFalse($profileReads[0]['rbac']);
	}//end testACoSignByAParentOnTheLearnersProfileActivatesThePlan()

	/**
	 * A co-sign by someone who is a parent of another learner does not count.
	 *
	 * @return void
	 * @spec   openspec/specs/learning-plan/spec.md#scenario-a-co-sign-by-another-pupils-parent-is-refused
	 */
	public function testACoSignByAParentOfAnotherLearnerIsRefused(): void {
		$this->store->rows['signature'] = [
			$this->signature(role: 'teacher', signerId: 'teacher-1'),
			$this->signature(role: 'parent', signerId: 'parent-9'),
		];

		self::assertDenied($this->makeGuard()->check($this->plan(), 'activate', 'teacher-1'));
	}//end testACoSignByAParentOfAnotherLearnerIsRefused()

	/**
	 * The template is found, so its required signers apply: no signatures, no activation.
	 *
	 * @return void
	 * @spec   openspec/specs/learning-plan/spec.md#scenario-a-plan-without-the-required-signatures-stays-in-draft
	 */
	public function testAPlanWithoutSignaturesStaysInDraftWhenTheTemplateRequiresThem(): void {
		$this->store->rows['signature'] = [];

		self::assertDenied($this->makeGuard()->check($this->plan(), 'activate', 'teacher-1'));
	}//end testAPlanWithoutSignaturesStaysInDraftWhenTheTemplateRequiresThem()

	/**
	 * A template that asks for the learner's own signature: a plan signed by the
	 * parent and the coordinator only stays in draft.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#requirement-the-learners-own-signature-is-required-and-counted-when-the-template-asks-for-it
	 * @spec   openspec/specs/learning-plan/spec.md#scenario-a-plan-waits-for-the-learners-own-signature
	 */
	public function testAPlanWaitsForTheLearnersOwnSignature(): void {
		$this->store->rows['learning-plan-template'][0]['requiredSignerRoles'] = ['learner', 'parent', 'coordinator'];
		$this->store->rows['signature'] = [
			$this->signature(role: 'parent', signerId: 'parent-1'),
			$this->signature(role: 'coordinator', signerId: 'coordinator-1'),
		];

		self::assertDenied(verdict: $this->makeGuard()->check(object: $this->plan(), action: 'activate', userId: 'coordinator-1'));
	}//end testAPlanWaitsForTheLearnersOwnSignature()

	/**
	 * Once the learner whose id is the plan's learnerId signs as learner, the
	 * guard counts that signature and the plan may activate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#requirement-the-learners-own-signature-is-required-and-counted-when-the-template-asks-for-it
	 * @spec openspec/specs/learning-plan/spec.md#scenario-the-learner-signs-and-the-plan-can-activate
	 */
	public function testTheLearnersSignatureIsCounted(): void {
		$this->store->rows['learning-plan-template'][0]['requiredSignerRoles'] = ['learner', 'parent', 'coordinator'];
		$this->store->rows['signature'] = [
			$this->signature(role: 'parent', signerId: 'parent-1'),
			$this->signature(role: 'coordinator', signerId: 'coordinator-1'),
			$this->signature(role: 'learner', signerId: 'learner-1'),
		];

		self::assertAllowed(verdict: $this->makeGuard()->check(object: $this->plan(), action: 'activate', userId: 'coordinator-1'));
	}//end testTheLearnersSignatureIsCounted()

	/**
	 * The messages logged at one level.
	 *
	 * @param CapturingLogger $logger The logger.
	 * @param string          $level  The level.
	 *
	 * @return list<string>
	 */
	private static function messagesAt(CapturingLogger $logger, string $level): array {
		return array_values(
			array_map(
				static fn (array $record): string => $record['message'],
				array_filter($logger->records, static fn (array $record): bool => $record['level'] === $level)
			)
		);
	}//end messagesAt()

	/**
	 * A plan without an id is refused before anything is read.
	 *
	 * @return void
	 */
	public function testAPlanWithoutAnIdIsRefusedUnread(): void {
		$logger = new CapturingLogger();
		$plan = $this->plan();
		unset($plan['id']);

		self::assertDenied(verdict: $this->makeGuard(logger: $logger)->check(object: $plan, action: 'activate', userId: 'teacher-1'));
		$this->assertSame(expected: [], actual: $this->store->reads);
		$this->assertSame(
			expected: ['[LearningPlanSignatureGuard] Plan has no id; blocking activation.'],
			actual: self::messagesAt(logger: $logger, level: 'warning')
		);
	}//end testAPlanWithoutAnIdIsRefusedUnread()

	/**
	 * A plan known only by its uuid is checked under that uuid.
	 *
	 * @return void
	 */
	public function testAPlanKnownByUuidIsChecked(): void {
		$plan = $this->plan();
		unset($plan['id']);
		$plan['uuid'] = 'plan-1';
		$this->store->rows['signature'] = [
			$this->signature(role: 'teacher', signerId: 'teacher-1'),
			$this->signature(role: 'parent', signerId: 'parent-1'),
		];

		self::assertAllowed(verdict: $this->makeGuard()->check(object: $plan, action: 'activate', userId: 'teacher-1'));
	}//end testAPlanKnownByUuidIsChecked()

	/**
	 * Without a template there is no co-sign to wait for: the plan activates
	 * without reading the template or any signature.
	 *
	 * @return void
	 */
	public function testAPlanWithoutATemplateActivatesUnsigned(): void {
		foreach ([null, ''] as $templateId) {
			$logger = new CapturingLogger();
			$this->store->reads = [];
			$plan = $this->plan();
			$plan['templateId'] = $templateId;

			self::assertAllowed(verdict: $this->makeGuard(logger: $logger)->check(object: $plan, action: 'activate', userId: 'teacher-1'));
			$this->assertSame(expected: [], actual: $this->store->reads);
			$this->assertSame(
				expected: ['[LearningPlanSignatureGuard] No required signer roles — activating plan {id} v{v}.'],
				actual: self::messagesAt(logger: $logger, level: 'info')
			);
			$this->assertSame(expected: ['id' => 'plan-1', 'v' => 1], actual: $logger->records[0]['context']);
		}
	}//end testAPlanWithoutATemplateActivatesUnsigned()

	/**
	 * A template that is not found requires nobody, and no signature is read.
	 *
	 * @return void
	 */
	public function testAPlanWhoseTemplateIsGoneActivates(): void {
		$plan = $this->plan();
		$plan['templateId'] = 'template-gone';

		self::assertAllowed(verdict: $this->makeGuard()->check(object: $plan, action: 'activate', userId: 'teacher-1'));
		// The template read goes by `ids` through a narrowed store; no signature read reaches this one.
		$this->assertSame(expected: [], actual: $this->store->reads);
	}//end testAPlanWhoseTemplateIsGoneActivates()

	/**
	 * On an `opp` plan a parent's basic signature is not enough: substantial is required.
	 *
	 * @return void
	 */
	public function testAnOppPlanNeedsASubstantialParentSignature(): void {
		$logger = new CapturingLogger();
		$plan = $this->plan();
		$plan['kind'] = 'opp';
		$this->store->rows['signature'] = [
			$this->signature(role: 'teacher', signerId: 'teacher-1'),
			$this->signature(role: 'parent', signerId: 'parent-1'),
		];

		self::assertDenied(verdict: $this->makeGuard(logger: $logger)->check(object: $plan, action: 'activate', userId: 'teacher-1'));
		$refusal = array_values(array_filter($logger->records, static fn (array $record): bool => str_contains($record['message'], '< minimum')));
		$this->assertCount(expectedCount: 1, haystack: $refusal);
		$this->assertSame(
			expected: ['role' => 'parent', 'actual' => 'basic', 'min' => 'substantial', 'id' => 'plan-1', 'v' => 1],
			actual: $refusal[0]['context']
		);

		$this->store->rows['signature'][1]['assuranceLevel'] = 'substantial';
		self::assertAllowed(verdict: $this->makeGuard()->check(object: $plan, action: 'activate', userId: 'teacher-1'));
	}//end testAnOppPlanNeedsASubstantialParentSignature()

	/**
	 * A teacher on an `opp` plan still needs only basic assurance.
	 *
	 * @return void
	 */
	public function testAnOppPlanTeacherNeedsOnlyBasic(): void {
		$plan = $this->plan();
		$plan['kind'] = 'opp';
		$this->store->rows['learning-plan-template'][0]['requiredSignerRoles'] = ['teacher'];
		$this->store->rows['signature'] = [$this->signature(role: 'teacher', signerId: 'teacher-1')];

		self::assertAllowed(verdict: $this->makeGuard()->check(object: $plan, action: 'activate', userId: 'teacher-1'));
	}//end testAnOppPlanTeacherNeedsOnlyBasic()

	/**
	 * A signature with an assurance level the guard does not know counts as none.
	 *
	 * @return void
	 */
	public function testAnUnknownAssuranceLevelCountsAsNone(): void {
		$this->store->rows['signature'] = [
			$this->signature(role: 'teacher', signerId: 'teacher-1'),
			$this->signature(role: 'parent', signerId: 'parent-1'),
		];
		$this->store->rows['signature'][0]['assuranceLevel'] = 'very-high';

		self::assertDenied(verdict: $this->makeGuard()->check(object: $this->plan(), action: 'activate', userId: 'teacher-1'));
	}//end testAnUnknownAssuranceLevelCountsAsNone()

	/**
	 * Of two signatures for one role the stronger counts, whichever came first;
	 * a stronger one replacing a weaker one is logged for review.
	 *
	 * @return void
	 */
	public function testTheStrongerOfTwoSignaturesForARoleCounts(): void {
		$plan = $this->plan();
		$plan['kind'] = 'opp';
		$weak = $this->signature(role: 'parent', signerId: 'parent-1');
		$strong = ['id' => 'sig-parent-1-digid', 'assuranceLevel' => 'substantial'] + $weak;
		$teacher = $this->signature(role: 'teacher', signerId: 'teacher-1');

		$logger = new CapturingLogger();
		$this->store->rows['signature'] = [$teacher, $weak, $strong];
		self::assertAllowed(verdict: $this->makeGuard(logger: $logger)->check(object: $plan, action: 'activate', userId: 'teacher-1'));
		$upgrades = array_values(
			array_filter($logger->records, static fn (array $record): bool => str_contains($record['message'], 'supersedes existing'))
		);
		$this->assertCount(expectedCount: 1, haystack: $upgrades);
		$this->assertSame(expected: 'warning', actual: $upgrades[0]['level']);
		$this->assertSame(expected: ['role' => 'parent', 'old' => 'basic', 'new' => 'substantial'], actual: $upgrades[0]['context']);

		$logger = new CapturingLogger();
		$this->store->rows['signature'] = [$teacher, $strong, $weak];
		self::assertAllowed(verdict: $this->makeGuard(logger: $logger)->check(object: $plan, action: 'activate', userId: 'teacher-1'));
		$this->assertStringNotContainsString(needle: 'supersedes existing', haystack: $logger->dump());
	}//end testTheStrongerOfTwoSignaturesForARoleCounts()
}//end class
