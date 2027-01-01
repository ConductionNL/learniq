<?php

/**
 * Learniq AiProcessingDisclosureController unit tests.
 *
 * Coverage for sovereign-ai-guarantee tasks.md#3.2: the disclosure endpoint
 * composes Hermiq's agentaifeature register, the scholiq-ai-features AVG
 * carrier, and the locality/policy verdict — and degrades gracefully (never
 * errors) when Hermiq is absent.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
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
 * @spec openspec/specs/ai-locality-guarantee/spec.md#requirement-the-system-shall-compose-an-ai-processing-disclosure-a-school-can-hand-to-its-dpo
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\OpenRegister\Service\ObjectService;
use OCA\Learniq\Controller\AiProcessingDisclosureController;
use OCA\Learniq\Service\AiLocalityClassifier;
use OCA\Learniq\Service\SovereigntyPolicyService;
use OCP\App\IAppManager;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for AiProcessingDisclosureController::index().
 */
class AiProcessingDisclosureControllerTest extends TestCase {

	/**
	 * An unauthenticated caller is rejected before any composition happens.
	 *
	 * @return void
	 */
	public function testUnauthenticatedCallerIsRejected(): void {
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('findAll');

		$controller = $this->buildController(userSession: $userSession, objectService: $objectService);
		$response = $controller->index();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testUnauthenticatedCallerIsRejected()

	/**
	 * When Hermiq is installed with a registered feature, the response
	 * composes the feature's DPO/lifecycle state, the AVG processing-activity
	 * fields, and the locality verdict.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-locality-guarantee/spec.md#scenario-the-disclosure-page-lists-every-hermiq-governed-feature-with-its-locality-verdict
	 */
	public function testComposesHermiqFeatureAvgCarrierAndLocalityVerdict(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->with('hermiq')->willReturn(true);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) {
				if (($config['filters']['schema'] ?? null) === 'agentaifeature') {
					return [
						[
							'slug' => 'assessment-ai-proctor-review',
							'name' => 'Assessment AI Proctor Review',
							'riskCategory' => 'high',
							'lifecycle' => 'enabled',
						],
					];
				}

				// SovereigntyPolicy lookup — none set.
				return [];
			}
		);

		$classifier = $this->createMock(AiLocalityClassifier::class);
		$classifier->method('classifyActiveProvider')->willReturn(
			['locality' => 'third-country', 'verified' => true, 'evidence' => 'openai, host-locked']
		);

		$policyService = $this->createMock(SovereigntyPolicyService::class);
		$policyService->method('currentPolicy')->willReturn('eu-hosted-allowed');
		$policyService->method('isCompliant')->with('third-country', true)->willReturn(false);

		$controller = $this->buildController(
			appManager: $appManager,
			objectService: $objectService,
			classifier: $classifier,
			policyService: $policyService
		);

		$response = $controller->index();
		$data = $response->getData();

		self::assertTrue($data['hermiqInstalled']);
		self::assertCount(1, $data['features']);
		self::assertSame('assessment-ai-proctor-review', $data['features'][0]['slug']);
		self::assertSame('enabled', $data['features'][0]['lifecycle']);
		self::assertSame('third-country', $data['features'][0]['locality']);
		self::assertTrue($data['features'][0]['verified']);
		self::assertFalse($data['features'][0]['policyCompliant']);
		self::assertSame('violates', $data['features'][0]['verdict']);
		self::assertArrayHasKey('aiProcessingActivity', $data['features'][0]);
		self::assertSame('scholiq-ai-features', $data['features'][0]['aiProcessingActivity']['code']);

	}//end testComposesHermiqFeatureAvgCarrierAndLocalityVerdict()

	/**
	 * The school's own text comes back with the composed facts: the
	 * introduction and contact as `disclosureText`, and each feature carries
	 * the explanation the school wrote for its slug as `note`, so a page can
	 * show it beside the feature without reading a second record. Empty notes
	 * and empty fields read as null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-locality-guarantee/spec.md#scenario-an-admin-explains-a-feature-in-the-schools-own-words
	 */
	public function testTheSchoolsTextAndFeatureNotesComeWithTheFacts(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->with('hermiq')->willReturn(true);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) {
				$schema = ($config['filters']['schema'] ?? null);
				if ($schema === 'agentaifeature') {
					return [
						['slug' => 'assessment-ai-proctor-review', 'name' => 'Proctor review', 'lifecycle' => 'enabled'],
						['slug' => 'tutor-chat', 'name' => 'Tutor chat', 'lifecycle' => 'enabled'],
						['slug' => 'essay-feedback', 'name' => 'Essay feedback', 'lifecycle' => 'disabled'],
					];
				}

				if ($schema === 'ai-disclosure-text') {
					return [
						[
							'id' => 'text-1',
							'introduction' => 'We use AI only where it helps you learn.',
							'contact' => '   ',
							'featureNotes' => [
								'assessment-ai-proctor-review' => 'A teacher checks every flag.',
								'tutor-chat' => '',
							],
						],
					];
				}

				return [];
			}
		);

		$classifier = $this->createMock(AiLocalityClassifier::class);
		$classifier->method('classifyActiveProvider')->willReturn(
			['locality' => 'eu', 'verified' => true, 'evidence' => 'mistral, eu-hosted']
		);

		$policyService = $this->createMock(SovereigntyPolicyService::class);
		$policyService->method('currentPolicy')->willReturn('eu-hosted-allowed');
		$policyService->method('isCompliant')->willReturn(true);

		$data = $this->buildController(
			appManager: $appManager,
			objectService: $objectService,
			classifier: $classifier,
			policyService: $policyService
		)->index()->getData();

		self::assertSame(
			[
				'id' => 'text-1',
				'introduction' => 'We use AI only where it helps you learn.',
				'contact' => null,
				'featureNotes' => ['assessment-ai-proctor-review' => 'A teacher checks every flag.'],
			],
			$data['disclosureText']
		);
		self::assertSame(
			['A teacher checks every flag.', null, null],
			array_column($data['features'], 'note')
		);
		// A verified locality that meets the policy reads as compliant.
		self::assertSame(['compliant', 'compliant', 'compliant'], array_column($data['features'], 'verdict'));
		// A reader without an editor role gets no Explain action on any row.
		self::assertSame([false, false, false], array_column($data['features'], 'mayExplain'));

		$roles = $this->createMock(DashboardRoleServiceInterface::class);
		$roles->method('resolvePrimaryRole')->willReturn('compliance-officer');
		$asEditor = $this->buildController(
			appManager: $appManager,
			objectService: $objectService,
			classifier: $classifier,
			policyService: $policyService,
			roles: $roles
		)->index()->getData();
		self::assertSame([true, true, true], array_column($asEditor['features'], 'mayExplain'));

	}//end testTheSchoolsTextAndFeatureNotesComeWithTheFacts()

	/**
	 * Only an admin or a compliance officer is told it may edit, so the page
	 * draws the edit controls for them alone; a student or a teacher is not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-locality-guarantee/spec.md#scenario-a-reader-cannot-edit
	 */
	public function testOnlyAnAdminOrComplianceOfficerMayEdit(): void {
		$canEdit = [];
		foreach (['admin', 'compliance-officer', 'learner', 'instructor'] as $role) {
			$roles = $this->createMock(DashboardRoleServiceInterface::class);
			$roles->method('resolvePrimaryRole')->willReturn($role);
			$objectService = $this->createMock(ObjectService::class);
			$objectService->method('findAll')->willReturn([]);
			$classifier = $this->createMock(AiLocalityClassifier::class);
			$classifier->method('classifyActiveProvider')->willReturn(['locality' => 'eu', 'verified' => true, 'evidence' => '']);

			$canEdit[$role] = $this->buildController(
				objectService: $objectService,
				classifier: $classifier,
				roles: $roles
			)->index()->getData()['canEdit'];
		}

		self::assertSame(['admin' => true, 'compliance-officer' => true, 'learner' => false, 'instructor' => false], $canEdit);

		$roles = $this->createMock(DashboardRoleServiceInterface::class);
		$roles->method('resolvePrimaryRole')->willReturn('admin');
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			static fn (array $config): array => ($config['filters']['schema'] === 'sovereignty-policy') ? [['id' => 'policy-1', 'policy' => 'eu-hosted-allowed']] : []
		);
		$classifier = $this->createMock(AiLocalityClassifier::class);
		$classifier->method('classifyActiveProvider')->willReturn(['locality' => 'eu', 'verified' => true, 'evidence' => '']);

		$may = $this->buildController(objectService: $objectService, classifier: $classifier, roles: $roles)->index()->getData()['may'];
		self::assertSame(['createPolicy' => false, 'editPolicy' => true, 'createText' => true, 'editText' => false], $may);

	}//end testOnlyAnAdminOrComplianceOfficerMayEdit()

	/**
	 * An unverified locality is surfaced as `verified: false` — never masked
	 * as compliant regardless of the school's policy tier — so the frontend
	 * badge logic has the raw signal it needs to never render green.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-locality-guarantee/spec.md#scenario-an-unverified-locality-never-renders-as-compliant
	 */
	public function testUnverifiedLocalitySurfacedAsUnverifiedEvenUnderPermissivePolicy(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->with('hermiq')->willReturn(true);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			function (array $config) {
				if (($config['filters']['schema'] ?? null) === 'agentaifeature') {
					return [['slug' => 'assessment-ai-proctor-review', 'name' => 'x', 'lifecycle' => 'enabled']];
				}

				return [];
			}
		);

		$classifier = $this->createMock(AiLocalityClassifier::class);
		$classifier->method('classifyActiveProvider')->willReturn(
			['locality' => 'unverified', 'verified' => false, 'evidence' => 'ollama']
		);

		$policyService = $this->createMock(SovereigntyPolicyService::class);
		$policyService->method('currentPolicy')->willReturn('third-country-allowed');
		// The feature IS allowed to run under this permissive tier...
		$policyService->method('isCompliant')->with('unverified', false)->willReturn(true);

		$controller = $this->buildController(
			appManager: $appManager,
			objectService: $objectService,
			classifier: $classifier,
			policyService: $policyService
		);

		$data = $controller->index()->getData();

		// ...but the locality itself is still reported as unverified, not
		// upgraded to a compliant-looking value.
		self::assertSame('unverified', $data['features'][0]['locality']);
		self::assertFalse($data['features'][0]['verified']);
		// The verdict the page shows is unverified, never compliant, even
		// though the permissive policy would let the feature run.
		self::assertSame('unverified', $data['features'][0]['verdict']);

	}//end testUnverifiedLocalitySurfacedAsUnverifiedEvenUnderPermissivePolicy()

	/**
	 * Hermiq not installed degrades to an empty feature list — never an
	 * error — while still returning the school's own SovereigntyPolicy.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-locality-guarantee/spec.md#scenario-hermiq-absent-degrades-gracefully
	 * @spec openspec/specs/platform-properties/spec.md#scenario-the-disclosure-without-ai
	 */
	public function testHermiqAbsentReturnsEmptyFeatureListNotError(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->with('hermiq')->willReturn(false);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([]);

		$classifier = $this->createMock(AiLocalityClassifier::class);
		$classifier->method('classifyActiveProvider')->willReturn(
			['locality' => 'unverified', 'verified' => false, 'evidence' => 'Hermiq is not installed.']
		);

		$policyService = $this->createMock(SovereigntyPolicyService::class);
		$policyService->method('currentPolicy')->willReturn('eu-hosted-allowed');
		$policyService->method('isCompliant')->willReturn(false);

		$controller = $this->buildController(
			appManager: $appManager,
			objectService: $objectService,
			classifier: $classifier,
			policyService: $policyService
		);

		$response = $controller->index();
		$data = $response->getData();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertFalse($data['hermiqInstalled']);
		self::assertSame([], $data['features']);
		self::assertSame('eu-hosted-allowed', $data['sovereigntyPolicy']['policy']);

	}//end testHermiqAbsentReturnsEmptyFeatureListNotError()

	/**
	 * A Hermiq read failure degrades to an empty feature list rather than
	 * propagating the exception.
	 *
	 * @return void
	 */
	public function testHermiqReadFailureDegradesToEmptyFeatureList(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->with('hermiq')->willReturn(true);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willThrowException(new \RuntimeException('cross-app read failed'));

		$classifier = $this->createMock(AiLocalityClassifier::class);
		$classifier->method('classifyActiveProvider')->willReturn(
			['locality' => 'unverified', 'verified' => false, 'evidence' => 'x']
		);

		$policyService = $this->createMock(SovereigntyPolicyService::class);
		$policyService->method('currentPolicy')->willReturn('eu-hosted-allowed');
		$policyService->method('isCompliant')->willReturn(false);

		$controller = $this->buildController(
			appManager: $appManager,
			objectService: $objectService,
			classifier: $classifier,
			policyService: $policyService
		);

		$response = $controller->index();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame([], $response->getData()['features']);

	}//end testHermiqReadFailureDegradesToEmptyFeatureList()

	/**
	 * Build a controller with the given (or default-mocked) collaborators.
	 *
	 * @param IUserSession|null $userSession User session mock.
	 * @param IAppManager|null $appManager App manager mock.
	 * @param ObjectService|null $objectService OR object service mock.
	 * @param AiLocalityClassifier|null $classifier Locality classifier mock.
	 * @param SovereigntyPolicyService|null $policyService Policy service mock.
	 * @param DashboardRoleServiceInterface|null $roles Primary role mock.
	 *
	 * @return AiProcessingDisclosureController
	 */
	private function buildController(
		?IUserSession $userSession = null,
		?IAppManager $appManager = null,
		?ObjectService $objectService = null,
		?AiLocalityClassifier $classifier = null,
		?SovereigntyPolicyService $policyService = null,
		?DashboardRoleServiceInterface $roles = null,
	): AiProcessingDisclosureController {
		if ($userSession === null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('compliance-officer-1');

			$userSession = $this->createMock(IUserSession::class);
			$userSession->method('getUser')->willReturn($user);
		}

		$appManager ??= $this->createMock(IAppManager::class);
		$objectService ??= $this->createMock(ObjectService::class);
		$classifier ??= $this->createMock(AiLocalityClassifier::class);
		$policyService ??= $this->createMock(SovereigntyPolicyService::class);

		return new AiProcessingDisclosureController(
			$this->createMock(IRequest::class),
			$userSession,
			$appManager,
			$objectService,
			$classifier,
			$policyService,
			$this->createMock(LoggerInterface::class),
			$roles ?? $this->createMock(DashboardRoleServiceInterface::class)
		);

	}//end buildController()
}//end class
