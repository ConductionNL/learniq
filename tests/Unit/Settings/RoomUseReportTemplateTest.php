<?php

/**
 * Unit tests for the `room-use` report template fragment.
 *
 * The template is declarative, so the enforceable surface is its shape: one
 * data source on the Session objects, every filter bound to a declared
 * parameter, and every grouped or measured field a real property of that schema.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/room-use-engine-template/specs
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Verifies the room-use report template against the register schema.
 */
#[CoversNothing]
class RoomUseReportTemplateTest extends TestCase {

	/**
	 * The shipped template.
	 *
	 * @var array<string, mixed>
	 */
	private array $template;

	/**
	 * The Session schema properties.
	 *
	 * @var array<string, mixed>
	 */
	private array $properties;

	/**
	 * The whole learniq register, for the schemas a relation path reaches.
	 *
	 * @var array<string,mixed>
	 */
	private array $register = [];

	/**
	 * Load the fragment and the register schema.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/31-room-use-template.json'), true, 512, JSON_THROW_ON_ERROR);
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/learniq_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$this->template = $fragment['components']['objects'][0];
		$this->properties = $register['components']['schemas']['Session']['properties'];
		$this->register   = $register;
	}//end setUp()

	/**
	 * The template is owned by learniq and sits in the report-templates register.
	 *
	 * @return void
	 */
	public function testTemplateIsOwnedByLearniq(): void {
		$this->assertSame('room-use', $this->template['slug']);
		$this->assertSame('learniq', $this->template['app']);
		$this->assertSame('report-templates', $this->template['@self']['register']);
		$this->assertSame('report-templates', $this->template['@self']['schema']);
		$this->assertArrayHasKey($this->template['dateField'], $this->properties);
	}//end testTemplateIsOwnedByLearniq()

	/**
	 * Every filter of the single data source is on a real property: a declared parameter, or a fixed `ne` on a value the property can hold.
	 *
	 * @return void
	 */
	public function testDataSourceFiltersAreDeclaredParameters(): void {
		$source = $this->template['dataSource'];
		$this->assertSame('Session', $source['schema']);
		$parameters = array_column($this->template['parameters'], 'name');
		foreach ($source['filters'] as $property => $filter) {
			if (str_contains($property, '.') === true) {
				[$relation, $field] = explode('.', $property, 2);
				$this->assertSame('Room', ($this->properties[$relation]['$ref'] ?? null), 'A relation path starts at a reference.');
				$this->assertArrayHasKey($field, $this->register['components']['schemas']['Room']['properties']);
				$this->assertContains($filter['$param'], $parameters);
				continue;
			}

			$this->assertArrayHasKey($property, $this->properties);
			if (array_key_exists('ne', $filter) === true) {
				$this->assertContains($filter['ne'], ($this->properties[$property]['enum'] ?? []));
				continue;
			}

			$this->assertContains($filter['$param'], $parameters);
		}

		$required = array_filter($this->template['parameters'], static fn (array $p): bool => $p['required']);
		$this->assertSame([], array_values($required), 'The report renders for every room without a parameter.');
	}//end testDataSourceFiltersAreDeclaredParameters()

	/**
	 * A cancelled lesson is not use, so the data source leaves it out as the old report did.
	 *
	 * @return void
	 */
	public function testCancelledLessonsAreLeftOut(): void {
		$this->assertSame(['ne' => 'cancelled'], $this->template['dataSource']['filters']['lifecycle']);
	}//end testCancelledLessonsAreLeftOut()

	/**
	 * Each section groups and measures properties the schema really has.
	 *
	 * @return void
	 */
	public function testSectionsUseRealProperties(): void {
		$keys = [];
		foreach ($this->template['sections'] as $section) {
			$keys[] = $section['key'];
			$this->assertArrayNotHasKey('register', $section, 'A template has one data source.');
			if ($section['type'] === 'total') {
				$this->assertSame('count', $section['metric']);
				foreach (array_keys($section['filters']) as $field) {
					$this->assertArrayHasKey($field, $this->properties);
				}
				continue;
			}

			$this->assertSame('grouped', $section['type']);
			$this->assertArrayHasKey($section['groupBy'], $this->properties);
			if (isset($section['columnBy']) === true) {
				$this->assertArrayHasKey($section['columnBy'], $this->properties);
				$this->assertSame('sum', $section['metric']);
				$this->assertSame('integer', $this->properties[$section['field']]['type']);
				continue;
			}
			foreach ($section['metrics'] as $column) {
				if (isset($column['expression']) === true) {
					preg_match_all('/(?:SUM|AVG)\(([A-Za-z]+)\)/', $column['expression'], $named);
					foreach ($named[1] as $field) {
						$this->assertArrayHasKey($field, $this->properties);
					}
					continue;
				}
				if (($column['metric'] ?? '') === 'count') {
					continue;
				}
				$this->assertArrayHasKey($column['field'], $this->properties);
				$this->assertContains($this->properties[$column['field']]['type'], ['integer', 'number']);
			}
		}

		$this->assertSame(['use-per-room', 'use-per-week', 'use-per-weekday-hour', 'lessons-without-room'], $keys);
	}//end testSectionsUseRealProperties()
}//end class
