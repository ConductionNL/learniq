<?php

/**
 * HourDayPhoto: the photo of a day of hours is checked, kept on the week and named on the day line.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Portal
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Portal;

use OCA\Learniq\Controller\PortalHourDayController;
use OCA\Learniq\Portal\StudentPortalPages;
use OCA\Learniq\Service\Portal\HourDayPhoto;
use OCA\Learniq\Service\Portal\PortalOutcome;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The day's photo.
 */
class HourDayPhotoTest extends TestCase {

	/**
	 * A readable temporary image file.
	 *
	 * @var string
	 */
	private string $image = '';

	/**
	 * Make the temporary image.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->image = (string)tempnam(sys_get_temp_dir(), 'lq');
		file_put_contents($this->image, 'jpeg-bytes');
	}//end setUp()

	/**
	 * Remove the temporary image.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (is_file($this->image) === true) {
			unlink($this->image);
		}
	}//end tearDown()

	/**
	 * A photo upload of the given type and size.
	 *
	 * @param string $type The image type.
	 * @param int    $size The size.
	 *
	 * @return array<string, mixed>
	 */
	private function upload(string $type = 'image/jpeg', int $size = 10): array {
		return ['name' => 'IMG_0001.JPG', 'type' => $type, 'tmp_name' => $this->image, 'size' => $size, 'error' => UPLOAD_ERR_OK];
	}//end upload()

	/**
	 * The service with mocked OpenRegister services.
	 *
	 * @param ObjectService|null $objects The object service.
	 * @param FileService|null   $files   The file service.
	 *
	 * @return HourDayPhoto
	 */
	private function photos(?ObjectService $objects = null, ?FileService $files = null): HourDayPhoto {
		return new HourDayPhoto(
			objectService: ($objects ?? $this->createMock(originalClassName: ObjectService::class)),
			fileService: ($files ?? $this->createMock(originalClassName: FileService::class)),
			logger: new NullLogger()
		);
	}//end photos()

	/**
	 * One file and the first of several are read; nothing sent, or a failed upload, is no photo.
	 *
	 * @return void
	 */
	public function testThePhotoIsReadInBothShapes(): void {
		$photos = $this->photos();

		self::assertSame(
			expected: ['name' => 'IMG_0001.JPG', 'type' => 'image/jpeg', 'tmp_name' => $this->image, 'size' => 10, 'count' => 1],
			actual: $photos->photoOf(uploaded: $this->upload())
		);
		$many = $photos->photoOf(
			uploaded: [
				'name' => ['a.jpg', 'b.jpg'],
				'type' => ['image/jpeg', 'image/png'],
				'tmp_name' => [$this->image, $this->image],
				'size' => [1, 2],
				'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
			]
		);
		self::assertSame(expected: ['a.jpg', 2], actual: [$many['name'], $many['count']]);
		self::assertNull(actual: $photos->photoOf(uploaded: null));
		self::assertNull(actual: $photos->photoOf(uploaded: ['tmp_name' => '', 'error' => UPLOAD_ERR_NO_FILE]));
		self::assertNull(actual: $photos->photoOf(uploaded: ['tmp_name' => [$this->image], 'error' => [UPLOAD_ERR_PARTIAL]]));
	}//end testThePhotoIsReadInBothShapes()

	/**
	 * Two photos, a file that is no image, one over 10 MB, or one that cannot be read are refused with 422.
	 *
	 * @return void
	 */
	public function testAPhotoThatDoesNotFitIsRefused(): void {
		$photos = $this->photos();
		$photo  = (array)$photos->photoOf(uploaded: $this->upload());

		self::assertNull(actual: $photos->refusal(photo: null));
		self::assertNull(actual: $photos->refusal(photo: $photo));
		$cases = [
			'hour-day-photo-more-than-one' => ['count' => 2] + $photo,
			'hour-day-photo-not-an-image' => ['type' => 'application/pdf'] + $photo,
			'hour-day-photo-too-large' => ['size' => HourDayPhoto::MAX_BYTES + 1] + $photo,
			'hour-day-photo-unreadable' => ['tmp_name' => '/nonexistent/photo'] + $photo,
		];
		foreach ($cases as $reason => $case) {
			$refusal = $photos->refusal(photo: $case);
			self::assertSame(expected: [422, ['error' => 'photo_refused'], $reason], actual: [$refusal?->status, $refusal?->body, $refusal?->reason]);
		}
	}//end testAPhotoThatDoesNotFitIsRefused()

	/**
	 * A kept photo goes into the week's folder under the day's name and its file id lands on that day's line only.
	 *
	 * @return void
	 */
	public function testAKeptPhotoIsNamedOnItsDayLine(): void {
		$days = [['date' => '2026-10-05', 'hours' => 8], ['date' => '2026-10-06', 'hours' => 8]];
		$week = (new ObjectEntity())->hydrateObject(object: ['@self' => ['uuid' => 'w-1'], 'isoWeek' => '2026-W41', 'days' => $days]);
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('find')->willReturn($week);
		$saved = [];
		$objects->method('saveObject')->willReturnCallback(
			static function (array|ObjectEntity $object) use (&$saved, $week): ObjectEntity {
				$saved = $object;
				return $week;
			}
		);
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getId')->willReturn(42);
		$kept  = null;
		$files = $this->createMock(originalClassName: FileService::class);
		$files->method('saveFile')->willReturnCallback(
			static function (ObjectEntity $objectEntity, mixed $upload = null) use (&$kept, $file): File {
				$kept = $upload;
				return $file;
			}
		);

		$photos  = $this->photos(objects: $objects, files: $files);
		$written = new PortalOutcome(status: 200, body: ['hourWeekId' => 'w-1', 'lifecycle' => 'draft']);
		$answer  = $photos->keep(written: $written, photo: $photos->photoOf(uploaded: $this->upload()), date: '2026-10-05');

		self::assertSame(expected: ['hourWeekId' => 'w-1', 'lifecycle' => 'draft', 'photoKept' => true], actual: $answer->body);
		self::assertSame(expected: 'foto-2026-10-05.jpg', actual: $kept->fileName);
		self::assertSame(expected: 'jpeg-bytes', actual: $kept->content);
		self::assertSame(expected: ['bpv-day-photo'], actual: $kept->tags);
		self::assertSame(expected: ['42', null], actual: [$saved['days'][0]['photoRef'] ?? null, $saved['days'][1]['photoRef'] ?? null]);
	}//end testAKeptPhotoIsNamedOnItsDayLine()

	/**
	 * No photo, a refused write, or a week that cannot be read leaves the answer; a failure says the photo is not kept.
	 *
	 * @return void
	 */
	public function testAWriteWithoutAPhotoOrAFailedKeepStaysTheDaysAnswer(): void {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('find')->willThrowException(new RuntimeException('down'));
		$photos  = $this->photos(objects: $objects);
		$photo   = $photos->photoOf(uploaded: $this->upload());
		$written = new PortalOutcome(status: 200, body: ['hourWeekId' => 'w-1']);
		$refused = new PortalOutcome(status: 409, body: ['error' => 'week_with_trainer'], reason: 'hour-week-with-trainer');

		self::assertSame(expected: $written, actual: $photos->keep(written: $written, photo: null, date: '2026-10-05'));
		self::assertSame(expected: $refused, actual: $photos->keep(written: $refused, photo: $photo, date: '2026-10-05'));
		self::assertSame(
			expected: ['hourWeekId' => 'w-1', 'photoKept' => false],
			actual: $photos->keep(written: $written, photo: $photo, date: '2026-10-05')->body
		);

		$missing = $this->createMock(originalClassName: ObjectService::class);
		$missing->method('find')->willReturn(null);
		$missing->expects(self::never())->method('saveObject');
		$files = $this->createMock(originalClassName: FileService::class);
		$files->expects(self::never())->method('saveFile');
		$gone = $this->photos(objects: $missing, files: $files);
		self::assertSame(
			expected: ['hourWeekId' => 'w-1', 'photoKept' => false],
			actual: $gone->keep(written: $written, photo: $gone->photoOf(uploaded: $this->upload()), date: '2026-10-05')->body,
			message: 'a week that is gone keeps no photo'
		);
	}//end testAWriteWithoutAPhotoOrAFailedKeepStaysTheDaysAnswer()

	/**
	 * The day form declares one photo under the field the receiver reads, within the receiver's limit.
	 *
	 * @return void
	 */
	public function testTheDayFormAsksForOnePhotoTheReceiverReads(): void {
		$action = (new StudentPortalPages())->hourDayAction();

		self::assertSame(
			expected: ['field' => PortalHourDayController::PHOTO_FIELD, 'max' => 1, 'maxBytes' => HourDayPhoto::MAX_BYTES, 'label' => 'Add a photo'],
			actual: $action['files']
		);
		self::assertNotContains(needle: 'photoRef', haystack: $action['fields'], message: 'the reference is the server\'s to write');
	}//end testTheDayFormAsksForOnePhotoTheReceiverReads()
}//end class
