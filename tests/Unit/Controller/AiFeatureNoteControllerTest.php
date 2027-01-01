<?php

/**
 * Learniq AiFeatureNoteController unit tests.
 *
 * The school's explanation of one AI feature is merged into the featureNotes
 * map of its disclosure text, and only the editor roles may write it.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/declarative-pages/spec.md#scenario-a-school-explains-one-ai-feature-from-its-row
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\AiFeatureNoteController;
use OCA\Learniq\Kernel\Contracts\DashboardRoleServiceInterface;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for AiFeatureNoteController::update().
 */
class AiFeatureNoteControllerTest extends TestCase {

	/**
	 * A compliance officer's note is merged into the existing text: the other
	 * features keep their notes and the text's other fields stay.
	 *
	 * @return void
	 */
	public function testMergesTheNoteIntoTheExistingText(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn(
			[
				[
					'id' => 'text-1',
					'introduction' => 'About AI here.',
					'featureNotes' => ['essay-feedback' => 'Old note.', 'grading-hint' => 'Teachers decide.'],
				],
			]
		);

		$saved = [];
		$objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options) use (&$saved) {
				$saved = ['object' => $object, 'uuid' => $options->uuid, 'schema' => $options->target->schema];
				return OrEntityFactory::make($object);
			}
		);

		$response = $this->controller(role: 'compliance-officer', objectService: $objectService)->update(slug: 'essay-feedback', note: '  Staff read every draft.  ');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['slug' => 'essay-feedback', 'note' => 'Staff read every draft.'], $response->getData());
		self::assertSame('text-1', $saved['uuid']);
		self::assertSame('ai-disclosure-text', $saved['schema']);
		self::assertSame('About AI here.', $saved['object']['introduction']);
		self::assertArrayNotHasKey('id', $saved['object']);
		self::assertSame(['grading-hint' => 'Teachers decide.', 'essay-feedback' => 'Staff read every draft.'], $saved['object']['featureNotes']);

	}//end testMergesTheNoteIntoTheExistingText()

	/**
	 * An empty note removes that feature's note and leaves the others.
	 *
	 * @return void
	 */
	public function testAnEmptyNoteRemovesIt(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn(
			[['id' => 'text-1', 'featureNotes' => ['essay-feedback' => 'Old note.', 'grading-hint' => 'Teachers decide.']]]
		);

		$notes = null;
		$objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$notes) {
				$notes = $object['featureNotes'];
				return OrEntityFactory::make($object);
			}
		);

		$response = $this->controller(role: 'admin', objectService: $objectService)->update(slug: 'essay-feedback', note: '');

		self::assertSame(['slug' => 'essay-feedback', 'note' => null], $response->getData());
		self::assertSame(['grading-hint' => 'Teachers decide.'], $notes);

	}//end testAnEmptyNoteRemovesIt()

	/**
	 * Without a text yet, the note creates one with only that note.
	 *
	 * @return void
	 */
	public function testCreatesTheTextWhenThereIsNone(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([]);

		$saved = [];
		$objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options) use (&$saved) {
				$saved = ['object' => $object, 'uuid' => $options->uuid, 'register' => $options->target->register];
				return OrEntityFactory::make($object);
			}
		);

		$response = $this->controller(role: 'admin', objectService: $objectService)->update(slug: 'essay-feedback', note: 'Staff read every draft.');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['featureNotes' => ['essay-feedback' => 'Staff read every draft.']], $saved['object']);
		self::assertNull($saved['uuid']);
		self::assertSame('learniq', $saved['register']);

	}//end testCreatesTheTextWhenThereIsNone()

	/**
	 * A role outside the editors is refused before anything is read or saved.
	 *
	 * @return void
	 */
	public function testATeacherIsRefused(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('findAll');
		$objectService->expects($this->never())->method('saveObject');

		$response = $this->controller(role: 'teacher', objectService: $objectService)->update(slug: 'essay-feedback', note: 'A note.');

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());

	}//end testATeacherIsRefused()

	/**
	 * A caller who is not signed in is refused.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerIsRefused(): void {
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$response = $this->controller(role: 'admin', objectService: $this->createMock(ObjectService::class), userSession: $userSession)->update(slug: 'essay-feedback', note: 'A note.');

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());

	}//end testAnAnonymousCallerIsRefused()

	/**
	 * A slug that is not a feature name, or a note above the schema's limit, is refused unsaved.
	 *
	 * @return void
	 */
	public function testABadSlugOrATooLongNoteIsRefused(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->expects($this->never())->method('saveObject');
		$controller = $this->controller(role: 'admin', objectService: $objectService);

		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->update(slug: '../other', note: 'A note.')->getStatus());
		self::assertSame(Http::STATUS_BAD_REQUEST, $controller->update(slug: 'essay-feedback', note: str_repeat('a', 5001))->getStatus());

	}//end testABadSlugOrATooLongNoteIsRefused()

	/**
	 * A failed save answers a server error with a sentence, not the exception.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsReported(): void {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturn([['id' => 'text-1', 'featureNotes' => []]]);
		$objectService->method('saveObject')->willThrowException(new \RuntimeException('Forbidden by RBAC'));

		$response = $this->controller(role: 'admin', objectService: $objectService)->update(slug: 'essay-feedback', note: 'A note.');

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame(['error' => 'The explanation could not be saved. Try again.'], $response->getData());

	}//end testAFailedSaveIsReported()

	/**
	 * The controller for a signed-in user with the given primary role.
	 *
	 * @param string            $role          The caller's primary role.
	 * @param ObjectService     $objectService The object service mock.
	 * @param IUserSession|null $userSession   A session, or a signed-in one by default.
	 *
	 * @return AiFeatureNoteController
	 */
	private function controller(string $role, ObjectService $objectService, ?IUserSession $userSession=null): AiFeatureNoteController {
		if ($userSession === null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('user-1');
			$userSession = $this->createMock(IUserSession::class);
			$userSession->method('getUser')->willReturn($user);
		}

		$roles = $this->createMock(DashboardRoleServiceInterface::class);
		$roles->method('resolvePrimaryRole')->willReturn($role);

		return new AiFeatureNoteController(
			$this->createMock(IRequest::class),
			$userSession,
			$objectService,
			$roles,
			$this->createMock(LoggerInterface::class)
		);

	}//end controller()
}//end class
