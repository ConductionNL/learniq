<?php

/**
 * Learniq CourseStorePublication tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\CourseStore
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/publish-and-sign-as-object-actions/tasks.md#1-shared-services
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\CourseStore;

use OCA\Learniq\Exception\SharingBlockedException;
use OCA\Learniq\Service\CourseShareExportService;
use OCA\Learniq\Service\CourseStore\CourseStorePublication;
use OCA\Learniq\Service\CourseStore\CourseStorePublisher;
use OCP\AppFramework\Http;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(\OCA\Learniq\Service\CourseStore\CourseStorePublication::class)]
#[UsesClass(\OCA\Learniq\Exception\SharingBlockedException::class)]
class CourseStorePublicationTest extends TestCase {

	/**
	 * The publisher double.
	 *
	 * @var CourseStorePublisher&MockObject
	 */
	private CourseStorePublisher&MockObject $publisher;

	/**
	 * The shareService double.
	 *
	 * @var CourseShareExportService&MockObject
	 */
	private CourseShareExportService&MockObject $shareService;

	/**
	 * The user double.
	 *
	 * @var IUser&MockObject
	 */
	private IUser&MockObject $user;

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->publisher    = $this->createMock(type: CourseStorePublisher::class);
		$this->shareService = $this->createMock(type: CourseShareExportService::class);
		$this->user         = $this->createMock(type: IUser::class);
		$this->user->method('getUID')->willReturn('docent-07');
	}//end setUp()

	/**
	 * The publication under test.
	 *
	 * @return CourseStorePublication
	 */
	private function publication(): CourseStorePublication {
		return new CourseStorePublication(publisher: $this->publisher, shareService: $this->shareService, logger: new NullLogger());
	}//end publication()

	/**
	 * The plane is configured, has a publish path and takes this user.
	 *
	 * @return void
	 */
	private function planeOpen(): void {
		$this->publisher->method('isConfigured')->willReturn(true);
		$this->publisher->method('supportsPublish')->willReturn(true);
		$this->publisher->method('mayPublish')->willReturn(true);
	}//end planeOpen()

	/**
	 * Without a registry nothing is gated or sent: 200 not_configured.
	 *
	 * @return void
	 * @spec openspec/specs/course-management/spec.md#scenario-publishing-without-a-registry
	 */
	public function testNotConfigured(): void {
		$this->publisher->method('isConfigured')->willReturn(false);
		$this->shareService->expects(self::never())->method('buildPackage');
		$this->publisher->expects(self::never())->method('publish');

		$result = $this->publication()->publish($this->user, 'course-1', true, true);

		self::assertSame(expected: ['status' => Http::STATUS_OK, 'body' => ['outcome' => 'not_configured', 'slug' => '']], actual: $result);
	}//end testNotConfigured()

	/**
	 * An OpenRegister without the publish path: 501, and the user is not asked about.
	 *
	 * @return void
	 */
	public function testNotSupported(): void {
		$this->publisher->method('isConfigured')->willReturn(true);
		$this->publisher->method('supportsPublish')->willReturn(false);
		$this->publisher->expects(self::never())->method('mayPublish');
		$this->shareService->expects(self::never())->method('buildPackage');

		$result = $this->publication()->publish($this->user, 'course-1', true, true);

		self::assertSame(expected: Http::STATUS_NOT_IMPLEMENTED, actual: $result['status']);
		self::assertSame(expected: 'publish_not_supported', actual: $result['body']['outcome']);
	}//end testNotSupported()

	/**
	 * The plane refuses the user: 403, no package built.
	 *
	 * @return void
	 * @spec openspec/specs/course-management/spec.md#scenario-a-teacher-cannot-publish
	 */
	public function testForbidden(): void {
		$this->publisher->method('isConfigured')->willReturn(true);
		$this->publisher->method('supportsPublish')->willReturn(true);
		$this->publisher->expects(self::once())->method('mayPublish')->with($this->user)->willReturn(false);
		$this->shareService->expects(self::never())->method('buildPackage');

		$result = $this->publication()->publish($this->user, 'course-1', true, true);

		self::assertSame(expected: Http::STATUS_FORBIDDEN, actual: $result['status']);
		self::assertSame(expected: 'forbidden', actual: $result['body']['outcome']);
	}//end testForbidden()

	/**
	 * The sharing gate refuses: 422 with the blockers, nothing sent.
	 *
	 * @return void
	 */
	public function testSharingBlocked(): void {
		$this->planeOpen();
		$blockers = [['code' => 'licence-missing', 'id' => 'course-1', 'name' => 'Betoog']];
		$this->shareService->method('buildPackage')->willThrowException(new SharingBlockedException(blockers: $blockers));
		$this->publisher->expects(self::never())->method('publish');

		$result = $this->publication()->publish($this->user, 'course-1', true, true);

		self::assertSame(expected: Http::STATUS_UNPROCESSABLE_ENTITY, actual: $result['status']);
		self::assertSame(expected: $blockers, actual: $result['body']['blockers']);
		self::assertArrayHasKey(key: 'error', array: $result['body']);
	}//end testSharingBlocked()

	/**
	 * A package that cannot be built: 500 with a generic message.
	 *
	 * @return void
	 */
	public function testAPackageThatCannotBeBuilt(): void {
		$this->planeOpen();
		$this->shareService->method('buildPackage')->willThrowException(new \RuntimeException('course gone'));

		$result = $this->publication()->publish($this->user, 'course-1', true, true);

		self::assertSame(
			expected: ['status' => Http::STATUS_INTERNAL_SERVER_ERROR, 'body' => ['error' => 'The course could not be prepared for the store.']],
			actual: $result
		);
	}//end testAPackageThatCannotBeBuilt()

	/**
	 * A passing course is gated with purpose store and both confirmations, then published.
	 *
	 * @return void
	 * @spec openspec/specs/course-management/spec.md#scenario-a-published-course-is-findable
	 */
	public function testPublished(): void {
		$this->planeOpen();
		$this->shareService->expects(self::once())->method('buildPackage')
			->with('course-1', 'docent-07', true, false, 'store')
			->willReturn(['course' => ['name' => 'Betoog']]);
		$this->publisher->expects(self::once())->method('publish')->with(['course' => ['name' => 'Betoog']])
			->willReturn(['outcome' => 'ok', 'slug' => 'course-package-betoog-1a2b3c4d']);

		$result = $this->publication()->publish($this->user, 'course-1', true, false);

		self::assertSame(
			expected: ['status' => Http::STATUS_OK, 'body' => ['outcome' => 'ok', 'slug' => 'course-package-betoog-1a2b3c4d']],
			actual: $result
		);
	}//end testPublished()

	/**
	 * An outcome the map does not know reads as a bad gateway.
	 *
	 * @return void
	 */
	public function testAnUnknownOutcomeIsABadGateway(): void {
		$this->planeOpen();
		$this->shareService->method('buildPackage')->willReturn(['course' => []]);
		$this->publisher->method('publish')->willReturn(['outcome' => 'something_new', 'slug' => '']);

		self::assertSame(expected: Http::STATUS_BAD_GATEWAY, actual: $this->publication()->publish($this->user, 'course-1', true, true)['status']);
	}//end testAnUnknownOutcomeIsABadGateway()
}//end class
