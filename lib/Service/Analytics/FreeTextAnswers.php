<?php

/**
 * FreeTextAnswers: the free-text answers of a course's evaluation responses, flat, with the campaign an improvement action would be drafted for.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Analytics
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
 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Analytics;

/**
 * Flattens the nested answers of evaluation responses into one list.
 *
 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
 */
final class FreeTextAnswers {

	/**
	 * The free-text answers, optionally of one teacher.
	 *
	 * @param array<int,array<string,mixed>> $responses The course's evaluation responses.
	 * @param string                         $teacherId The teacher to keep, '' for every teacher.
	 *
	 * @return array<int,array<string,string>> One entry per non-empty text answer: id, teacherId, text.
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
	 */
	public function flatten(array $responses, string $teacherId): array {
		$answers = [];
		foreach ($responses as $response) {
			$owner = (string)($response['teacherId'] ?? '');
			if ($teacherId === '' || $owner === $teacherId) {
				$answers = array_merge($answers, $this->textsOf(response: $response, owner: $owner));
			}
		}

		return $answers;
	}//end flatten()

	/**
	 * The non-empty text answers of one response.
	 *
	 * @param array<string,mixed> $response The evaluation response.
	 * @param string              $owner    Its teacher id.
	 *
	 * @return array<int,array<string,string>>
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
	 */
	private function textsOf(array $response, string $owner): array {
		$texts = [];
		foreach ((array)($response['answers'] ?? []) as $index => $answer) {
			$text = trim((string)(((array)$answer)['textValue'] ?? ''));
			if ($text !== '') {
				$texts[] = ['id' => (string)($response['id'] ?? '') . '-' . (string)$index, 'teacherId' => $owner, 'text' => $text];
			}
		}

		return $texts;
	}//end textsOf()

	/**
	 * The id of the campaign that scopes the course and closes last, '' when none does.
	 *
	 * @param array<int,array<string,mixed>> $campaigns The evaluation campaigns.
	 * @param string                         $courseId  The course.
	 *
	 * @return string The campaign id.
	 *
	 * @spec openspec/specs/course-evaluation/spec.md#requirement-frontend-is-declarative-with-one-named-custom-view-for-the-quality-report
	 */
	public function latestCampaign(array $campaigns, string $courseId): string {
		$matches = array_values(
			array_filter(
				$campaigns,
				static fn (array $campaign): bool => in_array($courseId, (array)($campaign['courseIds'] ?? []), true) === true
			)
		);
		usort($matches, static fn (array $a, array $b): int => strcmp((string)($b['closesAt'] ?? ''), (string)($a['closesAt'] ?? '')));

		if ($matches === []) {
			return '';
		}

		return (string)($matches[0]['id'] ?? $matches[0]['uuid'] ?? '');
	}//end latestCampaign()
}//end class
