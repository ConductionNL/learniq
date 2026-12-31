<?php

/**
 * The student's self-assessment action and page, as the portal receives them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-student-fills-in-her-own-estimate-per-work-process
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\PortalValueLabels;
use OCA\Learniq\Portal\StudentSelfAssessment;
use PHPUnit\Framework\TestCase;

/**
 * StudentSelfAssessment declares an update of her own row, limited to one field.
 */
class StudentSelfAssessmentTest extends TestCase {

	/**
	 * The action writes only the estimate and is scoped to her own row.
	 *
	 * @return void
	 */
	public function testTheActionUpdatesOnlyHerOwnEstimate(): void {
		$action = (new StudentSelfAssessment())->action();

		$this->assertSame(StudentSelfAssessment::ACTION, $action['id']);
		$this->assertSame('update', $action['type']);
		$this->assertSame('werkproces-progress', $action['schema']);
		$this->assertSame(['selfAssessment'], $action['fields']);
		$this->assertSame(['selfAssessment'], $action['requiredFields']);
		$this->assertSame('learnerRef', $action['scopeField']);
		$this->assertSame('learnerRef', $action['scopeClaim']);
	}//end testTheActionUpdatesOnlyHerOwnEstimate()

	/**
	 * The offered options are exactly the self-assessment values, in order.
	 *
	 * @return void
	 */
	public function testTheOptionsAreTheSelfAssessmentValues(): void {
		$action  = (new StudentSelfAssessment())->action();
		$options = $action['optionsProviders']['selfAssessment']['options'];

		$this->assertSame('static', $action['optionsProviders']['selfAssessment']['type']);
		$this->assertSame(array_keys(PortalValueLabels::SELF_ASSESSMENT), array_column($options, 'value'));
		$this->assertSame(array_values(PortalValueLabels::SELF_ASSESSMENT), array_column($options, 'label'));
	}//end testTheOptionsAreTheSelfAssessmentValues()

	/**
	 * The page is a record page on her placement, hidden from the menu, listing her work processes.
	 *
	 * @return void
	 */
	public function testThePageIsARecordPageOnHerPlacementWithHerWorkProcesses(): void {
		$page = (new StudentSelfAssessment())->page();

		$this->assertSame(StudentSelfAssessment::PAGE, $page['id']);
		$this->assertFalse($page['menu']);
		$this->assertSame('studentBpvPlacements', $page['record']['collection']);
		$this->assertSame('studentWorkProcesses', $page['blocks'][0]['collection']);
		$this->assertSame('bpvPlacementId', $page['blocks'][0]['recordField']);
	}//end testThePageIsARecordPageOnHerPlacementWithHerWorkProcesses()
}//end class
