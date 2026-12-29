<?php

/**
 * Records who gave a guardian's consent to a subject choice, and keeps it once given.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/school-structure/spec.md#requirement-guardian-consent-gates-a-minor-s-subject-choice-submission
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Kernel\Contracts\ListenerSchemaResolverInterface;
use OCA\Learniq\Listener\PreWriteListenerRouter;
use OCA\Learniq\Listener\SubjectChoiceConsentStamp;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Learniq\Listener\SubjectChoiceConsentStamp::class)]
#[UsesClass(\OCA\Learniq\Listener\WrittenObject::class)]
class SubjectChoiceConsentStampTest extends TestCase {

	/**
	 * A stamp for the given schema and signed-in user.
	 *
	 * @param string|null $uid    The signed-in user, or null for none.
	 * @param string|null $schema The schema slug the resolver gives; null makes it throw.
	 *
	 * @return SubjectChoiceConsentStamp
	 */
	private function stamp(?string $uid='guardian', ?string $schema='subject-choice'): SubjectChoiceConsentStamp {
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

		return new SubjectChoiceConsentStamp($resolver, $session);
	}//end stamp()

	/**
	 * A create event carrying the given values.
	 *
	 * @param array<string, mixed> $values The values.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function created(array $values): ObjectCreatingEvent {
		return new ObjectCreatingEvent(OrEntityFactory::make($values + ['id' => 'c1'], 'subject-choice'));
	}//end created()

	/**
	 * An update event from the old values to the new ones.
	 *
	 * @param array<string, mixed> $new The new values.
	 * @param array<string, mixed> $old The stored values.
	 *
	 * @return ObjectUpdatingEvent
	 */
	private function updated(array $new, array $old): ObjectUpdatingEvent {
		return new ObjectUpdatingEvent(
			OrEntityFactory::make($new + ['id' => 'c1'], 'subject-choice'),
			OrEntityFactory::make($old + ['id' => 'c1'], 'subject-choice')
		);
	}//end updated()

	/**
	 * Consent given on a new choice is stamped with the signed-in user.
	 *
	 * @return void
	 */
	public function testConsentGivenOnACreateIsStamped(): void {
		$event = $this->created(['guardianConsentGiven' => true]);

		$this->stamp()->handle($event);

		$this->assertSame(['guardianConsentBy' => 'guardian'], $event->getModifiedData());
	}//end testConsentGivenOnACreateIsStamped()

	/**
	 * No consent clears the stamp.
	 *
	 * @return void
	 */
	public function testNoConsentClearsTheStamp(): void {
		$event = $this->updated(['guardianConsentGiven' => false], ['guardianConsentGiven' => true, 'guardianConsentBy' => 'guardian']);

		$this->stamp()->handle($event);

		$this->assertSame(['guardianConsentBy' => null], $event->getModifiedData());
	}//end testNoConsentClearsTheStamp()

	/**
	 * Consent that was already given keeps its first giver, whoever saves it again.
	 *
	 * @return void
	 */
	public function testConsentAlreadyGivenKeepsItsFirstGiver(): void {
		$event = $this->updated(
			['guardianConsentGiven' => true],
			['guardianConsentGiven' => true, 'guardianConsentBy' => 'first-guardian']
		);

		$this->stamp(uid: 'second-guardian')->handle($event);

		$this->assertSame(['guardianConsentBy' => 'first-guardian'], $event->getModifiedData());
	}//end testConsentAlreadyGivenKeepsItsFirstGiver()

	/**
	 * Consent newly given on an update, or given before without a recorded giver, is stamped with the user.
	 *
	 * @return void
	 */
	public function testNewConsentOnAnUpdateIsStamped(): void {
		$new = $this->updated(['guardianConsentGiven' => true], ['guardianConsentGiven' => false]);
		$this->stamp()->handle($new);
		$this->assertSame(['guardianConsentBy' => 'guardian'], $new->getModifiedData());

		$unrecorded = $this->updated(['guardianConsentGiven' => true], ['guardianConsentGiven' => true, 'guardianConsentBy' => '']);
		$this->stamp()->handle($unrecorded);
		$this->assertSame(['guardianConsentBy' => 'guardian'], $unrecorded->getModifiedData());
	}//end testNewConsentOnAnUpdateIsStamped()

	/**
	 * Without a signed-in user the stored giver is kept and nobody is invented.
	 *
	 * @return void
	 */
	public function testWithoutAUserTheStoredGiverIsKept(): void {
		$kept = $this->updated(['guardianConsentGiven' => true], ['guardianConsentGiven' => true, 'guardianConsentBy' => 'first-guardian']);
		$this->stamp(uid: null)->handle($kept);
		$this->assertSame(['guardianConsentBy' => 'first-guardian'], $kept->getModifiedData());

		$none = $this->created(['guardianConsentGiven' => true]);
		$this->stamp(uid: null)->handle($none);
		$this->assertSame(['guardianConsentBy' => null], $none->getModifiedData());
	}//end testWithoutAUserTheStoredGiverIsKept()

	/**
	 * Other schemas, an unresolvable schema, a stopped event and other events are left alone.
	 *
	 * @return void
	 */
	public function testOtherWritesAreLeftAlone(): void {
		$other = $this->created(['guardianConsentGiven' => true]);
		$this->stamp(schema: 'grade-entry')->handle($other);
		$this->assertSame([], $other->getModifiedData());

		$unknown = $this->created(['guardianConsentGiven' => true]);
		$this->stamp(schema: null)->handle($unknown);
		$this->assertSame([], $unknown->getModifiedData());

		$stopped = $this->created(['guardianConsentGiven' => true]);
		$stopped->stopPropagation();
		$this->stamp()->handle($stopped);
		$this->assertSame([], $stopped->getModifiedData());

		$deleting = new ObjectDeletingEvent(OrEntityFactory::make(['id' => 'c1'], 'subject-choice'));
		$this->stamp()->handle($deleting);
		$this->assertFalse($deleting->isPropagationStopped());
	}//end testOtherWritesAreLeftAlone()

	/**
	 * A giver the client sends is replaced by the signed-in user.
	 *
	 * @return void
	 */
	public function testAGiverSentByTheClientIsReplaced(): void {
		$event = $this->created(['guardianConsentGiven' => true, 'guardianConsentBy' => 'someone-else']);

		$this->stamp()->handle($event);

		$this->assertSame(['guardianConsentBy' => 'guardian'], $event->getModifiedData());
	}//end testAGiverSentByTheClientIsReplaced()

	/**
	 * The stamp is routed on both create and update of a subject choice.
	 *
	 * @return void
	 */
	public function testTheStampIsRoutedForCreateAndUpdate(): void {
		$routed = [];
		foreach (PreWriteListenerRouter::LISTENERS as $entry) {
			if ($entry[1] === SubjectChoiceConsentStamp::class) {
				$routed[] = $entry[0];
			}
		}

		$this->assertContains(ObjectCreatingEvent::class, $routed);
		$this->assertContains(ObjectUpdatingEvent::class, $routed);
	}//end testTheStampIsRoutedForCreateAndUpdate()
}//end class
