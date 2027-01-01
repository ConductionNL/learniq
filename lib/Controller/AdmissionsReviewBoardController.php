<?php

/**
 * Learniq Admissions Review Board Controller
 *
 * The coordinator's queue of applications waiting for a decision, each joined
 * to its admissions round (kind, deadline) and the seats the round has left.
 * A list page cannot join two schemas, so the page reads this endpoint.
 *
 * @category Controller
 * @package  OCA\Learniq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
 */

declare(strict_types=1);

namespace OCA\Learniq\Controller;

use OCA\Learniq\Kernel\AppIdentity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use JsonSerializable;
use Throwable;

/**
 * Pending applications joined to their round and remaining capacity.
 *
 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
 */
class AdmissionsReviewBoardController extends Controller {
	private const PAGE = 500;

	private const PENDING = 'intake-completed';

	private const PLACED = ['placed', 'converted'];

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService OpenRegister object access (reads as the caller).
	 * @param IRequest        $request       HTTP request.
	 * @param LoggerInterface $logger        Logger.
	 * @param IUserSession    $userSession   Current user session.
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		IRequest $request,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The applications waiting for a decision, oldest submission first.
	 *
	 * OpenRegister reads as the caller, so what a reader may see is what their
	 * rights on applications and rounds allow, as on the old page.
	 *
	 * @return JSONResponse { results: list of review rows }.
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
	 */
	#[NoAdminRequired]
	public function rows(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$applications = $this->read(schema: 'admission');
			$rounds       = $this->read(schema: 'admissions-round');
		} catch (Throwable $e) {
			$this->logger->warning('Admissions review board read failed: {message}', ['message' => $e->getMessage()]);
			return new JSONResponse(data: ['error' => 'Could not read the applications'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: ['results' => self::join(applications: $applications, rounds: $rounds)]);
	}//end rows()

	/**
	 * Join pending applications to their round.
	 *
	 * @param array<int,array<string,mixed>> $applications Every application.
	 * @param array<int,array<string,mixed>> $rounds       Every admissions round.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-coordinator-reviews-pending-applications-on-the-review-board
	 */
	public static function join(array $applications, array $rounds): array {
		$roundsById = array_combine(array_map(self::idOf(...), $rounds), $rounds);

		$placed = self::placedPerRound(applications: $applications);
		$rows   = [];
		foreach ($applications as $application) {
			$roundId = (string) ($application['admissionsRoundId'] ?? '');
			if (($application['lifecycle'] ?? null) === self::PENDING) {
				$rows[] = self::boardRow(application: $application, round: (($roundsById[$roundId] ?? []) + ['placed' => ($placed[$roundId] ?? 0)]));
			}
		}

		usort($rows, static fn (array $a, array $b): int => strcmp((string) ($a['submittedAt'] ?? '~'), (string) ($b['submittedAt'] ?? '~')));

		return $rows;
	}//end join()

	/**
	 * How many applications each round has placed or converted.
	 *
	 * @param array<int,array<string,mixed>> $applications Every application.
	 *
	 * @return array<string,int>
	 */
	private static function placedPerRound(array $applications): array {
		$placed = [];
		foreach ($applications as $application) {
			if (in_array($application['lifecycle'] ?? null, self::PLACED, true) === true) {
				$key          = (string) ($application['admissionsRoundId'] ?? '');
				$placed[$key] = (($placed[$key] ?? 0) + 1);
			}
		}

		return $placed;
	}//end placedPerRound()

	/**
	 * One board row: the application with its round and the seats left.
	 *
	 * @param array<string,mixed> $application The pending application.
	 * @param array<string,mixed>      $round       Its round (empty when unknown), plus `placed`: the applications it has placed.
	 *
	 * @return array<string,mixed>
	 */
	private static function boardRow(array $application, array $round): array {
		return [
			'id'          => ($application['id'] ?? ($application['uuid'] ?? null)),
			'applicant'   => self::applicantName(application: $application),
			'roundKind'   => ($round['kind'] ?? 'unknown'),
			'deadline'    => ($round['applicationDeadline'] ?? null),
			'capacity'    => ($round['capacity'] ?? null),
			'remaining'   => self::seatsLeft(capacity: ($round['capacity'] ?? null), placed: $round['placed']),
			'submittedAt' => ($application['submittedAt'] ?? null),
		];
	}//end boardRow()

	/**
	 * The seats a round has left, never below zero; null for an uncapped or unknown round.
	 *
	 * @param mixed $capacity The round's capacity.
	 * @param int   $placed   Applications placed or converted.
	 *
	 * @return int|null
	 */
	private static function seatsLeft(mixed $capacity, int $placed): ?int {
		if ($capacity === null) {
			return null;
		}

		return max(0, ((int) $capacity - $placed));
	}//end seatsLeft()

	/**
	 * The applicant's full name, else the application id.
	 *
	 * @param array<string,mixed> $application The application.
	 *
	 * @return string
	 */
	private static function applicantName(array $application): string {
		$name = trim(((string) ($application['applicantGivenName'] ?? '')).' '.((string) ($application['applicantFamilyName'] ?? '')));
		if ($name !== '') {
			return $name;
		}

		return self::idOf(row: $application);
	}//end applicantName()

	/**
	 * A row's id, else its uuid, as a string.
	 *
	 * @param array<string,mixed> $row The row.
	 *
	 * @return string
	 */
	private static function idOf(array $row): string {
		return (string) ($row['id'] ?? ($row['uuid'] ?? ''));
	}//end idOf()

	/**
	 * Every object of a schema as an array, read page by page.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function read(string $schema): array {
		$out    = [];
		$offset = 0;
		do {
			$page    = $this->page(schema: $schema, offset: $offset);
			$out     = array_merge($out, $page['rows']);
			$offset += self::PAGE;
		} while ($page['count'] >= self::PAGE);

		return $out;
	}//end read()

	/**
	 * One page of a schema's objects.
	 *
	 * @param string $schema The schema slug.
	 * @param int    $offset Rows to skip.
	 *
	 * @return array{count: int, rows: array<int,array<string,mixed>>} The rows read and the arrays among them.
	 */
	private function page(string $schema, int $offset): array {
		$filters = ['register' => 'learniq', 'schema' => $schema];
		$found   = $this->objectService->findAll(config: ['filters' => $filters, 'limit' => self::PAGE, 'offset' => $offset]);
		$rows    = [];
		foreach ($found as $row) {
			if ($row instanceof JsonSerializable) {
				$row = $row->jsonSerialize();
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return ['count' => count($found), 'rows' => $rows];
	}//end page()
}//end class
