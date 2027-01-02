<?php

/**
 * Learniq CourseBooking invoice-attention register test.
 *
 * The administration's list "Facturen die aandacht vragen" reads the company
 * bookings whose materialised `invoiceAttention` is true: past confirmation,
 * with no invoice yet or an overdue one. This pins the calculation's shape the
 * way OpenRegister stores it (a schema-level calculation with a backing
 * property, as Enrolment.certificateStatus) and runs its expression over the
 * scenarios with the four operators it uses.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-administration-sees-the-invoices-that-need-attention
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pins and runs CourseBooking's invoiceAttention calculation.
 */
class CourseBookingInvoiceAttentionRegisterTest extends TestCase {

	/**
	 * The shipped CourseBooking schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true);

		return $register['components']['schemas']['CourseBooking'];
	}//end schema()

	/**
	 * Evaluate the expression subset the calculation uses: and, or, eq, prop.
	 *
	 * @param mixed                $node The expression node.
	 * @param array<string, mixed> $row  The booking.
	 *
	 * @return mixed
	 */
	private static function evaluate(mixed $node, array $row): mixed {
		if (is_array($node) === false || array_is_list($node) === true) {
			return $node;
		}

		$operator = (string)array_key_first($node);
		$operands = $node[$operator];

		return match ($operator) {
			'prop' => ($row[$operands] ?? null),
			'eq' => (self::evaluate(node: $operands[0], row: $row) === self::evaluate(node: $operands[1], row: $row)),
			'and' => array_reduce($operands, static fn (bool $carry, mixed $part): bool => ($carry && (bool)self::evaluate(node: $part, row: $row)), true),
			'or' => array_reduce($operands, static fn (bool $carry, mixed $part): bool => ($carry || (bool)self::evaluate(node: $part, row: $row)), false),
			default => throw new RuntimeException('Operator outside the tested subset: ' . $operator),
		};
	}//end evaluate()

	/**
	 * The calculation is materialised onto a declared, read-only boolean.
	 *
	 * @return void
	 */
	public function testTheCalculationIsMaterialisedOntoAReadOnlyProperty(): void {
		$schema = self::schema();
		$calculation = $schema['x-openregister-calculations']['invoiceAttention'];

		$this->assertSame(expected: 'boolean', actual: $calculation['type']);
		$this->assertTrue(condition: $calculation['materialise']);
		$this->assertSame(expected: 'boolean', actual: $schema['properties']['invoiceAttention']['type']);
		$this->assertTrue(condition: $schema['properties']['invoiceAttention']['readOnly']);
	}//end testTheCalculationIsMaterialisedOntoAReadOnlyProperty()

	/**
	 * Confirmed without an invoice, or overdue, needs attention; received,
	 * cancelled, open and paid do not.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-a-booking-without-a-price
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-open-and-paid-invoices-stay-off-the-list
	 */
	public function testABookingPastConfirmationWithoutAnInvoiceOrOverdueNeedsAttention(): void {
		$expression = self::schema()['x-openregister-calculations']['invoiceAttention']['expression'];
		$cases = [
			'confirmed, no invoice' => [['lifecycle' => 'confirmed', 'invoiceRef' => null], true],
			'confirmed, empty reference' => [['lifecycle' => 'confirmed', 'invoiceRef' => ''], true],
			'completed, overdue' => [['lifecycle' => 'completed', 'invoiceRef' => 'inv-1', 'invoiceStatus' => 'overdue'], true],
			'confirmed, open' => [['lifecycle' => 'confirmed', 'invoiceRef' => 'inv-1184', 'invoiceStatus' => 'open'], false],
			'completed, paid' => [['lifecycle' => 'completed', 'invoiceRef' => 'inv-1122', 'invoiceStatus' => 'paid'], false],
			'received, no invoice' => [['lifecycle' => 'received', 'invoiceRef' => null], false],
			'cancelled, no invoice' => [['lifecycle' => 'cancelled'], false],
		];

		foreach ($cases as $name => [$row, $expected]) {
			$this->assertSame(expected: $expected, actual: self::evaluate(node: $expression, row: $row), message: $name);
		}
	}//end testABookingPastConfirmationWithoutAnInvoiceOrOverdueNeedsAttention()

	/**
	 * The administration's page lists exactly those bookings, read only.
	 *
	 * @return void
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-a-booking-without-a-price
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-open-and-paid-invoices-stay-off-the-list
	 */
	public function testTheAdministrationsPageListsThoseBookings(): void {
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.d/learning.json'), true);
		$pages = array_values(array_filter($manifest['pages'], static fn (array $page): bool => $page['id'] === 'InvoicesNeedingAttention'));

		$this->assertCount(expectedCount: 1, haystack: $pages);
		$this->assertSame(expected: 'course-booking', actual: $pages[0]['config']['schema']);
		$this->assertSame(expected: ['invoiceAttention' => true], actual: $pages[0]['config']['filter']);
		$this->assertTrue(condition: $pages[0]['config']['readOnly']);
	}//end testTheAdministrationsPageListsThoseBookings()
}//end class
