<?php

/**
 * Learniq LogCoursesWithOnlyTemplatePath
 *
 * Names every course that still carries only the retired `certificateTemplate`
 * file path and no `certificateTemplateSlug`. Such a course keeps issuing its
 * certificates (CredentialIssuanceHandler accepts either field), but its
 * certificates print no PDF, and the path leaves the register one release
 * later. The step writes nothing: it logs one warning per course, with its
 * uuid, name and stored path, so an administrator can set the filinq
 * template slug before the path goes. Runs without a session, so every read
 * passes `_rbac: false` and `_multitenancy: false`, which also reaches every
 * tenant. Idempotent: it changes no data, so a second run logs the same set.
 *
 * @category Repair
 * @package  OCA\Learniq\Repair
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
 * @spec openspec/changes/credentials-certificate-pdf/tasks.md#task-1.1
 */

declare(strict_types=1);

namespace OCA\Learniq\Repair;

use OCA\Learniq\Listener\CredentialIssuanceHandler;
use OCA\Learniq\Repair\Support\RepairRowWalk;
use OCA\OpenRegister\Service\ObjectService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Logs the courses whose certificate template is only the retired file path.
 *
 * @spec openspec/changes/credentials-certificate-pdf/tasks.md#task-1.1
 */
class LogCoursesWithOnlyTemplatePath implements IRepairStep {

	private const SCHEMA = 'course';

	/**
	 * Pages through the courses.
	 *
	 * @var RepairRowWalk
	 */
	private readonly RepairRowWalk $rows;

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService OpenRegister object access.
	 * @param LoggerInterface $logger        PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
		$this->rows = new RepairRowWalk(objectService: $objectService, logger: $logger, label: 'LogCoursesWithOnlyTemplatePath');
	}//end __construct()

	/**
	 * Human-readable step name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/credentials-certificate-pdf/tasks.md#task-1.1
	 */
	public function getName(): string {
		return 'Name the courses whose certificate template is only the retired file path';
	}//end getName()

	/**
	 * Walk every course and log the ones that carry only the retired path.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/credentials-certificate-pdf/tasks.md#task-1.1
	 */
	public function run(IOutput $output): void {
		$counts = $this->rows->walk(
			schema: self::SCHEMA,
			visit: fn (array $row): ?string => $this->logRow(row: $row)
		);

		$output->info(
			'LogCoursesWithOnlyTemplatePath: ' . $counts->countOf(key: 'pathOnly')
			. ' course(s) carry only the retired certificateTemplate path, of '
			. $counts->countOf(key: 'scanned') . ' scanned.'
		);
	}//end run()

	/**
	 * Log one course when its only certificate template is the retired path.
	 *
	 * @param array<string, mixed> $row The course.
	 *
	 * @return string|null Counter to bump, or null when the course needs nothing.
	 *
	 * @spec openspec/changes/credentials-certificate-pdf/tasks.md#task-1.1
	 */
	private function logRow(array $row): ?string {
		$path = ($row['certificateTemplate'] ?? null);
		if (is_string($path) === false || trim($path) === '') {
			return null;
		}

		$slugOnly = $row;
		unset($slugOnly['certificateTemplate']);
		if (CredentialIssuanceHandler::namesACertificateTemplate(course: $slugOnly) === true) {
			return null;
		}

		$this->logger->warning(
			'[LogCoursesWithOnlyTemplatePath] Course {id} ({name}) names its certificate template only by the retired path {path}; set certificateTemplateSlug before the path leaves the register.',
			[
				'id'   => (string)($row['id'] ?? ($row['uuid'] ?? '')),
				'name' => (string)($row['name'] ?? ''),
				'path' => trim($path),
			]
		);

		return 'pathOnly';
	}//end logRow()
}//end class
