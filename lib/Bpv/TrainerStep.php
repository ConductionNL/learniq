<?php

/**
 * Learniq Trainer Step
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One step a workplace trainer has to take on a placement (an assessment to
 * write, an agreement to sign), with whether it is open, done or no longer
 * asked. TrainerStepTasks turns it into her portal task.
 *
 * @category Bpv
 * @package  OCA\Learniq\Bpv
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */

declare(strict_types=1);

namespace OCA\Learniq\Bpv;

/**
 * A trainer's step: its kind, its stable key and where it stands.
 *
 * @psalm-immutable
 *
 * @spec openspec/changes/archive/2026-11-29-site-workplace-trainer-portal-design/tasks.md#task-T5
 */
final class TrainerStep {

	/**
	 * The trainer still has to take the step.
	 */
	public const OPEN = 'open';

	/**
	 * The trainer took the step.
	 */
	public const DONE = 'done';

	/**
	 * The step is no longer asked of her (the placement ended, the agreement
	 * left signing, another trainer took over).
	 */
	public const MOOT = 'moot';

	/**
	 * An assessment of the placement's work processes to write.
	 */
	public const ASSESSMENT = 'assessment';

	/**
	 * A placement agreement waiting for her signature.
	 */
	public const AGREEMENT = 'agreement';

	/**
	 * Constructor.
	 *
	 * @param string $kind    `assessment` or `agreement`.
	 * @param string $key     The stable key: kind, subject and trainer.
	 * @param string $state   `open`, `done` or `moot`.
	 * @param string $subject The object the step is about: the placement or the agreement.
	 */
	public function __construct(
		public readonly string $kind,
		public readonly string $key,
		public readonly string $state,
		public readonly string $subject='',
	) {
	}//end __construct()
}//end class
