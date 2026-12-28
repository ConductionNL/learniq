<?php

/**
 * LessonPackageController: who gets a package file, and with which headers.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Controller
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
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Controller;

use OCA\Learniq\Controller\LessonPackageController;
use OCA\Learniq\Service\CoursePackage\ScormPackageFiles;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDisplayResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Controller\LessonPackageController::class)]
class LessonPackageControllerTest extends TestCase {

	/**
	 * The headers a response carries, read without booting the server.
	 *
	 * @param Response $response The response.
	 *
	 * @return array<string, string>
	 */
	private static function headersOf(Response $response): array {
		return (array)(new \ReflectionProperty(Response::class, 'headers'))->getValue($response);
	}//end headersOf()

	/**
	 * The controller over the given doubles.
	 *
	 * @param bool              $signedIn Whether a user is in the session.
	 * @param ObjectService     $objects  The object service double.
	 * @param ScormPackageFiles $files    The package files double.
	 *
	 * @return LessonPackageController
	 */
	private function controller(bool $signedIn, ObjectService $objects, ScormPackageFiles $files): LessonPackageController {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$user    = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($user);

		return new LessonPackageController(
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $session,
			objectService: $objects,
			packageFiles: $files,
		);
	}//end controller()

	/**
	 * Without a signed-in user nothing is read and 401 answers.
	 *
	 * @return void
	 */
	public function testAnonymousCallerIsRefused(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects($this->never())->method('find');
		$files = $this->createMock(originalClassName: ScormPackageFiles::class);
		$files->expects($this->never())->method('read');

		$response = $this->controller(signedIn: false, objects: $objects, files: $files)->file(lessonId: 'l-1', path: 'index.html');

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Not authenticated'], actual: $response->getData());
	}//end testAnonymousCallerIsRefused()

	/**
	 * A readable lesson's file is served with its type and the package policy.
	 *
	 * @return void
	 */
	public function testFileIsServedWithPolicyHeaders(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->expects($this->once())->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options=null) {
				$this->assertSame(expected: 'l-1', actual: $id);
				$this->assertSame(expected: 'learniq', actual: $options?->register);
				$this->assertSame(expected: 'lesson', actual: $options?->schema);
				return OrEntityFactory::make(['id' => 'l-1', 'title' => 'Les'], 'lesson');
			}
		);
		$files = $this->createMock(originalClassName: ScormPackageFiles::class);
		$files->expects($this->once())->method('read')
			->with($this->callback(callback: static fn (array $lesson): bool => ($lesson['id'] ?? null) === 'l-1'), 'sco/index.html')
			->willReturn(['content' => '<html></html>', 'mimeType' => 'text/html']);

		$response = $this->controller(signedIn: true, objects: $objects, files: $files)->file(lessonId: 'l-1', path: 'sco/index.html');

		$this->assertInstanceOf(expected: DataDisplayResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: '<html></html>', actual: $response->getData());
		$headers = self::headersOf(response: $response);
		$this->assertSame(expected: 'text/html', actual: $headers['Content-Type']);
		$this->assertSame(expected: 'nosniff', actual: $headers['X-Content-Type-Options']);
		$this->assertStringContainsString(needle: "frame-ancestors 'self'", haystack: $headers['Content-Security-Policy']);
		$this->assertStringStartsWith(prefix: "default-src 'none'", string: $headers['Content-Security-Policy']);
	}//end testFileIsServedWithPolicyHeaders()

	/**
	 * A lesson the caller cannot read (throws), does not exist (null), or a missing file all answer 404.
	 *
	 * @return void
	 */
	public function testUnreadableLessonOrMissingFileIs404(): void {
		$throwing = $this->createMock(originalClassName: ObjectService::class);
		$throwing->method('find')->willThrowException(new RuntimeException('forbidden'));
		$missing = $this->createMock(originalClassName: ObjectService::class);
		$missing->method('find')->willReturn(null);
		$found = $this->createMock(originalClassName: ObjectService::class);
		$found->method('find')->willReturn(OrEntityFactory::make(['id' => 'l-1'], 'lesson'));

		$neverRead = $this->createMock(originalClassName: ScormPackageFiles::class);
		$neverRead->expects($this->never())->method('read');
		$noFile = $this->createMock(originalClassName: ScormPackageFiles::class);
		$noFile->expects($this->once())->method('read')->willReturn(null);

		foreach ([[$throwing, $neverRead], [$missing, $neverRead], [$found, $noFile]] as [$objects, $files]) {
			$response = $this->controller(signedIn: true, objects: $objects, files: $files)->file(lessonId: 'l-1', path: 'x.html');
			$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
			$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
			$this->assertSame(expected: ['error' => 'Not found'], actual: $response->getData());
		}
	}//end testUnreadableLessonOrMissingFileIs404()
}//end class
