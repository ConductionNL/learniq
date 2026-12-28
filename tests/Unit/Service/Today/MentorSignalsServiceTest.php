<?php

/**
 * Unit tests for MentorSignalsService: Signals in my class on a mentor's Today.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service\Today
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/dashboard/spec.md#requirement-a-mentors-today-lists-the-signals-in-her-class-one-row-per-pupil
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service\Today;

use DateTimeImmutable;
use OCA\Learniq\Service\Today\FirstTodayReader;
use OCA\Learniq\Service\Today\MentorSignalsService;
use OCA\Learniq\Service\Today\TodayContext;
use OCP\IL10N;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Her mentor groups' signals as worded rows, the group names, and a failed read.
 */
#[CoversClass(\OCA\Learniq\Service\Today\MentorSignalsService::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayTiles::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayCountFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\FirstTodayProbe::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorGroupFacts::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorSignals::class)]
#[UsesClass(\OCA\Learniq\Service\Today\MentorSignalRows::class)]
#[UsesClass(\OCA\Learniq\Service\Today\TodayContext::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Learniq\Service\Today\FirstTodaySignalSources::class)]
final class MentorSignalsServiceTest extends TestCase {

	/**
	 * The learner ids the signal rows were asked for.
	 *
	 * @var list<list<string>>
	 */
	private array $sourceReads = [];

	/**
	 * Her two mentor groups (one without a name) and somebody else's.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function mentorGroups(): array {
		return [
			['cohort' => ['id' => 'h3b', 'name' => '3HV-B', 'mentorId' => 'pieter', 'learnerIds' => ['p1', 'p2']]],
			['cohort' => ['id' => 'h3x', 'mentorId' => 'pieter', 'learnerIds' => ['p3']]],
			['cohort' => ['id' => 'h3c', 'name' => '3HV-C', 'mentorId' => 'anna', 'learnerIds' => ['q1']]],
		];
	}//end mentorGroups()

	/**
	 * An IL10N that returns its text with `%n` filled and `%1$s` filled.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('getLanguageCode')->willReturn('en');
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters=[]): string => str_replace('%1$s', (string)($parameters[0] ?? ''), $text)
		);
		$l10n->method('n')->willReturnCallback(
			static function (string $singular, string $plural, int $count): string {
				$text = $plural;
				if ($count === 1) {
					$text = $singular;
				}

				return str_replace('%n', (string)$count, $text);
			}
		);
		return $l10n;
	}//end l10n()

	/**
	 * The service over a reader with these signal sources.
	 *
	 * @param array<string, list<array<string, mixed>>> $sources What the signal rows answer.
	 * @param bool                                      $readsNames Whether profiles and staff may be read.
	 * @param LoggerInterface|null                      $logger     The logger.
	 * @param bool                                      $failing    Whether contextFor() throws.
	 *
	 * @return MentorSignalsService
	 */
	private function service(array $sources, bool $readsNames, ?LoggerInterface $logger=null, bool $failing=false): MentorSignalsService {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');

		$reader = $this->createMock(originalClassName: FirstTodayReader::class);
		if ($failing === true) {
			$reader->method('contextFor')->willThrowException(new RuntimeException('register down'));
		} else {
			$reader->method('contextFor')->willReturn(new TodayContext(user: $user, now: new DateTimeImmutable('2026-10-05T08:00:00+02:00')));
		}

		$reader->method('groupsToday')->willReturnCallback(
			static function (TodayContext $context, bool $own): array {
				self::assertFalse(condition: $own);
				return self::mentorGroups();
			}
		);
		$keys = [
			'attendance-flag' => 'flags',
			'final-grade' => 'finalGrades',
			'excuse-request' => 'reports',
			'dossier-note' => 'notes',
			'support-request' => 'supportRequests',
		];
		$reader->method('rows')->willReturnCallback(
			function (string $schema, array $filters=[]) use ($sources, $keys): array {
				if ($schema === 'attendance-flag') {
					$this->sourceReads[] = $filters['learnerId'];
				}

				return ($sources[($keys[$schema] ?? '')] ?? []);
			}
		);
		if ($readsNames === true) {
			$reader->expects($this->once())->method('profilesOf')->with(['p1', 'p2'])->willReturn(
				['p1' => ['givenName' => 'Lisa', 'familyName' => 'van Dijk']]
			);
			$reader->expects($this->once())->method('staffByUser')->willReturn([]);
		} else {
			$reader->expects($this->never())->method('profilesOf');
			$reader->expects($this->never())->method('staffByUser');
		}

		return new MentorSignalsService(reader: $reader, logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class)));
	}//end service()

	/**
	 * One worded row per pupil with a signal, over the pupils of her own mentor groups, and their names joined.
	 *
	 * @return void
	 */
	public function testTheSignalsOfHerMentorGroupsAreWordedRows(): void {
		$sources = [
			'flags' => [['learnerId' => 'p1', 'lifecycle' => 'open', 'breachingRecordIds' => ['a', 'b']]],
			'supportRequests' => [['learnerId' => 'p2', 'lifecycle' => 'open', 'supportDomain' => 'dyslexie']],
		];

		$mentor = $this->createMock(originalClassName: IUser::class);
		$result = $this->service(sources: $sources, readsNames: true)->signalsFor(user: $mentor, l10n: $this->l10n());

		$this->assertSame(
			expected: [
				'rows' => [
					[
						'learnerId' => 'p1',
						'name' => 'Lisa van Dijk',
						'initials' => 'LD',
						'kind' => 'attendance',
						'kindLabel' => 'Absence',
						'what' => '2 lesson hours absent without notice',
					],
					['learnerId' => 'p2', 'name' => 'p2', 'initials' => 'P2', 'kind' => 'care', 'kindLabel' => 'Care', 'what' => 'Support request: dyslexie'],
				],
				'groupName' => '3HV-B',
			],
			actual: $result
		);
		$this->assertSame(expected: [['p1', 'p2', 'p3']], actual: $this->sourceReads);
	}//end testTheSignalsOfHerMentorGroupsAreWordedRows()

	/**
	 * Without signals there are no rows and no names or staff are read.
	 *
	 * @return void
	 */
	public function testNoSignalsIsAnEmptyListWithTheGroupName(): void {
		$result = $this->service(sources: [], readsNames: false)->signalsFor(user: $this->createMock(originalClassName: IUser::class), l10n: $this->l10n());

		$this->assertSame(expected: ['rows' => [], 'groupName' => '3HV-B'], actual: $result);
	}//end testNoSignalsIsAnEmptyListWithTheGroupName()

	/**
	 * A failed read is null and logged.
	 *
	 * @return void
	 */
	public function testAFailedReadIsNull(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[FirstTodayService] Signals in my class could not be read: {msg}',
			self::callback(
				callback: static fn (array $context): bool => $context['msg'] === 'register down' && $context['exception'] instanceof RuntimeException
			)
		);

		$service = $this->service(sources: [], readsNames: false, logger: $logger, failing: true);

		$this->assertNull(actual: $service->signalsFor(user: $this->createMock(originalClassName: IUser::class), l10n: $this->l10n()));
	}//end testAFailedReadIsNull()
}//end class
