<?php

/**
 * The post-write cascades that react to one learniq schema are subscribed
 * through the filtered boot table, for exactly the schema their own guard
 * tests, and no longer as plain listeners built on every object write.
 *
 * @category Test
 * @package  OCA\Learniq\Tests\Unit\Listener\Registrar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener\Registrar;

use OCA\Learniq\Listener\BpvVisitPhaseRollup;
use OCA\Learniq\Listener\HourWeekTotalRollup;
use OCA\Learniq\Listener\LearnerGroupLabelCascade;
use OCA\Learniq\Listener\ProfileScopeChangeHandler;
use OCA\Learniq\Listener\Registrar\BootListenerRegistrar;
use OCA\Learniq\Listener\Registrar\IntegrityListenerRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests the narrowing of four post-write cascades to their own schema.
 */
class PostWriteListenerNarrowingTest extends TestCase {

	/**
	 * Each narrowed listener with the guard constant naming its schema.
	 *
	 * @var array<class-string, string>
	 */
	private const GUARDS = [
		ProfileScopeChangeHandler::class => 'PROFILE_SCHEMA',
		LearnerGroupLabelCascade::class => 'ENROLMENT_SCHEMA',
		HourWeekTotalRollup::class => 'WEEK_SCHEMA',
		BpvVisitPhaseRollup::class => 'VISIT_SCHEMA',
	];

	/**
	 * The filter of every entry is the learniq register and the schema the listener's guard tests.
	 *
	 * @return void
	 */
	public function testEachEntryFiltersOnTheSchemaItsGuardTests(): void {
		$entries = (new ReflectionClass(BootListenerRegistrar::class))->getConstant('POST_WRITE_LISTENERS');

		$seen = [];
		foreach ($entries as [$event, $listener, $registers, $schemas]) {
			self::assertArrayHasKey($listener, self::GUARDS);
			$guarded = (new ReflectionClass($listener))->getConstant(self::GUARDS[$listener]);
			self::assertSame(['learniq'], $registers, $listener);
			self::assertSame([$guarded], $schemas, $listener);
			$seen[$listener][] = substr($event, (int) strrpos($event, '\\') + 1);
		}

		foreach (array_keys(self::GUARDS) as $listener) {
			self::assertSame(['ObjectCreatedEvent', 'ObjectUpdatedEvent'], $seen[$listener], $listener);
		}
	}//end testEachEntryFiltersOnTheSchemaItsGuardTests()

	/**
	 * The integrity registrar no longer registers them unfiltered.
	 *
	 * @return void
	 */
	public function testTheIntegrityRegistrarNoLongerRegistersThemUnfiltered(): void {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(
			static function (string $event, string $listener) use (&$registered): void {
				$registered[] = $listener;
			}
		);

		(new IntegrityListenerRegistrar())->register(context: $context);

		self::assertNotSame([], $registered);
		foreach (array_keys(self::GUARDS) as $listener) {
			self::assertNotContains($listener, $registered);
		}
	}//end testTheIntegrityRegistrarNoLongerRegistersThemUnfiltered()
}//end class
