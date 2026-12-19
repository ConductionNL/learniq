<?php

/**
 * The conditional read entries of the rbac-groups spec, evaluated over the
 * shipped authorization blocks with OpenRegister's own condition matcher.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Register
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
 * @spec openspec/specs/rbac-groups/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Register;

use OCA\Learniq\Tests\Support\OrReadVerdict;
use PHPUnit\Framework\TestCase;

/**
 * A care-team member reads a dossier note they did not write; a reporter
 * reads the incident they recorded.
 */
class ConditionalReadEntriesTest extends TestCase {
	use OrReadVerdict;

	/**
	 * A dossier note by mentor-1 that names coordinator-3 in its care team.
	 *
	 * @return array<string, mixed>
	 */
	private static function note(): array {
		return [
			'id'              => 'note-1',
			'authorId'        => 'mentor-1',
			'careTeamUserIds' => ['coordinator-3'],
			'learnerId'       => 'pupil-noor',
			'body'            => 'Noor had a hard week.',
			'tenant_id'       => 'school',
		];
	}//end note()

	/**
	 * Coordinator-3 is not the author and in none of the staff groups, and
	 * still reads the note through the care-team entry. A colleague who is
	 * not named does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-groups/spec.md#scenario-a-named-care-team-member-can-read-a-note-they-did-not-author
	 */
	public function testANamedCareTeamMemberReadsANoteTheyDidNotAuthor(): void {
		$authorization = self::shippedAuthorization(slug: 'dossier-note');

		self::assertTrue($this->canRead(authorization: $authorization, object: self::note(), userId: 'coordinator-3', groups: ['authenticated'], owner: 'mentor-1'));
		self::assertFalse($this->canRead(authorization: $authorization, object: self::note(), userId: 'coordinator-4', groups: ['authenticated'], owner: 'mentor-1'));
	}//end testANamedCareTeamMemberReadsANoteTheyDidNotAuthor()

	/**
	 * A colleague in no staff group who reported a first-aid incident reads
	 * it back through the reporter entry; another colleague does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pupil-dossier/spec.md#scenario-the-reporter-reads-the-incident-they-recorded
	 */
	public function testTheReporterReadsTheIncidentTheyRecorded(): void {
		$authorization = self::shippedAuthorization(slug: 'first-aid-incident');
		$incident = ['id' => 'inc-1', 'reportedBy' => 'medewerker-007', 'learnerId' => 'pupil-noor', 'severity' => 'medium', 'tenant_id' => 'school'];

		self::assertTrue($this->canRead(authorization: $authorization, object: $incident, userId: 'medewerker-007', groups: ['authenticated'], owner: null));
		self::assertFalse($this->canRead(authorization: $authorization, object: $incident, userId: 'medewerker-008', groups: ['authenticated'], owner: null));
	}//end testTheReporterReadsTheIncidentTheyRecorded()
}//end class
