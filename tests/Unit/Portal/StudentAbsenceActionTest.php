<?php

/**
 * Unit tests for StudentAbsenceAction: the pupil's "Report an absence" action.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/learniq
 *
 * @spec openspec/specs/portal-contribution/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ExcuseAttachmentField;
use OCA\Learniq\Portal\StudentAbsenceAction;
use PHPUnit\Framework\TestCase;

/**
 * A pupil reports herself absent with the same widgets her guardian gets.
 */
class StudentAbsenceActionTest extends TestCase {

	private const REASON_KIND = ['label' => 'Kind of reason', 'widget' => 'select', 'options' => ['ill', 'other']];

	/**
	 * The action creates an excuse request scoped to the pupil herself.
	 *
	 * @return void
	 */
	public function testTheActionCreatesAnExcuseRequestScopedToThePupil(): void {
		$action = (new StudentAbsenceAction())->action(reasonKind: self::REASON_KIND);

		$this->assertSame('createExcuseRequest', $action['id']);
		$this->assertSame('create', $action['type']);
		$this->assertSame('learniq', $action['register']);
		$this->assertSame('excuse-request', $action['schema']);
		$this->assertSame('learnerRef', $action['scopeField']);
		$this->assertSame('learnerRef', $action['scopeClaim']);
		$this->assertSame('low', $action['minTrust']);
		$this->assertSame('Report an absence', $action['label']);
		$this->assertSame('Report your absence', $action['submitLabel']);
	}//end testTheActionCreatesAnExcuseRequestScopedToThePupil()

	/**
	 * Every field the form asks for has a config, and no config is left without a field.
	 *
	 * @return void
	 */
	public function testEveryFieldHasAConfigAndNoConfigIsLeftOver(): void {
		$action = (new StudentAbsenceAction())->action(reasonKind: self::REASON_KIND);

		$this->assertSame(
			['dateFrom', 'dateTo', 'fromLessonHour', 'toLessonHour', 'reason', 'reasonKind', 'attachmentRef'],
			$action['fields']
		);
		$this->assertEqualsCanonicalizing($action['fields'], array_keys($action['fieldConfigs']));
	}//end testEveryFieldHasAConfigAndNoConfigIsLeftOver()

	/**
	 * Only the first day and the reason are required; an ill pupil may leave the last day open.
	 *
	 * @return void
	 */
	public function testOnlyTheFirstDayAndTheReasonAreRequired(): void {
		$configs = (new StudentAbsenceAction())->action(reasonKind: self::REASON_KIND)['fieldConfigs'];

		$this->assertTrue($configs['dateFrom']['required']);
		$this->assertTrue($configs['reason']['required']);
		$this->assertFalse($configs['dateTo']['required']);
		$this->assertFalse($configs['fromLessonHour']['required']);
		$this->assertFalse($configs['toLessonHour']['required']);
		$this->assertSame('dateChoices', $configs['dateFrom']['widget']);
		$this->assertSame('dateChoices', $configs['dateTo']['widget']);
		$this->assertStringContainsString('report better later', $configs['dateTo']['help']);
	}//end testOnlyTheFirstDayAndTheReasonAreRequired()

	/**
	 * The reason-kind config is the one handed in, and the attachment is the shared file field.
	 *
	 * @return void
	 */
	public function testTheReasonKindAndTheAttachmentAreTheSharedConfigs(): void {
		$configs = (new StudentAbsenceAction())->action(reasonKind: self::REASON_KIND)['fieldConfigs'];

		$this->assertSame(self::REASON_KIND, $configs['reasonKind']);
		$this->assertSame((new ExcuseAttachmentField())->config(), $configs['attachmentRef']);
	}//end testTheReasonKindAndTheAttachmentAreTheSharedConfigs()
}//end class
