<?php

/**
 * Learniq LearningPlanTemplateCopy
 *
 * What a new learning plan takes from its template: the kind and the
 * sections. Only for a plan that names an active template and has no
 * sections of its own yet.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Learniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/learning-plan/spec.md
 */

declare(strict_types=1);

namespace OCA\Learniq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads a plan's template and says what the plan copies from it.
 *
 * @spec openspec/specs/learning-plan/spec.md
 */
class LearningPlanTemplateCopy {

	/**
	 * Constructor.
	 *
	 * @param ObjectService   $objectService Reads the template
	 * @param LoggerInterface $logger        Logger
	 */
	public function __construct(
		private readonly ObjectService $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The fields a plan takes from its template; empty when it takes none.
	 *
	 * @param array<string, mixed> $plan The plan as written
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/learning-plan/spec.md
	 */
	public function fieldsFor(array $plan): array {
		$template = $this->activeTemplate(plan: $plan);
		if ($template === null) {
			return [];
		}

		$fields = ['sections' => array_values((array)($template['sections'] ?? []))];
		if (is_string($template['kind'] ?? null) === true && $template['kind'] !== '') {
			$fields['kind'] = $template['kind'];
		}

		return $fields;
	}//end fieldsFor()

	/**
	 * The active template a plan names while it has no sections.
	 *
	 * @param array<string, mixed> $plan The plan as written
	 *
	 * @return array<string, mixed>|null
	 */
	private function activeTemplate(array $plan): ?array {
		$id = (string)($plan['templateId'] ?? '');
		if ($id === '' || empty($plan['sections']) === false) {
			return null;
		}

		$template = $this->read(templateId: $id);
		if (($template['lifecycle'] ?? null) !== 'active') {
			return null;
		}

		return $template;
	}//end activeTemplate()

	/**
	 * The template as an array, or null when it cannot be read.
	 *
	 * @param string $templateId The template UUID
	 *
	 * @return array<string, mixed>|null
	 */
	private function read(string $templateId): ?array {
		$options = new ObjectFindOptions(register: 'learniq', schema: 'learning-plan-template');
		try {
			$found = $this->objectService->find(id: $templateId, options: $options, _rbac: false, _multitenancy: false);
		} catch (Throwable $exception) {
			$this->logger->warning('[LearningPlanTemplateCopy] template {id} unreadable: {msg}', ['id' => $templateId, 'msg' => $exception->getMessage()]);
			return null;
		}

		if ($found === null) {
			return null;
		}

		return (array)($found->getObject() ?? []);
	}//end read()
}//end class
