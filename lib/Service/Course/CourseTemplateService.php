<?php

/**
 * Learniq Course Template Service
 *
 * Reads a course tree (course, modules, lessons) in three queries, captures it
 * as a CourseTemplate, and instantiates a CourseTemplate into a new course
 * tree. Every read and write runs with the signed-in user's own OpenRegister
 * permissions; the tenant comes from the source course or the template, never
 * from the caller. An instantiation that fails half way removes what it
 * already created.
 *
 * @category Service
 * @package  OCA\Learniq\Service\Course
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
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-structure-can-be-saved-as-a-reusable-template-and-instantiated
 */

declare(strict_types=1);

namespace OCA\Learniq\Service\Course;

use OCA\Learniq\Exception\CourseTemplateRefusedException;
use OCA\Learniq\Kernel\Contracts\CourseTemplateServiceInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Course tree reads, Save as template and New course from template.
 *
 * @spec openspec/specs/course-management/spec.md#requirement-a-course-structure-can-be-saved-as-a-reusable-template-and-instantiated
 */
class CourseTemplateService implements CourseTemplateServiceInterface {

	private const REGISTER = 'learniq';

	/**
	 * Rows fetched per page when reading modules or lessons.
	 */
	private const PAGE = 500;

	/**
	 * Longest template or course name accepted.
	 */
	private const MAX_NAME_LENGTH = 255;

	/**
	 * Language of a new course when the caller names none.
	 */
	private const DEFAULT_LANGUAGE = 'nl';

	/**
	 * Constructor.
	 *
	 * @param CourseTemplateObjects $objects     OpenRegister reads, creates and deletes.
	 * @param IL10N                 $l10n        Placeholder texts.
	 * @param ITimeFactory          $timeFactory The suffix of a new course code.
	 * @param LoggerInterface       $logger      Failed rollbacks.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CourseTemplateObjects $objects,
		private readonly IL10N $l10n,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * A course with its modules and each module's lessons, both sorted by
	 * `order` with a missing order last. Lessons for every module come from
	 * one filtered query.
	 *
	 * @param string $courseId The course uuid.
	 *
	 * @return array{course: array<string, mixed>, modules: list<array<string, mixed>>}
	 *
	 * @throws CourseTemplateRefusedException When the course does not exist or the user may not read it.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-structure-can-be-saved-as-a-reusable-template-and-instantiated
	 */
	#[\Override]
	public function structure(string $courseId): array {
		$course = $this->load(schema: 'course', id: $courseId, what: 'course');
		$courseUuid = (string)($course['id'] ?? $courseId);

		$modules = $this->readAll(schema: 'course', filters: ['parentCourseId' => $courseUuid]);
		usort($modules, static fn (array $left, array $right): int => self::compareByOrder(left: $left, right: $right));

		$moduleIds = array_values(array_filter(array_map(static fn (array $module): string => (string)($module['id'] ?? ''), $modules)));
		$lessonsByModule = array_fill_keys($moduleIds, []);
		if ($moduleIds !== []) {
			foreach ($this->readAll(schema: 'lesson', filters: ['courseId' => $moduleIds]) as $lesson) {
				$moduleId = (string)($lesson['courseId'] ?? '');
				if (array_key_exists($moduleId, $lessonsByModule) === true) {
					$lessonsByModule[$moduleId][] = $lesson;
				}
			}
		}

		foreach ($modules as $index => $module) {
			$lessons = $lessonsByModule[(string)($module['id'] ?? '')] ?? [];
			usort($lessons, static fn (array $left, array $right): int => self::compareByOrder(left: $left, right: $right));
			$modules[$index]['lessons'] = $lessons;
		}

		return ['course' => $course, 'modules' => $modules];
	}//end structure()

	/**
	 * Capture a course tree as a new CourseTemplate: module and lesson names,
	 * order and content type, and a placeholder for each rich text block. No
	 * live references and no learner data are copied, and the course is left
	 * unchanged.
	 *
	 * @param string $courseId    The source course uuid.
	 * @param string $name        The template name.
	 * @param string $description The template description; empty for none.
	 *
	 * @return array{id: string}
	 *
	 * @throws CourseTemplateRefusedException When the name is empty, the course is missing, or the user may not create templates.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-structure-can-be-saved-as-a-reusable-template-and-instantiated
	 */
	#[\Override]
	public function saveAsTemplate(string $courseId, string $name, string $description): array {
		$name = $this->validName(name: $name);
		$tree = $this->structure(courseId: $courseId);
		$course = $tree['course'];

		$description = trim($description);
		if ($description === '') {
			$description = null;
		}

		$template = [
			'name' => $name,
			'description' => $description,
			'level' => (string)($course['level'] ?? ''),
			'sourceCoursesId' => (string)($course['id'] ?? $courseId),
			'moduleStructure' => (new CourseTemplateSkeleton())->moduleStructure(
				modules: $tree['modules'],
				placeholder: $this->l10n->t('Introduction: replace with your own text')
			),
			'tenant_id' => (string)($course['tenant_id'] ?? ''),
		];

		$id = $this->guardedCreate(schema: 'course-template', object: $template);
		if ($id === null) {
			throw new CourseTemplateRefusedException(
				status: Http::STATUS_INTERNAL_SERVER_ERROR,
				reason: 'not-saved',
				message: 'The template could not be saved.'
			);
		}

		return ['id' => $id];
	}//end saveAsTemplate()

	/**
	 * Create a new, independent course tree from a CourseTemplate: a draft
	 * course, one module per module entry, one lesson per lesson entry, and a
	 * curriculum plan when the template carries one. When any write fails,
	 * everything this call created is removed again.
	 *
	 * @param string $templateId The template uuid.
	 * @param string $name       The new course name.
	 * @param string $language   The new course language; empty for the default.
	 *
	 * @return array{id: string}
	 *
	 * @throws CourseTemplateRefusedException When the name is empty, the template is missing, or a write is refused.
	 *
	 * @spec openspec/specs/course-management/spec.md#requirement-a-course-structure-can-be-saved-as-a-reusable-template-and-instantiated
	 */
	#[\Override]
	public function instantiate(string $templateId, string $name, string $language): array {
		$name = $this->validName(name: $name);
		$template = $this->load(schema: 'course-template', id: $templateId, what: 'template');
		$draft = ['name' => $name, 'language' => self::languageOrDefault(language: $language)] + self::templateScope(template: $template);
		$build = new CourseTemplateBuild(writer: $this->objects->writer, draft: $draft);

		try {
			$courseId = $this->buildFromTemplate(template: $template, build: $build);
		} catch (Throwable $failure) {
			$this->rollback(created: $build->created);
			throw $this->refusalFor(failure: $failure, fallback: 'The course could not be created from this template.');
		}

		return ['id' => $courseId];
	}//end instantiate()

	/**
	 * Create the curriculum plan, the course and its modules from the template.
	 *
	 * @param array<string,mixed> $template The template.
	 * @param CourseTemplateBuild $build    The instantiation.
	 *
	 * @return string The new course's UUID.
	 */
	private function buildFromTemplate(array $template, CourseTemplateBuild $build): string {
		$name   = $build->draft['name'];
		$planId = $build->createCurriculumPlan(
			skeleton: $template['curriculumPlanSkeleton'] ?? null,
			name: $this->l10n->t('Curriculum plan for %s', [$name])
		);
		$courseId = $build->createCourse(code: $this->courseCode(name: $name), curriculumPlanId: $planId);
		$build->createModules(modules: $template['moduleStructure'] ?? []);

		return $courseId;
	}//end buildFromTemplate()

	/**
	 * The trimmed language, or the default language when it is empty.
	 *
	 * @param string $language The requested language.
	 *
	 * @return string
	 */
	private static function languageOrDefault(string $language): string {
		$language = trim($language);
		if ($language === '') {
			return self::DEFAULT_LANGUAGE;
		}

		return $language;
	}//end languageOrDefault()

	/**
	 * The level and tenant a template's course gets.
	 *
	 * @param array<string,mixed> $template The template.
	 *
	 * @return array{level:string,tenant_id:string}
	 */
	private static function templateScope(array $template): array {
		return ['level' => (string)($template['level'] ?? ''), 'tenant_id' => (string)($template['tenant_id'] ?? '')];
	}//end templateScope()

	/**
	 * Create one object, answering a permission refusal with a 403.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $object The payload.
	 *
	 * @return string|null The uuid.
	 *
	 * @throws CourseTemplateRefusedException When the user may not create it.
	 */
	private function guardedCreate(string $schema, array $object): ?string {
		try {
			return $this->objects->writer->create(schema: $schema, object: $object);
		} catch (Throwable $failure) {
			throw $this->refusalFor(failure: $failure, fallback: 'The template could not be saved.');
		}
	}//end guardedCreate()

	/**
	 * Remove what an instantiation created, newest first.
	 *
	 * @param list<array{schema: string, id: string}> $created The created objects.
	 *
	 * @return void
	 */
	private function rollback(array $created): void {
		foreach (array_reverse($created) as $object) {
			try {
				$this->objects->objectService->deleteObject(
					new ObjectDeletion(uuid: $object['id'], target: new ObjectFindTarget(register: self::REGISTER, schema: $object['schema'])),
					_rbac: true
				);
			} catch (Throwable $failure) {
				$this->logger->warning(
					'[CourseTemplateService] Could not remove {schema} {id} after a failed instantiation: {error}',
					['schema' => $object['schema'], 'id' => $object['id'], 'error' => $failure->getMessage()]
				);
			}
		}
	}//end rollback()

	/**
	 * The refusal to answer a failed write with.
	 *
	 * @param Throwable $failure  The failure.
	 * @param string    $fallback The message for anything but a refusal or a permission denial.
	 *
	 * @return CourseTemplateRefusedException
	 */
	private function refusalFor(Throwable $failure, string $fallback): CourseTemplateRefusedException {
		if ($failure instanceof CourseTemplateRefusedException) {
			return $failure;
		}

		if ($failure instanceof NotAuthorizedException) {
			return new CourseTemplateRefusedException(
				status: Http::STATUS_FORBIDDEN,
				reason: 'not-allowed',
				message: 'You are not allowed to do this.'
			);
		}

		$this->logger->error('[CourseTemplateService] ' . $fallback . ' {error}', ['error' => $failure->getMessage()]);

		return new CourseTemplateRefusedException(status: Http::STATUS_INTERNAL_SERVER_ERROR, reason: 'not-saved', message: $fallback);
	}//end refusalFor()

	/**
	 * One object the user may read.
	 *
	 * @param string $schema The schema slug.
	 * @param string $id     The uuid.
	 * @param string $what   `course` or `template`, for the refusal.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws CourseTemplateRefusedException When it does not exist or the user may not read it.
	 */
	private function load(string $schema, string $id, string $what): array {
		$missing = new CourseTemplateRefusedException(
			status: Http::STATUS_NOT_FOUND,
			reason: $what . '-not-found',
			message: ucfirst($what) . ' not found.'
		);

		try {
			$record = $this->objects->objectService->find(
				id: $id,
				options: new ObjectFindOptions(register: self::REGISTER, schema: $schema, render: false),
				_rbac: true
			)?->jsonSerialize();
		} catch (DoesNotExistException) {
			throw $missing;
		} catch (NotAuthorizedException) {
			throw $missing;
		}

		if (is_array($record) === false || $record === []) {
			throw $missing;
		}

		return $record;
	}//end load()

	/**
	 * Every row matching the filters that the user may read, page by page.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters Property filters; a list value matches any of its items.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function readAll(string $schema, array $filters): array {
		$rows = [];
		$offset = 0;
		do {
			$page = $this->objects->objectService->findAll(
				config: [
					'filters' => array_merge(['register' => self::REGISTER, 'schema' => $schema], $filters),
					'limit' => self::PAGE,
					'offset' => $offset,
				],
				_rbac: true
			);
			foreach ($page as $row) {
				$value = $row;
				if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
					$value = $row->jsonSerialize();
				}

				if (is_array($value) === true) {
					$rows[] = $value;
				}
			}

			$offset += self::PAGE;
			$full = count($page) === self::PAGE;
		} while ($full === true);

		return $rows;
	}//end readAll()

	/**
	 * A trimmed, non-empty name of bounded length.
	 *
	 * @param string $name The name as given.
	 *
	 * @return string
	 *
	 * @throws CourseTemplateRefusedException When it is empty or too long.
	 */
	private function validName(string $name): string {
		$name = trim($name);
		if ($name === '' || mb_strlen($name) > self::MAX_NAME_LENGTH) {
			throw new CourseTemplateRefusedException(
				status: Http::STATUS_UNPROCESSABLE_ENTITY,
				reason: 'invalid-name',
				message: 'Give a name of at most 255 characters.'
			);
		}

		return $name;
	}//end validName()

	/**
	 * A unique code for a new course, derived from its name.
	 *
	 * @param string $name The course name.
	 *
	 * @return string
	 */
	private function courseCode(string $name): string {
		$stem = strtoupper((string)preg_replace('/\s+/u', '-', mb_substr($name, 0, 12)));

		return $stem . '-' . $this->timeFactory->getTime() . '-' . bin2hex(random_bytes(2));
	}//end courseCode()

	/**
	 * Order by `order`, a missing order last.
	 *
	 * @param array<string, mixed> $left  One row.
	 * @param array<string, mixed> $right The other row.
	 *
	 * @return int
	 */
	private static function compareByOrder(array $left, array $right): int {
		$leftOrder = $left['order'] ?? null;
		$rightOrder = $right['order'] ?? null;
		if ($leftOrder === null || $rightOrder === null) {
			return ($leftOrder === null) <=> ($rightOrder === null);
		}

		return (int)$leftOrder <=> (int)$rightOrder;
	}//end compareByOrder()
}//end class
