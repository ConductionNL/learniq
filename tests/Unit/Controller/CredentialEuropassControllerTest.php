<?php

/**
 * Learniq CredentialEuropassController unit tests.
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
 * @spec openspec/specs/certification/spec.md#requirement-a-learner-downloads-their-certificate-for-europass
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\CredentialEuropassController;
use OCA\Learniq\Service\CredentialLearner;
use OCA\Learniq\Service\EuropassIssuer;
use OCA\Learniq\Service\LearnerRefResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Who may download, and the one-time backfill.
 */
class CredentialEuropassControllerTest extends TestCase {

	/**
	 * P. Ganpat's LearnerProfile uuid: what Credential.learnerId holds.
	 */
	private const GANPAT_PROFILE = '6f1c2a3b-4d5e-4f60-8a7b-9c0d1e2f3a4b';

	/**
	 * Stored credentials by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $credentials = [];

	/**
	 * Saves received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saves = [];

	/**
	 * The controller for one caller.
	 *
	 * @param string                    $userId    The caller.
	 * @param array<int, string>        $groups    The caller's groups.
	 * @param bool                      $signedIn  Whether anyone is signed in.
	 * @param array<string, mixed>|null $payload   What the Europass issuer builds, null when it cannot sign.
	 * @param bool                      $saveFails Whether the save throws.
	 *
	 * @return CredentialEuropassController
	 */
	private function controller(
		string $userId,
		array $groups = [],
		bool $signedIn = true,
		?array $payload = ['id' => 'urn:uuid:cred-old', 'proof' => ['jws' => 'a..b']],
		bool $saveFails = false
	): CredentialEuropassController {
		$this->credentials = [
			'cred-1' => ['id' => 'cred-1', 'learnerId' => self::GANPAT_PROFILE, 'learnerUserId' => 'p.ganpat', 'courseId' => 'c-1', 'issuedAt' => '2026-06-30T12:00:00+00:00', 'lifecycle' => 'issued', 'edciPayload' => ['id' => 'urn:uuid:cred-1', 'proof' => ['jws' => 'x..y']]],
			'cred-legacy' => ['id' => 'cred-legacy', 'learnerId' => self::GANPAT_PROFILE, 'courseId' => 'c-1', 'issuedAt' => '2026-05-01T12:00:00+00:00', 'lifecycle' => 'issued', 'edciPayload' => ['id' => 'urn:uuid:cred-legacy', 'proof' => ['jws' => 'x..y']]],
			'cred-old' => ['id' => 'cred-old', 'learnerId' => self::GANPAT_PROFILE, 'learnerUserId' => 'p.ganpat', 'kind' => 'certificate', 'lifecycle' => 'issued', 'edciPayload' => null],
			'cred-revoked' => ['id' => 'cred-revoked', 'learnerId' => self::GANPAT_PROFILE, 'learnerUserId' => 'p.ganpat', 'lifecycle' => 'revoked', 'edciPayload' => null],
		];
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null): ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ($schema === 'course' && $id === 'c-1') {
					return OrEntityFactory::make(['id' => 'c-1', 'code' => 'MDB 2026'], 'course');
				}

				if ($schema === 'learner-profile' && $id === self::GANPAT_PROFILE) {
					return OrEntityFactory::make(['id' => self::GANPAT_PROFILE, 'ncUserId' => 'p.ganpat', 'lifecycle' => 'active'], 'learner-profile');
				}

				if ($schema === 'credential' && isset($this->credentials[(string)$id]) === true) {
					return OrEntityFactory::make($this->credentials[(string)$id], 'credential');
				}

				throw new DoesNotExistException('gone');
			}
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use ($saveFails): ObjectEntity {
				if ($saveFails === true) {
					throw new \RuntimeException('locked');
				}

				$extend = $options->extend ?? [];
				$register = $options->target->register;
				$schema = $options->target->schema;
				$uuid = $options->uuid;
				$this->saves[] = ['uuid' => $uuid, 'object' => $object];
				return OrEntityFactory::make($object, (string)$schema);
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($userId);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(false);
		$groupManager->method('isInGroup')->willReturnCallback(static fn (string $uid, string $group): bool => in_array($group, $groups, true));
		$europass = $this->createMock(EuropassIssuer::class);
		$europass->method('payloadFor')->willReturn($payload);

		return new CredentialEuropassController(
			request: $this->createMock(IRequest::class),
			userSession: $session,
			groupManager: $groupManager,
			objectService: $objects,
			europass: $europass,
			learners: new CredentialLearner(profiles: new LearnerRefResolver(objectService: $objects))
		);
	}//end controller()

	/**
	 * The learner downloads their own form as a JSON-LD file named after the
	 * course code and date; HR may too.
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-a-learner-saves-a-certificate-to-their-europass-profile
	 */
	public function testTheLearnerAndStaffDownload(): void {
		$response = $this->controller(userId: 'p.ganpat')->download(id: 'cred-1');

		self::assertInstanceOf(DataDownloadResponse::class, $response);
		$headers = (new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers'))->getValue($response);
		self::assertSame('application/ld+json', $headers['Content-Type']);
		self::assertStringContainsString('europass-MDB-2026-2026-06-30.jsonld', $headers['Content-Disposition']);
		self::assertSame('urn:uuid:cred-1', json_decode($response->render(), true)['id']);
		self::assertInstanceOf(DataDownloadResponse::class, $this->controller(userId: 'hr-1', groups: ['hr'])->download(id: 'cred-1'));
	}//end testTheLearnerAndStaffDownload()

	/**
	 * Without a session the download is unauthorized; an unknown credential
	 * is not found; a credential without a known course is named after the
	 * credential and its date only.
	 *
	 * @return void
	 */
	public function testEveryOtherDownloadOutcome(): void {
		$controller = $this->controller(userId: 'p.ganpat');
		$noSession = $this->createMock(IUserSession::class);
		$noSession->method('getUser')->willReturn(null);
		$anonymous = new CredentialEuropassController(
			request: $this->createMock(IRequest::class),
			userSession: $noSession,
			groupManager: $this->createMock(IGroupManager::class),
			objectService: $this->createMock(ObjectService::class),
			europass: $this->createMock(EuropassIssuer::class),
			learners: new CredentialLearner(profiles: new LearnerRefResolver(objectService: $this->createMock(ObjectService::class)))
		);

		$unauthorized = $anonymous->download(id: 'cred-1');
		self::assertSame([401, ['error' => 'unauthorized']], [$unauthorized->getStatus(), $unauthorized->getData()]);
		$missing = $controller->download(id: 'no-such-credential');
		self::assertSame([404, ['error' => 'not_found']], [$missing->getStatus(), $missing->getData()]);

		$controller = $this->controller(userId: 'hr-1', groups: ['hr']);
		$this->credentials['cred-1'] = ['id' => 'cred-1', 'learnerUserId' => 'p.ganpat', 'courseId' => 'c-gone', 'issuedAt' => '', 'edciPayload' => ['id' => 'urn:uuid:x/ü']];
		$response = $controller->download(id: 'cred-1');
		$headers = (new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers'))->getValue($response);
		self::assertStringContainsString('europass-credential.jsonld', $headers['Content-Disposition']);
		self::assertSame("{\n    \"id\": \"urn:uuid:x/ü\"\n}", $response->render());
	}//end testEveryOtherDownloadOutcome()

	/**
	 * A learner downloads their own credential: its learnerId is their
	 * LearnerProfile uuid and learnerUserId their user id. Red on development,
	 * which compared learnerId with the user id and so refused every learner.
	 *
	 * @return void
	 */
	public function testALearnerDownloadsTheirOwnCredential(): void {
		$response = $this->controller(userId: 'p.ganpat')->download(id: 'cred-1');

		self::assertInstanceOf(DataDownloadResponse::class, $response);
		self::assertSame('urn:uuid:cred-1', json_decode($response->render(), true)['id']);
	}//end testALearnerDownloadsTheirOwnCredential()

	/**
	 * A row written before learnerUserId existed is matched through the
	 * profile its learnerId names; another learner is still refused.
	 *
	 * @return void
	 */
	public function testALegacyRowIsMatchedThroughTheProfile(): void {
		self::assertInstanceOf(DataDownloadResponse::class, $this->controller(userId: 'p.ganpat')->download(id: 'cred-legacy'));
		self::assertSame(404, $this->controller(userId: 's.jansen')->download(id: 'cred-legacy')->getStatus());
	}//end testALegacyRowIsMatchedThroughTheProfile()

	/**
	 * Another learner, and a credential without a form, get 404.
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-another-learner-cannot-download-it
	 */
	public function testAnotherLearnerGetsNotFound(): void {
		self::assertSame(404, $this->controller(userId: 's.jansen')->download(id: 'cred-1')->getStatus());
		self::assertSame(404, $this->controller(userId: 'p.ganpat')->download(id: 'cred-old')->getStatus());
	}//end testAnotherLearnerGetsNotFound()

	/**
	 * HR creates the form once; a learner cannot; a revoked credential and a
	 * second run are refused.
	 *
	 * @return void
	 * @spec   openspec/specs/certification/spec.md#scenario-an-hr-officer-backfills-an-old-certificate
	 */
	public function testStaffBackfillOnceAndNeverForARevokedCredential(): void {
		self::assertSame(404, $this->controller(userId: 'p.ganpat')->create(id: 'cred-old')->getStatus());
		self::assertSame([], $this->saves);

		$hr = $this->controller(userId: 'hr-1', groups: ['hr']);
		self::assertSame(200, $hr->create(id: 'cred-old')->getStatus());
		self::assertSame('cred-old', $this->saves[0]['uuid']);
		self::assertSame('urn:uuid:cred-old', $this->saves[0]['object']['edciPayload']['id']);

		self::assertSame(422, $hr->create(id: 'cred-revoked')->getStatus());
		self::assertSame(409, $hr->create(id: 'cred-1')->getStatus());
	}//end testStaffBackfillOnceAndNeverForARevokedCredential()
	/**
	 * Nobody signed in is unauthorized; an empty id is not found; a credential
	 * the issuer cannot sign is refused; a failed save answers 500.
	 *
	 * @return void
	 */
	public function testEveryOtherBackfillOutcome(): void {
		self::assertSame(401, $this->controller(userId: 'hr-1', groups: ['hr'], signedIn: false)->create(id: 'cred-old')->getStatus());
		self::assertSame(404, $this->controller(userId: 'hr-1', groups: ['hr'])->create(id: '')->getStatus());

		$unsigned = $this->controller(userId: 'hr-1', groups: ['hr'], payload: null)->create(id: 'cred-old');
		self::assertSame(422, $unsigned->getStatus());
		self::assertSame(['error' => 'cannot_sign'], $unsigned->getData());

		$failed = $this->controller(userId: 'hr-1', groups: ['hr'], saveFails: true)->create(id: 'cred-old');
		self::assertSame(500, $failed->getStatus());
		self::assertSame(['error' => 'save_failed'], $failed->getData());
		self::assertSame([], $this->saves);
	}//end testEveryOtherBackfillOutcome()
}//end class
