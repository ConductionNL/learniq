<?php

/**
 * Learniq ExcuseAttachmentField unit tests.
 *
 * The attachment of an absence report is one file, a document or a photo of
 * one, of at most 10 megabytes.
 *
 * @category Tests
 * @package  OCA\Learniq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-the-parent-audience-can-report-a-childs-absence-validated-against-the-callers-own-children-req-pcon-007
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Learniq\Tests\Unit\Portal;

use OCA\Learniq\Portal\ExcuseAttachmentField;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ExcuseAttachmentField::config.
 */
#[CoversClass(ExcuseAttachmentField::class)]
final class ExcuseAttachmentFieldTest extends TestCase {

	/**
	 * The field is a single file field, labelled as the attachment.
	 *
	 * @return void
	 */
	public function testTheFieldIsOneFile(): void {
		$config = (new ExcuseAttachmentField())->config();

		$this->assertSame('file', $config['type']);
		$this->assertSame('Attachment', $config['label']);
		$this->assertFalse($config['multiple']);
	}//end testTheFieldIsOneFile()

	/**
	 * Documents and photos of documents are accepted, and nothing else.
	 *
	 * @return void
	 */
	public function testOnlyDocumentsAndPhotosAreAccepted(): void {
		$accept = (new ExcuseAttachmentField())->config()['accept'];

		$this->assertSame(['.pdf', '.jpg', '.jpeg', '.png', '.heic', '.doc', '.docx', '.odt'], $accept);
		$this->assertSame(ExcuseAttachmentField::ACCEPT, $accept);
	}//end testOnlyDocumentsAndPhotosAreAccepted()

	/**
	 * The file may be at most 10 megabytes.
	 *
	 * @return void
	 */
	public function testTheFileMayBeTenMegabytes(): void {
		$this->assertSame(10, (new ExcuseAttachmentField())->config()['maxSizeMb']);
		$this->assertSame(10, ExcuseAttachmentField::MAX_SIZE_MB);
	}//end testTheFileMayBeTenMegabytes()
}//end class
