<?php

/**
 * Runtime values of the shipped Credential expiry and Enrolment deadline
 * calculations.
 *
 * The register declares these as `x-openregister-calculations` that
 * OpenRegister evaluates on every save and in its temporal sweep. The shape
 * tests elsewhere only read the declaration; this test evaluates the
 * shipped expressions on a record, with the operators they use (`if`, `eq`,
 * `ne`, `lt`, `lte`, `gte`, `and`, `prop`, `now`, `dateDiff` in whole days or
 * years), so a
 * changed threshold or a swapped branch shows up as a wrong value.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Evaluates the Credential and Enrolment calculations of the shipped register.
 */
#[CoversNothing]
class ExpiryAndDeadlineCalculationsTest extends TestCase {

	/**
	 * The fixed "now" every evaluation uses.
	 */
	private const NOW = '2026-03-02T10:00:00+01:00';

	/**
	 * The calculations of one schema in the shipped register.
	 *
	 * @param string $schema The schema name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function calculations(string $schema): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		$definition   = $register['components']['schemas'][$schema];
		$calculations = ($definition['x-openregister-calculations'] ?? []);
		foreach (($definition['properties'] ?? []) as $name => $property) {
			if (is_array($property) === true && isset($property['calculation']) === true) {
				$calculations[$name] = $property['calculation'];
			}
		}

		return $calculations;
	}//end calculations()

	/**
	 * Fill in the named calculations on a record, in order, so a later one
	 * reads the values of the earlier ones as OpenRegister materialises them.
	 *
	 * @param string               $schema The schema name.
	 * @param array<string, mixed> $record The stored fields.
	 * @param array<int, string>   $order  The calculations, dependencies first.
	 *
	 * @return array<string, mixed>
	 */
	private static function materialise(string $schema, array $record, array $order): array {
		$calculations = self::calculations(schema: $schema);
		foreach ($order as $name) {
			$record[$name] = self::evaluate(node: $calculations[$name]['expression'], record: $record);
		}

		return $record;
	}//end materialise()

	/**
	 * Evaluate one expression node.
	 *
	 * @param mixed                $node   The node.
	 * @param array<string, mixed> $record The record.
	 *
	 * @return mixed
	 */
	private static function evaluate(mixed $node, array $record): mixed {
		if (is_array($node) === false) {
			return $node;
		}

		if (array_is_list($node) === true) {
			return array_map(static fn (mixed $n): mixed => self::evaluate(node: $n, record: $record), $node);
		}

		$operator = (string)array_key_first($node);
		$args     = $node[$operator];
		switch ($operator) {
			case 'prop':
				return ($record[$args] ?? null);
			case 'now':
				return self::NOW;
			case 'if':
				$branch = 2;
				if ((bool)self::evaluate(node: $args[0], record: $record) === true) {
					$branch = 1;
				}
				return self::evaluate(node: $args[$branch], record: $record);
			case 'and':
				foreach ($args as $arg) {
					if ((bool)self::evaluate(node: $arg, record: $record) === false) {
						return false;
					}
				}
				return true;
			case 'eq':
			case 'ne':
			case 'lt':
			case 'lte':
			case 'gte':
				[$left, $right] = self::evaluate(node: $args, record: $record);
				return self::compare(operator: $operator, left: $left, right: $right);
			case 'dateDiff':
				$from = new DateTimeImmutable(self::resolveDate(value: $args['from'], record: $record));
				$to   = new DateTimeImmutable(self::resolveDate(value: $args['to'], record: $record));
				$format = ['days' => '%r%a', 'years' => '%r%y'][$args['unit']];
				return (int)$from->diff($to)->format($format);
			default:
				throw new RuntimeException('Operator not known to this test: ' . $operator);
		}//end switch
	}//end evaluate()

	/**
	 * Compare two values the way the expression means.
	 *
	 * @param string $operator eq, ne, lt or lte.
	 * @param mixed  $left     The left value.
	 * @param mixed  $right    The right value.
	 *
	 * @return bool
	 */
	private static function compare(string $operator, mixed $left, mixed $right): bool {
		if (is_string($left) === true && is_string($right) === true && strtotime($left) !== false && strtotime($right) !== false) {
			$left  = strtotime($left);
			$right = strtotime($right);
		}

		return match ($operator) {
			'eq' => $left === $right,
			'ne' => $left !== $right,
			'lt' => $left !== null && $left < $right,
			'lte' => $left !== null && $left <= $right,
			'gte' => $left !== null && $left >= $right,
		};
	}//end compare()

	/**
	 * A date argument: the literal `now` or an expression node.
	 *
	 * @param mixed                $value  The argument.
	 * @param array<string, mixed> $record The record.
	 *
	 * @return string
	 */
	private static function resolveDate(mixed $value, array $record): string {
		if ($value === 'now') {
			return self::NOW;
		}

		return (string)self::evaluate(node: $value, record: $record);
	}//end resolveDate()

	/**
	 * A date relative to NOW.
	 *
	 * @param string $modify A DateTime modifier such as "+20 days".
	 *
	 * @return string
	 */
	private static function fromNow(string $modify): string {
		return (new DateTimeImmutable(self::NOW))->modify($modify)->format(DATE_ATOM);
	}//end fromNow()

	/**
	 * An issued certificate without an expiry date has no days left and the
	 * status `none`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-a-certificate-without-an-expiry-date
	 */
	public function testACertificateWithoutAnExpiryDateHasStatusNone(): void {
		$credential = self::materialise(
			schema: 'Credential',
			record: ['lifecycle' => 'issued', 'expiresAt' => null],
			order: ['daysUntilExpiry', 'expiryStatus']
		);

		self::assertNull($credential['daysUntilExpiry']);
		self::assertSame('none', $credential['expiryStatus']);
	}//end testACertificateWithoutAnExpiryDateHasStatusNone()

	/**
	 * A certificate that lapses in 20 days shows 20 days left and is
	 * expiring soon; the bands around it are expiring, valid and expired.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/certification/spec.md#scenario-a-certificate-that-lapses-in-20-days
	 */
	public function testACertificateThatLapsesInTwentyDaysIsExpiringSoon(): void {
		$status = static fn (string $modify): array => self::materialise(
			schema: 'Credential',
			record: ['lifecycle' => 'issued', 'expiresAt' => self::fromNow(modify: $modify)],
			order: ['daysUntilExpiry', 'expiryStatus']
		);

		$soon = $status('+20 days');
		self::assertSame(20, $soon['daysUntilExpiry']);
		self::assertSame('expiring-soon', $soon['expiryStatus']);

		self::assertSame('expiring', $status('+60 days')['expiryStatus']);
		self::assertSame('valid', $status('+120 days')['expiryStatus']);
		self::assertSame('expired', $status('-1 day')['expiryStatus']);
	}//end testACertificateThatLapsesInTwentyDaysIsExpiringSoon()

	/**
	 * An active enrolment without a due date has no days remaining and is
	 * never overdue.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-an-enrolment-without-a-deadline-shows-none
	 */
	public function testAnEnrolmentWithoutADeadlineShowsNone(): void {
		$enrolment = self::materialise(
			schema: 'Enrolment',
			record: ['lifecycle' => 'active', 'dueDate' => null],
			order: ['daysRemaining', 'isOverdue']
		);

		self::assertNull($enrolment['daysRemaining']);
		self::assertFalse($enrolment['isOverdue']);
	}//end testAnEnrolmentWithoutADeadlineShowsNone()

	/**
	 * An active enrolment with five days left is not overdue and reads amber;
	 * with a month left it reads green.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-course-close-to-its-deadline-reads-amber
	 */
	public function testACourseCloseToItsDeadlineReadsAmber(): void {
		$rag = static fn (string $modify): array => self::materialise(
			schema: 'Enrolment',
			record: ['lifecycle' => 'active', 'dueDate' => self::fromNow(modify: $modify)],
			order: ['daysRemaining', 'isOverdue', 'ragStatus']
		);

		$close = $rag('+5 days');
		self::assertSame(5, $close['daysRemaining']);
		self::assertFalse($close['isOverdue']);
		self::assertSame('amber', $close['ragStatus']);

		self::assertSame('green', $rag('+30 days')['ragStatus']);
	}//end testACourseCloseToItsDeadlineReadsAmber()

	/**
	 * An active enrolment with a due date 30 days away carries that date and
	 * reads 30 days remaining, which is what the learner's course list shows.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-the-learner-reads-the-deadline-of-a-mandatory-course
	 */
	public function testTheLearnerReadsTheDeadlineOfAMandatoryCourse(): void {
		$dueDate   = self::fromNow(modify: '+30 days');
		$enrolment = self::materialise(
			schema: 'Enrolment',
			record: ['lifecycle' => 'active', 'dueDate' => $dueDate],
			order: ['daysRemaining', 'isOverdue']
		);

		self::assertSame($dueDate, $enrolment['dueDate']);
		self::assertSame(30, $enrolment['daysRemaining']);
		self::assertFalse($enrolment['isOverdue']);
	}//end testTheLearnerReadsTheDeadlineOfAMandatoryCourse()

	/**
	 * An active enrolment whose deadline was yesterday is overdue and reads red.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/enrolment/spec.md#scenario-a-course-past-its-deadline-reads-as-late
	 */
	public function testACoursePastItsDeadlineReadsAsLate(): void {
		$late = self::materialise(
			schema: 'Enrolment',
			record: ['lifecycle' => 'active', 'dueDate' => self::fromNow(modify: '-1 day')],
			order: ['daysRemaining', 'isOverdue', 'ragStatus']
		);

		self::assertTrue($late['isOverdue']);
		self::assertSame('red', $late['ragStatus']);
	}//end testACoursePastItsDeadlineReadsAsLate()

	/**
	 * A learner of 13 has the partial self-service rights, not the full ones.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-13-year-old-learner-has-partial-but-not-full-self-service-rights
	 */
	public function testAThirteenYearOldHasPartialButNotFullRights(): void {
		$profile = self::materialise(
			schema: 'LearnerProfile',
			record: ['birthDate' => substr(self::fromNow(modify: '-13 years'), 0, 10)],
			order: ['ageYears', 'hasPartialSelfServiceRights', 'hasFullSelfServiceRights']
		);

		self::assertSame(13, $profile['ageYears']);
		self::assertTrue($profile['hasPartialSelfServiceRights']);
		self::assertFalse($profile['hasFullSelfServiceRights']);
	}//end testAThirteenYearOldHasPartialButNotFullRights()

	/**
	 * A learner of 9 has neither right; at 16 both apply.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#scenario-a-learner-under-12-has-neither-self-service-right
	 */
	public function testALearnerUnderTwelveHasNeitherRight(): void {
		$rights = static fn (string $modify): array => self::materialise(
			schema: 'LearnerProfile',
			record: ['birthDate' => substr(self::fromNow(modify: $modify), 0, 10)],
			order: ['hasPartialSelfServiceRights', 'hasFullSelfServiceRights']
		);

		$nine = $rights('-9 years');
		self::assertFalse($nine['hasPartialSelfServiceRights']);
		self::assertFalse($nine['hasFullSelfServiceRights']);

		$sixteen = $rights('-16 years');
		self::assertTrue($sixteen['hasPartialSelfServiceRights']);
		self::assertTrue($sixteen['hasFullSelfServiceRights']);
	}//end testALearnerUnderTwelveHasNeitherRight()
}//end class
