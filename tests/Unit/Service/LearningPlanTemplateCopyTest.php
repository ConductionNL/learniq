<?php

/**
 * Tests for LearningPlanTemplateCopy.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\LearningPlanTemplateCopy;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * What a new learning plan takes from its template: the kind and the sections,
 * only from an active template and only while the plan has no sections yet.
 *
 * @spec openspec/specs/learning-plan/spec.md
 */
#[CoversClass(LearningPlanTemplateCopy::class)]
class LearningPlanTemplateCopyTest extends TestCase {

	private const SECTIONS = [
		['sectionId' => 'baseline', 'label' => 'Starting point', 'order' => 1],
		['sectionId' => 'goals', 'label' => 'Goals', 'order' => 2],
	];

	/**
	 * The object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the doubles and the service under test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(type: ObjectService::class);
		$this->logger  = $this->createMock(type: LoggerInterface::class);
	}//end setUp()

	/**
	 * The service over the doubles.
	 *
	 * @return LearningPlanTemplateCopy
	 */
	private function copy(): LearningPlanTemplateCopy {
		return new LearningPlanTemplateCopy(objectService: $this->objects, logger: $this->logger);
	}//end copy()

	/**
	 * Make the object service answer with a template.
	 *
	 * @param array<string, mixed> $template The template's data.
	 *
	 * @return void
	 */
	private function givenTemplate(array $template): void {
		$this->objects->method('find')->willReturn(OrEntityFactory::make(data: $template, schema: 'learning-plan-template'));
	}//end givenTemplate()

	/**
	 * An active template gives its kind and its sections, read by the plan's template id.
	 *
	 * @return void
	 */
	public function testAnActiveTemplateGivesItsKindAndSections(): void {
		$template = ['kind' => 'opp', 'lifecycle' => 'active', 'sections' => self::SECTIONS];
		$this->objects->expects($this->once())->method('find')
			->with(
				'tpl-1',
				$this->callback(callback: 
					static fn (ObjectFindOptions $options): bool => $options->register === 'learniq' && $options->schema === 'learning-plan-template'
				),
				false,
				false
			)
			->willReturn(OrEntityFactory::make(data: $template, schema: 'learning-plan-template'));

		$fields = $this->copy()->fieldsFor(plan: ['templateId' => 'tpl-1']);

		$this->assertSame(expected: ['sections' => self::SECTIONS, 'kind' => 'opp'], actual: $fields);
	}//end testAnActiveTemplateGivesItsKindAndSections()

	/**
	 * A template without a kind, or with an empty one, gives only its sections, re-indexed.
	 *
	 * @return void
	 */
	public function testATemplateWithoutAKindGivesOnlyItsSections(): void {
		$this->givenTemplate(template: ['kind' => '', 'lifecycle' => 'active', 'sections' => ['a' => self::SECTIONS[0], 'b' => self::SECTIONS[1]]]);

		$this->assertSame(expected: ['sections' => self::SECTIONS], actual: $this->copy()->fieldsFor(plan: ['templateId' => 'tpl-1']));
	}//end testATemplateWithoutAKindGivesOnlyItsSections()

	/**
	 * An active template with no sections gives an empty section list.
	 *
	 * @return void
	 */
	public function testATemplateWithoutSectionsGivesAnEmptyList(): void {
		$this->givenTemplate(template: ['kind' => 'opp', 'lifecycle' => 'active']);

		$this->assertSame(expected: ['sections' => [], 'kind' => 'opp'], actual: $this->copy()->fieldsFor(plan: ['templateId' => 'tpl-1']));
	}//end testATemplateWithoutSectionsGivesAnEmptyList()

	/**
	 * A template that is not active, or has no lifecycle, gives nothing.
	 *
	 * @return void
	 */
	public function testATemplateThatIsNotActiveGivesNothing(): void {
		$draft  = ['kind' => 'opp', 'lifecycle' => 'draft', 'sections' => self::SECTIONS];
		$none   = ['kind' => 'opp', 'sections' => self::SECTIONS];
		$this->objects->method('find')->willReturnOnConsecutiveCalls(
			OrEntityFactory::make(data: $draft, schema: 'learning-plan-template'),
			OrEntityFactory::make(data: $none, schema: 'learning-plan-template')
		);
		$service = $this->copy();

		$this->assertSame(expected: [], actual: $service->fieldsFor(plan: ['templateId' => 'tpl-1']));
		$this->assertSame(expected: [], actual: $service->fieldsFor(plan: ['templateId' => 'tpl-1']));
	}//end testATemplateThatIsNotActiveGivesNothing()

	/**
	 * A plan with no template id, or with sections of its own, never reads a template.
	 *
	 * @return void
	 */
	public function testAPlanWithoutATemplateOrWithSectionsReadsNothing(): void {
		$this->objects->expects($this->never())->method('find');
		$service = $this->copy();

		$this->assertSame(expected: [], actual: $service->fieldsFor(plan: []));
		$this->assertSame(expected: [], actual: $service->fieldsFor(plan: ['templateId' => '']));
		$this->assertSame(expected: [], actual: $service->fieldsFor(plan: ['templateId' => 'tpl-1', 'sections' => self::SECTIONS]));
	}//end testAPlanWithoutATemplateOrWithSectionsReadsNothing()

	/**
	 * A template that is not there gives nothing.
	 *
	 * @return void
	 */
	public function testAMissingTemplateGivesNothing(): void {
		$this->objects->method('find')->willReturn(null);

		$this->assertSame(expected: [], actual: $this->copy()->fieldsFor(plan: ['templateId' => 'gone']));
	}//end testAMissingTemplateGivesNothing()

	/**
	 * A template that cannot be read gives nothing and is logged with its id and the reason.
	 *
	 * @return void
	 */
	public function testAnUnreadableTemplateGivesNothingAndIsLogged(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('database gone'));
		$this->logger->expects($this->once())->method('warning')
			->with(
				$this->stringContains(string: 'unreadable'),
				['id' => 'tpl-9', 'msg' => 'database gone']
			);

		$this->assertSame(expected: [], actual: $this->copy()->fieldsFor(plan: ['templateId' => 'tpl-9']));
	}//end testAnUnreadableTemplateGivesNothingAndIsLogged()
}//end class
