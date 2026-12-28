<?php

/**
 * A QTI 2.1 package of three choice items imports as three items.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conductio.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Learniq\Tests\Unit\Service;

use OCA\Learniq\Service\QtiImportService;
use OCA\Learniq\Tests\Support\OrEntityFactory;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ZipArchive;

/**
 * Imports a zipped QTI 2.1 package of three choice items into one item bank.
 */
#[CoversClass(\OCA\Learniq\Service\QtiImportService::class)]
#[UsesClass(\OCA\Learniq\Service\ExtractionTarget::class)]
#[UsesClass(\OCA\Learniq\Service\QtiItemTarget::class)]
#[UsesClass(\OCA\Learniq\Service\QtiManifestScanner::class)]
#[UsesClass(\OCA\Learniq\Service\QtiPackageExtractor::class)]
class QtiThreeItemPackageTest extends TestCase {

	/**
	 * A QTI 2.1 choice item with the given title.
	 *
	 * @param string $title The item title.
	 *
	 * @return string
	 */
	private static function choiceItem(string $title): string {
		return '<assessmentItem xmlns="http://www.imsglobal.org/xsd/imsqti_v2p1" identifier="'
			. md5($title) . '" title="' . $title . '" adaptive="false" timeDependent="false">'
			. '<responseDeclaration identifier="RESPONSE" cardinality="single" baseType="identifier">'
			. '<correctResponse><value>A</value></correctResponse></responseDeclaration>'
			. '<outcomeDeclaration identifier="SCORE" cardinality="single" baseType="float">'
			. '<defaultValue><value>1</value></defaultValue></outcomeDeclaration>'
			. '<itemBody><choiceInteraction responseIdentifier="RESPONSE" maxChoices="1">'
			. '<simpleChoice identifier="A">een</simpleChoice><simpleChoice identifier="B">twee</simpleChoice>'
			. '</choiceInteraction></itemBody></assessmentItem>';
	}//end choiceItem()

	/**
	 * Three choice items in a QTI 2.1 zip become three new items in the bank,
	 * carrying the titles from the package.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/assessment/spec.md#scenario-a-package-with-three-items
	 */
	public function testAPackageWithThreeItemsCreatesThreeItemsWithTheirTitles(): void {
		$zipPath = sys_get_temp_dir() . '/learniq_qti3_' . bin2hex(random_bytes(6)) . '.zip';
		$zip     = new ZipArchive();
		$zip->open($zipPath, ZipArchive::CREATE);
		$titles = ['Breuk optellen', 'Breuk aftrekken', 'Breuk vergelijken'];
		$resources = '';
		foreach ($titles as $index => $title) {
			$zip->addFromString('item' . $index . '.xml', self::choiceItem(title: $title));
			$resources .= '<resource identifier="r' . $index . '" type="imsqti_item_xmlv2p1" href="item' . $index . '.xml">'
				. '<file href="item' . $index . '.xml"/></resource>';
		}

		$zip->addFromString(
			'imsmanifest.xml',
			'<?xml version="1.0"?><manifest xmlns="http://www.imsglobal.org/xsd/imscp_v1p1" identifier="breuken">'
			. '<metadata><schema>QTIv2.1 Package</schema><schemaversion>2.1</schemaversion></metadata>'
			. '<organizations/><resources>' . $resources . '</resources></manifest>'
		);

		$zip->close();

		$saved         = [];
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved) {
				$saved[] = $object;

				return OrEntityFactory::make(
					$object,
					(string)$options->target->schema,
					(string)$options->target->register,
					'item-' . count($saved)
				);
			}
		);

		try {
			$uuids = (new QtiImportService($objectService, new NullLogger()))->import($zipPath, 'bank-breuken', 'tenant-1');
		} finally {
			unlink($zipPath);
		}

		self::assertCount(3, $uuids);
		self::assertCount(3, $saved);
		self::assertEqualsCanonicalizing($titles, array_column($saved, 'title'));
		self::assertSame(['bank-breuken'], array_values(array_unique(array_column($saved, 'itemBankId'))));
		self::assertSame(['choice'], array_values(array_unique(array_column($saved, 'interactionType'))));
	}//end testAPackageWithThreeItemsCreatesThreeItemsWithTheirTitles()
}//end class
