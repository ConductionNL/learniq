<?php

/**
 * Learniq Hour Day Photo
 *
 * The photo a student adds to one day of her hours (bpv-hours-per-day T4,
 * board esdoornveen/MobielDetail "Foto toevoegen"). Portaliq forwards it
 * multipart beside the day's fields (portaliq an-endpoint-form-may-carry-files).
 * A day is a line inside the week, not a record of its own, so the photo is
 * kept in the week's own folder and the day line names it in `photoRef`.
 *
 * The photo is checked before the day is written (one image, at most 10 MB),
 * so a refused photo writes nothing. A photo that cannot be kept once the
 * day is written leaves the day as it is and says so in the answer.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Portal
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
 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Portal;

use OCA\Learniq\Kernel\Contracts\HourDayPhotoInterface;
use OCA\Learniq\Support\SerialisedRow;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Checks the day's photo, keeps it on the week and names it on the day line.
 *
 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
 */
class HourDayPhoto implements HourDayPhotoInterface {

	/**
	 * The register of the week.
	 */
	private const REGISTER = 'learniq';

	/**
	 * The schema of a week of hours.
	 */
	private const WEEK_SCHEMA = 'bpv-hour-week';

	/**
	 * The largest photo, in bytes (10 MiB).
	 */
	public const MAX_BYTES = 10485760;

	/**
	 * The image types a photo may have, with the extension it is kept under.
	 */
	private const TYPES = [
		'image/jpeg' => 'jpg',
		'image/png' => 'png',
		'image/webp' => 'webp',
		'image/heic' => 'heic',
		'image/heif' => 'heif',
	];

	/**
	 * The tag the kept photo carries.
	 */
	private const TAG = 'bpv-day-photo';

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService Reads and writes the week.
	 * @param FileService     $fileService   Keeps the photo in the week's folder.
	 * @param LoggerInterface $logger        PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly FileService $fileService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The one photo of an upload, as PHP reads a single file or the first of
	 * several (`photo[]`), or null when none was sent.
	 *
	 * @param mixed $uploaded What `IRequest::getUploadedFile('photo')` gave.
	 *
	 * @return array{name: string, type: string, tmp_name: string, size: int, count: int}|null
	 *
	 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
	 */
	#[\Override]
	public function photoOf(mixed $uploaded): ?array {
		if (is_array($uploaded) === false || isset($uploaded['tmp_name']) === false) {
			return null;
		}

		$entries = $this->entriesOf(uploaded: $uploaded);
		$sent    = array_values(array_filter($entries, static fn (array $entry): bool => $entry['tmp_name'] !== '' && $entry['error'] === UPLOAD_ERR_OK));
		if ($sent === []) {
			return null;
		}

		return [
			'name' => $sent[0]['name'],
			'type' => $sent[0]['type'],
			'tmp_name' => $sent[0]['tmp_name'],
			'size' => $sent[0]['size'],
			'count' => count($sent),
		];
	}//end photoOf()

	/**
	 * Why the photo is refused before the day is written: more than one, not
	 * an image, larger than 10 MB, or not readable; null when it fits or none was sent.
	 *
	 * @param array{name: string, type: string, tmp_name: string, size: int, count: int}|null $photo The photo.
	 *
	 * @return PortalOutcome|null
	 *
	 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
	 */
	#[\Override]
	public function refusal(?array $photo): ?PortalOutcome {
		if ($photo === null) {
			return null;
		}

		$reason = null;
		if ($photo['count'] > 1) {
			$reason = 'hour-day-photo-more-than-one';
		} else if (isset(self::TYPES[strtolower($photo['type'])]) === false) {
			$reason = 'hour-day-photo-not-an-image';
		} else if ($photo['size'] > self::MAX_BYTES) {
			$reason = 'hour-day-photo-too-large';
		} else if (is_readable($photo['tmp_name']) === false) {
			$reason = 'hour-day-photo-unreadable';
		}

		if ($reason === null) {
			return null;
		}

		return new PortalOutcome(status: 422, body: ['error' => 'photo_refused'], reason: $reason);
	}//end refusal()

	/**
	 * Keep the photo of a written day on its week and name it on the day line.
	 * An answer that is no written week, or no photo, comes back as it was.
	 *
	 * @param PortalOutcome                                                                    $written The day's write.
	 * @param array{name: string, type: string, tmp_name: string, size: int, count: int}|null $photo   The checked photo.
	 * @param string                                                                           $date    The day, `YYYY-MM-DD`.
	 *
	 * @return PortalOutcome The write, with `photoKept` when a photo was sent.
	 *
	 * @spec openspec/changes/bpv-hours-per-day/specs/portal-contribution/spec.md#requirement-a-student-adds-a-photo-to-a-day
	 */
	#[\Override]
	public function keep(PortalOutcome $written, ?array $photo, string $date): PortalOutcome {
		$weekId = (string)($written->body['hourWeekId'] ?? '');
		if ($photo === null || $written->status !== 200 || $weekId === '') {
			return $written;
		}

		$kept = $this->kept(weekId: $weekId, photo: $photo, date: $date);

		return new PortalOutcome(status: 200, body: $written->body + ['photoKept' => $kept], reason: $written->reason);
	}//end keep()

	/**
	 * Store the photo in the week's folder and write its reference on the day line.
	 *
	 * @param string                                                                      $weekId The week's uuid.
	 * @param array{name: string, type: string, tmp_name: string, size: int, count: int} $photo  The checked photo.
	 * @param string                                                                      $date   The day.
	 *
	 * @return bool Whether the photo is kept and named.
	 */
	private function kept(string $weekId, array $photo, string $date): bool {
		try {
			$week = $this->objectService->find(
				id: $weekId,
				options: new ObjectFindOptions(register: self::REGISTER, schema: self::WEEK_SCHEMA),
				_rbac: false,
				_multitenancy: false
			);
			if ($week === null) {
				return false;
			}

			$upload = new FileUpload(
				fileName: self::fileName(date: $date, type: $photo['type']),
				content: (string)file_get_contents($photo['tmp_name']),
				share: false,
				tags: [self::TAG]
			);
			$file   = $this->fileService->saveFile(objectEntity: $week, upload: $upload);

			$row = (new SerialisedRow())->asArray(object: $week);
			$row['days'] = self::withPhotoRef(days: (array)($row['days'] ?? []), date: $date, ref: (string)$file->getId());
			$this->objectService->saveObject(
				object: $row,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: self::WEEK_SCHEMA)),
				_rbac: false,
				_multitenancy: false
			);
		} catch (Throwable $e) {
			$this->logger->warning('Learniq: the photo of a day of hours could not be kept', ['reason' => $e->getMessage()]);
			return false;
		}

		return true;
	}//end kept()

	/**
	 * The day lines with the photo's reference on the line of the date.
	 *
	 * @param array<int|string, mixed> $days The stored day lines.
	 * @param string                   $date The day.
	 * @param string                   $ref  The photo's file id.
	 *
	 * @return array<int, mixed>
	 */
	private static function withPhotoRef(array $days, string $date, string $ref): array {
		$out = [];
		foreach ($days as $day) {
			if (is_array($day) === true && ($day['date'] ?? null) === $date) {
				$day['photoRef'] = $ref;
			}

			$out[] = $day;
		}

		return $out;
	}//end withPhotoRef()

	/**
	 * The name the photo is kept under: the day and the image's own extension,
	 * never the name the phone gave it.
	 *
	 * @param string $date The day.
	 * @param string $type The image type.
	 *
	 * @return string
	 */
	private static function fileName(string $date, string $type): string {
		$day = 'dag';
		if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
			$day = $date;
		}

		return 'foto-' . $day . '.' . self::TYPES[strtolower($type)];
	}//end fileName()

	/**
	 * The entries of an upload, one or several, with their parts defaulted.
	 *
	 * @param array<string, mixed> $uploaded The upload.
	 *
	 * @return list<array{name: string, type: string, tmp_name: string, size: int, error: int}>
	 */
	private function entriesOf(array $uploaded): array {
		if (is_array($uploaded['tmp_name']) === false) {
			return [self::entry(uploaded: $uploaded, key: null)];
		}

		$entries = [];
		foreach (array_keys($uploaded['tmp_name']) as $key) {
			$entries[] = self::entry(uploaded: $uploaded, key: $key);
		}

		return $entries;
	}//end entriesOf()

	/**
	 * One entry of an upload.
	 *
	 * @param array<string, mixed> $uploaded The upload.
	 * @param int|string|null      $key      The entry's key in a multi-file upload, null for a single file.
	 *
	 * @return array{name: string, type: string, tmp_name: string, size: int, error: int}
	 */
	private static function entry(array $uploaded, int|string|null $key): array {
		$part = static function (string $name, mixed $default) use ($uploaded, $key): mixed {
			$value = ($uploaded[$name] ?? $default);
			if ($key === null) {
				return $value;
			}

			if (is_array($value) === false) {
				return $default;
			}

			return ($value[$key] ?? $default);
		};

		return [
			'name' => (string)$part('name', ''),
			'type' => (string)$part('type', ''),
			'tmp_name' => (string)$part('tmp_name', ''),
			'size' => (int)$part('size', 0),
			'error' => (int)$part('error', UPLOAD_ERR_OK),
		];
	}//end entry()
}//end class
