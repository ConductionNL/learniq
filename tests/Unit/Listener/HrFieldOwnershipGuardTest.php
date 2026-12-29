<?php

/**
 * A profile's HR-owned fields can only be changed by the HR feed.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/compliance-rule-coverage/spec.md#requirement-the-hr-system-owns-a-persons-department-roles-manager-and-job-title
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\HrFieldOwnershipGuard;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Listener\HrFieldOwnershipGuard::class)]
class HrFieldOwnershipGuardTest extends TestCase {

	/**
	 * A guard for the given schema, signed-in user and configured feed user.
	 *
	 * @param string|null $uid    The signed-in user, or null for none.
	 * @param string      $feed   The configured HR feed user.
	 * @param string|null $schema The schema slug the resolver gives; null makes it throw.
	 *
	 * @return HrFieldOwnershipGuard
	 */
	private function guard(?string $uid='teacher', string $feed='hr-feed', ?string $schema='learner-profile'): HrFieldOwnershipGuard {
		$resolver = $this->createMock(originalClassName: ListenerSchemaResolverInterface::class);
		if ($schema === null) {
			$resolver->method('guardSchemaSlug')->willThrowException(new RuntimeException('no mapper'));
		} else {
			$resolver->method('guardSchemaSlug')->willReturn($schema);
		}

		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('getValueString')->willReturn($feed);

		return new HrFieldOwnershipGuard($resolver, $session, $config);
	}//end guard()

	/**
	 * An update event of a profile whose HR source is set.
	 *
	 * @param array<string, mixed> $new The new values.
	 * @param array<string, mixed> $old The values stored now.
	 *
	 * @return ObjectUpdatingEvent
	 */
	private function update(array $new, array $old=[]): ObjectUpdatingEvent {
		$old += ['id' => 'p1', 'hrSource' => 'Afas', 'department' => 'Care', 'roles' => ['b', 'a'], 'jobTitle' => 'Nurse'];

		return new ObjectUpdatingEvent(OrEntityFactory::make($new + ['id' => 'p1'], 'learner-profile'), OrEntityFactory::make($old, 'learner-profile'));
	}//end update()

	/**
	 * A person changing an HR-owned field is refused, naming the field and its source.
	 *
	 * @return void
	 */
	public function testAnHrOwnedFieldCannotBeChangedByAPerson(): void {
		$event = $this->update(['department' => 'Cure', 'jobTitle' => 'Chief']);

		$this->guard()->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertSame('hr-owned-field', $event->getErrors()['reason']);
		$this->assertSame('department, jobTitle comes from Afas and can only be changed there.', $event->getErrors()['message']);
	}//end testAnHrOwnedFieldCannotBeChangedByAPerson()

	/**
	 * Unchanged values, a reordered list, an empty-for-absent value and a field the request leaves out are not changes.
	 *
	 * @return void
	 */
	public function testNothingChangedIsLetThrough(): void {
		$same = $this->update(['department' => 'Care', 'roles' => ['a', 'b'], 'managerId' => '', 'name' => 'New name']);
		$this->guard()->handle($same);
		$this->assertFalse($same->isPropagationStopped());

		$left = $this->update(['name' => 'Only the name']);
		$this->guard()->handle($left);
		$this->assertFalse($left->isPropagationStopped());
	}//end testNothingChangedIsLetThrough()

	/**
	 * The HR feed user, and a write with no user at all (a job), may change the fields.
	 *
	 * @return void
	 */
	public function testTheFeedMayChangeTheFields(): void {
		$byFeed = $this->update(['department' => 'Cure']);
		$this->guard(uid: 'hr-feed')->handle($byFeed);
		$this->assertFalse($byFeed->isPropagationStopped());

		$byJob = $this->update(['department' => 'Cure']);
		$this->guard(uid: null)->handle($byJob);
		$this->assertFalse($byJob->isPropagationStopped());

		$noFeedConfigured = $this->update(['department' => 'Cure']);
		$this->guard(feed: '')->handle($noFeedConfigured);
		$this->assertTrue($noFeedConfigured->isPropagationStopped());
	}//end testTheFeedMayChangeTheFields()

	/**
	 * A profile without an HR source, another schema, an unknown schema and a create event are left alone.
	 *
	 * @return void
	 */
	public function testOtherWritesAreLeftAlone(): void {
		$noSource = $this->update(['department' => 'Cure'], ['hrSource' => '']);
		$this->guard()->handle($noSource);
		$this->assertFalse($noSource->isPropagationStopped());

		$other = $this->update(['department' => 'Cure']);
		$this->guard(schema: 'grade-entry')->handle($other);
		$this->assertFalse($other->isPropagationStopped());

		$unknown = $this->update(['department' => 'Cure']);
		$this->guard(schema: null)->handle($unknown);
		$this->assertFalse($unknown->isPropagationStopped());

		$created = new ObjectCreatingEvent(OrEntityFactory::make(['id' => 'p1', 'department' => 'Cure'], 'learner-profile'));
		$this->guard()->handle($created);
		$this->assertFalse($created->isPropagationStopped());
	}//end testOtherWritesAreLeftAlone()
}//end class
