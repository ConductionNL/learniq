<?php

// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
// SPDX-License-Identifier: EUPL-1.2
declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Listener;

use OCA\Learniq\Listener\LearningPlanTemplateStamp;
use OCA\Learniq\Service\LearningPlanTemplateCopy;
use OCA\Learniq\Service\ListenerSchemaResolver;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A new learning plan starts from its template: the template's kind and sections.
 *
 * @spec openspec/specs/learning-plan/spec.md
 */
class LearningPlanTemplateStampTest extends TestCase {

	private const SECTIONS = [
		['sectionId' => 'baseline', 'label' => 'Starting point', 'order' => 1],
		['sectionId' => 'goals', 'label' => 'Goals', 'order' => 2],
		['sectionId' => 'support', 'label' => 'Support', 'order' => 3],
	];

	private function stamp(string $slug, ?array $template, bool $unreadable=false): LearningPlanTemplateStamp {
		$resolver = $this->createMock(ListenerSchemaResolver::class);
		$resolver->method('guardSchemaSlug')->willReturn($slug);
		$objects = $this->createMock(ObjectService::class);
		if ($unreadable === true) {
			$objects->method('find')->willThrowException(new RuntimeException('gone'));
		} else {
			$objects->method('find')->willReturn(($template === null) ? null : OrEntityFactory::make(data: $template, schema: 'learning-plan-template'));
		}

		return new LearningPlanTemplateStamp(new LearningPlanTemplateCopy($objects, new NullLogger()), $resolver);
	}//end stamp()

	private function plan(array $extra=[]): ObjectCreatingEvent {
		$data = array_merge(['learnerId' => 'l-1', 'kind' => 'generic', 'templateId' => 't-1'], $extra);
		return new ObjectCreatingEvent(object: OrEntityFactory::make(data: $data, schema: 'learning-plan'));
	}//end plan()

	/**
	 * A plan made from an active template takes its kind and sections.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/learning-plan/spec.md#scenario-a-coordinator-starts-a-plan-from-a-template
	 */
	public function testAPlanFromAnActiveTemplateTakesItsKindAndSections(): void {
		$event = $this->plan();

		$this->stamp(slug: 'learning-plan', template: ['kind' => 'opp', 'lifecycle' => 'active', 'sections' => self::SECTIONS])->handle($event);

		$modified = $event->getModifiedData();
		$this->assertSame('opp', $modified['kind']);
		$this->assertSame(self::SECTIONS, $modified['sections']);
		$this->assertCount(3, $modified['sections']);
	}//end testAPlanFromAnActiveTemplateTakesItsKindAndSections()

	public function testATemplateThatIsNotActiveStartsNothing(): void {
		$event = $this->plan();

		$this->stamp(slug: 'learning-plan', template: ['kind' => 'opp', 'lifecycle' => 'draft', 'sections' => self::SECTIONS])->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testATemplateThatIsNotActiveStartsNothing()

	public function testSectionsTheCoordinatorAlreadyGaveAreKept(): void {
		$event = $this->plan(['sections' => [['sectionId' => 'own', 'label' => 'Own', 'order' => 1]]]);

		$this->stamp(slug: 'learning-plan', template: ['kind' => 'opp', 'lifecycle' => 'active', 'sections' => self::SECTIONS])->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testSectionsTheCoordinatorAlreadyGaveAreKept()

	public function testAFreeFormPlanAndOtherSchemasAreLeftAlone(): void {
		$free = new ObjectCreatingEvent(object: OrEntityFactory::make(data: ['learnerId' => 'l-1', 'kind' => 'generic'], schema: 'learning-plan'));
		$this->stamp(slug: 'learning-plan', template: ['kind' => 'opp', 'lifecycle' => 'active', 'sections' => self::SECTIONS])->handle($free);
		$this->assertSame([], $free->getModifiedData());

		$other = $this->plan();
		$this->stamp(slug: 'course', template: ['kind' => 'opp', 'lifecycle' => 'active', 'sections' => self::SECTIONS])->handle($other);
		$this->assertSame([], $other->getModifiedData());
	}//end testAFreeFormPlanAndOtherSchemasAreLeftAlone()

	public function testAnUnreadableTemplateLeavesThePlanAsItIs(): void {
		$event = $this->plan();

		$this->stamp(slug: 'learning-plan', template: null, unreadable: true)->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAnUnreadableTemplateLeavesThePlanAsItIs()

	public function testAnEditNeverRestampsThePlan(): void {
		$data  = ['learnerId' => 'l-1', 'kind' => 'generic', 'templateId' => 't-1'];
		$event = new ObjectUpdatingEvent(
			newObject: OrEntityFactory::make(data: $data, schema: 'learning-plan'),
			oldObject: OrEntityFactory::make(data: $data, schema: 'learning-plan')
		);

		$this->stamp(slug: 'learning-plan', template: ['kind' => 'opp', 'lifecycle' => 'active', 'sections' => self::SECTIONS])->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAnEditNeverRestampsThePlan()
}//end class
