<?php

/**
 * Learniq guarded save of one row, for a back-fill repair step.
 *
 * @category Repair
 * @package  OCA\Learniq\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Repair plumbing, not a behavioural requirement: it saves the
 *       fields a back-fill step derived for one row, so each step only says
 *       what those fields are.
 */

declare(strict_types=1);

namespace OCA\Learniq\Repair\Support;

use Closure;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Derives the fields of one row and saves them over the row. A repair step
 * runs without a session, so the save passes `_rbac: false` and
 * `_multitenancy: false`. A failure while deriving or saving is logged and
 * counts as `failed`, so one bad row never stops the upgrade.
 *
 * @spec exclude Repair plumbing, not a behavioural requirement.
 */
final class RepairRowSave {

	private const REGISTER = 'learniq';

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService OpenRegister object access.
	 * @param LoggerInterface $logger        PSR logger.
	 * @param string          $label         The owning step's name, prefixed to its warnings.
	 * @param string          $schema        The learniq schema the rows belong to.
	 * @param string          $noun          What one row is, in the warning ("grade").
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
		private readonly string $label,
		private readonly string $schema,
		private readonly string $noun,
	) {
	}//end __construct()

	/**
	 * Derive the fields of one row and save them.
	 *
	 * The derive closure returns the fields to save over the row, an outcome
	 * key to count without saving (such as `noProfile`), or null to leave the
	 * row uncounted. The row is saved under its uuid (`id`, else `uuid`).
	 *
	 * @param array<string,mixed>                          $row    The stored row.
	 * @param Closure(): (array<string,mixed>|string|null) $derive Derives the fields.
	 *
	 * @return string|null `stamped`, `failed`, the derive's outcome key, or null.
	 *
	 * @spec exclude Repair plumbing, not a behavioural requirement.
	 */
	public function stamp(array $row, Closure $derive): ?string {
		$uuid = (string)($row['id'] ?? ($row['uuid'] ?? ''));
		try {
			$fields = $derive();
			if (is_array($fields) === false) {
				return $fields;
			}

			$this->save(object: array_merge($row, $fields), uuid: $uuid);
		} catch (Throwable $exception) {
			return $this->failed(uuid: $uuid, exception: $exception);
		}

		return 'stamped';
	}//end stamp()

	/**
	 * Save one row of the schema under its uuid, outside the caller's RBAC.
	 *
	 * @param array<string,mixed> $object The row to save.
	 * @param string              $uuid   The row's uuid.
	 *
	 * @return void
	 */
	private function save(array $object, string $uuid): void {
		$target  = new ObjectFindTarget(register: self::REGISTER, schema: $this->schema);
		$options = new ObjectSaveOptions(target: $target, uuid: $uuid);
		$this->objectService->saveObject(object: $object, options: $options, _rbac: false, _multitenancy: false);
	}//end save()

	/**
	 * Log a row that could not be stamped, and name its outcome.
	 *
	 * @param string    $uuid      The row's uuid.
	 * @param Throwable $exception Why it failed.
	 *
	 * @return string `failed`.
	 */
	private function failed(string $uuid, Throwable $exception): string {
		$this->logger->warning(
			'[' . $this->label . '] Could not stamp ' . $this->noun . ' {id}: {msg}',
			['id' => $uuid, 'msg' => $exception->getMessage()]
		);

		return 'failed';
	}//end failed()
}//end class
