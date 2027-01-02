<?php

/**
 * Learniq ProfileScopeChangeHandler unit tests.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Listener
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
 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-a-change-of-department-roles-or-job-title-re-runs-the-assignment-for-that-person
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Kernel\Contracts\RegulationAssignmentServiceInterface;
use OCA\Learniq\Listener\ProfileScopeChangeHandler;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ProfileScopeChangeHandler::handle().
 */
class ProfileScopeChangeHandlerTest extends TestCase {

	/**
	 * Profiles handed to assignPerson(), with the date.
	 *
	 * @var array<int, array{profile: array<string, mixed>, today: string}>
	 */
	private array $assigned = [];

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Reset the capture buffer.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->assigned = [];
	}//end setUp()

	/**
	 * Build a handler.
	 *
	 * @param string          $slug  The schema slug the resolver reports.
	 * @param \Throwable|null $throw     What assignPerson() throws, if anything.
	 * @param bool            $expectLog Whether the test sets expectations on the logger.
	 *
	 * @return ProfileScopeChangeHandler
	 */
	private function makeHandler(string $slug = 'learner-profile', ?\Throwable $throw = null, bool $expectLog = false): ProfileScopeChangeHandler {
		$assignment = $this->createStub(RegulationAssignmentServiceInterface::class);
		$assignment->method('assignPerson')->willReturnCallback(
			function (array $profile, string $today) use ($throw): array {
				if ($throw !== null) {
					throw $throw;
				}

				$this->assigned[] = ['profile' => $profile, 'today' => $today];
				return ['created' => ['e1', 'e2'], 'outOfScope' => ['e3']];
			}
		);

		$resolver = $this->createStub(ListenerSchemaResolverInterface::class);
		$resolver->method('guardSchemaSlug')->willReturn($slug);

		$time = $this->createStub(ITimeFactory::class);
		$time->method('getTime')->willReturn(1798761600);
		$this->logger = ($expectLog === true) ? $this->createMock(LoggerInterface::class) : $this->createStub(LoggerInterface::class);

		return new ProfileScopeChangeHandler($assignment, $resolver, $time, $this->logger);
	}//end makeHandler()

	/**
	 * A profile payload.
	 *
	 * @param array<string, mixed> $over Fields to override.
	 *
	 * @return array<string, mixed>
	 */
	private function profile(array $over = []): array {
		return array_merge(
			['id' => 'p-1', 'ncUserId' => 'sam', 'department' => 'Maintenance', 'roles' => ['a', 'b'], 'jobTitle' => 'Fitter'],
			$over
		);
	}//end profile()

	/**
	 * A new profile is assigned with today's UTC date.
	 *
	 * @return void
	 */
	public function testCreatedProfileIsAssignedWithTodaysDate(): void {
		$handler = $this->makeHandler();
		$handler->handle(new ObjectCreatedEvent(OrEntityFactory::make($this->profile(), 'learner-profile')));

		$this->assertCount(1, $this->assigned);
		$this->assertSame('2027-01-01', $this->assigned[0]['today']);
		$this->assertSame('sam', $this->assigned[0]['profile']['ncUserId']);
		$this->assertSame('p-1', $this->assigned[0]['profile']['id']);
	}//end testCreatedProfileIsAssignedWithTodaysDate()

	/**
	 * An object of another schema is ignored.
	 *
	 * @return void
	 */
	public function testOtherSchemaIsIgnored(): void {
		$handler = $this->makeHandler(slug: 'enrolment');
		$handler->handle(new ObjectCreatedEvent(OrEntityFactory::make($this->profile(), 'enrolment')));

		$this->assertSame([], $this->assigned);
	}//end testOtherSchemaIsIgnored()

	/**
	 * An event that is neither created nor updated is ignored.
	 *
	 * @return void
	 */
	public function testUnrelatedEventIsIgnored(): void {
		$this->makeHandler()->handle(new Event());

		$this->assertSame([], $this->assigned);
	}//end testUnrelatedEventIsIgnored()

	/**
	 * A changed department re-runs the assignment; a changed job title too.
	 *
	 * @return void
	 */
	public function testChangedScopeFieldReRunsAssignment(): void {
		$handler = $this->makeHandler();
		$old = OrEntityFactory::make($this->profile(), 'learner-profile');
		$handler->handle(new ObjectUpdatedEvent(OrEntityFactory::make($this->profile(['department' => 'Logistics']), 'learner-profile'), $old));
		$handler->handle(new ObjectUpdatedEvent(OrEntityFactory::make($this->profile(['jobTitle' => 'Lead']), 'learner-profile'), $old));

		$this->assertCount(2, $this->assigned);
		$this->assertSame('Logistics', $this->assigned[0]['profile']['department']);
		$this->assertSame('Lead', $this->assigned[1]['profile']['jobTitle']);
	}//end testChangedScopeFieldReRunsAssignment()

	/**
	 * A change outside the scope fields does nothing.
	 *
	 * @return void
	 */
	public function testUnrelatedFieldChangeDoesNothing(): void {
		$handler = $this->makeHandler();
		$old = OrEntityFactory::make($this->profile(), 'learner-profile');
		$handler->handle(new ObjectUpdatedEvent(OrEntityFactory::make($this->profile(['phone' => '06']), 'learner-profile'), $old));

		$this->assertSame([], $this->assigned);
	}//end testUnrelatedFieldChangeDoesNothing()

	/**
	 * Role order and empty-versus-missing are not changes.
	 *
	 * @return void
	 */
	public function testRoleOrderAndEmptyValuesAreNotChanges(): void {
		$handler = $this->makeHandler();
		$old = OrEntityFactory::make($this->profile(['roles' => ['a', 'b'], 'jobTitle' => '']), 'learner-profile');
		$new = $this->profile(['roles' => ['b', 'a']]);
		unset($new['jobTitle']);
		$handler->handle(new ObjectUpdatedEvent(OrEntityFactory::make($new, 'learner-profile'), $old));

		$this->assertSame([], $this->assigned);
	}//end testRoleOrderAndEmptyValuesAreNotChanges()

	/**
	 * Adding a role is a change.
	 *
	 * @return void
	 */
	public function testAddedRoleIsAChange(): void {
		$handler = $this->makeHandler();
		$old = OrEntityFactory::make($this->profile(), 'learner-profile');
		$handler->handle(new ObjectUpdatedEvent(OrEntityFactory::make($this->profile(['roles' => ['a', 'b', 'c']]), 'learner-profile'), $old));

		$this->assertCount(1, $this->assigned);
	}//end testAddedRoleIsAChange()

	/**
	 * A failed assignment is logged as a warning and does not escape.
	 *
	 * @return void
	 */
	public function testFailedAssignmentIsLoggedNotThrown(): void {
		$handler = $this->makeHandler(throw: new \RuntimeException('boom'), expectLog: true);
		$this->logger->expects($this->once())->method('warning')->with(
			$this->anything(),
			$this->callback(static fn(array $ctx): bool => $ctx['user'] === 'sam' && $ctx['msg'] === 'boom')
		);
		$this->logger->expects($this->never())->method('info');

		$handler->handle(new ObjectCreatedEvent(OrEntityFactory::make($this->profile(), 'learner-profile')));
	}//end testFailedAssignmentIsLoggedNotThrown()

	/**
	 * A successful run logs the created and out-of-scope counts.
	 *
	 * @return void
	 */
	public function testSuccessLogsCounts(): void {
		$handler = $this->makeHandler(expectLog: true);
		$this->logger->expects($this->once())->method('info')->with(
			$this->anything(),
			$this->callback(static fn(array $ctx): bool => $ctx['created'] === 2 && $ctx['out'] === 1)
		);

		$handler->handle(new ObjectCreatedEvent(OrEntityFactory::make($this->profile(), 'learner-profile')));
	}//end testSuccessLogsCounts()
}//end class
