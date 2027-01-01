<?php
/**
 * Learniq TimetablingContractBindings tests
 *
 * Every contract the bindings name is aliased to its implementation, and
 * nothing else is registered.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Timetabling
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Timetabling;

use OCA\Learniq\Kernel\Contracts\ContactHoursCalendarInterface;
use OCA\Learniq\Kernel\Contracts\PlanninqTimetableImportInterface;
use OCA\Learniq\Kernel\Contracts\SessionChangeInputInterface;
use OCA\Learniq\Kernel\Contracts\SessionSeriesInterface;
use OCA\Learniq\Kernel\Contracts\TimetableConflictDetectorInterface;
use OCA\Learniq\Kernel\Contracts\TimetableSourceResolverInterface;
use OCA\Learniq\Timetabling\ContactHoursCalendar;
use OCA\Learniq\Timetabling\PlanninqTimetableImport;
use OCA\Learniq\Timetabling\SessionChangeInput;
use OCA\Learniq\Timetabling\SessionSeries;
use OCA\Learniq\Timetabling\Source\TimetableSourceResolver;
use OCA\Learniq\Timetabling\TimetableConflictDetector;
use OCA\Learniq\Timetabling\TimetablingContractBindings;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimetablingContractBindings::class)]
class TimetablingContractBindingsTest extends TestCase {

	/**
	 * Registering the bindings aliases each contract to its implementation.
	 *
	 * @return void
	 */
	public function testEveryContractIsAliasedToItsImplementation(): void {
		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->expects(self::exactly(6))
			->method('registerServiceAlias')
			->willReturnCallback(
				static function (string $alias, string $target) use (&$registered, $context): IRegistrationContext {
					$registered[$alias] = $target;
					return $context;
				}
			);

		(new TimetablingContractBindings())->register(context: $context);

		self::assertSame(
			[
				ContactHoursCalendarInterface::class      => ContactHoursCalendar::class,
				PlanninqTimetableImportInterface::class   => PlanninqTimetableImport::class,
				SessionChangeInputInterface::class        => SessionChangeInput::class,
				SessionSeriesInterface::class             => SessionSeries::class,
				TimetableConflictDetectorInterface::class => TimetableConflictDetector::class,
				TimetableSourceResolverInterface::class   => TimetableSourceResolver::class,
			],
			$registered
		);
	}//end testEveryContractIsAliasedToItsImplementation()
}//end class
