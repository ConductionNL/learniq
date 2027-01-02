<?php

/**
 * A pupil's group line: derived, re-stamped after an enrolment change, and
 * queued only when the enrolment moved.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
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
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-guardian-menu-lists-each-child-with-its-group-and-teacher
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\BackgroundJob\LearnerGroupLabelRestampJob;
use OCA\Learniq\Listener\LearnerGroupLabelCascade;
use OCA\Learniq\Service\LearnerGroupLabel;
use OCA\Learniq\Service\LearnerGroupLabelRestamp;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Service\ReadableCopies;
use OCA\Learniq\Tests\Support\CapturingLogger;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\Learniq\Tests\Support\RegisterFaithfulStore;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Deferral\ListenerDeferralService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\Event;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * "Groep 7 · Meester Daan" on Vera's profile.
 */
class LearnerGroupLabelTest extends TestCase {

	private const VERA = 'ee010008-0000-4000-8000-000000000415';

	private RegisterFaithfulStore $store;

	/**
	 * The store, with Vera, her old and her current enrolment, and two groups.
	 *
	 * @return ObjectService
	 */
	private function objects(): ObjectService {
		$this->store = new RegisterFaithfulStore();
		$this->store->rows = [
			'learner-profile' => [
				['id' => self::VERA, 'givenName' => 'Vera', 'roles' => ['learner'], 'groupLabel' => 'Groep 6'],
				['id' => 'guardian', 'givenName' => 'Fatima', 'roles' => ['parent']],
			],
			'enrolment' => [
				['id' => 'e-old', 'learnerRef' => self::VERA, 'cohortId' => 'g6', 'cohortName' => 'Groep 6', 'lifecycle' => 'completed', 'inschrijvingDate' => '2025-08-18'],
				['id' => 'e-now', 'learnerRef' => self::VERA, 'cohortId' => 'g7', 'cohortName' => 'Groep 7', 'lifecycle' => 'active', 'inschrijvingDate' => '2026-08-17'],
			],
			'cohort' => [
				['id' => 'g6', 'name' => 'Groep 6', 'teacherIds' => ['po-leerkracht-05']],
				['id' => 'g7', 'name' => 'Groep 7', 'teacherIds' => ['po-leerkracht-09']],
			],
		];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(
			fn (array $config = [], bool $_rbac = true, bool $_multitenancy = true): array => $this->store->findAll($config, $_rbac, $_multitenancy)
		);
		$objectService->method('saveObject')->willReturnCallback(
			fn (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) => $this->store->save((string)($options->target->schema), $object, ($options->uuid))
		);
		return $objectService;
	}//end objects()

	/**
	 * A user manager that knows Meester Daan; everyone else reads as their uid.
	 *
	 * @return IUserManager
	 */
	private function users(): IUserManager {
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturnCallback(static fn (string $uid): string => ($uid === 'po-leerkracht-09' ? 'Meester Daan' : $uid));
		return $users;
	}//end users()

	/**
	 * The line names the active group and its teacher; a guardian and a profile without id get none.
	 *
	 * @return void
	 */
	public function testTheLineNamesTheActiveGroupAndItsTeacher(): void {
		$label = new LearnerGroupLabel(objectService: $this->objects(), users: $this->users());

		self::assertSame('Groep 7 · Meester Daan', $label->derive(['id' => self::VERA, 'roles' => ['learner']]));
		self::assertNull($label->derive(['id' => 'guardian', 'roles' => ['parent']]));
		self::assertNull($label->derive(['roles' => ['learner']]));

		// A teacher without a display name of their own is left out, never shown as a user id.
		$this->store->rows['cohort'][1]['teacherIds'] = ['po-leerkracht-10'];
		self::assertSame('Groep 7', $label->derive(['id' => self::VERA, 'roles' => ['learner']]));
	}//end testTheLineNamesTheActiveGroupAndItsTeacher()

	/**
	 * The child's page names the group's teacher and whom its message goes to;
	 * a teacher without a display name, or no group, gives neither.
	 *
	 * @return void
	 */
	public function testTheTeacherIsNamedWithTheUserTheMessageGoesTo(): void {
		$label = new LearnerGroupLabel(objectService: $this->objects(), users: $this->users());

		self::assertSame(['teacherName' => 'Meester Daan', 'teacherRef' => 'po-leerkracht-09'], $label->teacher(['id' => self::VERA, 'roles' => ['learner']]));
		self::assertSame(['teacherName' => null, 'teacherRef' => null], $label->teacher(['id' => 'guardian', 'roles' => ['parent']]));

		$this->store->rows['cohort'][1]['teacherIds'] = ['po-leerkracht-10'];
		self::assertSame(['teacherName' => null, 'teacherRef' => null], $label->teacher(['id' => self::VERA, 'roles' => ['learner']]));
	}//end testTheTeacherIsNamedWithTheUserTheMessageGoesTo()

	/**
	 * The readable-copy stamp carries the line for a learner profile.
	 *
	 * @return void
	 * @spec   openspec/specs/portal-contribution/spec.md#scenario-vera-reads-as-groep-7-meester-daan
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-vera-reads-as-groep-7--meester-daan
	 */
	public function testTheReadableCopiesCoverTheLearnerProfile(): void {
		$copies = new ReadableCopies(objectService: $this->objects(), users: $this->users());

		self::assertTrue($copies->covers('learner-profile'));
		self::assertSame(
			['groupLabel' => 'Groep 7 · Meester Daan', 'fullName' => null, 'teacherName' => 'Meester Daan', 'teacherRef' => 'po-leerkracht-09'],
			$copies->derive('learner-profile', ['id' => self::VERA, 'roles' => ['learner']])
		);
	}//end testTheReadableCopiesCoverTheLearnerProfile()

	/**
	 * The re-stamp writes a moved line once, and nothing when it already holds.
	 *
	 * @return void
	 * @spec openspec/specs/portal-contribution/spec.md#scenario-vera-reads-as-groep-7--meester-daan
	 */
	public function testTheRestampWritesOnlyAMovedLine(): void {
		$restamp = new LearnerGroupLabelRestamp(objectService: $this->objects(), users: $this->users(), logger: new NullLogger());

		self::assertTrue($restamp->restamp(self::VERA));
		$vera = array_values(array_filter($this->store->rows['learner-profile'], static fn (array $r): bool => ($r['id'] ?? '') === self::VERA))[0];
		self::assertSame('Groep 7 · Meester Daan', $vera['groupLabel']);
		self::assertSame('Meester Daan', $vera['teacherName']);
		self::assertSame('po-leerkracht-09', $vera['teacherRef']);
		self::assertSame('Vera', $vera['givenName'], 'the rest of the profile is kept');
		self::assertFalse($restamp->restamp(self::VERA), 'a line that already holds is not written again');
	}//end testTheRestampWritesOnlyAMovedLine()

	/**
	 * An empty or unknown profile id is not written; a failing read is logged and not written.
	 *
	 * @return void
	 */
	public function testTheRestampSkipsAMissingProfileAndLogsAFailure(): void {
		$unknown = $this->createMock(ObjectService::class);
		$unknown->expects(self::once())->method('findAll')->willReturn([['id' => 'someone-else']]);
		$unknown->expects(self::never())->method('saveObject');
		$restamp = new LearnerGroupLabelRestamp(objectService: $unknown, users: $this->users(), logger: new NullLogger());
		self::assertFalse($restamp->restamp(''), 'an empty id is never read');
		self::assertFalse($restamp->restamp('no-such-profile'), 'only the profile read, no group derived');

		$failing = $this->createMock(ObjectService::class);
		$failing->method('findAll')->willThrowException(new RuntimeException('store down'));
		$failing->expects(self::never())->method('saveObject');
		$logger  = new CapturingLogger();
		$restamp = new LearnerGroupLabelRestamp(objectService: $failing, users: $this->users(), logger: $logger);

		self::assertFalse($restamp->restamp(self::VERA));
		self::assertCount(1, $logger->records);
		self::assertSame('warning', $logger->records[0]['level']);
		self::assertSame(['id' => self::VERA, 'msg' => 'store down'], $logger->records[0]['context']);
	}//end testTheRestampSkipsAMissingProfileAndLogsAFailure()

	/**
	 * A new enrolment or a move queues the pupil once; an unrelated edit queues nothing.
	 *
	 * @return void
	 */
	public function testTheCascadeQueuesOnlyWhenTheEnrolmentMoved(): void {
		$deferred = [];
		$deferral = $this->createMock(ListenerDeferralService::class);
		$deferral->method('defer')->willReturnCallback(
			function (string $jobClass, array $entry, int $chunkSize = 50, ?string $dedupeKey = null) use (&$deferred): void {
				$deferred[] = [$jobClass, $entry, $dedupeKey];
			}
		);
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('guardSchemaSlug')->willReturn('enrolment');
		$cascade = new LearnerGroupLabelCascade(schemaResolver: $resolver, deferral: $deferral);

		$before = ['learnerRef' => self::VERA, 'cohortId' => 'g6', 'cohortName' => 'Groep 6', 'lifecycle' => 'active', 'volgnummer' => 3];
		$cascade->handle(new ObjectCreatedEvent(OrEntityFactory::make($before, 'enrolment')));
		$cascade->handle(new ObjectUpdatedEvent(OrEntityFactory::make(array_merge($before, ['volgnummer' => 4]), 'enrolment'), OrEntityFactory::make($before, 'enrolment')));
		$cascade->handle(new ObjectUpdatedEvent(OrEntityFactory::make(array_merge($before, ['cohortId' => 'g7']), 'enrolment'), OrEntityFactory::make($before, 'enrolment')));

		self::assertSame(
			[
				[LearnerGroupLabelRestampJob::class, ['learnerRef' => self::VERA], 'learner-group-label:' . self::VERA],
				[LearnerGroupLabelRestampJob::class, ['learnerRef' => self::VERA], 'learner-group-label:' . self::VERA],
			],
			$deferred
		);
	}//end testTheCascadeQueuesOnlyWhenTheEnrolmentMoved()

	/**
	 * A label over an ObjectService that answers plain arrays (or junk) per schema.
	 *
	 * @param array<string, list<mixed>> $rows Rows per schema.
	 *
	 * @return LearnerGroupLabel
	 */
	private function arrayLabel(array $rows): LearnerGroupLabel {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('findAll')->willReturnCallback(static fn (array $config): array => $rows[$config['filters']['schema']] ?? []);

		return new LearnerGroupLabel(objectService: $objectService, users: $this->users());
	}//end arrayLabel()

	/**
	 * No active enrolment gives no line; an enrolment without a group, or whose
	 * group is gone, falls back to the enrolment's copy of the name; junk rows are skipped.
	 *
	 * @return void
	 */
	public function testTheEnrolmentsCopyOfTheNameIsTheFallback(): void {
		$vera = ['id' => self::VERA, 'roles' => ['learner']];

		self::assertNull($this->arrayLabel(['enrolment' => ['junk']])->derive($vera));

		$noGroup = ['learnerRef' => self::VERA, 'cohortName' => 'Groep 5', 'lifecycle' => 'active'];
		self::assertSame('Groep 5', $this->arrayLabel(['enrolment' => [$noGroup]])->derive($vera));

		$goneGroup = ['cohortId' => 'g-gone'] + $noGroup;
		self::assertSame('Groep 5', $this->arrayLabel(['enrolment' => [$goneGroup], 'cohort' => [['id' => 'g-other', 'name' => 'Groep 8']]])->derive($vera));

		$found = ['cohortId' => 'g7'] + $noGroup;
		self::assertSame(
			'Groep 7 · Meester Daan',
			$this->arrayLabel(['enrolment' => [$found], 'cohort' => [['id' => 'g7', 'name' => 'Groep 7', 'teacherIds' => ['po-leerkracht-09']]]])->derive($vera)
		);
	}//end testTheEnrolmentsCopyOfTheNameIsTheFallback()

	/**
	 * Another kind of event, another schema and a schema that cannot be
	 * resolved queue nothing.
	 *
	 * @return void
	 */
	public function testTheCascadeIgnoresOtherEventsAndSchemas(): void {
		$deferral = $this->createMock(ListenerDeferralService::class);
		$deferral->expects($this->never())->method('defer');
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->expects($this->exactly(2))->method('guardSchemaSlug')->willReturnOnConsecutiveCalls(
			'cohort',
			$this->throwException(new RuntimeException('no schema'))
		);
		$cascade = new LearnerGroupLabelCascade(schemaResolver: $resolver, deferral: $deferral);
		$row     = ['learnerRef' => self::VERA, 'cohortId' => 'g6'];

		$cascade->handle(new Event());
		$cascade->handle(new ObjectCreatedEvent(OrEntityFactory::make($row, 'cohort')));
		$cascade->handle(new ObjectCreatedEvent(OrEntityFactory::make($row, 'enrolment')));
	}//end testTheCascadeIgnoresOtherEventsAndSchemas()
}//end class
